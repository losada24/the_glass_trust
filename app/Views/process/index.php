<?php
use App\Models\OrderModel;

use App\Libraries\LeadTimes;

$date = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
// Deadline (Settings → Lead times): "due Oct 26, 3:00 pm · 20 h left" (or overdue).
$rushWhen = static fn (?int $due): string => LeadTimes::when($due);
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?php
// The order found by its exact PO, shown next to the search box.
$hit = $exact ? $results[0] : null;
if ($hit) {
    $pieces  = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $hit['items']));
    $pending = count(array_filter($hit['items'], static fn ($i) => ($i['status'] ?: 'ordered') === 'ordered' && empty($i['box_id'])));
}
?>
<div class="gt-proc-work">
<div class="gt-proc-left">
<!-- Search, the order found and the boxes on the left; Order deadlines on the right, from the top. -->
<div class="gt-proc-split<?= $deadlines ? '' : ' is-single' ?>">
<div class="gt-proc-main">
<div class="gt-proc-row">
<form method="get" action="<?= site_url('process-orders') ?>" class="gt-card gt-proc-search" autocomplete="off">
    <label class="form-label" for="po">Find an order by PO</label>
    <div class="input-group input-group-lg">
        <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
        <input class="form-control text-uppercase" id="po" name="po" value="" spellcheck="false" autofocus>
        <?php if ($q !== ''): ?><a href="<?= site_url('process-orders') ?>" class="btn btn-light" title="Clear"><i class="bi bi-x-lg"></i></a><?php endif ?>
        <button class="btn btn-gt"><i class="bi bi-search me-1"></i>Search</button>
    </div>
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mt-2">
        <div class="form-text m-0">A barcode scanner types the PO and presses Enter for you.</div>
        <a href="<?= site_url('process-orders/organize') ?>" target="_blank" class="btn btn-light btn-sm" title="Print a plan of the pending glass laid out on Glass Sheets, oldest orders first"><i class="bi bi-grid-1x2 me-1"></i>Organize production</a>
        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#replaceModal" title="Make a glass again (broken, wrong size…): it goes into a box of the same glass"><i class="bi bi-arrow-repeat me-1"></i>Replacement glass</button>
    </div>
</form>

<?php if ($hit): ?>
    <aside class="gt-card gt-proc-hit">
        <!-- Compact: order, PO and deadline on one line; the details in two columns with the button beside them,
             so the card is no taller than the search next to it. -->
        <div class="gt-proc-hit-head">
                <div class="gt-proc-num"><?= esc($hit['order_number']) ?> <?= OrderModel::badge((string) $hit['status'], 'ms-1') ?></div>
                <?php $hitRush = (int) ($hit['super_rush'] ?? 0) === 1; $hitDays = (int) ($hit['production_days'] ?? 0); $hitDue = LeadTimes::due($hit['created_at'], $hitRush, $hitDays); $hitLead = $hitDays > 0 ? $hitDays . ' d' : LeadTimes::short($hitRush ? 'lead_rush' : 'lead_regular'); $hitOpen = in_array($hit['status'], ['new', 'in_production'], true); ?>
                <?php if ($hitRush): ?>
                <div class="gt-rush-tag<?= $hitDue && $hitDue < time() && $hitOpen ? ' is-late' : '' ?>"><i class="bi bi-lightning-charge-fill me-1"></i>SUPER RUSH · <?= esc($hitLead) ?><?= $hitOpen ? ' · ' . esc($rushWhen($hitDue)) : '' ?></div>
                <?php elseif ($hitOpen && $hitDue): ?>
                <div class="gt-due-tag is-<?= LeadTimes::state($hitDue, false) ?>"><i class="bi bi-hourglass-split me-1"></i>Regular · <?= esc($hitLead) ?> · <?= esc($rushWhen($hitDue)) ?></div>
                <?php endif ?>
                <div class="gt-proc-po">PO <b><?= esc($hit['po_number']) ?></b> · <?= $date($hit['created_at']) ?></div>
        </div>
        <div class="gt-proc-hit-body">
        <dl class="gt-proc-hit-info">
            <dt>Customer</dt><dd><?= esc($hit['cust']['name']) ?><?= $hit['cust']['company'] !== '' ? ' · ' . esc($hit['cust']['company']) : '' ?></dd>
            <dt>Project</dt><dd><?= esc($hit['project_name'] ?: '—') ?></dd>
            <dt>Pieces</dt><dd><?= (int) $pieces ?> in <?= count($hit['items']) ?> line<?= count($hit['items']) === 1 ? '' : 's' ?></dd>
            <dt>To produce</dt><dd><?= $pending ? $pending . ' line' . ($pending === 1 ? '' : 's') . ' not in a box yet' : 'All lines are already in a box' ?></dd>
        </dl>
        <form method="post" id="prodForm" action="<?= site_url("process-orders/{$hit['id']}/production") ?>">
            <?= csrf_field() ?>
            <?php if ($pending && ! empty($boxChoices)): ?>
            <!-- There are open boxes of the same glass: pick one, or a new box, before adding. -->
            <button type="button" class="btn btn-gt w-100" data-bs-toggle="modal" data-bs-target="#prodBoxModal"><i class="bi bi-gear-wide-connected me-1"></i>Add to production</button>
            <?php else: ?>
            <?php if ($pending): ?>
            <button class="btn btn-gt w-100"><i class="bi bi-gear-wide-connected me-1"></i>Add to production</button>
            <?php else: ?>
            <!-- Every line is already in a box: nothing to add, the button says so in red. -->
            <button class="btn btn-gt w-100 gt-ready-box" disabled><i class="bi bi-box-seam me-1"></i>Ready in box</button>
            <?php endif ?>
            <?php endif ?>
        </form>
        </div>
        <?php if ($pending && ! empty($boxChoices)): ?>
        <div class="modal fade gt-form-modal" id="prodBoxModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-box-seam me-1"></i>Add to an open box?</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">There are open boxes with the same glass (thickness, laminate, interior and exterior). Pick the box for each glass of <?= esc($hit['order_number']) ?>, or a new box.</p>
                        <?php foreach ($boxChoices as $gid => $c): ?>
                        <div class="gt-prodbox">
                            <div class="gt-prodbox-glass"><b><?= esc($c['label']) ?></b> <span class="text-muted small">· <?= (int) $c['lines'] ?> line<?= $c['lines'] === 1 ? '' : 's' ?> · <?= (int) $c['pieces'] ?> pc<?= $c['pieces'] === 1 ? '' : 's' ?></span></div>
                            <?php foreach ($c['boxes'] as $k => $b): ?>
                            <label class="gt-prodbox-opt">
                                <input type="radio" class="form-check-input" form="prodForm" name="box[<?= (int) $gid ?>]" value="<?= (int) $b['id'] ?>" <?= $k === 0 ? 'checked' : '' ?>>
                                <span><b><?= esc($b['box_number']) ?></b><?= (int) $b['is_rush'] === 1 ? ' <span class="badge text-bg-danger">Super Rush</span>' : '' ?>
                                    <small><?= (int) $b['pieces'] ?> pc<?= $b['pieces'] === 1 ? '' : 's' ?> in <?= (int) $b['lines'] ?> line<?= $b['lines'] === 1 ? '' : 's' ?> · created <?= $date($b['created_at']) ?></small></span>
                            </label>
                            <?php endforeach ?>
                            <label class="gt-prodbox-opt">
                                <input type="radio" class="form-check-input" form="prodForm" name="box[<?= (int) $gid ?>]" value="new">
                                <span><b><i class="bi bi-plus-lg me-1"></i>New box</b><small>Start a new box for this glass</small></span>
                            </label>
                        </div>
                        <?php endforeach ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" form="prodForm" class="btn btn-gt"><i class="bi bi-gear-wide-connected me-1"></i>Add to production</button>
                    </div>
                </div>
            </div>
        </div>
        <style>
            .gt-prodbox { border: 1px solid var(--bs-border-color, #dfe7ee); border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; }
            .gt-prodbox-glass { margin-bottom: 6px; }
            .gt-prodbox-opt { display: flex; gap: 10px; align-items: flex-start; padding: 7px 8px; border-radius: 8px; cursor: pointer; }
            .gt-prodbox-opt:hover { background: rgba(15, 110, 140, .06); }
            .gt-prodbox-opt .form-check-input { margin-top: 3px; flex: none; }
            .gt-prodbox-opt small { display: block; color: #64768a; }
        </style>
        <script>document.body.appendChild(document.getElementById('prodBoxModal'));</script>
        <?php endif ?>
    </aside>
<?php endif ?>
</div>

<?php if ($q !== '' && ! $results): ?>
    <div class="gt-card gt-proc-empty"><i class="bi bi-search"></i>No order found with PO <b><?= esc($q) ?></b>.</div>
<?php elseif ($q !== '' && ! $exact): ?>
    <h2 class="gt-proc-h"><?= count($results) ?> order<?= count($results) === 1 ? '' : 's' ?> with “<?= esc($q) ?>” in the PO. Pick one:</h2>
<?php endif ?>

<?php if (! $exact && $results): ?>
    <div class="gt-proc-matches">
        <?php foreach ($results as $o): ?>
            <a href="<?= site_url('process-orders') ?>?po=<?= rawurlencode($o['po_number']) ?>" class="btn btn-light"><b><?= esc($o['po_number']) ?></b> · <?= esc($o['order_number']) ?> · <?= esc($o['cust']['name']) ?></a>
        <?php endforeach ?>
    </div>
<?php endif ?>

<!-- Production boxes: same glass from every order, cut together. Green = in production (file downloaded). -->
<section class="gt-boxes">
    <div class="gt-boxes-head">
        <h2 class="gt-proc-h"><i class="bi bi-boxes me-1"></i>Production boxes</h2>
        <div class="gt-boxes-tools">
            <?php // Admins only: the optimizer without a box, in the same window as "Send to optimizer" (to import an XOPT or try sizes). ?>
            <?php if (session('user_role') === 'admin'): ?><button type="button" class="btn btn-gt btn-sm" id="optOpenFree"><i class="bi bi-grid-1x2 me-1"></i>Open optimizer</button><?php endif ?>
            <?php // Use remnants: pick a box and print each piece still to cut, one by one, with an available remnant of the same glass that fits. ?>
            <?php if ($boxes): ?>
            <div class="gt-use-rem">
                <select id="useRemBox" class="form-select form-select-sm gt-boxes-filter" aria-label="Box to look for remnants" title="Box to look for remnants">
                    <?php foreach ($boxes as $x): ?><option value="<?= (int) $x['id'] ?>"><?= esc($x['box_number']) ?> · <?= esc($x['glass_label']) ?></option><?php endforeach ?>
                </select>
                <button type="button" class="btn btn-light btn-sm" id="useRemGo" data-url="<?= site_url('process-orders/boxes/__ID__/use-remnants') ?>" title="Print each glass of this box with a remnant it can be cut from"><i class="bi bi-bounding-box me-1"></i>Use remnants</button>
            </div>
            <?php endif ?>
            <?php // Show only the boxes of one glass description (view only: the boxes and their buttons do not change).
            $glassOpts = [];
            foreach ($boxes as $x) {
                $gl = (string) $x['glass_label'];
                $glassOpts[$gl] = ($glassOpts[$gl] ?? 0) + 1;
            }
            ksort($glassOpts, SORT_NATURAL | SORT_FLAG_CASE);
            if ($glassOpts): ?>
            <select id="boxesGlassFilter" class="form-select form-select-sm gt-boxes-filter" aria-label="Show the boxes of one glass" title="Show only the boxes of this glass">
                <option value="">All glass (<?= count($boxes) ?> boxes)</option>
                <?php foreach ($glassOpts as $gl => $n): ?><option value="<?= esc($gl, 'attr') ?>"><?= esc($gl) ?> (<?= $n ?>)</option><?php endforeach ?>
            </select>
            <?php endif ?>
            <?php if ($boxes): ?><button type="button" class="btn btn-light btn-sm" id="boxesToggle"><i class="bi bi-arrows-collapse me-1"></i>Collapse all</button><?php endif ?>
        </div>
    </div>
    <?php if (! $boxes): ?>
        <div class="gt-card gt-proc-empty"><i class="bi bi-inbox"></i>No open boxes. Use “Add to production” on an order to fill them.</div>
    <?php endif ?>
    <div class="gt-box-grid">
    <?php
    // Boxes not in production, by glass: two of the same glass can be merged into one.
    $mergeable = [];
    foreach ($boxes as $x) {
        if ($x['status'] !== 'production') {
            $mergeable[(int) $x['glass_id']][] = $x;
        }
    }
    foreach ($boxes as $b):
        $pcs = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $b['lines']));
        $pos = array_unique(array_column($b['lines'], 'po_number')); ?>
        <?php $prod = $b['status'] === 'production';
        $rushCodes = array_column($b['rush'], 'uid');
        $isRushBox = (int) ($b['is_rush'] ?? 0) === 1;
        // Super Rush glass is listed first in the optimizer, then the priority glass (box → "Priority glass").
        $optLines = array_values(array_filter($b['lines'], static fn ($l) => ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true)));
        usort($optLines, [\App\Controllers\ProcessOrders::class, 'optOrder']);
        $prioCodes = array_values(array_map(static fn ($l) => (string) $l['uid'], array_filter($optLines, static fn ($l) => (int) ($l['opt_priority'] ?? 0) === 1 && (int) ($l['super_rush'] ?? 0) !== 1)));
        $prioPcs   = array_sum(array_map(static fn ($l) => in_array((string) $l['uid'], $prioCodes, true) ? (int) $l['quantity'] : 0, $optLines));
        // Priority glass → Move: other boxes of the same glass, [id, number, why it cannot take the lines ('' = it can)].
        $moveTo = [];
        foreach ($boxes as $x) {
            if ((int) $x['glass_id'] === (int) $b['glass_id'] && (int) $x['id'] !== (int) $b['id']) {
                $busyX    = $x['status'] === 'production' || array_filter($x['lines'], static fn ($l) => ($l['status'] ?? '') === 'in_production');
                // 4th value: 1 = Super Rush box (it takes only Super Rush glass; the server checks the lines picked).
                $moveTo[] = [(int) $x['id'], (string) $x['box_number'], $busyX ? 'in production' : '', (int) ($x['is_rush'] ?? 0) === 1 ? 1 : 0];
            }
        } ?>
        <article data-box-id="<?= (int) $b['id'] ?>" data-note="<?= esc((string) ($b['notes'] ?? ''), 'attr') ?>" data-note-url="<?= site_url("process-orders/boxes/{$b['id']}/note") ?>" class="gt-card gt-box<?= $prod ? ' gt-box-prod' : '' ?><?= ! empty($b['split_from']) ? ' gt-box-split' : '' ?><?= $rushCodes || $isRushBox ? ' gt-box-rush' : '' ?>" data-rush="<?= esc(json_encode($rushCodes), 'attr') ?>" data-priority="<?= esc(json_encode($prioCodes), 'attr') ?>" data-priority-url="<?= site_url("process-orders/boxes/{$b['id']}/priority") ?>" data-move-to="<?= esc(json_encode($moveTo), 'attr') ?>" data-box="<?= esc($b['box_number'], 'attr') ?>" data-glass="<?= esc($b['glass_label'], 'attr') ?>" data-po="<?= esc(implode(', ', $pos), 'attr') ?>" data-thickness="<?= esc($b['thickness'], 'attr') ?>" data-glass-desc="<?= esc($b['glass_desc'], 'attr') ?>"
                 data-sheets="<?= esc(json_encode(array_map(static fn ($s) => [(int) $s['id'], (float) $s['width'], (float) $s['height'], (int) $s['quantity'], (string) $s['supplier']], $b['sheets'])), 'attr') ?>"
                 data-saved-rems="<?= esc(json_encode(array_map(static fn ($r) => [(int) $r['plan_no'], (float) $r['width'], (float) $r['height'], $r['code']], $b['saved_rems'] ?? [])), 'attr') ?>"
                 data-remnants="<?= esc(json_encode(array_map(static fn ($r) => ['id' => (int) $r['id'], 'code' => $r['code'], 'w' => (float) $r['use_w'], 'h' => (float) $r['use_h'], 'qty' => (int) $r['quantity'], 'fits' => (int) $r['fits'], 'total' => (int) $r['total'], 'where' => (string) ($r['location'] ?? '')], $b['remnants'])), 'attr') ?>"
                 data-lines="<?= esc(json_encode(array_map(static fn ($l) => [(float) $l['width'], (float) $l['height'], (int) $l['quantity'], (string) $l['uid'], (string) ($l['po_number'] ?? '') . (($l['reference'] ?? '') !== '' ? ' · Ref ' . $l['reference'] : '') . ($l['replaces_item_id'] ? ' · ' . \App\Models\QuoteItemModel::replacementNote($l) : '')],
                     // Glass already cut is not sent to the optimizer again.
                     $optLines)), 'attr') ?>">
            <header>
                <button type="button" class="gt-box-toggle" aria-expanded="true" title="Collapse / expand this box"><i class="bi bi-chevron-down"></i></button>
                <div class="gt-box-title">
                    <div class="gt-box-num"><?= esc($b['box_number']) ?> <button type="button" class="gt-note-info" title="<?= esc('Note: ' . ($b['notes'] ?? ''), 'attr') ?>" aria-label="See the note"<?= trim((string) ($b['notes'] ?? '')) !== '' ? '' : ' hidden' ?>><i class="bi bi-info-circle-fill"></i></button><?php if (! empty($b['split_from'])): ?> <span class="gt-split-pill" title="Made with “Move to a new box” from <?= esc($b['split_from'], 'attr') ?><?= ! empty($b['split_reason']) ? ': ' . esc($b['split_reason'], 'attr') : '' ?>"><i class="bi bi-box-arrow-in-right"></i> FROM <?= esc($b['split_from']) ?></span><?php endif ?><?php if ($rushCodes || $isRushBox): ?> <span class="gt-rush-pill" title="<?= $isRushBox ? 'Super Rush box: processed on its own' : 'Has Super Rush glass' ?>"><i class="bi bi-lightning-charge-fill"></i> SUPER RUSH<?= $isRushBox ? ' BOX' : '' ?></span><?php endif ?></div>
                    <div class="gt-box-glass"><?= esc($b['glass_label']) ?></div>
                </div>
                <div class="gt-box-count"><b><?= (int) $pcs ?></b> pc<?= $pcs === 1 ? '' : 's' ?><span><?= count($pos) ?> order<?= count($pos) === 1 ? '' : 's' ?></span><?php if (! empty($b['out_pcs'])): ?><span class="text-success" title="Pieces cut and put in a rack leave the box here (Factory Point still lists them)"><i class="bi bi-check2-circle me-1"></i><?= (int) $b['out_pcs'] ?> cut &amp; in rack</span><?php endif ?><?php if ($b['age_weeks'] !== null): $wk = round($b['age_weeks'], 1); $boxWk = $b['created_at'] ? round(max(0, time() - strtotime($b['created_at'])) / 604800, 1) : null; ?><span class="gt-box-age<?= $wk >= 2 ? ' is-old' : '' ?>" title="Average time since its pieces were ordered (by piece).<?= $boxWk !== null ? ' The box itself was created ' . $boxWk . ' week' . ($boxWk == 1 ? '' : 's') . ' ago.' : '' ?>"><i class="bi bi-clock-history me-1"></i><?= $wk ?> wk avg</span><?php endif ?></div>
            </header>
            <?php if ($rushCodes): $rushPcs = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $b['rush'])); ?>
            <div class="gt-rush-tag<?= $b['rush_due'] && $b['rush_due'] < time() ? ' is-late' : '' ?>"><i class="bi bi-lightning-charge-fill me-1"></i><?= $rushPcs ?> Super Rush pc<?= $rushPcs === 1 ? '' : 's' ?> · <?= esc($rushWhen($b['rush_due'])) ?> · always kept in the optimizer</div>
            <?php endif ?>
            <?php if (! empty($b['split_from'])): ?>
            <div class="gt-split-tag"><i class="bi bi-box-arrow-in-right me-1"></i>Glass moved out of <b><?= esc($b['split_from']) ?></b><?= ! empty($b['split_reason']) ? ' · ' . esc($b['split_reason']) : '' ?></div>
            <?php endif ?>
            <div class="gt-prio-tag"<?= $prioCodes ? '' : ' hidden' ?>><i class="bi bi-star-fill me-1"></i><span><?= $prioPcs ?> priority pc<?= $prioPcs === 1 ? '' : 's' ?> · <?= count($prioCodes) ?> glass<?= count($prioCodes) === 1 ? '' : 'es' ?></span> · always kept in the optimizer</div>
            <?php if (! empty($b['next_due'])): $nd = $b['next_due']; $ns = LeadTimes::state($nd['due'], false); ?>
            <div class="gt-due-tag is-<?= $ns ?>"><i class="bi bi-hourglass-split me-1"></i>Next deadline PO <?= esc($nd['po']) ?> · <?= esc($rushWhen($nd['due'])) ?></div>
            <?php endif ?>
            <pre class="gt-box-dat"><?= esc(\App\Models\ProductionBoxModel::datFile($b['lines'])) ?></pre>
            <div class="gt-box-pos">PO: <?= esc(implode(', ', $pos)) ?></div>
            <?php foreach (array_filter($b['lines'], static fn ($l) => $l['replaces_item_id']) as $rl): ?>
            <div class="gt-box-repl"><i class="bi bi-arrow-repeat me-1"></i><b><?= esc($rl['uid']) ?></b> · <?= esc(\App\Models\QuoteItemModel::replacementNote($rl)) ?> · <?= (int) $rl['quantity'] ?> pc<?= (int) $rl['quantity'] === 1 ? '' : 's' ?><?= $rl['replace_reason'] ? ' · ' . esc($rl['replace_reason']) : '' ?></div>
            <?php endforeach ?>
            <?php if ($b['remnants'] && ! $prod): $best = $b['remnants'][0]; $trim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.'); ?>
            <div class="gt-box-rem"><i class="bi bi-bounding-box me-1"></i>Use remnant <b><?= esc($best['code']) ?></b> · <?= $trim($best['use_w']) ?>" × <?= $trim($best['use_h']) ?>" · <?= (int) $best['fits'] >= (int) $best['total'] ? 'all ' . (int) $best['total'] . ' pcs fit' : 'fits ' . (int) $best['fits'] . ' of ' . (int) $best['total'] . ' pcs' ?><?= $best['location'] ? ' · ' . esc($best['location']) : '' ?><?php if (count($b['remnants']) > 1): ?> <span>+<?= count($b['remnants']) - 1 ?> more</span><?php endif ?></div>
            <?php endif ?>
            <?php if ($b['status'] === 'closed'): ?><div class="gt-box-prodtag gt-box-closedtag"><i class="bi bi-box-seam me-1"></i>Closed · its pieces are not in production yet, export it to the machine</div><?php endif ?>
            <?php if ($prod): ?><div class="gt-box-prodtag"><i class="bi bi-gear-wide-connected me-1"></i>In production since <?= esc(date('M j, g:i a', strtotime($b['produced_at']))) ?> · new pieces of this glass go into a new box</div><?php endif ?>
            <div class="gt-box-sent"<?= $b['sent_at'] ? '' : ' hidden' ?>><i class="bi bi-check2-circle me-1"></i>Sent to optimizer <span><?= $b['sent_at'] ? esc(date('M j, g:i a', strtotime($b['sent_at']))) : '' ?></span></div>
            <div class="gt-box-actions">
                <form method="post" class="gt-send-opt" action="<?= site_url("process-orders/boxes/{$b['id']}/optimizer") ?>">
                    <?= csrf_field() ?><button class="btn btn-gt btn-sm" <?= $prod ? 'disabled title="In production: use Back from production to optimize it again"' : '' ?>><i class="bi bi-send me-1"></i>Send to optimizer</button>
                </form>
                <?php if (! $prod && $optLines): ?><button type="button" class="btn btn-outline-warning btn-sm gt-prio-open" title="Open the box and pick the glass that must go into the optimization"><i class="bi bi-star me-1"></i>Priority glass</button><?php endif ?>
                <a href="<?= site_url("process-orders/boxes/{$b['id']}/print") ?>" target="_blank" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</a>
                <button type="button" class="btn btn-light btn-sm gt-note-edit" title="Add or edit a note on this box"><i class="bi bi-sticky me-1"></i><span><?= trim((string) ($b['notes'] ?? '')) !== '' ? 'Edit note' : 'Add note' ?></span></button>
                <a href="<?= site_url("process-orders/boxes/{$b['id']}/dat") ?>" class="btn btn-light btn-sm"><i class="bi bi-download me-1"></i>.dat</a>
                <a href="<?= site_url("process-orders/boxes/{$b['id']}/xopt") ?>" class="btn btn-light btn-sm" title="Export XOPT file"><i class="bi bi-download me-1"></i>XOPT</a>
                <?php if ($prod): ?>
                <a href="<?= site_url("process-orders/boxes/{$b['id']}/sheets") ?>" target="_blank" class="btn btn-success btn-sm"><i class="bi bi-printer me-1"></i>Print sheets</a>
                <a href="<?= site_url("process-orders/boxes/{$b['id']}/sheets") ?>?opt=1" target="_blank" class="btn btn-outline-success btn-sm" title="The same sheets, four per page"><i class="bi bi-grid me-1"></i>Print opt</a>
                <?php [$remDel, $remKept] = $b['back_rems'] ?? [[], []];
                $backText = ! empty($b['cut_pieces'])
                    ? 'The glass not cut yet (' . array_sum(array_map(static fn ($l) => (int) $l['quantity'], $b['lines'])) . ' pcs) goes back to Ordered in a new box, ready to optimize again. The glass already cut and in a rack stays in ' . $b['box_number'] . ' with its cut sheets and their remnants.'
                    . ($remDel ? ' Remnants of the sheets not cut are deleted.' : '')
                    : 'Its glasses go back to Ordered and the box takes new pieces again.'
                    . ($remDel ? ' Remnants deleted (made by this optimization): ' . implode(', ', array_column($remDel, 'code')) . '.' : ' No remnants to delete.')
                    . ($remKept ? ' Kept, already used in another box: ' . implode(', ', array_column($remKept, 'code')) . '.' : ''); ?>
                <button type="button" class="btn btn-outline-danger btn-sm" data-box-code="<?= site_url("process-orders/boxes/{$b['id']}/unproduce") ?>" data-title="Take <?= esc($b['box_number'], 'attr') ?> back from production?" data-text="<?= esc($backText, 'attr') ?>" data-label="Back from production"<?php if (! empty($b['loose_pieces'])): ?> data-blocked="<?= esc($b['box_number'] . ' cannot go back from production: ' . \App\Controllers\ProcessOrders::looseSummary($b['loose_pieces']), 'attr') ?>"<?php endif ?>><i class="bi bi-arrow-counterclockwise me-1"></i>Back from production</button>
                <?php endif ?>
                <?php if ($prod): ?>
                <button type="button" class="btn btn-light btn-sm" data-box-code="<?= site_url("process-orders/boxes/{$b['id']}/close") ?>" data-title="Close <?= esc($b['box_number'], 'attr') ?>?" data-text="New pieces of this glass will go into a new box." data-label="Close box"><i class="bi bi-box-seam me-1"></i>Close box</button>
                <?php elseif ($b['status'] !== 'closed'): ?>
                <form method="post" action="<?= site_url("process-orders/boxes/{$b['id']}/close") ?>" data-confirm="New pieces of this glass will go into a new box." data-confirm-title="Close <?= esc($b['box_number'], 'attr') ?>?" data-confirm-label="Close box">
                    <?= csrf_field() ?><button class="btn btn-light btn-sm"><i class="bi bi-box-seam me-1"></i>Close box</button>
                </form>
                <?php endif ?>
                <?php $hasRegular = (bool) array_filter($b['lines'], static fn ($l) => (int) ($l['super_rush'] ?? 0) !== 1 && ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true));
                // A box with regular glass is not merged into a Super Rush box (only Super Rush glass goes into it).
                if (! $prod): foreach ($mergeable[(int) $b['glass_id']] ?? [] as $into): if ((int) $into['id'] === (int) $b['id'] || ($hasRegular && (int) ($into['is_rush'] ?? 0) === 1)) { continue; } ?>
                <form method="post" action="<?= site_url("process-orders/boxes/{$b['id']}/merge") ?>" data-confirm="Its glasses move into <?= esc($into['box_number'], 'attr') ?> and <?= esc($b['box_number'], 'attr') ?> is removed. Send <?= esc($into['box_number'], 'attr') ?> to the optimizer again." data-confirm-title="Merge <?= esc($b['box_number'], 'attr') ?> into <?= esc($into['box_number'], 'attr') ?>?" data-confirm-label="Merge">
                    <?= csrf_field() ?><input type="hidden" name="into" value="<?= (int) $into['id'] ?>"><button class="btn btn-light btn-sm"><i class="bi bi-intersect me-1"></i>Merge into <?= esc($into['box_number']) ?></button>
                </form>
                <?php endforeach; endif ?>
                <?php $waitingRush = array_filter($b['rush'], static fn ($l) => ($l['status'] ?: 'ordered') === 'ordered');
                if (! $prod && ! $isRushBox && $waitingRush && count($waitingRush) < count($b['lines'])): ?>
                <form method="post" action="<?= site_url("process-orders/boxes/{$b['id']}/rush-box") ?>" data-confirm="Its Super Rush glass goes into a new Super Rush box of <?= esc($b['glass_label'], 'attr') ?>, to process on its own. Send both boxes to the optimizer again." data-confirm-title="Move Super Rush glass to its own box?" data-confirm-label="Move Super Rush">
                    <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-lightning-charge-fill me-1"></i>Super Rush to its own box</button>
                </form>
                <?php endif ?>
                <?php // A Super Rush box that also has regular glass (merge, back from production): the regular glass goes to a normal box.
                $waitingRegular = array_filter($b['lines'], static fn ($l) => ($l['status'] ?: 'ordered') === 'ordered' && (int) ($l['super_rush'] ?? 0) !== 1);
                if (! $prod && $isRushBox && $waitingRegular): ?>
                <form method="post" action="<?= site_url("process-orders/boxes/{$b['id']}/regular-box") ?>" data-confirm="Its regular glass goes into a new normal box of <?= esc($b['glass_label'], 'attr') ?>, and <?= esc($b['box_number'], 'attr') ?> keeps only its Super Rush glass. Send both boxes to the optimizer again." data-confirm-title="Move regular glass to its own box?" data-confirm-label="Move regular glass">
                    <?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-right me-1"></i>Regular glass to its own box</button>
                </form>
                <?php endif ?>
                <?php if (! $prod): ?>
                <form method="post" action="<?= site_url("process-orders/boxes/{$b['id']}/delete") ?>" data-confirm="Its glasses stay Ordered and can go into a box again." data-confirm-title="Delete <?= esc($b['box_number'], 'attr') ?>?" data-confirm-label="Delete box">
                    <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete box</button>
                </form>
                <?php endif ?>
            </div>
        </article>
    <?php endforeach ?>
    </div>
</section>
</div>
<!-- Pending orders by deadline (Settings → Lead times): overdue and due soon first. Right column, next to the boxes. -->
<?php if ($deadlines):
    $late = count(array_filter($deadlines, static fn ($d) => $d['state'] === 'late'));
    $soon = count(array_filter($deadlines, static fn ($d) => $d['state'] === 'soon'));
    $inBoxN = count(array_filter($deadlines, static fn ($d) => ! empty($d['in_box'])));
    // Status of each box an order's glass is in (chip color).
    $boxStatus = ['open' => ['Open', 'is-open'], 'closed' => ['Closed', 'is-closed'], 'production' => ['In production', 'is-prod'], 'done' => ['Done', 'is-done']]; ?>
<aside class="gt-card gt-deadlines">
    <h2 class="gt-proc-h mb-1"><i class="bi bi-hourglass-split me-1"></i>Order deadlines
        <?php if ($late): ?><span class="gt-due-count is-late"><?= $late ?> overdue</span><?php endif ?>
        <?php if ($soon): ?><span class="gt-due-count is-soon"><?= $soon ?> due soon</span><?php endif ?>
    </h2>
    <div class="text-muted small mb-2">Regular <?= esc(LeadTimes::label('lead_regular')) ?> · Super Rush <?= esc(LeadTimes::label('lead_rush')) ?> from the order date, unless the order has its own production days<?= session('user_role') === 'admin' ? ' · <a href="' . site_url('settings') . '#leadtimes">change</a>' : '' ?></div>
    <!-- Search by PO, order, customer, project or line reference (works with the box filter below). -->
    <div class="gt-due-search">
        <i class="bi bi-search"></i>
        <input type="search" id="dueSearch" placeholder="Search PO, order, customer, reference…" autocomplete="off" spellcheck="false" aria-label="Search order deadlines">
    </div>
    <!-- Filter: all orders, only the ones already in a box, or the ones still to put in a box. -->
    <div class="gt-due-filter" role="group" aria-label="Filter orders by box">
        <button type="button" class="is-active" data-due-filter="all">All <span><?= count($deadlines) ?></span></button>
        <button type="button" data-due-filter="inbox"><i class="bi bi-box-seam"></i> In box <span><?= $inBoxN ?></span></button>
        <button type="button" data-due-filter="nobox">Not in box <span><?= count($deadlines) - $inBoxN ?></span></button>
    </div>
    <div class="gt-due-scroll">
    <table class="table table-sm gt-due-table mb-0">
        <thead><tr><th>PO</th><th>Customer</th><th class="text-end">Due</th></tr></thead>
        <tbody>
        <?php foreach ($deadlines as $d): ?>
            <tr class="is-<?= $d['state'] ?>" data-inbox="<?= ! empty($d['in_box']) ? '1' : '0' ?>" data-search="<?= esc(strtolower(implode(' ', [$d['po_number'], $d['order_number'], $d['cust'], $d['cust_name'] ?? '', $d['project_name'] ?? '', implode(' ', $d['refs'] ?? [])])), 'attr') ?>">
                <td class="text-nowrap">
                    <a href="<?= site_url('process-orders') ?>?po=<?= rawurlencode((string) $d['po_number']) ?>"><b><?= esc($d['po_number']) ?></b></a>
                    <small class="d-block text-muted"><?= esc($d['order_number']) ?></small>
                </td>
                <td>
                    <span class="gt-due-cust"><?= esc($d['cust']) ?></span>
                    <?php if (trim((string) ($d['project_name'] ?? '')) !== ''): ?><small class="d-block text-muted text-truncate" style="max-width:280px" title="<?= esc('Project / job: ' . $d['project_name'], 'attr') ?>"><i class="bi bi-briefcase me-1"></i><?= esc($d['project_name']) ?></small><?php endif ?>
                    <small class="d-block">
                        <?= $d['rush'] ? '<span class="gt-rush-pill m-0"><i class="bi bi-lightning-charge-fill"></i> RUSH</span>' : '<span class="text-muted">Regular</span>' ?><?= (int) ($d['production_days'] ?? 0) > 0 ? ' <span class="text-muted" title="Production time set on this order">· ' . (int) $d['production_days'] . ' d</span>' : '' ?>
                        <?= OrderModel::badge((string) $d['status'], 'gt-due-st') ?>
                        <?= ! empty($d['in_box']) ? '<span class="gt-inbox-pill" title="All lines are already in a box"><i class="bi bi-box-seam"></i> In box</span>' : '' ?>
                    </small>
                    <?php if (! empty($d['boxes'])): ?>
                    <div class="gt-due-boxes">
                        <?php foreach ($d['boxes'] as $bx): $bs = $boxStatus[$bx['status']] ?? [ucfirst($bx['status']), 'is-open']; ?>
                        <button type="button" class="gt-due-box <?= $bs[1] ?>" data-box-id="<?= $bx['id'] ?>" data-box-number="<?= esc($bx['number'], 'attr') ?>" data-box-status="<?= esc($bs[0], 'attr') ?>" data-uids="<?= esc(json_encode($bx['uids']), 'attr') ?>" data-po="<?= esc($d['po_number'], 'attr') ?>"
                                title="<?= esc($bx['number'] . ' · ' . $bs[0] . ' · ' . $bx['pcs'] . ' pc' . ($bx['pcs'] === 1 ? '' : 's') . ' of ' . $d['po_number'] . ($bx['cut'] ? ' · ' . $bx['cut'] . ' cut' : '') . ' · click to open its glass', 'attr') ?>">
                            <i class="bi bi-box-seam"></i><b><?= esc($bx['number']) ?></b><span><?= esc($bs[0]) ?></span><em><?= $bx['cut'] ? $bx['cut'] . '/' : '' ?><?= $bx['pcs'] ?> pc<?= $bx['pcs'] === 1 ? '' : 's' ?></em>
                        </button>
                        <?php endforeach ?>
                    </div>
                    <?php endif ?>
                </td>
                <td class="text-end text-nowrap">
                    <span class="gt-due-left"><?= $d['due'] ? ($d['due'] > time() ? esc(LeadTimes::left($d['due'])) . ' left' : 'overdue ' . esc(LeadTimes::left($d['due']))) : '—' ?></span>
                    <small class="d-block text-muted"><?= $d['due'] ? esc(date('M j, g:i a', $d['due'])) : '' ?></small>
                </td>
            </tr>
        <?php endforeach ?>
            <tr class="gt-due-none" hidden><td colspan="3" class="text-center text-muted py-4">No orders here.</td></tr>
        </tbody>
    </table>
    </div>
    <div class="gt-due-total text-muted small mt-2"><?= count($deadlines) ?> pending order<?= count($deadlines) === 1 ? '' : 's' ?></div>
    <script>
    (function () {
        var box = document.querySelector('.gt-deadlines'), rows = box.querySelectorAll('tr[data-inbox]'), none = box.querySelector('.gt-due-none'), total = box.querySelector('.gt-due-total');
        var labels = { all: 'pending', inbox: 'in box', nobox: 'not in box' };
        var cur = 'all', search = document.getElementById('dueSearch');
        function apply(f) {
            var n = 0, words = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            cur = f;
            rows.forEach(function (r) {
                var show = (f === 'all' || (f === 'inbox') === (r.dataset.inbox === '1')) && words.every(function (w) { return r.dataset.search.indexOf(w) !== -1; });
                r.hidden = ! show; if (show) n++;
            });
            none.hidden = n > 0;
            total.textContent = (f === 'all' ? n + ' pending order' + (n === 1 ? '' : 's') : n + ' order' + (n === 1 ? '' : 's') + ' ' + labels[f]) + (words.length ? ' found' : '');
            box.querySelectorAll('[data-due-filter]').forEach(function (b) { b.classList.toggle('is-active', b.dataset.dueFilter === f); });
            box.querySelector('.gt-due-scroll').scrollTop = 0;
            try { localStorage.setItem('gtDueFilter', f); } catch (e) {}
        }
        box.querySelectorAll('[data-due-filter]').forEach(function (b) { b.addEventListener('click', function () { apply(b.dataset.dueFilter); }); });
        search.addEventListener('input', function () { apply(cur); });
        var saved = 'all';
        try { saved = localStorage.getItem('gtDueFilter') || 'all'; } catch (e) {}
        if (labels[saved]) { apply(saved); }
        // A box of an order: open its Priority glass window with this PO's glass checked. A box in production
        // (or no longer on the page) cannot be changed there: show where it is instead.
        box.querySelectorAll('.gt-due-box').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var art = document.querySelector('.gt-box[data-box-id="' + chip.dataset.boxId + '"]');
                if (art && art.querySelector('.gt-prio-open') && window.gtPrioOpen) { window.gtPrioOpen(art, JSON.parse(chip.dataset.uids || '[]'), chip.dataset.po); return; }
                if (art) {
                    art.classList.remove('gt-box-flash'); void art.offsetWidth; art.classList.add('gt-box-flash');
                    art.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                var msg = chip.dataset.boxNumber + ' is ' + chip.dataset.boxStatus.toLowerCase() + (art ? ': its glass cannot be picked in Priority glass.' : ' and is no longer in the list of boxes.');
                if (window.GTToast) GTToast.show(msg); else alert(msg);
            });
        });
    })();
    </script>
</aside>
<?php endif ?>
</div>
</div>

<!-- Optimizer (V40 workbench): "Send to optimizer" loads the box and opens it in a window over the page.
     Hidden from the first paint (inline style, no flash when the page loads after a search); the optimizer itself is
     loaded the first time it is opened, then stays loaded while closed so opening it again is instant. -->
<div class="gt-opt-backdrop" id="optBackdrop" style="display:none"></div>
<section class="gt-card gt-optimizer gt-opt-modal" id="optModal" role="dialog" aria-modal="true" aria-label="Optimizer" style="position:fixed;visibility:hidden;opacity:0;pointer-events:none">
    <div class="gt-optimizer-head">
        <h2 class="gt-proc-h mb-0"><i class="bi bi-grid-1x2 me-1"></i>Optimizer <span id="optLoaded" class="gt-opt-loaded"></span> <span id="optGlassName" class="gt-opt-glass" hidden></span></h2>
        <button type="button" class="btn btn-light btn-sm" id="optClose"><i class="bi bi-x-lg me-1"></i>Close</button>
    </div>
    <div class="gt-opt-rem" id="optRem" hidden></div>
    <iframe id="optFrame" data-src="<?= base_url('optimizer/v40.html') ?>?embed=1&v=<?= filemtime(FCPATH . 'optimizer/v40.html') ?>" title="Optimizer"></iframe>
</section>
</div>
<!-- A box in production (green) asks for the admin code from Settings to close it or take it back (verified on the server). -->
<div class="modal fade gt-form-modal" id="boxCodeModal" tabindex="-1" aria-hidden="true" data-open="<?= esc((string) session('box_code_action'), 'attr') ?>">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" id="boxCodeForm" action="" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title" id="boxCodeTitle">Admin code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small" id="boxCodeText"></p>
                <?php if ($codeError = session('box_code_error')): ?>
                    <div class="alert alert-danger py-2"><?= esc($codeError) ?></div>
                <?php endif ?>
                <label class="form-label" for="box_code">Admin code</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                    <input type="password" class="form-control" id="box_code" name="admin_code" maxlength="60" required autocomplete="off">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt" id="boxCodeOk">Confirm</button>
            </div>
        </form>
    </div>
</div>
<!-- Box note: read it (info icon on the box) or add / edit it (Note button). An empty note removes it. -->
<div class="modal fade gt-form-modal" id="noteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-info-circle me-1"></i>Note · <span id="noteBox"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="noteView" class="gt-note-view"></div>
                <div id="noteEditWrap" hidden>
                    <textarea class="form-control" id="noteText" rows="5" maxlength="2000" placeholder="Anything to remember about this box: waiting for glass, customer called, handle with care…"></textarea>
                    <div class="form-text">Leave it empty and save to remove the note.</div>
                </div>
                <div class="alert alert-danger py-2 mt-3 mb-0" id="noteError" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-secondary" id="noteEditBtn"><i class="bi bi-pencil me-1"></i>Edit note</button>
                <button type="button" class="btn btn-gt" id="noteSave" hidden><i class="bi bi-check2 me-1"></i>Save note</button>
            </div>
        </div>
    </div>
</div>
<!-- Priority glass: the box's glass still to cut, each with a checkbox. The glass picked always goes into the
     optimization: listed and placed first, and the yield filter never moves it to another box (like Super Rush). -->
<div class="modal fade gt-form-modal" id="prioModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-star me-1"></i>Priority glass · <span id="prioBox"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2"><span id="prioGlass"></span>. Check the glass that must be in this optimization: it goes first in the optimizer and stays in the box when you filter sheets by yield %. Super Rush glass is always kept while it is in this box. <b>Move</b> takes the checked lines out (Super Rush too, one by one, even from the same PO) into a new box of this glass, or into another box of this glass that is not in production.</p>
                <?php // Where "Move" sends the checked lines: at the top, so it is seen without scrolling the list. ?>
                <div class="gt-prio-target mb-2">
                    <label class="form-label small fw-semibold mb-1" for="prioTarget"><i class="bi bi-box-arrow-right me-1"></i>Move the checked lines to</label>
                    <select class="form-select form-select-sm" id="prioTarget"></select>
                    <div class="form-text mt-1" id="prioTargetHelp"></div>
                </div>
                <div class="d-flex gap-2 mb-2">
                    <button type="button" class="btn btn-light btn-sm" id="prioAll">Select all</button>
                    <button type="button" class="btn btn-light btn-sm" id="prioNone">Clear</button>
                    <span class="ms-auto small fw-semibold align-self-center" id="prioCount"></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle gt-prio-table mb-0">
                        <thead><tr><th style="width:42px"></th><th class="text-end" style="width:52px" title="Line number in the optimizer and the exported file">Line</th><th>Glass ID</th><th>Size (in)</th><th class="text-end">Pcs</th><th>PO</th></tr></thead>
                        <tbody id="prioRows"></tbody>
                    </table>
                </div>
                <div class="mt-3" id="prioReasonWrap">
                    <label class="form-label small mb-1" for="prioReason">Reason to move them <span class="text-muted fw-normal">(optional, only for a new box)</span></label>
                    <input class="form-control form-control-sm" id="prioReason" maxlength="255" placeholder="Wrong size, waiting for the customer, no stock…">
                </div>
                <div class="alert alert-danger py-2 mt-3 mb-0" id="prioError" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-outline-danger me-auto" id="prioMove" title="The checked lines go into a new box of this glass, or into the box picked in “Move the checked lines to”. Super Rush glass moves too when it is checked."><i class="bi bi-box-arrow-right me-1"></i><span id="prioMoveLabel">Move to a new box</span></button>
                <button type="button" class="btn btn-outline-secondary" id="prioSave"><i class="bi bi-check2 me-1"></i>Save</button>
                <button type="button" class="btn btn-gt" id="prioSend"><i class="bi bi-send me-1"></i>Save and send to optimizer</button>
            </div>
        </div>
    </div>
</div>
<!-- Replacement glass: find the order by PO, pick the glass and how many to make again, and the box it goes into. -->
<div class="modal fade gt-form-modal" id="replaceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= site_url('process-orders/replace') ?>" id="replaceForm" autocomplete="off" data-find="<?= site_url('process-orders/replace') ?>">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-arrow-repeat me-1"></i>Replacement glass</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="replPo">PO of the original order</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                    <input class="form-control text-uppercase" id="replPo" value="<?= esc($hit['po_number'] ?? '') ?>" spellcheck="false" placeholder="PO-0001">
                    <button type="button" class="btn btn-gt" id="replFind"><i class="bi bi-search me-1"></i>Find</button>
                </div>
                <div class="alert alert-danger py-2 mt-3 mb-0" id="replError" hidden></div>
                <div id="replOrder" class="gt-repl-order" hidden></div>
                <div id="replLines" class="gt-repl-lines"></div>
                <div id="replStep" hidden>
                    <div class="row g-3 mt-1">
                        <div class="col-md-4">
                            <label class="form-label" for="replQty">Pieces to repeat</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="replQty" name="qty" min="1" value="1" required>
                                <span class="input-group-text" id="replOf">of 1</span>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="replBox">Production box</label>
                            <select class="form-select" id="replBox" name="box"></select>
                            <div class="form-text" id="replBoxHint"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="replReason">Reason <span class="text-muted fw-normal">(optional)</span></label>
                            <input class="form-control" id="replReason" name="reason" maxlength="255" placeholder="Broken at installation, wrong size…">
                        </div>
                    </div>
                </div>
                <input type="hidden" name="item_id" id="replItem">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt" id="replOk" disabled><i class="bi bi-plus-lg me-1"></i>Add replacement</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// Replacement glass: look the order up, pick a line, choose how many and the box.
(function () {
    var f = document.getElementById('replaceForm'), $ = function (id) { return document.getElementById(id); };
    var data = null;
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function num(n) { return String(+(+n).toFixed(3)); }
    function fail(m) { $('replError').textContent = m; $('replError').hidden = !m; }
    function reset() { data = null; $('replOrder').hidden = true; $('replLines').innerHTML = ''; $('replStep').hidden = true; $('replOk').disabled = true; $('replItem').value = ''; fail(''); }
    function find() {
        var po = $('replPo').value.trim();
        reset();
        if (!po) { fail('Type or scan the PO.'); return; }
        $('replFind').disabled = true;
        fetch(f.dataset.find + '?po=' + encodeURIComponent(po), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { fail(j.error || 'Not found.'); return; }
                data = j;
                $('replOrder').innerHTML = '<b>' + esc(j.order.po) + '</b> · ' + esc(j.order.number) + ' · ' + esc(j.order.customer) + (j.order.project ? ' · ' + esc(j.order.project) : '') + ' <span class="gt-pill">' + esc(j.order.status) + '</span>';
                $('replOrder').hidden = false;
                $('replLines').innerHTML = '<div class="form-label mt-3">Glass to make again</div>' + j.lines.map(function (l) {
                    return '<label class="gt-repl-line"><input type="radio" name="_line" value="' + l.id + '">'
                        + '<span class="u">' + esc(l.uid) + (l.mark ? ' <em>' + esc(l.mark) + '</em>' : '') + (l.reference ? ' <em>Ref ' + esc(l.reference) + '</em>' : '') + '</span>'
                        + '<span class="g">' + esc(l.glass) + (l.note ? '<small class="r"><i class="bi bi-arrow-repeat"></i> ' + esc(l.note) + '</small>' : '') + '</span>'
                        + '<span class="s">' + num(l.w) + '″ × ' + num(l.h) + '″</span>'
                        + '<span class="q">' + l.qty + ' pc' + (l.qty === 1 ? '' : 's') + '<small>' + esc(l.status) + '</small></span></label>';
                }).join('');
            })
            .catch(function () { fail('The order could not be loaded. Try again.'); })
            .then(function () { $('replFind').disabled = false; });
    }
    $('replFind').addEventListener('click', find);
    $('replPo').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); find(); } });
    $('replLines').addEventListener('change', function (e) {
        var l = data && data.lines.find(function (x) { return String(x.id) === e.target.value; });
        if (!l) return;
        $('replItem').value = l.id;
        $('replQty').max = l.qty; $('replQty').value = Math.min(+$('replQty').value || 1, l.qty) || 1;
        $('replOf').textContent = 'of ' + l.qty;
        var boxes = data.boxes[l.glass_id] || [];
        $('replBox').innerHTML = boxes.map(function (b) {
            return '<option value="' + b.id + '">' + esc(b.number) + ' · ' + (b.status === 'open' ? 'Open' : 'Closed') + ' · ' + b.pcs + ' pcs</option>';
        }).join('') + '<option value="new">Create a new box</option>';
        $('replBoxHint').textContent = boxes.length ? 'Boxes of this same glass that are not in production.' : 'No box of this glass is free (none, or all in production): a new box will be created.';
        $('replStep').hidden = false; $('replOk').disabled = false;
    });
    document.getElementById('replaceModal').addEventListener('shown.bs.modal', function () { if ($('replPo').value.trim() && !data) find(); else $('replPo').focus(); });
    f.addEventListener('submit', function (e) { if (!$('replItem').value) { e.preventDefault(); fail('Pick the glass to make again.'); } });
})();
</script>
<script>
// Box notices are cut to one line: the full text shows on hover.
document.querySelectorAll('.gt-box > .gt-rush-tag, .gt-prio-tag, .gt-split-tag, .gt-box > .gt-due-tag, .gt-box-prodtag, .gt-box-rem, .gt-box-repl, .gt-box-pos').forEach(function (n) { n.title = n.textContent.trim(); });
</script>
<script>
// Green boxes: "Back from production" and "Close box" go through the admin code dialog.
document.addEventListener('DOMContentLoaded', function () {
    var m = document.getElementById('boxCodeModal'), f = document.getElementById('boxCodeForm');
    function open(btn) {
        f.action = btn.dataset.boxCode;
        document.getElementById('boxCodeTitle').textContent = btn.dataset.title;
        document.getElementById('boxCodeText').textContent = btn.dataset.text;
        document.getElementById('boxCodeOk').textContent = btn.dataset.label;
        document.getElementById('box_code').value = '';
        bootstrap.Modal.getOrCreateInstance(m).show();
    }
    document.querySelectorAll('[data-box-code]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.blocked) { window.alert(b.dataset.blocked); return; }   // glass already cut: not allowed
            m.querySelector('.alert') && m.querySelector('.alert').remove(); open(b);
        });
    });
    m.addEventListener('shown.bs.modal', function () { document.getElementById('box_code').focus(); });
    var again = m.dataset.open && document.querySelector('[data-box-code="' + m.dataset.open + '"]');
    if (again) open(again);
});
</script>
<script>
// The search box is left empty with the cursor in it, ready for the next scan
// (after a search and after "Add to production"; the order found stays on screen).
(function () { var i = document.getElementById('po'); i.value = ''; i.focus(); })();

// Box notes: the info icon shows the note, "Add note" / "Edit note" writes it (saved right away, the page stays).
(function () {
    var m = document.getElementById('noteModal'), text = document.getElementById('noteText'), err = document.getElementById('noteError'), box = null;
    if (!m) return;
    document.body.appendChild(m);
    function mode(edit) {
        document.getElementById('noteView').hidden = edit;
        document.getElementById('noteEditWrap').hidden = !edit;
        document.getElementById('noteEditBtn').hidden = edit;
        document.getElementById('noteSave').hidden = !edit;
    }
    function open(b, edit) {
        box = b; err.hidden = true;
        document.getElementById('noteBox').textContent = b.dataset.box;
        document.getElementById('noteView').textContent = b.dataset.note || '';
        text.value = b.dataset.note || '';
        mode(edit || !b.dataset.note);
        bootstrap.Modal.getOrCreateInstance(m).show();
        if (edit || !b.dataset.note) m.addEventListener('shown.bs.modal', function go() { m.removeEventListener('shown.bs.modal', go); text.focus(); });
    }
    document.querySelectorAll('.gt-box').forEach(function (b) {
        var info = b.querySelector('.gt-note-info'), edit = b.querySelector('.gt-note-edit');
        if (info) info.addEventListener('click', function (e) { e.stopPropagation(); open(b, false); });
        if (edit) edit.addEventListener('click', function () { open(b, true); });
    });
    document.getElementById('noteEditBtn').addEventListener('click', function () { mode(true); text.focus(); });
    document.getElementById('noteSave').addEventListener('click', function () {
        var btn = this, fd = new FormData(box.querySelector('.gt-send-opt'));
        fd.set('notes', text.value);
        btn.disabled = true;
        fetch(box.dataset.noteUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, error: 'The server answered with an error (HTTP ' + r.status + '). Check that this update and its cambios.sql are uploaded.' }; } }); })
            .then(function (d) {
                if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                if (!d.ok) { err.textContent = d.error; err.hidden = false; return; }
                box.dataset.note = d.notes;
                var info = box.querySelector('.gt-note-info');
                info.hidden = !d.notes; info.title = 'Note: ' + d.notes;
                box.querySelector('.gt-note-edit span').textContent = d.notes ? 'Edit note' : 'Add note';
                bootstrap.Modal.getInstance(m).hide();
                if (window.GTToast) GTToast.show(d.message);
            })
            .catch(function () { err.textContent = 'Could not reach the server.'; err.hidden = false; })
            .finally(function () { btn.disabled = false; });
    });
})();

// Priority glass: open a box (not in production) in a window and check the glass that must be in the optimization.
(function () {
    var m = document.getElementById('prioModal'), rows = document.getElementById('prioRows'), err = document.getElementById('prioError'), box = null;
    if (!m) return;
    document.body.appendChild(m);
    function num(n) { return String(+(+n).toFixed(3)); }
    function count() {
        var on = rows.querySelectorAll('input:checked'), pcs = 0;
        on.forEach(function (c) { pcs += +c.dataset.qty; });
        document.getElementById('prioCount').textContent = on.length + ' glass' + (on.length === 1 ? '' : 'es') + ' · ' + pcs + ' pc' + (pcs === 1 ? '' : 's') + ' kept';
    }
    // pre: the glass to check (an order's glass, from Order deadlines → its box), marked "This PO" and shown first.
    function open(b, pre, po) {
        box = b; err.hidden = true; document.getElementById('prioReason').value = '';
        var rush = JSON.parse(b.dataset.rush || '[]'), prio = JSON.parse(b.dataset.priority || '[]');
        document.getElementById('prioBox').textContent = b.dataset.box;
        document.getElementById('prioGlass').textContent = b.dataset.glass;
        fillTargets(b);
        rows.textContent = '';
        // Line = the line number in the optimizer (same order as its piece list, "Lines: 43, 44" in its messages).
        JSON.parse(b.dataset.lines || '[]').forEach(function (l, n) {
            var tr = document.createElement('tr'), isRush = rush.indexOf(l[3]) !== -1;
            tr.innerHTML = '<td><input type="checkbox" class="form-check-input"></td><td class="text-end fw-semibold text-muted"></td><td><b></b></td><td></td><td class="text-end"></td><td class="small text-muted"></td>';
            tr.children[1].textContent = n + 1;
            var c = tr.querySelector('input'); c.value = l[3]; c.dataset.qty = l[2];
            var isPo = !!pre && pre.indexOf(l[3]) !== -1;
            // Nothing is checked by default (Super Rush neither): only the priority glass saved before and the PO's glass.
            c.checked = isPo || (!isRush && prio.indexOf(l[3]) !== -1); c.dataset.rush = isRush ? '1' : '';
            if (isPo) { tr.classList.add('is-po'); tr.title = 'Glass of ' + po; }
            if (isPo) tr.children[2].insertAdjacentHTML('beforeend', ' <span class="badge gt-po-badge">this PO</span>');
            tr.querySelector('b').textContent = l[3];
            if (isRush) tr.children[2].insertAdjacentHTML('beforeend', ' <span class="badge text-bg-danger">Super Rush</span>');
            tr.children[3].textContent = num(l[0]) + ' × ' + num(l[1]);
            tr.children[4].textContent = l[2];
            tr.children[5].textContent = l[4] || '';
            tr.classList.toggle('is-on', c.checked);
            c.addEventListener('change', function () { tr.classList.toggle('is-on', c.checked); count(); });
            tr.addEventListener('click', function (e) { if (e.target !== c && !c.disabled) { c.checked = !c.checked; c.dispatchEvent(new Event('change')); } });
            rows.appendChild(tr);
        });
        count();
        bootstrap.Modal.getOrCreateInstance(m).show();
        var first = rows.querySelector('tr.is-po');
        if (first) m.addEventListener('shown.bs.modal', function go() { m.removeEventListener('shown.bs.modal', go); first.scrollIntoView({ block: 'center' }); });
    }
    // Where "Move" sends the checked lines: a new box (purple, FROM this box) or another box of the same glass.
    // Boxes in production are listed but cannot be picked, with the reason. A Super Rush box takes only Super Rush glass.
    var target = document.getElementById('prioTarget'), targetHelp = document.getElementById('prioTargetHelp');
    function fillTargets(b) {
        var list = JSON.parse(b.dataset.moveTo || '[]'), ok = 0, off = [];
        target.textContent = '';
        var o = document.createElement('option'); o.value = ''; o.textContent = 'A new box (marked FROM ' + b.dataset.box + ')'; target.appendChild(o);
        list.forEach(function (x) {
            var o = document.createElement('option'); o.value = x[0]; o.dataset.box = x[1];
            o.textContent = x[1] + ' · ' + (x[2] ? x[2] + ', cannot take glass' : (x[3] ? 'Super Rush box, only Super Rush glass' : 'existing box of ' + b.dataset.glass));
            o.disabled = !!x[2];
            if (x[2]) off.push(x[1] + ' (' + x[2] + ')'); else ok++;
            target.appendChild(o);
        });
        target.value = '';
        targetHelp.textContent = !list.length ? 'There is no other box of this glass: the lines go into a new box.'
            : (ok ? ok + ' existing box' + (ok === 1 ? '' : 'es') + ' of this glass can take them.' : 'No existing box of this glass can take them.')
              + (off.length ? ' Not available: ' + off.join(', ') + '. A box in production cannot take more glass.' : '');
        targetChanged();
    }
    function targetChanged() {
        var o = target.options[target.selectedIndex];
        document.getElementById('prioMoveLabel').textContent = o && o.value ? 'Move to ' + o.dataset.box : 'Move to a new box';
        document.getElementById('prioReasonWrap').hidden = !!(o && o.value);
    }
    target.addEventListener('change', targetChanged);
    window.gtPrioOpen = open;
    document.querySelectorAll('.gt-prio-open').forEach(function (btn) { btn.addEventListener('click', function () { open(btn.closest('.gt-box')); }); });
    function all(on) { rows.querySelectorAll('input:not(:disabled)').forEach(function (c) { c.checked = on; c.dispatchEvent(new Event('change')); }); }
    document.getElementById('prioAll').addEventListener('click', function () { all(true); });
    document.getElementById('prioNone').addEventListener('click', function () { all(false); });
    function save(send) {
        var fd = new FormData(box.querySelector('.gt-send-opt')), btns = m.querySelectorAll('.modal-footer .btn');
        fd.delete('codes[]');
        // Super Rush is always kept in the optimizer already: it is not saved as priority.
        rows.querySelectorAll('input:checked:not(:disabled)').forEach(function (c) { if (!c.dataset.rush) fd.append('codes[]', c.value); });
        btns.forEach(function (x) { x.disabled = true; });
        fetch(box.dataset.priorityUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                if (!d.ok) { err.textContent = d.error; err.hidden = false; return; }
                box.dataset.priority = JSON.stringify(d.codes);
                var pcs = 0, tag = box.querySelector('.gt-prio-tag');
                JSON.parse(box.dataset.lines || '[]').forEach(function (l) { if (d.codes.indexOf(l[3]) !== -1) pcs += +l[2]; });
                tag.hidden = !d.codes.length;
                tag.querySelector('span').textContent = pcs + ' priority pc' + (pcs === 1 ? '' : 's') + ' · ' + d.codes.length + ' glass' + (d.codes.length === 1 ? '' : 'es');
                tag.title = tag.textContent.trim();
                bootstrap.Modal.getInstance(m).hide();
                GTToast.show(d.message);
                if (send) box.querySelector('.gt-send-opt').dispatchEvent(new Event('submit', { cancelable: true }));
            })
            .catch(function () { err.textContent = 'Could not reach the server.'; err.hidden = false; })
            .finally(function () { btns.forEach(function (x) { x.disabled = false; }); });
    }
    document.getElementById('prioSave').addEventListener('click', function () { save(false); });
    // Move to a new box: the checked lines, Super Rush too (each line on its own, even from the same PO).
    document.getElementById('prioMove').addEventListener('click', function () {
        var picked = rows.querySelectorAll('input:checked:not(:disabled)'), rushN = 0, pcs = 0;
        if (!picked.length) { err.textContent = 'Check the glass lines to move.'; err.hidden = false; return; }
        picked.forEach(function (c) { if (c.dataset.rush) rushN++; });
        picked.forEach(function (c) { pcs += +c.dataset.qty; });
        var b = box, m2 = bootstrap.Modal.getInstance(m), to = target.options[target.selectedIndex], into = to && to.value ? to.value : '', dest = into ? to.dataset.box : 'a new box';
        m2.hide();
        GTConfirm.ask({ title: 'Move ' + picked.length + ' line' + (picked.length === 1 ? '' : 's') + ' to ' + dest + '?', text: pcs + ' piece' + (pcs === 1 ? '' : 's') + ' of ' + b.dataset.box + ' go into ' + (into ? 'the existing box ' + dest + ' (' + b.dataset.glass + ')' : 'a new box of ' + b.dataset.glass) + '.' + (rushN ? ' ' + rushN + ' of them ' + (rushN === 1 ? 'is' : 'are') + ' Super Rush and ' + (rushN === 1 ? 'keeps its' : 'keep their') + ' Super Rush mark there.' : '') + ' Send both boxes to the optimizer again.', confirmLabel: 'Move lines', danger: false, icon: 'bi-box-arrow-right' })
            .then(function (yes) {
                if (!yes) { m2.show(); return; }
                var fd = new FormData(b.querySelector('.gt-send-opt'));
                picked.forEach(function (c) { fd.append('codes[]', c.value); });
                fd.append('reason', into ? '' : document.getElementById('prioReason').value);
                if (into) fd.append('into', into);
                // A problem is shown in its own message (the window's error line sits below a long list, out of sight).
                var fail = function (t) {
                    err.textContent = t; err.hidden = false;
                    GTConfirm.ask({ title: 'The lines were not moved', text: t, confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle', hideCancel: true })
                        .then(function () { m2.show(); });
                };
                fetch(b.dataset.priorityUrl.replace(/priority$/, 'new-box'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, error: 'The server answered with an error (HTTP ' + r.status + '). Check that this package and its cambios.sql are uploaded.' }; } }); })
                    .then(function (d) {
                        if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                        if (!d.ok) { fail(d.error); return; }
                        location.reload();
                    })
                    .catch(function () { fail('Could not reach the server.'); });
            });
    });
    document.getElementById('prioSend').addEventListener('click', function () { save(true); });
})();

// Send to optimizer: fill the optimizer with the box (width x height x qty x glass code) and run it.
(function () {
    var frame = document.getElementById('optFrame'), loaded = document.getElementById('optLoaded');
    // The optimizer opens in a window over the boxes, and closes with Close, Esc or a click outside it.
    var modal = document.getElementById('optModal'), backdrop = document.getElementById('optBackdrop');
    function openOpt() { modal.classList.add('is-open'); backdrop.classList.add('is-open'); document.documentElement.classList.add('gt-opt-lock'); }
    function closeOpt() { modal.classList.remove('is-open'); backdrop.classList.remove('is-open'); document.documentElement.classList.remove('gt-opt-lock'); }
    document.getElementById('optClose').addEventListener('click', closeOpt);
    backdrop.addEventListener('click', closeOpt);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('is-open') && !document.querySelector('.modal.show')) closeOpt(); });
    frame.addEventListener('load', function () {
        try { frame.contentDocument.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !frame.contentDocument.querySelector('dialog[open]')) closeOpt(); }); } catch (e) {}
    });
    // The optimizer page is loaded only when it is first needed (Send to optimizer), then kept.
    function whenReady(cb) {
        var d = null;
        try { d = frame.contentDocument; } catch (e) {}
        if (frame.getAttribute('src') && d && d.readyState === 'complete' && d.getElementById('piecesInput')) { cb(); return; }
        frame.addEventListener('load', cb, { once: true });
        if (!frame.getAttribute('src')) {
            // First time: the optimizer page takes a moment to load.
            if (window.GTBusy) { GTBusy.start('Loading the optimizer…'); frame.addEventListener('load', GTBusy.done, { once: true }); }
            frame.src = frame.dataset.src;
        }
    }
    function oops(m) { GTConfirm.ask({ title: 'Send to optimizer', text: m, confirmLabel: 'OK', danger: false, icon: 'bi-exclamation-triangle', hideCancel: true }); }
    function num(n) { return String(+(+n).toFixed(3)); }
    function fill(box) {
        var w = frame.contentWindow, d = frame.contentDocument;
        if (!d || !d.getElementById('piecesInput')) return false;
        function set(id, value, ev) { var el = d.getElementById(id); if (!el) return; el.value = value; el.dispatchEvent(new w.Event(ev || 'input', { bubbles: true })); }
        var tab = d.getElementById('generatorTab'); if (tab && tab.getAttribute('aria-selected') !== 'true') tab.click();
        // Our measures are in inches.
        if (d.getElementById('inputUnit').value !== 'in') set('inputUnit', 'in', 'change');
        // Laminate preset that matches the glass thickness (5/16", 7/16", 9/16").
        var thick = box.dataset.thickness || '', lam = thick.replace(/["″\s]/g, ''), sel = d.getElementById('laminate');
        if (lam && sel && sel.querySelector('option[value="' + lam + '"]')) set('laminate', lam, 'change');
        set('name', box.dataset.box);
        // Yield filter in the optimizer: the pieces of the sheets below the % go into a new box of this glass,
        // and this box (with only the good sheets' pieces) is sent to the optimizer again.
        w.gtOnYieldSplit = function (s) {
            // Super Rush and priority glass always stay in the optimizer: only the other pieces of those sheets move.
            var rush = JSON.parse(box.dataset.rush || '[]').concat(JSON.parse(box.dataset.priority || '[]')), kept = s.kept || 0;
            Object.keys(s.codes).forEach(function (c) { if (rush.indexOf(c) !== -1) { kept += s.codes[c]; s.pieces -= s.codes[c]; delete s.codes[c]; } });
            if (!Object.keys(s.codes).length) { oops('Every piece on those sheets is Super Rush or priority glass: it always stays in ' + box.dataset.box + '.'); return; }
            var pcs = s.pieces + ' piece' + (s.pieces === 1 ? '' : 's'), sh = s.lowSheets + ' sheet' + (s.lowSheets === 1 ? '' : 's');
            GTConfirm.ask({ title: 'Move low-yield sheets to a new box?', text: pcs + ' on ' + sh + ' below ' + s.min + '% go into a new box of ' + box.dataset.glass + ', to optimize later. ' + box.dataset.box + ' keeps the pieces of ' + s.keptSheets + ' sheet' + (s.keptSheets === 1 ? '' : 's') + (kept ? ' and its ' + kept + ' Super Rush / priority piece' + (kept === 1 ? '' : 's') : '') + ' and is optimized again.', confirmLabel: 'Move pieces', danger: false, icon: 'bi-funnel' })
                .then(function (yes) {
                    if (!yes) return;
                    var f = box.querySelector('.gt-send-opt'), fd = new FormData(f);
                    fd.append('min', s.min);
                    Object.keys(s.codes).forEach(function (c) { fd.append('codes[' + c + ']', s.codes[c]); });
                    fetch(f.action.replace(/optimizer$/, 'split'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                            if (!d.ok) { oops(d.error); return; }
                            try { sessionStorage.setItem('gtReoptimize', JSON.stringify({ box: box.dataset.box, min: s.min })); } catch (e) {}
                            location.reload();
                        })
                        .catch(function () { oops('Could not reach the server.'); });
                });
        };
        set('materialCode', thick);
        // Glass that always stays (Super Rush + priority): the optimizer places it on the first sheets, draws it in
        // amber and leaves it out of the pieces the yield filter moves.
        w.gtKeep = JSON.parse(box.dataset.rush || '[]').concat(JSON.parse(box.dataset.priority || '[]'));
        // Super Rush glass of this box: the optimizer shows in red the sheets (plan tabs) and pieces that have it.
        w.gtRush = JSON.parse(box.dataset.rush || '[]');
        // Settings → Optimizer: cutting pattern, minimum strip (0 or empty sends 0.590), margins, rotation, processes,
        // LE, labels, view and output unit. Each value can still be changed in the optimizer for this box.
        var opt = <?= json_encode(\App\Libraries\OptimizerSettings::forOptimizer()) ?>;
        Object.keys(opt).forEach(function (id) {
            var el = d.getElementById(id); if (!el) return;
            if (el.type === 'checkbox') { if (el.checked !== opt[id]) { el.checked = opt[id]; el.dispatchEvent(new w.Event('change', { bubbles: true })); } }
            else set(id, opt[id], el.tagName === 'SELECT' ? 'change' : 'input');
        });
        set('order', box.dataset.po);
        // XOPT of this box (Download file → XOPT): the same file as the box's XOPT button.
        w.gtXoptUrl = box.querySelector('.gt-send-opt').action.replace(/optimizer$/, 'xopt');
        // PO of each glass, so the export preview shows only the PO the piece belongs to.
        w.gtPoByCode = {}; JSON.parse(box.dataset.lines).forEach(function (l) { if (l[4]) w.gtPoByCode[l[3]] = l[4]; });
        // What the printed sheets say about the sheet: glass, Glass Sheet size, supplier and stock.
        w.gtSheetInfo = { glass: box.dataset.glass, desc: box.dataset.glassDesc || '', sheets: {} };
        // Leftovers this size or bigger are saved in Remnants (Settings minimum, as RemnantModel::fromPlans).
        w.gtCodeType = <?= json_encode(\App\Libraries\Barcode::type()) ?>;   // Settings → Printed codes
        <?php [$remW, $remH] = \App\Libraries\OptimizerSettings::remnantMin(); ?>
        w.gtRemMin = <?= json_encode(['w' => $remW, 'h' => $remH]) ?>;   // Settings → Optimizer → Remnants
        // Remnants already saved from this box (plan no, w, h, code): the export shows their code and QR.
        w.gtBoxRems = JSON.parse(box.dataset.savedRems || '[]');
        JSON.parse(box.dataset.sheets || '[]').forEach(function (s) { w.gtSheetInfo.sheets[s[0]] = { w: s[1], h: s[2], qty: s[3], supplier: s[4] }; });
        set('piecesInput', JSON.parse(box.dataset.lines).map(function (l) { return num(l[0]) + ' x ' + num(l[1]) + ' x ' + l[2] + ' x ' + l[3]; }).join('\n'));
        // Glass Sheets of the same glass: picking one puts its size in "Ancho/Alto de plancha".
        // Only sheets with stock are offered (Super Rush too); a sheet at 0 in stock is never listed.
        var pick = d.getElementById('sheetPick'), allSheets = JSON.parse(box.dataset.sheets || '[]');
        var sheets = allSheets.filter(function (s) { return (+s[3] || 0) > 0; });
        var noStock = allSheets.filter(function (s) { return (+s[3] || 0) <= 0; });
        if (pick) {
            pick.textContent = '';
            if (!sheets.length) pick.add(new w.Option((noStock.length ? 'No Glass Sheets in stock for ' : 'No Glass Sheets for ') + box.dataset.glass + ' (manual size)', ''));
            sheets.forEach(function (s) {
                var o = new w.Option(num(s[1]) + ' x ' + num(s[2]) + ' in · ' + s[3] + ' in stock' + (s[4] ? ' · ' + s[4] : ''), String(s[0]));
                o.dataset.w = s[1]; o.dataset.h = s[2];
                pick.add(o);
            });
        }
        // Remnants of the same glass that can take pieces of this box: listed in the sheet picker and recommended above.
        var rems = JSON.parse(box.dataset.remnants || '[]'), remBox = document.getElementById('optRem');
        remBox.hidden = !rems.length; remBox.textContent = ''; remBox.style.cssText = '';
        if (pick && rems.length) {
            var grp = d.createElement('optgroup'); grp.label = 'Remnants (same glass)';
            rems.forEach(function (r, i) {
                var o = new w.Option((i === 0 ? '★ ' : '') + r.code + ' · ' + num(r.w) + ' x ' + num(r.h) + ' in · fits ' + (r.fits >= r.total ? 'all ' + r.total : r.fits + ' of ' + r.total) + ' pcs' + (r.where ? ' · ' + r.where : ''), 'r' + r.id);
                o.dataset.w = r.w; o.dataset.h = r.h; grp.appendChild(o);
                w.gtSheetInfo.sheets['r' + r.id] = { w: r.w, h: r.h, qty: r.qty, supplier: 'Remnant ' + r.code };
            });
            pick.appendChild(grp);
            var best = rems[0], msg = document.createElement('span');
            msg.innerHTML = '<i class="bi bi-lightbulb me-1"></i>Recommended remnant: <b></b> · ' + num(best.w) + '" × ' + num(best.h) + '" · ' + (best.fits >= best.total ? 'all ' + best.total + ' pieces fit' : 'only ' + best.fits + ' of ' + best.total + ' pieces fit, the rest need another sheet') + (best.where ? ' · ' + best.where : '');
            msg.querySelector('b').textContent = best.code;
            var use = document.createElement('button'); use.type = 'button'; use.className = 'btn btn-gt btn-sm'; use.textContent = 'Use ' + best.code;
            use.onclick = function () { pick.value = 'r' + best.id; pick.dispatchEvent(new w.Event('change', { bubbles: true })); };
            remBox.append(msg, use);
        }
        // Every Glass Sheet of this glass is at 0 in stock: say so instead of an empty list.
        if (pick && !sheets.length && noStock.length) {
            var none = document.createElement('span');
            none.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i><b>No Glass Sheet in stock for this glass</b> (' + noStock.map(function (s) { return num(s[1]) + ' × ' + num(s[2]) + ' in'; }).join(', ') + ' at 0). '
                + (rems.length ? 'Use a remnant, type' : 'Type') + ' the sheet size by hand or add stock in Glass Sheets.';
            none.style.color = '#b45309';
            if (rems.length) { remBox.style.flexWrap = 'wrap'; none.style.flexBasis = '100%'; remBox.insertBefore(none, remBox.firstChild); }
            else { remBox.appendChild(none); remBox.hidden = false; remBox.style.cssText = 'background:rgba(245,158,11,.12);border-color:rgba(245,158,11,.45)'; }
        }
        if (pick && sheets.length) { pick.selectedIndex = 0; pick.dispatchEvent(new w.Event('change', { bubbles: true })); }
        else if (pick && rems.length) { pick.value = 'r' + rems[0].id; pick.dispatchEvent(new w.Event('change', { bubbles: true })); }
        else d.getElementById('buildBtn').click();
        // Download file in the export preview moves the exported glasses to "In production".
        var form = box.querySelector('.gt-send-opt');
        w.gtOnExported = function (codes, sheets, plan) {
            var fd = new FormData(form); codes.forEach(function (c) { fd.append('codes[]', c); }); if (sheets) fd.append('sheets', sheets);
            // Which pieces make up each sheet, so cutting them all takes the sheet from Glass Sheets.
            if (plan) { fd.append('plans', JSON.stringify(plan.plans || [])); fd.append('sheet_id', plan.sheetId || ''); }
            fetch(form.action.replace(/optimizer$/, 'exported'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                    if (d.ok) location.reload();
                    else if (d.error) oops(d.error);
                })
                .catch(function () { oops('The file was downloaded, but the status could not be updated.'); });
        };
        loaded.textContent = '· ' + box.dataset.box;
        // The box's glass combination next to its number (5/16" · Ann · Clear PVB · Grey / Clear).
        var gName = document.getElementById('optGlassName');
        if (gName) { gName.textContent = box.dataset.glass ? '· ' + box.dataset.glass : ''; gName.hidden = !box.dataset.glass; }
        return true;
    }
    document.querySelectorAll('.gt-send-opt').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var box = form.closest('.gt-box');
            openOpt();
            whenReady(function () { if (!fill(box)) oops('The optimizer could not be loaded. Try again in a moment.'); });
            fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                    if (!d.ok) { oops(d.error); return; }
                    var s = box.querySelector('.gt-box-sent'); s.hidden = false; s.querySelector('span').textContent = d.sent;
                    GTToast.show(d.message);
                })
                .catch(function () { oops('Could not reach the server.'); });
        });
    });
    // Open optimizer (admins): the same window with no box. Whatever a box left behind (its pieces, sheets and the
    // hooks that mark glass in production or move pieces) is cleared, so nothing done here touches a box.
    var free = document.getElementById('optOpenFree');
    if (free) free.addEventListener('click', function () {
        openOpt();
        whenReady(function () {
            var w = frame.contentWindow, d = frame.contentDocument;
            if (!d || !d.getElementById('piecesInput')) { oops('The optimizer could not be loaded. Try again in a moment.'); return; }
            ['gtOnYieldSplit', 'gtXoptUrl', 'gtPoByCode', 'gtSheetInfo', 'gtBoxRems', 'gtOnExported', 'gtKeep', 'gtRush'].forEach(function (k) { w[k] = undefined; });
            w.gtCodeType = <?= json_encode(\App\Libraries\Barcode::type()) ?>;
            <?php [$remW, $remH] = \App\Libraries\OptimizerSettings::remnantMin(); ?>
            w.gtRemMin = <?= json_encode(['w' => $remW, 'h' => $remH]) ?>;
            function set(id, value, ev) { var el = d.getElementById(id); if (!el) return; el.value = value; el.dispatchEvent(new w.Event(ev || 'input', { bubbles: true })); }
            var tab = d.getElementById('generatorTab'); if (tab && tab.getAttribute('aria-selected') !== 'true') tab.click();
            if (d.getElementById('inputUnit').value !== 'in') set('inputUnit', 'in', 'change');
            var opt = <?= json_encode(\App\Libraries\OptimizerSettings::forOptimizer()) ?>;
            Object.keys(opt).forEach(function (id) {
                var el = d.getElementById(id); if (!el) return;
                if (el.type === 'checkbox') { if (el.checked !== opt[id]) { el.checked = opt[id]; el.dispatchEvent(new w.Event('change', { bubbles: true })); } }
                else set(id, opt[id], el.tagName === 'SELECT' ? 'change' : 'input');
            });
            var pick = d.getElementById('sheetPick');
            if (pick) { pick.textContent = ''; pick.add(new w.Option('Manual size', '')); }
            set('name', 'CORTE001'); set('order', ''); set('materialCode', ''); set('piecesInput', '');
            var rem = document.getElementById('optRem'); rem.hidden = true; rem.textContent = '';
            loaded.textContent = '· no box';
            var gName = document.getElementById('optGlassName'); if (gName) { gName.textContent = ''; gName.hidden = true; }
        });
    });
    // After the yield filter moved pieces out, the box that kept the good sheets goes back into the optimizer.
    var again = null;
    try { again = JSON.parse(sessionStorage.getItem('gtReoptimize') || 'null'); sessionStorage.removeItem('gtReoptimize'); } catch (e) {}
    var againBox = again && Array.prototype.find.call(document.querySelectorAll('.gt-box'), function (b) { return b.dataset.box === again.box; });
    if (againBox) {
        var go = function () {
            againBox.querySelector('.gt-send-opt').dispatchEvent(new Event('submit', { cancelable: true }));
            whenReady(function () {   // runs after the box is filled
                var d = frame.contentDocument, sel = d && d.getElementById('yieldMin');
                if (sel) { sel.value = String(again.min); sel.dispatchEvent(new frame.contentWindow.Event('change', { bubbles: true })); }
            });
        };
        go();
    }
})();
</script>
<style>
/* Process Orders shows the order search and the boxes; the optimizer opens over them ("Send to optimizer"). */
.gt-proc-work { grid-template-columns: minmax(0, 1fr); }
/* Centered, about 88% of the window (at most 1500 px wide), with the page visible around it. */
.gt-opt-modal { position: fixed !important; top: 50% !important; left: 50%; width: min(1500px, 88vw); height: 86vh; z-index: 1055; translate: -50% -50%; margin: 0; box-shadow: 0 20px 60px rgba(14, 28, 41, .35);
    visibility: hidden; opacity: 0; pointer-events: none; transform: scale(.985); transition: opacity .15s, transform .15s, visibility 0s .15s; }
.gt-opt-modal.is-open { visibility: visible !important; opacity: 1 !important; pointer-events: auto !important; transform: none; transition: opacity .15s, transform .15s; }
.gt-opt-modal iframe { flex: 1; height: auto !important; min-height: 0 !important; }
.gt-opt-backdrop { position: fixed; inset: 0; z-index: 1054; background: rgba(14, 28, 41, .45); display: none; }
.gt-opt-backdrop.is-open { display: block !important; }
html.gt-opt-lock, html.gt-opt-lock body { overflow: hidden; }
/* Boxes: every card the same size, whatever its glass. The glass list takes the room left (scrolls when long);
   notices (Super Rush, In production, sent) make the list shorter, never the card taller; buttons sit at the bottom. */
.gt-box-grid { grid-template-columns: repeat(auto-fill, minmax(min(100%, 400px), 1fr)); align-items: start; gap: 14px; }
/* At least 340 px; taller when its tags and buttons need it, so everything stays inside the box. */
.gt-box { padding: 14px 18px; gap: 7px; height: auto; min-height: var(--gt-box-h, 340px); }
/* All open boxes as tall as the tallest one (set by the script below); while measuring, each takes its own height. */
.gt-box-grid.is-measuring .gt-box { min-height: 0; }
/* Box note: blue info icon next to the box number (click → the note). */
.gt-note-info { border: 0; background: none; padding: 0 2px; color: #0d6efd; font-size: 1.05rem; line-height: 1; vertical-align: middle; cursor: pointer; }
.gt-note-info:hover { color: #0a58ca; transform: scale(1.1); }
.gt-note-view { white-space: pre-wrap; word-break: break-word; font-size: .95rem; background: #f6f9fc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; min-height: 60px; }
[data-bs-theme="dark"] .gt-note-view { background: #1d2a36; border-color: #2c3d4e; }
.gt-box > * { flex-shrink: 0; }
.gt-box > .gt-box-dat { flex: 1 1 0; min-height: 0; max-height: 220px; }
.gt-box-actions { margin-top: auto; gap: 6px; }
.gt-box > .gt-box-dat { min-height: 48px; }
/* Notices take one line each (full text on hover), so the glass list keeps at least two lines. */
.gt-box > .gt-rush-tag, .gt-box-prodtag, .gt-box-closedtag, .gt-box-sent, .gt-box-rem, .gt-box-repl, .gt-box-pos { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gt-box > .gt-rush-tag, .gt-box-prodtag, .gt-box-closedtag { padding: 4px 9px; font-size: .76rem; }
.gt-box-prod .gt-box-sent { display: none; }   /* "In production since" already says it */
.gt-box-actions .btn { padding: 4px 10px; font-size: .8rem; }
/* Collapsible boxes: a collapsed box shows only its header (number, glass, pieces). */
.gt-boxes-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 6px 0 14px; }
/* The buttons are taller than the title: keep the space below the head row, not inside the title. */
.gt-boxes-head .gt-proc-h { margin: 0; }
.gt-boxes-tools { display: flex; flex-wrap: wrap; gap: 8px; }
.gt-boxes-filter { width: auto; max-width: 340px; }
.gt-use-rem { display: flex; gap: 6px; margin: 0 18px 0 10px; }
.gt-box.is-glass-hidden { display: none !important; }
.gt-box header .gt-box-title { flex: 1; min-width: 0; }
.gt-box-toggle { border: 0; background: none; padding: 2px 4px; margin: -2px 0 0 -6px; color: #64768a; line-height: 1; }
.gt-box-toggle i { display: inline-block; transition: transform .15s; }
.gt-box.is-collapsed { align-self: start; gap: 0; padding-top: 12px; padding-bottom: 12px; height: auto; min-height: 0; }
.gt-box.is-collapsed > :not(header) { display: none !important; }
.gt-box.is-collapsed .gt-box-toggle i { transform: rotate(-90deg); }
.gt-box.is-collapsed header { cursor: pointer; }
.gt-box-count .gt-box-age { margin-top: 2px; font-weight: 600; color: #0f6e8c; }
.gt-box-count .gt-box-age.is-old { color: #b42318; }
/* Super Rush: red box, pill next to the number and the deadline. */
.gt-box.gt-box-rush { border-color: #e5484d; box-shadow: 0 0 0 2px #e5484d inset, 0 10px 26px rgba(229,72,77,.15); }
.gt-rush-pill { display: inline-flex; align-items: center; gap: 3px; margin-left: 6px; padding: 2px 8px; border-radius: 999px; background: #e5484d; color: #fff; font-size: .7rem; font-weight: 800; letter-spacing: .03em; vertical-align: middle; }
.gt-rush-tag { font-size: .8rem; font-weight: 700; color: #b42318; background: #fde4e1; border-radius: 8px; padding: 6px 10px; }
.gt-rush-tag.is-late { color: #fff; background: #c0392b; }
/* Priority glass (box → "Priority glass"): amber tag on the box, checked rows in its window. */
.gt-prio-tag { font-size: .76rem; font-weight: 700; color: #8a5a00; background: #fff3cd; border-radius: 8px; padding: 4px 9px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gt-prio-table tbody tr { cursor: pointer; }
/* Box made with "Move to a new box": purple pill next to its number and a tag with the box it came from and why. */
.gt-split-pill { display: inline-flex; align-items: center; gap: 3px; margin-left: 6px; padding: 2px 8px; border-radius: 999px; background: #6d28d9; color: #fff; font-size: .7rem; font-weight: 800; letter-spacing: .03em; vertical-align: middle; }
.gt-split-tag { font-size: .76rem; font-weight: 700; color: #5b21b6; background: #ede9fe; border-radius: 8px; padding: 4px 9px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gt-box.gt-box-split:not(.gt-box-rush):not(.gt-box-prod) { border-color: #8b5cf6; box-shadow: 0 0 0 2px #8b5cf6 inset; }
.gt-prio-table tbody tr.is-on td { background: #fff8e1; }
/* Deadlines of regular orders (Settings → Lead times): grey on time, amber due soon, red overdue. */
.gt-due-tag { font-size: .78rem; font-weight: 700; border-radius: 8px; padding: 4px 9px; color: #42566b; background: #eef3f9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gt-due-tag.is-soon { color: #92400e; background: #fef3c7; }
.gt-due-tag.is-late { color: #fff; background: #c0392b; }
.gt-proc-hit .gt-due-tag { margin-top: 6px; display: inline-block; }
/* The order found sits next to the search at the search's height: wider instead of taller. */
.gt-proc-row > .gt-proc-hit { flex: 1 1 560px; max-width: 900px; padding: 14px 18px; gap: 8px; align-self: stretch; justify-content: center; }
.gt-proc-hit .gt-proc-hit-head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; }
.gt-proc-hit .gt-proc-hit-head .gt-proc-num { font-size: 1.15rem; }
.gt-proc-hit .gt-proc-hit-head .gt-rush-tag, .gt-proc-hit .gt-proc-hit-head .gt-due-tag { margin-top: 0; }
.gt-proc-hit .gt-proc-po { font-size: .9rem; }
.gt-proc-hit-body { display: flex; align-items: center; gap: 16px; }
.gt-proc-hit-body .gt-proc-hit-info { flex: 1 1 auto; min-width: 0; grid-template-columns: auto minmax(0, 1fr) auto minmax(0, 1fr); gap: 3px 12px; font-size: .85rem; }
.gt-proc-hit-body .gt-proc-hit-info dd { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gt-proc-hit-body form { flex: 0 0 auto; margin-top: 0; }
.gt-proc-hit-body form .btn { width: auto !important; white-space: nowrap; padding: 10px 18px; }
@media (max-width: 760px) { .gt-proc-hit-body { flex-direction: column; align-items: stretch; } .gt-proc-hit-body .gt-proc-hit-info { grid-template-columns: auto 1fr; } .gt-proc-hit-body form .btn { width: 100% !important; } }
/* Boxes on the left, Order deadlines on the right (stacked on narrow screens). */
.gt-proc-split { display: grid; grid-template-columns: minmax(0, 1fr) minmax(460px, 580px); gap: 18px; align-items: start; }
.gt-proc-split.is-single { grid-template-columns: minmax(0, 1fr); }
.gt-proc-split > .gt-proc-main { min-width: 0; }
.gt-deadlines { position: sticky; top: 84px; display: flex; flex-direction: column; max-height: calc(100vh - 100px); overflow: hidden; padding: 14px 14px 12px; }
/* Every pending order in a box that fits the screen, with a thin modern scrollbar (no "Show more"). */
.gt-due-scroll { flex: 1 1 auto; min-height: 0; overflow-y: auto; overflow-x: hidden; overscroll-behavior: contain; border-radius: 10px; scrollbar-width: thin; scrollbar-color: rgba(23, 162, 184, .45) transparent; }
.gt-due-scroll::-webkit-scrollbar { width: 8px; }
.gt-due-scroll::-webkit-scrollbar-track { background: transparent; }
.gt-due-scroll::-webkit-scrollbar-thumb { background: rgba(23, 162, 184, .35); border-radius: 999px; border: 2px solid transparent; background-clip: padding-box; }
.gt-due-scroll:hover::-webkit-scrollbar-thumb { background-color: rgba(23, 162, 184, .6); }
.gt-due-total { flex: 0 0 auto; text-align: center; }
.gt-due-search { flex: 0 0 auto; position: relative; margin-bottom: 8px; }
.gt-due-search i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #7b8ea3; font-size: .85rem; pointer-events: none; }
.gt-due-search input { width: 100%; border: 1px solid #dbe4ee; border-radius: 10px; padding: 7px 10px 7px 32px; font-size: .84rem; background: #fff; outline: none; }
.gt-due-search input:focus { border-color: #17a2b8; box-shadow: 0 0 0 3px rgba(23, 162, 184, .15); }
[data-bs-theme="dark"] .gt-due-search input { background: #1d2a36; border-color: #2c3d4e; color: #e2e8f0; }
/* Boxes holding an order's glass: one chip per box with its status; click → Priority glass with the PO's glass checked. */
.gt-due-boxes { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
.gt-due-box { display: inline-flex; align-items: center; gap: 4px; border: 1px solid #cfe3ea; background: #f2fafc; color: #0e7490; border-radius: 8px; padding: 2px 7px; font-size: .7rem; line-height: 1.4; cursor: pointer; }
.gt-due-box:hover { border-color: #17a2b8; background: #e3f5f9; }
.gt-due-box span { font-weight: 600; opacity: .85; }
.gt-due-box em { font-style: normal; color: #64748b; }
.gt-due-box.is-closed { border-color: #e2d6f3; background: #f7f2fd; color: #6b21a8; }
.gt-due-box.is-prod { border-color: #bfe5c8; background: #effaf2; color: #15803d; }
.gt-due-box.is-done { border-color: #e2e8f0; background: #f1f5f9; color: #64748b; }
[data-bs-theme="dark"] .gt-due-box { background: #16313a; border-color: #23505c; color: #67e8f9; }
[data-bs-theme="dark"] .gt-due-box em { color: #94a3b8; }
.gt-prio-table tr.is-po td { background-color: rgba(23, 162, 184, .08); }
.gt-po-badge { background: #17a2b8; color: #fff; font-size: .62rem; }
.gt-prio-table tr.is-po td:first-child { box-shadow: inset 3px 0 0 #17a2b8; }
.gt-box.gt-box-flash { animation: gtBoxFlash 1.6s ease-out; }
@keyframes gtBoxFlash { 0%, 40% { box-shadow: 0 0 0 4px rgba(23, 162, 184, .55); } 100% { box-shadow: none; } }
.gt-due-filter { flex: 0 0 auto; display: flex; gap: 4px; padding: 3px; margin-bottom: 8px; border-radius: 10px; background: #eef3f9; }
.gt-due-filter button { flex: 1 1 0; border: 0; background: transparent; border-radius: 8px; padding: 5px 8px; font-size: .78rem; font-weight: 600; color: #42566b; white-space: nowrap; }
.gt-due-filter button span { display: inline-block; min-width: 20px; margin-left: 3px; padding: 0 6px; border-radius: 999px; background: rgba(66, 86, 107, .12); font-size: .7rem; }
.gt-due-filter button:hover { color: #0e7490; }
.gt-due-filter button.is-active { background: #fff; color: #0e7490; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
.gt-due-filter button.is-active span { background: rgba(23, 162, 184, .15); }
[data-bs-theme="dark"] .gt-due-filter { background: #1d2a36; }
[data-bs-theme="dark"] .gt-due-filter button { color: #b8c7d6; }
[data-bs-theme="dark"] .gt-due-filter button.is-active { background: #2a3a4a; color: #67e8f9; }
.gt-deadlines h2 { display: flex; align-items: center; flex-wrap: wrap; gap: 4px; }
.gt-due-table th { position: sticky; top: 0; background: var(--gt-card, #fff); z-index: 1; }
.gt-due-cust { display: block; max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.gt-due-table small { font-size: .72rem; }
.gt-due-table .gt-due-st { font-size: .62rem; padding: 2px 6px; margin-left: 2px; }
.gt-due-table .gt-rush-pill { font-size: .62rem; padding: 1px 6px; }
/* Order with every line already in a box: red "Ready in box" button and "In box" pill in Order deadlines. */
.btn.gt-ready-box:disabled { background: #e5484d; border-color: #e5484d; color: #fff; opacity: 1; box-shadow: none; }
.gt-inbox-pill { display: inline-flex; align-items: center; gap: 3px; margin-left: 2px; padding: 1px 6px; border-radius: 999px; background: #fdecec; color: #c62828; border: 1px solid #f5b5b5; font-size: .62rem; font-weight: 700; vertical-align: middle; }
@media (max-width: 1199px) { .gt-proc-split { grid-template-columns: minmax(0, 1fr); } .gt-deadlines { position: static; max-height: none; } .gt-due-scroll { max-height: 70vh; } }
.gt-due-count { display: inline-block; margin-left: 6px; padding: 1px 9px; border-radius: 999px; font-size: .72rem; font-weight: 800; vertical-align: middle; }
.gt-due-count.is-late { color: #fff; background: #c0392b; }
.gt-due-count.is-soon { color: #92400e; background: #fef3c7; }
.gt-due-table td, .gt-due-table th { vertical-align: middle; font-size: .84rem; }
.gt-due-table tr.is-late td { background: rgba(192, 57, 43, .08); }
.gt-due-table tr.is-late .gt-due-left { color: #c0392b; font-weight: 800; }
.gt-due-table tr.is-soon td { background: rgba(245, 158, 11, .1); }
.gt-due-table tr.is-soon .gt-due-left { color: #b45309; font-weight: 800; }
[data-bs-theme="dark"] .gt-due-tag { background: #1d2a36; color: #b8c7d6; }
[data-bs-theme="dark"] .gt-due-tag.is-soon { background: #3a2c10; color: #fcd34d; }
[data-bs-theme="dark"] .gt-due-tag.is-late { background: #c0392b; color: #fff; }
.gt-proc-hit .gt-rush-tag { margin-top: 6px; display: inline-block; }
[data-bs-theme="dark"] .gt-rush-tag { background: #3a1716; color: #ff9b94; }
[data-bs-theme="dark"] .gt-rush-tag.is-late { background: #c0392b; color: #fff; }
/* Optimizer window title: the box's glass combination after its number. */
.gt-opt-glass { color: #334155; font-weight: 600; }
/* Priority glass: the "Move the checked lines to" box picker, at the top of the window. */
.gt-prio-target { background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 10px; padding: 8px 10px; }
/* Loading: while something of Process Orders is working (saving, moving, sending, reloading) a spinner covers the
   page and clicks are held, so nothing is done twice. */
.gt-busy { position: fixed; inset: 0; z-index: 2100; display: none; align-items: center; justify-content: center; background: transparent; cursor: progress; }
.gt-busy.is-on { display: flex; }
.gt-busy.is-shown { background: rgba(15, 23, 42, .28); }
.gt-busy-card { display: none; align-items: center; gap: 12px; background: #fff; color: #0f172a; border-radius: 14px; padding: 14px 22px; box-shadow: 0 10px 30px rgba(15, 23, 42, .25); font-weight: 600; }
.gt-busy.is-shown .gt-busy-card { display: flex; }
.gt-busy-card .spinner-border { width: 1.6rem; height: 1.6rem; color: #0e7490; }
</style>
<script>
// Collapsible boxes, remembered in this browser by box number.
(function () {
    var KEY = 'gtBoxCollapsed', all = document.querySelectorAll('.gt-box'), btn = document.getElementById('boxesToggle'), shut = [];
    try { shut = JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) {}
    function save() { try { localStorage.setItem(KEY, JSON.stringify(shut)); } catch (e) {} }
    function label() {
        if (!btn) return;
        var any = Array.prototype.some.call(all, function (b) { return !b.classList.contains('is-collapsed'); });
        btn.innerHTML = any ? '<i class="bi bi-arrows-collapse me-1"></i>Collapse all' : '<i class="bi bi-arrows-expand me-1"></i>Expand all';
    }
    function set(box, closed) {
        box.classList.toggle('is-collapsed', closed);
        box.querySelector('.gt-box-toggle').setAttribute('aria-expanded', closed ? 'false' : 'true');
        shut = shut.filter(function (n) { return n !== box.dataset.box; });
        if (closed) shut.push(box.dataset.box);
    }
    all.forEach(function (box) {
        set(box, shut.indexOf(box.dataset.box) !== -1);
        box.querySelector('header').addEventListener('click', function (e) {
            if (e.target.closest('a, form') || (e.target.closest('button') && !e.target.closest('.gt-box-toggle'))) return;
            set(box, !box.classList.contains('is-collapsed')); save(); label();
        });
    });
    // Boxes that no longer exist are forgotten.
    shut = shut.filter(function (n) { return document.querySelector('.gt-box[data-box="' + n + '"]'); }); save(); label();
    if (btn) btn.addEventListener('click', function () {
        var close = Array.prototype.some.call(all, function (b) { return !b.classList.contains('is-collapsed'); });
        all.forEach(function (b) { set(b, close); }); save(); label();
    });
})();

// Use remnants: opens the print of the chosen box (each piece with the remnant it can be cut from) in a new tab.
(function () {
    var sel = document.getElementById('useRemBox'), btn = document.getElementById('useRemGo');
    if (!sel || !btn) return;
    btn.addEventListener('click', function () {
        if (sel.value) window.open(btn.dataset.url.replace('__ID__', encodeURIComponent(sel.value)), '_blank');
    });
})();

// Glass filter: only the boxes of the chosen glass description ("All glass" shows every box). Remembered in this browser.
(function () {
    var sel = document.getElementById('boxesGlassFilter'), KEY = 'gtBoxGlassFilter';
    if (!sel) return;
    function apply(v) {
        document.querySelectorAll('.gt-box').forEach(function (b) { b.classList.toggle('is-glass-hidden', v !== '' && b.dataset.glass !== v); });
    }
    var saved = '';
    try { saved = localStorage.getItem(KEY) || ''; } catch (e) {}
    if (saved && Array.prototype.some.call(sel.options, function (o) { return o.value === saved; })) sel.value = saved;
    apply(sel.value);
    sel.addEventListener('change', function () { apply(sel.value); try { localStorage.setItem(KEY, sel.value); } catch (e) {} });
    // A box picked from Order deadlines that the filter hides: show all the boxes again so it can be seen.
    document.addEventListener('click', function (e) {
        var chip = e.target.closest && e.target.closest('.gt-due-box');
        if (!chip) return;
        var art = document.querySelector('.gt-box[data-box-id="' + chip.dataset.boxId + '"]');
        if (art && art.classList.contains('is-glass-hidden')) { sel.value = ''; apply(''); try { localStorage.setItem(KEY, ''); } catch (e2) {} }
    }, true);
})();

// Every open box the same size: the height of the tallest one (its buttons at the bottom, its glass list fills the rest).
(function () {
    var grid = document.querySelector('.gt-box-grid'), busy = false;
    if (!grid) return;
    function equalize() {
        busy = true;
        // While measuring, the grid keeps its height and the scroll stays where it was (no jump back up near the bottom).
        var x = window.scrollX, y = window.scrollY;
        grid.style.minHeight = grid.offsetHeight + 'px';
        grid.classList.add('is-measuring');
        var h = 0;
        grid.querySelectorAll('.gt-box:not(.is-collapsed)').forEach(function (b) { h = Math.max(h, b.offsetHeight); });
        grid.classList.remove('is-measuring');
        grid.style.setProperty('--gt-box-h', Math.max(h, 340) + 'px');
        grid.style.minHeight = '';
        if (window.scrollY !== y) window.scrollTo(x, y);
        busy = false;
    }
    var t;
    function later() { clearTimeout(t); t = setTimeout(equalize, 60); }
    equalize();
    window.addEventListener('load', equalize);
    window.addEventListener('resize', later);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(equalize);
    // A box collapsed / expanded, or a tag shown or hidden (priority, sent…): measure again.
    // Changes made by the measuring itself (the grid's own class) are ignored, or it would measure again every 60 ms forever.
    new MutationObserver(function (list) {
        if (busy) return;
        if (list.some(function (m) { return m.target !== grid; })) later();
    }).observe(grid, { subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
})();
</script>
<div class="gt-busy" id="gtBusy" aria-live="polite" aria-busy="true"><div class="gt-busy-card"><span class="spinner-border" role="status"></span><span id="gtBusyText">Working…</span></div></div>
<script>
// Loading for Process Orders: any save / move / send (POST, or a request of this page) and any page change or reload
// shows a spinner if it takes more than 300 ms. Clicks are held right away, so a button cannot be pressed twice.
(function () {
    var el = document.getElementById('gtBusy'), txt = document.getElementById('gtBusyText'), n = 0, showT = null, safeT = null;
    document.body.appendChild(el);
    function paint() {
        clearTimeout(showT); clearTimeout(safeT);
        if (n > 0) {
            el.classList.add('is-on');
            if (!el.classList.contains('is-shown')) showT = setTimeout(function () { el.classList.add('is-shown'); }, 300);
            // Never stuck: if something never answers, the page is freed after a minute.
            safeT = setTimeout(function () { n = 0; paint(); }, 60000);
        } else {
            el.classList.remove('is-on', 'is-shown'); txt.textContent = 'Working…';
        }
    }
    var GTBusy = window.GTBusy = {
        start: function (label) { n++; if (label) txt.textContent = label; paint(); },
        done: function () { n = Math.max(0, n - 1); paint(); }
    };
    // Requests of this page: POSTs and Process Orders calls (not the notifications check every minute).
    var plain = window.fetch;
    window.fetch = function (url, o) {
        var u = String(url && url.url || url), method = String(o && o.method || 'GET').toUpperCase();
        if (method === 'GET' && u.indexOf('process-orders') === -1) return plain.apply(this, arguments);
        GTBusy.start();
        return plain.apply(this, arguments).finally(GTBusy.done);
    };
    // Downloads (.dat, XOPT) do not leave the page: a short spinner only.
    var download = false;
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        download = !!(a && /\/(dat|xopt)(\?|$)/.test(a.getAttribute('href')));
    }, true);
    // Leaving or reloading the page (forms, location.reload after an action, links): spinner until the new page shows.
    window.addEventListener('beforeunload', function () {
        if (download) { download = false; GTBusy.start('Downloading…'); setTimeout(GTBusy.done, 1500); return; }
        GTBusy.start('Loading…');
        el.classList.add('is-shown');
    });
    // Back to this page from the browser history: nothing is loading any more.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { n = 0; paint(); } });
})();
</script>
<?= $this->endSection() ?>
