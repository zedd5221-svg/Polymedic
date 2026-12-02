<?php
/**
 * Lab / X-ray switch for roles that see both departments.
 * Expects: $type, $types, $prefix.
 */
if (count($types) < 2) {
    return;
}
$labels = ['lab' => 'Laboratory', 'xray' => 'X-ray'];
?>
<nav class="cmp-tabs" aria-label="Result type">
    <?php foreach ($types as $t): ?>
        <a href="<?= base_url($prefix . '/compare/' . $t) ?>"
           class="cmp-tab<?= $t === $type ? ' is-active' : '' ?>"
           <?= $t === $type ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= $t === 'lab' ? 'bi-droplet-half' : 'bi-radioactive' ?>" aria-hidden="true"></i>
            <?= $labels[$t] ?>
        </a>
    <?php endforeach; ?>
</nav>
