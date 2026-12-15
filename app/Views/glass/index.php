<?php
use App\Models\GlassModel;

$hasInput = old('_id') !== null;
$reopen   = $hasInput && session('errors');
$afterDup = $hasInput && session('duplicate');
$o        = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;

$selects = [
    'category'       => ['Category', GlassModel::CATEGORIES],
    'thickness'      => ['Thickness', GlassModel::THICKNESS],
    'laminate'       => ['Laminate', GlassModel::LAMINATE],
    'exterior_tint'  => ['Exterior tint', GlassModel::EXTERIOR],
    'interior_glass' => ['Interior glass', GlassModel::INTERIOR],
    'glass_type'     => ['Glass type', GlassModel::TYPES],
];
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : ($afterDup ? 'data-reopen-after="' . esc((string) old('_id')) . '"' : '');
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search glass: category, thickness, laminate, tint, price…" autocomplete="off" spellcheck="false" aria-label="Search glass">
            <kbd class="gt-kbd" title="Press / to search">/</kbd>
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <button type="button" class="btn btn-gt ms-auto" data-gt-new><i class="bi bi-plus-lg me-1"></i>New glass</button>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th>Preview</th>
                    <th data-sort="text">Category</th>
                    <th data-sort="num">Thickness</th>
                    <th data-sort="text">Laminate</th>
                    <th data-sort="text">Exterior tint</th>
                    <th data-sort="text">Interior glass</th>
                    <th data-sort="text">Glass type</th>
                    <th data-sort="text">Description</th>
                    <th data-sort="num" class="text-end">Price / sq ft</th>
                    <th data-sort="num" class="text-end">Super rush / sq ft</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $items): ?>
                <tr><td colspan="12" class="text-center text-muted py-4">No glass configured yet.</td></tr>
            <?php endif ?>
            <?php foreach ($items as $g):
                $item = [
                    'id' => (int) $g['id'], 'category' => $g['category'] ?: 'Laminated', 'thickness' => $g['thickness'], 'laminate' => $g['laminate'],
                    'interior_glass' => $g['interior_glass'], 'exterior_tint' => $g['exterior_tint'], 'glass_type' => $g['glass_type'] ?? 'Ann',
                    'description' => $g['description'], 'price_sqft' => $g['price_sqft'], 'price_super_rush_sqft' => $g['price_super_rush_sqft'] ?? 0, 'is_active' => (int) $g['is_active'],
                ];
                // Numeric value of a fractional thickness (5/16" => 0.3125) so it sorts correctly.
                $t = trim((string) $g['thickness'], '" ');
                $thick = str_contains($t, '/') ? (((float) explode('/', $t)[1]) ? (float) explode('/', $t)[0] / (float) explode('/', $t)[1] : 0) : (float) $t;
                $single = GlassModel::isSingle($g['category'] ?? null);
                $haystack = strtolower(implode(' ', [$g['category'] ?? '', $single ? 'single sheet' : '', $g['thickness'], $g['laminate'], $g['interior_glass'], $g['exterior_tint'], $g['glass_type'] ?? '', $g['description'],
                    number_format((float) $g['price_sqft'], 2), number_format((float) ($g['price_super_rush_sqft'] ?? 0), 2), $g['is_active'] ? 'active' : 'inactive'])); ?>
                <?php $draw = ['interior' => $g['interior_glass'], 'exterior' => $g['exterior_tint'], 'laminate' => $g['laminate'], 'single' => $single,
                               'dims' => false, 'tags' => false, 'legend' => false]; ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>">
                    <td><div class="gt-sheet-draw gt-glass-thumb" data-sheet="<?= esc(json_encode($draw), 'attr') ?>"></div></td>
                    <td><span class="badge gt-cat-<?= esc(strtolower($g['category'] ?: 'laminated'), 'attr') ?>"><?= esc($g['category'] ?: 'Laminated') ?></span><?php if ($single): ?><div class="small text-muted">Single sheet</div><?php endif ?></td>
                    <td class="fw-semibold" data-sort="<?= $thick ?>"><?= esc($g['thickness']) ?></td>
                    <td><?= esc($g['laminate'] ?: '—') ?></td>
                    <td><?= $single ? '<span class="text-muted">—</span>' : esc($g['exterior_tint'] ?: '—') ?></td>
                    <td><?= esc($g['interior_glass'] ?: '—') ?></td>
                    <td><span class="badge text-bg-light border"><?= esc($g['glass_type'] ?: '—') ?></span></td>
                    <td class="small text-muted"><?= esc($g['description'] ?? '—') ?></td>
                    <td class="text-end" data-sort="<?= (float) $g['price_sqft'] ?>">$<?= number_format((float) $g['price_sqft'], 2) ?></td>
                    <td class="text-end" data-sort="<?= (float) ($g['price_super_rush_sqft'] ?? 0) ?>">$<?= number_format((float) ($g['price_super_rush_sqft'] ?? 0), 2) ?></td>
                    <td><?= $g['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $g['id'] ?>"
                                data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("glass/{$g['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete glass?" data-confirm="This glass will be removed from every client's price list. This cannot be undone.">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="12" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No glass matches your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>
<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form class="modal-content" method="post" action="<?= site_url('glass') ?>" autocomplete="off"
              data-base="<?= site_url('glass') ?>" data-new-title="New glass" data-edit-title="Edit glass">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New glass</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="row g-4">
                <div class="col-lg-7">
                <div class="row g-3">
                    <?php foreach ($selects as $field => [$label, $options]): ?>
                        <div class="col-md-6" data-field="<?= $field ?>">
                            <label class="form-label" for="<?= $field ?>"><?= $label ?></label>
                            <select class="form-select" id="<?= $field ?>" name="<?= $field ?>" required<?= $field === 'category' ? ' data-default="Laminated"' : '' ?>>
                                <option value="" disabled <?= $o($field, $field === 'category' ? 'Laminated' : '') === '' ? 'selected' : '' ?>>Select…</option>
                                <?php foreach ($options as $opt): ?>
                                    <option value="<?= esc($opt) ?>" <?= $o($field, $field === 'category' ? 'Laminated' : '') === $opt ? 'selected' : '' ?>><?= esc($opt) ?></option>
                                <?php endforeach ?>
                                <?php if ($field === 'category'): foreach (GlassModel::OLD_CATEGORIES as $old): ?>
                                    <option value="<?= esc($old) ?>" hidden><?= esc($old) ?> (old)</option>
                                <?php endforeach; endif ?>
                            </select>
                        </div>
                    <?php endforeach ?>
                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label" for="description">Description</label>
                            <button type="button" class="btn btn-link btn-sm p-0" id="descAuto"><i class="bi bi-magic me-1"></i>Auto-generate</button>
                        </div>
                        <input class="form-control" id="description" name="description" maxlength="255" value="<?= esc($o('description')) ?>" placeholder="Generated from the selections above">
                        <div class="form-text" id="descHint">Format: lite + exterior tint (outside) &nbsp;+&nbsp; 0.090 laminate &nbsp;+&nbsp; lite + interior glass (inside). You can edit it manually.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="price_sqft">Price per square foot</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" min="0" class="form-control" id="price_sqft" name="price_sqft" value="<?= esc($o('price_sqft')) ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="price_super_rush_sqft">Super rush price per square foot</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" min="0" class="form-control" id="price_super_rush_sqft" name="price_super_rush_sqft" value="<?= esc($o('price_super_rush_sqft')) ?>">
                        </div>
                    </div>
                    <div class="col-md-6 d-flex align-items-end pb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>
                </div>
                <div class="col-lg-5">
                    <div class="gt-sheet-preview"><div id="glassPreview" class="gt-sheet-draw gt-sheet-draw-lg"></div></div>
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
<script src="<?= base_url('assets/js/sheet-draw.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/sheet-draw.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.gt-glass-thumb[data-sheet]').forEach(function (el) {
        GTSheet.render(el, JSON.parse(el.dataset.sheet));
    });

    var LITE = <?= json_encode(GlassModel::LITE) ?>;
    var CAT_THICK = <?= json_encode(GlassModel::CATEGORY_THICKNESS) ?>;
    var $ = function (id) { return document.getElementById(id); };
    var desc = $('description');
    var hintLam = $('descHint').innerHTML;
    var single = function () { return $('category').value && $('category').value !== 'Laminated'; };

    // Monolithic glass is one sheet: no laminate and no second tint, only its own thicknesses.
    function applyCategory() {
        var cat = $('category').value || 'Laminated', one = single();
        if (!$('category').value) $('category').value = 'Laminated';
        Array.prototype.forEach.call($('thickness').options, function (o) {
            if (!o.value) return;
            o.hidden = o.disabled = (CAT_THICK[cat] || []).indexOf(o.value) < 0;
        });
        if ($('thickness').selectedOptions[0] && $('thickness').selectedOptions[0].disabled) $('thickness').value = '';
        if (one && !$('thickness').value && CAT_THICK[cat].length === 1) $('thickness').value = CAT_THICK[cat][0];
        ['laminate', 'exterior_tint'].forEach(function (id) {
            document.querySelector('[data-field="' + id + '"]').hidden = one;
            $(id).required = !one;
            if (one) $(id).value = '';
        });
        document.querySelector('label[for="interior_glass"]').textContent = one ? 'Glass color' : 'Interior glass';
        $('descHint').innerHTML = one ? 'Format: thickness + glass type + color (one single sheet). You can edit it manually.' : hintLam;
    }

    function build() {
        if (!$('thickness').value) return '';
        if (single()) return [$('thickness').value.replace(/["\s]/g, ''), $('glass_type').value, $('interior_glass').value].join(' ').replace(/\s+/g, ' ').trim();
        var lite = ((LITE[$('thickness').value] || '') + ' ' + $('glass_type').value).trim();
        return [
            (lite + ' ' + $('exterior_tint').value).trim(),
            ('0.090 ' + $('laminate').value).trim(),
            (lite + ' ' + $('interior_glass').value).trim()
        ].join(' + ');
    }

    // Keep the description in sync until the user types their own text.
    var auto = true;
    function resync() { auto = desc.value.trim() === '' || desc.value.trim() === build(); }
    $('gtFormModal').addEventListener('gt:filled', function () { applyCategory(); resync(); });
    applyCategory();
    resync();

    $('category').addEventListener('change', function () { applyCategory(); if (auto) desc.value = build(); });
    ['thickness', 'laminate', 'interior_glass', 'exterior_tint', 'glass_type'].forEach(function (id) {
        $(id).addEventListener('change', function () { if (auto) desc.value = build(); });
    });
    desc.addEventListener('input', function () { auto = false; });
    $('descAuto').addEventListener('click', function () { auto = true; desc.value = build(); });

    // Live glass preview inside the modal (same drawing as Glass sheets, without measurements).
    function preview() {
        GTSheet.render($('glassPreview'), {
            interior: $('interior_glass').value, exterior: $('exterior_tint').value, laminate: $('laminate').value,
            single: single(), dims: false
        });
    }
    ['category', 'laminate', 'interior_glass', 'exterior_tint'].forEach(function (id) { $(id).addEventListener('change', preview); });
    $('gtFormModal').addEventListener('gt:filled', preview);
    preview();
});
</script>
<?= $this->endSection() ?>
