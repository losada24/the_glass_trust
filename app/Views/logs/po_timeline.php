<?php
use App\Libraries\PoTracker;
use App\Models\OrderModel;
use App\Models\QuoteModel;

$self    = site_url('system-log/po/' . (int) $quoteId);
$qs      = static fn (array $over) => '?' . http_build_query(array_filter(array_merge(['glass' => $glass, 'kind' => $kind], $over), static fn ($v) => $v !== '' && $v !== null));
$fmt     = static fn ($at) => date('M j, Y g:i A', strtotime((string) $at));
$kindTag = static function (string $k): string {
    [$label, $icon, $class] = PoTracker::KINDS[$k] ?? [$k, 'bi-dot', 'text-bg-light'];

    return '<span class="badge ' . $class . ' me-1"><i class="bi ' . $icon . ' me-1"></i>' . esc($label) . '</span>';
};
$span = static function (?string $a, ?string $b): string {
    if (! $a || ! $b) {
        return '';
    }
    $s = max(0, strtotime($b) - strtotime($a));
    if ($s < 3600) {
        return max(1, (int) round($s / 60)) . ' min';
    }
    if ($s < 86400) {
        return round($s / 3600, 1) . ' h';
    }
    $d = intdiv($s, 86400);
    $h = (int) round(($s % 86400) / 3600);

    return $d . 'd' . ($h ? ' ' . $h . 'h' : '');
};
$steps = ['created' => ['Created', 'bi-plus-circle'], 'order' => ['Order', 'bi-box-seam'], 'production' => ['Production', 'bi-gear-wide-connected'],
    'cut' => ['First cut', 'bi-scissors'], 'ready' => ['Ready', 'bi-check2-circle'], 'delivered' => ['Delivered', 'bi-truck']];
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?= view('logs/_tabs', ['tab' => 'po']) ?>

<div class="gt-card mb-3" style="max-width:none">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div>
            <div class="small text-muted">PO</div>
            <div class="fs-4 fw-bold"><?= esc($quote['po_number'] ?? $title) ?></div>
        </div>
        <?php if ($quote): ?>
            <div>
                <div class="small text-muted">Order</div>
                <div class="fw-semibold"><?= $quote['order_number'] ? esc($quote['order_number']) : '<span class="text-muted">—</span>' ?></div>
            </div>
            <div>
                <div class="small text-muted">Customer</div>
                <div class="fw-semibold"><?= esc((string) $quote['client_name']) ?><?= $quote['client_company'] ? ' <span class="text-muted fw-normal">(' . esc($quote['client_company']) . ')</span>' : '' ?></div>
            </div>
            <div>
                <div class="small text-muted">Now</div>
                <?= $quote['order_status'] ? OrderModel::badge($quote['order_status']) : '<span class="badge gt-st gt-st-draft">Quote · ' . esc(QuoteModel::STATUSES[$quote['status']] ?? $quote['status']) . '</span>' ?>
            </div>
            <div class="ms-auto d-flex gap-2">
                <?php if ($quote['order_id']): ?>
                    <a class="btn btn-light btn-sm" href="<?= site_url('orders/' . (int) $quote['order_id']) ?>"><i class="bi bi-box-seam me-1"></i>Open order</a>
                <?php else: ?>
                    <a class="btn btn-light btn-sm" href="<?= site_url('quotes/' . (int) $quote['id'] . '/edit') ?>"><i class="bi bi-file-earmark-text me-1"></i>Open quote</a>
                <?php endif ?>
                <a class="btn btn-light btn-sm" href="<?= site_url('system-log/po') ?>"><i class="bi bi-arrow-left me-1"></i>All POs</a>
            </div>
        <?php else: ?>
            <span class="badge text-bg-danger">Deleted</span>
            <a class="btn btn-light btn-sm ms-auto" href="<?= site_url('system-log/po') ?>"><i class="bi bi-arrow-left me-1"></i>All POs</a>
        <?php endif ?>
    </div>

    <!-- The big steps and how long each one took -->
    <div class="d-flex flex-wrap align-items-stretch gap-2 mt-3">
        <?php $prev = null; foreach ($steps as $k => [$label, $icon]): $at = $keyDates[$k] ?? null; ?>
            <?php if ($prev !== null): ?>
                <div class="d-flex align-items-center text-muted small px-1"><?= $at && $prev ? '<span title="Time between the two steps">' . $span($prev, $at) . '</span>' : '' ?> <i class="bi bi-chevron-right ms-1"></i></div>
            <?php endif ?>
            <div class="border rounded-3 px-3 py-2 <?= $at ? '' : 'opacity-50' ?>" style="min-width:130px">
                <div class="small text-muted"><i class="bi <?= $icon ?> me-1"></i><?= $label ?></div>
                <div class="small fw-semibold"><?= $at ? $fmt($at) : '—' ?></div>
            </div>
        <?php $prev = $at ?: $prev; endforeach ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <div class="gt-card" style="max-width:none">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <h6 class="mb-0 me-auto"><i class="bi bi-clock-history me-1"></i>Timeline <span class="text-muted fw-normal small">· <?= $total ?> change<?= $total === 1 ? '' : 's' ?> tracked</span></h6>
                <form method="get" class="d-flex gap-2">
                    <?php if ($glass !== ''): ?><input type="hidden" name="glass" value="<?= esc($glass, 'attr') ?>"><?php endif ?>
                    <select name="kind" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All changes</option>
                        <?php foreach (PoTracker::KINDS as $k => [$label]): ?><option value="<?= $k ?>" <?= $kind === $k ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach ?>
                    </select>
                </form>
            </div>
            <?php if ($glass !== ''): ?>
                <div class="alert alert-info py-2 small">Only the changes of glass <b><?= esc($glass) ?></b>. <a href="<?= $self . $qs(['glass' => null]) ?>">Show all</a></div>
            <?php endif ?>

            <?php if (! $blocks): ?>
                <div class="text-center text-muted py-4"><i class="bi bi-hourglass d-block fs-3 mb-2"></i>No tracked changes<?= $glass !== '' || $kind !== '' ? ' with this filter' : ' yet' ?>.</div>
            <?php endif ?>

            <div class="position-relative ps-4" style="border-left:2px solid var(--bs-border-color); margin-left:8px">
            <?php foreach ($blocks as $b): ?>
                <div class="position-relative mb-3">
                    <span class="position-absolute rounded-circle bg-body border border-2" style="width:14px;height:14px;left:-33px;top:4px;border-color:var(--bs-primary)!important"></span>
                    <div class="d-flex flex-wrap align-items-baseline gap-2">
                        <span class="fw-semibold small"><?= $fmt($b['at']) ?></span>
                        <span class="small"><?= $b['user'] ? '<i class="bi bi-person me-1"></i>' . esc($b['user']) . ($b['role'] ? ' <span class="text-muted">· ' . esc($b['role']) . '</span>' : '') : '<span class="text-muted"><i class="bi bi-cpu me-1"></i>System</span>' ?></span>
                        <?php foreach (array_keys($b['kinds']) as $k): ?><?= $kindTag($k) ?><?php endforeach ?>
                    </div>
                    <?php if ($b['action'] && ! isset($b['kinds']['tracking'])): ?>
                        <div class="small text-muted"><code><?= esc($b['action']) ?></code><?= $b['log'] && $b['log']['message'] ? ' · ' . esc($b['log']['message']) : '' ?><?= $b['log'] && (int) $b['log']['ok'] === 0 ? ' <span class="text-danger">(failed)</span>' : '' ?></div>
                    <?php endif ?>
                    <ul class="small mb-0 mt-1 ps-3">
                    <?php foreach ($b['changes'] as $c): ?>
                        <li>
                            <?php if ($c['message'] !== null): ?>
                                <?= esc($c['message']) ?>
                            <?php else: ?>
                                <?= esc(PoTracker::fieldLabel($c['field'])) ?>:
                                <span class="text-muted"><?= $c['old'] !== '' ? esc($c['old']) : '—' ?></span> <i class="bi bi-arrow-right"></i> <b><?= $c['new'] !== '' ? esc($c['new']) : '—' ?></b>
                            <?php endif ?>
                            <?php if ($c['uids'] && $c['message'] === null): ?>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?php foreach ($c['uids'] as $u): ?><a href="<?= $self . $qs(['glass' => $u]) ?>" class="badge text-bg-light border text-decoration-none fw-normal"><?= esc($u) ?></a><?php endforeach ?>
                                </div>
                            <?php endif ?>
                        </li>
                    <?php endforeach ?>
                    </ul>
                </div>
            <?php endforeach ?>

            <?php if ($milestones && $glass === '' && $kind === ''): ?>
                <div class="small text-uppercase text-muted fw-semibold mb-2 mt-4" style="margin-left:-12px">Before tracking started · dates on record</div>
                <?php foreach ($milestones as $m): ?>
                    <div class="position-relative mb-2">
                        <span class="position-absolute rounded-circle bg-secondary" style="width:10px;height:10px;left:-31px;top:5px"></span>
                        <span class="small fw-semibold"><?= $fmt($m['at']) ?></span> <?= $kindTag($m['kind']) ?>
                        <span class="small"><?= esc($m['message']) ?><?= $m['who'] ? ' <span class="text-muted">· ' . esc($m['who']) . '</span>' : '' ?></span>
                    </div>
                <?php endforeach ?>
            <?php endif ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5">
        <div class="gt-card p-0" style="max-width:none">
            <div class="p-3 pb-2"><h6 class="mb-0"><i class="bi bi-grid-3x3-gap me-1"></i>Where each glass is now</h6></div>
            <?php if (! $state || ! $state['i']): ?>
                <div class="text-muted small px-3 pb-3">No glass tracked yet.</div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Glass</th><th>Status</th><th>Box</th><th>Cut</th><th>Rack</th><th>Deliv.</th></tr></thead>
                    <tbody>
                    <?php foreach ($state['i'] as $uid => $g): ?>
                        <tr class="<?= $glass === strtoupper((string) $uid) ? 'table-info' : '' ?>">
                            <td class="text-nowrap"><a href="<?= $self . $qs(['glass' => $uid]) ?>" class="fw-semibold text-decoration-none" title="Show only this glass"><?= esc((string) $uid) ?></a>
                                <div class="text-muted text-truncate" style="max-width:200px" title="<?= esc($g['line'], 'attr') ?>"><?= esc($g['line']) ?></div>
                                <?php if ($g['replaces'] !== ''): ?><div class="text-warning-emphasis"><?= esc($g['replaces']) ?></div><?php endif ?></td>
                            <td class="text-nowrap"><?= esc($g['status'] ?: '—') ?></td>
                            <td><?= esc($g['box'] ?: '—') ?></td>
                            <td class="text-nowrap"><?= esc($g['cut'] ?: '—') ?></td>
                            <td><?= esc($g['rack'] ?: '—') ?></td>
                            <td class="text-nowrap"><?= esc($g['delivered'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php endif ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
