<?php
use App\Models\OrderModel;
use App\Models\QuoteItemModel;

$trim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<script>
// Glass labels print on this same page, like in Factory Point: the label loads in a hidden frame and prints itself.
// With ZPL (Settings → Labels) the Zebra page shows in a panel over this one, to see that it was sent; Close goes back.
window.gtPrintLabel = function (url) {
    var zpl = <?= \App\Libraries\LabelPrint::isZpl() ? 'true' : 'false' ?>;
    var old = document.getElementById('gtLabelFrame');
    if (old) old.remove();
    var wrap = document.getElementById('gtLabelPanel');
    if (wrap) wrap.remove();
    var f = document.createElement('iframe');
    f.id = 'gtLabelFrame';
    f.title = 'Label';
    if (zpl) {
        wrap = document.createElement('div');
        wrap.id = 'gtLabelPanel';
        wrap.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(14,28,41,.45);display:flex;align-items:center;justify-content:center;padding:16px';
        f.style.cssText = 'width:min(680px,100%);height:min(560px,100%);border:0;border-radius:12px;background:#e9edf0;box-shadow:0 10px 40px rgba(0,0,0,.3)';
        wrap.addEventListener('click', function (e) { if (e.target === wrap) close(); });
        wrap.appendChild(f);
        document.body.appendChild(wrap);
    } else {
        f.style.cssText = 'position:fixed;left:-10000px;top:0;width:6in;height:6in;border:0';
        document.body.appendChild(f);
    }
    function close() { var w = document.getElementById('gtLabelPanel'); if (w) w.remove(); }
    window.gtCloseLabel = close;
    f.src = url;
};
window.addEventListener('message', function (e) { if (e.origin === location.origin && e.data === 'gt-label-close' && window.gtCloseLabel) window.gtCloseLabel(); });
document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('gtLabelPanel') && window.gtCloseLabel) window.gtCloseLabel(); });
document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-label-print]') : null;
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;   // Ctrl+click still opens it in a tab
    e.preventDefault();
    var c = document.getElementById('moNoType');
    window.gtPrintLabel(a.href + (c && c.checked ? '?no_type=1' : ''));
});
</script>
<form method="get" action="<?= site_url('move-order') ?>" class="gt-toolbar">
    <div class="gt-search">
        <i class="bi bi-search"></i>
        <input type="search" name="po" list="moPos" value="<?= esc($q) ?>" placeholder="Type a PO or order number: PO-0001, ORD-0001…" autocomplete="off" spellcheck="false" aria-label="PO or order number" autofocus>
        <datalist id="moPos">
            <?php foreach ($recent as $r): ?><option value="<?= esc($r['po_number']) ?>"><?= esc($r['order_number'] . ' · ' . ($r['client_company'] ?: $r['client_name'])) ?></option><?php endforeach ?>
        </datalist>
    </div>
    <button class="btn btn-gt"><i class="bi bi-search me-1"></i>Find</button>
</form>

<?php if ($q !== '' && ! $order): ?>
    <div class="gt-empty">
        <i class="bi bi-question-circle"></i>
        <h2 class="h4">No order for “<?= esc($q) ?>”</h2>
        <p class="text-muted mb-0">Check the PO. Only quotes that were passed to order can be moved.</p>
    </div>
<?php elseif (! $order): ?>
    <div class="gt-empty">
        <i class="bi bi-arrow-left-right"></i>
        <h2 class="h4">Move an order by hand</h2>
        <p class="text-muted mb-0">Find an order by its PO, change the status of each glass and save. The order's status updates on its own.</p>
    </div>
<?php else: ?>
    <form method="post" action="<?= site_url("move-order/{$order['id']}") ?>" class="gt-card gt-mo" id="moForm">
        <?= csrf_field() ?>
        <div class="gt-mo-head">
            <div>
                <div class="gt-mo-title"><?= esc($order['order_number']) ?> <span>PO <?= esc($quote['po_number']) ?></span></div>
                <div class="text-muted small"><?= esc(trim($cust['name'] . ($cust['company'] !== '' ? ' · ' . $cust['company'] : ''))) ?><?= $quote['project_name'] ? ' · ' . esc($quote['project_name']) : '' ?></div>
            </div>
            <div class="gt-mo-status"><span class="text-muted small me-2">Order status</span><?= OrderModel::badge($order['status']) ?></div>
        </div>
        <?php if ($order['status'] === 'cancelled'): ?>
            <div class="alert alert-warning small mb-3">This order is cancelled: its glass can be moved, but the order stays cancelled.</div>
        <?php endif ?>

        <div class="table-responsive">
            <table class="table align-middle gt-mo-table mb-0">
                <thead>
                    <tr>
                        <th>Glass ID</th><th>Mark</th><th>Reference</th><th>Glass</th><th>Size</th><th class="text-end">Qty</th><th>Now</th><th class="text-center">Label</th>
                        <th style="width:220px">
                            <select class="form-select form-select-sm" id="moAll" aria-label="Set every glass to">
                                <option value="">Set all to…</option>
                                <?php foreach (QuoteItemModel::STATUSES as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?>
                            </select>
                        </th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $l): $st = $l['status'] ?: 'ordered'; ?>
                    <tr>
                        <td class="fw-semibold text-nowrap"><?= esc($l['uid']) ?></td>
                        <td><?= esc((string) $l['mark'] ?: '—') ?></td>
                        <td><?= esc(($l['reference'] ?? '') ?: '—') ?></td>
                        <td class="small"><?= esc($l['glass_label']) ?></td>
                        <td class="text-nowrap"><?= $trim($l['width']) ?>" × <?= $trim($l['height']) ?>"</td>
                        <td class="text-end"><?= (int) $l['quantity'] ?></td>
                        <td><span class="badge gt-st gt-mo-st gt-mo-<?= esc($st) ?>"><?= esc(QuoteItemModel::STATUSES[$st] ?? $st) ?></span></td>
                        <td class="text-center"><a href="<?= site_url("move-order/glass/{$l['id']}/label") ?>" target="_blank" data-label-print class="btn btn-light btn-sm text-nowrap" title="Print the label of <?= esc($l['uid'], 'attr') ?>"><i class="bi bi-tag me-1"></i>Print</a></td>
                        <td>
                            <select class="form-select form-select-sm gt-mo-sel" name="status[<?= (int) $l['id'] ?>]" data-was="<?= esc($st) ?>" aria-label="New status of <?= esc($l['uid']) ?>">
                                <?php foreach (QuoteItemModel::STATUSES as $k => $v): ?><option value="<?= $k ?>" <?= $k === $st ? 'selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <div class="gt-mo-foot">
            <span class="text-muted small" id="moChanged">No changes yet.</span>
            <!-- Only for the labels printed here: they leave out the glass type (e.g. Ann), like in Factory Point. -->
            <label class="form-check d-inline-flex align-items-center gap-2 mb-0 small" style="padding-left:0;cursor:pointer">
                <input type="checkbox" class="form-check-input m-0" id="moNoType">
                <span>Hide glass type on labels</span>
            </label>
            <a href="<?= site_url("orders/{$order['id']}") ?>" class="btn btn-light"><i class="bi bi-box-seam me-1"></i>Open order</a>
            <button class="btn btn-gt" id="moSave" disabled><i class="bi bi-check-lg me-1"></i>Save statuses</button>
        </div>
    </form>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var form = document.getElementById('moForm');
    if (!form) return;
    var sels = form.querySelectorAll('.gt-mo-sel'), all = document.getElementById('moAll');
    function refresh() {
        var n = 0;
        sels.forEach(function (s) { var ch = s.value !== s.dataset.was; s.classList.toggle('is-changed', ch); if (ch) n++; });
        document.getElementById('moChanged').textContent = n ? n + (n === 1 ? ' glass will change.' : ' glasses will change.') : 'No changes yet.';
        document.getElementById('moSave').disabled = !n;
    }
    sels.forEach(function (s) { s.addEventListener('change', refresh); });
    all.addEventListener('change', function () { if (all.value) sels.forEach(function (s) { s.value = all.value; }); all.value = ''; refresh(); });
})();
</script>
<?= $this->endSection() ?>
