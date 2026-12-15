<?php
$badge = static fn (string $s) => ['staged' => ['Uploaded · not applied', 'is-new'], 'applied' => ['Applied', 'is-ready'], 'rolled_back' => ['Rolled back', ''], 'failed' => ['Failed', 'is-late'], 'migrated' => ['Migrations run', 'is-ready'], 'migrate_failed' => ['Migrations failed', 'is-late'], 'marked' => ['Marked as done', '']][$s] ?? [$s, ''];
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="row g-4">
    <div class="col-lg-5">
        <form class="gt-card" method="post" action="<?= site_url('deploy/upload') ?>" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>
            <h5 class="mb-1"><i class="bi bi-cloud-upload me-2"></i>Upload an update</h5>
            <p class="text-muted small">The same .zip packages you upload by FTP. Only files for <b>app/</b> and <b>public/</b> are used; <b>.env</b>, <b>.htaccess</b>, <b>writable/</b>, <b>public/uploads/</b> and the server configuration are never touched. You will see the list of files before anything changes.</p>
            <?php if (! $zipOk): ?><div class="alert alert-danger small">This server has no ZipArchive (PHP zip extension): packages cannot be opened here. Keep using FTP or ask the hosting to enable it.</div><?php endif ?>
            <?php foreach ($writable as $where => $ok): if (! $ok): ?>
                <div class="alert alert-warning small mb-2">The app cannot write in <b><?= esc($where) ?>/</b>. Give it write permission (775) by FTP, or applying will stop with a message.</div>
            <?php endif; endforeach ?>
            <label class="form-label">Package (.zip, up to <?= (int) $maxMb ?> MB; the server accepts <?= esc($phpMax) ?>)</label>
            <input type="file" name="package" accept=".zip" class="form-control mb-3" required>
            <label class="form-label">Your password</label>
            <input type="password" name="password" class="form-control mb-3" required autocomplete="current-password">
            <button class="btn btn-gt" <?= $zipOk ? '' : 'disabled' ?>><i class="bi bi-search me-1"></i>Upload and check</button>
        </form>

        <form class="gt-card mt-4" method="post" action="<?= site_url('deploy/migrate') ?>" autocomplete="off">
            <?= csrf_field() ?>
            <h5 class="mb-1"><i class="bi bi-database-gear me-2"></i>Database migrations</h5>
            <p class="text-muted small">The same as <code>php spark migrate</code>. A package with files in <b>app/Database/Migrations/</b> runs them when you apply it; here you can run any that are still pending (for example, uploaded by FTP or after a failure).</p>
            <?php if ($pendingError !== null): ?>
                <div class="alert alert-danger small mb-0">Could not read the migrations: <?= esc($pendingError) ?></div>
            <?php elseif (! $pending): ?>
                <p class="small mb-0"><i class="bi bi-check-circle text-success me-1"></i>The database is up to date: no migrations pending.</p>
            <?php else: ?>
                <p class="small mb-1"><b><?= count($pending) ?></b> migration<?= count($pending) === 1 ? '' : 's' ?> pending:</p>
                <?php foreach ($pending as $uid => $p): ?>
                    <div class="form-check small">
                        <input class="form-check-input" type="checkbox" name="mark[]" value="<?= esc($uid, 'attr') ?>" id="mig-<?= esc(md5($uid), 'attr') ?>">
                        <label class="form-check-label" for="mig-<?= esc(md5($uid), 'attr') ?>"><code><?= esc($p) ?></code></label>
                    </div>
                <?php endforeach ?>
                <p class="small text-muted mt-2">If a change is already in the database (for example, you ran the SQL of the package), tick it and press <b>Mark as done</b>: it is written as run without running it, and stops showing here.</p>
                <label class="form-label">Your password</label>
                <div class="d-flex gap-2 flex-wrap">
                    <input type="password" name="password" class="form-control" style="max-width:280px" required autocomplete="current-password">
                    <button class="btn btn-gt" onclick="return confirm('Run <?= count($pending) ?> migration(s) on this database now? A rollback of files does not undo them.')"><i class="bi bi-play-fill me-1"></i>Run migrations</button>
                    <button class="btn btn-outline-secondary" formaction="<?= site_url('deploy/migrate/mark-done') ?>" onclick="if (! this.form.querySelector('input[name=&quot;mark[]&quot;]:checked')) { alert('Tick the migrations to mark as done.'); return false; } return confirm('Mark the ticked migration(s) as done without running them?')"><i class="bi bi-check2-all me-1"></i>Mark as done</button>
                </div>
            <?php endif ?>
        </form>
    </div>
    <div class="col-lg-7">
        <div class="gt-card">
            <h5 class="mb-3"><i class="bi bi-clock-history me-2"></i>Deploys</h5>
            <?php if (! $deploys): ?>
                <p class="text-muted mb-0">No packages uploaded yet.</p>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Package</th><th>Uploaded</th><th>Files</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($deploys as $d): [$label, $cls] = $badge($d['status']); ?>
                        <tr>
                            <td><b><?= esc($d['name']) ?></b></td>
                            <td class="small"><?= esc(date('M j, g:i a', strtotime($d['uploaded_at']))) ?> · <?= esc($d['user']) ?></td>
                            <td><?= ($d['kind'] ?? '') === 'migrate' ? '<span class="text-muted">—</span>' : count($d['files']) ?><?= $d['sql'] ? ' · ' . count($d['sql']) . ' SQL' : '' ?><?= ! empty($d['migrations_ran']) ? ' · ' . count($d['migrations_ran']) . ' migration' . (count($d['migrations_ran']) === 1 ? '' : 's') : '' ?><?= ! empty($d['migrations_marked']) ? ' · ' . count($d['migrations_marked']) . ' marked as done' : '' ?><?= ! empty($d['migration_error']) ? ' · <span class="text-danger">migration error</span>' : '' ?></td>
                            <td><span class="gt-pill <?= $cls ?>"><?= esc($label) ?></span></td>
                            <td class="text-end"><a class="btn btn-light btn-sm" href="<?= site_url('deploy/' . $d['id']) ?>">Open</a></td>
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
