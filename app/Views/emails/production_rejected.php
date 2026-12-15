<?php
$m = static fn ($n) => '$' . number_format((float) $n, 2);
$pieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
$first  = explode(' ', trim((string) ($name ?? '')))[0] ?? '';
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<p style="margin:0 0 20px;">Hello <?= esc($first !== '' ? $first : 'there') ?>,<br><br>We are sorry to let you know that your order <strong><?= esc($quote['po_number']) ?></strong>, sent to production on <?= esc($requestedAt) ?>, has been <strong style="color:#c0392b;">rejected</strong> and will not be produced. If you have any questions, or would like to send a corrected order, please reply to this email or contact us.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;background:#fdf3f2;border:1px solid #f1c9c4;border-radius:10px;">
    <tr><td style="padding:16px 18px;font-size:13px;line-height:1.6;">
        <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#c0392b;font-weight:bold;">Order rejected</div>
        <div style="font-size:22px;font-weight:bold;"><?= esc($quote['po_number']) ?></div>
        <?php if (! empty($quote['project_name'])): ?><div style="color:#64768a;"><?= esc($quote['project_name']) ?></div><?php endif ?>
        <?php if (! empty($quote['accept_reference'])): ?><div>Reference: <strong><?= esc($quote['accept_reference']) ?></strong></div><?php endif ?>
        <div style="margin-top:6px;"><?= (int) $pieces ?> piece<?= $pieces === 1 ? '' : 's' ?> · Total <strong><?= $m($quote['total']) ?></strong></div>
    </td></tr>
</table>
<?php $refs = array_values(array_filter($items, static fn ($i) => trim((string) ($i['reference'] ?? '')) !== '')); ?>
<?php if ($refs): // the reference of each line, so the customer knows which pieces were rejected ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;border-collapse:collapse;font-size:13px;">
    <tr style="background:#f4f6f8;color:#64768a;font-size:11px;text-transform:uppercase;letter-spacing:.05em;">
        <th align="left" style="padding:8px 10px;border-bottom:1px solid #dde3e8;">Mark</th>
        <th align="left" style="padding:8px 10px;border-bottom:1px solid #dde3e8;">Reference</th>
        <th align="left" style="padding:8px 10px;border-bottom:1px solid #dde3e8;">Size</th>
        <th align="right" style="padding:8px 10px;border-bottom:1px solid #dde3e8;">Qty</th>
    </tr>
    <?php foreach ($refs as $i): ?>
    <tr>
        <td style="padding:7px 10px;border-bottom:1px solid #eef1f4;"><?= esc((string) $i['mark']) ?></td>
        <td style="padding:7px 10px;border-bottom:1px solid #eef1f4;font-weight:bold;"><?= esc((string) $i['reference']) ?></td>
        <td style="padding:7px 10px;border-bottom:1px solid #eef1f4;white-space:nowrap;"><?= esc(rtrim(rtrim(number_format((float) $i['width'], 3, '.', ''), '0'), '.')) ?>" × <?= esc(rtrim(rtrim(number_format((float) $i['height'], 3, '.', ''), '0'), '.')) ?>"</td>
        <td align="right" style="padding:7px 10px;border-bottom:1px solid #eef1f4;"><?= (int) $i['quantity'] ?></td>
    </tr>
    <?php endforeach ?>
</table>
<?php endif ?>
<?= $this->endSection() ?>
