<?php
use App\Controllers\SheetSizes;

$num   = static fn ($n, $d = 0) => number_format((float) $n, $d);
$money = static fn ($n) => '$' . number_format((float) $n, 0);
$dim   = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$size  = static fn ($s) => $dim($s['w']) . ' × ' . $dim($s['h']);
$pctf  = static fn ($f) => round(100 * $f, 1) . '%';
$tag   = static fn ($from) => ['stock' => '<span class="badge text-bg-success-subtle text-success-emphasis">In Glass Sheets</span>', 'custom' => '<span class="badge text-bg-info-subtle text-info-emphasis">Typed in</span>'][$from] ?? '';

$all      = $r['all'];
$bestAll  = $all ? reset($all) : null;
$doc    ??= null;   // set when the report is for one quote / order
$few      = ! $doc && $r['pieces'] < SheetSizes::FEW;
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<style>
    .gt-ss-best { display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
    .gt-ss-best b.size { font-size: 1.9rem; line-height: 1; }
    .gt-ss-table td, .gt-ss-table th { white-space: nowrap; vertical-align: middle; }
    .gt-ss-table tr.is-best td { background: rgba(47, 179, 122, .1); font-weight: 600; }
    .gt-ss-table tr.is-misfit td { color: #9aa5ae; }
    .gt-ss-bar { min-width: 120px; }
    .gt-ss-sizes { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
    .gt-ss-sizes input[name=sizes] { max-width: 220px; }
</style>

<div class="gt-dash-head gt-rep-head">
    <div>
        <h1 class="gt-dash-title">Best sheet size<?= $doc ? ' · ' . esc($doc['name']) : '' ?></h1>
        <div class="text-muted"><?= $doc ? ($doc['project'] !== '' ? esc($doc['project']) . ' · ' : '') . 'The glass of this ' . strtolower($doc['backTxt']) . ', laid out on each sheet size with the optimizer\'s cuts, every piece of a glass together' : 'The glass you already cut, laid out again on each sheet size with the optimizer\'s cuts, box by box' ?></div>
    </div>
    <form method="get" class="gt-rep-filter gt-ss-sizes d-print-none">
        <?php if (! $doc): ?>
        <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach (SheetSizes::RANGES as $k => [$l]): ?><option value="<?= $k ?>"<?= $k === $range ? ' selected' : '' ?>><?= esc($l) ?></option><?php endforeach ?>
        </select>
        <?php endif ?>
        <input name="sizes" value="<?= esc($sizesText) ?>" class="form-control form-control-sm" placeholder="Also try: 96x130, 100x144" title="Sheet sizes in inches, width x height, separated by commas">
        <button class="btn btn-sm btn-gt">Simulate</button>
        <?php if ($doc): ?>
        <a href="<?= esc($doc['back'], 'attr') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i><?= esc($doc['backTxt']) ?></a>
        <a href="<?= esc($doc['list'], 'attr') ?>" class="btn btn-sm btn-outline-secondary"><?= esc($doc['listTxt']) ?></a>
        <?php else: ?>
        <a href="<?= site_url('reports') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports</a>
        <?php endif ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
    </form>
</div>

<?php if (! $r['pieces']): ?>
    <section class="gt-card gt-dash-card"><div class="gt-dash-empty"><?= $doc ? 'This ' . strtolower($doc['backTxt']) . ' has no glass lines with a size yet.' : 'No glass has gone to the optimizer yet in this period. The report fills in as boxes are sent to cut.' ?></div></section>
<?php else: ?>

<?php if ($few): ?>
    <div class="alert alert-warning small"><i class="bi bi-info-circle me-1"></i>Only <?= $num($r['pieces']) ?> pieces so far. The answer gets more reliable after about <?= SheetSizes::FEW ?> pieces: check it again as you cut more.</div>
<?php endif ?>

<div class="gt-dash-kpis">
    <div class="gt-kpi is-good"><i class="bi bi-trophy"></i><div><b><?= $size($bestAll) ?></b><span>Best size for <?= $doc ? 'this ' . strtolower($doc['backTxt']) : 'all glass' ?></span><small><?= $pctf($bestAll['yield']) ?> of the glass used</small></div></div>
    <div class="gt-kpi"><i class="bi bi-grid-3x3"></i><div><b><?= $num($r['pieces']) ?></b><span>Pieces analysed</span><small><?= $num($r['area'], 0) ?> sq ft<?= $doc ? '' : ' · ' . $r['boxes'] . ' box' . ($r['boxes'] === 1 ? '' : 'es') ?></small></div></div>
    <div class="gt-kpi"><i class="bi bi-rulers"></i><div><b><?= $num($r['distinct']) ?></b><span>Different sizes</span><small><?= $doc ? count($r['glass']) . ' glass type' . (count($r['glass']) === 1 ? '' : 's') : ($r['first'] ? date('M j, Y', strtotime($r['first'])) . ' – ' . date('M j, Y', strtotime($r['last'])) : '') ?></small></div></div>
    <div class="gt-kpi"><i class="bi bi-layout-split"></i><div><b><?= $strip > 0 ? $dim($strip) . '"' : 'Off' ?></b><span>Minimum strip</span><small>From Settings → Cutting file</small></div></div>
</div>

<div class="gt-dash-grid">
    <!-- Every size, all glass together -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-bar-chart"></i>Sheet sizes compared</h2><span>All glass together</span></header>
        <div class="table-responsive">
        <table class="table gt-dash-table gt-ss-table">
            <thead><tr><th>#</th><th>Sheet (in)</th><th class="text-end">Sheets</th><th class="text-end">Glass bought</th><th style="width:28%">Glass used (yield)</th><th class="text-end" title="Unused part of the last sheet of each box: it can be kept as a remnant">Left as remnant</th><th></th></tr></thead>
            <tbody>
            <?php $i = 0; foreach ($all as $k => $s): $i++; ?>
                <tr class="<?= $i === 1 ? 'is-best' : '' ?><?= $s['misfit'] ? ' is-misfit' : '' ?>">
                    <td class="text-muted"><?= $i ?></td>
                    <td><?= $size($s) ?> <?= $tag($s['from']) ?></td>
                    <td class="text-end"><?= $num($s['sheets']) ?></td>
                    <td class="text-end"><?= $num($s['sheetSqft'], 0) ?> sq ft</td>
                    <td class="gt-ss-bar"><div class="gt-mini-bar"><i style="width: <?= round(100 * $s['yield']) ?>%"></i></div><small class="text-muted"><?= $pctf($s['yield']) ?></small></td>
                    <td class="text-end"><?= $num($s['remSqft'], 0) ?> sq ft</td>
                    <td><?= $s['misfit'] ? '<span class="text-danger small">' . $num($s['misfit']) . ' pieces don\'t fit</span>' : ($i === 1 ? '<i class="bi bi-trophy text-success"></i> Best' : '') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <div class="gt-dash-foot small text-muted">Yield = area of the pieces ÷ area of the sheets used. <?= $doc ? 'All the pieces of each glass are simulated together, as one optimizer run' : 'Each production box is simulated on its own, as it goes to the optimizer' ?>, with a 1/8" gap between pieces. A size that leaves pieces out goes last.</div>
    </section>

    <!-- Most common sizes -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-rulers"></i>Most common sizes</h2><span>Pieces</span></header>
        <?php $cmax = max(1, ...array_column($r['common'], 'pcs')); ?>
        <ul class="gt-rep-list">
            <?php foreach ($r['common'] as $s): ?>
                <li>
                    <div class="t"><span><?= $size($s) ?>"</span><b><?= $num($s['pcs']) ?></b></div>
                    <div class="gt-mini-bar"><i style="width: <?= round(100 * $s['pcs'] / $cmax) ?>%"></i></div>
                    <small class="text-muted"><?= round(100 * $s['pcs'] / $r['pieces'], 1) ?>% of the pieces</small>
                </li>
            <?php endforeach ?>
        </ul>
        <div class="gt-dash-foot small"><b>By longest side</b>
            <?php foreach ($r['spread'] as $label => $n): if (! $n) { continue; } ?>
                <div class="d-flex justify-content-between"><span><?= esc($label) ?></span><b><?= $num($n) ?> · <?= round(100 * $n / $r['pieces']) ?>%</b></div>
            <?php endforeach ?>
        </div>
    </section>

    <!-- Each glass on its own -->
    <?php foreach ($r['glass'] as $g):
        $best = $g['sizes'][$g['best']];
        $cur  = $g['current'] ? $g['sizes'][$g['current']] : null;
        $save = $cur && $g['current'] !== $g['best'] ? $cur['sheetSqft'] - $best['sheetSqft'] : 0;
    ?>
    <section class="gt-card gt-dash-card gt-span-3">
        <header><h2><i class="bi bi-grid-1x2"></i><?= esc($g['label'] ?: '—') ?></h2><span><?= $num($g['pieces']) ?> pieces · <?= $num($g['area'] / 144, 0) ?> sq ft · <?= $doc ? '' : $g['boxCount'] . ' box' . ($g['boxCount'] === 1 ? '' : 'es') . ' · ' ?>largest piece <?= $dim($g['maxW']) ?> × <?= $dim($g['maxH']) ?>"</span></header>
        <div class="gt-ss-best mb-3">
            <div><small class="text-muted d-block">Best size</small><b class="size"><?= $size($best) ?>"</b></div>
            <div><small class="text-muted d-block">Glass used</small><b><?= $pctf($best['yield']) ?></b> · <?= $num($best['sheets']) ?> sheets</div>
            <?php if ($cur && $g['current'] === $g['best']): ?>
                <div class="text-success"><i class="bi bi-check-circle me-1"></i>That is a size you already have in Glass Sheets.</div>
            <?php elseif ($cur): ?>
                <div>Your best size in Glass Sheets is <b><?= $size($cur) ?>"</b> at <?= $pctf($cur['yield']) ?>.
                    With <?= $size($best) ?>" you would have bought <b><?= $num($save, 0) ?> sq ft</b> less glass<?= $cur['perSqft'] !== null ? ' (about <b>' . $money($save * $cur['perSqft']) . '</b> at the price of the ' . $size($cur) . ' sheet)' : '' ?>.</div>
            <?php else: ?>
                <div class="text-muted">This glass has no sheet size in Glass Sheets that fits every piece.</div>
            <?php endif ?>
        </div>
        <div class="table-responsive">
        <table class="table table-sm gt-dash-table gt-ss-table">
            <thead><tr><th>Sheet (in)</th><th class="text-end">Sheets</th><th class="text-end">Glass bought</th><th style="width:28%">Glass used</th><th class="text-end">Left as remnant</th><th class="text-end">Sheet cost</th><th></th></tr></thead>
            <tbody>
            <?php foreach (array_slice($g['sizes'], 0, 8, true) + array_filter($g['sizes'], static fn ($s) => $s['from'] === 'stock') as $k => $s): ?>
                <tr class="<?= $k === $g['best'] ? 'is-best' : '' ?><?= $s['misfit'] ? ' is-misfit' : '' ?>">
                    <td><?= $size($s) ?> <?= $tag($s['from']) ?></td>
                    <td class="text-end"><?= $num($s['sheets']) ?></td>
                    <td class="text-end"><?= $num($s['sheetSqft'], 0) ?> sq ft</td>
                    <td class="gt-ss-bar"><div class="gt-mini-bar"><i style="width: <?= round(100 * $s['yield']) ?>%"></i></div><small class="text-muted"><?= $pctf($s['yield']) ?></small></td>
                    <td class="text-end"><?= $num($s['remSqft'], 0) ?> sq ft</td>
                    <td class="text-end"><?= $s['cost'] !== null ? $money($s['cost']) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= $s['misfit'] ? '<span class="text-danger small">' . $num($s['misfit']) . ' don\'t fit</span>' : '' ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
    </section>
    <?php endforeach ?>
</div>

<div class="small text-muted mt-2">Worked out <?= esc($r['built']) ?>. Sheet cost only shows for sizes in Glass Sheets with a price. Sizes tried: the ones in Glass Sheets, common market sizes<?= $custom ? ' and the ones typed above' : '' ?>.</div>
<?php endif ?>
<?= $this->endSection() ?>
