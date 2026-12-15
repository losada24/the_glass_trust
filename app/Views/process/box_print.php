<?php
use App\Libraries\Barcode;

helper('branding');

$company = gt_setting('app_name', 'Glass Trust');
$dim     = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$pieces  = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $lines));
$pos     = array_values(array_unique(array_column($lines, 'po_number')));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($box['box_number']) ?> · <?= esc($company) ?></title>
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
    </style>
</head>
<body>
<div class="bar">
    <span><?= esc($box['box_number']) ?> · print preview</span>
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
            <h1>Production box <?= esc($box['box_number']) ?></h1>
            <?php $rushL = \App\Models\ProductionBoxModel::rushLines($lines); if ($rushL || (int) ($box['is_rush'] ?? 0) === 1):
                $dues = array_filter(array_map(static fn ($l) => \App\Models\ProductionBoxModel::rushDue($l['order_created_at'] ?? null), $rushL)); ?>
            <div class="rush">&#9889; SUPER RUSH<?= (int) ($box['is_rush'] ?? 0) === 1 ? ' BOX' : '' ?><?= $dues ? ' · due ' . date('M j, g:i a', min($dues)) : '' ?></div>
            <?php endif ?>
            <div class="po"><b><?= esc($box['glass_label']) ?></b></div>
        </div>
        <dl class="meta">
            <dt>Opened</dt><dd><?= $box['created_at'] ? date('F j, Y', strtotime($box['created_at'])) : '—' ?></dd>
            <dt>Status</dt><dd><?= $box['status'] === 'closed' ? 'Closed' : 'Open' ?><?= $box['sent_at'] ? ' · sent to optimizer' : '' ?></dd>
            <dt>Printed</dt><dd><?= date('F j, Y g:i a') ?></dd>
        </dl>
    </div>

    <table>
        <thead>
            <tr><th>#</th><th>PO</th><th>Order</th><th>Mark</th><th>Reference</th><th>Project</th><th class="r">Size (in)</th><th class="r">Qty</th><th class="c">Glass code</th></tr>
        </thead>
        <tbody>
        <?php $prev = null; foreach ($lines as $n => $l): ?>
            <tr class="<?= $prev !== null && $prev !== $l['po_number'] ? 'po-first' : '' ?><?= (int) ($l['super_rush'] ?? 0) === 1 ? ' is-rush' : '' ?>">
                <td><?= $n + 1 ?></td>
                <td class="po-cell"><?= esc($l['po_number']) ?></td>
                <td style="white-space:nowrap"><?= esc($l['order_number'] ?? '—') ?></td>
                <td class="mark"><?= esc($l['mark'] ?: '—') ?></td>
                <td><?= esc(($l['reference'] ?? '') ?: '—') ?></td>
                <td><?= esc($l['project_name'] ?: '—') ?><?php if ($l['description']): ?><div class="desc"><?= esc($l['description']) ?></div><?php endif ?><?php if ($l['replaces_item_id']): ?><div class="repl">&#8635; Replacement · <?= esc(\App\Models\QuoteItemModel::replacementNote($l)) ?><?= $l['replace_reason'] ? ' · ' . esc($l['replace_reason']) : '' ?></div><?php endif ?></td>
                <td class="r size"><?= $dim($l['width']) ?>&Prime; &times; <?= $dim($l['height']) ?>&Prime;</td>
                <td class="r"><?= (int) $l['quantity'] ?></td>
                <td class="code"><?= Barcode::svg((string) $l['uid']) ?><div class="uid"><?= esc($l['uid']) ?></div></td>
            </tr>
        <?php $prev = $l['po_number']; endforeach ?>
        <?php if (! $lines): ?><tr><td colspan="9" class="c desc">This box has no pieces.</td></tr><?php endif ?>
        </tbody>
    </table>
    <div class="sum"><span>PO <b><?= count($pos) ?></b></span><span>Lines <b><?= count($lines) ?></b></span><span>Pieces <b><?= (int) $pieces ?></b></span></div>

    <footer class="doc">
        <span><?= esc($company) ?> · <?= esc($box['box_number']) ?></span>
        <span>PO: <?= esc(implode(', ', $pos)) ?></span>
    </footer>
</main>
</body>
</html>
