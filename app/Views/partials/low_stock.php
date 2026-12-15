<?php
/** Low-inventory banner: lists the active sheets whose quantity is at or below their min alert. */
$low = gt_low_stock();
if (! $low) {
    return;
}
$trim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
?>
<div class="gt-low-banner" role="alert">
    <div class="gt-low-banner-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
    <div class="gt-low-banner-body">
        <strong><?= count($low) ?> glass sheet<?= count($low) === 1 ? ' is' : 's are' ?> low on stock</strong>
        <div class="gt-low-chips">
            <?php foreach ($low as $l): ?>
                <a href="<?= site_url('sheets') ?>" class="gt-low-chip <?= (int) $l['quantity'] === 0 ? 'is-zero' : '' ?>">
                    <span><?= esc($l['thickness']) ?> <?= esc($l['laminate']) ?> · <?= esc($l['exterior_tint']) ?> / <?= esc($l['interior_glass']) ?> · <?= $trim($l['width']) ?>&Prime;&times;<?= $trim($l['height']) ?>&Prime;</span>
                    <b><?= (int) $l['quantity'] ?> left</b>
                    <small>min <?= (int) $l['min_alert'] ?></small>
                </a>
            <?php endforeach ?>
        </div>
    </div>
</div>
