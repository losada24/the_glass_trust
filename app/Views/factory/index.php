<?php
use App\Models\OrderModel;
use App\Models\QuoteItemModel;

$num  = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
$date = static fn ($d) => $d ? date('M j, Y g:i a', strtotime($d)) : '—';
$prod = $mode === 'production';
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<script>
// Labels print on this same page (no new tab): the label loads in a hidden frame and prints itself.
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
        f.addEventListener('load', function () { var q = document.getElementById('q'); if (q) q.focus(); });
        document.body.appendChild(f);
    }
    function close() { var w = document.getElementById('gtLabelPanel'); if (w) w.remove(); var q = document.getElementById('q'); if (q) q.focus(); }
    window.gtCloseLabel = close;
    f.src = url;
};
window.addEventListener('message', function (e) { if (e.origin === location.origin && e.data === 'gt-label-close' && window.gtCloseLabel) window.gtCloseLabel(); });
document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('gtLabelPanel') && window.gtCloseLabel) window.gtCloseLabel(); });
document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-label-print]') : null;
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;   // Ctrl+click still opens it in a tab
    e.preventDefault();
    window.gtPrintLabel(a.href);
});
</script>
<?php ob_start() ?>
<?php if ($prod): ?>
<!-- Production: find a glass by its size in the box being cut (only glass not cut yet); picking one opens it as if it was scanned. -->
<div class="gt-fp-find" id="fpFind">
    <div class="gt-fp-find-title"><i class="bi bi-rulers me-1"></i>Find by size</div>
    <div class="gt-fp-find-row">
        <div class="gt-fp-find-box"><label class="form-label small mb-1" for="fpBox">Box you are working on</label>
            <select class="form-select" id="fpBox" name="box">
                <option value="">Pick a box…</option>
                <?php foreach ($boxes as $b): ?><option value="<?= (int) $b['id'] ?>" data-note="<?= esc(trim((string) ($b['notes'] ?? ''))) ?>"><?= esc($b['box_number']) ?></option><?php endforeach ?>
            </select></div>
        <div><label class="form-label small mb-1" for="fpW">Width (in)</label><input class="form-control" id="fpW" inputmode="decimal" placeholder="36 1/2" spellcheck="false"></div>
        <span class="gt-fp-find-x">×</span>
        <div><label class="form-label small mb-1" for="fpH">Height (in)</label><input class="form-control" id="fpH" inputmode="decimal" placeholder="48" spellcheck="false"></div>
        <!-- Search in inches (36 1/2) or in millimetres (927); the choice is remembered on this device. -->
        <div class="gt-fp-unit btn-group" role="group" aria-label="Unit">
            <button type="button" class="btn btn-light active" data-unit="in">in</button>
            <button type="button" class="btn btn-light" data-unit="mm">mm</button>
        </div>
    </div>
    <a class="btn btn-light btn-sm mt-2" id="fpXopt" href="#" hidden><i class="bi bi-download me-1"></i><span>Download XOPT</span></a>
    <!-- The note of the box picked (written in Process Orders), shown under Download XOPT. -->
    <div class="gt-fp-boxnote" id="fpBoxNote" hidden><i class="bi bi-sticky me-1"></i><b>Box note:</b> <span></span></div>
    <div class="form-text" id="fpFindMsg"><?= $boxes ? 'Pick the box, then type the width and height.' : 'No box is in production right now.' ?></div>
    <div class="gt-fp-find-list" id="fpFindList"></div>
</div>
<style>
    .gt-fp-scanhead { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 6px; }
    .gt-fp-find { margin-top: 16px; padding-top: 14px; border-top: 1px solid #e6e9ef; }
    .gt-fp-boxnote { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: #fff8e1; border: 1px solid #f3d27a; color: #5c4400; font-size: .875rem; white-space: pre-line; word-break: break-word; }
    .gt-fp-find-title { font-weight: 600; margin-bottom: 8px; }
    .gt-fp-sizenote { margin: 6px 0; padding: 6px 10px; border-radius: 8px; background: #eef6ff; border: 1px solid #bcd7f5; color: #1e3a5f; font-size: .85rem; }
    [data-bs-theme="dark"] .gt-fp-sizenote { background: rgba(59,130,246,.14); border-color: rgba(96,165,250,.4); color: #dbeafe; }
    .gt-fp-find-row { display: flex; align-items: flex-end; gap: 8px; }
    .gt-fp-find-row > div { flex: 1 1 0; min-width: 0; }
    .gt-fp-find-row > .gt-fp-find-box { flex: 1.3 1 0; }
    .gt-fp-find-row .form-control, .gt-fp-find-row .form-select { width: 100%; }
    .gt-fp-find-x { padding-bottom: 8px; color: #8a94a6; }
    .gt-fp-find-row > .gt-fp-unit { flex: 0 0 auto; }
    .gt-fp-unit .btn { padding-left: 10px; padding-right: 10px; font-weight: 600; }
    .gt-fp-unit .btn.active { background: var(--gt-teal, #0f6e8c); border-color: var(--gt-teal, #0f6e8c); color: #fff; }
    .gt-fp-find-list { display: flex; flex-direction: column; gap: 6px; margin-top: 10px; max-height: 320px; overflow-y: auto; }
    .gt-fp-find-item { display: block; text-align: left; border: 1px solid #dfe3ea; border-radius: 10px; padding: 8px 12px; background: #fff; color: inherit; text-decoration: none; }
    .gt-fp-find-item:hover { border-color: #2f6fed; background: #f3f7ff; }
    .gt-fp-find-item b { font-size: 1.05rem; }
    .gt-fp-list[hidden] { display: none !important; }
    .gt-fp-boxlist li[data-uid] { cursor: pointer; }
    .gt-proc-row > .gt-fp-boxlist { flex: 1 1 380px; max-height: calc(100dvh - 190px); display: flex; flex-direction: column; }
    .gt-proc-row > .gt-fp-boxlist .gt-fp-pieces { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
    /* B/O glass (checkbox on the quote / order line): blue, the left edge keeps green = cut / red = pending. */
    .gt-fp-pieces li.is-bo { background: #e8f0ff; border-top-color: #93b4f5; border-right-color: #93b4f5; border-bottom-color: #93b4f5; }
    .gt-fp-pieces li.is-bo .t { color: #1e40af; }
    .gt-fp-pieces li.is-bo .rk { background: #fff; box-shadow: inset 0 0 0 1px #bae6fd; }
    .gt-fp-pieces .gt-fp-bo { background: #2563eb; color: #fff; }
    [data-bs-theme="dark"] .gt-fp-pieces li.is-bo { background: rgba(59,130,246,.16); border-top-color: rgba(96,165,250,.45); border-right-color: rgba(96,165,250,.45); border-bottom-color: rgba(96,165,250,.45); }
    [data-bs-theme="dark"] .gt-fp-pieces li.is-bo .t { color: #bfdbfe; }
    [data-bs-theme="dark"] .gt-fp-pieces li.is-bo .rk { background: rgba(14,165,233,.18); }
</style>
<?php endif ?>
<?php $finder = ob_get_clean() ?>
<?php ob_start() ?>
<div class="gt-proc-row">
<form method="get" action="<?= site_url('factory-point') ?>" class="gt-card gt-proc-search" autocomplete="off">
    <div class="gt-fp-modes" role="tablist" aria-label="Mode">
        <?php foreach (['production' => ['Production', 'bi-gear-wide-connected', 'Scan a glass or remnant code', 'Scan the glass label (GL-000123) or a remnant label (REM-0011), or type its code.'], 'delivery' => ['Delivery', 'bi-truck', 'Scan a rack or a glass', 'Scan a rack (GT-RACK-0000001) to deliver all its glass, or a glass code (GL-000123) to deliver only that glass.'], 'racks' => ['Racks', 'bi-bookshelf', 'Scan a rack', 'Scan the rack label (GT-RACK-0000001) or type its number.']] as $m => [$label, $icon, $title, $hint]): ?>
            <label class="gt-fp-mode<?= $mode === $m ? ' active' : '' ?>" data-title="<?= esc($title, 'attr') ?>" data-hint="<?= esc($hint, 'attr') ?>"><input type="radio" name="mode" value="<?= $m ?>" <?= $mode === $m ? 'checked' : '' ?>><i class="bi <?= $icon ?> me-1"></i><?= $label ?></label>
        <?php endforeach ?>
    </div>
    <div class="gt-fp-scanhead">
        <label class="form-label mb-0" for="q" id="fpTitle"><?= $prod ? 'Scan a glass, remnant or rack code' : ($mode === 'racks' ? 'Scan a rack' : 'Scan a rack or a glass') ?></label>
        <?php if ($prod): ?><button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#fpRackModal"><i class="bi bi-plus-lg me-1"></i>New rack</button><?php endif ?>
    </div>
    <div class="input-group input-group-lg">
        <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
        <input class="form-control text-uppercase" id="q" name="q" value="" spellcheck="false" autofocus>
        <?php if ($q !== ''): ?><a href="<?= site_url('factory-point?mode=' . $mode) ?>" class="btn btn-light" title="Clear"><i class="bi bi-x-lg"></i></a><?php endif ?>
        <button class="btn btn-gt"><i class="bi bi-search me-1"></i>Search</button>
    </div>
    <div class="form-text" id="fpHint"><?= $prod ? 'Scan the glass label (GL-000123), a remnant label (REM-0011) or a rack label (GT-RACK-0000001), or type its code.' : ($mode === 'racks' ? 'Scan the rack label (GT-RACK-0000001) or type its number.' : 'Scan a rack (GT-RACK-0000001) to deliver all its glass, or a glass code (GL-000123) to deliver only that glass.') ?></div>
    <?php if ($prod): ?><div class="form-text fw-semibold text-primary" id="fpBoxOnly" hidden></div><?php endif ?>
    <?php if ($q !== '' && $prod && ! empty($wrongBox)): ?>
        <div class="gt-fp-miss"><i class="bi bi-exclamation-triangle me-1"></i><b><?= esc($wrongBox['uid']) ?></b> is not in <?= esc($wrongBox['want'] ?: 'the box you are working on') ?>: <?= $wrongBox['box'] !== '' ? 'it is in <b>' . esc($wrongBox['box']) . '</b>' : 'it is not in a production box yet' ?>. Pick that box in Find by size, or “Pick a box…” to open any glass.</div>
    <?php elseif ($q !== '' && $prod && ! $glass && ! $remnant && ! $rack): ?>
        <div class="gt-fp-miss"><i class="bi bi-exclamation-circle me-1"></i>No <?= preg_match('/^REM/', $q) ? 'remnant' : (preg_match('/^GT-?RACK/', $q) ? 'rack' : 'glass') ?> with code <b><?= esc($q) ?></b>.</div>
    <?php elseif ($q !== '' && $mode === 'delivery' && preg_match('/^GL-\d+$/', $q) && ! $dglass): ?>
        <div class="gt-fp-miss"><i class="bi bi-exclamation-circle me-1"></i>No glass with code <b><?= esc($q) ?></b>.</div>
    <?php elseif ($q !== '' && ! $prod && ! $rack && ! $dglass): ?>
        <div class="gt-fp-miss"><i class="bi bi-exclamation-circle me-1"></i>No rack <b><?= esc($q) ?></b>. Add it in Racks.</div>
    <?php endif ?>
    <?= $finder ?>
</form>
<!-- Delivery: a scanned glass code is delivered right away (one piece per scan). -->
<form method="post" action="<?= site_url('factory-point/deliver-glass') ?>" id="deliverGlassForm" hidden><?= csrf_field() ?><input type="hidden" name="code" value=""></form>
<?php if ($prod && ! $glass): ?><!-- The box picked in Find by size: all its glass, always on screen while that box is picked (filled by the script below). -->
<aside class="gt-card gt-fp-list gt-fp-boxlist" id="fpBoxList" hidden></aside>
<?php endif ?>
</div>
<?php $search = ob_get_clean() ?>
<?php if (! $glass): ?><?= $search ?><?php endif ?>

<?php if ($prod && $remnant): $r = $remnant; $avail = $r['status'] === 'available';
    // Delete: removes the remnant (all its pieces), after a confirmation.
    $remDelete = static fn ($r) => '<form method="post" action="' . site_url("factory-point/remnant/{$r['id']}/delete") . '" class="gt-fp-rem-del" data-confirm-title="Delete ' . esc($r['code'], 'attr') . '?"'
        . ' data-confirm="' . esc($r['code'] . ((int) $r['quantity'] > 1 ? ' and its ' . (int) $r['quantity'] . ' pieces are' : ' is') . ' deleted for good: it leaves Remnants and the optimizer. This cannot be undone.', 'attr') . '" data-confirm-label="Delete">'
        . csrf_field() . '<button class="btn btn-danger"><i class="bi bi-trash me-1"></i>Delete</button></form>';
    $rsize = $num($r['width']) . '" × ' . $num($r['height']) . '"'; ?>
<!-- Production: a remnant scanned (REM-0011): its data, print its label, broken, or broken with a usable piece. -->
<section class="gt-card gt-fp-rem">
    <div class="gt-fp-rem-head">
        <div>
            <div class="gt-fp-rem-code"><i class="bi bi-bounding-box me-1"></i><?= esc($r['code']) ?>
                <span class="badge <?= $avail ? 'text-bg-success' : ($r['status'] === 'broken' ? 'text-bg-danger' : 'text-bg-secondary') ?>"><?= esc(ucfirst($r['status'])) ?></span></div>
            <div class="gt-fp-rem-glass"><?= esc(\App\Models\GlassModel::label($r)) ?></div>
            <?php if ($r['description']): ?><div class="text-muted small"><?= esc($r['description']) ?></div><?php endif ?>
        </div>
        <a href="<?= site_url("factory-point/remnant/{$r['id']}/label") ?>" target="_blank" rel="noopener" data-label-print class="btn btn-gt" id="remLabelBtn"><i class="bi bi-printer me-1"></i>Print label</a>
    </div>
    <dl class="gt-fp-rem-info">
        <dt>Size</dt><dd><b><?= $rsize ?></b><?= $r['shape'] === 'L' ? ' · L shape, corner cut ' . $num($r['notch_width']) . '" × ' . $num($r['notch_height']) . '"' : '' ?></dd>
        <dt>Pieces</dt><dd><?= (int) $r['quantity'] ?></dd>
        <dt>Location</dt><dd><?= esc($r['location'] ?: '—') ?></dd>
        <dt>From</dt><dd><?= esc($r['box_number'] ? $r['box_number'] . ($r['plan_no'] ? ' · sheet ' . (int) $r['plan_no'] : '') : ($r['source'] ?: '—')) ?></dd>
        <?php if ($r['notes']): ?><dt>Notes</dt><dd><?= esc($r['notes']) ?></dd><?php endif ?>
        <?php if (! empty($r['locked'])): ?><dt>Locked</dt><dd class="text-warning-emphasis"><i class="bi bi-lock-fill me-1"></i>Sheet <?= (int) $r['locked']['sheet'] ?> of <?= esc($r['locked']['box']) ?> is still being cut: this remnant is not used in the optimizer until all its glass is cut. Its size can still be changed, and it can be deleted or marked broken.</dd><?php endif ?>
    </dl>
    <?php if ($avail): ?>
    <div class="gt-fp-rem-acts">
        <div class="d-flex flex-column gap-2">
        <form method="post" action="<?= site_url("factory-point/remnant/{$r['id']}/broke") ?>" data-confirm-title="Mark <?= esc($r['code'], 'attr') ?> as broken?"
              data-confirm="<?= esc((int) $r['quantity'] > 1 ? $r['code'] . ' · ' . $rsize . ': one of its ' . (int) $r['quantity'] . ' pieces is taken out of the available remnants.' : $r['code'] . ' · ' . $rsize . ' is taken out of the available remnants and is no longer offered in the optimizer.', 'attr') ?>" data-confirm-label="Mark as broken">
            <?= csrf_field() ?>
            <button class="btn btn-outline-danger"><i class="bi bi-x-octagon me-1"></i>Broke</button>
        </form>
        <?= $remDelete($r) ?>
        </div>
        <form method="post" action="<?= site_url("factory-point/remnant/{$r['id']}/resize") ?>" class="gt-fp-rem-resize" autocomplete="off">
            <?= csrf_field() ?>
            <div class="small fw-semibold mb-1">Broke, but a piece can be used: its size (now <?= $rsize ?>)</div>
            <div class="d-flex gap-2 align-items-end flex-wrap">
                <div><label class="form-label small mb-0" for="remW">Width (in)</label><input class="form-control" id="remW" name="width" type="number" step="any" min="0.001" value="<?= esc($num($r['width']), 'attr') ?>" required></div>
                <div><label class="form-label small mb-0" for="remH">Height (in)</label><input class="form-control" id="remH" name="height" type="number" step="any" min="0.001" value="<?= esc($num($r['height']), 'attr') ?>" required></div>
                <button class="btn btn-gt"><i class="bi bi-save me-1"></i>Save &amp; print label</button>
            </div>
            <div class="form-text"><?= (int) $r['quantity'] > 1 ? 'The usable piece gets a new code; the other ' . ((int) $r['quantity'] - 1) . ' keep ' . esc($r['code']) . '.' : 'It keeps the code ' . esc($r['code']) . ' with the new size (it can be bigger or smaller).' ?></div>
        </form>
    </div>
    <?php elseif ($r['status'] === 'used'): ?>
    <!-- Used (e.g. cut in an optimization with nothing over the minimum left): if a piece is really left, enter its size. -->
    <div class="gt-fp-rem-acts">
        <?= $remDelete($r) ?>
        <form method="post" action="<?= site_url("factory-point/remnant/{$r['id']}/resize") ?>" class="gt-fp-rem-resize" autocomplete="off">
            <?= csrf_field() ?>
            <div class="small fw-semibold mb-1">A piece is left: its size (was <?= $rsize ?>)</div>
            <div class="d-flex gap-2 align-items-end flex-wrap">
                <div><label class="form-label small mb-0" for="remW">Width (in)</label><input class="form-control" id="remW" name="width" type="number" step="any" min="0.001" value="<?= esc($num($r['width']), 'attr') ?>" required></div>
                <div><label class="form-label small mb-0" for="remH">Height (in)</label><input class="form-control" id="remH" name="height" type="number" step="any" min="0.001" value="<?= esc($num($r['height']), 'attr') ?>" required></div>
                <button class="btn btn-gt"><i class="bi bi-save me-1"></i>Save &amp; print label</button>
            </div>
            <div class="form-text">It keeps the code <?= esc($r['code']) ?> with this size and goes back to Available.</div>
        </form>
    </div>
    <?php else: ?>
    <div class="gt-fp-rem-acts"><?= $remDelete($r) ?></div>
    <?php endif ?>
</section>
<style>
    .gt-fp-rem { margin-top: 16px; display: flex; flex-direction: column; gap: 12px; }
    .gt-fp-rem-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; }
    .gt-fp-rem-code { font-size: 1.5rem; font-weight: 700; display: flex; align-items: center; gap: 8px; }
    .gt-fp-rem-code .badge { font-size: .7rem; }
    .gt-fp-rem-glass { font-weight: 600; }
    .gt-fp-rem-info { display: grid; grid-template-columns: max-content 1fr; gap: 4px 16px; margin: 0; }
    .gt-fp-rem-info dt { color: #64768a; font-weight: 500; }
    .gt-fp-rem-info dd { margin: 0; }
    .gt-fp-rem-acts { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; border-top: 1px solid var(--gt-border, #dfe7ee); padding-top: 12px; }
    .gt-fp-rem-resize input { width: 120px; }
    .gt-fp-rem-del .btn { width: 100%; }
</style>
<?php if (ctype_digit((string) service('request')->getGet('print')) && (int) service('request')->getGet('print') === (int) $r['id']): ?>
<!-- The size changed: print the new label on this page (the Print label button stays to print it again). -->
<script>window.addEventListener('load', function () { window.gtPrintLabel(<?= json_encode(site_url("factory-point/remnant/{$r['id']}/label")) ?>); });</script>
<?php endif ?>
<?php endif ?>

<?php if ($mode === 'delivery' && $load): ?>
<div class="gt-card gt-fp-load">
    <i class="bi bi-truck"></i>
    <div><b>Last load: <?= esc($load['rack_code']) ?></b> · <?= (int) $load['pieces'] ?> piece<?= (int) $load['pieces'] === 1 ? '' : 's' ?> delivered <?= esc(date('M j, g:i a', strtotime($load['at']))) ?></div>
    <form method="post" action="<?= site_url('factory-point/undo-load') ?>" class="ms-auto" data-confirm="The <?= (int) $load['pieces'] ?> piece<?= (int) $load['pieces'] === 1 ? '' : 's' ?> of <?= esc($load['rack_code'], 'attr') ?> are no longer delivered." data-confirm-title="Undo last load?" data-confirm-label="Undo">
        <?= csrf_field() ?><input type="hidden" name="load" value="<?= esc($load['load_id'], 'attr') ?>"><button class="btn btn-link text-danger"><i class="bi bi-arrow-counterclockwise me-1"></i>Undo</button>
    </form>
</div>
<?php endif ?>

<?php if ($mode === 'delivery' && $dglass): $dg = $dglass; $dq = max(1, (int) $dg['quantity']); $dd = count($dg['delivered']); ?>
<!-- Delivery: one glass by its code -->
<section class="gt-card gt-fp-rackcard">
    <div class="gt-fp-rackhead">
        <span class="ph"><i class="bi bi-upc-scan"></i></span>
        <div>
            <div class="gt-fp-code"><?= esc($dg['uid']) ?> <span class="gt-pill <?= $dd >= $dq ? 'is-ready' : 'is-in_production' ?>"><?= $dd >= $dq ? 'Delivered' : $dd . ' of ' . $dq . ' delivered' ?></span></div>
            <div class="text-muted">PO <?= esc($dg['po_number']) ?><?= $dg['order_number'] ? ' · ' . esc($dg['order_number']) : '' ?><?= $dg['project_name'] ? ' · ' . esc($dg['project_name']) : '' ?></div>
            <div class="mt-1"><?= esc($dg['glass_label']) ?> · <?= $num($dg['width']) ?> × <?= $num($dg['height']) ?><?= $dg['mark'] ? ' · ' . esc($dg['mark']) : '' ?><?= $dg['racks'] ? ' · <i class="bi bi-bookshelf"></i> ' . esc(implode(', ', array_unique(array_column($dg['racks'], 'rack_code')))) : '' ?></div>
        </div>
        <?php if ($dg['next']): ?>
        <form method="post" action="<?= site_url('factory-point/deliver-glass') ?>" class="ms-auto text-end">
            <?= csrf_field() ?><input type="hidden" name="code" value="<?= esc($dg['uid'], 'attr') ?>">
            <button class="btn btn-gt btn-lg"><i class="bi bi-truck me-1"></i>Deliver <?= $dq > 1 ? '1 piece' : 'this glass' ?></button>
            <div class="form-text"><i class="bi bi-upc-scan me-1"></i>Scanning a glass code delivers one piece.</div>
        </form>
        <?php elseif ($dd < $dq): ?>
        <div class="ms-auto gt-fp-loaded"><i class="bi bi-exclamation-circle me-1"></i>Not cut yet: it cannot be delivered</div>
        <?php endif ?>
    </div>
</section>
<?php endif ?>

<?php if ($rack): $n = count($rack['pieces']); $who = array_values(array_unique(array_filter(array_column($rack['pieces'], 'client_name')))); $dlv = $mode === 'delivery';
    $toLoad   = count(array_filter($rack['pieces'], static fn ($r) => ! $r['delivered_at']));
    $notReady = array_values(array_unique(array_column(array_filter($rack['pieces'], static fn ($r) => ($r['order_status'] ?? '') !== 'ready'), 'order_number'))); ?>
<!-- Racks: what a rack holds, and empty it for the next order -->
<section class="gt-card gt-fp-rackcard">
    <div class="gt-fp-rackhead">
        <?php if ($rack['photo']): ?><img src="<?= base_url($rack['photo']) ?>" alt=""><?php else: ?><span class="ph"><i class="bi bi-bookshelf"></i></span><?php endif ?>
        <div>
            <div class="gt-fp-code"><?= esc($rack['code']) ?> <span class="gt-pill <?= $n ? 'is-in_production' : 'is-ready' ?>"><?= $n ? 'In use' : 'Empty' ?></span></div>
            <?php if ($rack['name']): ?><div class="text-muted"><?= esc($rack['name']) ?></div><?php endif ?>
            <div class="mt-1"><?= $n ? '<i class="bi bi-person me-1"></i><b>' . esc(implode(', ', $who) ?: '—') . '</b> · ' . $n . ' piece' . ($n === 1 ? '' : 's') : 'Nothing in this rack. It is ready for another order.' ?></div>
        </div>
        <?php if ($prod): ?>
        <a href="<?= site_url("factory-point/racks/{$rack['id']}/label") ?>" target="_blank" rel="noopener" data-label-print class="btn btn-gt btn-lg ms-auto"><i class="bi bi-printer me-1"></i>Print label</a>
        <?php elseif ($n && $dlv && ! $toLoad): ?>
        <div class="ms-auto gt-fp-loaded"><i class="bi bi-truck me-1"></i>Already loaded · empty it in Racks when it is back</div>
        <?php elseif ($n && $dlv): ?>
        <form method="post" action="<?= site_url("factory-point/racks/{$rack['id']}/deliver") ?>" class="ms-auto text-end" id="deliverForm" data-rack="<?= esc($rack['code'], 'attr') ?>" data-confirm="<?= $toLoad ?> piece<?= $toLoad === 1 ? '' : 's' ?> of <?= esc(implode(', ', $who), 'attr') ?> in <?= esc($rack['code'], 'attr') ?> are marked as delivered. The rack keeps them until you empty it in Racks.<?= $notReady ? ' Careful: ' . esc(implode(', ', array_filter($notReady)) ?: 'some pieces', 'attr') . ' is not ready for delivery yet.' : '' ?>" data-confirm-title="Load <?= esc($rack['code'], 'attr') ?> for delivery?" data-confirm-label="Load and deliver">
            <?= csrf_field() ?><button class="btn btn-gt btn-lg"><i class="bi bi-truck me-1"></i>Load for delivery</button>
            <div class="form-text"><i class="bi bi-upc-scan me-1"></i>Or scan <?= esc($rack['code']) ?> again to load it.</div>
        </form>
        <?php elseif ($n): ?>
        <form method="post" action="<?= site_url("factory-point/racks/{$rack['id']}/empty") ?>" class="ms-auto" data-confirm="All <?= $n ?> piece<?= $n === 1 ? '' : 's' ?> of <?= esc(implode(', ', $who), 'attr') ?> leave <?= esc($rack['code'], 'attr') ?>, and the rack can take another order." data-confirm-title="Mark <?= esc($rack['code'], 'attr') ?> as empty?" data-confirm-label="Mark as empty">
            <?= csrf_field() ?><button class="btn btn-gt btn-lg"><i class="bi bi-box-arrow-up me-1"></i>Mark as empty</button>
        </form>
        <?php endif ?>
    </div>
    <?php if ($n): ?>
    <div class="table-responsive mt-3">
        <table class="table gt-dash-table">
            <thead><tr><th>Glass code</th><th>PO</th><th>Mark</th><th>Reference</th><th class="text-end">Size (in)</th><th>Glass</th><th>Status</th><th class="text-end">Placed</th></tr></thead>
            <tbody>
            <?php foreach ($rack['pieces'] as $r): ?>
                <tr>
                    <td class="fw-semibold"><?= esc($r['uid']) ?><?= (int) $r['quantity'] > 1 ? ' <small class="text-muted">' . (int) $r['unit'] . '/' . (int) $r['quantity'] . '</small>' : '' ?></td>
                    <td><?= esc($r['po_number']) ?><div class="small text-muted"><?= esc($r['order_number'] ?? '') ?></div></td>
                    <td><?= esc($r['mark'] ?: '—') ?></td>
                    <td><?= esc(($r['reference'] ?? '') ?: '—') ?></td>
                    <td class="text-end text-nowrap"><?= $num($r['width']) ?> × <?= $num($r['height']) ?></td>
                    <td class="small"><?= esc($r['glass_label']) ?></td>
                    <td><?php $pst = $r['delivered_at'] ? 'delivered' : ($r['status'] ?: 'ordered'); ?><span class="gt-item-status is-<?= esc($pst, 'attr') ?>"><?= esc(QuoteItemModel::STATUSES[$pst] ?? $pst) ?></span></td>
                    <td class="text-end small text-muted text-nowrap"><?= $r['placed_at'] ? date('M j, g:i a', strtotime($r['placed_at'])) : '—' ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php endif ?>
</section>
<?php endif ?>

<?php if ($mode !== 'production' && $q === ''): $used = array_filter($racks, static fn ($r) => (int) $r['pieces'] > 0); ?>
<section class="gt-card gt-fp-rackcard">
    <h2 class="gt-proc-h"><i class="bi bi-bookshelf me-1"></i>Racks in use · <?= count($used) ?>/<?= count($racks) ?></h2>
    <?php if (! $used): ?><div class="text-muted">All racks are empty.</div><?php endif ?>
    <div class="gt-fp-rackchips">
        <?php foreach ($used as $r): ?>
            <a href="<?= site_url('factory-point?mode=' . $mode . '&q=' . rawurlencode($r['code'])) ?>" class="btn btn-light"><b><?= esc($r['code']) ?></b> · <?= esc($r['client_name']) ?> · <?= (int) $r['pieces'] ?> pcs</a>
        <?php endforeach ?>
    </div>
</section>
<?php endif ?>

<?php if ($glass):
    $g       = $glass;
    $st      = $g['status'] ?: 'ordered';
    $qty     = (int) $g['quantity'];
    $done    = count(QuoteItemModel::cutUnits($g));
    // Only glass in a box already sent to the machine (green box) can be cut or racked.
    $ready   = in_array($g['box_status'] ?? '', ['production', 'done'], true);
    $canCut  = $ready && in_array($st, ['ordered', 'in_production'], true) && $done < $qty;
    $total   = count($g['pieces']);
    $cutAll  = count(array_filter($g['pieces'], static fn ($p) => $p['cut']));
    $inRack  = count($g['racked']);
    $canRack = $ready && $inRack < $qty;
    $myKey   = \App\Models\RackModel::clientKey($g); ?>
<div class="gt-fp-work">
<div class="gt-fp-left">
<?= $search ?>
<section class="gt-card gt-fp-glass">
    <?php if (! $ready): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-3"><i class="bi bi-exclamation-octagon-fill fs-5"></i><div><b>Not ready for production.</b> Check with the manager. <?= $g['box_number'] ? esc($g['box_number']) . ' has not been sent to the machine yet.' : 'This glass is not in a production box yet.' ?></div></div>
    <?php endif ?>
    <header class="gt-fp-glass-head">
        <div>
            <div class="gt-fp-code"><?= esc($g['uid']) ?> <span class="gt-item-status is-<?= esc($st, 'attr') ?>"><?= esc(QuoteItemModel::STATUSES[$st] ?? $st) ?></span></div>
            <div class="gt-fp-glass-type"><?= esc($g['glass_label']) ?></div>
            <?php if ($g['description']): ?><div class="gt-fp-comp"><?= esc($g['description']) ?></div><?php endif ?>
        </div>
        <div class="gt-fp-bc"><?= \App\Libraries\Barcode::svg($g['uid'], 1.6, 52) ?></div>
    </header>

    <div class="gt-fp-size">
        <div><span>Width</span><b><?= $num($g['width']) ?>"</b><small class="mm"><?= (int) round((float) $g['width'] * 25.4) ?> mm</small></div>
        <div class="x">×</div>
        <div><span>Height</span><b><?= $num($g['height']) ?>"</b><small class="mm"><?= (int) round((float) $g['height'] * 25.4) ?> mm</small></div>
        <div><span>Quantity</span><b><?= (int) $g['quantity'] ?></b></div>
        <div><span>Mark</span><b><?= esc($g['mark'] !== '' && $g['mark'] !== null ? $g['mark'] : '—') ?></b></div>
        <div><span>Reference</span><b><?= esc(($g['reference'] ?? '') ?: '—') ?></b></div>
    </div>

    <div class="gt-fp-cols">
        <dl>
            <dt>Thickness</dt><dd><?= esc($g['thickness'] ?: '—') ?></dd>
            <dt>Laminate</dt><dd><?= esc($g['laminate'] ?: '—') ?></dd>
            <dt>Glass type</dt><dd><?= esc($g['glass_type'] ?: '—') ?></dd>
            <dt>Exterior / Interior</dt><dd><?= esc(($g['exterior_tint'] ?: '—') . ' / ' . ($g['interior_glass'] ?: '—')) ?></dd>
            <dt>Area</dt><dd><?= $num($g['area_sqft']) ?> sq ft</dd>
            <dt>Weight</dt><dd><?= $num($g['weight_lb']) ?> lb</dd>
        </dl>
        <dl>
            <dt>PO</dt><dd><b><?= esc($g['po_number']) ?></b> · line <?= (int) $g['line_no'] ?> of <?= (int) $g['line_count'] ?></dd>
            <dt>Order</dt><dd><?= $g['order_number'] ? esc($g['order_number']) . ' · ' . esc(OrderModel::STATUSES[$g['order_status']] ?? $g['order_status']) : '—' ?></dd>
            <dt>Ordered</dt><dd><?= $date($g['ordered_at']) ?></dd>
            <dt>Rack</dt><dd><?php if ($g['racked']): $byRack = array_count_values($g['racked']); ?><?= implode(', ', array_map(static fn ($c, $n) => esc($c) . ($n > 1 ? " ({$n})" : ''), array_keys($byRack), $byRack)) ?> · <?= $inRack ?>/<?= $qty ?><?php else: ?>Not in a rack<?php endif ?></dd>
            <dt>Box</dt><dd><?= $g['box_number'] ? esc($g['box_number']) . ' · ' . ($g['box_status'] === 'production' ? 'In production since ' . $date($g['produced_at']) : ($g['box_status'] === 'done' ? 'Done · all its glass is cut' : ucfirst((string) $g['box_status']))) : 'Not in a box yet' ?></dd>
        </dl>
        <dl>
            <dt>Customer</dt><dd><?= esc($g['cust']['name'] ?: '—') ?><?= $g['cust']['company'] !== '' ? ' · ' . esc($g['cust']['company']) : '' ?></dd>
            <dt>Phone</dt><dd><?= esc($g['cust']['phone'] ?: '—') ?></dd>
            <dt>Project</dt><dd><?= esc($g['project_name'] ?: '—') ?></dd>
            <dt>Job address</dt><dd><?= esc($g['job_address'] ?: '—') ?></dd>
        </dl>
    </div>

    <div class="gt-fp-actions">
        <form method="post" action="<?= site_url("factory-point/glass/{$g['id']}/cut") ?>">
            <?= csrf_field() ?>
            <button class="btn btn-gt btn-lg" <?= $canCut ? '' : 'disabled' ?>><i class="bi bi-scissors me-1"></i><?= $canCut ? 'Mark as cut' : ($ready ? 'All cut' : 'Not ready') ?> <span class="gt-fp-count"><?= $done ?>/<?= $qty ?></span></button>
        </form>
        <a href="<?= site_url("factory-point/glass/{$g['id']}/label") ?>" target="_blank" data-label-print class="btn btn-light btn-lg" id="glassLabelBtn"><i class="bi bi-tag me-1"></i>Print label</a>
        <?php if (($g['glass_type'] ?? '') !== ''): ?>
        <!-- Only for this print: the label leaves out the glass type (e.g. Ann) in the glass and its description. -->
        <label class="form-check d-inline-flex align-items-center gap-2 mb-0 ms-1 small" style="padding-left:0;cursor:pointer">
            <input type="checkbox" class="form-check-input m-0" id="labelNoType">
            <span>Hide glass type (<?= esc($g['glass_type']) ?>) on label</span>
        </label>
        <script>
        (function () {
            var a = document.getElementById('glassLabelBtn'), c = document.getElementById('labelNoType');
            if (!a || !c) return;
            var base = a.getAttribute('href');
            c.checked = false;
            c.addEventListener('change', function () { a.setAttribute('href', c.checked ? base + '?no_type=1' : base); });
        })();
        </script>
        <?php endif ?>
        <?php if ($done > 0 && in_array($st, ['ordered', 'in_production', 'cut', 'ready'], true)): ?>
        <form method="post" action="<?= site_url("factory-point/glass/{$g['id']}/uncut") ?>" class="ms-auto" data-confirm="Piece <?= $done ?> of <?= esc($g['uid'], 'attr') ?> goes back to not cut." data-confirm-title="Undo last cut?" data-confirm-label="Undo">
            <?= csrf_field() ?><button class="btn btn-link text-danger"><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last cut</button>
        </form>
        <?php endif ?>
    </div>

    <form method="post" action="<?= site_url("factory-point/glass/{$g['id']}/rack") ?>" class="gt-fp-rack" id="rackForm" autocomplete="off">
        <?= csrf_field() ?>
        <label class="form-label" for="rackCode"><i class="bi bi-bookshelf me-1"></i>Put in rack</label>
        <div class="input-group input-group-lg">
            <input class="form-control text-uppercase" id="rackCode" name="rack" list="rackList" placeholder="Scan or pick a rack" spellcheck="false" <?= $canRack ? '' : 'disabled' ?>>
            <button class="btn btn-gt" <?= $canRack ? '' : 'disabled' ?>><i class="bi bi-box-arrow-in-down me-1"></i><?= $inRack >= $qty ? 'All in rack' : ($ready ? 'Put in rack' : 'Not ready') ?> <span class="gt-fp-count"><?= $inRack ?>/<?= $qty ?></span></button>
        </div>
        <datalist id="rackList">
            <?php foreach ($racks as $r): $busy = (int) $r['pieces'] > 0; ?>
                <option value="<?= esc($r['code'], 'attr') ?>" label="<?= $busy ? esc($r['client_name'], 'attr') . ' · ' . (int) $r['pieces'] . ' pcs' : 'Empty' ?>"></option>
            <?php endforeach ?>
        </datalist>
        <div class="gt-fp-rack-hint">
            <span>A rack only holds glass of one customer.</span>
            <?php if ($inRack > 0): ?>
            <button form="unrackForm" class="btn btn-link btn-sm text-danger p-0"><i class="bi bi-arrow-counterclockwise me-1"></i>Take last piece out</button>
            <?php endif ?>
        </div>
    </form>
    <form id="unrackForm" method="post" action="<?= site_url("factory-point/glass/{$g['id']}/unrack") ?>" data-confirm="The last piece of <?= esc($g['uid'], 'attr') ?> leaves its rack." data-confirm-title="Take out of rack?" data-confirm-label="Take out"><?= csrf_field() ?></form>
</section>
</div>

<!-- The box picked in Find by size: all its glass, always on screen while that box is picked (filled by the script below). -->
<aside class="gt-card gt-fp-list gt-fp-boxlist" id="fpBoxList" hidden></aside>
<!-- Every piece of this PO, one row per unit: green = cut, red = still to cut -->
<aside class="gt-card gt-fp-list" id="fpPoList">
    <div class="gt-fp-list-head">
        <div>
            <h2 class="gt-proc-h mb-0"><i class="bi bi-list-check me-1"></i>Pieces of <?= esc($g['po_number']) ?> <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" id="fpShowBox" hidden>Show box</button></h2>
            <div class="gt-fp-list-sub"><?= $total ?> piece<?= $total === 1 ? '' : 's' ?> in <?= (int) $g['line_count'] ?> line<?= (int) $g['line_count'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="gt-fp-tally">
            <span class="ok"><b><?= $cutAll ?></b> cut</span>
            <span class="no"><b><?= $total - $cutAll ?></b> pending</span>
        </div>
    </div>
    <div class="gt-fp-bar"><i style="width: <?= $total ? round(100 * $cutAll / $total, 1) : 0 ?>%"></i></div>
    <ol class="gt-fp-pieces">
        <?php foreach ($g['pieces'] as $i => $p): ?>
            <li class="<?= $p['cut'] ? 'is-cut' : 'is-pending' ?><?= $p['current'] ? ' is-current' : '' ?>">
                <span class="n"><?= $i + 1 ?></span>
                <div class="d">
                    <div class="t"><b><?= $num($p['width']) ?>" × <?= $num($p['height']) ?>"</b> · <?= esc($p['label']) ?></div>
                    <div class="s"><?= esc($p['uid']) ?> · line <?= $p['line'] ?> · <?= $p['unit'] ?> of <?= $p['qty'] ?><?= $p['mark'] ? ' · mark ' . esc($p['mark']) : '' ?><?= ! empty($p['reference']) ? ' · ref ' . esc($p['reference']) : '' ?><?= $p['description'] ? ' · ' . esc($p['description']) : '' ?></div>
                </div>
                <?php if ($p['rack']): ?><span class="rk" title="In rack"><i class="bi bi-bookshelf"></i><?= esc($p['rack']) ?></span><?php endif ?>
                <span class="st"><i class="bi <?= $p['cut'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i><?= $p['cut'] ? 'Cut' : 'Pending' ?></span>
                <?php if ($p['rack'] || ($p['cut'] && in_array($p['status'], ['ordered', 'in_production', 'cut', 'ready'], true))): ?>
                <span class="acts">
                    <?php if ($p['rack']): ?>
                    <form method="post" action="<?= site_url("factory-point/glass/{$p['id']}/unrack") ?>" data-confirm="Piece <?= $p['unit'] ?> of <?= esc($p['uid'], 'attr') ?> leaves <?= esc($p['rack'], 'attr') ?>." data-confirm-title="Remove from rack?" data-confirm-label="Remove">
                        <?= csrf_field() ?><input type="hidden" name="unit" value="<?= $p['unit'] ?>"><input type="hidden" name="back" value="<?= esc($g['uid'], 'attr') ?>">
                        <button class="btn btn-sm gt-fp-act" title="Remove from rack"><i class="bi bi-box-arrow-up"></i><span>Unrack</span></button>
                    </form>
                    <?php endif ?>
                    <?php if ($p['cut'] && in_array($p['status'], ['ordered', 'in_production', 'cut', 'ready'], true)): ?>
                    <form method="post" action="<?= site_url("factory-point/glass/{$p['id']}/uncut") ?>" data-confirm="Piece <?= $p['unit'] ?> of <?= esc($p['uid'], 'attr') ?> goes back to Pending." data-confirm-title="Unmark cut?" data-confirm-label="Unmark">
                        <?= csrf_field() ?><input type="hidden" name="unit" value="<?= $p['unit'] ?>"><input type="hidden" name="back" value="<?= esc($g['uid'], 'attr') ?>">
                        <button class="btn btn-sm gt-fp-act" title="Unmark cut"><i class="bi bi-arrow-counterclockwise"></i><span>Uncut</span></button>
                    </form>
                    <?php endif ?>
                </span>
                <?php endif ?>
            </li>
        <?php endforeach ?>
    </ol>
</aside>
</div>
<style>
    /* Fits the screen: the page itself does not scroll; only the list of pieces on the right does. */
    .gt-fp-work .gt-card { max-width: none; }
    .gt-fp-size .mm { display: block; font-size: .8rem; font-weight: 600; opacity: .75; line-height: 1.2; }   /* the size in mm under the inches */
    .gt-fp-work .gt-proc-row { margin-bottom: 14px; }
    @media (min-width: 1200px) {
        .gt-fp-work { grid-template-columns: minmax(0, 1.2fr) minmax(380px, .8fr); align-items: stretch; height: calc(100dvh - var(--fp-top, 150px) - 34px); min-height: 460px; }
        .gt-fp-work > .gt-fp-left { min-height: 0; overflow-y: auto; scrollbar-width: thin; }
        .gt-fp-work > .gt-fp-list { position: static; top: auto; height: 100%; max-height: none; min-height: 0; }
        .gt-fp-work .gt-fp-pieces { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
        .gt-fp-work #fpHint { display: none; }
        .gt-fp-work .gt-fp-code { font-size: 1.4rem; }
        .gt-fp-work .gt-fp-glass-type { font-size: 1rem; margin-top: 2px; }
        .gt-fp-work .gt-fp-bc { padding: 5px 7px; }
        .gt-fp-work .gt-fp-bc svg { height: 42px; width: auto; }
        .gt-fp-work .gt-fp-size { margin: 12px 0; padding: 10px 16px; }
        .gt-fp-work .gt-fp-size b { font-size: 1.6rem; }
        .gt-fp-work .gt-fp-cols dl { grid-template-columns: 105px 1fr; gap: 4px 10px; }
        .gt-fp-work .gt-fp-cols dt { font-size: .72rem; }
        .gt-fp-work .gt-fp-cols dd { font-size: .9rem; }
        .gt-fp-work .gt-fp-actions { margin-top: 12px; padding-top: 12px; }
        .gt-fp-work .gt-fp-rack { margin-top: 12px; padding: 12px 14px; }
        .gt-fp-work .gt-fp-rack-hint { margin-top: 4px; }
    }
    @media (max-width: 1199.98px) {
        .gt-fp-work > .gt-fp-list { position: static; max-height: 70vh; }
        .gt-fp-work .gt-fp-pieces { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
    }
    /* Shorter screens: tighter spacing so the glass still fits without scrolling. */
    @media (min-width: 1200px) and (max-height: 1250px) {
        .gt-fp-work .gt-proc-search, .gt-fp-work .gt-fp-glass, .gt-fp-work .gt-fp-list { padding: 14px 18px; }
        .gt-fp-work .gt-fp-modes { margin-bottom: 10px; }
        .gt-fp-work .gt-fp-mode { padding: 7px 12px; }
        .gt-fp-work .gt-fp-find { margin-top: 10px; padding-top: 10px; }
        .gt-fp-work .gt-fp-rack { margin-top: 12px; padding: 12px 14px; }
        .gt-fp-work .gt-fp-pieces li { padding: 6px 10px; }
        .gt-fp-work .gt-fp-glass .alert { margin-bottom: 10px; padding: 8px 14px; }
        .gt-fp-work .gt-fp-find-title { margin-bottom: 4px; }
        .gt-fp-work .gt-fp-find .form-label { margin-bottom: 2px !important; }
    }
    @media (min-width: 1200px) and (max-height: 1120px) {
        .gt-fp-work .gt-fp-comp, .gt-fp-work #fpFindMsg:empty { display: none; }
        .gt-fp-work .gt-fp-find-title { display: none; }
        .gt-fp-work .gt-fp-size { margin: 8px 0; padding: 6px 14px; }
        .gt-fp-work .gt-fp-size b { font-size: 1.35rem; }
        .gt-fp-work .gt-fp-bc svg { height: 34px; }
        .gt-fp-work .gt-fp-cols dl { gap: 2px 10px; }
        .gt-fp-work .gt-fp-cols dd { font-size: .85rem; }
        .gt-fp-work .gt-fp-actions .btn { padding-top: 4px; padding-bottom: 4px; }
        .gt-fp-work .input-group-lg > .form-control, .gt-fp-work .input-group-lg > .btn, .gt-fp-work .input-group-lg > .input-group-text { padding-top: 5px; padding-bottom: 5px; }
    }
</style>
<script>
// The work area takes the rest of the screen below the top bar; recalculated when the window changes size.
(function () {
    var work = document.querySelector('.gt-fp-work');
    if (!work) return;
    function fit() { work.style.setProperty('--fp-top', Math.max(0, Math.round(work.getBoundingClientRect().top + window.scrollY)) + 'px'); }
    fit();
    window.addEventListener('resize', fit);
    window.addEventListener('load', fit);
    // Keep the current piece in view inside the list.
    var cur = document.querySelector('.gt-fp-pieces .is-current');
    if (cur && window.innerWidth >= 1200) cur.scrollIntoView({ block: 'nearest' });
})();
</script>
<?php endif ?>
<?php if ($prod): ?>
<!-- New rack, the same as in Racks (number, name, photo). It is added to the rack list without reloading the page. -->
<div class="modal fade gt-form-modal" id="fpRackModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="fpRackForm" method="post" action="<?= site_url('factory-point/racks/new') ?>" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title">New rack</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2" id="fpRackError" hidden></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="fpRackCode">Rack number</label>
                        <input class="form-control text-uppercase bg-light" id="fpRackCode" value="<?= esc((string) $nextRack, 'attr') ?>" readonly tabindex="-1">
                        <div class="form-text">Given automatically (GT-RACK- and the next number). It never changes and is never used again.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="fpRackName">Name</label>
                        <input class="form-control" id="fpRackName" name="name" maxlength="120" placeholder="Optional, e.g. Back wall · near the cutting table">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="fpRackPhoto">Photo</label>
                        <input type="file" class="form-control" id="fpRackPhoto" name="photo_file" accept="image/jpeg,image/png,image/webp" capture="environment">
                        <div class="form-text">JPG, PNG or WEBP up to 8 MB. On a phone it opens the camera.</div>
                        <img id="fpRackPreview" class="gt-rack-preview" alt="" hidden style="max-width:100%;max-height:180px;margin-top:8px;border-radius:10px">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt" id="fpRackSave"><i class="bi bi-check-lg me-1"></i>Save rack</button>
            </div>
        </form>
    </div>
</div>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// The search box is left empty with the cursor in it, ready for the next scan.
(function () { var i = document.getElementById('q'); i.value = ''; i.focus(); })();

<?php if ($glass): ?>
// Put in rack: a rack only holds glass of one customer; warn before sending when it already has another's.
(function () {
    var racks = <?= json_encode(array_column(array_map(static fn ($r) => ['code' => $r['code'], 'key' => (int) $r['pieces'] ? $r['client_key'] : null, 'name' => $r['client_name']], $racks), null, 'code')) ?>;
    var mine = <?= json_encode($myKey) ?>, form = document.getElementById('rackForm'), input = document.getElementById('rackCode');
    function alertRack(text) { GTConfirm.ask({ title: 'Rack not allowed', text: text, confirmLabel: 'OK', danger: true, icon: 'bi-exclamation-octagon', hideCancel: true }); }
    form.addEventListener('submit', function (e) {
        var code = input.value.trim().toUpperCase(), r = racks[code];
        if (!code) { e.preventDefault(); input.focus(); return; }
        if (!r) { e.preventDefault(); alertRack('Rack ' + code + ' does not exist. Add it in Racks.'); return; }
        if (r.key && r.key !== mine) { e.preventDefault(); alertRack(code + ' has glass of ' + r.name + '. A rack can only hold glass of one customer: pick an empty rack or one of this customer.'); }
    });
    // A rack added with New rack goes into this glass's rack list and is picked, ready for Put in rack.
    window.gtRackAdded = function (d) {
        racks[d.code] = { code: d.code, key: null, name: d.name };
        var o = document.createElement('option'); o.value = d.code; o.label = (d.name ? d.name + ' · ' : '') + 'Empty';
        document.getElementById('rackList').appendChild(o);
        if (!input.disabled) { input.value = d.code; return ' Press Put in rack to use it.'; }
        return '';
    };
    <?php if (! $ready): ?>window.addEventListener('load', function () { GTConfirm.ask({ title: 'Not ready for production', text: <?= json_encode($g['uid'] . ' is not in a box sent to production. Check with the manager.') ?>, confirmLabel: 'OK', danger: true, icon: 'bi-exclamation-octagon', hideCancel: true }); });<?php endif ?>
    <?php if ($msg = session('rack_alert')): ?>window.addEventListener('load', function () { alertRack(<?= json_encode($msg) ?>); });<?php endif ?>
})();
<?php endif ?>

// Delivery: a glass code (GL-000123) is delivered as soon as it is scanned: only that glass, one piece.
(function () {
    var f = document.getElementById('deliverGlassForm'), search = document.getElementById('q');
    if (!f || !search) return;
    search.form.addEventListener('submit', function (e) {
        var mode = search.form.querySelector('input[name="mode"]:checked'), v = search.value.trim().toUpperCase();
        if (!mode || mode.value !== 'delivery' || !/^GL-\d+$/.test(v)) return;
        e.preventDefault();
        f.querySelector('input[name="code"]').value = v;
        f.submit();
    });
})();

// Delivery: scanning the same rack a second time loads it (the second scan is the confirmation).
(function () {
    var dlv = document.getElementById('deliverForm'), search = document.getElementById('q');
    if (!dlv) return;
    search.form.addEventListener('submit', function (e) {
        if (search.value.trim().toUpperCase() === dlv.dataset.rack) {
            e.preventDefault();
            dlv.querySelector('button').disabled = true;
            dlv.submit();   // submit() skips the confirm dialog
        }
    });
})();

// Production (glass code) / Delivery (PO): switching mode changes the label and keeps the cursor in the box.
document.querySelectorAll('.gt-fp-mode input').forEach(function (r) {
    r.addEventListener('change', function () {
        document.querySelectorAll('.gt-fp-mode').forEach(function (l) { l.classList.toggle('active', l.contains(r) && r.checked); });
        var l = r.closest('.gt-fp-mode');
        document.getElementById('fpTitle').textContent = l.dataset.title;
        document.getElementById('fpHint').textContent = l.dataset.hint;
        document.getElementById('q').focus();
    });
});
</script>
<?php if ($prod): ?>
<!-- Back to a box left with glass still to cut: check the count and download its XOPT again (only the pieces not cut yet). -->
<div class="modal fade" id="fpBackModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle text-warning me-2"></i>Check the glass in <span id="fpBackBox"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">You left this box with glass still to cut. Verify that the number of glass pieces in the box is correct.</p>
                <p class="text-muted small mb-0">The XOPT downloaded again only has the pieces still to cut: glass already cut, ready for delivery or delivered is left out.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">OK</button>
                <a class="btn btn-primary" id="fpBackXopt" href="#"><i class="bi bi-download me-1"></i>Download XOPT again</a>
            </div>
        </div>
    </div>
</div>
<script>
// Find by size (Production): the box being cut is remembered on this device; width and height take decimals or fractions (36 1/2, 36-1/2).
(function () {
    var box = document.getElementById('fpBox'), w = document.getElementById('fpW'), h = document.getElementById('fpH');
    var msg = document.getElementById('fpFindMsg'), list = document.getElementById('fpFindList'), timer = null, seq = 0;
    var base = <?= json_encode(site_url('factory-point')) ?>;
    try { var saved = localStorage.getItem('gtFpBox'); if (saved && box.querySelector('option[value="' + saved + '"]')) box.value = saved; } catch (e) {}
    // Scanning a glass only opens glass of the box picked here (the box goes with the scan).
    var only = document.getElementById('fpBoxOnly');
    // Download XOPT: the file of the box picked, for the Turomas optimizer (same as XOPT in Process Orders).
    var xopt = document.getElementById('fpXopt');
    function showOnly() {
        if (xopt) { xopt.hidden = !box.value; if (box.value) { xopt.href = base + '/box/' + box.value + '/xopt'; xopt.querySelector('span').textContent = 'Download XOPT of ' + box.options[box.selectedIndex].text; } }
        var bn = document.getElementById('fpBoxNote'), opt = box.options[box.selectedIndex], note = box.value && opt ? (opt.getAttribute('data-note') || '') : '';
        if (bn) { bn.hidden = !note; bn.querySelector('span').textContent = note; }
        if (!only) return; only.hidden = !box.value; only.textContent = box.value ? 'Only glass in ' + box.options[box.selectedIndex].text + ' opens when scanned.' : '';
    }
    showOnly();

    // The glass of the box picked: on the right of the scanner, or instead of the PO list when a glass is open
    // (Show PO / Show box switch between them). It stays while the box is picked, after every scan.
    var boxList = document.getElementById('fpBoxList'), poList = document.getElementById('fpPoList'), showBoxBtn = document.getElementById('fpShowBox');
    var current = <?= json_encode($glass ? $glass['uid'] : '') ?>, boxSeq = 0;
    var pendingOf = {}, prevBox = box.value;   // glass still to cut in each box loaded, and the box picked before the change
    function inch(n) { return String(Math.round(n * 1000) / 1000); }
    function showList(which) {
        if (!boxList) return;
        var box = which === 'box' && boxList.dataset.loaded === '1';
        boxList.hidden = !box;
        if (poList) poList.hidden = box;
        if (showBoxBtn) showBoxBtn.hidden = boxList.dataset.loaded !== '1';
        try { sessionStorage.setItem('gtFpList', which); } catch (e) {}
    }
    function loadBox() {
        if (!boxList) return;
        if (!box.value) { boxList.dataset.loaded = ''; boxList.innerHTML = ''; showList('po'); return; }
        var my = ++boxSeq;
        fetch(base + '/box/' + box.value + '/glass', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (my !== boxSeq || !d.ok) return;
                var pieces = 0, cut = 0;
                d.items.forEach(function (it) { pieces += it.qty; cut += Math.min((it.units || []).length || it.cut, it.qty); });
                pendingOf[box.value] = pieces - cut;
                var html = '<div class="gt-fp-list-head"><div><h2 class="gt-proc-h mb-0"><i class="bi bi-box-seam me-1"></i>Glass in ' + esc(d.box)
                    + (poList ? ' <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" id="fpShowPo">Show PO</button>' : '') + '</h2>'
                    + '<div class="gt-fp-list-sub">' + pieces + ' piece' + (pieces === 1 ? '' : 's') + ' in ' + d.items.length + ' line' + (d.items.length === 1 ? '' : 's') + '</div></div>'
                    + '<div class="gt-fp-tally"><span class="ok"><b>' + cut + '</b> cut</span><span class="no"><b>' + (pieces - cut) + '</b> pending</span></div></div>'
                    + '<div class="gt-fp-bar"><i style="width:' + (pieces ? Math.round(1000 * cut / pieces) / 10 : 0) + '%"></i></div><ol class="gt-fp-pieces">';
                // One row per piece, like the PO list: green = cut, red = still to cut; a cut piece can be undone (Uncut).
                var n = 0, csrf = <?= json_encode(['name' => csrf_token(), 'hash' => csrf_hash()]) ?>;
                d.items.forEach(function (it) {
                    var units = (it.units || []).map(Number), racks = it.racks || {}, canUndo = ['ordered', 'in_production', 'cut', 'ready'].indexOf(it.status) >= 0;
                    function form(action, u, msg, title, label, icon, text) {
                        return '<form method="post" action="' + base + '/glass/' + it.id + '/' + action + '" data-confirm="' + esc(msg) + '" data-confirm-title="' + title + '" data-confirm-label="' + label + '">'
                            + '<input type="hidden" name="' + esc(csrf.name) + '" value="' + esc(csrf.hash) + '"><input type="hidden" name="unit" value="' + u + '"><input type="hidden" name="back" value="' + esc(current || it.uid) + '">'
                            + '<button class="btn btn-sm gt-fp-act" title="' + title.replace('?', '') + '"><i class="bi ' + icon + '"></i><span>' + text + '</span></button></form>';
                    }
                    for (var u = 1; u <= it.qty; u++) {
                        var done = units.indexOf(u) >= 0, rk = racks[u] || racks[String(u)] || '';
                        html += '<li class="' + (done ? 'is-cut' : 'is-pending') + (it.bo ? ' is-bo' : '') + (it.uid === current ? ' is-current' : '') + '" data-uid="' + esc(it.uid) + '" data-w="' + it.width + '" data-h="' + it.height + '" title="Open ' + esc(it.uid) + '">'
                            + '<span class="n">' + (++n) + '</span><div class="d"><div class="t"><b>' + inch(it.width) + '" × ' + inch(it.height) + '"</b> · ' + esc(it.label || it.uid) + (it.rush ? ' <span class="badge text-bg-danger">Super Rush</span>' : '') + (it.bo ? ' <span class="badge gt-fp-bo">B/O</span>' : '') + '</div>'
                            + '<div class="s">' + esc([it.uid, it.po, u + ' of ' + it.qty, it.mark ? 'mark ' + it.mark : '', it.reference ? 'ref ' + it.reference : '', it.description].filter(Boolean).join(' · ')) + '</div></div>'
                            + (rk ? '<span class="rk" title="In rack"><i class="bi bi-bookshelf"></i>' + esc(rk) + '</span>' : '')
                            + '<span class="st"><i class="bi ' + (done ? 'bi-check-circle-fill' : 'bi-circle') + '"></i>' + (done ? 'Cut' : 'Pending') + '</span>';
                        if (rk || (done && canUndo)) {
                            html += '<span class="acts">'
                                + (rk ? form('unrack', u, 'Piece ' + u + ' of ' + it.uid + ' leaves ' + rk + '.', 'Remove from rack?', 'Remove', 'bi-box-arrow-up', 'Unrack') : '')
                                + (done && canUndo ? form('uncut', u, 'Piece ' + u + ' of ' + it.uid + ' goes back to Pending.', 'Unmark cut?', 'Unmark', 'bi-arrow-counterclockwise', 'Uncut') : '')
                                + '</span>';
                        }
                        html += '</li>';
                    }
                });
                if (!d.items.length) html += '<li class="is-pending"><div class="d"><div class="t">No glass in this box.</div></div></li>';
                boxList.innerHTML = html + '</ol>';
                boxList.dataset.loaded = '1';
                filterBox();
                var po = document.getElementById('fpShowPo');
                if (po) po.addEventListener('click', function () { showList('po'); });
                var cur = boxList.querySelector('.is-current');
                var want = 'box';
                try { want = sessionStorage.getItem('gtFpList') || 'box'; } catch (e) {}
                showList(poList ? want : 'box');
                if (cur) cur.scrollIntoView({ block: 'nearest' });
            })
            .catch(function () {});
    }
    if (boxList) {
        boxList.addEventListener('click', function (e) {
            var li = e.target.closest('li[data-uid]');
            if (li && !e.target.closest('form, button')) location.href = base + '?mode=production&q=' + encodeURIComponent(li.dataset.uid) + '&box=' + encodeURIComponent(box.value);
        });
        if (showBoxBtn) showBoxBtn.addEventListener('click', function () { showList('box'); });
        loadBox();
    }
    // Unit of Find by size: inches (fractions too) or mm, converted to inches for the search (same 1/16" tolerance, about 1.8 mm).
    var unit = 'in';
    try { unit = localStorage.getItem('gtFpUnit') === 'mm' ? 'mm' : 'in'; } catch (e) {}
    function setUnit(u) {
        unit = u;
        document.querySelectorAll('.gt-fp-unit [data-unit]').forEach(function (b) { b.classList.toggle('active', b.dataset.unit === u); });
        document.querySelector('label[for="fpW"]').textContent = 'Width (' + u + ')';
        document.querySelector('label[for="fpH"]').textContent = 'Height (' + u + ')';
        w.placeholder = u === 'mm' ? '927' : '36 1/2';
        h.placeholder = u === 'mm' ? '1219' : '48';
    }
    setUnit(unit);
    document.querySelectorAll('.gt-fp-unit [data-unit]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.unit === unit) return;
            try { localStorage.setItem('gtFpUnit', b.dataset.unit); } catch (e) {}
            setUnit(b.dataset.unit);
            w.focus();
            search();
        });
    });
    function size(v) {
        if (unit !== 'mm') return inches(v);
        v = String(v || '').trim().replace(/mm$/i, '').replace(',', '.').trim();
        if (!v) return 0;
        return /^\d+(\.\d+)?$/.test(v) ? parseFloat(v) / 25.4 : NaN;
    }
    function inches(v) {
        v = String(v || '').trim().replace(/["”]/g, '').replace(/-/g, ' ');
        if (!v) return 0;
        var m = v.match(/^(\d+(?:\.\d+)?)?\s*(?:(\d+)\/(\d+))?$/);
        if (!m || (!m[1] && !m[2])) return NaN;
        return (m[1] ? parseFloat(m[1]) : 0) + (m[2] ? parseInt(m[2], 10) / Math.max(1, parseInt(m[3], 10)) : 0);
    }
    function fmt(n) { return String(Math.round(n * 1000) / 1000); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function search() {
        list.innerHTML = '';
        filterBox();
        var wi = size(w.value), hi = size(h.value);
        if (!box.value) { msg.textContent = 'Pick the box you are working on.'; return; }
        if (isNaN(wi) || isNaN(hi)) { msg.textContent = unit === 'mm' ? 'Type the size in mm, as 927 or 927.5.' : 'Type the size as 36, 36.5 or 36 1/2.'; return; }
        if (!wi && !hi) { msg.textContent = 'Type the width and height.'; return; }
        var my = ++seq;
        msg.textContent = 'Searching…';
        fetch(base + '/box/' + box.value + '/find?w=' + wi + '&h=' + hi, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (my !== seq) return;
                if (!d.ok) { msg.textContent = d.error || 'Could not search.'; return; }
                msg.textContent = d.items.length ? d.items.length + (d.items.length === 1 ? ' glass matches' : ' glasses match') + ' and still ' + (d.items.length === 1 ? 'has' : 'have') + ' pieces to cut.' : 'No glass of that size left to cut in this box.';
                d.items.forEach(function (it) {
                    var a = document.createElement('a');
                    a.className = 'gt-fp-find-item';
                    a.href = base + '?mode=production&q=' + encodeURIComponent(it.uid);
                    a.innerHTML = '<b>' + esc(it.uid) + '</b> · ' + fmt(it.width) + '" × ' + fmt(it.height) + '"'
                        + (unit === 'mm' ? ' <span class="text-muted">(' + Math.round(it.width * 25.4) + ' × ' + Math.round(it.height * 25.4) + ' mm)</span>' : '') + (it.mark ? ' · ' + esc(it.mark) : '')
                        + '<div class="small text-muted">' + esc([it.po, it.customer].filter(Boolean).join(' · ')) + '</div>'
                        + '<div class="small">' + esc(it.glass) + ' · <b>' + it.left + '</b> of ' + it.qty + ' to cut</div>';
                    list.appendChild(a);
                });
            })
            .catch(function () { if (my === seq) msg.textContent = 'Could not reach the server.'; });
    }
    // While a width / height is typed, the box list only shows the pieces of that size not cut yet (same match as the
    // search: either way round, within 1/16"). Clearing the size shows the whole box again (cut pieces, Uncut, Unrack).
    function filterBox() {
        if (!boxList || boxList.dataset.loaded !== '1') return;
        var wi = size(w.value), hi = size(h.value), on = !isNaN(wi) && !isNaN(hi) && (wi > 0 || hi > 0), tol = 0.07, shown = 0;
        function near(a, b) { return Math.abs(a - b) <= tol; }
        boxList.querySelectorAll('.gt-fp-pieces li[data-uid]').forEach(function (li) {
            var iw = parseFloat(li.dataset.w) || 0, ih = parseFloat(li.dataset.h) || 0, one = wi > 0 ? wi : hi;
            var match = wi > 0 && hi > 0 ? ((near(iw, wi) && near(ih, hi)) || (near(iw, hi) && near(ih, wi))) : (near(iw, one) || near(ih, one));
            var hide = on && (li.classList.contains('is-cut') || !match);
            li.style.display = hide ? 'none' : '';
            if (!hide) shown++;
        });
        var note = boxList.querySelector('.gt-fp-sizenote'), ol = boxList.querySelector('.gt-fp-pieces');
        if (!note && ol) { note = document.createElement('div'); note.className = 'gt-fp-sizenote'; ol.parentNode.insertBefore(note, ol); }
        if (note) {
            note.hidden = !on;
            if (on) note.innerHTML = '<i class="bi bi-funnel me-1"></i>' + (shown ? 'Only the <b>' + shown + '</b> piece' + (shown === 1 ? '' : 's') + ' of this size not cut yet.' : 'No piece of this size left to cut.') + ' Clear the size to see the whole box.';
        }
    }
    function later() { clearTimeout(timer); timer = setTimeout(search, 300); }
    // Boxes left with glass still to cut (kept on this device): coming back to one of them shows the check alert.
    function leftBoxes() { try { var a = JSON.parse(localStorage.getItem('gtFpLeftBoxes') || '[]'); return Array.isArray(a) ? a.map(String) : []; } catch (e) { return []; } }
    function saveLeft(a) { try { localStorage.setItem('gtFpLeftBoxes', JSON.stringify(a)); } catch (e) {} }
    function boxChanged() {
        var left = leftBoxes();
        if (prevBox && prevBox !== box.value && (pendingOf[prevBox] === undefined || pendingOf[prevBox] > 0) && left.indexOf(prevBox) < 0) left.push(prevBox);
        var back = box.value && left.indexOf(box.value) >= 0;
        if (back) left.splice(left.indexOf(box.value), 1);
        saveLeft(left);
        prevBox = box.value;
        var modalEl = document.getElementById('fpBackModal');
        if (back && modalEl && window.bootstrap) {
            document.getElementById('fpBackBox').textContent = box.options[box.selectedIndex].text;
            document.getElementById('fpBackXopt').href = base + '/box/' + box.value + '/xopt';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }
    (function () { var bx = document.getElementById('fpBackXopt'); if (bx) bx.addEventListener('click', function () { var m = window.bootstrap && bootstrap.Modal.getInstance(document.getElementById('fpBackModal')); if (m) setTimeout(function () { m.hide(); }, 100); }); })();
    box.addEventListener('change', function () { try { localStorage.setItem('gtFpBox', box.value); sessionStorage.setItem('gtFpList', 'box'); } catch (e) {} boxChanged(); showOnly(); loadBox(); search(); w.focus(); });
    // Only boxes in production: the list is checked every 20 seconds (and when coming back to the page), so a box taken
    // back from production in Process Orders leaves it on its own; a new box in production shows up.
    function refreshBoxes() {
        fetch(base + '/boxes', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok || !Array.isArray(d.boxes)) return;
                var ids = d.boxes.map(function (b) { return String(b.id); }), had = box.value, gone = '';
                Array.prototype.slice.call(box.options).forEach(function (o) {
                    if (o.value && ids.indexOf(o.value) < 0) { if (o.value === had) gone = o.text; o.remove(); }
                });
                d.boxes.forEach(function (b) {
                    var o = box.querySelector('option[value="' + b.id + '"]');
                    if (!o) { o = document.createElement('option'); o.value = String(b.id); o.textContent = b.number; box.appendChild(o); }
                    o.setAttribute('data-note', b.note || '');
                });
                if (gone) {
                    box.value = '';
                    try { localStorage.setItem('gtFpBox', ''); } catch (e) {}
                    var left = leftBoxes(), i = left.indexOf(had);
                    if (i >= 0) { left.splice(i, 1); saveLeft(left); }
                    prevBox = '';
                    showOnly(); loadBox(); search();
                    msg.textContent = gone + ' is no longer in production. Pick a box.';
                } else if (!d.boxes.length && !box.value) {
                    msg.textContent = 'No box is in production right now.';
                }
            })
            .catch(function () {});
    }
    setInterval(refreshBoxes, 20000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refreshBoxes(); });
    window.addEventListener('focus', refreshBoxes);
    w.addEventListener('input', later);
    h.addEventListener('input', later);
    [w, h].forEach(function (i) { i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var first = list.querySelector('a'); if (first && list.children.length === 1) location.href = first.href; else { clearTimeout(timer); search(); } } }); });
    document.querySelectorAll('.gt-fp-mode input').forEach(function (r) {
        r.addEventListener('change', function () { if (r.checked) document.getElementById('fpFind').style.display = r.value === 'production' ? '' : 'none'; });
    });
})();

// New rack (Production): saved on the server, then added to the rack list of the glass on screen.
(function () {
    var form = document.getElementById('fpRackForm'), err = document.getElementById('fpRackError'), save = document.getElementById('fpRackSave');
    var photo = document.getElementById('fpRackPhoto'), prev = document.getElementById('fpRackPreview'), modalEl = document.getElementById('fpRackModal');
    photo.addEventListener('change', function () { var f = photo.files[0]; prev.hidden = !f; if (f) prev.src = URL.createObjectURL(f); });
    modalEl.addEventListener('shown.bs.modal', function () { document.getElementById('fpRackName').focus(); });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        err.hidden = true; save.disabled = true;
        fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                if (!d.ok) { err.textContent = d.error || 'The rack could not be saved.'; err.hidden = false; return; }
                var extra = typeof window.gtRackAdded === 'function' ? window.gtRackAdded(d) : '';
                form.reset(); prev.hidden = true;
                document.getElementById('fpRackCode').value = d.next;
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                if (window.GTToast) GTToast.show(d.message + extra);
            })
            .catch(function () { err.textContent = 'Could not reach the server.'; err.hidden = false; })
            .finally(function () { save.disabled = false; });
    });
})();
</script>
<?php endif ?>
<?= $this->endSection() ?>
