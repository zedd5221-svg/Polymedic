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
            ->select('id, patient_name, patient_code, age, gender, request_date, status, comparison')
            ->where('type', $type)
            ->where('status !=', DiagnosticRequestModel::STATUS_CANCELLED)
            ->orderBy('request_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();

        $withResult = array_flip($model->idsWithResult(array_column($rows, 'id'), $type));

        // One group per person, by the same rule the comparison page uses
        // (DiagnosticRequestModel::samePatient). Rows arrive newest first,
        // so each group is checked against its latest visit.
        //
        // A patient's newest visit counts even before it has a result:
        // a study still waiting for its images is exactly the one that
        // needs comparing. Older visits count only with a result.
        $patients = [];
        $latest   = [];
        foreach ($rows as $r) {
            $hasResult = isset($withResult[(int) $r['id']]);
            $key = null;
            foreach ($latest as $k => $rep) {
                if (DiagnosticRequestModel::samePatient($rep, $r)) {
                    $key = $k;
                    break;
                }
            }
            if ($key === null) {
                $key = count($latest);
                $latest[$key] = $r;
            }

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
                    'records'   => 1,
                    'earlier'   => 0,
                    'status'    => self::compareStatus($r, $type, $hasResult),
                ];
            } elseif ($hasResult) {
                $patients[$key]['records']++;
                $patients[$key]['earlier']++;
                $patients[$key]['first'] = $r['request_date'];
            }
            if ($patients[$key]['code'] === '' && $this->validCode($r['patient_code'])) {
                $patients[$key]['code'] = $r['patient_code'];
            }
        }

        $patients = array_values(array_filter($patients, static fn ($p) => $p['earlier'] > 0));

        $counts = ['all' => count($patients)];
        foreach ($patients as $p) {
            $counts[$p['status']['key']] = ($counts[$p['status']['key']] ?? 0) + 1;
        }

        return view('Compare/index', $this->base($role, $type) + [
            'patients' => $patients,
            'counts'   => $counts,
        ]);
    }

    /**
     * Where the comparison of a patient's latest visit stands:
     *   pending  lab only: the latest request is still pending in the lab
     *   ready    has earlier records, nothing written or released yet
     *   saved    X-ray: the radiologist saved a Comparison, not released
     *   released the result went out
     * Also a short note for the list ("Awaiting images", ...).
     *
     * @return array{key: string, label: string, note: string}
     */
    public static function compareStatus(array $row, string $type, bool $hasResult): array
    {
        $status = (string) ($row['status'] ?? '');
        $line   = trim((string) ($row['comparison'] ?? ''));
        $saved  = $line !== '' && $line !== self::comparisonLine([]);

        if ($status === DiagnosticRequestModel::STATUS_RELEASED) {
            return ['key' => 'released', 'label' => 'Released',
                    'note' => $type === DiagnosticRequestModel::TYPE_XRAY ? ($saved ? 'With comparison' : 'No comparison written') : ''];
        }
        // Lab request still in the queue (patient not yet tested):
        // nothing to compare against yet.
        if ($type === DiagnosticRequestModel::TYPE_LAB && $status === DiagnosticRequestModel::STATUS_PENDING) {
            return ['key' => 'pending', 'label' => 'Pending', 'note' => 'Lab request not started'];
        }
        if ($type === DiagnosticRequestModel::TYPE_XRAY && $saved) {
            return ['key' => 'saved', 'label' => 'Comparison saved', 'note' => 'Not released yet'];
        }
        return ['key' => 'ready', 'label' => 'Ready to compare',
                'note' => $hasResult ? '' : ($type === DiagnosticRequestModel::TYPE_XRAY ? 'Awaiting images' : 'Awaiting results')];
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
            'compareStatus' => self::compareStatus(
                $current, $type, $model->idsWithResult([(int) $current['id']], $type) !== []
            ),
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
     * Each row: name, unit, range, cells[requestId] => cell or null, delta.
     *
     * A cell is the result row plus what the comparison needs:
     *   num / qualifier  the value as a number ("<5" gives 5 and "<")
     *   flag             H/L worked out from that record's own reference
     *                    range; a Critical set by the med tech is kept
     *   reported_flag    the flag on the printed result, when it disagrees
     *   own_unit / own_range  set when this record used a different unit
     *                    or range than the row header shows
     * The delta compares this visit with the newest picked earlier record
     * that has a plain number in the same unit, never across units.
     */
    private function labMatrix(array $columns): array
    {
        $ids  = array_map(static fn ($c) => (int) $c['id'], $columns);
        $rows = (new LabResultModel())
            ->whereIn('lab_request_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();

        $keys = $this->testKeys(array_column($rows, 'test_name'));

        $byRequest = [];
        foreach ($rows as $r) {
            if (trim((string) $r['result']) === '') {
                continue;
            }
            $byRequest[(int) $r['lab_request_id']][$keys[$r['test_name']]] = $r;
        }

        $tests = [];
        foreach ($ids as $rid) {
            foreach ($byRequest[$rid] ?? [] as $key => $r) {
                if (!isset($tests[$key])) {
                    $tests[$key] = [
                        'name'  => $r['test_name'],
                        'unit'  => trim((string) ($r['unit'] ?? '')),
                        'range' => trim((string) ($r['reference_range'] ?? '')),
                        'cells' => [],
                        'delta' => null,
                    ];
                }
            }
        }

        $dates = [];
        foreach ($columns as $c) {
            $dates[(int) $c['id']] = $c['request_date'];
        }

        foreach ($tests as $key => &$test) {
            foreach ($ids as $rid) {
                $r = $byRequest[$rid][$key] ?? null;
                $test['cells'][$rid] = $r ? $this->labCell($r, $test) : null;
            }

            $now = $test['cells'][$ids[0]];
            if ($now === null || count($ids) < 2) {
                continue;
            }
            foreach (array_slice($ids, 1) as $rid) {
                $then = $test['cells'][$rid];
                if ($then === null) {
                    continue;
                }
                $test['delta'] = $this->labDelta($now, $then, $dates[$rid]);
                break;
            }
        }
        unset($test);

        return array_values($tests);
    }

    private function labCell(array $r, array $test): array
    {
        $unit  = trim((string) ($r['unit'] ?? ''));
        $range = trim((string) ($r['reference_range'] ?? ''));
        [$num, $qualifier, $decimals] = self::parseValue((string) $r['result'], $unit);

        $stored   = in_array($r['flag'] ?? '', ['high', 'low', 'critical'], true) ? $r['flag'] : 'normal';
        $computed = ($num !== null && $qualifier === '') ? self::rangeFlag($num, $range) : null;
        $flag     = ($stored === 'critical' || $computed === null) ? $stored : $computed;

        return $r + [
            'num'           => $num,
            'qualifier'     => $qualifier,
            'decimals'      => $decimals,
            'unit_key'      => self::unitKey($unit),
            'flag'          => $flag,
            'reported_flag' => $flag !== $stored ? $stored : null,
            'own_unit'      => self::unitKey($unit) !== self::unitKey($test['unit']) ? $unit : null,
            'own_range'     => self::rangeKey($range) !== self::rangeKey($test['range']) ? $range : null,
            'out_by'        => $computed !== null ? self::outOfRangeBy($num, $range) : null,
        ];
    }

    /**
     * Change from an earlier cell to this visit's cell, or a note why there
     * is none. trend: "better" when the value moved toward (or stayed in)
     * the range, "worse" when it moved away, "same" when it did not move.
     */
    private function labDelta(array $now, array $then, string $thenDate): ?array
    {
        $base = ['from' => $thenDate];

        if ($now['num'] === null || $then['num'] === null) {
            // Text results (Positive / Negative ...): say whether they differ.
            $a = mb_strtolower(trim((string) $now['result']));
            $b = mb_strtolower(trim((string) $then['result']));
            return $base + ['kind' => $a === $b ? 'text_same' : 'text_changed', 'was' => $then['result']];
        }
        if ($now['unit_key'] !== $then['unit_key']) {
            return $base + ['kind' => 'unit_mismatch', 'was_unit' => $then['unit']];
        }
        if ($now['qualifier'] !== '' || $then['qualifier'] !== '') {
            return $base + ['kind' => 'qualified'];
        }

        $places = max($now['decimals'], $then['decimals']);
        $diff   = round($now['num'] - $then['num'], $places);
        $pct    = $then['num'] != 0 ? round($diff / abs($then['num']) * 100) : null;

        $trend = null;
        if ($diff == 0) {
            $trend = 'same';
        } elseif ($now['out_by'] !== null && $then['out_by'] !== null) {
            if ($now['out_by'] < $then['out_by']) {
                $trend = 'better';
            } elseif ($now['out_by'] > $then['out_by']) {
                $trend = 'worse';
            }
            // Both inside the range: a move with no clinical direction.
        }

        return $base + [
            'kind'   => 'number',
            'diff'   => $diff,
            'text'   => ($diff > 0 ? '+' : '') . number_format($diff, $places, '.', ''),
            'pct'    => $pct,
            'trend'  => $trend,
        ];
    }

    /**
     * "12.5", "1,200", "<5", ">= 40", "12.5 g/dL" (when the unit repeats the
     * row's unit) are numbers; anything else is a text result.
     *
     * @return array{0: ?float, 1: string, 2: int} value, qualifier, decimals
     */
    private static function parseValue(string $value, string $unit): array
    {
        $v = str_replace(',', '', trim($value));
        $v = strtr($v, ['≤' => '<=', '≥' => '>=']);
        if (!preg_match('/^([<>]=?)?\s*([+-]?\d*\.?\d+)\s*(.*)$/u', $v, $m)) {
            return [null, '', 0];
        }
        $rest = trim($m[3]);
        if ($rest !== '' && self::unitKey($rest) !== self::unitKey($unit)) {
            return [null, '', 0];
        }
        $dot = strpos($m[2], '.');
        return [(float) $m[2], $m[1], $dot === false ? 0 : strlen($m[2]) - $dot - 1];
    }

    /**
     * The low / high bounds a reference range states, as written:
     * "70-100", "70 – 100", "70 to 100", "<200", "<=200", ">40", ">=40",
     * "up to 200", "below 200", "above 40". Null when it can't be read.
     *
     * @return array{low: ?float, lowStrict: bool, high: ?float, highStrict: bool}|null
     */
    private static function parseRange(string $range): ?array
    {
        $r = mb_strtolower(str_replace(',', '', trim($range)));
        $r = strtr($r, ['≤' => '<=', '≥' => '>=', '–' => '-', '—' => '-']);
        $n = '(\d*\.?\d+)';

        if (preg_match("/^$n\s*(?:-|to)\s*$n/u", $r, $m)) {
            return ['low' => (float) $m[1], 'lowStrict' => false, 'high' => (float) $m[2], 'highStrict' => false];
        }
        if (preg_match("/^(<=?|up to|below|less than)\s*$n/u", $r, $m)) {
            return ['low' => null, 'lowStrict' => false, 'high' => (float) $m[2], 'highStrict' => !in_array($m[1], ['<=', 'up to'], true)];
        }
        if (preg_match("/^(>=?|above|greater than|at least)\s*$n/u", $r, $m)) {
            return ['low' => (float) $m[2], 'lowStrict' => !in_array($m[1], ['>=', 'at least'], true), 'high' => null, 'highStrict' => false];
        }
        return null;
    }

    /** "high" / "low" / "normal" against the range, or null if unreadable. */
    private static function rangeFlag(float $v, string $range): ?string
    {
        $b = self::parseRange($range);
        if ($b === null) {
            return null;
        }
        if ($b['high'] !== null && ($b['highStrict'] ? $v >= $b['high'] : $v > $b['high'])) {
            return 'high';
        }
        if ($b['low'] !== null && ($b['lowStrict'] ? $v <= $b['low'] : $v < $b['low'])) {
            return 'low';
        }
        return 'normal';
    }

    /** How far outside the range a value sits; 0 inside it. */
    private static function outOfRangeBy(float $v, string $range): ?float
    {
        $b = self::parseRange($range);
        if ($b === null) {
            return null;
        }
        if ($b['high'] !== null && $v > $b['high']) {
            return $v - $b['high'];
        }
        if ($b['low'] !== null && $v < $b['low']) {
            return $b['low'] - $v;
        }
        return 0.0;
    }

    private static function unitKey(string $unit): string
    {
        return strtr(mb_strtolower(preg_replace('/\s+/', '', $unit)), ['µ' => 'u', 'μ' => 'u']);
    }

    private static function rangeKey(string $range): string
    {
        return strtr(mb_strtolower(preg_replace('/\s+/', '', $range)), ['–' => '-', '—' => '-', 'to' => '-']);
    }

    /**
     * Matching key per test name, so the same test lines up across visits
     * even when typed differently: case, spacing and punctuation are
     * ignored, "Hemoglobin (Hgb)" matches "Hgb" and plain "Hemoglobin",
     * while "Glucose (FBS)" and "Glucose (RBS)" stay apart.
     *
     * @param string[] $names
     * @return array<string, string> name => key
     */
    private function testKeys(array $names): array
    {
        $norm = static fn (string $s): string => trim(preg_replace('/[^a-z0-9%]+/', ' ', str_replace('.', '', mb_strtolower($s))));

        $split = static function (string $name) use ($norm): ?array {
            return preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/', $name, $m) && $norm($m[1]) !== '' && $norm($m[2]) !== ''
                ? [$norm($m[1]), $norm($m[2])]
                : null;
        };

        // "Name (Abbr)" tests, reachable by their name part or abbreviation.
        $alias = [];    // "hemoglobin" / "hgb" => ["hemoglobin hgb" => true]
        foreach (array_unique($names) as $name) {
            if ($p = $split($name)) {
                $full = $p[0] . ' ' . $p[1];
                $alias[$p[0]][$full] = true;
                $alias[$p[1]][$full] = true;
            }
        }

        $keys = [];
        foreach (array_unique($names) as $name) {
            if ($p = $split($name)) {
                $keys[$name] = $p[0] . ' ' . $p[1];
                continue;
            }
            $n = $norm($name);
            // A plain name joins a "Name (Abbr)" test only when that is
            // the one test it can mean: "Glucose" with both FBS and RBS
            // on file stays its own row.
            $keys[$name] = isset($alias[$n]) && count($alias[$n]) === 1 ? array_key_first($alias[$n]) : $n;
        }
        return $keys;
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
}
