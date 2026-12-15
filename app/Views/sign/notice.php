<?php helper('branding'); ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?> · <?= esc(gt_setting('app_name', 'Glass Trust')) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; background: radial-gradient(700px 460px at 12% 8%, rgba(34, 180, 217, .3), transparent 62%), #eef4fa; font: 15px/1.5 'Inter', system-ui, sans-serif; color: #0e1c29; }
        .box { width: 100%; max-width: 440px; padding: 34px 30px; text-align: center; background: #fff; border-radius: 24px; box-shadow: 0 30px 80px rgba(15, 60, 90, .18); }
        .box img { height: 60px; max-width: 220px; object-fit: contain; margin-bottom: 18px; }
        .ic { display: grid; place-items: center; width: 64px; height: 64px; margin: 0 auto 14px; border-radius: 20px; font-size: 30px; color: #fff; background: linear-gradient(135deg, #22b4d9, #0f6e8c); }
        .ic.ok { background: linear-gradient(135deg, #34d399, #12794a); }
        h1 { margin: 0 0 8px; font-size: 22px; letter-spacing: -.02em; }
        p { margin: 0; color: #64768a; }
    </style>
</head>
<body>
    <div class="box">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc(gt_setting('app_name', 'Glass Trust')) ?>">
        <div class="ic <?= $ok ? 'ok' : '' ?>"><?= $ok ? '&#10003;' : '!' ?></div>
        <h1><?= esc($title) ?></h1>
        <p><?= esc($text) ?></p>
    </div>
</body>
</html>
