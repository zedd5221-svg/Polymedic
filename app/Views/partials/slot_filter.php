<?php
/**
 * Time-slot dropdown for the appointments list. The slots come from the
 * clinic hours in Admin → Availability, so the list changes with them.
 * Times that appointments still carry from an older schedule are listed
 * after them, so those bookings stay findable.
 *
 * Expects: $id (select id), $slots (["08:00", ...] from settings),
 * $times (one appointment_time per row). The page's script matches the
 * value against each card's data-slot ("08:00").
 */
$norm = static function ($t): string {
    $t = trim((string) $t);
    return ($t !== '' && ($ts = strtotime($t))) ? date('H:i', $ts) : '';
};

$counts = [];
foreach ($times as $t) {
    if (($k = $norm($t)) !== '') {
        $counts[$k] = ($counts[$k] ?? 0) + 1;
    }
}

$current = array_values(array_unique(array_filter(array_map($norm, $slots))));
$older   = array_values(array_diff(array_keys($counts), $current));
sort($older);
$label = static fn (string $t): string => date('g:i A', strtotime($t));
?>
<div class="dx-month dx-slot">
    <i class="bi bi-clock" aria-hidden="true"></i>
    <label class="visually-hidden" for="<?= esc($id, 'attr') ?>">Filter by time slot</label>
    <select class="dx-input dx-month-select" id="<?= esc($id, 'attr') ?>">
        <option value="">All time slots</option>
        <?php foreach ($current as $t): ?>
            <option value="<?= esc($t, 'attr') ?>"><?= esc($label($t)) ?> (<?= (int) ($counts[$t] ?? 0) ?>)</option>
        <?php endforeach; ?>
        <?php if ($older !== []): ?>
            <optgroup label="Not in current schedule">
                <?php foreach ($older as $t): ?>
                    <option value="<?= esc($t, 'attr') ?>"><?= esc($label($t)) ?> (<?= (int) $counts[$t] ?>)</option>
                <?php endforeach; ?>
            </optgroup>
        <?php endif; ?>
    </select>
</div>
