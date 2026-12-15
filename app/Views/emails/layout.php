<?php
helper('branding');
$company = gt_setting('app_name', 'Glass Trust');
$contact = array_filter([
    gt_setting('company_address'),
    trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))]))),
]);
$phone = gt_setting('company_phone');
$mail  = gt_setting('company_email');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($company) ?></title>
</head>
<body style="margin:0;padding:0;background:#eef3f9;font-family:Arial,Helvetica,sans-serif;color:#0e1c29;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f9;padding:24px 12px;">
<tr><td align="center">
    <table role="presentation" width="1200" cellpadding="0" cellspacing="0" style="max-width:1200px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;">
        <tr><td style="padding:24px 28px;border-bottom:3px solid #1a8bb0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td align="left" valign="middle">
                    <?php if (! empty($logoSrc)): ?><img src="<?= esc($logoSrc, 'attr') ?>" alt="<?= esc($company) ?>" height="56" style="display:block;height:56px;width:auto;border:0;"><?php else: ?>
                        <span style="font-size:22px;font-weight:bold;"><?= esc($company) ?></span><?php endif ?>
                </td>
                <td align="right" valign="middle" style="font-size:12px;line-height:1.5;color:#64768a;">
                    <strong style="color:#0e1c29;font-size:14px;"><?= esc($company) ?></strong><br>
                    <?php foreach ($contact as $l): ?><?= esc($l) ?><br><?php endforeach ?>
                    <?php if ($phone): ?>Tel: <?= esc($phone) ?><br><?php endif ?>
                    <?php if ($mail): ?><?= esc($mail) ?><?php endif ?>
                </td>
            </tr></table>
        </td></tr>
        <tr><td style="padding:26px 28px;font-size:14px;line-height:1.55;">
            <?= $this->renderSection('content') ?>
        </td></tr>
        <tr><td style="padding:16px 28px;background:#f5f9fc;border-top:1px solid #dfe7ee;font-size:11.5px;color:#64768a;">
            <?= esc($company) ?><?= $phone ? ' · ' . esc($phone) : '' ?><?= $mail ? ' · ' . esc($mail) : '' ?>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
