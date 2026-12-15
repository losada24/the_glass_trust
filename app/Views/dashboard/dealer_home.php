<?php
use App\Models\OrderModel;
use App\Models\QuoteModel;

$money = static fn ($n) => '$' . number_format((float) $n, 2);
$pct   = static fn ($a, $b) => $b > 0 ? (int) round(100 * $a / $b) : 0;
$can   = static fn (string ...$s) => \App\Libraries\MenuAccess::can(...$s);

// A donut chart from [[value, color]].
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
$o  = $d['orders'] ?? [];
$qs = $d['quotes'] ?? [];
$openQ  = (int) (($qs['draft']['n'] ?? 0) + ($qs['sent']['n'] ?? 0));
$openQv = (float) (($qs['draft']['v'] ?? 0) + ($qs['sent']['v'] ?? 0));
$inProd = (int) (($o['new'] ?? 0) + ($o['in_production'] ?? 0));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-dash-head">
    <div>
        <h1 class="gt-dash-title">Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= esc(session('user_name')) ?></h1>
        <div class="text-muted"><?= $client ? esc($client['company'] ?: $client['name']) . ' · your quotes and orders' : 'Your quotes and orders' ?> · <?= date('l, F j') ?></div>
    </div>
    <?php if ($client && $can('new-quote')): ?><a href="<?= site_url('quotes/new') ?>" class="btn btn-gt"><i class="bi bi-plus-circle me-1"></i>New quote</a><?php endif ?>
</div>

<?php if (! $client): ?>
    <div class="gt-card gt-dash-card"><div class="gt-dash-empty">Your user is not linked to a client yet. Ask an admin to link it in Users.</div></div>
<?php else: ?>

<div class="gt-dash-kpis">
    <a href="<?= site_url('quotes') ?>" class="gt-kpi"><i class="bi bi-file-earmark-text"></i><div><b><?= $openQ ?></b><span>Open quotes</span><small><?= $money($openQv) ?> quoted</small></div></a>
    <a href="<?= site_url('orders') ?>" class="gt-kpi"><i class="bi bi-gear-wide-connected"></i><div><b><?= $inProd ?></b><span>Orders in production</span><small><?= (int) ($o['new'] ?? 0) ?> new · <?= (int) ($o['in_production'] ?? 0) ?> being cut</small></div></a>
    <a href="<?= site_url('orders') ?>" class="gt-kpi<?= ($o['ready'] ?? 0) ? ' is-good' : '' ?>"><i class="bi bi-box-seam"></i><div><b><?= (int) ($o['ready'] ?? 0) ?></b><span>Ready for delivery</span><small>All their glass is cut</small></div></a>
    <a href="<?= site_url('orders') ?>" class="gt-kpi"><i class="bi bi-truck"></i><div><b><?= (int) ($o['delivered'] ?? 0) ?></b><span>Delivered</span><small><?= $money($d['bought']['v']) ?> ordered in <?= date('Y') ?></small></div></a>
</div>

<div class="gt-dash-grid">
    <!-- Open orders -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-hourglass-split"></i>My orders in progress</h2><a href="<?= site_url('orders') ?>">All orders</a></header>
        <?php if (! $d['open']): ?><div class="gt-dash-empty">You have no orders in progress.</div><?php else: ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>Order</th><th>Project</th><th>Status</th><th class="text-end">Total</th><th style="width:28%">Cut</th></tr></thead>
            <tbody>
            <?php foreach ($d['open'] as $r): $cp = $pct((int) $r['cut'], (int) $r['pcs']); ?>
                <tr>
                    <td><a href="<?= site_url("orders/{$r['id']}") ?>" class="fw-semibold"><?= esc($r['order_number']) ?></a><div class="small text-muted"><?= esc($r['po_number']) ?> · <?= date('M j', strtotime($r['created_at'])) ?></div></td>
                    <td><?= esc($r['project_name'] ?: '—') ?></td>
                    <td><?= OrderModel::badge($r['status']) ?></td>
                    <td class="text-end"><?= $money($r['total']) ?></td>
                    <td><div class="gt-mini-bar"><i style="width: <?= $cp ?>%"></i></div><small class="text-muted"><?= (int) $r['cut'] ?>/<?= (int) $r['pcs'] ?> pieces · <?= $cp ?>%</small></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>

    <!-- Orders by status -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-pie-chart"></i>My orders by status</h2></header>
        <div class="gt-donut-wrap">
            <?= $donut(array_map(static fn ($s) => [(int) ($o[$s] ?? 0), $orderColors[$s]], array_keys(OrderModel::STATUSES)), (string) array_sum($o), 'orders') ?>
            <ul class="gt-legend">
                <?php foreach (OrderModel::STATUSES as $s => $l): ?><li><span class="dot" style="background: <?= $orderColors[$s] ?>"></span><?= esc($l) ?><b><?= (int) ($o[$s] ?? 0) ?></b></li><?php endforeach ?>
            </ul>
        </div>
    </section>

    <!-- Recent quotes -->
    <section class="gt-card gt-dash-card gt-span-2">
        <header><h2><i class="bi bi-file-earmark-text"></i>My recent quotes</h2><a href="<?= site_url('quotes') ?>">All quotes</a></header>
        <?php if (! $d['recentQuotes']): ?><div class="gt-dash-empty">No open quotes.</div><?php else: ?>
        <div class="table-responsive">
        <table class="table gt-dash-table">
            <thead><tr><th>PO</th><th>Project</th><th>Status</th><th class="text-end">Total</th></tr></thead>
            <tbody>
            <?php foreach ($d['recentQuotes'] as $q): ?>
                <tr>
                    <td><a href="<?= site_url("quotes/{$q['id']}/edit") ?>" class="fw-semibold"><?= esc($q['po_number']) ?></a><div class="small text-muted"><?= date('M j, Y', strtotime($q['quote_date'])) ?></div></td>
                    <td><?= esc($q['project_name'] ?: '—') ?></td>
                    <td><span class="badge gt-st gt-st-<?= esc($q['status'], 'attr') ?>"><?= esc(QuoteModel::STATUSES[$q['status']] ?? $q['status']) ?></span></td>
                    <td class="text-end"><?= $money($q['total']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </section>

    <!-- Account -->
    <section class="gt-card gt-dash-card">
        <header><h2><i class="bi bi-building"></i>My account</h2></header>
        <ul class="gt-legend gt-dealer-acct">
            <li><i class="bi bi-person me-2"></i><?= esc($client['name']) ?></li>
            <?php if ($client['company']): ?><li><i class="bi bi-building me-2"></i><?= esc($client['company']) ?></li><?php endif ?>
            <?php if ($client['email']): ?><li><i class="bi bi-envelope me-2"></i><?= esc($client['email']) ?></li><?php endif ?>
            <li><i class="bi bi-credit-card me-2"></i>Payment terms<b><?= esc($client['payment_terms'] ?: '—') ?></b></li>
            <li><i class="bi bi-shield-check me-2"></i>Tax exempt<b><?= (int) $client['tax_exempt'] ? 'Yes' : 'No' ?></b></li>
            <li><i class="bi bi-receipt me-2"></i>Orders in <?= date('Y') ?><b><?= (int) $d['bought']['n'] ?> · <?= $money($d['bought']['v']) ?></b></li>
        </ul>
        <?php if ($d['delivered']): ?>
            <div class="gt-dash-foot">Last delivered: <?php foreach ($d['delivered'] as $i => $r): ?><?= $i ? ', ' : '' ?><a href="<?= site_url("orders/{$r['id']}") ?>"><?= esc($r['order_number']) ?></a><?php endforeach ?></div>
        <?php endif ?>
    </section>
</div>
<?php endif ?>
<?= $this->endSection() ?>
