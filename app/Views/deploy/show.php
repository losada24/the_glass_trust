<?php
$kb = static fn (int $b) => $b < 1024 ? $b . ' B' : number_format($b / 1024, 1) . ' KB';
$st = $m['status'];
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<p><a href="<?= site_url('deploy') ?>" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i>All deploys</a></p>
<div class="gt-card mb-4">
    <h5 class="mb-1"><?= esc($m['name']) ?></h5>
    <p class="text-muted small mb-0">
        Uploaded <?= esc(date('M j, Y g:i a', strtotime($m['uploaded_at']))) ?> by <?= esc($m['user']) ?>
        <?php if (! empty($m['applied_at'])): ?> · applied <?= esc(date('M j, g:i a', strtotime($m['applied_at']))) ?> by <?= esc($m['applied_by']) ?><?php endif ?>
        <?php if (! empty($m['rolled_back_at'])): ?> · rolled back <?= esc(date('M j, g:i a', strtotime($m['rolled_back_at']))) ?> by <?= esc($m['rolled_back_by']) ?><?php endif ?>
    </p>
    <?php if (! empty($m['notes'])): ?><p class="small mt-2 mb-0"><?= esc(implode(' ', $m['notes'])) ?></p><?php endif ?>
</div>

<?php if (! empty($m['migrations_marked'])): ?>
<div class="gt-card mb-4">
    <h6 class="mb-2"><i class="bi bi-check2-all me-1"></i>Marked as done (not run)</h6>
    <ul class="small mb-0"><?php foreach ($m['migrations_marked'] as $name): ?><li><code><?= esc($name) ?></code></li><?php endforeach ?></ul>
</div>
<?php endif ?>

<?php if (array_key_exists('migrations_ran', $m)): ?>
<div class="gt-card mb-4">
    <h6 class="mb-2"><i class="bi bi-database-gear me-1"></i>Database migrations (spark migrate)</h6>
    <?php if ($m['migrations_ran']): ?>
        <p class="small mb-1">Run on this database:</p>
        <ul class="small mb-2">
            <?php foreach ($m['migrations_ran'] as $name): ?><li><i class="bi bi-check-circle text-success me-1"></i><code><?= esc($name) ?></code></li><?php endforeach ?>
        </ul>
    <?php elseif (empty($m['migration_error'])): ?>
        <p class="small mb-2 text-muted">No migrations were pending: the database was already up to date.</p>
    <?php endif ?>
    <?php if (! empty($m['migration_error'])): ?>
        <div class="alert alert-danger small mb-2"><b>Error:</b> <?= esc($m['migration_error']) ?></div>
        <?php if (! empty($m['migrations_pending'])): ?>
            <p class="small mb-1">Still pending:</p>
            <ul class="small mb-2"><?php foreach ($m['migrations_pending'] as $name): ?><li><code><?= esc($name) ?></code></li><?php endforeach ?></ul>
        <?php endif ?>
    <?php endif ?>
    <?php if ($pending): ?>
        <p class="small mb-0"><i class="bi bi-exclamation-triangle text-warning me-1"></i><?= count($pending) ?> migration<?= count($pending) === 1 ? ' is' : 's are' ?> pending now. Run <?= count($pending) === 1 ? 'it' : 'them' ?> from the <a href="<?= site_url('deploy') ?>">Deploy page</a>.</p>
    <?php endif ?>
</div>
<?php endif ?>

<?php if (($m['kind'] ?? '') !== 'migrate'): ?>
<div class="gt-card mb-4">
    <h6 class="mb-3"><?= count($m['files']) ?> file<?= count($m['files']) === 1 ? '' : 's' ?> for the app</h6>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>File</th><th>Size</th><th><?= $st === 'staged' ? 'What happens' : 'Before' ?></th></tr></thead>
            <tbody>
            <?php foreach ($m['files'] as $f): ?>
                <tr>
                    <td><code><?= esc($f['path']) ?></code></td>
                    <td class="small"><?= $kb((int) $f['size']) ?></td>
                    <td class="small"><?= $f['exists'] ? ($f['same'] ? '<span class="text-muted">Same as on the server</span>' : 'Replaces the current file (backed up)') : '<span class="text-success">New file</span>' ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if ($m['migrations'] && $st === 'staged'): ?>
        <p class="small mt-3 mb-1"><i class="bi bi-database-gear me-1"></i>The package has migrations: they run when you apply it (like <code>php spark migrate</code>) and you will see which ran or the error.</p>
        <ul class="small mb-0">
            <?php foreach ($m['files'] as $f): if (str_starts_with($f['path'], 'app/Database/Migrations/')): $mig = basename($f['path'], '.php'); ?>
                <li><code><?= esc($mig) ?></code><?= is_array($pending) && ! $f['exists'] ? ' · <span class="text-success">new</span>' : '' ?><?= is_array($pending) && $f['exists'] && ! in_array($mig, $pending, true) ? ' · <span class="text-muted">already run on this database</span>' : '' ?></li>
            <?php endif; endforeach ?>
        </ul>
    <?php elseif ($m['migrations'] && ! array_key_exists('migrations_ran', $m)): ?><p class="small mt-3 mb-0"><i class="bi bi-database-gear me-1"></i>The package has migrations: they run when you apply it.</p><?php endif ?>
</div>
<?php endif ?>

<?php if ($m['refused']): ?>
<div class="gt-card mb-4">
    <h6 class="mb-2 text-danger"><i class="bi bi-shield-x me-1"></i>Left out (never written)</h6>
    <ul class="small mb-0">
        <?php foreach ($m['refused'] as [$name, $why]): ?><li><code><?= esc($name) ?></code> · <?= esc($why) ?></li><?php endforeach ?>
    </ul>
</div>
<?php endif ?>

<?php if ($st === 'staged'): ?>
<form class="gt-card mb-4" method="post" action="<?= site_url('deploy/' . $m['id'] . '/apply') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <?php if ($m['sql']): ?>
        <h6>SQL in the package</h6>
        <p class="small text-muted">SQL files run only if you tick them. Read them first: they change the database, and a rollback does not undo them.</p>
        <?php foreach ($m['sql'] as $i => $s): ?>
            <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" name="sql[]" value="<?= $i ?>" id="sql<?= $i ?>">
                <label class="form-check-label" for="sql<?= $i ?>">Run <b><?= esc($s['name']) ?></b></label>
            </div>
            <pre class="small bg-body-tertiary p-2 rounded" style="max-height:220px;overflow:auto"><?= esc($s['body']) ?></pre>
        <?php endforeach ?>
    <?php endif ?>
    <label class="form-label">Your password, to apply</label>
    <div class="d-flex gap-2 flex-wrap">
        <input type="password" name="password" class="form-control" style="max-width:280px" required autocomplete="current-password">
        <button class="btn btn-gt" onclick="return confirm('Copy <?= count($m['files']) ?> file(s) into the app now?')"><i class="bi bi-rocket-takeoff me-1"></i>Apply</button>
    </div>
</form>
<form method="post" action="<?= site_url('deploy/' . $m['id'] . '/discard') ?>">
    <?= csrf_field() ?>
    <button class="btn btn-outline-secondary btn-sm" onclick="return confirm('Discard this package without applying it?')"><i class="bi bi-trash me-1"></i>Discard package</button>
</form>
<?php elseif (in_array($st, ['applied', 'failed'], true)): ?>
<form class="gt-card" method="post" action="<?= site_url('deploy/' . $m['id'] . '/rollback') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <h6>Roll back</h6>
    <p class="small text-muted">Puts back the files exactly as they were before this deploy and deletes the files it added. Database changes (migrations, SQL) are not undone.</p>
    <div class="d-flex gap-2 flex-wrap">
        <input type="password" name="password" class="form-control" style="max-width:280px" placeholder="Your password" required autocomplete="current-password">
        <button class="btn btn-outline-danger" onclick="return confirm('Roll back this deploy?')"><i class="bi bi-arrow-counterclockwise me-1"></i>Roll back</button>
    </div>
</form>
<?php endif ?>
<?= $this->endSection() ?>
