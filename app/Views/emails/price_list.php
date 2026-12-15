<?php
$m  = static fn ($n) => '$' . number_format((float) $n, 2);
$th = 'padding:8px 8px;font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#ffffff;background:#1a8bb0;text-align:left;';
$td = 'padding:9px 8px;border-bottom:1px solid #dfe7ee;vertical-align:top;font-size:12.5px;';
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php if (trim((string) $message) !== ''): ?>
    <p style="margin:0 0 20px;"><?= nl2br(esc($message)) ?></p>
<?php endif ?>

<div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Price list</div>
<div style="font-size:20px;font-weight:bold;margin-bottom:2px;"><?= esc($client['name']) ?><?= $client['company'] !== '' ? ' — ' . esc($client['company']) : '' ?></div>
<div style="font-size:12px;color:#64768a;margin-bottom:16px;">Prices per square foot · Issued <?= date('F j, Y') ?> · Terms: <?= esc($client['payment_terms']) ?></div>

<?php if (! $rows): ?>
    <p style="color:#64768a;">There are no active glass items in this price list.</p>
<?php else: ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <th style="<?= $th ?>">Thickness</th><th style="<?= $th ?>">Laminate</th><th style="<?= $th ?>">Exterior</th><th style="<?= $th ?>">Interior</th>
        <th style="<?= $th ?>text-align:right;">Price / sq ft</th><th style="<?= $th ?>text-align:right;">Super Rush / sq ft</th>
    </tr>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td style="<?= $td ?>font-weight:bold;"><?= esc($r['thickness']) ?></td>
            <td style="<?= $td ?>"><?= esc($r['laminate']) ?></td>
            <td style="<?= $td ?>"><?= esc($r['exterior_tint']) ?></td>
            <td style="<?= $td ?>"><?= esc($r['interior_glass']) ?></td>
            <td style="<?= $td ?>text-align:right;font-weight:bold;"><?= $m($r['price']) ?></td>
            <?php $rush = \App\Models\ClientPriceModel::rushOf($r) ?>
            <td style="<?= $td ?>text-align:right;font-weight:bold;"><?= $rush > 0 ? $m($rush) : '—' ?></td>
        </tr>
    <?php endforeach ?>
</table>
<?php endif ?>
<p style="margin:18px 0 0;font-size:11px;color:#64768a;">Prices are quoted per square foot and may change without notice.</p>
<?= $this->endSection() ?>
