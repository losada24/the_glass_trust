<?php
$m = static fn ($n) => '$' . number_format((float) $n, 2);
$pieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
?>
<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php if (trim((string) $message) !== ''): ?>
    <p style="margin:0 0 20px;"><?= nl2br(esc($message)) ?></p>
<?php else: ?>
    <p style="margin:0 0 20px;">Hello <?= esc(explode(' ', $cust['name'])[0] ?: 'there') ?>,<br><br>Please review your quote and the cut list, and sign it from your phone or computer so we can start your order.</p>
<?php endif ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;background:#f5f9fc;border:1px solid #dfe7ee;border-radius:10px;">
    <tr><td style="padding:16px 18px;font-size:13px;line-height:1.6;">
        <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#0f6e8c;font-weight:bold;">Quote</div>
        <div style="font-size:22px;font-weight:bold;"><?= esc($quote['po_number']) ?></div>
        <?php if ($quote['project_name']): ?><div style="color:#64768a;"><?= esc($quote['project_name']) ?></div><?php endif ?>
        <div style="margin-top:6px;"><?= (int) $pieces ?> piece<?= $pieces === 1 ? '' : 's' ?> · Total <strong><?= $m($quote['total']) ?></strong></div>
    </td></tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 14px;">
    <tr><td align="center" style="border-radius:10px;background:#1a8bb0;">
        <a href="<?= esc($link, 'attr') ?>" style="display:inline-block;padding:14px 34px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">Review &amp; sign</a>
    </td></tr>
</table>
<p style="margin:0 0 6px;text-align:center;font-size:12px;color:#64768a;">This link is personal and works for <?= (int) $days ?> days.</p>
<p style="margin:0;text-align:center;font-size:11px;color:#8a9bab;word-break:break-all;">If the button does not work, copy this address: <?= esc($link) ?></p>
<?= $this->endSection() ?>
