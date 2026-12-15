<?php
use App\Models\QuoteModel;

helper('branding');

$company  = gt_setting('app_name', 'Glass Trust');
$tagline  = gt_setting('tagline');
$cStreet  = gt_setting('company_address');
$cCity    = trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))])));
$cCountry = gt_setting('company_country');
$cPhone   = gt_setting('company_phone');
$cEmail   = gt_setting('company_email');

$t    = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
$dim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$m    = static fn ($n) => '$' . number_format((float) $n, 2);
$date = static fn ($d) => $d ? date('F j, Y', strtotime($d)) : '—';

// Customer: a saved client, or the walk-in typed on the quote.
if ($client) {
    $cust = [
        'name' => $client['name'], 'company' => $client['company'], 'phone' => $client['phone'] ?: $client['mobile'], 'email' => $client['email'],
        'lines' => array_filter([$client['address'], trim(implode(', ', array_filter([$client['city'], trim(($client['state'] ?? '') . ' ' . ($client['zip'] ?? ''))])))]),
        'exempt' => (int) $client['tax_exempt'] === 1, 'taxId' => $client['tax_id'],
    ];
} else {
    $cust = [
        'name' => $quote['walkin_name'], 'company' => (string) $quote['walkin_company'], 'phone' => $quote['walkin_phone'], 'email' => $quote['walkin_email'],
        'lines' => array_filter([$quote['walkin_address']]),
        'exempt' => (int) $quote['walkin_tax_exempt'] === 1, 'taxId' => $quote['walkin_tax_id'],
    ];
}
$totalPieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
$totalSqft   = array_sum(array_map(static fn ($i) => (float) $i['area_sqft'] * (int) $i['quantity'], $items));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?> · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #0e1c29; --muted: #64768a; --line: #dfe7ee; --teal: #1a8bb0; --teal-dark: #0f6e8c; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #eef3f9; color: var(--ink); font: 13.5px/1.45 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; }

        .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 10px; padding: 12px 24px; background: rgba(255, 255, 255, .92); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        .bar span { margin-right: auto; font-weight: 600; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border: 1px solid var(--line); border-radius: 10px; background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.primary { color: #fff; border: 0; background: linear-gradient(135deg, #22b4d9, var(--teal-dark)); box-shadow: 0 6px 16px rgba(26, 139, 176, .35); }

        .sheet { max-width: 920px; margin: 24px auto; padding: 44px 48px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(15, 60, 90, .12); }

        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 20px; border-bottom: 3px solid var(--teal); }
        header.doc img { display: block; height: 78px; width: auto; max-width: 270px; object-fit: contain; }
        .co { text-align: right; font-size: 12px; color: var(--muted); }
        .co strong { display: block; margin-bottom: 2px; font-size: 15px; color: var(--ink); }

        .head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; margin: 22px 0 16px; }
        .head h1 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
        .head .po { margin-top: 2px; font-size: 13px; color: var(--muted); }
        .head .po b { color: var(--teal-dark); font-size: 17px; letter-spacing: .02em; }
        .meta { display: grid; grid-template-columns: auto auto; gap: 2px 18px; font-size: 12px; text-align: right; }
        .meta dt { color: var(--muted); } .meta dd { margin: 0; font-weight: 600; }

        .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 20px; }
        .card { padding: 14px 16px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; }
        .card h2 { margin: 0 0 4px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .card .name { font-size: 15px; font-weight: 700; }
        .card .muted { color: var(--muted); }
        .tag { display: inline-block; margin-top: 4px; padding: 1px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; color: #12794a; background: #e1f7ea; }

        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { padding: 9px 10px; text-align: left; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, var(--teal), var(--teal-dark)); }
        th:first-child { border-radius: 10px 0 0 10px; } th:last-child { border-radius: 0 10px 10px 0; }
        td { padding: 9px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        tbody tr:nth-child(even) td { background: #fafcfe; }
        .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .mark { font-weight: 700; color: var(--teal-dark); }
        .glass { font-weight: 600; }
        .uid { margin-top: 2px; font: 600 10px/1.2 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: var(--muted); white-space: nowrap; }
        .desc { color: var(--muted); font-size: 11.5px; }
        .amt { font-weight: 700; }
        /* Fixed column widths: the glass description gets the widest column; Mark / ID, Reference and Size wrap. */
        table.items { table-layout: fixed; }
        .items th, .items td { padding-left: 6px; padding-right: 6px; }
        .items th.r { white-space: normal; }
        .items .c-n { width: 3.5%; } .items .c-mark { width: 11.5%; } .items .c-ref { width: 12%; } .items .c-glass { width: 27.5%; }
        .items .c-size { width: 13.5%; } .items .c-qty { width: 4.5%; } .items .c-sqft { width: 7.5%; } .items .c-price { width: 8%; } .items .c-amt { width: 12%; }
        .items td.c-mark, .items td.c-ref { overflow-wrap: anywhere; }
        .items td.c-ref { font-size: 12.5px; }
        .items td.c-size { white-space: normal; }
        @media (max-width: 700px) { table.items { table-layout: auto; } }

        .bottom { display: grid; grid-template-columns: 1fr 300px; gap: 28px; margin-top: 18px; align-items: start; }
        .totals { padding: 14px 16px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; break-inside: avoid; }
        .totals div { display: flex; justify-content: space-between; padding: 3px 0; font-variant-numeric: tabular-nums; }
        .totals .muted { color: var(--muted); }
        .totals .grand { margin-top: 8px; padding-top: 10px; border-top: 2px solid var(--teal); font-size: 20px; font-weight: 800; letter-spacing: -.02em; }
        .totals .grand span:first-child { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; align-self: center; color: var(--muted); }
        h3 { margin: 0 0 4px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .terms { white-space: pre-line; color: #3d5466; font-size: 12px; }
        .note { margin-top: 10px; color: var(--muted); font-size: 11px; }

        .sign { display: grid; grid-template-columns: 1fr 1fr 160px; gap: 28px; margin-top: 44px; align-items: end; break-inside: avoid; }
        .sign .v { display: flex; align-items: flex-end; gap: 12px; min-height: 18px; padding: 0 2px 4px; font-size: 13px; font-weight: 600; color: var(--ink); }
        .sign .v img { height: 46px; width: auto; max-width: 170px; object-fit: contain; }
        .sign .l { padding-top: 6px; border-top: 1px solid var(--ink); font-size: 11px; color: var(--muted); }

        footer.doc { margin-top: 26px; padding-top: 12px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 16px; color: var(--muted); font-size: 11px; }

        @page { size: letter; margin: 13mm 12mm; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; }
        }
        @media (max-width: 700px) { .sheet { padding: 22px 16px; } header.doc, .head, .bottom, .cards { grid-template-columns: 1fr; flex-direction: column; align-items: flex-start; } .co, .meta { text-align: left; } }
    </style>
</head>
<body>
<div class="bar">
    <span>Quote <?= esc($quote['po_number']) ?> · print preview</span>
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
            <?php if ($cCity): ?><div><?= esc($cCity) ?></div><?php endif ?>
            <?php if ($cCountry): ?><div><?= esc($cCountry) ?></div><?php endif ?>
            <?php if ($cPhone): ?><div>Tel: <?= esc($cPhone) ?></div><?php endif ?>
            <?php if ($cEmail): ?><div><?= esc($cEmail) ?></div><?php endif ?>
        </div>
    </header>

    <div class="head">
        <div>
            <h1>Quote</h1>
            <div class="po">PO <b><?= esc($quote['po_number']) ?></b></div>
            <?php if (! empty($quote['super_rush'])): ?><div style="display:inline-block;margin-top:6px;padding:2px 10px;border-radius:4px;background:#c0262d;color:#fff;font-weight:bold;letter-spacing:.08em;font-size:12px;">SUPER RUSH</div><?php endif ?>
        </div>
        <dl class="meta">
            <dt>Date</dt><dd><?= $date($quote['quote_date']) ?></dd>
            <dt>Valid until</dt><dd><?= $date($quote['valid_until']) ?></dd>
            <dt>Status</dt><dd><?= esc(QuoteModel::STATUSES[$quote['status']] ?? $quote['status']) ?></dd>
        </dl>
    </div>

    <section class="cards">
        <div class="card">
            <h2>Customer</h2>
            <div class="name"><?= esc($cust['name']) ?></div>
            <?php if ($cust['company'] !== ''): ?><div><?= esc($cust['company']) ?></div><?php endif ?>
            <?php foreach ($cust['lines'] as $l): ?><div class="muted"><?= esc($l) ?></div><?php endforeach ?>
            <?php if ($cust['phone']): ?><div class="muted">Tel: <?= esc($cust['phone']) ?></div><?php endif ?>
            <?php if ($cust['email']): ?><div class="muted"><?= esc($cust['email']) ?></div><?php endif ?>
            <?php if ($cust['exempt']): ?><span class="tag">Tax exempt<?= $cust['taxId'] ? ' · ' . esc($cust['taxId']) : '' ?></span><?php endif ?>
        </div>
        <div class="card">
            <h2>Project</h2>
            <div class="name"><?= esc($quote['project_name'] ?: '—') ?></div>
            <?php if ($quote['job_address']): ?><div class="muted"><?= esc($quote['job_address']) ?></div><?php endif ?>
            <div class="muted" style="margin-top:6px"><?= (int) $totalPieces ?> piece<?= $totalPieces === 1 ? '' : 's' ?> · <?= number_format($totalSqft, 2) ?> sq ft<?= (float) $quote['total_weight'] > 0 ? ' · ' . number_format((float) $quote['total_weight'], 2) . ' lb' : '' ?></div>
        </div>
    </section>

    <table class="items">
        <thead>
            <tr><th class="c-n">#</th><th class="c-mark">Mark / ID</th><th class="c-ref">Reference</th><th class="c-glass">Glass</th><th class="r c-size">Size (in)</th><th class="r c-qty">Qty</th><th class="r c-sqft">Sq ft</th><th class="r c-price">Price / sq ft</th><th class="r c-amt">Amount</th></tr>
        </thead>
        <tbody>
        <?php foreach ($items as $n => $i): ?>
            <tr>
                <td><?= $n + 1 ?></td>
                <td class="mark c-mark"><?= str_replace(',', ',<wbr>', esc($i['mark'] ?: '—')) ?><div class="uid"><?= esc($i['uid']) ?></div></td>
                <td class="c-ref"><?= str_replace(',', ',<wbr>', esc(($i['reference'] ?? '') ?: '—')) ?></td>
                <td class="c-glass">
                    <div class="glass"><?= esc($i['glass_label']) ?></div>
                    <?php if ($i['description']): ?><div class="desc"><?= esc($i['description']) ?></div><?php endif ?>
                </td>
                <td class="r c-size"><?= $dim($i['width']) ?>&Prime; &times; <?= $dim($i['height']) ?>&Prime;</td>
                <td class="r"><?= (int) $i['quantity'] ?></td>
                <td class="r"><?= number_format((float) $i['area_sqft'] * (int) $i['quantity'], 2) ?></td>
                <td class="r"><?= $m($i['price_sqft']) ?></td>
                <td class="r amt"><?= $m($i['line_total']) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>

    <div class="bottom">
        <div>
            <?php if ($quote['terms']): ?>
                <h3>Terms</h3>
                <div class="terms"><?= esc($quote['terms']) ?></div>
            <?php endif ?>
            <div class="note">Square feet are billed with each dimension rounded up to the next whole inch.</div>
        </div>
        <div class="totals">
            <div><span class="muted">Subtotal</span><span><?= $m($quote['subtotal']) ?></span></div>
            <?php if ((float) $quote['discount_amount'] > 0): ?>
                <div><span class="muted">Discount (<?= $t($quote['discount_percent']) ?>%)</span><span>&minus;<?= $m($quote['discount_amount']) ?></span></div>
            <?php endif ?>
            <div><span class="muted"><?= $cust['exempt'] ? 'Sales tax (exempt)' : 'Sales tax (' . $t($quote['tax_percent']) . '%)' ?></span><span><?= $m($quote['tax_amount']) ?></span></div>
            <?php if ((float) $quote['delivery_price'] > 0): ?>
                <div><span class="muted">Delivery</span><span><?= $m($quote['delivery_price']) ?></span></div>
            <?php endif ?>
            <?php if ((float) $quote['extra_amount'] > 0): ?>
                <div><span class="muted"><?= esc($quote['extra_label'] ?: 'Extra charge') ?></span><span><?= $m($quote['extra_amount']) ?></span></div>
            <?php endif ?>
            <div class="grand"><span>Total</span><span><?= $m($quote['total']) ?></span></div>
        </div>
    </div>

    <?php
    // Filled in after the customer signs ("Pass to order" → Signature → acceptance details).
    $signed = $quote['sign_status'] === 'signed' && $quote['signature_file'];
    // Once signed, empty details default to the signer, the quote's PO and the day it was signed.
    $accName = $quote['accept_name'] ?: ($signed ? (string) $quote['signer_name'] : '');
    $accRef  = $quote['accept_reference'] ?: ($signed ? (string) $quote['po_number'] : '');
    $accDate = $quote['accept_date'] ?: ($signed ? (string) $quote['signed_at'] : '');
    ?>
    <div class="sign">
        <div>
            <div class="v">
                <?php if ($signed): ?><img src="<?= site_url("quotes/{$quote['id']}/signature") ?>?v=<?= esc(strtotime((string) $quote['signed_at']), 'attr') ?>" alt="Signature"><?php endif ?>
                <span><?= esc($accName) ?></span>
            </div>
            <div class="l">Accepted by (name &amp; signature)</div>
        </div>
        <div><div class="v"><?= esc($accRef) ?></div><div class="l">PO / reference</div></div>
        <div><div class="v"><?= $accDate ? esc(date('F j, Y', strtotime($accDate))) : '' ?></div><div class="l">Date</div></div>
    </div>

    <footer class="doc">
        <div>Thank you for your business.</div>
        <div><?= esc($company) ?><?= $cPhone ? ' · ' . esc($cPhone) : '' ?><?= $cEmail ? ' · ' . esc($cEmail) : '' ?></div>
    </footer>
</main>
</body>
</html>
