<?php
$m   = static fn ($n) => '$' . number_format((float) $n, 2);
$q   = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
$th  = 'padding:8px 8px;font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#ffffff;background:#1a8bb0;text-align:left;';
$td  = 'padding:9px 8px;border-bottom:1px solid #dfe7ee;vertical-align:top;font-size:12.5px;';
$units = \App\Models\SupplierProductModel::UNITS;
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php if (trim((string) $message) !== ''): ?>
    <p style="margin:0 0 20px;"><?= nl2br(esc($message)) ?></p>
<?php endif ?>

<div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Purchase order</div>
<div style="font-size:20px;font-weight:bold;margin-bottom:2px;"><?= esc($order['po_number']) ?></div>
<div style="font-size:12px;color:#64768a;margin-bottom:16px;">To <?= esc($supplier['name']) ?><?= $supplier['contact_name'] ? ' (' . esc($supplier['contact_name']) . ')' : '' ?> · Issued <?= date('F j, Y', strtotime((string) $order['created_at'])) ?></div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <th style="<?= $th ?>">Product</th><th style="<?= $th ?>">Code</th>
        <th style="<?= $th ?>text-align:right;">Qty</th><th style="<?= $th ?>text-align:right;">Unit price</th><th style="<?= $th ?>text-align:right;">Total</th>
    </tr>
    <?php foreach ($items as $i): ?>
        <tr>
            <td style="<?= $td ?>font-weight:bold;"><?= esc($i['name']) ?></td>
            <td style="<?= $td ?>"><?= esc($i['sku'] ?: '—') ?></td>
            <td style="<?= $td ?>text-align:right;white-space:nowrap;"><?= $q($i['quantity']) ?> <?= esc($units[$i['unit']] ?? $i['unit']) ?></td>
            <td style="<?= $td ?>text-align:right;"><?= $m($i['price']) ?></td>
            <td style="<?= $td ?>text-align:right;font-weight:bold;"><?= $m($i['quantity'] * $i['price']) ?></td>
        </tr>
    <?php endforeach ?>
    <tr>
        <td colspan="4" style="padding:10px 8px;text-align:right;font-weight:bold;">Order total</td>
        <td style="padding:10px 8px;text-align:right;font-weight:bold;font-size:15px;"><?= $m($order['total']) ?></td>
    </tr>
</table>

<?php if (trim((string) $order['notes']) !== ''): ?>
    <div style="margin-top:16px;padding:12px 14px;background:#f5f9fc;border:1px solid #dfe7ee;border-radius:10px;font-size:12.5px;">
        <strong>Notes</strong><br><?= nl2br(esc($order['notes'])) ?>
    </div>
<?php endif ?>
<?php if ($files): ?>
    <p style="margin:16px 0 0;font-size:12px;color:#64768a;">Attached: <?= esc(implode(', ', array_column($files, 'name'))) ?></p>
<?php endif ?>
<p style="margin:18px 0 0;font-size:11px;color:#64768a;">Please reference <?= esc($order['po_number']) ?> on your confirmation, invoice and delivery documents.</p>
<?= $this->endSection() ?>
