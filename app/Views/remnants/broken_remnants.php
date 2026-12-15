<?php
$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
$size    = static fn (?array $s) => $s ? $num($s[0]) . '" × ' . $num($s[1]) . '"' : '';
$company = function_exists('gt_setting') ? gt_setting('app_name', 'Glass Trust') : 'Glass Trust';
$day     = static fn (string $d) => date('M j, Y', strtotime($d));
$lost    = array_sum(array_column($rows, 'lost'));
$query   = static fn (array $add = []) => http_build_query(array_filter(['from' => $from, 'to' => $to, 'glass' => $glassId ?: null] + $add));

// Totals by glass: how many broke and the sq ft lost.
$byGlass = [];
foreach ($rows as $row) {
    $g = &$byGlass[$row['glass']];
    $g['n']    = ($g['n'] ?? 0) + 1;
    $g['lost'] = ($g['lost'] ?? 0) + $row['lost'];
    unset($g);
}
uasort($byGlass, static fn ($a, $b) => $b['lost'] <=> $a['lost']);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Broken remnants · <?= esc($day($from)) ?> – <?= esc($day($to)) ?></title>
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
    .totals { display: flex; flex-wrap: wrap; gap: 22px; margin: 0 0 14px; font-size: 9.5pt; }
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
    .summary { width: auto; min-width: 50%; }
    .foot { margin-top: 16px; font-size: 8pt; color: #666; text-align: right; }
    .bar { display: flex; flex-wrap: wrap; align-items: end; gap: 10px; background: #f3f5f7; border: 1px solid #d9dee3; border-radius: 8px; padding: 12px 14px; margin-bottom: 18px; }
    .bar label { display: flex; flex-direction: column; font-size: 9pt; color: #444; gap: 3px; }
    .bar input, .bar select { font: inherit; padding: 5px 8px; border: 1px solid #c2c8ce; border-radius: 6px; max-width: 320px; }
    .bar button, .bar a { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #c2c8ce; background: #fff; color: #111; cursor: pointer; text-decoration: none; }
    .bar .right { margin-left: auto; }
    .bar .print { background: #1f3b57; border-color: #1f3b57; color: #fff; }
    @media screen { body { background: #e9edf0; padding: 24px 16px; } .page { background: #fff; padding: 28px; box-shadow: 0 2px 10px rgba(0,0,0,.15); } }
    @media print { .bar { display: none; } }
</style>
</head>
<body>
<div class="page">
    <form class="bar" method="get" action="<?= site_url('remnants/broken-remnants') ?>">
        <label>From <input type="date" name="from" value="<?= esc($from, 'attr') ?>"></label>
        <label>To <input type="date" name="to" value="<?= esc($to, 'attr') ?>"></label>
        <label>Glass
            <select name="glass">
                <option value="">All glass</option>
                <?php foreach ($glassOptions as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= $id === $glassId ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <button>Show</button>
        <a href="<?= site_url('remnants') ?>">Back to Remnants</a>
        <a class="right" href="<?= site_url('remnants/broken-remnants') . '?' . $query(['format' => 'csv']) ?>">Download CSV</a>
        <button type="button" class="print" onclick="window.print()">Print</button>
    </form>

    <div class="head">
        <img src="<?= function_exists('gt_asset') ? gt_asset('logo') : '' ?>" alt="<?= esc($company) ?>">
        <h1>Broken remnants<small><?= esc($day($from)) ?> – <?= esc($day($to)) ?><?= $glassId && isset($glassOptions[$glassId]) ? ' · ' . esc($glassOptions[$glassId]) : '' ?></small></h1>
    </div>

    <div class="totals">
        <span><b><?= count($rows) ?></b>remnant<?= count($rows) === 1 ? '' : 's' ?> broken</span>
        <span><b><?= count(array_filter($rows, static fn ($r) => $r['kept'] === null)) ?></b>lost completely</span>
        <span><b><?= count(array_filter($rows, static fn ($r) => $r['kept'] !== null)) ?></b>with a smaller piece kept</span>
        <span><b><?= number_format($lost, 2) ?></b>sq ft lost</span>
    </div>

    <?php if (! $rows): ?>
        <div class="none">No remnant was broken in these dates.</div>
    <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>Remnant</th><th>Glass</th><th>What happened</th><th>Size before</th><th>Kept</th><th>Sq ft lost</th><th>Status now</th><th>Location / from</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): $r = $row['r']; ?>
                <tr>
                    <td class="nowrap"><?= esc($day($row['date'])) ?><?php if (strlen($row['when']) > 10): ?><div class="sub"><?= esc(date('g:i a', strtotime($row['when']))) ?></div><?php endif ?></td>
                    <td class="nowrap"><b><?= esc($row['code']) ?></b></td>
                    <td><?= esc($row['glass']) ?></td>
                    <td><?= esc($row['what']) ?><div class="sub"><?= esc($row['note']) ?></div></td>
                    <td class="nowrap"><?= $size($row['before']) ?></td>
                    <td class="nowrap"><?php if ($row['kept']): ?><?= $size($row['kept']) ?><div class="sub"><?= esc($r['code']) ?></div><?php else: ?>—<?php endif ?></td>
                    <td class="n"><?= number_format($row['lost'], 2) ?></td>
                    <td class="nowrap"><?= esc(ucfirst((string) $r['status'])) ?></td>
                    <td><?= esc(implode(' · ', array_filter([(string) $r['location'], $r['source'] ? 'From ' . $r['source'] : '']))) ?></td>
                    <td><?= esc($row['by'] ?: '—') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>

        <h2>By glass</h2>
        <table class="summary">
            <thead><tr><th>Glass</th><th>Broken</th><th>Sq ft lost</th></tr></thead>
            <tbody>
            <?php foreach ($byGlass as $label => $g): ?>
                <tr><td><?= esc($label) ?></td><td class="n"><?= $g['n'] ?></td><td class="n"><?= number_format($g['lost'], 2) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>

    <div class="foot">Printed <?= esc(date('M j, Y g:i a')) ?> · <?= esc($company) ?></div>
</div>
</body>
</html>
