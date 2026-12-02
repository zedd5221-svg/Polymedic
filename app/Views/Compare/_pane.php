<?php
/**
 * One side of the X-ray side-by-side view: a large image with thumbnails
 * to switch between the study's images, then its report.
 * Expects: $col (study row with 'images'), $impression, $fmt.
 */
$images = $col['images'];
$cmpLine = trim((string) ($col['comparison'] ?? ''));
?>
<?php if ($images !== []): ?>
    <div class="cmp-big-wrap">
        <button type="button" class="cmp-big" data-href="<?= base_url($images[0]) ?>" title="Click to enlarge">
            <img src="<?= base_url($images[0]) ?>" alt="X-ray image 1, <?= esc($fmt($col['request_date']), 'attr') ?>">
            <span class="cmp-big-zoom"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i><span class="visually-hidden">Enlarge</span></span>
        </button>
        <?php if (count($images) > 1): ?>
            <div class="cmp-thumbs">
                <?php foreach ($images as $n => $path): ?>
                    <button type="button" class="cmp-thumb<?= $n === 0 ? ' is-active' : '' ?>" data-src="<?= base_url($path) ?>"
                            aria-label="Show image <?= $n + 1 ?> of <?= count($images) ?>">
                        <img src="<?= base_url($path) ?>" alt="" loading="lazy">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="cmp-big-wrap cmp-big--none"><i class="bi bi-image" aria-hidden="true"></i><span>No images uploaded</span></div>
<?php endif; ?>

<div class="cmp-pane-report">
    <h3>Findings / Impression</h3>
    <p><?= $impression !== '' ? nl2br(esc($impression)) : '<span class="cmp-muted">Not written yet.</span>' ?></p>
    <?php if ($cmpLine !== '' && $cmpLine !== 'None available.'): ?>
        <p class="cmp-pane-cmp"><i class="bi bi-link-45deg" aria-hidden="true"></i> Compared with <?= esc(rtrim($cmpLine, '.')) ?></p>
    <?php endif; ?>
</div>
