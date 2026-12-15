<?php
use App\Models\SupplierOrderModel;
use App\Models\SupplierProductModel;

helper('branding');
$hasInput   = old('_id') !== null;
$reopen     = $hasInput && session('errors');
$o          = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
$reopenAttr = $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : '';
$money      = static fn ($n) => '$' . number_format((float) $n, 2);
$fmtDate    = static fn ($d) => $d ? date('M j, Y g:i A', strtotime((string) $d)) : '—';
$company    = gt_setting('app_name', 'Glass Trust');
$mailOk     = gt_mail_configured();
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-tabs" role="tablist">
    <button type="button" class="gt-tab <?= $tab === 'suppliers' ? 'active' : '' ?>" data-tab="suppliers" role="tab"><i class="bi bi-truck-flatbed"></i>Suppliers</button>
    <button type="button" class="gt-tab <?= $tab === 'orders' ? 'active' : '' ?>" data-tab="orders" role="tab"><i class="bi bi-cart-check"></i>Purchase orders</button>
</div>

<?php if (! $mailOk): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2 py-2">
        <i class="bi bi-envelope-exclamation"></i>
        <span>Email is not set up yet, so purchase orders can be created but not sent. <a href="<?= site_url('settings#email') ?>" class="alert-link">Set it up in Settings → Email</a>.</span>
    </div>
<?php endif ?>

<!-- ============================================================ Suppliers -->
<div id="tab-suppliers" class="gt-tabpane" <?= $tab === 'suppliers' ? '' : 'hidden' ?>>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search suppliers: name, contact, email, phone…" autocomplete="off" spellcheck="false" aria-label="Search suppliers">
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <button type="button" class="btn btn-gt ms-auto" data-gt-new><i class="bi bi-plus-lg me-1"></i>New supplier</button>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">Supplier</th>
                    <th data-sort="text">Email</th>
                    <th data-sort="text">Phone</th>
                    <th data-sort="num" class="text-end">Products</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $suppliers): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No suppliers yet. Add the first one with “New supplier”.</td></tr>
            <?php endif ?>
            <?php foreach ($suppliers as $s):
                $n    = (int) ($counts[$s['id']] ?? 0);
                $item = [
                    'id' => (int) $s['id'], 'name' => $s['name'], 'contact_name' => $s['contact_name'], 'email' => $s['email'],
                    'cc_email' => $s['cc_email'], 'phone' => $s['phone'], 'address' => $s['address'], 'notes' => $s['notes'],
                    'is_active' => (int) $s['is_active'],
                ];
                $haystack = strtolower(implode(' ', [$s['name'], $s['contact_name'], $s['email'], $s['cc_email'], $s['phone'], $s['address'], $s['is_active'] ? 'active' : 'inactive'])); ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>">
                    <td data-sort="<?= esc(strtolower($s['name']), 'attr') ?>">
                        <div class="fw-semibold"><?= esc($s['name']) ?></div>
                        <?php if ($s['contact_name']): ?><div class="text-muted small"><?= esc($s['contact_name']) ?></div><?php endif ?>
                    </td>
                    <td class="text-nowrap">
                        <a href="mailto:<?= esc($s['email'], 'attr') ?>" class="gt-link"><?= esc($s['email']) ?></a>
                        <?php if ($s['cc_email']): ?><div class="text-muted small">Cc <?= esc($s['cc_email']) ?></div><?php endif ?>
                    </td>
                    <td class="text-nowrap"><?= esc($s['phone'] ?: '—') ?></td>
                    <td class="text-end" data-sort="<?= $n ?>"><?= $n ?></td>
                    <td><?= $s['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($s['is_active']): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-po-new data-supplier="<?= $s['id'] ?>" title="New purchase order"><i class="bi bi-cart-plus"></i></button>
                        <?php endif ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-products data-id="<?= $s['id'] ?>" data-name="<?= esc($s['name'], 'attr') ?>" title="Products"><i class="bi bi-box-seam"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $s['id'] ?>"
                                data-item="<?= esc(json_encode($item), 'attr') ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("suppliers/{$s['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete supplier?" data-confirm="<?= esc('Delete ' . $s['name'] . ' and its products? This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No suppliers match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>
</div>

<!-- ============================================================ Purchase orders -->
<div id="tab-orders" class="gt-tabpane" <?= $tab === 'orders' ? '' : 'hidden' ?>>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search purchase orders: number, supplier, status…" autocomplete="off" spellcheck="false" aria-label="Search purchase orders">
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <button type="button" class="btn btn-gt ms-auto" data-po-new <?= $catalog ? '' : 'disabled title="Add an active supplier first"' ?>><i class="bi bi-cart-plus me-1"></i>New purchase order</button>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">PO #</th>
                    <th data-sort="text">Supplier</th>
                    <th data-sort="text">Created</th>
                    <th data-sort="num" class="text-end">Lines</th>
                    <th data-sort="num" class="text-end">Total</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $orders): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No purchase orders yet.</td></tr>
            <?php endif ?>
            <?php foreach ($orders as $r):
                $sent     = ! empty($r['sent_at']);
                $received = $r['status'] === 'received';
                $haystack = strtolower(implode(' ', [$r['po_number'], $r['supplier_name'], $r['supplier_email'], $received ? 'received' : 'open', $sent ? 'sent' : '', $r['notes'], $r['sent_to']]));
                $mailMsg  = "Hello,\n\nPlease find our purchase order {$r['po_number']} below"
                    . ((int) $r['files'] ? ' and the attached file' . ((int) $r['files'] > 1 ? 's' : '') : '')
                    . ".\nPlease confirm receipt, price and delivery date.\n\nThank you,\n{$company}"; ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>">
                    <td class="text-nowrap fw-semibold" data-sort="<?= esc($r['po_number'], 'attr') ?>"><?= esc($r['po_number']) ?></td>
                    <td><?= esc($r['supplier_name']) ?></td>
                    <td class="text-nowrap" data-sort="<?= esc((string) $r['created_at'], 'attr') ?>"><?= $fmtDate($r['created_at']) ?></td>
                    <td class="text-end" data-sort="<?= (int) $r['lines'] ?>"><?= (int) $r['lines'] ?><?= (int) $r['files'] ? ' <i class="bi bi-paperclip text-muted" title="' . (int) $r['files'] . ' file(s)"></i>' : '' ?></td>
                    <td class="text-end text-nowrap" data-sort="<?= (float) $r['total'] ?>"><?= $money($r['total']) ?></td>
                    <td data-sort="<?= $received ? 'received' : 'open' ?>">
                        <?php if ($received): ?>
                            <span class="badge text-bg-success" title="<?= esc('Received ' . $fmtDate($r['received_at']), 'attr') ?>"><i class="bi bi-box-seam me-1"></i>Received <?= esc(date('M j', strtotime((string) $r['received_at']))) ?></span>
                        <?php else: ?>
                            <span class="badge gt-st gt-st-draft">Open</span>
                        <?php endif ?>
                        <?php if ($sent): ?>
                            <div class="small text-muted mt-1" title="<?= esc('To ' . $r['sent_to'], 'attr') ?>"><i class="bi bi-send"></i> Sent <?= esc(date('M j', strtotime((string) $r['sent_at']))) ?></div>
                        <?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= gt_mail_button([
                            'id' => 'poMail' . $r['id'], 'action' => site_url("suppliers/orders/{$r['id']}/email"),
                            'to' => $r['supplier_email'], 'cc' => (string) $r['supplier_cc'],
                            'subject' => "Purchase order {$r['po_number']} — {$company}", 'message' => $mailMsg,
                            'title' => ($sent ? 'Resend ' : 'Send ') . $r['po_number'] . ' to ' . $r['supplier_name'],
                        ]) ?>
                        <a href="<?= site_url("suppliers/orders/{$r['id']}/print") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print"><i class="bi bi-printer"></i></a>
                        <?php if (! $received): ?>
                            <button type="button" class="btn btn-sm btn-outline-success" data-po-receive="<?= $r['id'] ?>" title="Mark as received"><i class="bi bi-box-arrow-in-down"></i></button>
                        <?php endif ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary position-relative" data-po-files="<?= $r['id'] ?>" data-po="<?= esc($r['po_number'], 'attr') ?>" title="Files (attach what the supplier sends)"><i class="bi bi-paperclip"></i><?php if ((int) $r['files']): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-info" style="font-size:.6rem"><?= (int) $r['files'] ?></span><?php endif ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-po-edit="<?= $r['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="<?= site_url("suppliers/orders/{$r['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete purchase order?" data-confirm="<?= esc('Delete ' . $r['po_number'] . ' and its files? This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No purchase orders match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>
</div>

<!-- Supplier form -->
<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopenAttr ?>>
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= site_url('suppliers') ?>" autocomplete="off"
              data-base="<?= site_url('suppliers') ?>" data-new-title="New supplier" data-edit-title="Edit supplier">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($reopen): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="s_name">Supplier name</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-building"></i></span>
                            <input class="form-control" id="s_name" name="name" value="<?= esc($o('name')) ?>" maxlength="120" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="s_contact">Contact name</label>
                        <input class="form-control" id="s_contact" name="contact_name" value="<?= esc($o('contact_name')) ?>" maxlength="120" placeholder="Optional">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="s_email">Email for purchase orders</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="s_email" name="email" value="<?= esc($o('email')) ?>" maxlength="190" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="s_cc">Cc <span class="text-muted text-lowercase">(optional)</span></label>
                        <input type="email" class="form-control" id="s_cc" name="cc_email" value="<?= esc($o('cc_email')) ?>" maxlength="190">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="s_phone">Phone</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input type="tel" class="form-control" id="s_phone" name="phone" value="<?= esc($o('phone')) ?>" maxlength="40">
                        </div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="s_address">Address</label>
                        <input class="form-control" id="s_address" name="address" value="<?= esc($o('address')) ?>" maxlength="255">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label" for="s_notes">Notes</label>
                        <textarea class="form-control" id="s_notes" name="notes" rows="2" maxlength="1000" placeholder="Account number, delivery days, terms…"><?= esc($o('notes')) ?></textarea>
                    </div>
                    <div class="col-md-3 d-flex align-items-end pb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="s_active" name="is_active" value="1" <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="s_active">Active</label>
                        </div>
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

<!-- Products of a supplier -->
<div class="modal fade gt-form-modal" id="gtProductsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="post" action="" id="productsForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Products</h5>
                    <div class="text-muted small" id="productsSub">The products you buy from this supplier.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <table class="table align-middle mb-2">
                    <thead><tr><th>Product</th><th style="width:150px">Supplier code</th><th style="width:210px">Our code</th><th style="width:120px">Unit</th><th style="width:150px">Price</th><th style="width:80px">Active</th><th style="width:44px"></th></tr></thead>
                    <tbody id="productsBody"></tbody>
                </table>
                <datalist id="ourCodeList"><?php foreach ($ourCodes as $c): ?><option value="<?= esc($c['code'], 'attr') ?>"><?= esc($c['label']) ?></option><?php endforeach ?></datalist>
                <div class="small text-danger fw-semibold mb-2" id="productsDup" hidden><i class="bi bi-exclamation-triangle-fill me-1"></i>A supplier code is repeated. Codes cannot repeat.</div>
                <div class="text-muted small py-3 text-center" id="productsEmpty" hidden>No products yet. Add the first one below.</div>
                <div class="form-text mb-2"><b>Our code</b> is the Product Code or Glass Sheet Code this item is for. Several suppliers can point to the same code; when their purchase order is received, the quantity goes to that product or sheet.</div>
                <button type="button" class="btn btn-light" id="productsAdd"><i class="bi bi-plus-lg me-1"></i>Add product</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt" id="productsSave"><i class="bi bi-check-lg me-1"></i>Save products</button>
            </div>
        </form>
    </div>
</div>

<!-- Purchase order form -->
<div class="modal fade gt-form-modal" id="gtPoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= site_url('suppliers/orders') ?>" id="poForm" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="then" value="">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">New purchase order</h5>
                    <div class="text-muted small" id="poSub">The number (<?= SupplierOrderModel::PREFIX ?>0001…) is assigned when you save.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="po_supplier">Supplier</label>
                        <select class="form-select" id="po_supplier" name="supplier_id" required>
                            <option value="">Choose a supplier…</option>
                            <?php foreach ($catalog as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= esc($c['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="text-muted small" id="poSupplierEmail"></div>
                    </div>
                </div>

                <div class="gt-form-section"><i class="bi bi-box-seam"></i>Products</div>
                <table class="table align-middle mb-2">
                    <thead><tr><th>Product</th><th style="width:130px">Quantity</th><th style="width:150px">Unit price</th><th class="text-end" style="width:130px">Total</th><th style="width:44px"></th></tr></thead>
                    <tbody id="poBody"></tbody>
                    <tfoot><tr><td colspan="3" class="text-end fw-semibold">Order total</td><td class="text-end fw-bold" id="poTotal">$0.00</td><td></td></tr></tfoot>
                </table>
                <div class="d-flex align-items-center gap-2 mb-4">
                    <button type="button" class="btn btn-light" id="poAdd"><i class="bi bi-plus-lg me-1"></i>Add product</button>
                    <span class="text-muted small" id="poNoProducts" hidden>This supplier has no active products. Add them with the <i class="bi bi-box-seam"></i> button on the Suppliers tab.</span>
                </div>

                <div class="row g-3">
                    <div class="col-md-6" id="poFilesCol">
                        <div class="gt-form-section"><i class="bi bi-paperclip"></i>Files</div>
                        <ul class="list-unstyled mb-2" id="poFiles"></ul>
                        <input type="file" class="form-control" name="files[]" id="poFileInput" multiple
                               accept="<?= esc('.' . implode(',.', SupplierOrderModel::FILE_TYPES), 'attr') ?>">
                        <div class="form-text">Usually the supplier's documents, attached when you receive them. Up to <?= SupplierOrderModel::FILES_MAX ?> files, <?= SupplierOrderModel::FILE_MAX_MB ?> MB each (PDF, images, Word, Excel, CAD, ZIP…).</div>
                    </div>
                    <div class="col-md-6">
                        <div class="gt-form-section"><i class="bi bi-chat-left-text"></i>Notes</div>
                        <textarea class="form-control" name="notes" id="poNotes" rows="4" maxlength="2000" placeholder="Delivery date, address, special instructions… (shown on the purchase order)"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-light" data-then=""><i class="bi bi-check-lg me-1"></i>Save</button>
                <?php if ($mailOk): ?>
                    <button type="submit" class="btn btn-gt" data-then="email"><i class="bi bi-send me-1"></i>Save &amp; email</button>
                <?php else: ?>
                    <span class="d-inline-block" title="Set up email in Settings → Email to enable this"><button type="button" class="btn btn-gt" disabled><i class="bi bi-send me-1"></i>Save &amp; email</button></span>
                <?php endif ?>
            </div>
        </form>
    </div>
</div>
<!-- Mark a purchase order as received (optionally adding its quantities to Glass Sheets / Products stock) -->
<div class="modal fade gt-form-modal" id="gtPoReceiveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" action="" id="poReceiveForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title"><i class="bi bi-box-arrow-in-down me-1"></i>Mark as received</h5>
                    <div class="text-muted small">Confirm that everything on this purchase order arrived.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <table class="table table-sm align-middle mb-2">
                    <thead class="table-light"><tr><th>Product</th><th>Supplier code</th><th>Our code</th><th class="text-end">Ordered</th><th>Add to stock</th></tr></thead>
                    <tbody id="rcLines"></tbody>
                </table>
                <div class="form-text" id="rcHint"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Confirm received</button>
            </div>
        </form>
    </div>
</div>

<!-- Files of an existing purchase order (attached after it is created, usually when the supplier's documents arrive) -->
<div class="modal fade gt-form-modal" id="gtPoFilesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="" id="poFilesForm" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-paperclip me-1"></i>Files</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ul class="list-unstyled mb-3" id="pfList"></ul>
                <div class="text-muted small mb-3" id="pfEmpty" hidden>No files yet.</div>
                <label class="form-label" for="pfInput">Attach files</label>
                <input type="file" class="form-control" name="files[]" id="pfInput" multiple
                       accept="<?= esc('.' . implode(',.', SupplierOrderModel::FILE_TYPES), 'attr') ?>">
                <div class="form-text">Invoices, packing lists, delivery tickets… Up to <?= SupplierOrderModel::FILES_MAX ?> files, <?= SupplierOrderModel::FILE_MAX_MB ?> MB each.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save files</button>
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
    var BASE = '<?= site_url('suppliers') ?>';
    var CATALOG = <?= json_encode($catalog) ?>;
    var UNITS = <?= json_encode(SupplierProductModel::UNITS) ?>;
    var OUR_CODES = <?= json_encode($ourCodes) ?>;
    function money(n) { return '$' + Number(n || 0).toFixed(2); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    // ---- Tabs (the URL keeps the tab)
    var tabs = document.querySelectorAll('.gt-tab');
    function showTab(name) {
        tabs.forEach(function (t) { t.classList.toggle('active', t.dataset.tab === name); });
        $('tab-suppliers').hidden = name !== 'suppliers';
        $('tab-orders').hidden = name !== 'orders';
        history.replaceState(null, '', BASE + (name === 'orders' ? '?tab=orders' : ''));
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { showTab(t.dataset.tab); }); });

    // ---- Products modal
    var pModalEl = $('gtProductsModal'), pModal = bootstrap.Modal.getOrCreateInstance(pModalEl);
    var pForm = $('productsForm'), pBody = $('productsBody'), pIdx = 0;
    function unitOptions(sel) {
        return Object.keys(UNITS).map(function (k) { return '<option value="' + k + '"' + (k === sel ? ' selected' : '') + '>' + esc(UNITS[k]) + '</option>'; }).join('');
    }
    function addProduct(p) {
        p = p || { id: '', name: '', sku: '', our_code: '', unit: 'ea', price: 0, active: 1 };
        var i = pIdx++, tr = document.createElement('tr');
        tr.innerHTML =
            '<td><input type="hidden" name="products[' + i + '][id]" value="' + esc(p.id) + '">' +
            '<input class="form-control form-control-sm" name="products[' + i + '][name]" maxlength="160" required value="' + esc(p.name) + '" placeholder="Product name"></td>' +
            '<td><input class="form-control form-control-sm" name="products[' + i + '][sku]" maxlength="60" value="' + esc(p.sku) + '"></td>' +
            '<td><input class="form-control form-control-sm" name="products[' + i + '][our_code]" maxlength="60" list="ourCodeList" placeholder="Product / sheet code" value="' + esc(p.our_code || '') + '">' +
            '<div class="small text-truncate mt-1" data-our-hint style="max-width:200px"></div></td>' +
            '<td><select class="form-select form-select-sm" name="products[' + i + '][unit]">' + unitOptions(p.unit) + '</select></td>' +
            '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" name="products[' + i + '][price]" value="' + Number(p.price).toFixed(2) + '"></div></td>' +
            '<td><div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="products[' + i + '][active]" value="1"' + (p.active ? ' checked' : '') + '></div></td>' +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-light text-danger" title="Remove"><i class="bi bi-x-lg"></i></button></td>';
        tr.querySelector('button').addEventListener('click', function () { tr.remove(); $('productsEmpty').hidden = !!pBody.children.length; });
        // Show what our code points to, or warn when no Product / Glass Sheet has it (yet).
        var oc = tr.querySelector('[name$="[our_code]"]'), hint = tr.querySelector('[data-our-hint]');
        var showHint = function () {
            var v = oc.value.trim().toLowerCase();
            var hits = v ? OUR_CODES.filter(function (c) { return c.code.trim().toLowerCase() === v; }) : [];
            hint.className = 'small text-truncate mt-1 ' + (hits.length ? 'text-muted' : 'text-warning');
            hint.textContent = !v ? '' : (hits.length ? hits.map(function (c) { return c.label; }).join(' · ') : 'No Product or Glass Sheet with this code');
            hint.title = hint.textContent;
        };
        oc.addEventListener('input', showHint); showHint();
        tr.querySelector('[name$="[sku]"]').addEventListener('input', checkSkus);
        pBody.appendChild(tr);
        $('productsEmpty').hidden = true;
        return tr;
    }
    // The supplier's code cannot repeat within the supplier: mark the repeated ones and block saving.
    function checkSkus() {
        var seen = {}, dup = false, inputs = pBody.querySelectorAll('[name$="[sku]"]');
        inputs.forEach(function (i) { var v = i.value.trim().toLowerCase(); if (v) seen[v] = (seen[v] || 0) + 1; });
        inputs.forEach(function (i) {
            var bad = (seen[i.value.trim().toLowerCase()] || 0) > 1;
            i.classList.toggle('is-invalid', bad);
            i.title = bad ? 'This supplier code is repeated' : '';
            dup = dup || bad;
        });
        $('productsDup').hidden = !dup;
        return dup;
    }
    pForm.addEventListener('submit', function (e) {
        if (checkSkus()) {
            e.preventDefault();
            GTConfirm.ask({ title: 'Repeated code', text: 'Two products of this supplier have the same supplier code. Codes cannot repeat.', confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle' });
        }
    });
    $('productsAdd').addEventListener('click', function () { addProduct().querySelector('input[name$="[name]"]').focus(); });
    document.querySelectorAll('[data-gt-products]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.dataset.id;
            pForm.action = BASE + '/' + id + '/products';
            pModalEl.querySelector('.modal-title').textContent = 'Products — ' + btn.dataset.name;
            pBody.textContent = '';
            $('productsEmpty').hidden = true;
            $('productsSave').disabled = true;
            pModal.show();
            fetch(BASE + '/' + id + '/products', { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (data) {
                    data.rows.forEach(addProduct);
                    checkSkus();
                    $('productsEmpty').hidden = data.rows.length > 0;
                    $('productsSave').disabled = false;
                })
                .catch(function () { $('productsSub').textContent = 'Could not load the products. Please try again.'; });
        });
    });

    // ---- Purchase order modal
    var oModalEl = $('gtPoModal'), oModal = bootstrap.Modal.getOrCreateInstance(oModalEl);
    var oForm = $('poForm'), oBody = $('poBody'), sel = $('po_supplier'), oIdx = 0;
    var NEW_SUB = $('poSub').textContent;
    function supplier() { var id = Number(sel.value); return CATALOG.find(function (s) { return s.id === id; }) || null; }
    function total() {
        var t = 0;
        oBody.querySelectorAll('tr').forEach(function (tr) {
            var line = (parseFloat(tr.querySelector('[name$="[quantity]"]').value) || 0) * (parseFloat(tr.querySelector('[name$="[price]"]').value) || 0);
            tr.querySelector('.po-line').textContent = money(line);
            t += line;
        });
        $('poTotal').textContent = money(t);
    }
    function addLine(it) {
        var s = supplier(); if (!s) return null;
        var i = oIdx++, tr = document.createElement('tr');
        var opts = '<option value="">Choose a product…</option>' + s.products.map(function (p) {
            return '<option value="' + p.id + '" data-price="' + p.price + '">' + esc(p.name + (p.sku ? ' · ' + p.sku : '') + (p.our_code ? ' → ' + p.our_code : '') + ' (' + (UNITS[p.unit] || p.unit) + ')') + '</option>';
        }).join('');
        tr.innerHTML =
            '<td><select class="form-select form-select-sm" name="items[' + i + '][product_id]" required>' + opts + '</select></td>' +
            '<td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm" name="items[' + i + '][quantity]" required value="' + (it ? it.quantity : 1) + '"></td>' +
            '<td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" name="items[' + i + '][price]" value="' + (it ? Number(it.price).toFixed(2) : '0.00') + '"></div></td>' +
            '<td class="text-end po-line">$0.00</td>' +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-light text-danger" title="Remove"><i class="bi bi-x-lg"></i></button></td>';
        var ps = tr.querySelector('select');
        if (it && it.product_id) {
            ps.value = it.product_id;
            if (ps.value === '') { // product no longer active: keep it as an option
                var op = document.createElement('option'); op.value = it.product_id; op.textContent = it.name + ' (inactive)'; ps.appendChild(op); ps.value = it.product_id;
            }
        }
        ps.addEventListener('change', function () {
            var o = ps.selectedOptions[0];
            if (o && o.dataset.price !== undefined) tr.querySelector('[name$="[price]"]').value = Number(o.dataset.price).toFixed(2);
            total();
        });
        tr.querySelectorAll('input').forEach(function (inp) { inp.addEventListener('input', total); });
        tr.querySelector('button').addEventListener('click', function () { tr.remove(); total(); });
        oBody.appendChild(tr);
        total();
        return tr;
    }
    function supplierChanged(keepLines) {
        var s = supplier();
        if (!keepLines) oBody.textContent = '';
        $('poSupplierEmail').innerHTML = s ? '<i class="bi bi-envelope me-1"></i>Will be emailed to ' + esc(s.email) : '';
        $('poAdd').disabled = !s || !s.products.length;
        $('poNoProducts').hidden = !s || s.products.length > 0;
        if (s && !keepLines && s.products.length) addLine();
        total();
    }
    sel.addEventListener('change', function () { supplierChanged(false); });
    $('poAdd').addEventListener('click', function () { var tr = addLine(); if (tr) tr.querySelector('select').focus(); });

    function renderFiles(files) {
        var ul = $('poFiles'); ul.textContent = '';
        (files || []).forEach(function (f) {
            var li = document.createElement('li');
            li.className = 'd-flex align-items-center gap-2 mb-1';
            li.innerHTML = '<i class="bi bi-file-earmark"></i><a class="gt-link text-truncate" target="_blank" href="' + esc(f.url) + '">' + esc(f.name) + '</a>' +
                '<span class="text-muted small">' + (f.size / 1024 < 1024 ? Math.ceil(f.size / 1024) + ' KB' : (f.size / 1048576).toFixed(1) + ' MB') + '</span>' +
                '<label class="ms-auto small text-danger text-nowrap"><input type="checkbox" class="form-check-input me-1" name="remove_files[]" value="' + f.id + '">Remove</label>';
            ul.appendChild(li);
        });
    }
    function openOrder(order, supplierId) {
        oForm.reset();
        oBody.textContent = '';
        renderFiles(order ? order.files : []);
        // Files are attached after the order exists (mostly when the supplier's documents arrive).
        $('poFilesCol').hidden = !order;
        oForm.action = BASE + '/orders' + (order ? '/' + order.id : '');
        oModalEl.querySelector('.modal-title').textContent = order ? 'Purchase order ' + order.po_number : 'New purchase order';
        $('poSub').textContent = order ? (order.status === 'received' ? 'Received. Saving changes does not change the Glass Sheets stock.' : 'Open, not received yet.') : NEW_SUB;
        if (order && !CATALOG.some(function (s) { return s.id === order.supplier_id; })) {
            // Supplier now inactive: still editable.
            var op = document.createElement('option'); op.value = order.supplier_id; op.textContent = '(inactive supplier)'; sel.appendChild(op);
        }
        sel.value = order ? order.supplier_id : (supplierId || (CATALOG.length === 1 ? CATALOG[0].id : ''));
        sel.disabled = false;
        $('poNotes').value = order ? order.notes : '';
        if (order) {
            supplierChanged(true);
            order.items.forEach(addLine);
        } else {
            supplierChanged(false);
        }
        oModal.show();
    }
    document.querySelectorAll('[data-po-new]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!CATALOG.length) return;
            openOrder(null, b.dataset.supplier ? Number(b.dataset.supplier) : null);
        });
    });
    document.querySelectorAll('[data-po-edit]').forEach(function (b) {
        b.addEventListener('click', function () {
            fetch(BASE + '/orders/' + b.dataset.poEdit, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (o) { openOrder(o); })
                .catch(function () { GTConfirm.ask({ title: 'Could not load', text: 'The purchase order could not be loaded. Please try again.', confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle' }); });
        });
    });
    oForm.querySelectorAll('[data-then]').forEach(function (b) {
        b.addEventListener('click', function () { oForm.querySelector('[name="then"]').value = b.dataset.then; });
    });
    oForm.addEventListener('submit', function (e) {
        if (!oBody.querySelector('tr')) { e.preventDefault(); GTConfirm.ask({ title: 'No products', text: 'Add at least one product to the order.', confirmLabel: 'OK', danger: false, icon: 'bi-box-seam' }); return; }
        var input = $('poFileInput'), max = <?= SupplierOrderModel::FILE_MAX_MB ?> * 1048576, big = Array.prototype.find.call(input.files, function (f) { return f.size > max; });
        if (big) { e.preventDefault(); GTConfirm.ask({ title: 'File too large', text: big.name + ' is larger than <?= SupplierOrderModel::FILE_MAX_MB ?> MB.', confirmLabel: 'OK', danger: false, icon: 'bi-paperclip' }); return; }
        oForm.querySelectorAll('[data-then]').forEach(function (b) { b.disabled = true; });
    });

    // ---- Mark as received
    var rModalEl = $('gtPoReceiveModal'), rModal = bootstrap.Modal.getOrCreateInstance(rModalEl), rForm = $('poReceiveForm');
    function qtyTxt(n) { return Number(n) % 1 === 0 ? String(Number(n)) : Number(n).toFixed(2); }
    document.querySelectorAll('[data-po-receive]').forEach(function (b) {
        b.addEventListener('click', function () {
            fetch(BASE + '/orders/' + b.dataset.poReceive + '/receive', { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (o) {
                    rForm.action = BASE + '/orders/' + o.id + '/receive';
                    rModalEl.querySelector('.modal-title').innerHTML = '<i class="bi bi-box-arrow-in-down me-1"></i>Mark ' + esc(o.po_number) + ' as received';
                    var tb = $('rcLines'); tb.textContent = '';
                    var matched = 0;
                    o.lines.forEach(function (l) {
                        var tr = document.createElement('tr'), cell, t = l.targets;
                        if (!t.length) {
                            cell = '<span class="text-muted small">' + (l.our_code || l.sku ? 'No Glass Sheet or Product with this code' : 'No code') + '</span>';
                        } else {
                            matched++;
                            var pick = t.length === 1
                                ? '<input type="hidden" name="add[' + l.id + ']" value="' + esc(t[0].key) + '" disabled data-rc-sheet>' + '<span class="small">' + esc(t[0].label) + ' <span class="text-muted">(stock ' + qtyTxt(t[0].stock) + ' → ' + qtyTxt(t[0].stock + t[0].add) + ')</span></span>'
                                : '<select class="form-select form-select-sm mt-1" name="add[' + l.id + ']" disabled data-rc-sheet>' + t.map(function (x) { return '<option value="' + esc(x.key) + '">' + esc(x.label) + ' (stock ' + qtyTxt(x.stock) + ', +' + qtyTxt(x.add) + ')</option>'; }).join('') + '</select>';
                            cell = '<label class="form-check mb-0"><input type="checkbox" class="form-check-input" data-rc-check checked> <span class="fw-semibold">Add ' + qtyTxt(t[0].add) + ' to stock</span></label>' + pick;
                        }
                        tr.innerHTML = '<td>' + esc(l.name) + '</td><td><code>' + esc(l.sku || '—') + '</code></td><td><code>' + esc(l.our_code || '—') + '</code></td><td class="text-end text-nowrap">' + qtyTxt(l.quantity) + ' ' + esc(l.unit) + '</td><td>' + cell + '</td>';
                        tb.appendChild(tr);
                        var chk = tr.querySelector('[data-rc-check]'), sel = tr.querySelector('[data-rc-sheet]');
                        if (chk) {
                            var sync = function () { sel.disabled = !chk.checked; };
                            chk.addEventListener('change', sync); sync();
                        }
                    });
                    $('rcHint').textContent = matched
                        ? 'Lines whose Our code (or, without one, supplier code) matches a Glass Sheet or Product code can add the ordered quantity to its stock (Glass Sheets add whole sheets). Untick the ones you do not want to add.'
                        : 'No line matches a Glass Sheet or Product code, so no stock will change. Set the Our code of the supplier product to the Product or Glass Sheet Code to add it automatically next time.';
                    rModal.show();
                })
                .catch(function () { GTConfirm.ask({ title: 'Could not load', text: 'The purchase order could not be loaded. Please try again.', confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle' }); });
        });
    });
    rForm.addEventListener('submit', function () { rForm.querySelector('[type="submit"]').disabled = true; });

    // ---- Files of an existing order
    var fModalEl = $('gtPoFilesModal'), fModal = bootstrap.Modal.getOrCreateInstance(fModalEl), fForm = $('poFilesForm');
    document.querySelectorAll('[data-po-files]').forEach(function (b) {
        b.addEventListener('click', function () {
            fetch(BASE + '/orders/' + b.dataset.poFiles, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (o) {
                    fForm.reset();
                    fForm.action = BASE + '/orders/' + o.id + '/files';
                    fModalEl.querySelector('.modal-title').innerHTML = '<i class="bi bi-paperclip me-1"></i>Files — ' + esc(o.po_number);
                    var ul = $('pfList'); ul.textContent = '';
                    o.files.forEach(function (f) {
                        var li = document.createElement('li');
                        li.className = 'd-flex align-items-center gap-2 mb-1';
                        li.innerHTML = '<i class="bi bi-file-earmark"></i><a class="gt-link text-truncate" target="_blank" href="' + esc(f.url) + '">' + esc(f.name) + '</a>' +
                            '<span class="text-muted small">' + (f.size / 1024 < 1024 ? Math.ceil(f.size / 1024) + ' KB' : (f.size / 1048576).toFixed(1) + ' MB') + '</span>' +
                            '<label class="ms-auto small text-danger text-nowrap"><input type="checkbox" class="form-check-input me-1" name="remove_files[]" value="' + f.id + '">Remove</label>';
                        ul.appendChild(li);
                    });
                    $('pfEmpty').hidden = o.files.length > 0;
                    fModal.show();
                })
                .catch(function () { GTConfirm.ask({ title: 'Could not load', text: 'The purchase order could not be loaded. Please try again.', confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle' }); });
        });
    });
    fForm.addEventListener('submit', function (e) {
        var input = $('pfInput'), max = <?= SupplierOrderModel::FILE_MAX_MB ?> * 1048576, big = Array.prototype.find.call(input.files, function (f) { return f.size > max; });
        if (big) { e.preventDefault(); GTConfirm.ask({ title: 'File too large', text: big.name + ' is larger than <?= SupplierOrderModel::FILE_MAX_MB ?> MB.', confirmLabel: 'OK', danger: false, icon: 'bi-paperclip' }); return; }
        if (!input.files.length && !fForm.querySelector('[name="remove_files[]"]:checked')) { e.preventDefault(); input.focus(); return; }
        fForm.querySelector('[type="submit"]').disabled = true;
    });

    // After "Save & email": open the email form for that order.
    <?php if ($mailOrder): ?>
    var mb = $('poMail<?= $mailOrder ?>');
    if (mb && !mb.disabled && window.GTMail) setTimeout(function () { GTMail.open(mb); }, 300);
    <?php endif ?>
});
</script>
<?= $this->endSection() ?>
