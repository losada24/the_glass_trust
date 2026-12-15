<?php
$hasInput = old('_id') !== null;
$reopen   = $hasInput && session('errors');
$afterDup = $hasInput && session('duplicate');
$o        = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : ($afterDup ? 'data-reopen-after="' . esc((string) old('_id')) . '"' : '');

$trim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$glassLabel = static fn (array $g) => \App\Models\GlassModel::label($g);
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-toolbar">
    <div class="gt-search">
        <i class="bi bi-search"></i>
        <input type="search" id="sheetSearch" placeholder="Search sheets: glass, tint, size, supplier, code, price…" autocomplete="off" spellcheck="false" aria-label="Search glass sheets">
        <kbd class="gt-kbd" title="Press / to search">/</kbd>
        <button type="button" class="gt-search-clear" id="sheetSearchClear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
    </div>
    <?php // Show only the sheets of one glass description (same filter as the Production boxes; works together with the search).
    $glassOpts = [];
    foreach ($sheets as $x) {
        $gl = \App\Models\GlassModel::label($x);
        $glassOpts[$gl] = ($glassOpts[$gl] ?? 0) + 1;
    }
    ksort($glassOpts, SORT_NATURAL | SORT_FLAG_CASE);
    if ($glassOpts): ?>
    <select id="sheetGlassFilter" class="form-select gt-glass-filter" aria-label="Show the sheets of one glass" title="Show only the sheets of this glass">
        <option value="">All glass (<?= count($sheets) ?> sheets)</option>
        <?php foreach ($glassOpts as $gl => $n): ?><option value="<?= esc($gl, 'attr') ?>"><?= esc($gl) ?> (<?= $n ?>)</option><?php endforeach ?>
    </select>
    <style>.gt-glass-filter { width: auto; max-width: 340px; }</style>
    <?php endif ?>
    <p class="gt-count text-muted mb-0" id="sheetCount" data-total="<?= count($sheets) ?>"><?= count($sheets) ?> sheet(s)</p>
    <?php if ($glassList): ?>
        <button type="button" class="btn btn-gt" data-gt-new><i class="bi bi-plus-lg me-1"></i>New sheet</button>
    <?php else: ?>
        <a href="<?= site_url('glass') ?>" class="btn btn-light"><i class="bi bi-grid-1x2 me-1"></i>Add a glass first</a>
    <?php endif ?>
</div>

<?= view('partials/low_stock') ?>

<?php if (! $sheets): ?>
    <div class="gt-empty">
        <i class="bi bi-layers"></i>
        <h2 class="h4">No glass sheets yet</h2>
        <p class="text-muted mb-0"><?= $glassList ? 'Add the sheets you buy: glass type, size, price and supplier.' : 'Create at least one glass in the Glass section, then come back to add sheets.' ?></p>
    </div>
<?php endif ?>

<div class="gt-sheet-grid">
    <?php foreach ($sheets as $s):
        $area   = ((float) $s['width'] * (float) $s['height']) / 144;
        $perSq  = $area > 0 ? (float) $s['price'] / $area : 0;
        $draw   = ['width' => (float) $s['width'], 'height' => (float) $s['height'], 'interior' => $s['interior_glass'], 'exterior' => $s['exterior_tint'], 'laminate' => $s['laminate']];
        $low    = (int) $s['is_active'] === 1 && (int) $s['quantity'] <= (int) $s['min_alert'];
        $item   = ['id' => (int) $s['id'], 'glass_id' => (int) $s['glass_id'], 'width' => (float) $s['width'], 'height' => (float) $s['height'],
                   'price' => (float) $s['price'], 'quantity' => (int) $s['quantity'], 'min_alert' => (int) $s['min_alert'], 'supplier' => $s['supplier'], 'code' => (string) ($s['code'] ?? ''), 'is_active' => (int) $s['is_active']]; ?>
        <?php $haystack = strtolower(implode(' ', [$s['thickness'], $s['laminate'], $s['interior_glass'], $s['exterior_tint'], $s['description'], $s['supplier'], (string) ($s['code'] ?? ''), $trim($s['width']) . 'x' . $trim($s['height']), $trim($s['width']) . ' ' . $trim($s['height']), number_format((float) $s['price'], 2), $s['quantity'] . ' sheets', $s['is_active'] ? 'active' : 'inactive', $low ? 'low stock low' : '', (int) $s['quantity'] === 0 ? 'out of stock' : ''])); ?>
        <article class="gt-sheet-card <?= $s['is_active'] ? '' : 'is-inactive' ?> <?= $low ? 'is-low' : '' ?>" data-search="<?= esc($haystack, 'attr') ?>" data-glass="<?= esc(\App\Models\GlassModel::label($s), 'attr') ?>">
            <?php if ($low): ?><div class="gt-low-flag"><i class="bi bi-exclamation-triangle-fill"></i>Low stock</div><?php endif ?>
            <div class="gt-sheet-qty <?= (int) $s['quantity'] === 0 ? 'is-zero' : ($low ? 'is-low' : '') ?>">
                <span class="gt-qty-num"><?= number_format((int) $s['quantity']) ?></span>
                <span class="gt-qty-label"><?= (int) $s['quantity'] === 0 ? 'Out of stock' : ((int) $s['quantity'] === 1 ? 'sheet' : 'sheets') ?></span>
            </div>
            <div class="gt-sheet-draw" data-sheet="<?= esc(json_encode($draw), 'attr') ?>"></div>
            <div class="gt-sheet-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="gt-sheet-title"><?= esc($s['thickness']) ?> <span><?= esc($s['laminate'] ?: 'Single sheet') ?></span></div>
                        <div class="gt-sheet-sub"><?= esc($s['exterior_tint']) ?> / <?= esc($s['interior_glass']) ?></div>
                    </div>
                    <?= $s['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?>
                </div>
                <div class="gt-sheet-desc"><?= esc($s['description'] ?? '') ?></div>
                <div class="gt-sheet-meta">
                    <?php if (($s['code'] ?? '') !== ''): ?><span><i class="bi bi-upc"></i><?= esc($s['code']) ?></span><?php endif ?>
                    <?php if ($s['supplier'] !== ''): ?><span><i class="bi bi-building"></i><?= esc($s['supplier']) ?></span><?php endif ?>
                    <span><i class="bi bi-aspect-ratio"></i><?= $trim($s['width']) ?>" &times; <?= $trim($s['height']) ?>" &middot; <?= number_format($area, 2) ?> sq ft</span>
                </div>
                <div class="gt-sheet-foot">
                    <div>
                        <div class="gt-sheet-price">$<?= number_format((float) $s['price'], 2) ?></div>
                        <div class="gt-sheet-persq">$<?= number_format($perSq, 2) ?> / sq ft</div>
                        <div class="gt-sheet-alertline <?= $low ? 'is-low' : '' ?>"><i class="bi bi-bell"></i>Alert at &le; <?= (int) $s['min_alert'] ?></div>
                    </div>
                    <div class="text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $s['id'] ?>"
                                data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("sheets/{$s['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete glass sheet?" data-confirm="This sheet and its stock quantity will be removed. This cannot be undone.">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </div>
                </div>
            </div>
        </article>
    <?php endforeach ?>
</div>

<div class="gt-empty gt-no-results" id="sheetNoResults" hidden>
    <i class="bi bi-search"></i>
    <h2 class="h4">No sheets match your search</h2>
    <p class="text-muted mb-3">Try a different word, a size like <code>96x130</code>, or a supplier name.</p>
    <button type="button" class="btn btn-light" id="sheetNoResultsClear">Clear search</button>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form class="modal-content" method="post" action="<?= site_url('sheets') ?>" autocomplete="off"
              data-base="<?= site_url('sheets') ?>" data-new-title="New glass sheet" data-edit-title="Edit glass sheet">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New glass sheet</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="glass_id">Glass</label>
                                <select class="form-select" id="glass_id" name="glass_id" required>
                                    <option value="" disabled <?= $o('glass_id') === '' ? 'selected' : '' ?>>Select a glass…</option>
                                    <?php foreach ($glassList as $g): ?>
                                        <option value="<?= $g['id'] ?>" <?= $o('glass_id') === (string) $g['id'] ? 'selected' : '' ?>
                                                data-interior="<?= esc($g['interior_glass']) ?>" data-exterior="<?= esc($g['exterior_tint']) ?>"
                                                data-laminate="<?= esc($g['laminate']) ?>" data-description="<?= esc($g['description'] ?? '') ?>"
                                                data-code="<?= esc(\App\Models\GlassModel::sheetCodePrefix($g), 'attr') ?>">
                                            <?= esc($glassLabel($g)) ?>
                                        </option>
                                    <?php endforeach ?>
                                </select>
                                <div class="form-text" id="glassDesc">&nbsp;</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="width">Width</label>
                                <div class="input-group">
                                    <input type="number" step="0.001" min="0.001" class="form-control" id="width" name="width" value="<?= esc($o('width')) ?>" required>
                                    <span class="input-group-text">in</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="height">Height</label>
                                <div class="input-group">
                                    <input type="number" step="0.001" min="0.001" class="form-control" id="height" name="height" value="<?= esc($o('height')) ?>" required>
                                    <span class="input-group-text">in</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="quantity">Quantity</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-stack"></i></span>
                                    <input type="number" step="1" min="0" class="form-control" id="quantity" name="quantity" value="<?= esc($o('quantity', '1')) ?>" data-default="1" required>
                                    <span class="input-group-text">sheets</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="min_alert">Min alert</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-bell"></i></span>
                                    <input type="number" step="1" min="0" class="form-control" id="min_alert" name="min_alert" value="<?= esc($o('min_alert', '0')) ?>" data-default="0" required title="Alert when the quantity is at or below this number">
                                    <span class="input-group-text">sheets</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="price">Sheet price</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="price" name="price" value="<?= esc($o('price')) ?>" required>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="supplier">Supplier company</label>
                                <input class="form-control" id="supplier" name="supplier" list="supplierList" maxlength="120" value="<?= esc($o('supplier')) ?>" placeholder="Optional">
                                <datalist id="supplierList">
                                    <?php foreach ($suppliers as $sup): ?><option value="<?= esc($sup) ?>"><?php endforeach ?>
                                </datalist>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="code">Code</label>
                                <input class="form-control font-monospace" id="code" name="code" maxlength="60" value="<?= esc($o('code')) ?>" placeholder="Choose a glass and size" readonly tabindex="-1" title="Generated from the glass and the size">
                                <div class="small text-danger fw-semibold mt-1" id="codeTaken" hidden></div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                                <div class="form-text mt-2" id="sheetArea"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="gt-sheet-preview"><div id="sheetPreview" class="gt-sheet-draw gt-sheet-draw-lg"></div></div>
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
<script src="<?= base_url('assets/js/crud-modal.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/crud-modal.js') ?>"></script>
<script src="<?= base_url('assets/js/sheet-draw.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/sheet-draw.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Cards
    document.querySelectorAll('.gt-sheet-draw[data-sheet]').forEach(function (el) {
        GTSheet.render(el, JSON.parse(el.dataset.sheet));
    });

    var $ = function (id) { return document.getElementById(id); };

    // ---- Search: filters the cards as you type (all words must match) ----
    var input = $('sheetSearch'), clear = $('sheetSearchClear'), count = $('sheetCount'), none = $('sheetNoResults');
    var cards = [].slice.call(document.querySelectorAll('.gt-sheet-card'));
    function norm(s) {
        return s.toLowerCase().replace(/[“”"″']/g, '').replace(/(\d)\s*[x×]\s*(\d)/g, '$1x$2').trim();
    }
    var gsel = $('sheetGlassFilter'), GKEY = 'gtSheetGlassFilter';
    function search() {
        var terms = norm(input.value).split(/\s+/).filter(Boolean), shown = 0, g = gsel ? gsel.value : '';
        cards.forEach(function (card) {
            var hay = card.dataset.search.replace(/"/g, '');
            var ok = terms.every(function (t) { return hay.indexOf(t) !== -1; }) && (g === '' || card.dataset.glass === g);
            card.hidden = !ok;
            if (ok) shown++;
        });
        var total = parseInt(count.dataset.total, 10);
        count.textContent = terms.length || g ? shown + ' of ' + total + ' sheet(s)' : total + ' sheet(s)';
        clear.hidden = !input.value;
        none.hidden = !((terms.length || g) && shown === 0 && total > 0);
    }
    function reset() { input.value = ''; search(); input.focus(); }
    // Glass filter: remembered in this browser, like the one of the Production boxes.
    if (gsel) {
        var gsaved = '';
        try { gsaved = localStorage.getItem(GKEY) || ''; } catch (e) {}
        if (gsaved && [].some.call(gsel.options, function (o) { return o.value === gsaved; })) gsel.value = gsaved;
        gsel.addEventListener('change', function () { search(); try { localStorage.setItem(GKEY, gsel.value); } catch (e) {} });
        if (input) search();
    }
    var preset = new URLSearchParams(window.location.search).get('q');
    if (input && preset) { input.value = preset; search(); }
    if (input) {
        input.addEventListener('input', search);
        clear.addEventListener('click', reset);
        $('sheetNoResultsClear').addEventListener('click', function () { if (gsel) { gsel.value = ''; try { localStorage.setItem(GKEY, ''); } catch (e) {} } reset(); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') reset(); });
        document.addEventListener('keydown', function (e) {
            var tag = (e.target.tagName || '').toLowerCase();
            if (e.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !document.querySelector('.modal.show')) {
                e.preventDefault(); input.focus();
            }
        });
    }

    // Live preview inside the modal
    var $ = function (id) { return document.getElementById(id); };
    var CODES = <?= json_encode($codes) ?>, PRODUCT_CODES = <?= json_encode($productCodes) ?>;
    var form = document.querySelector('#gtFormModal form');
    function preview() {
        var opt = $('glass_id').selectedOptions[0];
        var has = opt && opt.value;
        GTSheet.render($('sheetPreview'), {
            width: $('width').value, height: $('height').value,
            interior: has ? opt.dataset.interior : '', exterior: has ? opt.dataset.exterior : '', laminate: has ? opt.dataset.laminate : ''
        });
        $('glassDesc').textContent = has && opt.dataset.description ? opt.dataset.description : ' ';
        // Code: glass part + width + height, the same way the server saves it.
        var num = function (v) { var n = parseFloat(v); return n > 0 ? String(Math.round(n * 1000) / 1000) : ''; };
        var w = num($('width').value), h = num($('height').value);
        $('code').value = has && w && h ? opt.dataset.code + w + h : '';
        // Codes never repeat (the server checks again on save).
        var c = $('code').value.trim().toLowerCase(), me = Number(form.querySelector('[name="_id"]').value) || 0;
        var dupSheet = c && CODES.some(function (x) { return x.id !== me && x.code.trim().toLowerCase() === c; });
        var dupProd = c && PRODUCT_CODES.some(function (x) { return String(x).trim().toLowerCase() === c; });
        $('codeTaken').hidden = !(dupSheet || dupProd);
        $('codeTaken').innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>' + (dupSheet ? 'Another Glass Sheet already has this code. Codes cannot repeat: edit that sheet instead.' : 'A Product already has this code. Codes cannot repeat.');
        $('code').classList.toggle('is-invalid', dupSheet || dupProd);
        var a = (parseFloat($('width').value) || 0) * (parseFloat($('height').value) || 0) / 144;
        var p = parseFloat($('price').value) || 0;
        $('sheetArea').textContent = a > 0 ? 'Area ' + a.toFixed(2) + ' sq ft' + (p > 0 ? '  ·  $' + (p / a).toFixed(2) + ' / sq ft' : '') : '';
    }
    ['glass_id', 'width', 'height', 'price'].forEach(function (id) {
        $(id).addEventListener('input', preview);
        $(id).addEventListener('change', preview);
    });
    form.addEventListener('gt:filled', preview);
    preview();
});
</script>
<?= $this->endSection() ?>
