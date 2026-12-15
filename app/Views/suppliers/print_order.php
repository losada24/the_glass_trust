<?php
helper('branding');

$company   = gt_setting('app_name', 'Glass Trust');
$tagline   = gt_setting('tagline');
$cStreet   = gt_setting('company_address');
$cCityLine = trim(implode(', ', array_filter([
    gt_setting('company_city'),
    trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip')),
])));
$cCountry  = gt_setting('company_country');
$cPhone    = gt_setting('company_phone');
$cEmail    = gt_setting('company_email');
$units = \App\Models\SupplierProductModel::UNITS;
$m     = static fn ($n) => '$' . number_format((float) $n, 2);
$q     = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?> · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #0e1c29; --muted: #64768a; --line: #dfe7ee; --teal: #1a8bb0; --teal-dark: #0f6e8c; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #eef3f9; color: var(--ink); font: 14px/1.45 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; }

        .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 10px; padding: 12px 24px; background: rgba(255, 255, 255, .92); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        .bar span { margin-right: auto; font-weight: 600; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border: 1px solid var(--line); border-radius: 10px; background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.primary { color: #fff; border: 0; background: linear-gradient(135deg, #22b4d9, var(--teal-dark)); box-shadow: 0 6px 16px rgba(26, 139, 176, .35); }

        .sheet { max-width: 880px; margin: 24px auto; padding: 44px 48px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(15, 60, 90, .12); }

        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 22px; border-bottom: 3px solid var(--teal); }
        header.doc img { display: block; height: 82px; width: auto; max-width: 280px; object-fit: contain; }
        .co { text-align: right; font-size: 12.5px; color: var(--muted); }
        .co strong { display: block; margin-bottom: 2px; font-size: 16px; color: var(--ink); }
        .co div + div { margin-top: 1px; }

        .title { display: flex; justify-content: space-between; align-items: flex-end; margin: 26px 0 18px; }
        .title h1 { margin: 0; font-size: 26px; font-weight: 700; letter-spacing: -.02em; }
        .title .date { color: var(--muted); font-size: 12.5px; text-align: right; }

        .client { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 32px; padding: 16px 18px; margin-bottom: 22px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; }
        .client h2 { grid-column: 1 / -1; margin: 0 0 2px; font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .client .name { font-size: 16px; font-weight: 700; }
        .client .muted { color: var(--muted); }

        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { padding: 10px 12px; text-align: left; font-size: 10.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, var(--teal), var(--teal-dark)); }
        th:first-child { border-radius: 10px 0 0 10px; } th:last-child { border-radius: 0 10px 10px 0; }
        td { padding: 10px 12px; border-bottom: 1px solid var(--line); vertical-align: top; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        tbody tr:nth-child(even) td { background: #fafcfe; }
        .r { text-align: right; white-space: nowrap; }
        .glass { font-weight: 600; }
        .desc { color: var(--muted); font-size: 12px; }
        .price { font-weight: 700; font-size: 15px; font-variant-numeric: tabular-nums; }
        .empty { padding: 36px; text-align: center; color: var(--muted); }

        footer.doc { margin-top: 26px; padding-top: 14px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 16px; color: var(--muted); font-size: 11.5px; }

        @page { size: letter; margin: 14mm 12mm; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; }
        }
        @media (max-width: 640px) { .sheet { padding: 24px 18px; } header.doc { flex-direction: column; } .co { text-align: left; } .client { grid-template-columns: 1fr; } }
        .notes { margin-top: 18px; padding: 12px 14px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; white-space: pre-line; }
        .notes h2, .files h2 { margin: 0 0 4px; font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .files { margin-top: 14px; color: var(--muted); font-size: 12.5px; }
        .tot td { border-bottom: 0; font-weight: 700; font-size: 15px; background: #fff !important; }
    </style>
</head>
<body>
<div class="bar">
    <span>Purchase order preview</span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <button class="btn" onclick="window.close()">Close</button>
</div>

<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="co">
            <strong><?= esc($company) ?></strong>
            <?php if ($tagline): ?><div><?= esc($tagline) ?></div><?php endif ?>
            <?php if ($cStreet): ?><div><?= esc($cStreet) ?></div><?php endif ?>
            <?php if ($cCityLine): ?><div><?= esc($cCityLine) ?></div><?php endif ?>
            <?php if ($cCountry): ?><div><?= esc($cCountry) ?></div><?php endif ?>
            <?php if ($cPhone): ?><div>Tel: <?= esc($cPhone) ?></div><?php endif ?>
            <?php if ($cEmail): ?><div><?= esc($cEmail) ?></div><?php endif ?>
        </div>
    </header>

    <div class="title">
        <h1>Purchase Order <?= esc($order['po_number']) ?></h1>
        <div class="date">Issued <?= date('F j, Y', strtotime((string) $order['created_at'])) ?><?php if (! empty($order['sent_at'])): ?><br>Sent <?= date('M j, Y g:i A', strtotime((string) $order['sent_at'])) ?><?php endif ?></div>
    </div>

    <section class="client">
        <h2>Supplier</h2>
        <div>
            <div class="name"><?= esc($supplier['name']) ?></div>
            <?php if ($supplier['contact_name']): ?><div><?= esc($supplier['contact_name']) ?></div><?php endif ?>
            <?php if ($supplier['address']): ?><div class="muted"><?= esc($supplier['address']) ?></div><?php endif ?>
        </div>
        <div>
            <div><?= esc($supplier['email']) ?></div>
            <?php if ($supplier['phone']): ?><div>Tel: <?= esc($supplier['phone']) ?></div><?php endif ?>
        </div>
    </section>

    <table>
        <thead>
            <tr><th>Product</th><th>Code</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Total</th></tr>
        </thead>
        <tbody>
        <?php foreach ($items as $i): ?>
            <tr>
                <td class="glass"><?= esc($i['name']) ?></td>
                <td><?= esc($i['sku'] ?: '—') ?></td>
                <td class="r"><?= $q($i['quantity']) ?> <?= esc($units[$i['unit']] ?? $i['unit']) ?></td>
                <td class="r"><?= $m($i['price']) ?></td>
                <td class="r price"><?= $m($i['quantity'] * $i['price']) ?></td>
            </tr>
        <?php endforeach ?>
            <tr class="tot"><td colspan="4" class="r">Order total</td><td class="r"><?= $m($order['total']) ?></td></tr>
        </tbody>
    </table>

    <?php if (trim((string) $order['notes']) !== ''): ?>
        <div class="notes"><h2>Notes</h2><?= esc($order['notes']) ?></div>
    <?php endif ?>
    <?php if ($files): ?>
        <div class="files"><h2>Attached files</h2><?= esc(implode(' · ', array_column($files, 'name'))) ?></div>
    <?php endif ?>

    <footer class="doc">
        <div>Please reference <?= esc($order['po_number']) ?> on your confirmation, invoice and delivery documents.</div>
        <div><?= esc($company) ?><?= $cPhone ? ' · ' . esc($cPhone) : '' ?><?= $cEmail ? ' · ' . esc($cEmail) : '' ?></div>
    </footer>
</main>
</body>
</html>
