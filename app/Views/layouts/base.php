<?php helper('branding'); ?>
<!doctype html>
<html lang="en">
<head>
    <script>try { var t = localStorage.getItem('gt-theme'); if (t) document.documentElement.setAttribute('data-bs-theme', t); } catch (e) {}</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= isset($title) ? esc($title) . ' · ' : '' ?><?= esc(gt_setting('app_name', 'Glass Trust')) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/glassthrow.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/glassthrow.css') ?>" rel="stylesheet">
</head>
<body class="<?= session('user_id') ? 'gt-app' : 'gt-auth' ?>">
<?= $this->renderSection('body') ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
