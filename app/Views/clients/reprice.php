<?php
$money   = static fn (float $v) => '$' . number_format($v, 2);
$pending = array_filter($rows, static fn ($r) => $r['changed']);
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-card mb-3" style="max-width:none">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div>
            <div class="fw-semibold"><?= esc($client['name']) ?><?= (string) $client['company'] !== '' ? ' · ' . esc($client['company']) : '' ?></div>
            <div class="small text-muted">Puts this client's <strong>current price list</strong> on their quotes made before a price change. Orders are not changed. Super Rush quotes use the client's Super Rush price. Discount %, tax %, delivery and the extra charge stay as they are.</div>
        </div>
        <a href="<?= site_url('clients') ?>" class="btn btn-light btn-sm ms-auto"><i class="bi bi-arrow-left me-1"></i>Clients</a>
    </div>
</div>

<form method="post" action="<?= site_url("clients/{$client['id']}/reprice") ?>" id="repriceForm" autocomplete="off">
    <?= csrf_field() ?>
    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th style="width:36px"><input type="checkbox" class="form-check-input" id="repriceAll" title="Select all" <?= $pending ? '' : 'disabled' ?>></th>
                    <th>PO</th><th>Status</th><th>Date</th><th>Changes</th>
                    <th class="text-end">Total now</th><th class="text-end">New total</th><th class="text-end">Difference</th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $rows): ?>
                <tr><td colspan="8" class="text-center text-muted py-5"><i class="bi bi-receipt d-block fs-3 mb-2 text-info"></i>This client has no quotes (orders are not listed here).</td></tr>
            <?php endif ?>
            <?php foreach ($rows as $r): $diff = round($r['new']['total'] - $r['old']['total'], 2); ?>
                <tr class="<?= $r['changed'] ? '' : 'text-muted' ?>">
                    <td><?php if ($r['changed']): ?><input type="checkbox" class="form-check-input gt-rp" name="quotes[]" value="<?= $r['id'] ?>" checked><?php endif ?></td>
                    <td class="text-nowrap">
                        <a class="gt-link fw-semibold" href="<?= site_url('quotes/' . $r['id'] . '/edit') ?>" target="_blank" rel="noopener"><?= esc($r['po']) ?></a>
                        <?php if ($r['project'] !== ''): ?><div class="text-muted"><?= esc($r['project']) ?></div><?php endif ?>
                    </td>
                    <td class="text-nowrap">
                        <span class="badge text-bg-light"><?= esc(ucfirst($r['status'])) ?></span>
                        <?php if ($r['rush']): ?><span class="badge text-bg-danger ms-1">Super Rush</span><?php endif ?>
                    </td>
                    <td class="text-nowrap"><?= esc(date('M j, Y', strtotime($r['date']))) ?></td>
                    <td style="min-width:240px">
                        <?php if (! $r['changed']): ?>
                            Already at current prices
                        <?php else: ?>
                            <?= count($r['lines']) ?> of <?= $r['items'] ?> line<?= $r['items'] === 1 ? '' : 's' ?>
                            <?php foreach (array_slice($r['lines'], 0, 4) as $l): ?>
                                <div class="text-muted text-truncate" style="max-width:340px"><?= esc($l['uid']) ?> · <?= esc($l['label']) ?>: <?= $money($l['old']) ?> → <strong><?= $money($l['price']) ?></strong>/sq ft</div>
                            <?php endforeach ?>
                            <?php if (count($r['lines']) > 4): ?><div class="text-muted">and <?= count($r['lines']) - 4 ?> more</div><?php endif ?>
                        <?php endif ?>
                    </td>
                    <td class="text-end text-nowrap"><?= $money($r['old']['total']) ?></td>
                    <td class="text-end text-nowrap fw-semibold"><?= $r['changed'] ? $money($r['new']['total']) : '—' ?></td>
                    <td class="text-end text-nowrap <?= $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : '') ?>"><?= $r['changed'] ? ($diff > 0 ? '+' : '') . $money($diff) : '—' ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if ($pending): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
            <span class="small text-muted"><?= count($pending) ?> quote<?= count($pending) === 1 ? '' : 's' ?> with a price change.</span>
            <button type="button" class="btn btn-gt ms-auto" id="repriceGo"><i class="bi bi-arrow-repeat me-1"></i>Update selected</button>
        </div>
    <?php endif ?>

    <!-- Asks for the admin code from Settings (verified on the server) before saving. -->
    <div class="modal fade gt-form-modal" id="repriceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update prices?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small" id="repriceText"></p>
                    <label class="form-label" for="reprice_code">Admin code</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                        <input type="password" class="form-control" id="reprice_code" name="admin_code" maxlength="60" autocomplete="off">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-gt" id="repriceSubmit"><i class="bi bi-arrow-repeat me-1"></i>Update prices</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    var all = document.getElementById('repriceAll'), boxes = document.querySelectorAll('.gt-rp'), go = document.getElementById('repriceGo');
    var modalEl = document.getElementById('repriceModal'), code = document.getElementById('reprice_code');
    function picked() { return Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length; }
    function sync() {
        var n = picked();
        if (go) { go.disabled = !n; go.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Update selected' + (n ? ' (' + n + ')' : ''); }
        if (all) { all.checked = n && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    }
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    if (go) go.addEventListener('click', function () {
        var n = picked();
        document.getElementById('repriceText').textContent = n + ' quote' + (n === 1 ? '' : 's') + ' will be saved with this client\'s current prices. This cannot be undone.';
        code.value = '';
        code.required = true;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
    modalEl.addEventListener('shown.bs.modal', function () { code.focus(); });
    modalEl.addEventListener('hidden.bs.modal', function () { code.required = false; });
    sync();
})();
</script>
<?= $this->endSection() ?>
