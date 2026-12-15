<?php
$hasInput   = old('_id') !== null;
$reopen     = $hasInput && session('errors');
$o          = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : '';
$num        = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search products: code, name, supplier…" autocomplete="off" spellcheck="false" aria-label="Search products">
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <button type="button" class="btn btn-gt ms-auto" data-gt-new><i class="bi bi-plus-lg me-1"></i>New product</button>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">Code</th>
                    <th data-sort="text">Product</th>
                    <th data-sort="text">Supplier</th>
                    <th data-sort="num" class="text-end">Stock</th>
                    <th data-sort="num" class="text-end">Min alert</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $products): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No products yet. Add the supplier products you use every day with “New product”.</td></tr>
            <?php endif ?>
            <?php foreach ($products as $p):
                $low  = (int) $p['is_active'] === 1 && (float) $p['quantity'] <= (float) $p['min_alert'];
                $unit = $units[$p['unit']] ?? $p['unit'];
                $item = [
                    'id' => (int) $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'description' => (string) ($p['description'] ?? ''),
                    'unit' => $p['unit'], 'quantity' => (float) $p['quantity'], 'min_alert' => (float) $p['min_alert'],
                    'supplier_id' => $p['supplier_id'] !== null ? (int) $p['supplier_id'] : '', 'is_active' => (int) $p['is_active'],
                ];
                $haystack = strtolower(implode(' ', [$p['code'], $p['name'], $p['description'] ?? '', $p['supplier_name'] ?? '', $unit, $p['is_active'] ? 'active' : 'inactive', $low ? 'low stock' : ''])); ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>" class="<?= $low ? 'table-warning' : '' ?>">
                    <td data-sort="<?= esc(strtolower($p['code']), 'attr') ?>"><code><?= esc($p['code']) ?></code></td>
                    <td data-sort="<?= esc(strtolower($p['name']), 'attr') ?>">
                        <div class="fw-semibold"><?= esc($p['name']) ?></div>
                        <?php if (! empty($p['description'])): ?><div class="text-muted small"><?= esc($p['description']) ?></div><?php endif ?>
                    </td>
                    <td><?= esc($p['supplier_name'] ?? '—') ?></td>
                    <td class="text-end text-nowrap" data-sort="<?= (float) $p['quantity'] ?>">
                        <span class="fw-semibold <?= $low ? 'text-danger' : '' ?>"><?= $num($p['quantity']) ?></span> <span class="text-muted small"><?= esc($unit) ?></span>
                        <?php if ($low): ?><div class="small text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Low stock</div><?php endif ?>
                    </td>
                    <td class="text-end" data-sort="<?= (float) $p['min_alert'] ?>"><?= $num($p['min_alert']) ?></td>
                    <td><?= $p['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $p['id'] ?>"
                                data-item="<?= esc(json_encode($item), 'attr') ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("products/{$p['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete product?" data-confirm="<?= esc('Delete ' . $p['name'] . ' (' . $p['code'] . ') and its stock? This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No products match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" action="<?= site_url('products') ?>" autocomplete="off"
              data-base="<?= site_url('products') ?>" data-new-title="New product" data-edit-title="Edit product">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="p_code">Code</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-upc"></i></span>
                            <input class="form-control" id="p_code" name="code" list="pCodeList" maxlength="60" value="<?= esc($o('code')) ?>" required>
                        </div>
                        <datalist id="pCodeList">
                            <?php foreach ($catalog as $c): ?><option value="<?= esc($c['sku']) ?>"><?= esc($c['name']) ?></option><?php endforeach ?>
                        </datalist>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="p_name">Product name</label>
                        <input class="form-control" id="p_name" name="name" maxlength="150" value="<?= esc($o('name')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="p_desc">Description</label>
                        <input class="form-control" id="p_desc" name="description" maxlength="1000" value="<?= esc($o('description')) ?>" placeholder="Optional">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="p_supplier">Supplier</label>
                        <select class="form-select" id="p_supplier" name="supplier_id">
                            <option value="">— None —</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $o('supplier_id') === (string) $s['id'] ? 'selected' : '' ?>><?= esc($s['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="p_unit">Unit</label>
                        <select class="form-select" id="p_unit" name="unit" data-default="ea" required>
                            <?php foreach ($units as $k => $label): ?>
                                <option value="<?= esc($k) ?>" <?= $o('unit', 'ea') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="p_qty">Stock</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-stack"></i></span>
                            <input type="number" step="0.01" min="0" class="form-control" id="p_qty" name="quantity" value="<?= esc($o('quantity', '0')) ?>" data-default="0" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="p_min">Min alert</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-bell"></i></span>
                            <input type="number" step="0.01" min="0" class="form-control" id="p_min" name="min_alert" value="<?= esc($o('min_alert', '0')) ?>" data-default="0" required title="Alert when the stock is at or below this number">
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="p_active" name="is_active" value="1" <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="p_active">Active</label>
                        </div>
                        <div class="form-text">When a purchase order is received, lines with this same code can add their quantity to this product’s stock.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/datatable.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/datatable.js') ?>"></script>
<script src="<?= base_url('assets/js/crud-modal.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/crud-modal.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Picking a supplier's product code fills the empty fields from that supplier product.
    var catalog = <?= json_encode(array_map(static fn ($c) => ['sku' => (string) $c['sku'], 'name' => $c['name'], 'unit' => $c['unit'], 'supplier_id' => (int) $c['supplier_id']], $catalog)) ?>;
    var code = document.getElementById('p_code');
    code.addEventListener('change', function () {
        var v = code.value.trim().toLowerCase();
        var hit = catalog.find(function (c) { return c.sku.trim().toLowerCase() === v; });
        if (!hit) return;
        var name = document.getElementById('p_name'), sup = document.getElementById('p_supplier'), unit = document.getElementById('p_unit');
        if (!name.value.trim()) name.value = hit.name;
        if (!sup.value) sup.value = String(hit.supplier_id);
        if (unit.querySelector('option[value="' + hit.unit + '"]')) unit.value = hit.unit;
    });
});
</script>
<?= $this->endSection() ?>
