<?php
use App\Libraries\Barcode;
use App\Models\QuoteItemModel;

helper('branding');

$company  = gt_setting('app_name', 'Glass Trust');
$cStreet  = gt_setting('company_address');
$cCity    = trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))])));
$cPhone   = gt_setting('company_phone');
$cEmail   = gt_setting('company_email');

$dim  = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$date = static fn ($d) => $d ? date('F j, Y', strtotime($d)) : '—';

// Customer: a saved client, or the walk-in typed on the quote.
if ($client) {
    $cust = [
        'name' => $client['name'], 'company' => $client['company'], 'phone' => $client['phone'] ?: ($client['mobile'] ?? ''), 'email' => $client['email'],
        'lines' => array_filter([$client['address'], trim(implode(', ', array_filter([$client['city'], trim(($client['state'] ?? '') . ' ' . ($client['zip'] ?? ''))])))]),
    ];
} else {
    $cust = [
        'name' => $quote['walkin_name'], 'company' => (string) $quote['walkin_company'], 'phone' => $quote['walkin_phone'], 'email' => $quote['walkin_email'],
        'lines' => array_filter([$quote['walkin_address']]),
    ];
}
$totalPieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
$totalWeight = array_sum(array_map(static fn ($i) => (float) $i['weight_lb'], $items));
$inRacks     = array_sum(array_map(static fn ($r) => (int) $r['pieces'], $racks));
$noRack      = max(0, array_sum(array_map(static fn ($i) => max(1, (int) $i['quantity']), $items)) - $inRacks);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Delivery <?= esc($order['order_number']) ?> · <?= esc($company) ?></title>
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

        .sheet { max-width: 920px; margin: 24px auto; padding: 40px 44px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(15, 60, 90, .12); }

        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 18px; border-bottom: 3px solid var(--teal); }
        header.doc img { display: block; height: 70px; width: auto; max-width: 250px; object-fit: contain; }
        .co { text-align: right; font-size: 12px; color: var(--muted); }
        .co strong { display: block; margin-bottom: 2px; font-size: 15px; color: var(--ink); }

        .head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; margin: 20px 0 14px; }
        .head h1 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
        .head .po { margin-top: 2px; font-size: 13px; color: var(--muted); }
        .head .po b { color: var(--teal-dark); font-size: 17px; letter-spacing: .02em; }
        .meta { display: grid; grid-template-columns: auto auto; gap: 2px 18px; font-size: 12px; text-align: right; }
        .meta dt { color: var(--muted); } .meta dd { margin: 0; font-weight: 600; }

        .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 18px; }
        .card { padding: 14px 16px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; }
        .card h2 { margin: 0 0 4px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .card .name { font-size: 15px; font-weight: 700; }
        .card .muted { color: var(--muted); }

        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { padding: 9px 7px; text-align: left; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, var(--teal), var(--teal-dark)); }
        th:first-child { border-radius: 10px 0 0 10px; } th:last-child { border-radius: 0 10px 10px 0; }
        td { padding: 10px 7px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .c { text-align: center; }
        .mark { font-weight: 700; color: var(--teal-dark); }
        .glass { font-weight: 600; }
        .desc { color: var(--muted); font-size: 11.5px; }
        .size { font-size: 15px; font-weight: 700; white-space: nowrap; }
        .code { text-align: center; white-space: nowrap; }
        .code svg { display: block; margin: 0 auto; }
        .code .uid { margin-top: 3px; font: 700 12px/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .08em; }
        .rk { width: 100px; }
        .glass { min-width: 120px; }
        /* The glass description gets the widest column; Mark and Reference give up room and wrap. */
        td.c-mark { width: 84px; overflow-wrap: break-word; }
        td.c-ref { width: 96px; overflow-wrap: break-word; font-size: 12.5px; }
        td.c-glass { min-width: 230px; }
        .rk span { display: inline-block; white-space: nowrap; margin: 1px 0; padding: 2px 7px; border-radius: 6px; background: #e3f3f8; color: var(--teal-dark); font-weight: 700; font-size: 12px; }
        .rk small { display: block; white-space: normal; color: var(--muted); font-size: 10.5px; }
        .rk .none { background: #fdf1e1; color: #a3620c; }
        .racks { margin-bottom: 18px; padding: 12px 16px; border: 1px solid var(--line); border-radius: 12px; break-inside: avoid; }
        .racks h2 { margin: 0 0 8px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .racks ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 8px 12px; margin: 0; padding: 0; list-style: none; }
        .racks li { display: flex; align-items: center; gap: 12px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 10px; break-inside: avoid; }
        .racks li .txt { flex: 1; min-width: 0; }
        .racks li .bc { text-align: center; }
        .racks li .bc svg { display: block; margin: 0 auto; }
        .racks li .bc div { margin-top: 2px; font: 700 11px/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .08em; }
        .racks li b { color: var(--teal-dark); font-size: 14px; }
        .racks li .codes { color: var(--muted); font: 600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .racks .warn { margin-top: 8px; color: #a3620c; font-weight: 600; font-size: 12px; }
        .check { display: inline-block; width: 20px; height: 20px; border: 2px solid var(--ink); border-radius: 5px; }

        .sum { display: flex; justify-content: flex-end; gap: 22px; margin-top: 12px; font-size: 13px; }
        .sum b { font-size: 15px; }

        .notes { margin-top: 16px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 12px; break-inside: avoid; }
        .notes h3 { margin: 0 0 4px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .notes .lines { min-height: 46px; white-space: pre-line; color: #3d5466; font-size: 12px; }

        .sign { display: grid; grid-template-columns: 1fr 1fr 150px; gap: 28px; margin-top: 46px; align-items: end; break-inside: avoid; }
        .sign .l { padding-top: 6px; border-top: 1px solid var(--ink); font-size: 11px; color: var(--muted); }

        footer.doc { margin-top: 24px; padding-top: 12px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 16px; color: var(--muted); font-size: 11px; }

        @page { size: letter; margin: 12mm; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; }
        }
        @media (max-width: 700px) { .sheet { padding: 22px 16px; } header.doc, .head, .cards { grid-template-columns: 1fr; flex-direction: column; align-items: flex-start; } .co, .meta { text-align: left; } }
    </style>
</head>
<body>
<div class="bar">
    <span>Delivery <?= esc($order['order_number']) ?> · print preview</span>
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
            <h1>Delivery ticket</h1>
            <div class="po">Order <b><?= esc($order['order_number']) ?></b> · PO <?= esc($quote['po_number']) ?></div>
        </div>
        <dl class="meta">
            <dt>Order date</dt><dd><?= $date($order['created_at']) ?></dd>
            <dt>Printed</dt><dd><?= date('F j, Y') ?></dd>
        </dl>
    </div>

    <section class="cards">
        <div class="card">
            <h2>Customer</h2>
            <div class="name"><?= esc($cust['name']) ?></div>
            <?php if ($cust['company'] !== ''): ?><div><?= esc($cust['company']) ?></div><?php endif ?>
            <?php foreach ($cust['lines'] as $l): ?><div class="muted"><?= esc($l) ?></div><?php endforeach ?>
            <?php if ($cust['phone']): ?><div class="muted">Tel: <?= esc($cust['phone']) ?></div><?php endif ?>
        </div>
        <div class="card">
            <h2>Deliver to</h2>
            <div class="name"><?= esc($quote['project_name'] ?: '—') ?></div>
            <div class="muted"><?= esc($quote['job_address'] ?: 'No job site address') ?></div>
        </div>
    </section>

    <section class="racks">
        <h2>Pick up from racks</h2>
        <?php if ($racks): ?>
            <ul>
            <?php foreach ($racks as $rk): ?>
                <li>
                    <div class="txt"><b><?= esc($rk['code']) ?></b><?= $rk['name'] !== '' ? ' · ' . esc($rk['name']) : '' ?> · <?= (int) $rk['pieces'] ?> pc<?= (int) $rk['pieces'] === 1 ? '' : 's' ?>
                        <div class="codes"><?= esc(implode(', ', array_map(static fn ($u, $n) => $n > 1 ? "{$u} ×{$n}" : $u, array_keys($rk['uids']), $rk['uids']))) ?></div></div>
                    <div class="bc"><?= Barcode::svg((string) $rk['code'], 1.3, 38) ?><div><?= esc($rk['code']) ?></div></div>
                </li>
            <?php endforeach ?>
            </ul>
        <?php else: ?>
            <div style="color: var(--muted)">No glass of this order is in a rack yet.</div>
        <?php endif ?>
        <?php if ($racks && $noRack > 0): ?><div class="warn"><?= $noRack ?> piece<?= $noRack === 1 ? ' is' : 's are' ?> not in a rack.</div><?php endif ?>
    </section>

    <table>
        <thead>
            <tr><th>#</th><th class="c-mark">Mark</th><th class="c-ref">Reference</th><th class="c-glass">Glass</th><th class="r">Size (in)</th><th class="r">Qty</th><th class="r">Weight</th><th>Rack</th><th class="c">Glass code</th><th class="c">OK</th></tr>
        </thead>
        <tbody>
        <?php foreach ($items as $n => $i): ?>
            <tr>
                <td><?= $n + 1 ?></td>
                <td class="mark c-mark"><?= str_replace(',', ',<wbr>', esc($i['mark'] ?: '—')) ?></td>
                <td class="c-ref"><?= str_replace(',', ',<wbr>', esc(($i['reference'] ?? '') ?: '—')) ?></td>
                <td class="c-glass"><div class="glass"><?= esc($i['glass_label']) ?></div><?php if ($i['description']): ?><div class="desc"><?= esc($i['description']) ?></div><?php endif ?><?php if (! empty($i['replaces_item_id'])): ?><div class="desc" style="color:#b42318;font-weight:700">&#8635; <?= esc(\App\Models\QuoteItemModel::replacementNote($i)) ?></div><?php endif ?></td>
                <td class="r size"><?= $dim($i['width']) ?>&Prime; &times; <?= $dim($i['height']) ?>&Prime;</td>
                <td class="r"><?= (int) $i['quantity'] ?></td>
                <td class="r"><?= number_format((float) $i['weight_lb'], 2) ?> lb</td>
                <td class="rk">
                    <?php $where = $placed[(int) $i['id']] ?? []; $qty = max(1, (int) $i['quantity']); $got = 0; ?>
                    <?php foreach ($where as $code => $units): $got += count($units); ?>
                        <span><?= esc($code) ?><?= count($where) > 1 || $qty > 1 ? ' ×' . count($units) : '' ?></span><?php if ($qty > 1 && count($units) < $qty): ?><small>pcs <?= esc(implode(', ', $units)) ?></small><?php endif ?>
                    <?php endforeach ?>
                    <?php if ($got < $qty): ?><span class="none"><?= $where ? ($qty - $got) . ' not in rack' : 'Not in rack' ?></span><?php endif ?>
                </td>
                <td class="code"><?= Barcode::svg((string) $i['uid']) ?><div class="uid"><?= esc($i['uid']) ?></div></td>
                <td class="c"><span class="check"></span></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <div class="sum"><span>Lines <b><?= count($items) ?></b></span><span>Pieces <b><?= (int) $totalPieces ?></b></span><span>Total weight <b><?= number_format($totalWeight, 2) ?> lb</b></span></div>

    <div class="notes">
        <h3>Delivery notes</h3>
        <div class="lines"></div>
    </div>

    <section class="sign">
        <div><div class="l">Delivered by</div></div>
        <div><div class="l">Received by (name &amp; signature)</div></div>
        <div><div class="l">Date</div></div>
    </section>

    <footer class="doc">
        <span><?= esc($company) ?> · Delivery <?= esc($order['order_number']) ?></span>
        <span>Check every piece against its code before signing.</span>
    </footer>
</main>
</body>
</html>
