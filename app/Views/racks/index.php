<?php
$hasInput   = old('_id') !== null;
$reopen     = $hasInput && session('errors');
$o          = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : '';
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-toolbar">
    <div class="gt-search">
        <i class="bi bi-search"></i>
        <input type="search" id="rackSearch" placeholder="Search racks: number, name, customer…" autocomplete="off" spellcheck="false" aria-label="Search racks">
    </div>
    <p class="gt-count text-muted mb-0"><?= count($racks) ?> rack(s) · <?= count(array_filter($racks, static fn ($r) => (int) $r['pieces'] === 0)) ?> free</p>
    <button type="button" class="btn btn-gt" data-gt-new><i class="bi bi-plus-lg me-1"></i>New rack</button>
</div>

<?php if (! $racks): ?>
    <div class="gt-empty">
        <i class="bi bi-bookshelf"></i>
        <h2 class="h4">No racks yet</h2>
        <p class="text-muted mb-0">Add the racks where cut glass waits for delivery. Each one gets a 2 x 4 label with its barcode.</p>
    </div>
<?php endif ?>

<div class="gt-rack-cards">
    <?php foreach ($racks as $r):
        $busy = (int) $r['pieces'] > 0;
        $bo   = (int) ($r['is_bo'] ?? 0) === 1;
        $c    = $content[$r['id']] ?? null;
        $item = ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => (string) $r['name'], 'is_bo' => $bo ? 1 : 0]; ?>
        <article class="gt-card gt-rack-card <?= $busy ? 'is-busy' : 'is-free' ?>" data-search="<?= esc(strtolower($r['code'] . ' ' . $r['name'] . ' ' . $r['client_name'] . ($c ? ' ' . implode(' ', array_keys($c['orders'])) . ' ' . implode(' ', array_keys($c['glass'])) : '') . ($busy ? ' busy' : ' free empty') . ($bo ? ' b/o bo back order' : '')), 'attr') ?>"<?= $bo ? ' style="border-top-color:#dc2626"' : '' ?>>
            <div class="gt-rack-photo">
                <?php if ($r['photo']): ?>
                    <a href="<?= base_url($r['photo']) ?>" target="_blank"><img src="<?= base_url($r['photo']) ?>" alt="<?= esc($r['code'], 'attr') ?>" loading="lazy"></a>
                <?php else: ?>
                    <i class="bi bi-camera"></i><span>No photo</span>
                <?php endif ?>
                <span class="gt-rack-state"><?= $busy ? 'In use' : 'Free' ?></span>
                <?php if ($bo): ?><span class="gt-rack-state" style="right:auto;left:10px;background:#dc2626" title="B/O: this rack does not show in Organize Deliveries">B/O</span><?php endif ?>
            </div>
            <div class="gt-rack-body">
                <div class="gt-rack-code"><?= esc($r['code']) ?></div>
                <div class="gt-rack-name"><?= esc($r['name'] ?: '—') ?></div>
                <?php if ($busy && $c): ?>
                <div class="gt-rack-load">
                    <div class="who"><i class="bi bi-person me-1"></i><b><?= esc($c['name'] ?: '—') ?></b><?php if ($c['company']): ?><span><i class="bi bi-building me-1"></i><?= esc($c['company']) ?></span><?php endif ?></div>
                    <?php foreach ($c['orders'] as $ord): ?>
                        <div class="po"><i class="bi bi-receipt me-1"></i>PO <b><?= esc($ord['po']) ?></b><?= $ord['order'] ? ' · ' . esc($ord['order']) : '' ?><?= $ord['project'] ? ' · ' . esc($ord['project']) : '' ?></div>
                    <?php endforeach ?>
                    <div class="codes">
                        <?php foreach ($c['glass'] as $uid => $gl): ?><span title="PO <?= esc($gl['po'], 'attr') ?>"><?= esc($uid) ?><?= $gl['qty'] > 1 || $gl['n'] > 1 ? ' <small>' . $gl['n'] . '/' . $gl['qty'] . '</small>' : '' ?></span><?php endforeach ?>
                    </div>
                    <div class="n"><?= (int) $r['pieces'] ?> piece<?= (int) $r['pieces'] === 1 ? '' : 's' ?></div>
                </div>
                <?php else: ?>
                <div class="gt-rack-who">Empty</div>
                <?php endif ?>
                <div class="gt-rack-actions">
                    <a href="<?= site_url("racks/{$r['id']}/label") ?>" target="_blank" class="btn btn-light btn-sm"><i class="bi bi-upc me-1"></i>Print label</a>
                    <button type="button" class="btn btn-light btn-sm" data-gt-edit data-id="<?= (int) $r['id'] ?>" data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil me-1"></i>Edit</button>
                    <form method="post" action="<?= site_url("racks/{$r['id']}") ?>" title="<?= $bo ? 'Show this rack again in Organize Deliveries' : 'B/O racks do not show in Organize Deliveries' ?>">
                        <?= csrf_field() ?><input type="hidden" name="set_bo" value="<?= $bo ? 0 : 1 ?>">
                        <button class="btn btn-sm <?= $bo ? 'btn-danger' : 'btn-light text-danger' ?>"><i class="bi <?= $bo ? 'bi-x-circle' : 'bi-hourglass-split' ?> me-1"></i><?= $bo ? 'Unmark B/O' : 'Mark B/O' ?></button>
                    </form>
                    <?php if ($busy): ?>
                    <form method="post" action="<?= site_url("racks/{$r['id']}/empty") ?>" data-confirm="All <?= (int) $r['pieces'] ?> piece<?= (int) $r['pieces'] === 1 ? '' : 's' ?> leave <?= esc($r['code'], 'attr') ?>, and the rack can take another order." data-confirm-title="Empty rack <?= esc($r['code'], 'attr') ?>?" data-confirm-label="Empty rack">
                        <?= csrf_field() ?><button class="btn btn-light btn-sm text-warning-emphasis"><i class="bi bi-box-arrow-up me-1"></i>Empty rack</button>
                    </form>
                    <?php endif ?>
                    <?php if (! $busy): ?>
                    <form method="post" action="<?= site_url("racks/{$r['id']}/delete") ?>" data-confirm="Rack <?= esc($r['code'], 'attr') ?> will be removed." data-confirm-title="Delete rack?" data-confirm-label="Delete">
                        <?= csrf_field() ?><button class="btn btn-light btn-sm text-danger" title="Delete"><i class="bi bi-trash3"></i></button>
                    </form>
                    <?php endif ?>
                </div>
            </div>
        </article>
    <?php endforeach ?>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= site_url('racks') ?>" enctype="multipart/form-data" autocomplete="off"
              data-base="<?= site_url('racks') ?>" data-new-title="New rack" data-edit-title="Edit rack">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New rack</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="code">Rack number</label>
                        <input class="form-control text-uppercase bg-light" id="code" name="code" value="<?= esc($o('code', $nextCode)) ?>" data-default="<?= esc($nextCode, 'attr') ?>" readonly tabindex="-1">
                        <div class="form-text" data-only-new>Given automatically (GT-RACK- and the next number). It never changes and is never used again.</div>
                        <div class="form-text" data-only-edit hidden>The rack number cannot be changed. It is what the barcode on the label says.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="name">Name</label>
                        <input class="form-control" id="name" name="name" maxlength="120" value="<?= esc($o('name')) ?>" placeholder="Optional, e.g. Back wall · near the cutting table">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="photo_file">Photo</label>
                        <input type="file" class="form-control" id="photo_file" name="photo_file" accept="image/jpeg,image/png,image/webp" capture="environment">
                        <div class="form-text">JPG, PNG or WEBP up to 8 MB. On a phone it opens the camera. A new photo replaces the old one.</div>
                        <img id="photoPreview" class="gt-rack-preview" alt="" hidden>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_bo" name="is_bo" value="1" data-default="0" <?= $o('is_bo') ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_bo"><b>B/O</b> (back order)</label>
                        </div>
                        <div class="form-text">A B/O rack does not show in Organize Deliveries (nor on its racks sheet) until the mark is taken off.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/crud-modal.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/crud-modal.js') ?>"></script>
<script>
// Search racks as you type.
document.getElementById('rackSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('.gt-rack-card').forEach(function (c) { c.hidden = q !== '' && c.dataset.search.indexOf(q) === -1; });
});
// Preview of the chosen photo.
(function () {
    var input = document.getElementById('photo_file'), img = document.getElementById('photoPreview');
    input.addEventListener('change', function () { var f = input.files[0]; img.hidden = !f; if (f) img.src = URL.createObjectURL(f); });
    document.getElementById('gtFormModal').addEventListener('gt:filled', function () { img.hidden = true; img.removeAttribute('src'); });
})();
</script>
<?= $this->endSection() ?>
