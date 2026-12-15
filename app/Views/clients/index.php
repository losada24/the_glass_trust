<?php
use App\Models\ClientModel;

$hasInput = old('_id') !== null;
$reopen   = $hasInput && session('errors');
$afterDup = $hasInput && session('duplicate');
$o        = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : ($afterDup ? 'data-reopen-after="' . esc((string) old('_id')) . '"' : '');
$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));

    return strtoupper(mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
};
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search clients: name, company, email, phone, city…" autocomplete="off" spellcheck="false" aria-label="Search clients">
            <kbd class="gt-kbd" title="Press / to search">/</kbd>
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <button type="button" class="btn btn-gt ms-auto" data-gt-new><i class="bi bi-person-plus me-1"></i>New client</button>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">Client</th>
                    <th data-sort="text">Type</th>
                    <th data-sort="text">Email</th>
                    <th data-sort="text">Phone</th>
                    <th data-sort="text">Location</th>
                    <th data-sort="text">Terms</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $clients): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No clients yet. Add the first one with “New client”.</td></tr>
            <?php endif ?>
            <?php foreach ($clients as $c):
                $item = [
                    'id' => (int) $c['id'], 'client_type' => $c['client_type'], 'name' => $c['name'], 'company' => $c['company'],
                    'email' => $c['email'], 'phone' => $c['phone'], 'mobile' => $c['mobile'], 'address' => $c['address'],
                    'city' => $c['city'], 'state' => $c['state'], 'zip' => $c['zip'], 'tax_id' => $c['tax_id'],
                    'tax_exempt' => (int) $c['tax_exempt'], 'payment_terms' => $c['payment_terms'],
                    'notes' => $c['notes'], 'is_active' => (int) $c['is_active'],
                ];
                $location = trim(implode(', ', array_filter([$c['city'], trim(($c['state'] ?? '') . ' ' . ($c['zip'] ?? ''))])));
                $haystack = strtolower(implode(' ', [$c['name'], $c['company'], $c['email'], $c['phone'], $c['mobile'], $c['address'], $location,
                    $c['tax_id'], $c['payment_terms'], ClientModel::TYPES[$c['client_type']] ?? '', $c['tax_exempt'] ? 'tax exempt' : '',
                    $c['is_active'] ? 'active' : 'inactive'])); ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>">
                    <td class="text-nowrap" data-sort="<?= esc(strtolower($c['name']), 'attr') ?>">
                        <div class="gt-client">
                            <span class="gt-avatar <?= $c['client_type'] === 'company' ? 'is-company' : '' ?>"><?= esc($initials($c['name'])) ?></span>
                            <span>
                                <span class="gt-client-name"><?= esc($c['name']) ?></span>
                                <?php if ($c['company'] !== ''): ?><span class="gt-client-company"><?= esc($c['company']) ?></span><?php endif ?>
                            </span>
                        </div>
                    </td>
                    <td><?= esc(ClientModel::TYPES[$c['client_type']] ?? $c['client_type']) ?></td>
                    <td class="text-nowrap"><?= $c['email'] ? '<a href="mailto:' . esc($c['email'], 'attr') . '" class="gt-link">' . esc($c['email']) . '</a>' : '—' ?></td>
                    <td class="text-nowrap"><?= esc($c['phone'] ?: ($c['mobile'] ?: '—')) ?></td>
                    <td class="text-nowrap"><?= esc($location ?: '—') ?></td>
                    <td class="text-nowrap"><?= esc($c['payment_terms']) ?><?= $c['tax_exempt'] ? ' <span class="badge text-bg-secondary ms-1">Tax exempt</span>' : '' ?></td>
                    <td><?= $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary gt-btn-prices" data-gt-prices data-id="<?= $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>" data-email="<?= esc((string) $c['email'], 'attr') ?>" title="Price list"><i class="bi bi-tags"></i></button>
                        <?php if (session('user_role') === 'admin'): ?><a href="<?= site_url("clients/{$c['id']}/reprice") ?>" class="btn btn-sm btn-outline-secondary" title="Update prices in quotes"><i class="bi bi-arrow-repeat"></i></a><?php endif ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $c['id'] ?>"
                                data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("clients/{$c['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete client?" data-confirm="<?= esc('Delete ' . $c['name'] . '? Their price list will be deleted too. This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="8" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No clients match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= site_url('clients') ?>" autocomplete="off"
              data-base="<?= site_url('clients') ?>" data-new-title="New client" data-edit-title="Edit client">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>

                <div class="gt-form-section"><i class="bi bi-person-vcard"></i>Contact</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <label class="form-label" for="client_type">Type</label>
                        <select class="form-select" id="client_type" name="client_type" data-default="company">
                            <?php foreach (ClientModel::TYPES as $k => $label): ?>
                                <option value="<?= $k ?>" <?= $o('client_type', 'company') === $k ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="name">Contact name</label>
                        <input class="form-control" id="name" name="name" value="<?= esc($o('name')) ?>" maxlength="120" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="company">Company</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-building"></i></span>
                            <input class="form-control" id="company" name="company" value="<?= esc($o('company')) ?>" maxlength="120" placeholder="Optional">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="email">Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" value="<?= esc($o('email')) ?>" maxlength="190">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="phone">Phone</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input type="tel" class="form-control" id="phone" name="phone" value="<?= esc($o('phone')) ?>" maxlength="40">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mobile">Mobile</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-phone"></i></span>
                            <input type="tel" class="form-control" id="mobile" name="mobile" value="<?= esc($o('mobile')) ?>" maxlength="40">
                        </div>
                    </div>
                </div>

                <div class="gt-form-section"><i class="bi bi-geo-alt"></i>Address</div>
                <div class="row g-3 mb-4">
                    <div class="col-12">
                        <label class="form-label" for="address">Street address</label>
                        <input class="form-control" id="address" name="address" value="<?= esc($o('address')) ?>" maxlength="255">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="city">City</label>
                        <input class="form-control" id="city" name="city" value="<?= esc($o('city')) ?>" maxlength="80">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="state">State</label>
                        <select class="form-select" id="state" name="state">
                            <option value="">—</option>
                            <?php foreach (ClientModel::STATES as $code => $label): ?>
                                <option value="<?= $code ?>" <?= $o('state') === $code ? 'selected' : '' ?>><?= $code ?> — <?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="zip">ZIP code</label>
                        <input class="form-control" id="zip" name="zip" value="<?= esc($o('zip')) ?>" maxlength="15" inputmode="numeric">
                    </div>
                </div>

                <div class="gt-form-section"><i class="bi bi-receipt"></i>Billing &amp; notes</div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="payment_terms">Payment terms</label>
                        <select class="form-select" id="payment_terms" name="payment_terms" data-default="Due on receipt">
                            <?php foreach (ClientModel::TERMS as $t): ?>
                                <option value="<?= esc($t) ?>" <?= $o('payment_terms', 'Due on receipt') === $t ? 'selected' : '' ?>><?= esc($t) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tax_id">Tax ID / Resale cert.</label>
                        <input class="form-control" id="tax_id" name="tax_id" value="<?= esc($o('tax_id')) ?>" maxlength="40">
                    </div>
                    <div class="col-md-4 d-flex flex-column justify-content-end gap-2 pb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="tax_exempt" name="tax_exempt" value="1" data-default="0" <?= $o('tax_exempt') ? 'checked' : '' ?>>
                            <label class="form-check-label" for="tax_exempt">Tax exempt</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="1000" placeholder="Job-site details, delivery instructions, preferences…"><?= esc($o('notes')) ?></textarea>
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

<!-- Price list modal: one editable price per glass for the selected client -->
<div class="modal fade gt-form-modal" id="gtPricesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable" style="max-width:min(1320px, calc(100vw - 2rem))">
        <form class="modal-content" method="post" action="" id="pricesForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Price list</h5>
                    <div class="text-muted small" id="pricesSub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="gt-price-tools">
                    <div class="gt-search">
                        <i class="bi bi-search"></i>
                        <input type="search" id="pricesSearch" placeholder="Filter glass: thickness, laminate, tint…" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="input-group gt-price-pct" style="width:auto" title="Client Price = Comp Price ± %, Client Rush = Comp Rush ± %">
                        <input type="number" step="0.01" min="-99" max="1000" class="form-control" id="pricesPct" placeholder="%" style="width:90px" aria-label="Percent over company price">
                        <span class="input-group-text">%</span>
                        <button type="button" class="btn btn-light" id="pricesPctApply"><i class="bi bi-percent me-1"></i>Apply to comp</button>
                    </div>
                    <button type="button" class="btn btn-light" id="pricesReset"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset all to base</button>
                    <a href="#" class="btn btn-light" id="pricesPrint" target="_blank" rel="noopener"><i class="bi bi-printer me-1"></i>Print</a>
                    <span class="gt-price-count text-muted" id="pricesCount"></span>
                </div>
                <div class="gt-price-wrap">
                    <table class="table align-middle gt-price-table">
                        <thead>
                            <tr><th>Glass</th><th>Description</th><th style="width:120px">Comp Price</th><th style="width:150px">Client Price</th><th class="text-end" style="width:80px">vs comp</th><th style="width:120px" class="gt-rush-col"><i class="bi bi-lightning-charge-fill text-danger"></i> Comp Rush</th><th style="width:150px" class="gt-rush-col"><i class="bi bi-lightning-charge-fill text-danger"></i> Client Rush</th><th style="width:44px"></th></tr>
                        </thead>
                        <tbody id="pricesBody"></tbody>
                    </table>
                    <div class="gt-price-empty" id="pricesEmpty" hidden>No glass found.</div>
                </div>
            </div>
            <div class="modal-footer">
                <?= gt_mail_button(['id' => 'pricesMail', 'action' => '', 'title' => 'Email price list'], 'btn btn-light me-auto', 'Email price list') ?>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt" id="pricesSave"><i class="bi bi-check-lg me-1"></i>Save prices</button>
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
    var $ = function (id) { return document.getElementById(id); };
    var modalEl = $('gtPricesModal'), modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var form = $('pricesForm'), body = $('pricesBody'), search = $('pricesSearch');
    var BASE = '<?= site_url('clients') ?>';
    var rows = [];
    var printLink = $('pricesPrint');
    var mailBtn = $('pricesMail');
    var COMPANY = <?= json_encode(gt_setting('app_name', 'Glass Trust')) ?>;

    // The email carries the saved list: warn when there are unsaved price edits.
    if (mailBtn && !mailBtn.disabled) {
        mailBtn.addEventListener('click', function (e) {
            if (!body.querySelector('tr.is-changed')) return;
            e.stopPropagation();
            GTConfirm.ask({
                title: 'Email the saved list?',
                text: 'You have unsaved price changes. The email will show the last saved prices.',
                confirmLabel: 'Continue', danger: false, icon: 'bi-envelope'
            }).then(function (yes) { if (yes) GTMail.open(mailBtn); });
        }, true);
    }

    // Printing uses the saved list; warn when there are unsaved edits.
    printLink.addEventListener('click', function (e) {
        if (!body.querySelector('tr.is-changed')) return;
        e.preventDefault();
        GTConfirm.ask({
            title: 'Print the saved list?',
            text: 'You have unsaved price changes. The printout will show the last saved prices.',
            confirmLabel: 'Print anyway', danger: false, icon: 'bi-printer'
        }).then(function (yes) { if (yes) window.open(printLink.href, '_blank', 'noopener'); });
    });

    function money(n) { return '$' + Number(n).toFixed(2); }

    function diff(base, price) {
        if (!(base > 0)) return '';
        var d = (price - base) / base * 100;
        if (Math.abs(d) < 0.005) return '<span class="gt-diff">—</span>';
        return '<span class="gt-diff ' + (d > 0 ? 'up' : 'down') + '">' + (d > 0 ? '+' : '') + d.toFixed(1) + '%</span>';
    }

    function render(list) {
        body.textContent = '';
        rows = [];
        list.forEach(function (r) {
            var tr = document.createElement('tr');
            tr.dataset.search = [r.thickness, r.laminate, r.interior, r.exterior, r.description, r.active ? '' : 'inactive'].join(' ').toLowerCase();
            tr.innerHTML =
                '<td><div class="gt-price-glass"></div><div class="gt-price-tint"></div></td>' +
                '<td class="small text-muted gt-price-desc"></td>' +
                '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="text" class="form-control gt-comp-input" disabled tabindex="-1" aria-label="Company price"></div></td>' +
                '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span>' +
                '<input type="number" step="0.01" min="0" class="form-control gt-price-input" required></div></td>' +
                '<td class="text-end gt-price-diff"></td>' +
                '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="text" class="form-control gt-comp-rush" disabled tabindex="-1" aria-label="Company Super Rush price"></div></td>' +
                '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span>' +
                '<input type="number" step="0.01" min="0" class="form-control gt-rush-input" placeholder="—" title="Super Rush price for this client (empty = the company Super Rush price)"></div></td>' +
                '<td class="text-end"><button type="button" class="btn btn-sm btn-light gt-price-reset" title="Reset to base price"><i class="bi bi-arrow-counterclockwise"></i></button></td>';
            tr.querySelector('.gt-price-glass').textContent = r.thickness + ' · ' + r.laminate;
            tr.querySelector('.gt-price-tint').textContent = r.exterior + ' / ' + r.interior + (r.active ? '' : '  (inactive)');
            tr.querySelector('.gt-price-desc').textContent = r.description || '';
            tr.querySelector('.gt-comp-input').value = r.base.toFixed(2);
            var input = tr.querySelector('.gt-price-input');
            input.name = 'prices[' + r.glass_id + ']';
            input.value = r.price.toFixed(2);
            input.dataset.base = r.base;
            input.dataset.orig = r.price;
            // Super Rush: the company's (glass) price and this client's own; empty follows the company one.
            tr.querySelector('.gt-comp-rush').value = r.base_rush > 0 ? r.base_rush.toFixed(2) : '—';
            var rush = tr.querySelector('.gt-rush-input');
            rush.name = 'rush[' + r.glass_id + ']';
            rush.value = r.rush > 0 ? r.rush.toFixed(2) : '';
            rush.dataset.base = r.base_rush > 0 ? r.base_rush.toFixed(2) : '';
            var refresh = function () {
                var v = parseFloat(input.value), rv = parseFloat(rush.value);
                tr.querySelector('.gt-price-diff').innerHTML = isNaN(v) ? '' : diff(r.base, v);
                tr.classList.toggle('is-changed', (!isNaN(v) && Math.abs(v - r.price) > 0.004) || (isNaN(rv) ? r.rush > 0 : Math.abs(rv - r.rush) > 0.004));
            };
            input.addEventListener('input', refresh);
            rush.addEventListener('input', refresh);
            tr.querySelector('.gt-price-reset').addEventListener('click', function () {
                if (Math.abs(parseFloat(input.value) - r.base) < 0.005 && rush.value === rush.dataset.base) return;
                GTConfirm.ask({
                    title: 'Reset to company price?',
                    text: r.thickness + ' · ' + r.laminate + ' · ' + r.exterior + ' / ' + r.interior + ' will go back to ' + money(r.base) + ' per sq ft' + (r.base_rush > 0 ? ' and ' + money(r.base_rush) + ' Super Rush.' : '.'),
                    confirmLabel: 'Reset price', danger: false
                }).then(function (yes) { if (yes) { input.value = r.base.toFixed(2); rush.value = rush.dataset.base; refresh(); } });
            });
            refresh();
            body.appendChild(tr);
            rows.push(tr);
        });
        filter();
    }

    function filter() {
        var terms = search.value.toLowerCase().replace(/[“”"″']/g, '').trim().split(/\s+/).filter(Boolean), shown = 0;
        rows.forEach(function (tr) {
            var ok = terms.every(function (t) { return tr.dataset.search.replace(/"/g, '').indexOf(t) !== -1; });
            tr.hidden = !ok;
            if (ok) shown++;
        });
        $('pricesEmpty').hidden = shown > 0;
        $('pricesCount').textContent = rows.length ? (terms.length ? shown + ' of ' + rows.length : rows.length) + ' glass' : '';
    }
    search.addEventListener('input', filter);

    // Percent over the company prices: Client Price = Comp Price × (1 + %), Client Rush = Comp Rush × (1 + %), on the rows shown.
    $('pricesPctApply').addEventListener('click', function () {
        var pct = parseFloat($('pricesPct').value);
        if (isNaN(pct) || pct <= -100 || pct > 1000) {
            GTConfirm.ask({ title: 'Enter a percent', text: 'Type a percent, e.g. 10 to charge 10% over the company price, or -5 for a 5% discount.', confirmLabel: 'OK', danger: false, icon: 'bi-percent' });
            return;
        }
        var shown = rows.filter(function (tr) { return !tr.hidden; });
        var f = 1 + pct / 100, filtered = shown.length !== rows.length;
        GTConfirm.ask({
            title: 'Apply ' + (pct > 0 ? '+' : '') + pct + '%?',
            text: 'Client Price and Client Rush of ' + shown.length + (filtered ? ' filtered' : '') + ' glass will be the company price ' + (pct >= 0 ? 'plus ' : 'minus ') + Math.abs(pct) + '%. You can still cancel before saving.',
            confirmLabel: 'Apply', danger: false, icon: 'bi-percent'
        }).then(function (yes) {
            if (!yes) return;
            shown.forEach(function (tr) {
                var i = tr.querySelector('.gt-price-input'), r = tr.querySelector('.gt-rush-input');
                i.value = (Math.round(parseFloat(i.dataset.base) * f * 100) / 100).toFixed(2);
                if (parseFloat(r.dataset.base) > 0) r.value = (Math.round(parseFloat(r.dataset.base) * f * 100) / 100).toFixed(2);
                i.dispatchEvent(new Event('input'));
            });
        });
    });

    $('pricesReset').addEventListener('click', function () {
        GTConfirm.ask({
            title: 'Reset all prices?',
            text: 'Every price in this list will go back to the company price. You can still cancel before saving.',
            confirmLabel: 'Reset all', danger: false, icon: 'bi-arrow-counterclockwise'
        }).then(function (yes) {
            if (!yes) return;
            body.querySelectorAll('.gt-rush-input').forEach(function (i) { i.value = i.dataset.base; });
            body.querySelectorAll('.gt-price-input').forEach(function (i) { i.value = parseFloat(i.dataset.base).toFixed(2); i.dispatchEvent(new Event('input')); });
        });
    });

    document.querySelectorAll('[data-gt-prices]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.dataset.id;
            form.action = BASE + '/' + id + '/prices';
            printLink.href = BASE + '/' + id + '/prices/print';
            if (mailBtn && !mailBtn.disabled) {
                mailBtn.dataset.action = BASE + '/' + id + '/prices/email';
                mailBtn.dataset.to = btn.dataset.email || '';
                mailBtn.dataset.title = 'Email price list — ' + btn.dataset.name;
                mailBtn.dataset.subject = 'Price list from ' + COMPANY;
                mailBtn.dataset.message = 'Hello ' + (btn.dataset.name.split(' ')[0] || 'there') + ',\n\nHere is your current price list (prices per square foot).\n\nPlease let us know if you have any questions.\n\nThank you,\n' + COMPANY;
            }
            modalEl.querySelector('.modal-title').textContent = 'Price list — ' + btn.dataset.name;
            $('pricesSub').textContent = 'Loading…';
            body.textContent = '';
            search.value = ''; $('pricesPct').value = '';
            $('pricesSave').disabled = true;
            modal.show();
            fetch(BASE + '/' + id + '/prices', { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (data) {
                    $('pricesSub').textContent = (data.client.company ? data.client.company + ' · ' : '') + 'Prices per square foot. New glass is added here automatically.';
                    render(data.rows);
                    $('pricesSave').disabled = !data.rows.length;
                })
                .catch(function () { $('pricesSub').textContent = 'Could not load the price list. Please try again.'; });
        });
    });
});
</script>
<?= $this->endSection() ?>
