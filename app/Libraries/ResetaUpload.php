<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Photos of a doctor's request ("reseta") attached to an online booking.
 *
 * Stored outside the web root (writable/uploads/reseta) because they are
 * medical documents; staff and the owning patient view them through a
 * controller that checks who is asking.
 */
class ResetaUpload
{
    public const MAX_FILES = 3;
    public const MAX_BYTES = 5 * 1024 * 1024;   // 5 MB per photo

    /** Real (sniffed) MIME type => stored extension. */
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public static function dir(): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'reseta' . DIRECTORY_SEPARATOR;
    }

    /**
     * The files the patient actually chose (empty slots skipped).
     *
     * @return UploadedFile[]
     */
    public static function picked($files): array
    {
        $out = [];
        foreach ((array) $files as $file) {
            if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $out[] = $file;
            }
        }
        return $out;
    }

    /** A patient-friendly error, or null when every file is acceptable. */
    public static function validate(array $files): ?string
    {
        if (count($files) > self::MAX_FILES) {
            return 'You can attach up to ' . self::MAX_FILES . ' photos of your prescription.';
        }

        foreach ($files as $file) {
            $name = $file->getClientName();
            if ($file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE
                || ($file->isValid() && $file->getSize() > self::MAX_BYTES)) {
                return '"' . $name . '" is too large. Each photo must be 5 MB or smaller.';
            }
            if (!$file->isValid()) {
                return '"' . $name . '" did not upload properly. Please attach it again.';
            }
            if (!isset(self::TYPES[$file->getMimeType()]) || @getimagesize($file->getTempName()) === false) {
                return '"' . $name . '" is not a supported photo. Please use a JPG, PNG or WEBP image.';
            }
        }

        return null;
    }

    /**
     * Move validated files into storage.
     *
     * @return string[] stored file names
     */
    public static function store(array $files, string $reference): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $stored = [];
        $prefix = 'reseta_' . preg_replace('/[^A-Za-z0-9-]/', '', $reference) . '_';
        foreach ($files as $file) {
            $name = $prefix . bin2hex(random_bytes(6)) . '.' . self::TYPES[$file->getMimeType()];
            $file->move($dir, $name);
            $stored[] = $name;
        }
        return $stored;
    }

    /** Remove stored files (e.g. when the booking could not be saved). */
    public static function delete(array $names): void
    {
        foreach ($names as $name) {
            $path = self::pathOf((string) $name);
            if ($path !== null) {
                @unlink($path);
            }
        }
    }

    /** Stored file names of an appointment row. */
    public static function namesOf(array $appointment): array
    {
        $list = json_decode((string) ($appointment['reseta_images'] ?? ''), true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /**
     * Diagnostic request rows → each gets 'rx_count': how many prescription
     * photos the patient attached to the appointment it came from.
     * One query for the whole list.
     */
    public static function attachCounts(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($r) => (int) ($r['appointment_id'] ?? 0),
            $rows
        ))));

        $counts = [];
        if ($ids !== []) {
            $appts = db_connect()->table('appointments')
                ->select('id, reseta_images')
                ->whereIn('id', $ids)
                ->where('reseta_images IS NOT NULL', null, false)
                ->get()->getResultArray();
            foreach ($appts as $a) {
                $counts[(int) $a['id']] = count(self::namesOf($a));
            }
        }

        foreach ($rows as &$r) {
            $r['rx_count'] = $counts[(int) ($r['appointment_id'] ?? 0)] ?? 0;
        }
        return $rows;
    }

    /**
     * The n-th (1-based) prescription photo behind a diagnostic request of
     * the given type (DiagnosticRequestModel::TYPE_LAB | TYPE_XRAY). 404 when there is none.
     */
    public static function respondForRequest(int $requestId, string $type, int $n)
    {
        $request = db_connect()->table('diagnostic_requests')
            ->select('appointment_id')
            ->where('id', $requestId)
            ->where('type', $type)
            ->get()->getRowArray();

        $appointment = !empty($request['appointment_id'])
            ? db_connect()->table('appointments')->select('reseta_images')->where('id', (int) $request['appointment_id'])->get()->getRowArray()
            : null;

        if (!$appointment) {
            return service('response')->setStatusCode(404)->setBody('Not found');
        }
        return self::respond($appointment, max(0, $n - 1));
    }

    /** Absolute path of a stored file, or null if the name is unsafe / missing. */
    public static function pathOf(string $name): ?string
    {
        if (!preg_match('/^reseta_[A-Za-z0-9-]+_[a-f0-9]{12}\.(jpg|png|webp)$/', $name)) {
            return null;
        }
        $path = self::dir() . $name;
        return is_file($path) ? $path : null;
    }

    /**
     * Send the n-th (0-based) photo of an appointment inline, never cached
     * by shared proxies. 404 when it does not exist.
     */
    public static function respond(array $appointment, int $index)
    {
        $names = self::namesOf($appointment);
        $path  = isset($names[$index]) ? self::pathOf($names[$index]) : null;

        $response = service('response');
        if ($path === null) {
            return $response->setStatusCode(404)->setBody('Not found');
        }

        $mime = array_search(pathinfo($path, PATHINFO_EXTENSION), self::TYPES, true) ?: 'application/octet-stream';

        return $response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($path) . '"')
            ->setHeader('Cache-Control', 'private, max-age=0, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody((string) file_get_contents($path));
    }
}
