<?php

namespace App\Libraries;

use CodeIgniter\HTTP\IncomingRequest;

/**
 * Patient names: entered as Last name, First name, M.I. (optional) and
 * Suffix (optional), stored as one display string in the usual order:
 *
 *     Last "Dela Cruz", First "Juan", M.I. "P", Suffix "Jr."
 *     → "Juan P. Dela Cruz Jr."
 *
 * The same rules decide whether two stored names are the same person:
 * case, spacing, accents and punctuation never matter; the suffix must
 * agree (Jr. is not Sr.); the middle initial must agree when both have one.
 */
class PatientName
{
    public const SUFFIXES = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

    /** Words that start a two-part last name: "Dela Cruz", "De los Santos". */
    private const PARTICLES = ['de', 'del', 'dela', 'della', 'delas', 'delos', 'di', 'da', 'das', 'dos', 'du', 'la', 'las', 'los', 'san', 'santa', 'sta', 'sto', 'santo', 'van', 'von', 'mac', 'mc'];

    /** One name part: letters, with single spaces, hyphens, apostrophes or periods between. */
    private const PART = "/^\\p{L}[\\p{L}.'\\- ]*$/u";

    // ------------------------------------------------------------
    // ENTRY
    // ------------------------------------------------------------

    /** "Juan P. Dela Cruz Jr." from the four fields, tidied. */
    public static function compose(string $last, string $first, string $mi = '', string $suffix = ''): string
    {
        $mi     = self::cleanInitial($mi);
        $suffix = self::cleanSuffix($suffix);
        $parts  = [self::tidy($first)];
        if ($mi !== '') {
            $parts[] = $mi . '.';
        }
        $parts[] = self::tidy($last);
        if ($suffix !== '') {
            $parts[] = $suffix;
        }
        return implode(' ', array_filter($parts, static fn ($p) => $p !== ''));
    }

    /** First problem with the four fields, or null when they are fine. */
    public static function error(string $last, string $first, string $mi = '', string $suffix = ''): ?string
    {
        $last  = self::squash($last);
        $first = self::squash($first);
        $mi    = trim(str_replace('.', '', $mi));

        if ($last === '') {
            return 'Enter the patient\'s last name.';
        }
        if ($first === '') {
            return 'Enter the patient\'s first name.';
        }
        if (!preg_match(self::PART, $last) || mb_strlen($last) > 60) {
            return 'Last name: letters only (spaces, hyphens and apostrophes are fine).';
        }
        if (!preg_match(self::PART, $first) || mb_strlen($first) > 60) {
            return 'First name: letters only (spaces, hyphens and apostrophes are fine).';
        }
        if ($mi !== '' && !preg_match('/^\p{L}$/u', $mi)) {
            return 'Middle initial: one letter only, e.g. P.';
        }
        if (trim($suffix) !== '' && self::cleanSuffix($suffix) === '') {
            return 'Suffix: choose Jr., Sr., II, III, IV or V.';
        }
        if (self::cleanSuffix($first) !== '' || self::cleanSuffix(self::lastWord($last)) !== '') {
            return 'Put Jr., Sr., II … in the Suffix box, not in the name.';
        }
        return null;
    }

    /**
     * The name a form posted: the four fields when the form has them,
     * otherwise the old single field (still accepted from older forms).
     *
     * @return array{0: string, 1: ?string} name, error
     */
    public static function fromRequest(IncomingRequest $request, string $legacyField): array
    {
        $last  = (string) $request->getPost('last_name');
        $first = (string) $request->getPost('first_name');

        if (trim($last) !== '' || trim($first) !== '' || $request->getPost('middle_initial') !== null) {
            $mi     = (string) $request->getPost('middle_initial');
            $suffix = (string) $request->getPost('suffix');
            if ($error = self::error($last, $first, $mi, $suffix)) {
                return ['', $error];
            }
            return [self::compose($last, $first, $mi, $suffix), null];
        }

        $name = self::squash((string) $request->getPost($legacyField));
        if (mb_strlen($name) < 2 || !preg_match(self::PART, $name)) {
            return ['', 'Enter the patient\'s last and first name.'];
        }
        return [$name, null];
    }

    /**
     * Best guess at the four fields from a stored name, to fill a form.
     * Reads "Juan P. Dela Cruz Jr." and "Dela Cruz, Juan P. Jr.".
     *
     * @return array{last: string, first: string, mi: string, suffix: string}
     */
    public static function split(string $name): array
    {
        $name   = self::squash($name);
        $out    = ['last' => '', 'first' => '', 'mi' => '', 'suffix' => ''];
        if ($name === '') {
            return $out;
        }

        if (str_contains($name, ',')) {
            [$last, $rest] = array_map('trim', explode(',', $name, 2));
            $words = $rest === '' ? [] : explode(' ', $rest);
            $out['last'] = $last;
        } else {
            $words = explode(' ', $name);
        }

        if (count($words) > 1 && ($s = self::cleanSuffix(end($words))) !== '') {
            $out['suffix'] = $s;
            array_pop($words);
        }

        if ($out['last'] === '') {
            // Last word, plus any particles in front of it: "Dela Cruz".
            $lastWords = [array_pop($words)];
            while (count($words) > 1 && in_array(mb_strtolower(rtrim(end($words), '.')), self::PARTICLES, true)) {
                array_unshift($lastWords, array_pop($words));
            }
            $out['last'] = implode(' ', $lastWords);
        }

        // A one-letter word after the first name is the middle initial.
        if (count($words) > 1 && preg_match('/^\p{L}\.?$/u', end($words))) {
            $out['mi'] = mb_strtoupper(rtrim(array_pop($words), '.'));
        }
        $out['first'] = implode(' ', $words);

        return $out;
    }

    // ------------------------------------------------------------
    // MATCHING
    // ------------------------------------------------------------

    /**
     * What identifies a name, ignoring how it was typed:
     * base "juan dela cruz", mi "p", suffix "jr".
     *
     * @return array{base: string, mi: string, suffix: string}
     */
    public static function key(string $name): array
    {
        $p = self::split($name);
        return [
            'base'   => trim(self::fold($p['first']) . ' ' . self::fold($p['last'])),
            'mi'     => self::fold($p['mi']),
            'suffix' => self::fold($p['suffix']),
        ];
    }

    /** Same registered name: base and suffix agree, initials don't clash. */
    public static function same(string $a, string $b): bool
    {
        $x = self::key($a);
        $y = self::key($b);
        return $x['base'] !== ''
            && $x['base'] === $y['base']
            && $x['suffix'] === $y['suffix']
            && ($x['mi'] === '' || $y['mi'] === '' || $x['mi'] === $y['mi']);
    }

    /**
     * Do two ages fit the time between the visits? An age taken on
     * $dateA should be about $years older on $dateB. Two years of slack
     * cover birthdays and ages given loosely at the counter, while still
     * telling a parent from a child of the same name. Missing ages or
     * dates never rule a match out.
     */
    public static function agesFit($ageA, ?string $dateA, $ageB, ?string $dateB): bool
    {
        if ($ageA === null || $ageA === '' || $ageB === null || $ageB === '' || !$dateA || !$dateB) {
            return true;
        }
        $years = (strtotime($dateB) - strtotime($dateA)) / (365.25 * 86400);
        return abs(((int) $ageB - (int) $ageA) - $years) <= 2.0;
    }

    /** Lower-case, no accents, no punctuation, single spaces. */
    public static function fold(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['ñ' => 'n', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o',
                        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
        $s = str_replace(['.', "'", '’'], '', $s);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    // ------------------------------------------------------------
    // INTERNALS
    // ------------------------------------------------------------

    private static function squash(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** "dela cruz-reyes" → "Dela Cruz-Reyes"; "o'neil" → "O'Neil". */
    private static function tidy(string $s): string
    {
        $s = mb_strtolower(self::squash($s));
        return preg_replace_callback("/(^|[\\s\\-'])(\\p{L})/u", static fn ($m) => $m[1] . mb_strtoupper($m[2]), $s);
    }

    private static function cleanInitial(string $mi): string
    {
        $mi = trim(str_replace('.', '', $mi));
        return preg_match('/^\p{L}$/u', $mi) ? mb_strtoupper($mi) : '';
    }

    /** "jr" / "JR." / "iii" → "Jr." / "III"; anything else → "". */
    private static function cleanSuffix(string $s): string
    {
        $k = strtolower(trim(str_replace('.', '', $s)));
        foreach (self::SUFFIXES as $suffix) {
            if ($k === strtolower(str_replace('.', '', $suffix))) {
                return $suffix;
            }
        }
        return '';
    }

    private static function lastWord(string $s): string
    {
        $w = explode(' ', self::squash($s));
        return (string) end($w);
    }
}
