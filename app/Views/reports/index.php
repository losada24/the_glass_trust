<?php
use App\Controllers\Reports;
use App\Models\OrderModel;
use App\Models\QuoteModel;

$money  = static fn ($n) => '$' . number_format((float) $n, 0);
$money2 = static fn ($n) => '$' . number_format((float) $n, 2);
$num    = static fn ($n, $d = 0) => number_format((float) $n, $d);
$pct    = static fn ($a, $b) => $b > 0 ? (int) round(100 * $a / $b) : 0;
$dim    = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$dur    = static fn ($h) => $h < 48 ? round($h, 1) . ' h' : round($h / 24, 1) . ' days';

$donut = static function (array $parts, string $center, string $sub): string {
    $total = array_sum(array_column($parts, 0));
    $r = 52; $c = 2 * M_PI * $r; $off = 0; $o = '';
    foreach ($parts as [$v, $color]) {
        if ($v <= 0 || $total <= 0) { continue; }
        $len = $c * $v / $total;
        $o  .= '<circle r="' . $r . '" cx="70" cy="70" fill="none" stroke="' . $color . '" stroke-width="18" stroke-dasharray="' . round($len, 2) . ' ' . round($c - $len, 2) . '" stroke-dashoffset="' . round(-$off, 2) . '" transform="rotate(-90 70 70)"/>';
        $off += $len;
    }

    return '<svg viewBox="0 0 140 140" class="gt-donut" role="img"><circle r="' . $r . '" cx="70" cy="70" fill="none" class="gt-donut-track" stroke-width="18"/>' . $o
        . '<text x="70" y="68" text-anchor="middle" class="gt-donut-n">' . esc($center) . '</text><text x="70" y="88" text-anchor="middle" class="gt-donut-l">' . esc($sub) . '</text></svg>';
};

$sold    = $r['sold'];
$quoted  = $r['quoted'];
$conv    = $pct($r['converted'], (int) $quoted['n']);
$avg     = (int) $sold['n'] ? $sold['v'] / $sold['n'] : 0;
$sqftAll = array_sum(array_column($r['glass'], 'sqft'));
$y       = $r['yield'];
$yieldP  = $pct($y['pieceSqft'], $y['sheetSqft']);
$orderColors = ['new' => '#8aa4b8', 'in_production' => '#1a8bb0', 'ready' => '#2fb37a', 'delivered' => '#c9d4dc', 'cancelled' => '#e07a7a'];
$periodLabel = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-dash-head gt-rep-head">
    <div>
        <h1 class="gt-dash-title">Reports</h1>
        <div class="text-muted">How the company is doing · <?= esc($periodLabel) ?></div>
    </div>
    <form method="get" class="gt-rep-filter d-print-none">
        <select name="range" class="form-select form-select-sm" onchange="this.form.classList.toggle('is-custom', this.value === 'custom'); if (this.value !== 'custom') this.form.submit()">
            <?php foreach (Reports::RANGES as $k => $l): ?><option value="<?= $k ?>"<?= $k === $range ? ' selected' : '' ?>><?= esc($l) ?></option><?php endforeach ?>
        </select>
        <span class="gt-rep-custom<?= $range === 'custom' ? ' is-on' : '' ?>">
            <input type="date" name="from" value="<?= esc($from) ?>" class="form-control form-control-sm">
            <input type="date" name="to" value="<?= esc($to) ?>" class="form-control form-control-sm">
            <button class="btn btn-sm btn-gt">Apply</button>
        </span>
        <a href="<?= site_url('reports/sheet-sizes') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-aspect-ratio me-1"></i>Best sheet size</a>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
    </form>
</div>

<!-- Key numbers for the period -->
<div class="gt-dash-kpis">
    <div class="gt-kpi"><i class="bi bi-cash-stack"></i><div><b><?= $money($sold['v']) ?></b><span>Sales</span><small><?= (int) $sold['n'] ?> order<?= (int) $sold['n'] === 1 ? '' : 's' ?> · avg <?= $money($avg) ?></small></div></div>
    <div class="gt-kpi"><i class="bi bi-file-earmark-text"></i><div><b><?= $money($quoted['v']) ?></b><span>Quoted</span><small><?= (int) $quoted['n'] ?> quote<?= (int) $quoted['n'] === 1 ? '' : 's' ?></small></div></div>
    <div class="gt-kpi<?= (int) $quoted['n'] && $conv < 30 ? ' is-warn' : '' ?>"><i class="bi bi-bullseye"></i><div><b><?= $conv ?>%</b><span>Quotes turned into orders</span><small><?= (int) $r['converted'] ?> of <?= (int) $quoted['n'] ?></small></div></div>
    <div class="gt-kpi"><i class="bi bi-aspect-ratio"></i><div><b><?= $num($sqftAll) ?></b><span>Sq ft sold</span><small><?= $num(array_sum(array_column($r['glass'], 'pcs'))) ?> pieces</small></div></div>
    <div class="gt-kpi"><i class="bi bi-truck"></i><div><b><?= (int) $r['delivered']['pcs'] ?></b><span>Pieces delivered</span><small><?= (int) $r['delivered']['orders'] ?> order<?= (int) $r['delivered']['orders'] === 1 ? '' : 's' ?></small></div></div>
    <div class="gt-kpi<?= $y['sheets'] && $yieldP < 60 ? ' is-warn' : ($y['sheets'] ? ' is-good' : '') ?>"><i class="bi bi-recycle"></i><div><b><?= $y['sheets'] ? $yieldP . '%' : '—' ?></b><span>Glass used (yield)</span><small><?= $y['sheets'] ?> sheet<?= $y['sheets'] === 1 ? '' : 's' ?> cut</small></div></div>
</div>

<div class="gt-dash-grid">
    <!-- 1. Sales trend -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-graph-up-arrow"></i>Sales by month</h2><span>Last 12 months</span></header>
        <?php $mmax = max(1, ...array_map(static fn ($m) => max($m["v"], $m["q"]), array_values($r["months"]))); ?>
        <div class="gt-cols gt-rep-cols">
            <?php foreach ($r['months'] as $m => $v): ?>
                <div title="<?= date('F Y', strtotime($m . '-01')) ?>: sold <?= $money($v['v']) ?> (<?= $v['n'] ?> orders) · quoted <?= $money($v['q']) ?>">
                    <b><?= $v['v'] ? $money($v['v']) : '' ?></b>
                    <span class="pair"><em style="height: <?= max(2, round(100 * $v['q'] / $mmax)) ?>%"<?= $v['q'] ? '' : ' class="is-zero"' ?>></em><i style="height: <?= max(2, round(100 * $v['v'] / $mmax)) ?>%"<?= $v['v'] ? '' : ' class="is-zero"' ?>></i></span>
                    <small><?= date('M', strtotime($m . '-01')) ?></small>
                </div>
            <?php endforeach ?>
        </div>
        <div class="gt-dash-foot d-flex gap-3 flex-wrap">
            <span><span class="dot" style="background:#cfe3ec"></span> Quoted</span><span><span class="dot" style="background:#1a8bb0"></span> Sold (orders)</span>
            <span class="ms-auto"><?= $money(array_sum(array_column($r['months'], 'v'))) ?> sold in 12 months</span>
        </div>
    </section>

    <!-- Orders by status (right now) -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-pie-chart"></i>Orders by status</h2><span>Right now</span></header>
        <?php $os = $r['orderStatus']; ?>
        <div class="gt-donut-wrap">
            <?= $donut(array_map(static fn ($s) => [(int) ($os[$s] ?? 0), $orderColors[$s]], array_keys(OrderModel::STATUSES)), (string) array_sum($os), 'orders') ?>
            <ul class="gt-legend">
                <?php foreach (OrderModel::STATUSES as $s => $l): ?><li><span class="dot" style="background: <?= $orderColors[$s] ?>"></span><?= esc($l) ?><b><?= (int) ($os[$s] ?? 0) ?></b></li><?php endforeach ?>
            </ul>
        </div>
        <?php if ((int) $r['cancelled']['n']): ?><div class="gt-dash-foot text-danger"><?= (int) $r['cancelled']['n'] ?> cancelled in the period (<?= $money($r['cancelled']['v']) ?>)</div><?php endif ?>
    </section>

    <!-- 2. Top customers -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-trophy"></i>Top customers</h2><span><?= $r['newClients'] ?> new customer<?= $r['newClients'] === 1 ? '' : 's' ?> in the period</span></header>
        <?php if (! $r['clients']): ?><div class="gt-dash-empty">No orders in this period.</div><?php else: $cmax = max(1, (float) $r['clients'][0]['v']); ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>#</th><th>Customer</th><th class="text-end">Orders</th><th class="text-end">Sq ft</th><th class="text-end">Sales</th><th style="width:26%">Share of sales</th></tr></thead>
            <tbody>
            <?php foreach ($r['clients'] as $i => $c): ?>
                <tr>
                    <td class="text-muted"><?= $i + 1 ?></td>
                    <td class="fw-semibold"><?= esc($c['name']) ?><div class="small text-muted">Last order <?= date('M j', strtotime($c['last'])) ?></div></td>
                    <td class="text-end"><?= (int) $c['orders'] ?></td>
                    <td class="text-end"><?= $num($c['sqft'], 1) ?></td>
                    <td class="text-end fw-semibold"><?= $money2($c['v']) ?></td>
                    <td><div class="gt-mini-bar"><i style="width: <?= round(100 * $c['v'] / $cmax) ?>%"></i></div><small class="text-muted"><?= $pct($c['v'], $sold['v']) ?>%</small></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>

    <!-- 3. Glass sold by type -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-grid-1x2"></i>Glass sold by type</h2></header>
        <?php if (! $r['glass']): ?><div class="gt-dash-empty">No glass sold in this period.</div><?php endif ?>
        <ul class="gt-rep-list">
            <?php foreach ($r['glass'] as $g): ?>
                <li>
                    <div class="t"><span><?= esc($g['label'] ?: '—') ?></span><b><?= $money($g['v']) ?></b></div>
                    <div class="gt-mini-bar"><i style="width: <?= $pct($g['sqft'], $sqftAll) ?>%"></i></div>
                    <small class="text-muted"><?= $num($g['sqft'], 1) ?> sq ft · <?= (int) $g['pcs'] ?> pcs · <?= $pct($g['sqft'], $sqftAll) ?>% of sq ft · <?= $g['sqft'] > 0 ? $money2($g['v'] / $g['sqft']) : '—' ?>/sq ft</small>
                </li>
            <?php endforeach ?>
        </ul>
    </section>

    <!-- 4. Material yield -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-recycle"></i>Glass yield</h2><span>Sheets cut</span></header>
        <?php if (! $y['sheets']): ?><div class="gt-dash-empty">No sheets cut in this period.</div><?php else: $waste = max(0, $y['sheetSqft'] - $y['pieceSqft']); ?>
        <div class="gt-donut-wrap">
            <?= $donut([[$y['pieceSqft'], '#2fb37a'], [$waste, '#e0a43b']], $yieldP . '%', 'used') ?>
            <ul class="gt-legend">
                <li><span class="dot" style="background:#2fb37a"></span>Pieces<b><?= $num($y['pieceSqft'], 1) ?> sq ft</b></li>
                <li><span class="dot" style="background:#e0a43b"></span>Leftover<b><?= $num($waste, 1) ?> sq ft</b></li>
                <li><span class="dot" style="background:#8aa4b8"></span>Sheets<b><?= $y['sheets'] ?> · <?= $num($y['sheetSqft'], 0) ?> sq ft</b></li>
            </ul>
        </div>
        <ul class="gt-rep-mini">
            <li><span>Sheet cost</span><b><?= $money2($y['cost']) ?></b></li>
            <li><span>Cost per sq ft of pieces</span><b><?= $y['pieceSqft'] > 0 ? $money2($y['cost'] / $y['pieceSqft']) : '—' ?></b></li>
            <li><span>Remnants saved</span><b><?= (int) $r['remSaved']['n'] ?> · <?= $num($r['remSaved']['sqft'], 1) ?> sq ft</b></li>
            <li><span>Remnants reused</span><b><?= $r['remUsed'] ?></b></li>
        </ul>
        <?php if (count($y['by']) > 1): ?>
        <div class="gt-dash-foot">
            <?php foreach ($y['by'] as $g => $b): ?><div class="d-flex justify-content-between"><span class="text-truncate me-2"><?= esc($g) ?></span><b><?= $pct($b['pieceSqft'], $b['sheetSqft']) ?>%</b></div><?php endforeach ?>
        </div>
        <?php endif ?>
        <?php endif ?>
    </section>

    <!-- 5. Production and deliveries -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-stopwatch"></i>Production &amp; delivery</h2></header>
        <ul class="gt-rep-mini">
            <li><span>Pieces cut</span><b><?= (int) $y['pieces'] ?></b></li>
            <li><span>Orders finished (delivered)</span><b><?= $r['lead']['n'] ?></b></li>
            <li><span>Average order → delivered</span><b><?= $r['lead']['n'] ? $dur($r['lead']['avg']) : '—' ?></b></li>
            <li><span>Slowest order</span><b><?= $r['lead']['n'] ? $dur($r['lead']['max']) : '—' ?></b></li>
            <li><span>Delivery loads</span><b><?= (int) $r['delivered']['loads'] ?></b></li>
        </ul>
        <?php $days = $r['deliveredDays']; if ($days): $dmax = max($days); ?>
        <div class="gt-cols gt-rep-days">
            <?php foreach ($days as $d => $n): ?><div title="<?= date('M j', strtotime($d)) ?>: <?= $n ?> pieces"><b><?= $n ?></b><i style="height: <?= max(3, round(100 * $n / $dmax)) ?>%"></i><small><?= date('n/j', strtotime($d)) ?></small></div><?php endforeach ?>
        </div>
        <div class="gt-dash-foot">Pieces delivered per day</div>
        <?php endif ?>
    </section>

    <!-- 6. Late orders -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-exclamation-triangle"></i>Orders open over 7 days</h2></header>
        <?php if (! $r['late']): ?><div class="gt-dash-empty"><i class="bi bi-check-circle text-success me-1"></i>No late orders.</div><?php endif ?>
        <ul class="gt-rep-mini">
            <?php foreach ($r['late'] as $o): $age = (int) floor((time() - strtotime($o['created_at'])) / 86400); ?>
                <li><span><b><?= esc($o['po_number']) ?></b> · <?= esc($o['name']) ?><br><small class="text-muted"><?= esc(OrderModel::STATUSES[$o['status']] ?? $o['status']) ?></small></span><b class="text-danger"><?= $age ?> days</b></li>
            <?php endforeach ?>
        </ul>
    </section>

    <!-- 7. Open quotes -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-hourglass-split"></i>Quotes still to win</h2><span><?= (int) $r['openSum']['n'] ?> open · <?= $money($r['openSum']['v']) ?></span></header>
        <?php if (! $r['open']): ?><div class="gt-dash-empty">No open quotes.</div><?php else: ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>Quote</th><th>Customer</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Expires</th></tr></thead>
            <tbody>
            <?php foreach ($r['open'] as $q): $left = $q['valid_until'] ? (int) floor((strtotime($q['valid_until']) - strtotime(date('Y-m-d'))) / 86400) : null; ?>
                <tr>
                    <td><a href="<?= site_url('quotes/' . $q['id'] . '/edit') ?>" class="fw-semibold"><?= esc($q['po_number']) ?></a><div class="small text-muted"><?= date('M j', strtotime($q['quote_date'])) ?></div></td>
                    <td><?= esc($q['name']) ?></td>
                    <td><span class="gt-pill is-<?= esc($q['status'], 'attr') ?>"><?= esc(QuoteModel::STATUSES[$q['status']] ?? $q['status']) ?></span><?php if ($q['prod_requested_at']): ?> <span class="gt-pill is-in_production">Production requested</span><?php endif ?></td>
                    <td class="text-end fw-semibold"><?= $money2($q['total']) ?></td>
                    <td class="text-end"><?php if ($left === null): ?>—<?php elseif ($left < 0): ?><b class="text-danger">Expired</b><?php else: ?><b class="<?= $left <= 7 ? 'text-warning' : '' ?>"><?= $left ?> day<?= $left === 1 ? '' : 's' ?></b><?php endif ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>

    <!-- 8. Inventory -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-layers"></i>Inventory</h2><span>Right now</span></header>
        <?php $stockV = array_sum(array_map(static fn ($s) => (int) $s['quantity'] * (float) $s['price'], $r['stock'])); $low = count(array_filter($r['stock'], static fn ($s) => (int) $s['quantity'] <= (int) $s['min_alert'])); ?>
        <ul class="gt-rep-mini">
            <li><span>Glass Sheets value</span><b><?= $money2($stockV) ?></b></li>
            <li><span>Sheets on hand</span><b><?= array_sum(array_column($r['stock'], 'quantity')) ?></b></li>
            <li><span>Low on stock</span><b class="<?= $low ? 'text-danger' : '' ?>"><?= $low ?></b></li>
            <li><span>Remnants available</span><b><?= (int) $r['remnants']['pcs'] ?> · <?= $num($r['remnants']['sqft'], 1) ?> sq ft</b></li>
        </ul>
        <div class="gt-dash-foot">
            <?php foreach ($r['stock'] as $s): $isLow = (int) $s['quantity'] <= (int) $s['min_alert']; ?>
                <div class="d-flex justify-content-between<?= $isLow ? ' text-danger' : '' ?>"><span class="text-truncate me-2"><?= esc($s['thickness']) ?> <?= esc($s['exterior_tint']) ?> / <?= esc($s['interior_glass']) ?> · <?= $dim($s['width']) ?>×<?= $dim($s['height']) ?></span><b><?= (int) $s['quantity'] ?></b></div>
            <?php endforeach ?>
        </div>
    </section>

    <!-- 9. Dealers -->
    <section class="gt-card gt-dash-card gt-span-3">
        <header><h2><i class="bi bi-person-badge"></i>Dealers</h2><span>In the period</span></header>
        <?php if (! $r['dealers']): ?><div class="gt-dash-empty">No dealer users.</div><?php else: ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>Dealer</th><th>Company</th><th class="text-end">Quotes made</th><th class="text-end">Sent to production</th><th class="text-end">Orders</th><th class="text-end">Sales</th></tr></thead>
            <tbody>
            <?php foreach ($r['dealers'] as $u): ?>
                <tr><td class="fw-semibold"><?= esc($u['name']) ?></td><td><?= esc($u['client'] ?: '—') ?></td><td class="text-end"><?= (int) $u['quotes'] ?></td><td class="text-end"><?= (int) $u['requests'] ?></td><td class="text-end"><?= (int) $u['orders'] ?></td><td class="text-end fw-semibold"><?= $money2($u['v']) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>
</div>
<?= $this->endSection() ?>
