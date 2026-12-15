<?php
use App\Models\QuoteModel;

$t = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
$dim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$m = static fn ($n) => '$' . number_format((float) $n, 2);
$d = static fn ($x) => $x ? date('F j, Y', strtotime($x)) : '—';
$th = 'padding:8px 8px;font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#ffffff;background:#1a8bb0;text-align:left;';
$td = 'padding:9px 8px;border-bottom:1px solid #dfe7ee;vertical-align:top;font-size:12.5px;';
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php if (trim((string) $message) !== ''): ?>
    <p style="margin:0 0 20px;"><?= nl2br(esc($message)) ?></p>
<?php endif ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:18px;">
    <tr>
        <td valign="top" style="font-size:12px;color:#64768a;">
            <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Quote</div>
            <div style="font-size:22px;font-weight:bold;color:#0e1c29;"><?= esc($quote['po_number']) ?></div>
            <?php if (! empty($quote['super_rush'])): ?><div style="display:inline-block;margin:4px 0;padding:2px 8px;background:#c0262d;color:#ffffff;font-weight:bold;font-size:11px;letter-spacing:.08em;">SUPER RUSH</div><?php endif ?>
            <div>Date <?= $d($quote['quote_date']) ?> · Valid until <?= $d($quote['valid_until']) ?></div>
        </td>
        <td valign="top" align="right" style="font-size:12.5px;line-height:1.5;">
            <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Prepared for</div>
            <strong><?= esc($cust['name']) ?></strong><br>
            <?php if ($cust['company'] !== ''): ?><?= esc($cust['company']) ?><br><?php endif ?>
            <?php foreach ($cust['lines'] as $l): ?><span style="color:#64768a;"><?= esc($l) ?></span><br><?php endforeach ?>
        </td>
    </tr>
</table>

<?php if ($quote['project_name'] || $quote['job_address']): ?>
    <p style="margin:0 0 16px;padding:10px 12px;background:#f5f9fc;border:1px solid #dfe7ee;border-radius:8px;font-size:12.5px;">
        <strong>Project:</strong> <?= esc($quote['project_name'] ?: '—') ?><?= $quote['job_address'] ? ' · ' . esc($quote['job_address']) : '' ?>
    </p>
<?php endif ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
    <tr>
        <th width="14%" style="<?= $th ?>width:14%;">Mark / ID</th><th width="15%" style="<?= $th ?>width:15%;">Reference</th><th width="44%" style="<?= $th ?>width:44%;">Glass</th><th style="<?= $th ?>text-align:right;">Size</th>
        <th style="<?= $th ?>text-align:right;">Qty</th><th style="<?= $th ?>text-align:right;">Sq ft</th><th style="<?= $th ?>text-align:right;">Amount</th>
    </tr>
    <?php foreach ($items as $i): ?>
        <tr>
            <td width="14%" style="<?= $td ?>width:14%;color:#0f6e8c;font-weight:bold;word-break:break-word;"><?= str_replace(',', ',<wbr>', esc($i['mark'] ?: '—')) ?><br><span style="font-family:Consolas,Menlo,monospace;font-size:10px;font-weight:normal;color:#64768a;white-space:nowrap;"><?= esc($i['uid']) ?></span></td>
            <td width="15%" style="<?= $td ?>width:15%;word-break:break-word;"><?= str_replace(',', ',<wbr>', esc(($i['reference'] ?? '') ?: '—')) ?></td>
            <td width="44%" style="<?= $td ?>width:44%;"><strong><?= esc($i['glass_label']) ?></strong><?php if ($i['description']): ?><br><span style="color:#64768a;font-size:11.5px;"><?= esc($i['description']) ?></span><?php endif ?></td>
            <td style="<?= $td ?>text-align:right;white-space:nowrap;"><?= $dim($i['width']) ?>&Prime; &times; <?= $dim($i['height']) ?>&Prime;</td>
            <td style="<?= $td ?>text-align:right;"><?= (int) $i['quantity'] ?></td>
            <td style="<?= $td ?>text-align:right;"><?= number_format((float) $i['area_sqft'] * (int) $i['quantity'], 2) ?></td>
            <td style="<?= $td ?>text-align:right;font-weight:bold;"><?= $m($i['line_total']) ?></td>
        </tr>
    <?php endforeach ?>
</table>

<table role="presentation" align="right" cellpadding="0" cellspacing="0" style="margin-top:14px;min-width:260px;font-size:13px;">
    <tr><td style="padding:3px 0;color:#64768a;">Subtotal</td><td align="right" style="padding:3px 0 3px 24px;"><?= $m($quote['subtotal']) ?></td></tr>
    <?php if ((float) $quote['discount_amount'] > 0): ?>
        <tr><td style="padding:3px 0;color:#64768a;">Discount (<?= $t($quote['discount_percent']) ?>%)</td><td align="right" style="padding:3px 0 3px 24px;">&minus;<?= $m($quote['discount_amount']) ?></td></tr>
    <?php endif ?>
    <tr><td style="padding:3px 0;color:#64768a;"><?= $cust['exempt'] ? 'Sales tax (exempt)' : 'Sales tax (' . $t($quote['tax_percent']) . '%)' ?></td><td align="right" style="padding:3px 0 3px 24px;"><?= $m($quote['tax_amount']) ?></td></tr>
    <?php if ((float) $quote['delivery_price'] > 0): ?>
        <tr><td style="padding:3px 0;color:#64768a;">Delivery</td><td align="right" style="padding:3px 0 3px 24px;"><?= $m($quote['delivery_price']) ?></td></tr>
    <?php endif ?>
    <?php if ((float) $quote['extra_amount'] > 0): ?>
        <tr><td style="padding:3px 0;color:#64768a;"><?= esc($quote['extra_label'] ?: 'Extra charge') ?></td><td align="right" style="padding:3px 0 3px 24px;"><?= $m($quote['extra_amount']) ?></td></tr>
    <?php endif ?>
    <tr><td style="padding:10px 0 0;border-top:2px solid #1a8bb0;font-weight:bold;text-transform:uppercase;font-size:11px;letter-spacing:.06em;color:#64768a;">Total</td>
        <td align="right" style="padding:10px 0 0 24px;border-top:2px solid #1a8bb0;font-size:20px;font-weight:bold;"><?= $m($quote['total']) ?></td></tr>
</table>
<div style="clear:both;"></div>

<?php if ($quote['terms']): ?>
    <div style="margin-top:28px;font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Terms</div>
    <div style="font-size:12px;color:#3d5466;white-space:pre-line;"><?= esc($quote['terms']) ?></div>
<?php endif ?>
<p style="margin:18px 0 0;font-size:11px;color:#64768a;">Square feet are billed with each dimension rounded up to the next whole inch.</p>
<?= $this->endSection() ?>
