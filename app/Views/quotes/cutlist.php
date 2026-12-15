<?php
use App\Models\QuoteModel;

helper('branding');

$company  = gt_setting('app_name', 'Glass Trust');
$cStreet  = gt_setting('company_address');
$cCity    = trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))])));
$cPhone   = gt_setting('company_phone');
$cEmail   = gt_setting('company_email');
$date     = static fn ($d) => $d ? date('F j, Y', strtotime($d)) : '—';

$cust        = QuoteModel::customer($quote, $client);
$totalPieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
$totalSqft   = array_sum(array_map(static fn ($i) => (float) $i['area_sqft'] * (int) $i['quantity'], $items));
$embed       = ! empty($embed);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cut list <?= esc($quote['po_number']) ?> · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= base_url('assets/css/cutlist.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/cutlist.css') ?>" rel="stylesheet">
</head>
<body class="<?= $embed ? 'embed' : '' ?>">
<div class="bar">
    <span>Order cut list · <?= esc($quote['po_number']) ?></span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <button class="btn" onclick="window.close()">Close</button>
</div>

<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="co">
            <strong><?= esc($company) ?></strong>
            <?php if ($cStreet): ?><div><?= esc($cStreet) ?></div><?php endif ?>
            <?php if ($cCity): ?><div><?= esc($cCity) ?></div><?php endif ?>
            <?php if ($cPhone): ?><div>Tel: <?= esc($cPhone) ?></div><?php endif ?>
            <?php if ($cEmail): ?><div><?= esc($cEmail) ?></div><?php endif ?>
        </div>
    </header>

    <div class="head">
        <div>
            <h1>Order cut list</h1>
            <div class="po">PO <b><?= esc($quote['po_number']) ?></b></div>
            <div class="po-code"><?= \App\Libraries\Barcode::svg((string) $quote['po_number'], 1.5, 40) ?></div>
        </div>
        <dl class="meta">
            <dt>Quote date</dt><dd><?= $date($quote['quote_date']) ?></dd>
            <dt>Printed</dt><dd><?= date('M j, Y g:i A') ?></dd>
            <dt>Pieces</dt><dd><?= (int) $totalPieces ?> (<?= count($items) ?> line<?= count($items) === 1 ? '' : 's' ?>)</dd>
        </dl>
    </div>

    <section class="cards">
        <div class="card">
            <h2>Customer</h2>
            <div class="name"><?= esc($cust['name']) ?></div>
            <?php if ($cust['company'] !== ''): ?><div><?= esc($cust['company']) ?></div><?php endif ?>
            <?php if ($cust['phone']): ?><div class="muted">Tel: <?= esc($cust['phone']) ?></div><?php endif ?>
        </div>
        <div class="card">
            <h2>Project</h2>
            <div class="name"><?= esc($quote['project_name'] ?: '—') ?></div>
            <?php if ($quote['job_address']): ?><div class="muted"><?= esc($quote['job_address']) ?></div><?php endif ?>
        </div>
    </section>

    <?= view('quotes/_cut_items', ['items' => $items]) ?>

    <div class="totals-line">
        <span>Pieces <b><?= (int) $totalPieces ?></b></span>
        <span>Area <b><?= number_format($totalSqft, 2) ?> sq ft</b></span>
        <?php if ((float) $quote['total_weight'] > 0): ?><span>Weight <b><?= number_format((float) $quote['total_weight'], 2) ?> lb</b></span><?php endif ?>
    </div>


    <footer class="doc">
        <div>Measures are in inches (width &times; height).</div>
        <div><?= esc($company) ?><?= $cPhone ? ' · ' . esc($cPhone) : '' ?></div>
    </footer>
</main>

<script src="<?= base_url('assets/js/sheet-draw.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/sheet-draw.js') ?>"></script>
<script>
document.querySelectorAll('.cut-draw[data-sheet]').forEach(function (el) { GTSheet.render(el, JSON.parse(el.dataset.sheet)); });
</script>
</body>
</html>
