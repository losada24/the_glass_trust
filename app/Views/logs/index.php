<?php
use App\Models\SystemLogModel;

$qs = static fn (array $over) => '?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<?= view('logs/_tabs', ['tab' => 'activity']) ?>
<form method="get" class="gt-card mb-3" style="max-width:none">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgFrom">From</label>
            <input type="date" class="form-control form-control-sm" id="lgFrom" name="from" value="<?= esc($f['from']) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgTo">To</label>
            <input type="date" class="form-control form-control-sm" id="lgTo" name="to" value="<?= esc($f['to']) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgSource">Source</label>
            <select class="form-select form-select-sm" id="lgSource" name="source">
                <option value="">All</option>
                <?php foreach (SystemLogModel::SOURCES as $k => $v): ?><option value="<?= $k ?>" <?= $f['source'] === $k ? 'selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgResult">Result</label>
            <select class="form-select form-select-sm" id="lgResult" name="result">
                <option value="">All</option>
                <option value="ok" <?= $f['result'] === 'ok' ? 'selected' : '' ?>>OK</option>
                <option value="error" <?= $f['result'] === 'error' ? 'selected' : '' ?>>Failed</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgUser">User</label>
            <select class="form-select form-select-sm" id="lgUser" name="user">
                <option value="">Everyone</option>
                <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $f['user'] === (string) $u['id'] ? 'selected' : '' ?>><?= esc($u['name']) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1" for="lgQ">Search</label>
            <input type="search" class="form-control form-control-sm" id="lgQ" name="q" value="<?= esc($f['q']) ?>" placeholder="PO, IP, message…">
        </div>
        <div class="col-12 d-flex gap-2 align-items-center">
            <button class="btn btn-gt btn-sm"><i class="bi bi-funnel me-1"></i>Filter</button>
            <a href="<?= site_url('system-log') ?>" class="btn btn-light btn-sm">Reset</a>
            <span class="ms-auto small text-muted"><?= number_format($total) ?> event<?= $total === 1 ? '' : 's' ?><?= $errors ? ' · <span class="text-danger fw-semibold">' . number_format($errors) . ' failed</span>' : '' ?> · kept <?= SystemLogModel::KEEP_DAYS ?> days</span>
        </div>
    </div>
</form>

<div class="gt-card p-0 table-responsive" style="max-width:none">
    <table class="table table-hover align-middle mb-0 small">
        <thead class="table-light">
            <tr><th>When</th><th>Source</th><th>User</th><th>Action</th><th>Result</th><th>Message</th><th>IP</th></tr>
        </thead>
        <tbody>
        <?php if (! $rows): ?>
            <tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-journal-text d-block fs-3 mb-2 text-info"></i>Nothing logged with these filters.</td></tr>
        <?php endif ?>
        <?php foreach ($rows as $r): $d = json_decode((string) $r['details'], true) ?: []; ?>
            <tr class="<?= (int) $r['ok'] === 1 ? '' : 'table-danger' ?>">
                <td class="text-nowrap"><?= date('M j, Y', strtotime($r['created_at'])) ?><div class="text-muted"><?= date('g:i:s A', strtotime($r['created_at'])) ?></div></td>
                <td><span class="badge <?= $r['source'] === 'api' ? 'text-bg-primary' : ($r['source'] === 'auth' ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= esc(SystemLogModel::SOURCES[$r['source']] ?? $r['source']) ?></span></td>
                <td class="text-nowrap"><?= $r['user_name'] ? esc($r['user_name']) . '<div class="text-muted">' . esc((string) $r['user_role']) . '</div>' : '<span class="text-muted">' . (! empty($d['login']) ? 'tried “' . esc($d['login']) . '”' : '—') . '</span>' ?></td>
                <td><code class="text-nowrap"><?= esc($r['method']) ?> /<?= esc($r['path']) ?></code><?php if (! empty($d['query'])): ?><div class="text-muted text-truncate" style="max-width:260px">?<?= esc($d['query']) ?></div><?php endif ?></td>
                <td class="text-nowrap"><?= (int) $r['ok'] === 1 ? '<span class="text-success fw-semibold"><i class="bi bi-check-circle"></i> OK</span>' : '<span class="text-danger fw-semibold"><i class="bi bi-x-circle"></i> Failed</span>' ?><div class="text-muted"><?= (int) $r['status'] ?></div></td>
                <td style="min-width:260px"><?= esc((string) ($r['message'] ?? '')) ?: '<span class="text-muted">—</span>' ?>
                    <?php foreach ($poChanges[(int) $r['id']] ?? [] as $pc): ?>
                        <a class="badge text-bg-light border text-decoration-none me-1" href="<?= site_url('system-log/po/' . (int) $pc['quote_id']) ?>" title="Open the PO timeline"><i class="bi bi-signpost-split me-1"></i><?= esc((string) $pc['po_number']) ?> · <?= (int) $pc['n'] ?> change<?= (int) $pc['n'] === 1 ? '' : 's' ?></a>
                    <?php endforeach ?>
                </td>
                <td class="text-nowrap text-muted" title="<?= esc((string) ($d['agent'] ?? ''), 'attr') ?>"><?= esc((string) $r['ip']) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>

<?php if ($pages > 1): ?>
<nav class="d-flex justify-content-center gap-2 mt-3 align-items-center">
    <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?= site_url('system-log') . $qs(['page' => $page - 1]) ?>"><i class="bi bi-chevron-left"></i> Newer</a><?php endif ?>
    <span class="small text-muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-light btn-sm" href="<?= site_url('system-log') . $qs(['page' => $page + 1]) ?>">Older <i class="bi bi-chevron-right"></i></a><?php endif ?>
</nav>
<?php endif ?>
<?= $this->endSection() ?>
