<?php
use App\Models\QuoteItemModel;
use App\Models\RemnantModel;

$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
$company = function_exists('gt_setting') ? gt_setting('app_name', 'Glass Trust') : 'Glass Trust';
$day     = static fn (string $d) => date('M j, Y', strtotime($d));
$pcs     = array_sum(array_map(static fn ($g) => max(1, (int) $g['quantity']), $glass));
$remPcs  = count($rems);
$statusName = static fn ($s) => defined(QuoteItemModel::class . '::STATUSES') ? (QuoteItemModel::STATUSES[$s ?: 'ordered'] ?? (string) $s) : ucfirst((string) $s);
$errors ??= [];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Broken glass · <?= esc($day($from)) ?> – <?= esc($day($to)) ?></title>
<?= function_exists('gt_favicon_tag') ? gt_favicon_tag() : '' ?>
<style>
    @page { size: letter landscape; margin: .45in; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 10pt; }
    .page { max-width: 10.5in; margin: 0 auto; }
    .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 12px; }
    .head img { height: 46px; width: auto; }
    .head h1 { margin: 0; font-size: 17pt; text-align: right; }
    .head h1 small { display: block; font-size: 9.5pt; font-weight: 400; color: #444; margin-top: 3px; }
    .totals { display: flex; gap: 22px; margin: 0 0 14px; font-size: 9.5pt; }
    .totals b { font-size: 13pt; margin-right: 4px; }
    h2 { font-size: 11.5pt; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .04em; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #bbb; padding: 4px 6px; text-align: left; vertical-align: top; }
    th { background: #eee; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .03em; }
    tr { page-break-inside: avoid; }
    td.n { text-align: right; white-space: nowrap; }
    .nowrap { white-space: nowrap; }
    .sub { color: #555; font-size: 8.5pt; }
    .none { color: #666; font-style: italic; padding: 8px 0; }
    .foot { margin-top: 16px; font-size: 8pt; color: #666; text-align: right; }
    .bar { display: flex; flex-wrap: wrap; align-items: end; gap: 10px; background: #f3f5f7; border: 1px solid #d9dee3; border-radius: 8px; padding: 12px 14px; margin-bottom: 18px; }
    .bar label { display: flex; flex-direction: column; font-size: 9pt; color: #444; gap: 3px; }
    .bar input { font: inherit; padding: 5px 8px; border: 1px solid #c2c8ce; border-radius: 6px; }
    .bar button, .bar a { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #c2c8ce; background: #fff; color: #111; cursor: pointer; text-decoration: none; }
    .bar .print { background: #1f3b57; border-color: #1f3b57; color: #fff; margin-left: auto; }
    @media screen { body { background: #e9edf0; padding: 24px 16px; } .page { background: #fff; padding: 28px; box-shadow: 0 2px 10px rgba(0,0,0,.15); } }
    @media print { .bar { display: none; } }
</style>
</head>
<body>
<div class="page">
    <form class="bar" method="get" action="<?= site_url('remnants/broken-report') ?>">
        <label>From <input type="date" name="from" value="<?= esc($from, 'attr') ?>"></label>
        <label>To <input type="date" name="to" value="<?= esc($to, 'attr') ?>"></label>
        <button>Show</button>
        <a href="<?= site_url('remnants') ?>">Back to Remnants</a>
        <button type="button" class="print" onclick="window.print()">Print</button>
    </form>

    <div class="head">
        <img src="<?= function_exists('gt_asset') ? gt_asset('logo') : '' ?>" alt="<?= esc($company) ?>">
        <h1>Broken glass report<small><?= esc($day($from)) ?> – <?= esc($day($to)) ?></small></h1>
    </div>

    <?php foreach ($errors as $err): ?>
        <div style="border:1px solid #d9534f;background:#fdecea;color:#842029;padding:8px 10px;border-radius:6px;margin-bottom:10px;font-size:9.5pt;"><?= esc($err) ?></div>
    <?php endforeach ?>
    <div class="totals">
        <span><b><?= count($glass) ?></b>replacement<?= count($glass) === 1 ? '' : 's' ?> (<?= $pcs ?> pc<?= $pcs === 1 ? '' : 's' ?>)</span>
        <span><b><?= $remPcs ?></b>broken remnant<?= $remPcs === 1 ? '' : 's' ?></span>
    </div>

    <h2>Order glass broken and made again</h2>
    <?php if (! $glass): ?>
        <div class="none">No glass was replaced in these dates.</div>
    <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>New glass</th><th>Replaces</th><th>Order / PO</th><th>Customer</th><th>Glass</th><th>Size</th><th>Pcs</th><th>Box</th><th>Reason</th></tr></thead>
            <tbody>
            <?php foreach ($glass as $g):
                $customer = ($g['client_company'] ?: $g['client_name']) ?: ($g['walkin_company'] ?: $g['walkin_name']); ?>
                <tr>
                    <td class="nowrap"><?= esc(date('M j, Y', strtotime($g['replaced_at']))) ?><div class="sub"><?= esc(date('g:i a', strtotime($g['replaced_at']))) ?></div></td>
                    <td class="nowrap"><b><?= esc($g['uid']) ?></b><?php if ($g['mark']): ?><div class="sub"><?= esc($g['mark']) ?></div><?php endif ?></td>
                    <td class="nowrap"><?= esc($g['replaced_uid'] ?? '?') ?></td>
                    <td class="nowrap"><?= esc((string) $g['order_number']) ?><?php if ($g['po_number']): ?><div class="sub">PO <?= esc($g['po_number']) ?></div><?php endif ?></td>
                    <td><?= esc((string) $customer) ?><?php if ($g['project_name']): ?><div class="sub"><?= esc($g['project_name']) ?></div><?php endif ?></td>
                    <td><?= esc((string) $g['glass_label']) ?></td>
                    <td class="nowrap"><?= $num($g['width']) ?>" × <?= $num($g['height']) ?>"</td>
                    <td class="n"><?= max(1, (int) $g['quantity']) ?></td>
                    <td class="nowrap"><?= esc((string) $g['box_number']) ?><div class="sub"><?= esc($statusName($g['status'])) ?></div></td>
                    <td><?= esc((string) $g['replace_reason']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>

    <h2>Broken remnants</h2>
    <?php if (! $rems): ?>
        <div class="none">No remnant was broken in these dates.</div>
    <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>Remnant</th><th>Glass</th><th>Size now</th><th>Status</th><th>Location / from</th><th>What happened</th></tr></thead>
            <tbody>
            <?php foreach ($rems as $r): ?>
                <tr>
                    <td class="nowrap"><?= esc($day($r['broken_on'])) ?></td>
                    <td class="nowrap"><b><?= esc($r['code']) ?></b><div class="sub"><?= esc((defined(RemnantModel::class . '::SHAPES') ? (RemnantModel::SHAPES[$r['shape']] ?? '') : '')) ?></div></td>
                    <td><?= esc(class_exists(\App\Models\GlassModel::class) && method_exists(\App\Models\GlassModel::class, 'label') ? \App\Models\GlassModel::label($r) : (string) ($r['description'] ?? '')) ?></td>
                    <td class="nowrap"><?= $num($r['width']) ?>" × <?= $num($r['height']) ?>"<?php if ((int) $r['quantity'] > 1): ?> <span class="sub">× <?= (int) $r['quantity'] ?></span><?php endif ?></td>
                    <td class="nowrap"><?= esc(ucfirst((string) $r['status'])) ?></td>
                    <td><?= esc(implode(' · ', array_filter([(string) $r['location'], $r['source'] ? 'From ' . $r['source'] : '']))) ?></td>
                    <td><?= esc($r['event']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>

    <div class="foot">Printed <?= esc(date('M j, Y g:i a')) ?> · <?= esc($company) ?></div>
</div>
</body>
</html>
