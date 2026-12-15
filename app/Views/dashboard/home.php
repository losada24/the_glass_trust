<?php
use App\Models\OrderModel;

$money = static fn ($n) => '$' . number_format((float) $n, 0);
$dim   = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$days  = static fn ($dt) => $dt ? max(0, (int) floor((time() - strtotime($dt)) / 86400)) : 0;
$pct   = static fn ($a, $b) => $b > 0 ? (int) round(100 * $a / $b) : 0;

// A donut chart from [label => [value, color]].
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

$orderColors = ['new' => '#8aa4b8', 'in_production' => '#1a8bb0', 'ready' => '#2fb37a', 'delivered' => '#c9d4dc', 'cancelled' => '#e07a7a'];
$o = $d['orders'] ?? [];
$activeOrders = (int) (($o['new'] ?? 0) + ($o['in_production'] ?? 0) + ($o['ready'] ?? 0));
$p = $d['pieces'] ?? null;
$toCut = $p ? $p['waiting'] + $p['boxed'] + $p['production'] : 0;
$qs = $d['quotes'] ?? [];
$openQ = (int) (($qs['draft']['n'] ?? 0) + ($qs['sent']['n'] ?? 0));
$openQv = (float) (($qs['draft']['v'] ?? 0) + ($qs['sent']['v'] ?? 0));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-dash-head">
    <div>
        <h1 class="gt-dash-title">Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= esc(session('user_name')) ?></h1>
        <div class="text-muted">Production and orders at a glance · <?= date('l, F j') ?></div>
    </div>
</div>

<?php if (\App\Libraries\MenuAccess::can('sheets')): ?><?= view('partials/low_stock') ?><?php endif ?>

<!-- Key numbers -->
<div class="gt-dash-kpis">
    <?php if ($p !== null): ?>
    <a href="<?= site_url('orders') ?>" class="gt-kpi"><i class="bi bi-box-seam"></i><div><b><?= $activeOrders ?></b><span>Open orders</span><small><?= (int) ($o['ready'] ?? 0) ?> ready to deliver</small></div></a>
    <a href="<?= site_url('process-orders') ?>" class="gt-kpi"><i class="bi bi-scissors"></i><div><b><?= $toCut ?></b><span>Pieces to cut</span><small><?= (int) $p['production'] ?> at the machine</small></div></a>
    <a href="<?= site_url('process-orders') ?>" class="gt-kpi<?= $p['waiting'] ? ' is-warn' : '' ?>"><i class="bi bi-inbox"></i><div><b><?= (int) $p['waiting'] ?></b><span>Pieces with no box</span><small>Waiting for “Add to production”</small></div></a>
    <?php endif ?>
    <?php if (isset($d['quotes'])): ?>
    <a href="<?= site_url('quotes') ?>" class="gt-kpi"><i class="bi bi-file-earmark-text"></i><div><b><?= $openQ ?></b><span>Open quotes</span><small><?= $money($openQv) ?> to win</small></div></a>
    <?php endif ?>
    <?php if (isset($d['lowStock'])): ?>
    <a href="<?= site_url('sheets') ?>" class="gt-kpi<?= $d['lowStock'] ? ' is-bad' : '' ?>"><i class="bi bi-layers"></i><div><b><?= $d['lowStock'] ?></b><span>Glass Sheets low</span><small>At or below their alert</small></div></a>
    <?php endif ?>
    <?php if (isset($d['racks'])): ?>
    <a href="<?= site_url('racks') ?>" class="gt-kpi"><i class="bi bi-bookshelf"></i><div><b><?= $d['racks']['used'] ?>/<?= $d['racks']['total'] ?></b><span>Racks in use</span><small><?= (int) $d['racks']['pieces'] ?> pieces stored</small></div></a>
    <?php endif ?>
</div>

<div class="gt-dash-grid">
<?php if ($p !== null): $flow = [['Waiting for a box', $p['waiting'], '#e0a43b'], ['In a box', $p['boxed'], '#8aa4b8'], ['At the machine', $p['production'], '#1a8bb0'], ['Cut', $p['cut'], '#2fb37a'], ['Packed / ready', $p['later'], '#7a64c8']]; $ft = array_sum(array_column($flow, 1)); ?>
    <!-- Where the pieces of open orders are -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-diagram-3"></i>Production flow</h2><span><?= $ft ?> pieces in open orders</span></header>
        <div class="gt-flow-bar">
            <?php foreach ($flow as [$l, $v, $c]): if (! $v) { continue; } ?><i style="flex: <?= $v ?>; background: <?= $c ?>" title="<?= esc($l) ?>: <?= $v ?>"></i><?php endforeach ?>
            <?php if (! $ft): ?><i style="flex:1" class="is-empty"></i><?php endif ?>
        </div>
        <div class="gt-flow-steps">
            <?php foreach ($flow as $k => [$l, $v, $c]): ?>
                <div><span class="dot" style="background: <?= $c ?>"></span><b><?= $v ?></b><small><?= esc($l) ?> · <?= $pct($v, $ft) ?>%</small></div>
                <?php if ($k < count($flow) - 1): ?><i class="bi bi-chevron-right arrow"></i><?php endif ?>
            <?php endforeach ?>
        </div>
    </section>

    <!-- Orders by status -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-pie-chart"></i>Orders by status</h2></header>
        <div class="gt-donut-wrap">
            <?= $donut(array_map(static fn ($s) => [(int) ($o[$s] ?? 0), $orderColors[$s]], array_keys(OrderModel::STATUSES)), (string) array_sum($o), 'orders') ?>
            <ul class="gt-legend">
                <?php foreach (OrderModel::STATUSES as $s => $l): ?><li><span class="dot" style="background: <?= $orderColors[$s] ?>"></span><?= esc($l) ?><b><?= (int) ($o[$s] ?? 0) ?></b></li><?php endforeach ?>
            </ul>
        </div>
    </section>

    <!-- Oldest open orders -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-hourglass-split"></i>Oldest open orders</h2><a href="<?= site_url('orders') ?>">All orders</a></header>
        <?php if (! $d['oldest']): ?><div class="gt-dash-empty">No open orders.</div><?php else: ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Status</th><th class="text-end">Waiting</th><th style="width:28%">Cut</th></tr></thead>
            <tbody>
            <?php foreach ($d['oldest'] as $r): $age = $days($r['created_at']); $cp = $pct((int) $r['cut'], (int) $r['pcs']); ?>
                <tr>
                    <td><a href="<?= site_url('process-orders') ?>?po=<?= rawurlencode($r['po_number']) ?>" class="fw-semibold"><?= esc($r['po_number']) ?></a><div class="small text-muted"><?= esc($r['order_number']) ?> · <?= date('M j', strtotime($r['created_at'])) ?></div></td>
                    <td><?= esc($r['client_name'] ?: ($r['walkin_company'] ?: $r['walkin_name']) ?: '—') ?><div class="small text-muted"><?= esc($r['project_name'] ?: '') ?></div></td>
                    <td><span class="gt-pill is-<?= esc($r['status'], 'attr') ?>"><?= esc(OrderModel::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
                    <td class="text-end"><b class="<?= $age >= 7 ? 'text-danger' : ($age >= 3 ? 'text-warning' : '') ?>"><?= $age ?> day<?= $age === 1 ? '' : 's' ?></b></td>
                    <td><div class="gt-mini-bar"><i style="width: <?= $cp ?>%"></i></div><small class="text-muted"><?= (int) $r['cut'] ?>/<?= (int) $r['pcs'] ?> pieces · <?= $cp ?>%</small></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>

    <!-- New orders, last 14 days -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-bar-chart"></i>New orders</h2><span>Last 14 days</span></header>
        <?php $max = max(1, max($d['daily'])); ?>
        <div class="gt-cols">
            <?php foreach ($d['daily'] as $day => $n): ?>
                <div title="<?= date('M j', strtotime($day)) ?>: <?= $n ?>"><b><?= $n ?: '' ?></b><i style="height: <?= max(3, round(100 * $n / $max)) ?>%"<?= $n ? '' : ' class="is-zero"' ?>></i><small><?= date('j', strtotime($day)) ?></small></div>
            <?php endforeach ?>
        </div>
        <div class="gt-dash-foot"><?= array_sum($d['daily']) ?> orders in 14 days</div>
    </section>
<?php endif ?>

<?php if (isset($d['boxes'])): ?>
    <!-- Production boxes -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-boxes"></i>Production boxes</h2><a href="<?= site_url('process-orders') ?>">Process Orders</a></header>
        <?php if (! $d['boxes']): ?><div class="gt-dash-empty">No open boxes.</div><?php endif ?>
        <ul class="gt-box-list">
            <?php foreach ($d['boxes'] as $b): $cp = $pct((int) $b['cut'], (int) $b['pcs']); ?>
                <li class="<?= $b['status'] === 'production' ? 'is-prod' : '' ?>">
                    <div class="t"><b><?= esc($b['box_number']) ?></b> <span class="gt-pill <?= $b['status'] === 'production' ? 'is-ready' : 'is-new' ?>"><?= $b['status'] === 'production' ? 'At the machine' : 'Open' ?></span></div>
                    <div class="s"><?= esc($b['glass_label']) ?></div>
                    <div class="gt-mini-bar"><i style="width: <?= $cp ?>%"></i></div>
                    <small class="text-muted"><?= (int) $b['cut'] ?>/<?= (int) $b['pcs'] ?> cut</small>
                </li>
            <?php endforeach ?>
        </ul>
        <div class="gt-dash-foot"><?= (int) $d['sheetsCut'] ?> sheet<?= $d['sheetsCut'] === 1 ? '' : 's' ?> fully cut in the last 7 days</div>
    </section>
<?php endif ?>

<?php if (isset($d['stock'])): ?>
    <!-- Glass Sheets stock -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-layers"></i>Glass Sheets stock</h2><a href="<?= site_url('sheets') ?>">Glass Sheets</a></header>
        <?php if (! $d['stock']): ?><div class="gt-dash-empty">No Glass Sheets yet.</div><?php endif ?>
        <?php $smax = max(1, ...array_map(static fn ($s) => max((int) $s['quantity'], (int) $s['min_alert'] * 2), $d['stock'] ?: [['quantity' => 1, 'min_alert' => 0]])); ?>
        <ul class="gt-stock-list">
            <?php foreach ($d['stock'] as $s): $low = (int) $s['quantity'] <= (int) $s['min_alert']; ?>
                <li class="<?= $low ? 'is-low' : '' ?>">
                    <div class="t"><span><?= esc($s['thickness']) ?> <?= esc($s['glass_type'] ?? '') ?> · <?= esc($s['exterior_tint']) ?> / <?= esc($s['interior_glass']) ?> · <?= $dim($s['width']) ?>×<?= $dim($s['height']) ?></span><b><?= (int) $s['quantity'] ?></b></div>
                    <div class="gt-stock-bar"><i style="width: <?= round(100 * (int) $s['quantity'] / $smax) ?>%"></i><em style="left: <?= round(100 * (int) $s['min_alert'] / $smax) ?>%" title="Alert at <?= (int) $s['min_alert'] ?>"></em></div>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>

<?php if (isset($d['racks'])): ?>
    <!-- Racks -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-bookshelf"></i>Racks</h2><a href="<?= site_url('racks') ?>">Racks</a></header>
        <div class="gt-donut-wrap">
            <?= $donut([[$d['racks']['used'], '#1a8bb0'], [$d['racks']['total'] - $d['racks']['used'], '#cfe3ec']], $pct($d['racks']['used'], $d['racks']['total']) . '%', 'in use') ?>
            <ul class="gt-legend">
                <?php if (! $d['rackClients']): ?><li class="text-muted">All racks are empty.</li><?php endif ?>
                <?php foreach ($d['rackClients'] as $name => $n): ?><li><span class="dot" style="background:#1a8bb0"></span><?= esc($name ?: '—') ?><b><?= $n ?> pcs</b></li><?php endforeach ?>
            </ul>
        </div>
    </section>
<?php endif ?>

<?php if (isset($d['quotes'])): $won = (int) ($qs['approved']['n'] ?? 0); $lost = (int) ($qs['rejected']['n'] ?? 0); $sent = (int) ($qs['sent']['n'] ?? 0); ?>
    <!-- Sales -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-graph-up-arrow"></i>Sales this month</h2><span><?= date('F') ?></span></header>
        <div class="gt-sales">
            <div><small>Quoted</small><b><?= $money($d['quotesMonth']['v']) ?></b><span><?= (int) $d['quotesMonth']['n'] ?> quote<?= (int) $d['quotesMonth']['n'] === 1 ? '' : 's' ?></span></div>
            <div><small>Turned into orders</small><b><?= $money($d['wonMonth']['v']) ?></b><span><?= (int) $d['wonMonth']['n'] ?> order<?= (int) $d['wonMonth']['n'] === 1 ? '' : 's' ?></span></div>
        </div>
        <div class="gt-win">
            <div class="d-flex justify-content-between small"><span>Quotes won</span><b><?= $pct($won, $won + $lost + $sent) ?>%</b></div>
            <div class="gt-mini-bar is-thick"><i style="width: <?= $pct($won, $won + $lost + $sent) ?>%"></i></div>
            <small class="text-muted"><?= $won ?> approved · <?= $sent ?> waiting · <?= $lost ?> rejected</small>
        </div>
    </section>
<?php endif ?>
</div>
<?= $this->endSection() ?>
