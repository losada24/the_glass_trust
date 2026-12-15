<?php
use App\Models\RemnantModel;

$hasInput = old('_id') !== null;
$reopen   = $hasInput && session('errors');
$o        = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : '';

$trim  = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
$locked ??= [];
$avail = count(array_filter($remnants, static fn ($r) => $r['status'] === 'available' && ! isset($locked[(int) $r['id']])));
$nLock = count(array_filter($remnants, static fn ($r) => isset($locked[(int) $r['id']])));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-toolbar">
    <div class="gt-search">
        <i class="bi bi-search"></i>
        <input type="search" id="remSearch" placeholder="Search remnants: code, glass, tint, size, location…" autocomplete="off" spellcheck="false" aria-label="Search remnants">
        <kbd class="gt-kbd" title="Press / to search">/</kbd>
        <button type="button" class="gt-search-clear" id="remSearchClear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
    </div>
    <?php // Show only the remnants of one glass description (same filter as the Production boxes; works together with the search).
    $glassOpts = [];
    foreach ($remnants as $x) {
        $gl = \App\Models\GlassModel::label($x);
        $glassOpts[$gl] = ($glassOpts[$gl] ?? 0) + 1;
    }
    ksort($glassOpts, SORT_NATURAL | SORT_FLAG_CASE);
    if ($glassOpts): ?>
    <select id="remGlassFilter" class="form-select gt-glass-filter" aria-label="Show the remnants of one glass" title="Show only the remnants of this glass">
        <option value="">All glass (<?= count($remnants) ?> remnants)</option>
        <?php foreach ($glassOpts as $gl => $n): ?><option value="<?= esc($gl, 'attr') ?>"><?= esc($gl) ?> (<?= $n ?>)</option><?php endforeach ?>
    </select>
    <style>.gt-glass-filter { width: auto; max-width: 340px; }</style>
    <?php endif ?>
    <?php // Locked / Unlocked filter: works together with the glass filter and the search. ?>
    <select id="remLockFilter" class="form-select gt-glass-filter" aria-label="Show locked or unlocked remnants" title="Locked: their sheet is still being cut. Unlocked: available to use.">
        <option value="">Locked &amp; unlocked</option>
        <option value="unlocked">Unlocked · available (<?= $avail ?>)</option>
        <option value="locked">Locked (<?= $nLock ?>)</option>
        <option value="used">Used (<?= count($remnants) - $avail - $nLock ?>)</option>
    </select>
    <p class="gt-count text-muted mb-0" id="remCount" data-total="<?= count($remnants) ?>"><?= $avail ?> available<?= $nLock ? ' · ' . $nLock . ' locked' : '' ?> · <?= count($remnants) - $avail - $nLock ?> used</p>
    <a href="<?= site_url('remnants/broken-report') ?>" target="_blank" rel="noopener" class="btn btn-light" title="Print the broken glass and broken remnants between two dates"><i class="bi bi-printer me-1"></i>Broken glass report</a>
    <a href="<?= site_url('remnants/broken-remnants') ?>" target="_blank" rel="noopener" class="btn btn-light" title="Report of the remnants that broke: when, who, size lost; print it or download it as CSV"><i class="bi bi-heartbreak me-1"></i>Broken remnants</a>
    <?php if ($glassList): ?>
        <button type="button" class="btn btn-gt" data-gt-new><i class="bi bi-plus-lg me-1"></i>New remnant</button>
    <?php else: ?>
        <a href="<?= site_url('glass') ?>" class="btn btn-light"><i class="bi bi-grid-1x2 me-1"></i>Add a glass first</a>
    <?php endif ?>
</div>

<?php if (! $remnants): ?>
    <div class="gt-empty">
        <i class="bi bi-bounding-box"></i>
        <h2 class="h4">No remnants yet</h2>
        <p class="text-muted mb-0">Save the pieces left over from the sheets you cut: glass, size and shape, so you can use them later.</p>
    </div>
<?php endif ?>

<div class="gt-sheet-grid">
    <?php foreach ($remnants as $r):
        $used  = $r['status'] !== 'available';   // used, or broken (Factory Point)
        $lock  = $locked[(int) $r['id']] ?? null; // its sheet is still being cut in a box in production
        $label = \App\Models\GlassModel::label($r);
        $area  = RemnantModel::area($r);
        $draw  = ['shape' => $r['shape'], 'width' => (float) $r['width'], 'height' => (float) $r['height'], 'notch_width' => (float) $r['notch_width'],
                  'notch_height' => (float) $r['notch_height'], 'notch_corner' => $r['notch_corner'], 'exterior' => $r['exterior_tint']];
        $item  = ['id' => (int) $r['id'], 'glass_id' => (int) $r['glass_id'], 'shape' => $r['shape'], 'width' => (float) $r['width'], 'height' => (float) $r['height'],
                  'notch_width' => (float) $r['notch_width'] ?: '', 'notch_height' => (float) $r['notch_height'] ?: '', 'notch_corner' => $r['notch_corner'],
                  'quantity' => (int) $r['quantity'], 'location' => (string) $r['location'], 'source' => (string) $r['source'], 'notes' => (string) $r['notes']];
        $size  = $trim($r['width']) . '" × ' . $trim($r['height']) . '"';
        $haystack = strtolower(implode(' ', [$r['code'], $label, $r['description'], $trim($r['width']) . 'x' . $trim($r['height']), $r['location'], $r['source'], $r['notes'], RemnantModel::SHAPES[$r['shape']] ?? '', $r['status'], $lock ? 'locked ' . $lock['box'] : ''])); ?>
        <article class="gt-sheet-card gt-rem-card <?= $used ? 'is-inactive' : '' ?>" data-search="<?= esc($haystack, 'attr') ?>" data-glass="<?= esc($label, 'attr') ?>" data-lock="<?= $lock ? 'locked' : ($used ? 'used' : 'unlocked') ?>">
            <div class="gt-sheet-qty">
                <span class="gt-qty-num"><?= (int) $r['quantity'] ?></span>
                <span class="gt-qty-label"><?= (int) $r['quantity'] === 1 ? 'piece' : 'pieces' ?></span>
            </div>
            <div class="gt-rem-draw" data-remnant="<?= esc(json_encode($draw), 'attr') ?>"></div>
            <div class="gt-sheet-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="gt-sheet-title"><?= esc($r['code']) ?> <span><?= esc(RemnantModel::SHAPES[$r['shape']] ?? '') ?></span></div>
                        <div class="gt-sheet-sub"><?= esc($label) ?></div>
                    </div>
                    <?= $r['status'] === 'broken' ? '<span class="badge text-bg-danger">Broken</span>' : ($used ? '<span class="badge text-bg-secondary">Used</span>' : ($lock ? '<span class="badge text-bg-warning" title="' . esc("Sheet {$lock['sheet']} of {$lock['box']} is still being cut: it is not offered in the optimizer until all its glass is cut.", 'attr') . '"><i class="bi bi-lock-fill me-1"></i>Locked</span>' : '<span class="badge text-bg-success">Available</span>')) ?>
                </div>
                <div class="gt-sheet-meta">
                    <span><i class="bi bi-aspect-ratio"></i><?= $size ?> &middot; <?= number_format($area, 2) ?> sq ft</span>
                    <?php if ($r['shape'] === 'L'): ?><span><i class="bi bi-scissors"></i>Corner cut <?= $trim($r['notch_width']) ?>" × <?= $trim($r['notch_height']) ?>" (<?= esc(strtolower(RemnantModel::CORNERS[$r['notch_corner']] ?? '')) ?>)</span><?php endif ?>
                    <?php if ($r['location']): ?><span><i class="bi bi-geo-alt"></i><?= esc($r['location']) ?></span><?php endif ?>
                    <?php if ($r['source']): ?><span><i class="bi bi-box-seam"></i>From <?= esc($r['source']) ?></span><?php endif ?>
                    <?php if ($r['notes']): ?><span><i class="bi bi-chat-left-text"></i><?= esc($r['notes']) ?></span><?php endif ?>
                    <?php if ($lock): ?><span class="text-warning-emphasis"><i class="bi bi-lock-fill"></i>Locked until sheet <?= (int) $lock['sheet'] ?> of <?= esc($lock['box']) ?> is all cut · not used in the optimizer</span><?php endif ?>
                </div>
                <div class="gt-sheet-foot">
                    <div class="small text-muted">Saved <?= date('M j, Y', strtotime($r['created_at'])) ?></div>
                    <div class="text-nowrap">
                        <a href="<?= site_url("remnants/{$r['id']}/label") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print barcode label"><i class="bi bi-upc-scan"></i></a>
                        <?php if (! $lock): ?>
                        <form method="post" action="<?= site_url("remnants/{$r['id']}/used") ?>" class="d-inline"<?php if (! $used): ?>
                              data-confirm-title="Mark <?= esc($r['code'], 'attr') ?> as used?" data-confirm="<?= esc($r['code'] . ' · ' . $size . ' is taken out of the available remnants and is no longer offered in the optimizer.', 'attr') ?>" data-confirm-label="Mark as used"<?php endif ?>>
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-secondary" title="<?= $used ? 'Mark as available' : 'Mark as used' ?>"><i class="bi <?= $used ? 'bi-arrow-counterclockwise' : 'bi-check2-square' ?>"></i></button>
                        </form>
                        <?php endif ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $r['id'] ?>" title="Edit"
                                data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("remnants/{$r['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete remnant <?= esc($r['code'], 'attr') ?>?" data-confirm="<?= esc($r['code'] . ' · ' . $size . ' will be removed from Remnants. This cannot be undone.', 'attr') ?>" data-confirm-label="Delete">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </div>
                </div>
            </div>
        </article>
    <?php endforeach ?>
</div>

<div class="gt-empty gt-no-results" id="remNoResults" hidden>
    <i class="bi bi-search"></i>
    <h2 class="h4">No remnants match your search</h2>
    <p class="text-muted mb-3">Try a code, a glass, a size like <code>30x40</code> or a location.</p>
    <button type="button" class="btn btn-light" id="remNoResultsClear">Clear search</button>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form class="modal-content" method="post" action="<?= site_url('remnants') ?>" autocomplete="off"
              data-base="<?= site_url('remnants') ?>" data-new-title="New remnant · <?= esc($nextCode, 'attr') ?>" data-edit-title="Edit remnant">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New remnant</h5>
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
                                        <option value="<?= $g['id'] ?>" <?= $o('glass_id') === (string) $g['id'] ? 'selected' : '' ?> data-exterior="<?= esc($g['exterior_tint']) ?>">
                                            <?= esc(\App\Models\GlassModel::label($g)) ?>
                                        </option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="shape">Shape</label>
                                <select class="form-select" id="shape" name="shape" data-default="rect">
                                    <?php foreach (RemnantModel::SHAPES as $k => $l): ?><option value="<?= $k ?>" <?= $o('shape', 'rect') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="quantity">Quantity</label>
                                <div class="input-group">
                                    <input type="number" step="1" min="1" class="form-control" id="quantity" name="quantity" value="<?= esc($o('quantity', '1')) ?>" data-default="1" required>
                                    <span class="input-group-text">pieces</span>
                                </div>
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
                            <div class="col-12 gt-rem-notchrow" id="notchRow">
                                <div class="row g-2">
                                    <div class="col-12"><span class="form-label mb-0">Corner cut out <small class="text-muted">(the piece that is missing)</small></span></div>
                                    <div class="col-4">
                                        <div class="input-group input-group-sm"><span class="input-group-text">W</span><input type="number" step="0.001" min="0" class="form-control" id="notch_width" name="notch_width" value="<?= esc($o('notch_width')) ?>" aria-label="Cut-out width"></div>
                                    </div>
                                    <div class="col-4">
                                        <div class="input-group input-group-sm"><span class="input-group-text">H</span><input type="number" step="0.001" min="0" class="form-control" id="notch_height" name="notch_height" value="<?= esc($o('notch_height')) ?>" aria-label="Cut-out height"></div>
                                    </div>
                                    <div class="col-4">
                                        <select class="form-select form-select-sm" id="notch_corner" name="notch_corner" data-default="tr" aria-label="Which corner">
                                            <?php foreach (RemnantModel::CORNERS as $k => $l): ?><option value="<?= $k ?>" <?= $o('notch_corner', 'tr') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="location">Location</label>
                                <input class="form-control" id="location" name="location" maxlength="80" value="<?= esc($o('location')) ?>" placeholder="e.g. Remnant rack A">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="source">From</label>
                                <input class="form-control" id="source" name="source" maxlength="80" value="<?= esc($o('source')) ?>" placeholder="e.g. BOX-0003">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="notes">Notes</label>
                                <input class="form-control" id="notes" name="notes" maxlength="255" value="<?= esc($o('notes')) ?>" placeholder="Optional">
                                <div class="form-text mt-2" id="remArea"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="gt-sheet-preview"><div id="remPreview" class="gt-rem-draw gt-rem-draw-lg"></div></div>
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
<script src="<?= base_url('assets/js/remnant-draw.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/remnant-draw.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.gt-rem-draw[data-remnant]').forEach(function (el) {
        GTRemnant.render(el, JSON.parse(el.dataset.remnant));
    });
    var $ = function (id) { return document.getElementById(id); };

    // ---- Search: filters the cards as you type (all words must match) ----
    var input = $('remSearch'), clear = $('remSearchClear'), none = $('remNoResults');
    var cards = [].slice.call(document.querySelectorAll('.gt-rem-card'));
    function norm(s) { return s.toLowerCase().replace(/[“”"″']/g, '').replace(/(\d)\s*[x×]\s*(\d)/g, '$1x$2').trim(); }
    var gsel = $('remGlassFilter'), GKEY = 'gtRemGlassFilter';
    var lsel = $('remLockFilter'), LKEY = 'gtRemLockFilter';
    function search() {
        var terms = norm(input.value).split(/\s+/).filter(Boolean), shown = 0, g = gsel ? gsel.value : '', lk = lsel ? lsel.value : '';
        cards.forEach(function (card) {
            var ok = terms.every(function (t) { return card.dataset.search.indexOf(t) !== -1; }) && (g === '' || card.dataset.glass === g) && (lk === '' || card.dataset.lock === lk);
            card.hidden = !ok;
            if (ok) shown++;
        });
        clear.hidden = !input.value;
        none.hidden = !((terms.length || g || lk) && shown === 0 && cards.length > 0);
    }
    function reset() { input.value = ''; search(); input.focus(); }
    // Glass filter: remembered in this browser, like the one of the Production boxes.
    if (gsel) {
        var gsaved = '';
        try { gsaved = localStorage.getItem(GKEY) || ''; } catch (e) {}
        if (gsaved && [].some.call(gsel.options, function (o) { return o.value === gsaved; })) gsel.value = gsaved;
        gsel.addEventListener('change', function () { search(); try { localStorage.setItem(GKEY, gsel.value); } catch (e) {} });
        search();
    }
    // Locked / Unlocked filter: remembered in this browser too.
    if (lsel) {
        var lsaved = '';
        try { lsaved = localStorage.getItem(LKEY) || ''; } catch (e) {}
        if (lsaved && [].some.call(lsel.options, function (o) { return o.value === lsaved; })) lsel.value = lsaved;
        lsel.addEventListener('change', function () { search(); try { localStorage.setItem(LKEY, lsel.value); } catch (e) {} });
        search();
    }
    input.addEventListener('input', search);
    clear.addEventListener('click', reset);
    $('remNoResultsClear').addEventListener('click', function () { if (gsel) { gsel.value = ''; try { localStorage.setItem(GKEY, ''); } catch (e) {} } if (lsel) { lsel.value = ''; try { localStorage.setItem(LKEY, ''); } catch (e) {} } reset(); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Escape') reset(); });
    document.addEventListener('keydown', function (e) {
        var tag = (e.target.tagName || '').toLowerCase();
        if (e.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !document.querySelector('.modal.show')) { e.preventDefault(); input.focus(); }
    });

    // ---- Live drawing inside the modal ----
    var form = document.querySelector('#gtFormModal form');
    function preview() {
        var opt = $('glass_id').selectedOptions[0], L = $('shape').value === 'L';
        $('notchRow').hidden = !L;
        $('notch_width').required = $('notch_height').required = L;
        var o = { shape: $('shape').value, width: $('width').value, height: $('height').value, notch_width: $('notch_width').value,
                  notch_height: $('notch_height').value, notch_corner: $('notch_corner').value, exterior: opt && opt.value ? opt.dataset.exterior : '' };
        GTRemnant.render($('remPreview'), o);
        var a = (parseFloat(o.width) || 0) * (parseFloat(o.height) || 0) - (L ? (parseFloat(o.notch_width) || 0) * (parseFloat(o.notch_height) || 0) : 0);
        $('remArea').textContent = a > 0 ? 'Usable area ' + (a / 144).toFixed(2) + ' sq ft' : '';
    }
    ['glass_id', 'shape', 'width', 'height', 'notch_width', 'notch_height', 'notch_corner'].forEach(function (id) {
        $(id).addEventListener('input', preview);
        $(id).addEventListener('change', preview);
    });
    form.addEventListener('gt:filled', preview);
    preview();
});
</script>
<?= $this->endSection() ?>
