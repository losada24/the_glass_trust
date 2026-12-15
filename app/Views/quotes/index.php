<?php
use App\Models\QuoteModel;

$fmt = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
$noSheet ??= [];
$in = static fn ($n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') . '"';
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div data-gt-datatable>
    <div class="gt-toolbar">
        <div class="gt-search gt-dt-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Search quotes: PO, client, project, status…" autocomplete="off" spellcheck="false" aria-label="Search quotes">
            <kbd class="gt-kbd" title="Press / to search">/</kbd>
            <button type="button" class="gt-search-clear" aria-label="Clear search" hidden><i class="bi bi-x-lg"></i></button>
        </div>
        <label class="gt-dt-lengthbox">Show
            <select class="form-select form-select-sm gt-dt-length">
                <option value="10" selected>10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">All</option>
            </select>
        </label>
        <a href="<?= site_url('quotes/new') ?>" class="btn btn-gt ms-auto"><i class="bi bi-plus-lg me-1"></i>New quote</a>
    </div>

    <div class="gt-card p-0 table-responsive" style="max-width:none">
        <table class="table table-hover align-middle gt-dt-table">
            <thead class="table-light">
                <tr>
                    <th data-sort="text">PO</th>
                    <th data-sort="text">Client</th>
                    <th data-sort="text">Project</th>
                    <th data-sort="text">Date</th>
                    <th data-sort="text">Valid until</th>
                    <th data-sort="num" class="text-end">Items</th>
                    <th data-sort="num" class="text-end">Weight</th>
                    <th data-sort="num" class="text-end">Total</th>
                    <th data-sort="text">Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (! $quotes): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No quotes yet. Create the first one with “New quote”.</td></tr>
            <?php endif ?>
            <?php foreach ($quotes as $q):
                $expired  = $q['valid_until'] && $q['valid_until'] < date('Y-m-d') && in_array($q['status'], ['draft', 'sent'], true);
                $haystack = strtolower(implode(' ', [$q['po_number'], $q['client_name'], $q['client_company'], $q['project_name'], $q['job_address'], $q['walkin_phone'], $q['walkin_email'], $q['is_walkin'] ? 'walk-in walkin' : '',
                    QuoteModel::STATUSES[$q['status']] ?? $q['status'], $expired ? 'expired' : '', number_format((float) $q['total'], 2), isset($noSheet[$q['id']]) ? 'no sheet' : '']));
                // Items no Glass Sheet of their glass is big enough for.
                $bad = $noSheet[$q['id']] ?? [];
                $badTip = implode("\n", array_map(static fn ($b) => 'Item ' . $b['n'] . ($b['mark'] !== '' ? ' · ' . $b['mark'] : '') . ' · ' . $b['uid'] . ': ' . $in($b['width']) . ' × ' . $in($b['height'])
                    . ($b['no_sheets'] ? ' (glass has no sheets)' : ' (bigger than every sheet)'), $bad)); ?>
                <tr data-dt-row data-search="<?= esc($haystack, 'attr') ?>">
                    <td class="text-nowrap"><a href="<?= site_url("quotes/{$q['id']}/edit") ?>" class="gt-po"><?= esc($q['po_number']) ?></a><?= ! empty($q['super_rush']) ? ' <span class="badge text-bg-danger ms-1" title="Super Rush"><i class="bi bi-lightning-charge-fill"></i> Rush</span>' : '' ?><?php if ($bad): ?>
                        <a href="<?= site_url("quotes/{$q['id']}/edit") ?>" class="badge text-decoration-none ms-1" style="background:#e8590c" title="<?= esc("No Glass Sheet is big enough for:\n" . $badTip, 'attr') ?>"><i class="bi bi-exclamation-octagon-fill"></i> No sheet (<?= count($bad) ?>)</a>
                    <?php endif ?></td>
                    <td class="text-nowrap" data-sort="<?= esc(strtolower($q['client_name']), 'attr') ?>">
                        <span class="gt-client-name"><?= esc($q['client_name']) ?><?= $q['is_walkin'] ? ' <span class="badge text-bg-secondary ms-1">Walk-in</span>' : '' ?></span>
                        <?php if ($q['client_company'] !== ''): ?><span class="gt-client-company"><?= esc($q['client_company']) ?></span><?php endif ?>
                    </td>
                    <td><?= esc($q['project_name'] ?: '—') ?></td>
                    <td class="text-nowrap" data-sort="<?= esc($q['quote_date']) ?>"><?= $fmt($q['quote_date']) ?></td>
                    <td class="text-nowrap" data-sort="<?= esc((string) $q['valid_until']) ?>">
                        <?= $fmt($q['valid_until']) ?><?= $expired ? ' <span class="badge text-bg-secondary ms-1">Expired</span>' : '' ?>
                    </td>
                    <td class="text-end" data-sort="<?= (int) $q['item_count'] ?>"><?= (int) $q['item_count'] ?></td>
                    <td class="text-end text-nowrap" data-sort="<?= (float) $q['total_weight'] ?>"><?= number_format((float) $q['total_weight'], 2) ?> lb</td>
                    <td class="text-end fw-semibold text-nowrap" data-sort="<?= (float) $q['total'] ?>">$<?= number_format((float) $q['total'], 2) ?></td>
                    <td class="text-nowrap">
                        <span class="badge gt-st gt-st-<?= esc($q['status']) ?>"><?= esc(QuoteModel::STATUSES[$q['status']] ?? $q['status']) ?></span>
                        <?php if ($q['order_id']): ?>
                            <a href="<?= site_url('orders') ?>" class="badge gt-st gt-st-order text-decoration-none" title="This quote is an order"><i class="bi bi-box-seam me-1"></i><?= esc($q['order_number']) ?></a>
                        <?php elseif ($q['prod_requested_at']): ?>
                            <span class="badge gt-st gt-st-requested" title="Signed and sent to production on <?= esc(date('M j, Y g:i A', strtotime($q['prod_requested_at'])), 'attr') ?>"><i class="bi bi-send-check-fill me-1"></i>Production requested</span>
                        <?php elseif ($q['sign_status'] === 'signed'): ?>
                            <span class="badge gt-st gt-st-approved" title="Signed by <?= esc((string) $q['signer_name'], 'attr') ?>"><i class="bi bi-patch-check-fill me-1"></i>Signed</span>
                        <?php elseif ($q['sign_status'] === 'pending'): ?>
                            <span class="badge gt-st gt-st-sent" title="Waiting for the customer to sign"><i class="bi bi-hourglass-split me-1"></i>Awaiting signature</span>
                        <?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php $dealerLock = session('user_role') === 'dealer' && $q['prod_requested_at']; // sent to production: view only ?>
                        <?php if (! $q['order_id'] && ! $dealerLock): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary gt-btn-order" data-gt-order data-id="<?= $q['id'] ?>" data-po="<?= esc($q['po_number'], 'attr') ?>" title="Pass to order"><i class="bi bi-box-arrow-in-right"></i></button>
                        <?php endif ?>
                        <?php if (! $dealerLock): ?>
                        <?= gt_mail_button([
                            'action'  => site_url("quotes/{$q['id']}/email"),
                            'to'      => (string) $q['client_email'],
                            'title'   => 'Email quote ' . $q['po_number'],
                            'subject' => 'Quote ' . $q['po_number'] . ' from ' . gt_setting('app_name', 'Glass Trust'),
                            'message' => "Hello " . (trim(explode(' ', (string) $q['client_name'])[0]) ?: 'there') . ",\n\nPlease find your quote " . $q['po_number'] . " below. It is valid until " . ($q['valid_until'] ? date('F j, Y', strtotime($q['valid_until'])) : 'further notice') . ".\n\nPlease let us know if you have any questions.\n\nThank you,\n" . gt_setting('app_name', 'Glass Trust'),
                        ]) ?>
                        <?php endif ?>
                        <?php if (session('user_role') !== 'dealer'): ?>
                        <a href="<?= site_url("quotes/{$q['id']}/sheet-sizes") ?>" class="btn btn-sm btn-outline-secondary" title="Best sheet size for this quote"><i class="bi bi-aspect-ratio"></i></a>
                        <?php endif ?>
                        <a href="<?= site_url("quotes/{$q['id']}/print") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print quote"><i class="bi bi-printer"></i></a>
                        <a href="<?= site_url("quotes/{$q['id']}/edit") ?>" class="btn btn-sm btn-outline-secondary" title="<?= $dealerLock ? 'View' : 'Edit' ?>"><i class="bi bi-<?= $dealerLock ? 'eye' : 'pencil' ?>"></i></a>
                        <?php if (! $dealerLock): ?>
                        <form method="post" action="<?= site_url("quotes/{$q['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete quote?" data-confirm="<?= esc('Delete quote ' . $q['po_number'] . ' and all of its items? This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
                <tr data-dt-nomatch hidden><td colspan="10" class="text-center text-muted py-5"><i class="bi bi-search d-block fs-3 mb-2 text-info"></i>No quotes match your search.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="gt-dt-footer">
        <div class="gt-dt-info text-muted"></div>
        <div class="gt-dt-pager"></div>
    </div>
</div>


<?= view('quotes/_order_wizard') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/signature-pad.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/signature-pad.js') ?>"></script>
<script src="<?= base_url('assets/js/order-wizard.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/order-wizard.js') ?>"></script>
<script src="<?= base_url('assets/js/datatable.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/datatable.js') ?>"></script>
<?= $this->endSection() ?>
