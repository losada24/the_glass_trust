<?php
use App\Libraries\Barcode;

helper('branding');
$company = gt_setting('app_name', 'Glass Trust');
$pieces  = array_sum(array_column($racks, 'pieces'));
$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Racks · <?= esc($g['label']) ?> · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #0e1c29; --muted: #64768a; --line: #dfe7ee; --teal: #1a8bb0; --teal-dark: #0f6e8c; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #eef3f9; color: var(--ink); font: 13.5px/1.45 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 10px; padding: 12px 24px; background: rgba(255, 255, 255, .92); border-bottom: 1px solid var(--line); }
        .bar span { margin-right: auto; font-weight: 600; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border: 1px solid var(--line); border-radius: 10px; background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.primary { color: #fff; border: 0; background: linear-gradient(135deg, #22b4d9, var(--teal-dark)); }
        .bar form { margin: 0; }
        .sheet { max-width: 920px; margin: 24px auto; padding: 36px 40px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(15, 60, 90, .12); }
        header.doc { display: flex; justify-content: space-between; align-items: center; gap: 24px; padding-bottom: 14px; border-bottom: 3px solid var(--teal); }
        header.doc img { height: 60px; width: auto; max-width: 230px; object-fit: contain; }
        header.doc .t { text-align: right; }
        header.doc h1 { margin: 0; font-size: 22px; font-weight: 800; }
        header.doc .muted { color: var(--muted); font-size: 12px; }
        .cust { margin: 16px 0 10px; }
        .cust .name { font-size: 20px; font-weight: 800; }
        .cust .muted { color: var(--muted); }
        .orders { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 12.5px; }
        .orders th { padding: 7px 8px; text-align: left; font-size: 10px; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: var(--teal-dark); }
        .orders td { padding: 7px 8px; border-bottom: 1px solid var(--line); }
        h2 { margin: 6px 0 10px; font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        .racks { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .rack { display: grid; grid-template-columns: 1fr auto; gap: 10px; padding: 12px 14px; border: 1.5px solid var(--line); border-radius: 12px; break-inside: avoid; page-break-inside: avoid; }
        .rack .code { font-size: 20px; font-weight: 800; color: var(--teal-dark); line-height: 1.1; }
        .rack .nm { color: var(--muted); font-size: 12px; }
        .rack .pcs { margin-top: 2px; font-weight: 700; }
        .rack ul { grid-column: 1 / -1; margin: 0; padding: 8px 0 0; border-top: 1px dashed var(--line); list-style: none; font-size: 12px; }
        .rack li { margin: 2px 0; }
        .rack li b { color: var(--ink); }
        .rack li span { font: 600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: #3d5466; }
        /* One row per glass: code × pieces, size and its reference (whole, wrapped if long). */
        .rack table.gl { width: 100%; border-collapse: collapse; margin: 2px 0 6px; font-size: 11.5px; }
        .rack table.gl td { padding: 2px 6px 2px 0; border-bottom: 1px dotted var(--line); vertical-align: top; }
        .rack table.gl td.c { font: 600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: #3d5466; white-space: nowrap; }
        .rack table.gl td.s { white-space: nowrap; color: var(--muted); }
        .rack table.gl td.r { width: 100%; overflow-wrap: anywhere; }
        .rack table.gl td.r b { font-weight: 600; color: var(--muted); }
        .bc { text-align: center; }
        .bc svg { display: block; margin: 0 auto; }
        .bc div { margin-top: 2px; font: 700 11px/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .08em; }
        .check { display: inline-block; width: 18px; height: 18px; border: 2px solid var(--ink); border-radius: 4px; vertical-align: middle; margin-right: 6px; }
        .warn { margin-top: 14px; padding: 8px 12px; border-radius: 10px; background: #fdf1e1; color: #a3620c; font-weight: 600; }
        .empty { padding: 16px; border: 1px dashed var(--line); border-radius: 12px; color: var(--muted); text-align: center; }
        footer.doc { margin-top: 22px; padding-top: 10px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; color: var(--muted); font-size: 11px; }
        @page { size: letter; margin: 12mm; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; } }
        @media (max-width: 700px) { .sheet { padding: 20px 16px; } .racks { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="bar">
    <span>Racks sheet · <?= esc($g['label']) ?><?= $g['printed'] ? ' · printed ' . esc(date('M j, g:i a', strtotime($g['printed_at']))) : '' ?></span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <form method="post" action="<?= site_url('organize-deliveries/printed') ?>">
        <?= csrf_field() ?><input type="hidden" name="c" value="<?= esc($key, 'attr') ?>">
        <button class="btn">&#10003;&nbsp;Mark as printed</button>
    </form>
    <button class="btn" onclick="window.close()">Close</button>
</div>

<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="t"><h1>Racks for delivery</h1><div class="muted">Printed <?= date('F j, Y g:i a') ?></div></div>
    </header>

    <div class="cust">
        <div class="name"><?= esc($g['label']) ?></div>
        <?php if ($g['company'] !== '' && $g['name'] !== ''): ?><div class="muted"><?= esc($g['name']) ?></div><?php endif ?>
    </div>

    <table class="orders">
        <thead><tr><th>Order</th><th>PO</th><th>Project</th><th>Job site</th></tr></thead>
        <tbody>
        <?php foreach ($g['orders'] as $o): ?>
            <tr><td><b><?= esc($o['order_number']) ?></b></td><td><?= esc($o['po_number']) ?></td><td><?= esc($o['project_name'] ?: '—') ?></td><td><?= esc($o['job_address'] ?: '—') ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table>

    <h2><?= count($racks) ?> rack<?= count($racks) === 1 ? '' : 's' ?> · <?= (int) $pieces ?> piece<?= $pieces === 1 ? '' : 's' ?></h2>
    <?php if (! $racks): ?>
        <div class="empty">No glass of these orders is in a rack.</div>
    <?php else: ?>
    <div class="racks">
        <?php foreach ($racks as $rk): ?>
        <section class="rack">
            <div>
                <div class="code"><span class="check"></span><?= esc($rk['code']) ?></div>
                <?php if ($rk['name'] !== ''): ?><div class="nm"><?= esc($rk['name']) ?></div><?php endif ?>
                <div class="pcs"><?= (int) $rk['pieces'] ?> piece<?= (int) $rk['pieces'] === 1 ? '' : 's' ?></div>
            </div>
            <div class="bc"><?= Barcode::svg((string) $rk['code'], 1.4, 44) ?><div><?= esc($rk['code']) ?></div></div>
            <ul>
                <?php foreach ($rk['pos'] as $po => $uids): ?>
                <li><b>PO <?= esc($po) ?></b>
                    <table class="gl">
                        <?php foreach ($uids as $u => $n): $gl = $rk['glass'][$po][$u] ?? null; ?>
                        <tr><td class="c"><?= esc($u) ?><?= $n > 1 ? ' ×' . (int) $n : '' ?></td>
                            <td class="s"><?= $gl ? $num($gl['width']) . '" × ' . $num($gl['height']) . '"' : '' ?></td>
                            <td class="r"><?php if ($gl && $gl['reference'] !== ''): ?><b>Ref</b> <?= esc($gl['reference']) ?><?php endif ?></td></tr>
                        <?php endforeach ?>
                    </table>
                </li>
                <?php endforeach ?>
            </ul>
        </section>
        <?php endforeach ?>
    </div>
    <?php endif ?>
    <?php if ($loose > 0): ?><div class="warn"><?= (int) $loose ?> piece<?= $loose === 1 ? ' is' : 's are' ?> not in a rack.</div><?php endif ?>

    <footer class="doc"><span><?= esc($company) ?> · Racks for delivery</span><span>Check each rack against its barcode before loading.</span></footer>
</main>
</body>
</html>
