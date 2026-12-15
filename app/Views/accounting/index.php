<?php
use App\Models\OrderModel;

/** @var \App\Libraries\QuickBooks $qbo */
$fmt       = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
$connected = $qbo->connected();
$sandbox   = $qbo->env() === 'sandbox';
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?php $qs = http_build_query(array_filter(['from' => $from, 'to' => $to, 'all' => $type === 'customers' && $all ? 1 : null, 'order' => $type === 'invoices' && $orderId ? $orderId : null]));
$pickOrders = array_values(array_filter($orders, static fn ($o) => $o['status'] !== 'cancelled'));
$picked     = null;
foreach ($pickOrders as $o) {
    if ((int) $o['id'] === $orderId) {
        $picked = $o;
    }
} ?>
<form method="get" action="<?= site_url('accounting') ?>" class="gt-toolbar flex-wrap align-items-end" autocomplete="off">
    <div>
        <label class="form-label mb-1" for="exp_type">Export</label>
        <select class="form-select" id="exp_type" name="type">
            <option value="invoices" <?= $type === 'invoices' ? 'selected' : '' ?>>Invoices</option>
            <option value="customers" <?= $type === 'customers' ? 'selected' : '' ?>>Customers</option>
        </select>
    </div>
    <div>
        <label class="form-label mb-1" for="exp_from">From</label>
        <input type="date" class="form-control" id="exp_from" name="from" value="<?= esc($from) ?>" required>
    </div>
    <div>
        <label class="form-label mb-1" for="exp_to">To</label>
        <input type="date" class="form-control" id="exp_to" name="to" value="<?= esc($to) ?>" required>
    </div>
    <div id="exp_order_box" <?= $type === 'invoices' ? '' : 'hidden' ?>>
        <label class="form-label mb-1" for="exp_order">PO</label>
        <select class="form-select" id="exp_order" name="order" style="max-width:24rem">
            <option value="">All orders in these dates</option>
            <?php foreach ($pickOrders as $o): ?>
                <option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === $orderId ? 'selected' : '' ?>><?= esc(trim(($o['po_number'] !== '' && $o['po_number'] !== null ? 'PO ' . $o['po_number'] . ' · ' : '') . $o['order_number'] . ' · ' . $o['client_name'])) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <div class="form-check mb-2" id="exp_all_box" <?= $type === 'customers' ? '' : 'hidden' ?>>
        <input class="form-check-input" type="checkbox" id="exp_all" name="all" value="1" <?= $all ? 'checked' : '' ?>>
        <label class="form-check-label" for="exp_all">Every active client</label>
    </div>
    <button type="submit" class="btn btn-gt"><i class="bi bi-table me-1"></i>Preview</button>
    <?php if ($isAdmin): ?><a href="<?= site_url('settings#quickbooks') ?>" class="ms-auto text-decoration-none" title="Settings → QuickBooks"><?php else: ?><span class="ms-auto"><?php endif ?>
        <?php if ($connected): ?>
            <span class="badge gt-st gt-st-approved"><i class="bi bi-check-circle me-1"></i>QuickBooks connected<?= $sandbox ? ' · Sandbox' : '' ?></span>
        <?php else: ?>
            <span class="badge gt-st gt-st-draft"><i class="bi bi-circle me-1"></i>QuickBooks not connected</span>
        <?php endif ?>
    <?= $isAdmin ? '</a>' : '</span>' ?>
</form>

<?php if ($preview !== null): [$head, $rows] = $preview; ?>
<div class="gt-card p-0 mb-4" style="max-width:none">
    <div class="d-flex flex-wrap align-items-center gap-2 p-3 border-bottom">
        <div>
            <strong><?= $type === 'invoices' ? 'Invoices' : 'Customers' ?></strong>
            <span class="text-muted small ms-1">
                <?php if ($type === 'invoices'):
                    $amountCol = array_search('ItemAmount', $head, true); ?>
                    <?= count(array_unique(array_column($rows, 0))) ?> invoices · <?= count($rows) ?> lines · $<?= number_format(array_sum(array_map('floatval', array_column($rows, $amountCol))), 2) ?> before tax
                <?php else: ?>
                    <?= count($rows) ?> customers
                <?php endif ?>
                <?php if ($type === 'invoices' && $orderId): ?>
                · only <?= esc($picked ? trim(($picked['po_number'] ? 'PO ' . $picked['po_number'] . ' · ' : '') . $picked['order_number']) : 'the chosen order') ?>
                <?php else: ?>
                · <?= date('M j, Y', strtotime($from)) ?> – <?= date('M j, Y', strtotime($to)) ?>
                <?php endif ?>
                <?php if ($type === 'invoices' && $readyOnly && ! $orderId): ?>· <i class="bi bi-box-seam"></i> only orders with every glass Ready for delivery<?php endif ?>
            </span>
        </div>
        <?php if ($rows): ?>
            <a href="<?= site_url('accounting/export/' . $type) . '?' . $qs ?>" class="btn btn-gt ms-auto"><i class="bi bi-download me-1"></i><?= $type === 'invoices' && $orderId ? 'Download this invoice' : 'Download CSV' ?></a>
        <?php endif ?>
    </div>
    <?php if (! $rows): ?>
        <p class="text-muted text-center py-5 mb-0"><i class="bi bi-inbox d-block fs-3 mb-2"></i><?= $type === 'invoices' && $orderId ? 'This order has no lines to export.' : 'Nothing to export in these dates.' ?></p>
    <?php else: ?>
        <div class="table-responsive" style="max-height:60vh">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light" style="position:sticky;top:0;z-index:1">
                    <tr><?php foreach ($head as $h): ?><th class="text-nowrap"><?= esc($h) ?></th><?php endforeach ?></tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr><?php foreach ($r as $i => $v): ?><td class="<?= is_numeric($v) && $head[$i] !== 'InvoiceNo' ? 'text-end ' : '' ?><?= $head[$i] === 'ItemDescription' ? '' : 'text-nowrap' ?>"><?= esc((string) $v) ?></td><?php endforeach ?></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</div>
<?php endif ?>

<?php if ($connected && $orders): ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search orders: order #, PO, customer, QuickBooks status…" autocomplete="off" spellcheck="false" aria-label="Search orders">
            <kbd class="gt-kbd" title="Press / to search">/</kbd>
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">Order</th>
                    <th data-sort="text">PO</th>
                    <th data-sort="text">Customer</th>
                    <th data-sort="text">Created</th>
                    <th data-sort="num" class="text-end">Total</th>
                    <th data-sort="text">Status</th>
                    <th data-sort="text">QuickBooks</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o):
                $l = $links[(int) $o['id']] ?? null; ?>
                <tr>
                    <td class="text-nowrap fw-semibold"><a href="<?= site_url("orders/{$o['id']}") ?>" class="gt-po"><?= esc($o['order_number']) ?></a></td>
                    <td class="text-nowrap"><?= esc($o['po_number']) ?></td>
                    <td class="text-nowrap"><?= esc($o['client_name']) ?><?php if ($o['client_company']): ?> <span class="text-muted small"><?= esc($o['client_company']) ?></span><?php endif ?></td>
                    <td class="text-nowrap" data-sort="<?= esc($o['created_at']) ?>"><?= $fmt($o['created_at']) ?></td>
                    <td class="text-end fw-semibold text-nowrap" data-sort="<?= (float) $o['total'] ?>">$<?= number_format((float) $o['total'], 2) ?></td>
                    <td><?= OrderModel::badge($o['status']) ?></td>
                    <td>
                        <?php if (! $l): ?>
                            <span class="text-muted small">Not sent</span>
                        <?php elseif ($l['status'] === 'error'): ?>
                            <span class="badge gt-st gt-st-rejected" title="<?= esc($l['error'], 'attr') ?>"><i class="bi bi-exclamation-triangle me-1"></i>Error</span>
                            <?php if ($l['qbo_id']): ?><div class="small text-muted">Invoice <?= esc($l['doc_number']) ?> sent before</div><?php endif ?>
                            <div class="small text-danger text-wrap" style="max-width:22rem"><?= esc($l['error']) ?></div>
                        <?php else: ?>
                            <span class="badge gt-st gt-st-approved"><i class="bi bi-check-circle me-1"></i>Invoice <?= esc($l['doc_number']) ?></span>
                            <div class="small text-muted"><?= $fmt($l['updated_at']) ?></div>
                        <?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($o['status'] !== 'cancelled'): ?>
                            <a href="<?= site_url('accounting') . '?' . http_build_query(['type' => 'invoices', 'from' => $from, 'to' => $to, 'order' => (int) $o['id']]) ?>" class="btn btn-sm btn-outline-secondary me-1" title="Preview and export only this invoice (CSV)"><i class="bi bi-filetype-csv"></i></a>
                        <?php endif ?>
                        <?php if ($o['status'] !== 'cancelled' && $readyOnly && ! isset($ready[(int) $o['quote_id']])): ?>
                            <span class="d-inline-block" tabindex="0" title="Waiting: it is sent once every glass is Ready for delivery">
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled><i class="bi bi-hourglass-split me-1"></i>Not ready</button>
                            </span>
                        <?php elseif ($o['status'] !== 'cancelled'): ?>
                        <form method="post" action="<?= site_url("accounting/orders/{$o['id']}/send") ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm <?= $l && $l['qbo_id'] ? 'btn-outline-secondary' : 'btn-gt' ?>" title="<?= $l && $l['qbo_id'] ? 'Update the invoice in QuickBooks' : 'Send to QuickBooks as an invoice' ?>">
                                <i class="bi bi-send me-1"></i><?= $l && $l['qbo_id'] ? 'Update' : 'Send' ?>
                            </button>
                        </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="8" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No orders match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>
<?php elseif ($connected): ?>
    <div class="gt-empty">
        <i class="bi bi-calculator"></i>
        <h2 class="h4">No orders to send</h2>
        <p class="text-muted mb-0">Orders appear here once a quote is passed to order.</p>
    </div>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('exp_type').addEventListener('change', function () {
    document.getElementById('exp_all_box').hidden = this.value !== 'customers';
    document.getElementById('exp_order_box').hidden = this.value !== 'invoices';
});
</script>
<?= $this->endSection() ?>
