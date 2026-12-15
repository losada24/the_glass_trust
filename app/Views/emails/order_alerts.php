<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<?php
// Order alerts (Settings → Lead times): new API orders, orders due soon and overdue orders.
$colors = ['late' => ['#c0392b', '#fde4e1'], 'soon' => ['#b45309', '#fef3c7'], 'new' => ['#1a8bb0', '#e3f2f8']];
?>
<h2 style="margin:0 0 6px;font-size:20px;"><?= esc($heading) ?></h2>
<p style="margin:0 0 16px;color:#64768a;"><?= esc($intro) ?></p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13.5px;">
    <?php foreach ($rows as $r): [$fg, $bg] = $colors[$r['state']] ?? $colors['new']; ?>
    <tr>
        <td style="padding:10px 12px;border-bottom:1px solid #dfe7ee;">
            <span style="display:inline-block;padding:2px 8px;border-radius:999px;background:<?= $bg ?>;color:<?= $fg ?>;font-size:11px;font-weight:bold;"><?= esc($r['tag']) ?></span>
            <strong style="margin-left:6px;"><?= esc($r['title']) ?></strong><br>
            <span style="color:#64768a;"><?= esc($r['body']) ?></span>
        </td>
        <td align="right" style="padding:10px 12px;border-bottom:1px solid #dfe7ee;white-space:nowrap;">
            <a href="<?= esc($r['link'], 'attr') ?>" style="color:#1a8bb0;font-weight:bold;text-decoration:none;">Open</a>
        </td>
    </tr>
    <?php endforeach ?>
</table>
<p style="margin:16px 0 0;font-size:12px;color:#64768a;">Lead times and who gets these emails are set in Settings → Lead times.</p>
<?= $this->endSection() ?>
