<?php
use App\Libraries\PoTracker;
use App\Models\OrderModel;
use App\Models\QuoteModel;
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?= view('logs/_tabs', ['tab' => 'po']) ?>

<?php if (! $ready): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>PO tracking is not set up yet: run the database migrations (<code>php spark migrate</code>) or the SQL of this update.</div>
<?php endif ?>

<form method="get" class="gt-card mb-3" style="max-width:none">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label small mb-1" for="poQ">Find a PO</label>
            <input type="search" class="form-control form-control-sm" id="poQ" name="q" value="<?= esc($f['q']) ?>" placeholder="PO, order, glass ID (GL-…), customer, project…" autofocus>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="poFrom">Changed from</label>
            <input type="date" class="form-control form-control-sm" id="poFrom" name="from" value="<?= esc($f['from']) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="poTo">To</label>
            <input type="date" class="form-control form-control-sm" id="poTo" name="to" value="<?= esc($f['to']) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="poKind">Kind of change</label>
            <select class="form-select form-select-sm" id="poKind" name="kind">
                <option value="">All</option>
                <?php foreach (PoTracker::KINDS as $k => [$label]): ?><option value="<?= $k ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="poUser">User</label>
            <select class="form-select form-select-sm" id="poUser" name="user">
                <option value="">Everyone</option>
                <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $f['user'] === (string) $u['id'] ? 'selected' : '' ?>><?= esc($u['name']) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-12 d-flex gap-2 align-items-center">
            <button class="btn btn-gt btn-sm"><i class="bi bi-search me-1"></i>Search</button>
            <a href="<?= site_url('system-log/po') ?>" class="btn btn-light btn-sm">Reset</a>
            <span class="ms-auto small text-muted"><?= count($rows) ?> PO<?= count($rows) === 1 ? '' : 's' ?><?= $f['q'] === '' ? ' changed in these dates' : '' ?> · every change from the quote to the delivery, with who and when</span>
        </div>
    </div>
</form>

<div class="gt-card p-0 table-responsive" style="max-width:none">
    <table class="table table-hover align-middle mb-0 small">
        <thead class="table-light">
            <tr><th>PO</th><th>Order</th><th>Customer</th><th>Now</th><th>Last change</th><th class="text-end">Changes</th></tr>
        </thead>
        <tbody>
        <?php if (! $rows): ?>
            <tr><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-signpost-split d-block fs-3 mb-2 text-info"></i><?= $f['q'] !== '' ? 'No PO matches “' . esc($f['q']) . '”.' : 'No PO changed in these dates.' ?></td></tr>
        <?php endif ?>
        <?php foreach ($rows as $r): $url = site_url('system-log/po/' . $r['id']); ?>
            <tr style="cursor:pointer" onclick="location.href='<?= $url ?>'">
                <td class="text-nowrap fw-semibold"><a href="<?= $url ?>" class="text-decoration-none"><?= esc($r['po']) ?></a></td>
                <td class="text-nowrap"><?= $r['order'] ? esc($r['order']) : '<span class="text-muted">—</span>' ?></td>
                <td><?= esc($r['client']) ?: '<span class="text-muted">—</span>' ?></td>
                <td class="text-nowrap">
                    <?php if ($r['deleted']): ?><span class="badge text-bg-danger">Deleted</span>
                    <?php elseif ($r['order_status']): ?><?= OrderModel::badge($r['order_status']) ?>
                    <?php else: ?><span class="badge gt-st gt-st-draft">Quote · <?= esc(QuoteModel::STATUSES[$r['quote_status']] ?? (string) $r['quote_status']) ?></span><?php endif ?>
                </td>
                <td style="min-width:280px">
                    <?php if ($r['last']): [$kl, $ki, $kc] = PoTracker::KINDS[$r['last']['kind']] ?? ['', 'bi-dot', 'text-bg-light']; ?>
                        <span class="badge <?= $kc ?> me-1"><i class="bi <?= $ki ?>"></i></span><?= esc((string) $r['last']['message']) ?>
                        <div class="text-muted"><?= date('M j, Y g:i A', strtotime($r['last_at'])) ?><?= $r['last']['user_name'] ? ' · ' . esc($r['last']['user_name']) : '' ?></div>
                    <?php else: ?><span class="text-muted">No tracked changes yet: open it to see the dates on record.</span><?php endif ?>
                </td>
                <td class="text-end"><?= $r['changes'] ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
<?= $this->endSection() ?>
