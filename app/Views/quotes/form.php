<?php
use App\Models\QuoteModel;

$editing  = $quote !== null;
// Opened from Orders: items and customer are locked, notes / delivery / extra charge stay editable.
$orderMode    = isset($orderEdit);
$canSaveOrder = $orderMode && $orderEdit;
$hasInput = old('po_number') !== null;
$val = static function (string $k, $default = '') use ($quote, $hasInput) {
    if ($hasInput) {
        return (string) old($k, (string) $default, false);
    }

    return (string) ($quote[$k] ?? $default);
};

// Item rows: posted values after a failed save, saved items when editing, one empty row for a new quote.
$oldItems = $hasInput ? old('items', null, false) : null;
if (is_array($oldItems)) {
    $rows = array_map(static fn ($r) => [
        'mark' => $r['mark'] ?? '', 'reference' => $r['reference'] ?? '', 'glass_id' => $r['glass_id'] ?? '', 'width' => $r['width'] ?? '', 'height' => $r['height'] ?? '',
        'quantity' => $r['quantity'] ?? 1, 'price' => $r['price'] ?? '', 'uid' => $r['uid'] ?? '', 'back_order' => ! empty($r['back_order']) ? 1 : 0,
    ], array_values($oldItems));
    $dirty = true;
} elseif ($editing) {
    $rows = array_map(static fn ($r) => [
        'mark' => $r['mark'], 'reference' => (string) ($r['reference'] ?? ''), 'glass_id' => (int) $r['glass_id'], 'width' => (float) $r['width'], 'height' => (float) $r['height'],
        'quantity' => (int) $r['quantity'], 'price' => (float) $r['price_sqft'], 'uid' => (string) $r['uid'], 'back_order' => (int) ($r['back_order'] ?? 0),
        'status' => (string) ($r['status'] ?? '') ?: 'ordered',
        // Orders: pieces cut in Factory Point and the rack of each piece.
        'cut' => (int) ($r['cut_qty'] ?? 0), 'racks' => array_values(($lineRacks ?? [])[(int) ($r['id'] ?? 0)] ?? []),
    ], $items);
    $dirty = true;
} else {
    $rows  = [['mark' => '', 'reference' => '', 'glass_id' => '', 'width' => '', 'height' => '', 'quantity' => 1, 'price' => '']];
    $dirty = false;
}

$glassJs = array_map(static fn ($g) => [
    'id' => (int) $g['id'], 'label' => \App\Models\GlassModel::label($g),
    'desc' => $g['description'], 'base' => (float) $g['price_sqft'], 'rush' => (float) ($g['price_super_rush_sqft'] ?? 0), 'active' => (int) $g['is_active'],
    'thick' => \App\Models\GlassModel::THICKNESS_IN[$g['thickness']] ?? 0,
    // Active Glass Sheet sizes [[w, h], ...]; left out when the page does not check sheets.
] + (isset($sheetSizes) ? ['sheets' => $sheetSizes[(int) $g['id']] ?? []] : []), $glassList);

// Dealers quote only for their own client, at its prices: no customer picker, discount or charges of their own.
$isDealer   = session('user_role') === 'dealer';
$dealerForm = $isDealer && ! $orderMode && ! $order;
// A dealer's quote sent to production is locked like an order: only the project, job site and notes are saved.
$requestLock = ! empty($requestLock) && ! $order;
$walkinMode = ! $isDealer && ($hasInput ? ((string) old('customer_type', 'client', false) === 'walkin') : ($editing && empty($quote['client_id'])));
$taxDefault = $hasInput ? (float) old('tax_percent', 0, false) : ($editing ? (float) $quote['tax_percent'] : $defaultTax);
$termsDefault = $editing || $hasInput ? $val('terms') : QuoteModel::DEFAULT_TERMS;
// Files attached when the quote was passed to order: listed on the quote and on its order, with download.
$quoteFiles = $editing ? (new \App\Models\QuoteFileModel())->forQuote((int) $quote['id'], $orderMode ? 'orders' : 'quotes') : [];
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<form method="post" id="quoteForm" class="gt-quote" autocomplete="off" novalidate
      action="<?= site_url($orderMode ? "orders/{$order['id']}" : ($editing ? "quotes/{$quote['id']}" : 'quotes')) ?>"
      data-glass="<?= esc(json_encode($glassJs), 'attr') ?>"
      data-lbfactor="<?= \App\Models\GlassModel::LB_PER_SQFT_PER_INCH ?>"
      data-limits="<?= esc(json_encode($limits), 'attr') ?>"
      data-prices-url="<?= site_url('clients') ?>"
      data-check-url="<?= site_url('quotes/check-po') ?>"
      data-quote-id="<?= $editing ? (int) $quote['id'] : '' ?>"
      data-item-statuses="<?= $orderMode ? esc(json_encode(\App\Models\QuoteItemModel::STATUSES), 'attr') : '' ?>"
      data-locked="<?= $orderMode ? ($canSaveOrder ? 'order' : '1') : ($order ? '1' : ($requestLock ? 'order' : '')) ?>"
      data-rows="<?= esc(json_encode($rows), 'attr') ?>"
      data-dealer="<?= $dealerForm ? '1' : '' ?>"
      data-price-edit="<?= session('user_role') === 'admin' ? '1' : '' ?>"
      data-bo="<?= in_array(session('user_role'), ['admin', 'user'], true) ? '1' : '' ?>"
      data-rows-dirty="<?= $dirty ? '1' : '0' ?>">
    <?= csrf_field() ?>

    <div class="gt-qwarn gt-qerrors" id="qErrors" role="alert" hidden></div>
    <!-- Pieces that no Glass Sheet of their glass is big enough for (filled by quote-form.js). -->
    <div class="gt-qsheetwarn" id="qSheetWarn" role="alert" hidden></div>

    <div class="gt-quote-top">
        <!-- Details -->
        <section class="gt-card gt-qcard">
            <h2 class="gt-qtitle"><i class="bi bi-file-earmark-text"></i>Quote details</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="po_number">PO number</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-hash"></i></span>
                        <input class="form-control gt-po-locked" id="po_number" name="po_number" readonly tabindex="-1"
                               value="<?= esc($editing ? $quote['po_number'] : $nextPo) ?>" spellcheck="false">
                        <span class="input-group-text" title="Generated automatically, it cannot be changed"><i class="bi bi-lock"></i></span>
                    </div>
                    <div class="gt-po-hint"><?= $editing ? 'Fixed PO.' : 'Assigned when the quote is saved.' ?></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="quote_date">Quote date</label>
                    <input type="date" class="form-control" id="quote_date" name="quote_date" required <?= $isDealer ? 'disabled' : '' ?> value="<?= esc($val('quote_date', date('Y-m-d'))) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="valid_until">Valid until</label>
                    <input type="date" class="form-control" id="valid_until" name="valid_until" <?= $isDealer ? 'disabled' : '' ?> value="<?= esc($val('valid_until', date('Y-m-d', strtotime('+30 days')))) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" <?= $isDealer ? 'disabled' : '' ?>>
                        <?php foreach (QuoteModel::STATUSES as $k => $label): ?>
                            <option value="<?= $k ?>" <?= $val('status', 'draft') === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach ?>
                    </select>
                </div>

                <!-- Customer: existing client or walk-in -->
                <div class="col-12">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="form-label mb-0">Customer</span>
                        <div class="gt-seg" <?= $isDealer ? 'hidden' : '' ?> role="radiogroup" aria-label="Customer type">
                            <label><input type="radio" name="customer_type" value="client" <?= $walkinMode ? '' : 'checked' ?>><span><i class="bi bi-person-check"></i>Existing client</span></label>
                            <label><input type="radio" name="customer_type" value="walkin" <?= $walkinMode ? 'checked' : '' ?>><span><i class="bi bi-person-walking"></i>Walk-in</span></label>
                        </div>
                    </div>

                    <div id="paneClient" <?= $walkinMode ? 'hidden' : '' ?>>
                        <select class="form-select" id="client_id" name="client_id" <?= $walkinMode ? 'disabled' : 'required' ?> <?= $isDealer ? 'hidden' : '' ?>>
                            <option value="" disabled <?= $val('client_id') === '' ? 'selected' : '' ?>>Select a client…</option>
                            <?php foreach ($clients as $c):
                                $addr = trim(implode(', ', array_filter([$c['address'], $c['city'], trim(($c['state'] ?? '') . ' ' . ($c['zip'] ?? ''))]))); ?>
                                <option value="<?= $c['id'] ?>" <?= $isDealer || $val('client_id') === (string) $c['id'] ? 'selected' : '' ?>
                                        data-exempt="<?= (int) $c['tax_exempt'] ?>" data-address="<?= esc($addr, 'attr') ?>"
                                        data-terms="<?= esc($c['payment_terms'], 'attr') ?>" data-email="<?= esc((string) $c['email'], 'attr') ?>"
                                        data-name="<?= esc($c['name'], 'attr') ?>" data-company="<?= esc((string) $c['company'], 'attr') ?>"
                                        data-phone="<?= esc((string) $c['phone'], 'attr') ?>" data-taxid="<?= esc((string) ($c['tax_id'] ?? ''), 'attr') ?>">
                                    <?= esc($c['name']) ?><?= $c['company'] !== '' ? ' — ' . esc($c['company']) : '' ?><?= (int) $c['is_active'] ? '' : ' (inactive)' ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                        <!-- The selected client's details, read only (they are edited in Clients). -->
                        <div class="gt-walkin gt-client-info mt-2" id="clientInfo" hidden>
                            <div class="row g-2">
                                <div class="col-md-6"><input class="form-control" id="ci_name" readonly tabindex="-1" placeholder="Customer name" aria-label="Customer name"></div>
                                <div class="col-md-6"><input class="form-control" id="ci_company" readonly tabindex="-1" placeholder="Company" aria-label="Company"></div>
                                <div class="col-md-6"><input class="form-control" id="ci_phone" readonly tabindex="-1" placeholder="Phone" aria-label="Phone"></div>
                                <div class="col-md-6"><?php if (session('user_role') === 'admin' && ! $orderMode && ! $order): // admins change the client's email here (it updates Clients too) ?><input type="email" class="form-control" id="ci_email" name="client_email" maxlength="190" placeholder="Email" aria-label="Email" title="Changing it also updates the client's email in Clients"><?php else: ?><input class="form-control" id="ci_email" readonly tabindex="-1" placeholder="Email" aria-label="Email"><?php endif ?></div>
                                <div class="col-12"><input class="form-control" id="ci_address" readonly tabindex="-1" placeholder="Address" aria-label="Address"></div>
                            </div>
                            <div class="d-flex flex-wrap gap-3 mt-2 small text-muted">
                                <span id="ci_terms"></span>
                                <span id="ci_exempt" hidden><i class="bi bi-shield-check me-1"></i>Tax exempt<span id="ci_taxid"></span></span>
                            </div>
                        </div>
                        <?php if (! $clients): ?><div class="form-text text-danger"><?= $isDealer ? 'Your user is not linked to a client yet. Ask an admin to link it in Users.' : 'No clients yet — use “Walk-in” or create one in Clients.' ?></div><?php endif ?>
                    </div>

                    <div id="paneWalkin" <?= $walkinMode ? '' : 'hidden' ?>>
                        <div class="gt-walkin">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <input class="form-control" id="walkin_name" name="walkin_name" maxlength="120" placeholder="Customer name *" aria-label="Customer name"
                                           value="<?= esc($val('walkin_name')) ?>" <?= $walkinMode ? 'required' : 'disabled' ?>>
                                </div>
                                <div class="col-md-6">
                                    <input class="form-control" id="walkin_company" name="walkin_company" maxlength="120" placeholder="Company (optional)" aria-label="Company"
                                           value="<?= esc($val('walkin_company')) ?>" <?= $walkinMode ? '' : 'disabled' ?>>
                                </div>
                                <div class="col-md-6">
                                    <input type="tel" class="form-control" id="walkin_phone" name="walkin_phone" maxlength="40" placeholder="Phone" aria-label="Phone"
                                           value="<?= esc($val('walkin_phone')) ?>" <?= $walkinMode ? '' : 'disabled' ?>>
                                </div>
                                <div class="col-md-6">
                                    <input type="email" class="form-control" id="walkin_email" name="walkin_email" maxlength="190" placeholder="Email" aria-label="Email"
                                           value="<?= esc($val('walkin_email')) ?>" <?= $walkinMode ? '' : 'disabled' ?>>
                                </div>
                                <div class="col-12">
                                    <input class="form-control" id="walkin_address" name="walkin_address" maxlength="255" placeholder="Address" aria-label="Address"
                                           value="<?= esc($val('walkin_address')) ?>" <?= $walkinMode ? '' : 'disabled' ?>>
                                </div>
                            </div>
                            <div class="row g-2 align-items-center mt-1">
                                <div class="col-md-5">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="walkin_tax_exempt" name="walkin_tax_exempt" value="1"
                                               <?= ($hasInput ? (bool) old('walkin_tax_exempt') : (int) ($quote['walkin_tax_exempt'] ?? 0) === 1) ? 'checked' : '' ?> <?= $walkinMode ? '' : 'disabled' ?>>
                                        <label class="form-check-label" for="walkin_tax_exempt"><i class="bi bi-shield-check me-1"></i>Tax exempt</label>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <input class="form-control" id="walkin_tax_id" name="walkin_tax_id" maxlength="40" placeholder="Tax ID / resale certificate (optional)" aria-label="Tax ID"
                                           value="<?= esc($val('walkin_tax_id')) ?>" disabled>
                                </div>
                            </div>
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" id="save_client" name="save_client" value="1" <?= $hasInput && old('save_client') ? 'checked' : '' ?> <?= $walkinMode ? '' : 'disabled' ?>>
                                <label class="form-check-label" for="save_client">Also save as a client <span class="text-muted">(creates their price list)</span></label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-5">
                    <label class="form-label" for="project_name">Project / job name</label>
                    <input class="form-control" id="project_name" name="project_name" maxlength="150" value="<?= esc($val('project_name')) ?>" placeholder="Optional">
                </div>
                <div class="col-md-7">
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="form-label" for="job_address">Job site address</label>
                        <button type="button" class="btn btn-link btn-sm p-0 gt-reset" id="useClientAddress"><i class="bi bi-person-lines-fill me-1"></i>Use customer address</button>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                        <input class="form-control" id="job_address" name="job_address" maxlength="255" value="<?= esc($val('job_address')) ?>" placeholder="Optional">
                    </div>
                </div>
            </div>
        </section>

        <!-- Terms & notes -->
        <section class="gt-card gt-qcard gt-qnotes">
            <h2 class="gt-qtitle"><i class="bi bi-chat-left-text"></i>Terms &amp; notes</h2>
            <div class="mb-3">
                <label class="form-label" for="terms">Terms (shown to the client)</label>
                <textarea class="form-control" id="terms" name="terms" rows="5" maxlength="2000" <?= $isDealer ? 'disabled' : '' ?>><?= esc($termsDefault) ?></textarea>
            </div>
            <div>
                <label class="form-label" for="notes">Internal notes</label>
                <textarea class="form-control" id="notes" name="notes" rows="4" maxlength="2000" placeholder="Only visible to your team"><?= esc($val('notes')) ?></textarea>
            </div>
        </section>

        <!-- Summary -->
        <aside class="gt-quote-side">
            <div class="gt-card gt-qsummary">
                <h2 class="gt-qtitle"><i class="bi bi-receipt"></i>Summary</h2>
                <div class="gt-sum-client" id="sumClient">No client selected</div>
                <div class="form-check form-switch gt-sum-rush mt-2 mb-1">
                    <input class="form-check-input" type="checkbox" role="switch" id="super_rush" name="super_rush" value="1"
                           <?= ($hasInput ? (bool) old('super_rush') : (int) ($quote['super_rush'] ?? 0) === 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="super_rush"><i class="bi bi-lightning-charge-fill text-danger me-1"></i><strong>Super Rush</strong></label>
                </div>
                <?php if (in_array(session('user_role'), ['admin', 'user'], true)): // production time of this quote / order: empty = Settings → Lead times ?>
                <div class="gt-sum-days mb-2">
                    <label class="form-label small mb-1" for="production_days"><i class="bi bi-hourglass-split me-1"></i>Production time</label>
                    <div class="input-group input-group-sm">
                        <input type="number" min="1" max="365" step="1" class="form-control" id="production_days" name="production_days" data-keep="1"
                               value="<?= esc((string) $val('production_days')) ?>" placeholder="Default">
                        <span class="input-group-text">days</span>
                    </div>
                    <div class="form-text mt-1">Empty = default: <?= esc(\App\Libraries\LeadTimes::label('lead_regular')) ?>, Super Rush <?= esc(\App\Libraries\LeadTimes::label('lead_rush')) ?>. Counted from the day it becomes an order.</div>
                </div>
                <?php endif ?>
                <dl class="gt-sum">
                    <dt>Items</dt><dd id="sumItems">0</dd>
                    <dt>Total area</dt><dd id="sumArea">0.00 sq ft</dd>
                    <dt>Total weight</dt><dd id="sumWeight">0 lb</dd>
                    <dt>Subtotal</dt><dd id="sumSubtotal">$0.00</dd>
                    <?php if ($isDealer): ?>
                    <input type="hidden" id="discount_percent" name="discount_percent" value="<?= esc($val('discount_percent', '0')) ?>"><span id="sumDiscount" hidden></span>
                    <?php else: ?>
                    <dt>Discount</dt>
                    <dd class="gt-sum-input">
                        <div class="input-group input-group-sm"><input type="number" step="0.01" min="0" max="100" class="form-control" id="discount_percent" name="discount_percent" value="<?= esc($val('discount_percent', '0')) ?>"><span class="input-group-text">%</span></div>
                        <span id="sumDiscount">−$0.00</span>
                    </dd>
                    <?php endif ?>
                    <dt>Sales tax</dt>
                    <dd class="gt-sum-input">
                        <div class="input-group input-group-sm"><input type="number" step="0.01" min="0" max="100" class="form-control" id="tax_percent" name="tax_percent" <?= $isDealer ? 'disabled' : '' ?> value="<?= esc((string) $taxDefault) ?>"><span class="input-group-text">%</span></div>
                        <span id="sumTax">$0.00</span>
                    </dd>
                    <dt>Delivery</dt>
                    <dd class="gt-sum-input gt-sum-money">
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" id="delivery_price" name="delivery_price" <?= $isDealer ? 'disabled' : '' ?> value="<?= esc($val('delivery_price', '0')) ?>"></div>
                    </dd>
                    <dt>Extra charge</dt>
                    <dd class="gt-sum-input gt-sum-money">
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" id="extra_amount" name="extra_amount" <?= $isDealer ? 'disabled' : '' ?> value="<?= esc($val('extra_amount', '0')) ?>"></div>
                    </dd>
                    <dd class="gt-sum-wide"><input class="form-control form-control-sm" id="extra_label" name="extra_label" <?= $isDealer ? 'disabled' : '' ?> maxlength="60" placeholder="What is it for? e.g. Installation, rush fee" value="<?= esc($val('extra_label')) ?>"></dd>
                </dl>
                <div class="gt-sum-note">Delivery and the extra charge are added after tax.</div>
                <div class="gt-sum-exempt" id="sumExempt" hidden><i class="bi bi-shield-check"></i>Tax exempt — no tax is charged.</div>
                <div class="gt-sum-total"><span>Total</span><strong id="sumTotal">$0.00</strong></div>
                <?php if ($orderMode): ?>
                    <div class="gt-sum-order"><i class="bi bi-box-seam"></i><div><strong>Order <?= esc($order['order_number']) ?></strong><span><?= $canSaveOrder ? ($isDealer ? 'Items and customer are locked. You can change the project, job site and notes.' : 'Items and customer are locked. You can change the project, job site, notes, delivery and extra charge.') : 'This order is read only.' ?></span></div></div>
                    <?php if ($canSaveOrder): ?><button type="submit" class="btn btn-gt w-100 mt-2"><i class="bi bi-check-lg me-1"></i>Save changes</button><?php endif ?>
                <?php elseif ($requestLock): ?>
                    <div class="gt-sum-order"><i class="bi bi-send-check-fill"></i><div><strong>Sent to production</strong><span>Items and customer are locked. You can change the project, job site and notes.</span></div></div>
                    <button type="submit" class="btn btn-gt w-100 mt-2"><i class="bi bi-check-lg me-1"></i>Save changes</button>
                <?php elseif (! $order): ?>
                    <button type="submit" class="btn btn-gt w-100 mt-3"><i class="bi bi-check-lg me-1"></i><?= $editing ? 'Save changes' : 'Create quote' ?></button>
                <?php else: ?>
                    <div class="gt-sum-order"><i class="bi bi-box-seam"></i><div><strong>This quote is order <?= esc($order['order_number']) ?></strong><span>It is locked: it can no longer be edited.</span></div></div>
                    <a href="<?= site_url("orders/{$order['id']}") ?>" class="btn btn-gt w-100 mt-2">Open order</a>
                <?php endif ?>
                <?php if ($editing && ! $order && ! $requestLock): ?>
                    <button type="button" class="btn btn-light w-100 mt-2 gt-btn-pass" id="passToOrder" data-gt-order data-id="<?= (int) $quote['id'] ?>" data-po="<?= esc($quote['po_number'], 'attr') ?>"><i class="bi bi-box-arrow-in-right me-1"></i>Pass to order</button>
                <?php endif ?>

                <!-- Secondary actions, two per row so they take less room. -->
                <div class="gt-actions">
                    <?php if ($orderMode && ! $isDealer): ?>
                        <a href="<?= site_url("quotes/{$quote['id']}/cutlist") ?>" target="_blank" rel="noopener" class="btn btn-light"><i class="bi bi-scissors me-1"></i>Cut list</a>
                        <a href="<?= site_url("orders/{$order['id']}/delivery") ?>" target="_blank" rel="noopener" class="btn btn-light"><i class="bi bi-truck me-1"></i>Delivery</a>
                    <?php endif ?>
                    <?php if ($editing && ! $isDealer): // best sheet size for the lines of this quote / order ?>
                        <a href="<?= site_url($orderMode ? "orders/{$order['id']}/sheet-sizes" : "quotes/{$quote['id']}/sheet-sizes") ?>" target="_blank" rel="noopener" class="btn btn-light"><i class="bi bi-aspect-ratio me-1"></i>Best sheet size</a>
                    <?php endif ?>
                    <?php if ($editing): ?>
                        <a href="<?= site_url("quotes/{$quote['id']}/print") ?>" target="_blank" rel="noopener" class="btn btn-light" id="printQuote"><i class="bi bi-printer me-1"></i>Print quote</a>
                        <?php if (! (($orderMode || $requestLock) && $isDealer)): // a dealer only looks at an order or a quote sent to production ?>
                        <?= gt_mail_button([
                            'id'      => 'mailQuote',
                            'action'  => site_url("quotes/{$quote['id']}/email"),
                            'title'   => 'Email quote ' . $quote['po_number'],
                            'subject' => 'Quote ' . $quote['po_number'] . ' from ' . gt_setting('app_name', 'Glass Trust'),
                            'message' => "Hello,\n\nPlease find your quote " . $quote['po_number'] . " below. It is valid until " . ($quote['valid_until'] ? date('F j, Y', strtotime($quote['valid_until'])) : 'further notice') . ".\n\nPlease let us know if you have any questions.\n\nThank you,\n" . gt_setting('app_name', 'Glass Trust'),
                        ], 'btn btn-light', 'Email quote') ?>
                        <?php endif ?>
                    <?php endif ?>
                    <?php if ($orderMode && in_array(session('user_role'), ['admin', 'user'], true)): ?>
                        <button type="button" data-bs-toggle="modal" data-bs-target="#toQuoteModal" class="btn btn-light"><i class="bi bi-arrow-counterclockwise me-1"></i>To quote</button>
                    <?php endif ?>
                    <a href="<?= site_url($orderMode ? 'orders' : 'quotes') ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i><?= $orderMode ? 'Orders' : 'Cancel' ?></a>
                </div>
            </div>
        </aside>
    </div>

    <div class="gt-quote-main">
            <?php if ($orderMode): ?>
            <!-- Racks holding this order's glass -->
            <section class="gt-card gt-qcard gt-order-rackcard">
                <h2 class="gt-qtitle mb-2"><i class="bi bi-bookshelf"></i>Racks</h2>
                <?php if (empty($orderRacks)): ?>
                    <p class="text-muted small mb-0">No glass of this order is in a rack yet. Pieces show up here when they are put in a rack in Factory Point.</p>
                <?php else: ?>
                    <div class="gt-order-rackgrid">
                    <?php foreach ($orderRacks as $rk): ?>
                        <div class="gt-order-rack">
                            <div class="hd"><b><?= esc($rk['code']) ?></b><?= $rk['name'] !== '' ? '<span>' . esc($rk['name']) . '</span>' : '' ?><em><?= (int) $rk['pieces'] ?> pc<?= (int) $rk['pieces'] === 1 ? '' : 's' ?></em></div>
                            <div class="codes"><?php foreach ($rk['uids'] as $uid => $n): ?><span><?= esc($uid) ?><?= $n > 1 ? ' ×' . (int) $n : '' ?></span><?php endforeach ?></div>
                        </div>
                    <?php endforeach ?>
                    </div>
                <?php endif ?>
            </section>
            <?php endif ?>
            <?php if ($quoteFiles): ?>
            <!-- Attachments (added in "Pass to order") -->
            <section class="gt-card gt-qcard gt-qfiles">
                <h2 class="gt-qtitle"><i class="bi bi-paperclip"></i>Attachments <span class="badge text-bg-light ms-1"><?= count($quoteFiles) ?></span></h2>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($quoteFiles as $qf): ?>
                    <li class="d-flex align-items-center gap-2 py-2 border-top">
                        <i class="bi bi-file-earmark text-muted"></i>
                        <a href="<?= esc($qf['url'], 'attr') ?>" class="text-truncate flex-grow-1" style="min-width:0" title="Download"><?= esc($qf['name']) ?></a>
                        <small class="text-muted text-nowrap"><?= esc(\App\Models\QuoteFileModel::size($qf['size'])) ?></small>
                        <a href="<?= esc($qf['url'], 'attr') ?>" class="btn btn-sm btn-light" title="Download <?= esc($qf['name'], 'attr') ?>"><i class="bi bi-download"></i></a>
                    </li>
                    <?php endforeach ?>
                </ul>
                <div class="text-muted small mt-2">Added by <?= esc(implode(', ', array_unique(array_filter(array_column($quoteFiles, 'by')))) ?: '—') ?> · <?= esc(end($quoteFiles)['at']) ?></div>
            </section>
            <?php endif ?>
            <!-- Items -->
            <section class="gt-card gt-qcard">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="gt-qtitle mb-0"><i class="bi bi-layers"></i>Items</h2>
                    <button type="button" class="btn btn-light" id="addItem"><i class="bi bi-plus-lg me-1"></i>Add item</button>
                </div>
                <div class="gt-qwarn" id="qWarn" hidden></div>
                <div class="table-responsive">
                    <table class="table align-middle gt-qtable<?= $orderMode ? ' gt-qtable-order' : '' ?>">
                        <thead>
                            <tr>
                                <th style="width:112px">Mark / ID</th><th style="min-width:230px">Glass</th><th style="width:150px">Reference</th><th style="width:124px">Width</th><th style="width:124px">Height</th>
                                <th style="width:84px">Qty</th><th style="width:124px">Price / sq ft</th><th class="text-end" style="width:76px">Sq ft</th><th class="text-end" style="width:96px">Weight</th>
                                <th class="text-end" style="width:104px">Total</th><?php if ($orderMode): ?><th style="width:150px">Status</th><?php endif ?><th style="width:36px"></th>
                            </tr>
                        </thead>
                        <tbody id="qItems"></tbody>
                    </table>
                </div>
                <div class="gt-qempty" id="qEmpty" hidden><i class="bi bi-layers"></i>No items yet — add the first piece.</div>
            </section>


    </div>
</form>

<?php if ($orderMode): ?>
<!-- Return to quote: asks for the admin code from Settings (verified on the server). -->
<div class="modal fade gt-form-modal" id="toQuoteModal" tabindex="-1" aria-hidden="true" data-open="<?= session('code_error') ? '1' : '' ?>">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" id="toQuoteForm" action="<?= site_url("orders/{$order['id']}/to-quote") ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title">Return this order to quotes?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Order <?= esc($order['order_number']) ?> will be removed and quote <?= esc($quote['po_number']) ?> goes back to Quotes, where it can be edited and passed to order again.</p>
                <?php $cutGlass = \App\Controllers\Orders::cutGlass((int) $quote['id']); // glass already cut: the order cannot go back ?>
                <?php if ($codeError = session('code_error')): ?>
                    <div class="alert alert-danger py-2"><?= esc($codeError) ?></div>
                <?php elseif ($cutGlass): ?>
                    <div class="alert alert-danger py-2">This order cannot return to quotes: it has glass already cut (<?= esc(implode(', ', $cutGlass)) ?>).</div>
                <?php endif ?>
                <?php if (! $cutGlass): ?>
                <p class="text-muted small">Its glass leaves the boxes it is in, in Process Orders.</p>
                <label class="form-label" for="to_quote_code">Admin code</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                    <input type="password" class="form-control" id="to_quote_code" name="admin_code" maxlength="60" required autocomplete="off">
                </div>
                <?php endif ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <?php if (! $cutGlass): ?>
                <button class="btn btn-gt"><i class="bi bi-arrow-counterclockwise me-1"></i>Return to quote</button>
                <?php endif ?>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var m = document.getElementById('toQuoteModal');
    m.addEventListener('shown.bs.modal', function () { var c = document.getElementById('to_quote_code'); if (c) c.focus(); });
    if (m.dataset.open === '1') bootstrap.Modal.getOrCreateInstance(m).show();
});
</script>
<?php endif ?>

<style>
.gt-qsheetwarn { display: flex; gap: .75rem; align-items: flex-start; margin-bottom: 1rem; padding: .85rem 1rem; border-radius: .6rem;
    background: #fff4e5; border: 1px solid #f5b25c; border-left: 4px solid #e8590c; color: #7a3300; font-size: .9rem; }
.gt-qsheetwarn > i { font-size: 1.25rem; color: #e8590c; line-height: 1.2; }
.gt-qsheetwarn strong { display: block; margin-bottom: .2rem; }
.gt-qrow.is-nosheet > td { background: #fff4e5; }
.gt-qrow.is-nosheet input[data-f="width"], .gt-qrow.is-nosheet input[data-f="height"] { border-color: #e8590c; }
.gt-nosheet { display: inline-flex; align-items: center; gap: .25rem; margin-top: .25rem; padding: .1rem .45rem; border-radius: .35rem;
    background: #e8590c; color: #fff; font-size: .72rem; font-weight: 600; white-space: nowrap; cursor: help; }
.gt-qbo { display: inline-flex; align-items: center; gap: .3rem; margin-top: .25rem; font-size: .72rem; font-weight: 700; color: #1d4ed8; cursor: pointer; white-space: nowrap; }
.gt-qbo .form-check-input { margin: 0; }
[data-bs-theme="dark"] .gt-qbo { color: #93c5fd; }
[data-bs-theme="dark"] .gt-qsheetwarn { background: #3a2410; border-color: #a85a14; color: #ffd8a8; }
[data-bs-theme="dark"] .gt-qrow.is-nosheet > td { background: #3a2410; }
</style>

<template id="qRowTpl">
    <tr class="gt-qrow">
        <td><input class="form-control form-control-sm" data-f="mark" maxlength="60" placeholder="W-1"><input type="hidden" data-f="uid"><div class="gt-uid" data-uid-label></div><label class="gt-qbo" title="B/O: shown in blue in Factory Point"><input type="checkbox" class="form-check-input" data-f="back_order" value="1"> B/O</label></td>
        <td><select class="form-select form-select-sm" data-f="glass_id"></select><div class="gt-qrow-desc" data-desc></div><span class="gt-nosheet" data-nosheet hidden><i class="bi bi-exclamation-triangle-fill"></i>No sheet fits</span></td>
        <td><input class="form-control form-control-sm" data-f="reference" maxlength="180"></td>
        <td><input type="number" step="0.001" min="0.001" class="form-control form-control-sm" data-f="width" placeholder="in"></td>
        <td><input type="number" step="0.001" min="0.001" class="form-control form-control-sm" data-f="height" placeholder="in"></td>
        <td><input type="number" step="1" min="1" class="form-control form-control-sm" data-f="quantity" value="1"></td>
        <td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" data-f="price"></div></td>
        <td class="text-end gt-qarea" data-area>—</td>
        <td class="text-end gt-qweight" data-weight>—</td>
        <td class="text-end gt-qtotal" data-total>—</td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-light gt-qremove" title="Remove item" tabindex="-1"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>


<?php if ($editing && ! $orderMode): ?>
<?= view('quotes/_order_wizard') ?>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($editing && ! $orderMode): ?>
<script src="<?= base_url('assets/js/signature-pad.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/signature-pad.js') ?>"></script>
<script src="<?= base_url('assets/js/order-wizard.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/order-wizard.js') ?>"></script>
<?php endif ?>
<script src="<?= base_url('assets/js/quote-form.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/quote-form.js') ?>"></script>
<?= $this->endSection() ?>
