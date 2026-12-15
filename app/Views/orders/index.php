<?php
use App\Models\OrderModel;

$fmt = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
$isDealer = session('user_role') === 'dealer'; // dealers only look at their orders
$noSheet ??= [];
$in = static fn ($n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') . '"';
// Orders per status, for the status filter.
$statusCount = array_count_values(array_map(static fn ($o) => (string) $o['status'], $orders));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search orders: order #, PO, customer, project, status…" autocomplete="off" spellcheck="false" aria-label="Search orders">
            <kbd class="gt-kbd" title="Press / to search">/</kbd>
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <label class="gt-dt-lengthbox">Status
            <select class="form-select form-select-sm" data-dt-filter="status" aria-label="Filter by status">
                <option value="">All (<?= count($orders) ?>)</option>
                <?php foreach (OrderModel::STATUSES as $sk => $sl): ?>
                <option value="<?= esc($sk, 'attr') ?>"><?= esc($sl) ?> (<?= $statusCount[$sk] ?? 0 ?>)</option>
                <?php endforeach ?>
            </select>
        </label>
        <?php if (! $isDealer): ?>
        <button type="button" class="btn btn-outline-secondary ms-auto" data-bs-toggle="modal" data-bs-target="#xoptImportModal"><i class="bi bi-upload me-1"></i>Import XOPT</button>
        <?php endif ?>
        <a href="<?= site_url('quotes') ?>" class="btn btn-gt <?= $isDealer ? 'ms-auto' : '' ?>"><i class="bi bi-file-earmark-text me-1"></i>Go to quotes</a>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">Order</th>
                    <th data-sort="text">PO</th>
                    <th data-sort="text">Customer</th>
                    <th data-sort="text">Project / job</th>
                    <th data-sort="text">Created</th>
                    <th data-sort="num" class="text-end">Items</th>
                    <th data-sort="num" class="text-end">Total</th>
                    <th data-sort="text">Signature</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $orders): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No orders yet. Open a quote and use “Pass to order”.</td></tr>
            <?php endif ?>
            <?php foreach ($orders as $o):
                $signed   = (int) $o['signed'] === 1;
                $inRacks  = $racks[(int) $o['quote_id']] ?? [];
                $haystack = strtolower(implode(' ', [...array_keys($inRacks), $o['order_number'], $o['po_number'], $o['client_name'], $o['client_company'], $o['project_name'] ?? '', OrderModel::STATUSES[$o['status']] ?? $o['status'],
                    $signed ? 'signed' : 'unsigned without signature', $o['signer_name'], $o['passed_by'], isset($noSheet[$o['quote_id']]) ? 'no sheet' : '']));
                // Items no Glass Sheet of their glass is big enough for.
                $bad = $noSheet[(int) $o['quote_id']] ?? [];
                $badTip = implode("\n", array_map(static fn ($b) => 'Item ' . $b['n'] . ($b['mark'] !== '' ? ' · ' . $b['mark'] : '') . ' · ' . $b['uid'] . ': ' . $in($b['width']) . ' × ' . $in($b['height'])
                    . ($b['no_sheets'] ? ' (glass has no sheets)' : ' (bigger than every sheet)'), $bad)); ?>
                <tr data-dt-row data-status="<?= esc((string) $o['status'], 'attr') ?>" data-search="<?= esc($haystack, 'attr') ?>">
                    <td class="text-nowrap fw-semibold"><a href="<?= site_url("orders/{$o['id']}") ?>" class="gt-po"><?= esc($o['order_number']) ?></a><?php if ($bad): ?>
                        <a href="<?= site_url("orders/{$o['id']}") ?>" class="badge text-decoration-none ms-1" style="background:#e8590c" title="<?= esc("No Glass Sheet is big enough for:\n" . $badTip, 'attr') ?>"><i class="bi bi-exclamation-octagon-fill"></i> No sheet (<?= count($bad) ?>)</a>
                    <?php endif ?></td>
                    <td class="text-nowrap"><?php if ($isDealer): ?><?= esc($o['po_number']) ?><?php else: ?><a href="<?= site_url("quotes/{$o['quote_id']}/edit") ?>" class="gt-po"><?= esc($o['po_number']) ?></a><?php endif ?></td>
                    <td class="text-nowrap" data-sort="<?= esc(strtolower($o['client_name']), 'attr') ?>">
                        <span class="gt-client-name"><?= esc($o['client_name']) ?><?= $o['is_walkin'] ? ' <span class="badge text-bg-secondary ms-1">Walk-in</span>' : '' ?></span>
                        <?php if ($o['client_company'] !== ''): ?><span class="gt-client-company"><?= esc($o['client_company']) ?></span><?php endif ?>
                    </td>
                    <?php $project = trim((string) ($o['project_name'] ?? '')); ?>
                    <td class="text-truncate" style="max-width:220px" data-sort="<?= esc(strtolower($project), 'attr') ?>" title="<?= esc($project, 'attr') ?>"><?= $project !== '' ? esc($project) : '<span class="text-muted">—</span>' ?></td>
                    <td class="text-nowrap" data-sort="<?= esc($o['created_at']) ?>"><?= $fmt($o['created_at']) ?></td>
                    <td class="text-end" data-sort="<?= (int) $o['item_count'] ?>"><?= (int) $o['item_count'] ?></td>
                    <td class="text-end fw-semibold text-nowrap" data-sort="<?= (float) $o['total'] ?>">$<?= number_format((float) $o['total'], 2) ?></td>
                    <td>
                        <?php if ($signed): ?>
                            <span class="badge gt-st gt-st-approved"><i class="bi bi-patch-check-fill me-1"></i>Signed</span>
                            <div class="small text-muted"><?= esc($o['signer_name']) ?> · <?= $o['signed_via'] === 'email' ? 'by email' : 'in person' ?></div>
                        <?php else: ?>
                            <span class="badge gt-st gt-st-draft"><i class="bi bi-exclamation-circle me-1"></i>Without signature</span>
                            <div class="small text-muted">Passed by <?= esc($o['passed_by'] ?? '—') ?></div>
                        <?php endif ?>
                    </td>
                    <td>
                        <?= OrderModel::badge((string) $o['status']) ?>
                        <?php if ($inRacks): ?>
                            <div class="gt-order-racks"><?php foreach ($inRacks as $rk): ?><span title="<?= esc($rk['name'] . ' · ' . implode(', ', array_keys($rk['uids'])), 'attr') ?>"><i class="bi bi-bookshelf"></i><?= esc($rk['code']) ?> · <?= (int) $rk['pieces'] ?></span><?php endforeach ?></div>
                        <?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($isDealer): ?>
                        <a href="<?= site_url("orders/{$o['id']}") ?>" class="btn btn-sm btn-outline-secondary" title="View order"><i class="bi bi-eye"></i></a>
                        <?php else: ?>
                        <a href="<?= site_url("orders/{$o['id']}") ?>" class="btn btn-sm btn-outline-secondary" title="Open order"><i class="bi bi-pencil"></i></a>
                        <a href="<?= site_url("orders/{$o['id']}/delivery") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print delivery"><i class="bi bi-truck"></i></a>
                        <a href="<?= site_url("quotes/{$o['quote_id']}/cutlist") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print cut list"><i class="bi bi-scissors"></i></a>
                        <a href="<?= site_url("orders/{$o['id']}/sheet-sizes") ?>" class="btn btn-sm btn-outline-secondary" title="Best sheet size for this order"><i class="bi bi-aspect-ratio"></i></a>
                        <?php $og = $glassOf[(int) $o['quote_id']] ?? []; ?>
                        <?php if (count($og) === 1): ?>
                        <a href="<?= site_url("orders/{$o['id']}/xopt") ?>" class="btn btn-sm btn-outline-secondary" title="Export XOPT file"><i class="bi bi-download"></i></a>
                        <?php elseif ($og): ?>
                        <div class="btn-group">
                            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Export XOPT file (one per glass)"><i class="bi bi-download"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><h6 class="dropdown-header">Export XOPT · one file per glass</h6></li>
                                <?php foreach ($og as $gid => $label): ?>
                                <li><a class="dropdown-item" href="<?= site_url("orders/{$o['id']}/xopt?glass={$gid}") ?>"><?= esc($label) ?></a></li>
                                <?php endforeach ?>
                            </ul>
                        </div>
                        <?php endif ?>
                        <?php endif ?>
                        <a href="<?= site_url("quotes/{$o['quote_id']}/print") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print quote"><i class="bi bi-printer"></i></a>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="10" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No orders match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>

<?php if (! $isDealer): ?>
<div class="modal fade" id="xoptImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" action="<?= site_url('orders/import-xopt') ?>" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-upload me-1"></i>Import XOPT file</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">The file becomes a new order (and its quote, with the next PO) with one line per piece. Sizes are converted from millimetres to inches.</p>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="xopt_file">XOPT file</label>
                        <input type="file" class="form-control" id="xopt_file" name="xopt_file" required>
                    </div>
                    <div class="col-12" id="xoptPreview" hidden>
                        <div class="gt-card p-2 small">
                            <div class="mb-1"><strong id="xoptJob"></strong> · <span id="xoptGlass"></span> <span class="text-muted" id="xoptDesc"></span></div>
                            <div class="table-responsive" style="max-height:220px">
                                <table class="table table-sm mb-0"><thead><tr><th>#</th><th class="text-end">Qty</th><th class="text-end">Width</th><th class="text-end">Height</th></tr></thead><tbody id="xoptRows"></tbody></table>
                            </div>
                        </div>
                    </div>
                    <div class="col-12" id="xoptError" hidden><div class="alert alert-danger py-2 mb-0"></div></div>
                    <div class="col-md-5">
                        <label class="form-label" for="xopt_customer_type">Customer</label>
                        <select class="form-select" id="xopt_customer_type" name="customer_type">
                            <option value="client" <?= old('customer_type') !== 'walkin' ? 'selected' : '' ?>>Existing client</option>
                            <option value="walkin" <?= old('customer_type') === 'walkin' ? 'selected' : '' ?>>Walk-in</option>
                        </select>
                    </div>
                    <div class="col-md-7" data-xopt-for="client">
                        <label class="form-label" for="xopt_client_id">Client</label>
                        <select class="form-select" id="xopt_client_id" name="client_id">
                            <option value="">Select a client…</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= old('client_id') === (string) $c['id'] ? 'selected' : '' ?>><?= esc($c['name'] . ($c['company'] !== '' ? ' — ' . $c['company'] : '')) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-7" data-xopt-for="walkin" hidden>
                        <label class="form-label" for="xopt_walkin_name">Customer name</label>
                        <input type="text" class="form-control" id="xopt_walkin_name" name="walkin_name" maxlength="120" value="<?= esc(old('walkin_name') ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="xopt_glass_id">Glass</label>
                        <select class="form-select" id="xopt_glass_id" name="glass_id" required>
                            <option value="">Select a glass…</option>
                            <?php foreach ($glassList as $g): ?>
                                <option value="<?= $g['id'] ?>" data-desc="<?= esc(strtolower((string) $g['description']), 'attr') ?>" <?= old('glass_id') === (string) $g['id'] ? 'selected' : '' ?>><?= esc(\App\Models\GlassModel::label($g)) ?> · <?= esc($g['description']) ?></option>
                            <?php endforeach ?>
                        </select>
                        <div class="form-text">Priced at the client's price for this glass (the base price for a walk-in).</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gt" id="xoptSubmit"><i class="bi bi-upload me-1"></i>Import as order</button>
            </div>
        </form>
    </div>
</div>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if (! $isDealer): ?>
<script>
(() => {
    const type = document.getElementById('xopt_customer_type');
    const sync = () => document.querySelectorAll('[data-xopt-for]').forEach(el => {
        const on = el.dataset.xoptFor === type.value;
        el.hidden = !on;
        el.querySelector('select, input').required = on;
    });
    type.addEventListener('change', sync);
    sync();

    // Preview of the file before importing: XOPT 7.0 INP-2, Windows-1252, 16 header lines + 90 lines per piece.
    const fileInput = document.getElementById('xopt_file');
    const preview = document.getElementById('xoptPreview');
    const error = document.getElementById('xoptError');
    const fmt = mm => (Math.round(mm / 25.4 * 16) / 16).toString() + '″';
    fileInput.addEventListener('change', async () => {
        preview.hidden = true; error.hidden = true;
        const f = fileInput.files[0];
        if (!f) return;
        const lines = new TextDecoder('windows-1252').decode(await f.arrayBuffer()).split(/\r?\n/);
        if (!lines[0].startsWith('XOPT 7.0 INP-2')) {
            error.querySelector('.alert').textContent = 'This is not an XOPT 7.0 INP-2 file.';
            error.hidden = false;
            return;
        }
        const rows = [];
        for (let i = 16; i + 7 < lines.length; i += 90) {
            const q = parseInt(lines[i + 4], 10), w = parseInt(lines[i + 6], 10), h = parseInt(lines[i + 7], 10);
            if (q > 0 && w > 0 && h > 0) rows.push([lines[i + 2].trim(), q, w, h]);
        }
        document.getElementById('xoptJob').textContent = lines[5].trim() || f.name;
        document.getElementById('xoptGlass').textContent = [lines[3].trim(), lines[4].trim()].filter(Boolean).join(' · ');
        document.getElementById('xoptDesc').textContent = lines[8].trim();
        const tbody = document.getElementById('xoptRows');
        tbody.replaceChildren(...rows.map(([n, q, w, h]) => {
            const tr = document.createElement('tr');
            [n, q, `${fmt(w)} (${w} mm)`, `${fmt(h)} (${h} mm)`].forEach((v, k) => {
                const td = document.createElement('td');
                td.textContent = v;
                if (k) td.className = 'text-end';
                tr.append(td);
            });
            return tr;
        }));
        const total = rows.reduce((s, r) => s + r[1], 0);
        const foot = document.createElement('tr');
        foot.innerHTML = '<td class="fw-semibold">Total</td><td class="text-end fw-semibold"></td><td colspan="2" class="text-muted"></td>';
        foot.children[1].textContent = total;
        foot.children[2].textContent = `${rows.length} lines`;
        tbody.append(foot);
        preview.hidden = false;
    });
})();
</script>
<?php endif ?>
<script src="<?= base_url('assets/js/datatable.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/datatable.js') ?>"></script>
<?= $this->endSection() ?>
