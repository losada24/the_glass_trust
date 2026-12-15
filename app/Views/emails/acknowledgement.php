<?php
$m = static fn ($n) => '$' . number_format((float) $n, 2);
$pieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php if (trim((string) $message) !== ''): ?>
    <p style="margin:0 0 20px;"><?= nl2br(esc($message)) ?></p>
<?php else: ?>
    <p style="margin:0 0 20px;">Hello <?= esc(explode(' ', $cust['name'])[0] ?: 'there') ?>,<br><br>Attached is the acknowledgement of your order. Please review every glass type, size and quantity, and let us know right away if anything needs to change.</p>
<?php endif ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;background:#f5f9fc;border:1px solid #dfe7ee;border-radius:10px;">
    <tr><td style="padding:16px 18px;font-size:13px;line-height:1.6;">
        <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Order acknowledgement</div>
        <div style="font-size:22px;font-weight:bold;"><?= esc($quote['po_number']) ?></div>
        <?php if ($quote['project_name']): ?><div style="color:#64768a;"><?= esc($quote['project_name']) ?></div><?php endif ?>
        <div style="margin-top:6px;"><?= (int) $pieces ?> piece<?= $pieces === 1 ? '' : 's' ?> · Total <strong><?= $m($quote['total']) ?></strong></div>
    </td></tr>
</table>
<p style="margin:0;font-size:12px;color:#64768a;">The full details are in the attached PDF.</p>
<?= $this->endSection() ?>
