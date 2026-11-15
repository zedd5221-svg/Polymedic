<?php

namespace App\Controllers;

use App\Models\DiagnosticRequestModel;
use App\Models\LabResultModel;

/**
 * Result comparison: one patient's current result next to earlier ones.
 *
 * Routes live in each role's group (admin/compare/lab, medtech/compare/lab,
 * ...), so the role's auth filter has already run. Each department sees only
 * its own kind of record: the med tech compares lab results, the radiologist
 * X-ray studies. Admin and the front desk see both, on two separate pages.
 */
class Compare extends BaseController
{
    private const ROLES = [
        'admin'        => ['prefix' => 'admin',        'layout' => 'Layouts/AdminLayout',        'section' => 'adminContent',        'types' => ['lab', 'xray']],
        'receptionist' => ['prefix' => 'receptionist', 'layout' => 'Layouts/ReceptionistLayout', 'section' => 'receptionistContent', 'types' => ['lab', 'xray']],
        'radiologist'  => ['prefix' => 'radiologist',  'layout' => 'Layouts/RadiologistLayout',  'section' => 'radiologistContent',  'types' => ['xray']],
        'med_tech'     => ['prefix' => 'medtech',      'layout' => 'Layouts/MedTechLayout',      'section' => 'medtechContent',      'types' => ['lab']],
    ];

    /** Earlier records shown beside the current one at most. */
    public const MAX_PAST = 4;

    // ------------------------------------------------------------
    // PATIENT LIST: patients with more than one recorded result
    // ------------------------------------------------------------

    public function index(string $type)
    {
        $role = $this->roleConfig();
        if ($redirect = $this->refuse($role, $type)) {
            return $redirect;
        }

        $model = new DiagnosticRequestModel();
        $rows  = db_connect()->table('diagnostic_requests')
            ->select('id, patient_name, patient_code, age, gender, request_date, status')
            ->where('type', $type)
            ->where('status !=', DiagnosticRequestModel::STATUS_CANCELLED)
            ->orderBy('request_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();

        $withResult = array_flip($model->idsWithResult(array_column($rows, 'id'), $type));

        // Rows without a code join the coded patient of the same name + sex.
        $codeByName = [];
        foreach ($rows as $r) {
            if ($this->validCode($r['patient_code']) && !isset($codeByName[$this->nameKey($r)])) {
                $codeByName[$this->nameKey($r)] = strtolower(trim($r['patient_code']));
            }
        }

        $patients = [];
        foreach ($rows as $r) {
            if (!isset($withResult[(int) $r['id']])) {
                continue;
            }
            $key = $this->validCode($r['patient_code'])
                ? 'c:' . strtolower(trim($r['patient_code']))
                : (isset($codeByName[$this->nameKey($r)]) ? 'c:' . $codeByName[$this->nameKey($r)] : 'n:' . $this->nameKey($r));

            if (!isset($patients[$key])) {
                // Rows arrive newest first, so the first one is the latest visit.
                $patients[$key] = [
                    'name'      => $r['patient_name'],
                    'code'      => $this->validCode($r['patient_code']) ? $r['patient_code'] : '',
                    'age'       => $r['age'],
                    'gender'    => $r['gender'],
                    'latest_id' => (int) $r['id'],
                    'latest'    => $r['request_date'],
                    'first'     => $r['request_date'],
                    'records'   => 0,
                ];
            }
            $patients[$key]['records']++;
            $patients[$key]['first'] = $r['request_date'];
            if ($patients[$key]['code'] === '' && $this->validCode($r['patient_code'])) {
                $patients[$key]['code'] = $r['patient_code'];
            }
        }

        $patients = array_values(array_filter($patients, static fn ($p) => $p['records'] > 1));

        return view('Compare/index', $this->base($role, $type) + [
            'patients' => $patients,
        ]);
    }

    // ------------------------------------------------------------
    // COMPARISON: one record beside the earlier ones the user picks
    // ------------------------------------------------------------

    public function view(string $type, $id)
    {
        $role = $this->roleConfig();
        if ($redirect = $this->refuse($role, $type)) {
            return $redirect;
        }

        $model   = new DiagnosticRequestModel();
        $current = $model->where('id', (int) $id)->where('type', $type)->first();
        if (!$current) {
            return redirect()->to(base_url($role['prefix'] . '/compare/' . $type))
                             ->with('error', 'That record was not found.');
        }

        $history = $model->patientHistory($current, $type);
        $pastIds = array_map(static fn ($r) => (int) $r['id'], $history);

        // The picker sends `picked=1`, so unticking everything is honoured.
        // Otherwise open on the studies the saved Comparison line names,
        // or the latest earlier record when nothing is saved yet.
        if ($this->request->getGet('picked') !== null) {
            $wanted = array_map('intval', (array) ($this->request->getGet('with') ?? []));
            $chosen = array_values(array_intersect($pastIds, $wanted));
        } else {
            $chosen = $this->namedInComparison((string) ($current['comparison'] ?? ''), $history)
                ?: array_slice($pastIds, 0, 1);
        }
        $chosen = array_slice($chosen, 0, self::MAX_PAST);

        $selected = array_values(array_filter($history, static fn ($r) => in_array((int) $r['id'], $chosen, true)));
        $columns  = array_merge([$current], $selected);

        $data = $this->base($role, $type) + [
            'current'  => $current,
            'history'  => $history,
            'chosen'   => $chosen,
            'columns'  => $columns,
            'maxPast'  => self::MAX_PAST,
        ];

        if ($type === DiagnosticRequestModel::TYPE_LAB) {
            $data['tests'] = $this->labMatrix($columns);
        } else {
            foreach ($data['columns'] as &$col) {
                $col['images'] = $this->imagePaths($col);
            }
            unset($col);

            // The radiologist writes the report here too, under the same
            // rules as the examination page: paid, not released, not
            // assigned to another radiologist.
            $data['canWrite'] = session()->get('role') === 'radiologist'
                && ($current['status'] ?? '') !== DiagnosticRequestModel::STATUS_RELEASED
                && !empty($current['is_paid'])
                && DiagnosticRequestModel::assignedToOther($current, \App\Models\PaymentModel::currentStaffId()) === null;
            $data['suggestedComparison'] = self::comparisonLine($selected);
        }

        return view('Compare/view', $data);
    }

    // ------------------------------------------------------------
    // HELPERS
    // ------------------------------------------------------------

    /**
     * One row per test across the chosen records, in the order the current
     * record lists them, then any test only an earlier record has.
     * Each row: name, unit, range, cells[requestId] => result row or null.
     */
    private function labMatrix(array $columns): array
    {
        $ids  = array_map(static fn ($c) => (int) $c['id'], $columns);
        $rows = (new LabResultModel())
            ->whereIn('lab_request_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();

        $byRequest = [];
        foreach ($rows as $r) {
            $byRequest[(int) $r['lab_request_id']][$this->testKey($r['test_name'])] = $r;
        }

        $tests = [];
        foreach ($ids as $rid) {
            foreach ($byRequest[$rid] ?? [] as $key => $r) {
                if (!isset($tests[$key])) {
                    $tests[$key] = [
                        'name'  => $r['test_name'],
                        'unit'  => (string) ($r['unit'] ?? ''),
                        'range' => (string) ($r['reference_range'] ?? ''),
                        'cells' => [],
                    ];
                }
            }
        }

        foreach ($tests as $key => &$test) {
            foreach ($ids as $rid) {
                $cell = $byRequest[$rid][$key] ?? null;
                $test['cells'][$rid] = ($cell && trim((string) $cell['result']) !== '') ? $cell : null;
            }
        }
        unset($test);

        // Drop tests with no value in any chosen record.
        return array_values(array_filter($tests, static fn ($t) => array_filter($t['cells']) !== []));
    }

    /**
     * The report's Comparison line for the picked studies, newest first:
     * "Chest PA dated Feb 15, 2026; Chest PA dated Mar 15, 2025".
     */
    public static function comparisonLine(array $studies): string
    {
        if ($studies === []) {
            return 'None available.';
        }
        return implode('; ', array_map(static function ($s) {
            $exam = trim((string) ($s['services'] ?? '')) ?: 'X-ray';
            return $exam . ' dated ' . date('M j, Y', strtotime($s['request_date']));
        }, $studies)) . '.';
    }

    /**
     * Ids of the earlier records whose date appears in a saved Comparison
     * line ("... dated Feb 15, 2026; ... dated Mar 15, 2025.").
     *
     * @return int[]
     */
    private function namedInComparison(string $line, array $history): array
    {
        if (trim($line) === '') {
            return [];
        }
        $ids = [];
        foreach ($history as $h) {
            if (stripos($line, date('M j, Y', strtotime($h['request_date']))) !== false) {
                $ids[] = (int) $h['id'];
            }
        }
        return $ids;
    }

    private function imagePaths(array $row): array
    {
        $paths = [];
        $decoded = json_decode((string) ($row['image_paths'] ?? ''), true);
        if (is_array($decoded)) {
            foreach ($decoded as $p) {
                if (is_string($p) && trim($p) !== '') {
                    $paths[] = $p;
                }
            }
        }
        if ($paths === [] && !empty($row['image_path'])) {
            $paths[] = $row['image_path'];
        }
        return array_values(array_unique($paths));
    }

    private function base(array $role, string $type): array
    {
        return [
            'layout'  => $role['layout'],
            'section' => $role['section'],
            'prefix'  => $role['prefix'],
            'type'    => $type,
            'types'   => $role['types'],
        ];
    }

    /** Send a department away from the other department's records. */
    private function refuse(array $role, string $type)
    {
        if (in_array($type, $role['types'], true)) {
            return null;
        }
        return redirect()->to(base_url($role['prefix'] . '/compare/' . $role['types'][0]))
                         ->with('error', 'You can only compare your own department\'s results.');
    }

    private function roleConfig(): array
    {
        return self::ROLES[session()->get('role')] ?? self::ROLES['admin'];
    }

    private function validCode($code): bool
    {
        $code = trim((string) $code);
        return $code !== '' && strtoupper($code) !== 'N/A';
    }

    private function nameKey(array $r): string
    {
        return mb_strtolower(trim((string) $r['patient_name'])) . '|' . mb_strtolower(trim((string) ($r['gender'] ?? '')));
    }

    private function testKey(string $name): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($name)));
    }
}
