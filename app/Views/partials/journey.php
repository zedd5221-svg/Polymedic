<?php
/*
 * Steps before booking: Account -> Confirm email -> Book your visit.
 * Shown on the account and verify pages, styled like the booking wizard's
 * stepper so the whole patient flow reads as one system.
 *
 * Expects: $current (1, 2 or 3).
 */
$current = max(1, min(3, (int) ($current ?? 1)));
$svg = static fn (string $d, string $w = '2') => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $w . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$steps = [
    1 => ['Account',         $svg('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')],
    2 => ['Confirm email',   $svg('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>')],
    3 => ['Book your visit', $svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>')],
];
$check = $svg('<path d="M20 6 9 17l-5-5"/>', '3');
?>
<div class="bk-journey">
    <ol class="bk-journey-rail" aria-label="Steps to book">
        <?php foreach ($steps as $n => [$label, $icon]):
            $state = $n < $current ? 'is-done' : ($n === $current ? 'is-current' : 'is-next');
        ?>
            <li class="<?= $state ?>"<?= $n === $current ? ' aria-current="step"' : '' ?>>
                <span class="s">
                    <span class="n"><?= $n < $current ? $check : $icon ?></span>
                    <span class="t"><?= esc($label) ?></span>
                </span>
                <span class="bk-sr"><?= $n < $current ? ', done' : ($n === $current ? ', current step' : '') ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <span class="bk-journey-count" aria-hidden="true">Step <?= $current ?> of 3</span>
</div>
