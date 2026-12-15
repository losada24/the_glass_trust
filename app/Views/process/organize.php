<?php
helper('branding');

$company = gt_setting('app_name', 'Glass Trust');
$dim     = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$pct     = static fn ($f) => round($f * 100) . '%';
$day     = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
$age     = static fn ($d) => $d ? max(0, (int) floor((time() - strtotime($d)) / 86400)) : 0;
$pieces  = array_sum(array_map(static fn ($g) => count($g['pieces']), $groups));
$nSheets = array_sum(array_map(static fn ($g) => count($g['plan']['plans']), $groups));
// Overall use of glass: area of every placed piece over the area of every sheet, all glass types together.
$allPlans = array_merge([], ...array_map(static fn ($g) => $g['plan']['plans'], $groups ?: [['plan' => ['plans' => []]]]));
$sheetSum = array_sum(array_map(static fn ($p) => $p['w'] * $p['h'], $allPlans));
$overall  = $sheetSum > 0 ? array_sum(array_map(static fn ($p) => $p['used'] * $p['w'] * $p['h'], $allPlans)) / $sheetSum : null;
$pos     = array_values(array_unique(array_merge([], ...array_map(static fn ($g) => $g['pos'], $groups ?: [['pos' => []]]))));
// One sheet drawn to scale with its pieces numbered like the table next to it.
$svg = static function (array $plan) use ($dim): string {
    $W = $plan['w']; $H = $plan['h']; $fs = min($W, $H) * .05;
    $o = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet"><rect width="' . $W . '" height="' . $H . '" fill="#eef1ec" stroke="#6c8290" stroke-width="' . ($W / 300) . '"/>';
    foreach ($plan['placed'] as $i => $r) {
        $f = min($fs, $r['w'] * .35, $r['h'] * .45);
        $o .= '<rect x="' . $r['x'] . '" y="' . $r['y'] . '" width="' . $r['w'] . '" height="' . $r['h'] . '" fill="#c9dee9" stroke="#3f6a84" stroke-width="' . ($W / 450) . '"/>'
            . '<text x="' . ($r['x'] + $r['w'] / 2) . '" y="' . ($r['y'] + $r['h'] / 2) . '" font-size="' . $f . '" font-family="Inter,system-ui,sans-serif" font-weight="700" fill="#14334a" text-anchor="middle" dominant-baseline="central">' . ($i + 1) . '</text>';
    }

    return $o . '</svg>';
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Production plan · <?= esc($company) ?></title>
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
        th { padding: 9px 10px; text-align: left; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, var(--teal), var(--teal-dark)); }
        th:first-child { border-radius: 10px 0 0 10px; } th:last-child { border-radius: 0 10px 10px 0; }
        td { padding: 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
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
        .check { display: inline-block; width: 20px; height: 20px; border: 2px solid var(--ink); border-radius: 5px; }

        .sum { display: flex; justify-content: flex-end; gap: 22px; margin-top: 12px; font-size: 13px; }
        .sum b { font-size: 15px; }

        .notes { margin-top: 16px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 12px; break-inside: avoid; }
        .notes h3 { margin: 0 0 4px; font-size: 10.5px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .notes .lines { min-height: 46px; white-space: pre-line; color: #3d5466; font-size: 12px; }

        .sign { display: grid; grid-template-columns: 1fr 1fr 150px; gap: 28px; margin-top: 46px; align-items: end; break-inside: avoid; }
        .sign .l { padding-top: 6px; border-top: 1px solid var(--ink); font-size: 11px; color: var(--muted); }

        footer.doc { margin-top: 24px; padding-top: 12px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 16px; color: var(--muted); font-size: 11px; }

        .sheet { max-width: 1100px; }
        .cards { grid-template-columns: repeat(4, 1fr); }
        .cards.top { grid-template-columns: repeat(5, 1fr); }
        .card .big { font-size: 20px; font-weight: 800; }
        .glass-h { margin: 26px 0 4px; padding-top: 14px; border-top: 3px solid var(--teal); font-size: 19px; font-weight: 800; }
        .glass-h + .desc { margin-bottom: 12px; }
        .warn { margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; background: #fdecec; color: #9b1c1c; font-weight: 600; font-size: 12.5px; }
        .tip { margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; background: #fff7e6; color: #8a5a00; font-size: 12.5px; }
        .pos { margin: 0 0 14px; font-size: 12px; color: var(--muted); } .pos b { color: var(--teal-dark); }
        .plan { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: 16px; align-items: start; margin-bottom: 18px; padding: 14px; border: 1px solid var(--line); border-radius: 12px; break-inside: avoid; page-break-inside: avoid; }
        .plan h3 { grid-column: 1 / -1; margin: 0; font-size: 14px; display: flex; justify-content: space-between; }
        .plan h3 span { color: var(--muted); font-weight: 600; }
        .plan svg { width: 100%; height: auto; max-height: 120mm; display: block; }
        .plan td, .plan th { padding: 6px 8px; font-size: 12px; }
        .uidc { font: 700 12px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .rot { color: var(--muted); font-size: 11px; }
        .group { break-before: page; page-break-before: always; }
        .group:first-of-type { break-before: auto; page-break-before: auto; }
        .empty { padding: 40px; text-align: center; color: var(--muted); }
        @page { size: letter landscape; margin: 10mm; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; } }
        @media (max-width: 760px) { .cards, .cards.top, .plan { grid-template-columns: 1fr 1fr; } .plan { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="bar">
    <span>Production plan · print preview</span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <button class="btn" onclick="window.close()">Close</button>
</div>

<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="co"><strong>Production plan</strong>Printed <?= date('F j, Y g:i a') ?></div>
    </header>

    <div class="head">
        <div>
            <h1>Organize production</h1>
            <div class="po">Orders waiting for production whose glass is not in any box yet, laid out on Glass Sheets. Oldest orders go first.</div>
        </div>
    </div>

    <?php if (! $groups): ?>
        <div class="empty">Nothing to organize: every glass of the open orders is already in a box.</div>
    <?php else: ?>
    <div class="cards top">
        <div class="card"><h2>Orders</h2><div class="big"><?= count($pos) ?></div></div>
        <div class="card"><h2>Glass types</h2><div class="big"><?= count($groups) ?></div></div>
        <div class="card"><h2>Pieces</h2><div class="big"><?= (int) $pieces ?></div></div>
        <div class="card"><h2>Sheets needed</h2><div class="big"><?= (int) $nSheets ?></div></div>
        <div class="card"><h2>Overall use of glass</h2><div class="big"><?= $overall !== null ? $pct($overall) : '—' ?></div><?php if ($nSheets > 1): ?><div class="muted">all <?= (int) $nSheets ?> sheets</div><?php endif ?></div>
    </div>

    <table>
        <thead><tr><th>#</th><th>Glass</th><th>Oldest order</th><th class="r">Pieces</th><th>Glass Sheet</th><th class="r">Sheets</th><th class="r">In stock</th><th class="r">Use of glass</th></tr></thead>
        <tbody>
        <?php foreach ($groups as $i => $g): $p = $g['plan']; $s = $p['sheet']; $need = count($p['plans']); ?>
            <tr>
                <td class="mark"><?= $i + 1 ?></td>
                <td><span class="glass"><?= esc($g['label']) ?></span><div class="desc"><?= esc(implode(', ', array_column($g['orders'], 'po'))) ?></div></td>
                <td style="white-space:nowrap"><?= $day($g['oldest']) ?><div class="desc"><?= $age($g['oldest']) ?> day<?= $age($g['oldest']) === 1 ? '' : 's' ?> waiting</div></td>
                <td class="r"><?= count($g['pieces']) ?></td>
                <td><?= $s ? $dim($s['width']) . '&Prime; &times; ' . $dim($s['height']) . '&Prime;' . ($s['supplier'] ? '<div class="desc">' . esc($s['supplier']) . '</div>' : '') : '<span class="desc">No Glass Sheet</span>' ?></td>
                <td class="r"><b><?= $need ?></b></td>
                <td class="r"<?= $s && (int) $s['quantity'] < $need ? ' style="color:#b42318;font-weight:700"' : '' ?>><?= $s ? (int) $s['quantity'] : '—' ?></td>
                <td class="r"><?= $need ? $pct($p['yield']) : '—' ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
        <?php if (count($groups) > 1): ?>
        <tfoot><tr><td></td><td><b>All glass</b></td><td></td><td class="r"><b><?= (int) $pieces ?></b></td><td></td><td class="r"><b><?= (int) $nSheets ?></b></td><td></td><td class="r"><b><?= $overall !== null ? $pct($overall) : '—' ?></b></td></tr></tfoot>
        <?php endif ?>
    </table>

    <?php foreach ($groups as $i => $g): $p = $g['plan']; $s = $p['sheet']; $need = count($p['plans']); ?>
    <section class="group">
        <h2 class="glass-h"><?= $i + 1 ?>. <?= esc($g['label']) ?></h2>
        <div class="desc"><?= esc($g['desc']) ?></div>
        <table style="margin-bottom:14px">
            <thead><tr><th>Priority</th><th>PO</th><th>Order</th><th>Ordered</th><th class="r">Waiting</th><th class="r">Pieces</th></tr></thead>
            <tbody>
            <?php $k = 0; foreach ($g['orders'] as $o): ?>
                <tr><td class="mark"><?= ++$k ?></td><td class="po-cell"><?= esc($o['po']) ?></td><td><?= esc($o['order'] ?: '—') ?></td><td><?= $day($o['date']) ?></td><td class="r"><?= $age($o['date']) ?> day<?= $age($o['date']) === 1 ? '' : 's' ?></td><td class="r"><?= (int) $o['pieces'] ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <?php if (! $g['sizes']): ?>
            <div class="warn">There is no Glass Sheet for this glass. Add one in Glass Sheets to plan the cut.</div>
        <?php else: ?>
            <div class="cards">
                <div class="card"><h2>Use this Glass Sheet</h2><div class="name"><?= $dim($s['width']) ?>&Prime; &times; <?= $dim($s['height']) ?>&Prime;</div><div class="muted"><?= esc($s['supplier'] ?: '—') ?></div></div>
                <div class="card"><h2>Sheets needed</h2><div class="big"><?= $need ?></div></div>
                <div class="card"><h2>In stock</h2><div class="big"><?= (int) $s['quantity'] ?></div></div>
                <div class="card"><h2>Use of glass</h2><div class="big"><?= $pct($p['yield']) ?></div><?php if ($need > 1): ?><div class="muted">all <?= $need ?> sheets</div><?php endif ?></div>
            </div>
            <?php if ((int) $s['quantity'] < $need): ?><div class="warn">Only <?= (int) $s['quantity'] ?> sheet<?= (int) $s['quantity'] === 1 ? '' : 's' ?> in stock for <?= $need ?> needed. Order <?= $need - (int) $s['quantity'] ?> more. With the stock you have, cut sheet<?= (int) $s['quantity'] === 1 ? ' 1' : 's 1 to ' . (int) $s['quantity'] ?> first: they carry the oldest orders.</div><?php endif ?>
            <?php $last = $need ? end($p['plans']) : null; if ($need > 1 && $last['used'] < .5): ?><div class="tip">The last sheet is only <?= $pct($last['used']) ?> used. Waiting for the next orders of this glass fills it better.</div><?php endif ?>
        <?php endif ?>
        <?php if ($p['misfit'] && $g['sizes']): ?>
            <div class="warn">Bigger than every Glass Sheet of this glass: <?= esc(implode(', ', array_map(static fn ($x) => $x['uid'] . ' (' . $dim($x['w']) . ' x ' . $dim($x['h']) . ')', $p['misfit']))) ?>.</div>
        <?php endif ?>

        <?php foreach ($p['plans'] as $n => $plan): ?>
        <div class="plan">
            <h3>Sheet <?= $n + 1 ?> of <?= $need ?> · <?= $dim($plan['w']) ?>&Prime; &times; <?= $dim($plan['h']) ?>&Prime; <span><?= count($plan['placed']) ?> piece<?= count($plan['placed']) === 1 ? '' : 's' ?> · <?= $pct($plan['used']) ?> used</span></h3>
            <div><?= $svg($plan) ?></div>
            <table>
                <thead><tr><th>#</th><th>Glass code</th><th>PO</th><th>Ordered</th><th>Mark</th><th>Reference</th><th class="r">Size (in)</th></tr></thead>
                <tbody>
                <?php foreach ($plan['placed'] as $k => $r): $x = $r['piece']; ?>
                    <tr>
                        <td class="mark"><?= $k + 1 ?></td>
                        <td class="uidc"><?= esc($x['uid']) ?><?= $x['qty'] > 1 ? ' <span class="rot">' . $x['unit'] . '/' . $x['qty'] . '</span>' : '' ?></td>
                        <td class="po-cell"><?= esc($x['po']) ?></td>
                        <td style="white-space:nowrap"><?= $x['date'] ? date('M j', strtotime($x['date'])) : '—' ?></td>
                        <td><?= esc($x['mark'] ?: '—') ?></td>
                        <td><?= esc(($x['reference'] ?? '') ?: '—') ?></td>
                        <td class="r"><?= $dim($x['w']) ?> &times; <?= $dim($x['h']) ?><?= $r['rot'] ? ' <span class="rot">↻90°</span>' : '' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endforeach ?>
        <?php if (! $g['sizes']): ?>
            <table>
                <thead><tr><th>Glass code</th><th>PO</th><th>Mark</th><th>Reference</th><th class="r">Size (in)</th><th class="r">Qty</th></tr></thead>
                <tbody>
                <?php foreach ($g['lines'] as $l): ?>
                    <tr><td class="uidc"><?= esc($l['uid']) ?></td><td class="po-cell"><?= esc($l['po_number']) ?></td><td><?= esc($l['mark'] ?: '—') ?></td><td><?= esc(($l['reference'] ?? '') ?: '—') ?></td><td class="r"><?= $dim($l['width']) ?> &times; <?= $dim($l['height']) ?></td><td class="r"><?= (int) $l['quantity'] ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </section>
    <?php endforeach ?>
    <?php endif ?>

    <footer class="doc">
        <span><?= esc($company) ?> · Production plan</span>
        <span>The plan is a suggestion: the optimizer gives the final cut when the box is sent.</span>
    </footer>
</main>
</body>
</html>
