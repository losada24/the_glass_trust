<?php
$when = static fn ($d) => $d ? date('M j, g:i a', strtotime($d)) : '';
$cur  = $sel !== '' ? $groups[$sel] : null;
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?php if (! $groups): ?>
    <div class="gt-empty">
        <i class="bi bi-truck"></i>
        <h2 class="h4">No orders ready for delivery</h2>
        <p class="text-muted mb-0">An order shows up here when all its glass is cut.</p>
    </div>
<?php else: ?>
<section class="gt-card gt-dlv-pick">
    <form method="get" action="<?= site_url('organize-deliveries') ?>" class="gt-dlv-form">
        <label class="form-label" for="dlvCustomer">Customer with orders ready for delivery</label>
        <div class="gt-dlv-row">
            <select class="form-select" id="dlvCustomer" name="c" onchange="this.form.submit()">
                <option value="">Pick a company…</option>
                <?php foreach ($groups as $k => $g): ?>
                    <option value="<?= esc($k, 'attr') ?>" <?= $k === $sel ? 'selected' : '' ?>><?= esc($g['label']) ?> · <?= count($g['orders']) ?> order<?= count($g['orders']) === 1 ? '' : 's' ?><?= $g['printed'] ? ' · ✓ printed ' . esc($when($g['printed_at'])) : '' ?></option>
                <?php endforeach ?>
            </select>
            <?php if ($cur): ?>
                <a href="<?= site_url('organize-deliveries/sheet?c=' . rawurlencode($sel)) ?>" target="_blank" class="btn btn-gt"><i class="bi bi-printer me-1"></i>Print racks</a>
            <?php endif ?>
        </div>
    </form>
</section>

<?php if ($cur): ?>
<section class="gt-card gt-dlv-cur">
    <div class="gt-dlv-head">
        <div>
            <h2 class="h5 mb-0"><?= esc($cur['label']) ?></h2>
            <?php if ($cur['company'] !== '' && $cur['name'] !== ''): ?><div class="text-muted small"><?= esc($cur['name']) ?></div><?php endif ?>
        </div>
        <?php if ($cur['printed']): ?>
            <span class="gt-dlv-printed is-done"><i class="bi bi-check2-circle me-1"></i>Printed <?= esc($when($cur['printed_at'])) ?><?= $cur['printed_by'] ? ' by ' . esc($cur['printed_by']) : '' ?></span>
        <?php else: ?>
            <span class="gt-dlv-printed"><i class="bi bi-printer me-1"></i>Not printed yet</span>
        <?php endif ?>
        <form method="post" action="<?= site_url('organize-deliveries/printed') ?>" data-confirm="The racks sheet of <?= esc($cur['label'], 'attr') ?> is marked as printed. You can still print it again." data-confirm-title="Mark as printed?" data-confirm-label="Mark as printed">
            <?= csrf_field() ?><input type="hidden" name="c" value="<?= esc($sel, 'attr') ?>">
            <button class="btn btn-light"><i class="bi bi-check2-square me-1"></i>Mark as printed</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Order</th><th>PO</th><th>Project</th><th>Job site</th><th>Racks</th><th>Racks sheet</th></tr></thead>
            <tbody>
            <?php foreach ($cur['orders'] as $ord): ?>
                <tr>
                    <td class="fw-semibold"><a href="<?= site_url("orders/{$ord['id']}") ?>" class="gt-po"><?= esc($ord['order_number']) ?></a></td>
                    <td><?= esc($ord['po_number']) ?></td>
                    <td><?= esc($ord['project_name'] ?: '—') ?></td>
                    <td class="small text-muted"><?= esc($ord['job_address'] ?: '—') ?></td>
                    <td class="small">
                        <?php $rks = $poRacks[(int) $ord['quote_id']] ?? []; ?>
                        <?php if (! $rks): ?><span class="text-muted">Not in a rack</span><?php endif ?>
                        <?php foreach ($rks as $rk): ?>
                            <span class="badge rounded-pill me-1 mb-1 <?= $rk['is_bo'] ? 'text-bg-danger' : 'text-bg-light border' ?>" style="font-weight:600" title="<?= esc(($rk['name'] !== '' ? $rk['name'] . ' · ' : '') . $rk['pieces'] . ' piece' . ($rk['pieces'] === 1 ? '' : 's') . ($rk['is_bo'] ? ' · B/O: not on the racks sheet' : ''), 'attr') ?>"><?= esc($rk['code']) ?> · <?= (int) $rk['pieces'] ?><?= $rk['is_bo'] ? ' · B/O' : '' ?></span>
                        <?php endforeach ?>
                    </td>
                    <td><?= $ord['racks_printed_at'] ? '<span class="gt-dlv-printed is-done"><i class="bi bi-check2-circle me-1"></i>' . esc($when($ord['racks_printed_at'])) . '</span>' : '<span class="text-muted small">Not printed</span>' ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
