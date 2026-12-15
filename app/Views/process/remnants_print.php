<?php
use App\Libraries\Barcode;

helper('branding');

$company = gt_setting('app_name', 'Glass Trust');
$dim     = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$matched = count(array_filter($pieces, static fn ($p) => $p['rem'] !== null));
$used    = [];
foreach ($pieces as $p) {
    if ($p['rem']) {
        $used[$p['rem']['code']] = true;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($box['box_number']) ?> · Use remnants · <?= esc($company) ?></title>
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
        .head .rush { display: inline-block; margin: 6px 0 2px; padding: 4px 12px; border-radius: 8px; background: #e5484d; color: #fff; font-weight: 800; letter-spacing: .04em; }
        tr.is-rush td.mark::after { content: ' \26A1 RUSH'; color: #e5484d; font-weight: 800; font-size: 11px; }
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

        .repl { margin-top: 3px; display: inline-block; padding: 2px 7px; border-radius: 6px; background: #fdecec; color: #b42318; font-size: 11px; font-weight: 700; }
        .po-cell { font-weight: 700; color: var(--teal-dark); white-space: nowrap; }
        .box-code svg { display: block; }
        .box-code .uid { margin-top: 3px; text-align: center; font: 700 12px/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .08em; }
        tr.po-first td { border-top: 2px solid var(--teal); }
        @page { size: letter; margin: 12mm; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; }
        }
        @media (max-width: 700px) { .sheet { padding: 22px 16px; } header.doc, .head, .cards { grid-template-columns: 1fr; flex-direction: column; align-items: flex-start; } .co, .meta { text-align: left; } }
        .rem-cell { white-space: nowrap; }
        .rem-cell .rc { font-weight: 800; color: #0a7d4f; font-size: 14px; }
        .rem-cell .rs { font-size: 15px; font-weight: 700; }
        .rem-cell svg { display: block; margin-top: 4px; }
        .none { display: inline-block; padding: 3px 9px; border-radius: 6px; background: #fff4e5; color: #9a5b00; font-size: 11.5px; font-weight: 700; }
        td.arrow { font-size: 18px; color: var(--muted); text-align: center; padding: 0 4px; }
        tr.has-rem td.rem-cell { background: #ecfaf3; }
        .unit { font-size: 11px; color: var(--muted); white-space: nowrap; }
        .info { margin: 0 0 14px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 12px; background: #f5f9fc; font-size: 12px; color: #3d5466; }
    </style>
</head>
<body>
<div class="bar">
    <span><?= esc($box['box_number']) ?> · use remnants</span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <button class="btn" onclick="window.close()">Close</button>
</div>

<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="box-code"><?= Barcode::svg((string) $box['box_number']) ?><div class="uid"><?= esc($box['box_number']) ?></div></div>
    </header>

    <div class="head">
        <div>
            <h1>Use remnants · <?= esc($box['box_number']) ?></h1>
            <?php if ((int) ($box['is_rush'] ?? 0) === 1 || array_filter($pieces, static fn ($p) => (int) ($p['line']['super_rush'] ?? 0) === 1)): ?><div class="rush">&#9889; SUPER RUSH<?= (int) ($box['is_rush'] ?? 0) === 1 ? ' BOX' : '' ?></div><?php endif ?>
            <div class="po"><b><?= esc($label) ?></b></div>
        </div>
        <dl class="meta">
            <dt>Pieces to cut</dt><dd><?= count($pieces) ?></dd>
            <dt>With remnant</dt><dd><?= $matched ?></dd>
            <dt>Printed</dt><dd><?= date('F j, Y g:i a') ?></dd>
        </dl>
    </div>

    <div class="info">Each piece still to cut, one by one, with an available remnant of this same glass where it fits (each remnant goes to one piece only). Locked remnants (their sheet is still being cut in a box in production) are not used<?= $locked ? ' (' . (int) $locked . ' locked)' : '' ?>. This sheet does not change the box or the remnants.</div>

    <table>
        <thead>
            <tr><th>#</th><th>PO</th><th>Mark / Ref.</th><th class="r">Glass size (in)</th><th class="c">Glass code</th><th></th><th>Remnant · location</th></tr>
        </thead>
        <tbody>
        <?php $prev = null; foreach ($pieces as $n => $p): $l = $p['line']; $r = $p['rem']; ?>
            <tr class="<?= $prev !== null && $prev !== $l['po_number'] ? 'po-first' : '' ?><?= (int) ($l['super_rush'] ?? 0) === 1 ? ' is-rush' : '' ?><?= $r ? ' has-rem' : '' ?>">
                <td><?= $n + 1 ?></td>
                <td class="po-cell"><?= esc($l['po_number']) ?><div class="desc"><?= esc($l['order_number'] ?? '') ?></div></td>
                <td class="mark"><?= esc($l['mark'] ?: '—') ?><?php if (($l['reference'] ?? '') !== ''): ?><div class="desc"><?= esc($l['reference']) ?></div><?php endif ?></td>
                <td class="r"><span class="size"><?= $dim($p['w']) ?>&Prime; &times; <?= $dim($p['h']) ?>&Prime;</span><?php if ($p['of'] > 1): ?><div class="unit">piece <?= (int) $p['unit'] ?> of <?= (int) $p['of'] ?></div><?php endif ?></td>
                <td class="code"><?= Barcode::svg((string) $l['uid']) ?><div class="uid"><?= esc($l['uid']) ?></div></td>
                <td class="arrow">&rarr;</td>
                <?php if ($r): ?>
                <td class="rem-cell"><div class="rc"><?= esc($r['code']) ?><?= $r['copies'] > 1 ? ' <span class="desc">(' . (int) $r['copy'] . '/' . (int) $r['copies'] . ')</span>' : '' ?></div><div class="rs"><?= $dim($r['use_w']) ?>&Prime; &times; <?= $dim($r['use_h']) ?>&Prime;<?= ($r['shape'] ?? 'rect') === 'L' ? ' <span class="desc">(L shape, usable)</span>' : '' ?></div><div class="desc"><?= esc(implode(' · ', array_filter([(string) ($r['location'] ?? ''), (string) ($r['source'] ?? '')]))) ?></div><?= Barcode::svg((string) $r['code'], 1, 30) ?></td>
                <?php else: ?>
                <td><span class="none">No remnant fits · cut from a Glass Sheet</span></td>
                <?php endif ?>
            </tr>
        <?php $prev = $l['po_number']; endforeach ?>
        <?php if (! $pieces): ?><tr><td colspan="7" class="c desc">This box has no pieces left to cut.</td></tr><?php endif ?>
        </tbody>
    </table>
    <div class="sum"><span>Pieces <b><?= count($pieces) ?></b></span><span>With remnant <b><?= $matched ?></b></span><span>From Glass Sheet <b><?= count($pieces) - $matched ?></b></span><span>Remnants used <b><?= count($used) ?></b></span></div>

    <footer class="doc">
        <span><?= esc($company) ?> · <?= esc($box['box_number']) ?> · Use remnants</span>
        <span><?= (int) $free ?> remnant<?= $free === 1 ? '' : 's' ?> of this glass left unused</span>
    </footer>
</main>
</body>
</html>
