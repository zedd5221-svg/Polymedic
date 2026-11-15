<?php
/**
 * Month dropdown for lists filtered in the browser (X-ray examinations,
 * lab requests, patients). Lists only months that have records, newest
 * first, each with its count. The page's own script reads the value and
 * matches it against each row's data-month / data-months ("2026-11").
 *
 * Expects: $id (select id), $dates (one entry per row: a date string, or
 * an array of dates / "Y-m" months when a row spans several months).
 * Optional: $class (the page's input class, default dx-input).
 */
$class  = $class ?? 'dx-input';
$months = [];
foreach ($dates as $entry) {
    $seen = [];
    foreach ((array) $entry as $d) {
        $d = trim((string) $d);
        if (preg_match('/^\d{4}-\d{2}$/', $d)) {
            $seen[$d] = true;
        } elseif ($d !== '' && ($ts = strtotime($d))) {
            $seen[date('Y-m', $ts)] = true;
        }
    }
    foreach ($seen as $key => $_) {
        $months[$key] = ($months[$key] ?? 0) + 1;
    }
}
krsort($months);
?>
<div class="dx-month">
    <i class="bi bi-calendar3" aria-hidden="true"></i>
    <label class="visually-hidden" for="<?= esc($id, 'attr') ?>">Filter by month</label>
    <select class="<?= esc($class, 'attr') ?> dx-month-select" id="<?= esc($id, 'attr') ?>">
        <option value="">All months</option>
        <?php foreach ($months as $key => $n): ?>
            <option value="<?= esc($key, 'attr') ?>">
                <?= esc(date('F Y', strtotime($key . '-01'))) ?> (<?= (int) $n ?>)
            </option>
        <?php endforeach; ?>
    </select>
</div>
<style>
.dx-month { position: relative; flex: 0 0 auto; }
.dx-month > i {
    position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%);
    font-size: 0.85rem; color: var(--pm-text-muted); pointer-events: none;
}
.dx-month .dx-month-select { padding-left: 2.1rem; padding-right: 2rem; min-width: 190px; cursor: pointer; }
@media (max-width: 640px) {
    .dx-month { flex-basis: 100%; }
    .dx-month .dx-month-select { width: 100%; }
}
</style>
