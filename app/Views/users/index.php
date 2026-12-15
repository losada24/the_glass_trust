<?php
use App\Models\UserModel;

$hasInput = old('_id') !== null;
$reopen   = $hasInput && session('errors');
$o        = static fn (string $k, string $d = '') => $hasInput ? (string) old($k, $d, false) : $d;
?>
<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0"><?= count($users) ?> user(s)</p>
    <div class="d-flex gap-2">
        <a href="<?= site_url('users/badges') ?>" target="_blank" rel="noopener" class="btn btn-light"><i class="bi bi-person-badge me-1"></i>Print all badges</a>
        <button type="button" class="btn btn-gt" data-gt-new><i class="bi bi-plus-lg me-1"></i>New user</button>
    </div>
</div>

<?php if ($pwId = session('user_pw_ready')): $pwUser = array_values(array_filter($users, static fn ($x) => (int) $x['id'] === (int) $pwId))[0] ?? null; ?>
    <?php if ($pwUser): ?>
    <div class="alert alert-info d-flex align-items-center gap-3 flex-wrap">
        <i class="bi bi-key fs-4"></i>
        <div class="me-auto"><b>Print <?= esc($pwUser['name']) ?>'s account sheet now</b> to include the password you just set. It can be printed with the password only once, in the next 15 minutes.</div>
        <?php if ($pwUser['role'] === 'dealer'): ?>
            <a href="<?= site_url("users/{$pwUser['id']}/api") ?>" target="_blank" rel="noopener" class="btn btn-light btn-sm"><i class="bi bi-plug me-1"></i>Print API access with password</a>
        <?php endif ?>
        <a href="<?= site_url("users/{$pwUser['id']}/info") ?>" target="_blank" rel="noopener" class="btn btn-gt btn-sm"><i class="bi bi-printer me-1"></i>Print with password</a>
    </div>
    <?php endif ?>
<?php endif ?>

<div class="gt-card p-0 table-responsive" style="max-width:none">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr><th>Name</th><th>Username</th><th>Email</th><th>Phone</th><th>Company</th><th>Address</th><th>Role</th><th>Status</th><th>Last login</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u):
            // The original admin is locked like your own account: no delete, no role or status change.
            $isSelf = (int) session('user_id') === (int) $u['id'] || UserModel::isProtected((int) $u['id']);
            $item   = [
                'id' => (int) $u['id'], 'name' => $u['name'], 'username' => $u['username'], 'email' => $u['email'],
                'phone' => $u['phone'], 'company' => $u['company'], 'address' => $u['address'],
                'role' => $u['role'], 'is_active' => (int) $u['is_active'], 'is_self' => $isSelf,
                'protected' => UserModel::isProtected((int) $u['id']),
                'client_id' => $u['client_id'] ? (int) $u['client_id'] : '', 'logo_url' => $u['logo'] ? base_url($u['logo']) : '',
                'menu' => \App\Libraries\MenuAccess::decode($u['menu_access']),
            ]; ?>
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($u['role'] === 'dealer' && $u['logo']): ?><img src="<?= base_url($u['logo']) ?>" alt="" class="gt-dealer-logo-sm"><?php endif ?>
                        <span><?= esc($u['name']) ?></span>
                    </div>
                </td>
                <td><code><?= esc($u['username']) ?></code></td>
                <td><?= esc($u['email']) ?></td>
                <td class="text-nowrap"><?= esc($u['phone'] ?? '—') ?></td>
                <td><?= esc($u['company'] ?? '—') ?></td>
                <td class="small text-muted"><?= esc($u['address'] ?? '—') ?></td>
                <td>
                    <?= esc(UserModel::ROLES[$u['role']] ?? $u['role']) ?>
                    <?php if (UserModel::isProtected((int) $u['id'])): ?><i class="bi bi-shield-lock text-muted" title="Original admin: cannot be deleted or disabled"></i><?php endif ?>
                    <?php if ($u['role'] !== 'admin'):
                        $menu = \App\Libraries\MenuAccess::decode($u['menu_access']);
                        $total = count(\App\Libraries\MenuAccess::options()); ?>
                        <div class="small text-muted text-nowrap"><i class="bi bi-list-check"></i> <?= $menu === null || count($menu) === $total ? 'All menus' : count($menu) . ' of ' . $total . ' menus' ?></div>
                    <?php endif ?>
                    <?php if ($u['role'] === 'dealer'): ?>
                        <div class="small text-muted text-nowrap"><i class="bi bi-link-45deg"></i><?= $u['client_name'] ? esc($u['client_company'] ?: $u['client_name']) : '<span class="text-danger">No client</span>' ?></div>
                    <?php endif ?>
                </td>
                <td><?= $u['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                <td class="text-muted small"><?= esc($u['last_login'] ?? '—') ?></td>
                <td class="text-end text-nowrap">
                    <a href="<?= site_url("users/{$u['id']}/info") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print user info"><i class="bi bi-printer"></i></a>
                    <a href="<?= site_url("users/{$u['id']}/badge") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print badge"><i class="bi bi-person-badge"></i></a>
                    <?php if ($u['role'] === 'dealer'): ?>
                        <a href="<?= site_url("users/{$u['id']}/api") ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Print API access and guide"><i class="bi bi-plug"></i> API</a>
                    <?php endif ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-gt-edit data-id="<?= $u['id'] ?>"
                            data-item="<?= esc(json_encode($item), 'attr') ?>"><i class="bi bi-pencil"></i></button>
                    <?php if (! $isSelf): ?>
                        <form method="post" action="<?= site_url("users/{$u['id']}/delete") ?>" class="d-inline"
                              data-confirm-title="Delete user?" data-confirm="<?= esc('Delete ' . $u['name'] . '? They will no longer be able to sign in. This cannot be undone.', 'attr') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    <?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>

<div class="modal fade gt-form-modal" id="gtFormModal" tabindex="-1" aria-hidden="true" <?= $reopen ? 'data-reopen="' . esc((string) old('_id')) . '"' : '' ?>>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" action="<?= site_url('users') ?>" autocomplete="off" enctype="multipart/form-data"
              data-base="<?= site_url('users') ?>" data-new-title="New user" data-edit-title="Edit user">
            <?= csrf_field() ?>
            <input type="hidden" name="_id" value="<?= esc($o('_id')) ?>">
            <div class="modal-header">
                <h5 class="modal-title">New user</h5>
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
                        <label class="form-label" for="name">Full name</label>
                        <input class="form-control" id="name" name="name" value="<?= esc($o('name')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="username">Username</label>
                        <input class="form-control" id="username" name="username" value="<?= esc($o('username')) ?>" required autocomplete="off" spellcheck="false">
                        <div class="invalid-feedback" id="usernameTaken"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= esc($o('email')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="phone">Phone</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input type="tel" class="form-control" id="phone" name="phone" value="<?= esc($o('phone')) ?>" maxlength="40">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="company">Company</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-building"></i></span>
                            <input class="form-control" id="company" name="company" value="<?= esc($o('company')) ?>" maxlength="120">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="address">Address</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                            <input class="form-control" id="address" name="address" value="<?= esc($o('address')) ?>" maxlength="255">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password">Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="password" name="password" data-required-new required autocomplete="new-password" minlength="6" spellcheck="false">
                            <button type="button" class="btn btn-light" id="pwToggle" title="Show / hide"><i class="bi bi-eye"></i></button>
                            <button type="button" class="btn btn-light" id="pwGenerate" title="Generate a new password"><i class="bi bi-arrow-repeat"></i></button>
                            <button type="button" class="btn btn-light" id="pwCopy" title="Copy"><i class="bi bi-clipboard"></i></button>
                        </div>
                        <div class="form-text" data-only-new>Auto-generated &mdash; you can change it. Share it with the user; they can change it themselves later.</div>
                        <div class="form-text" data-only-edit hidden>Leave blank to keep the current password, or type / generate a new one.</div>
                    </div>
                    <div class="col-md-6" id="curPwWrap" hidden>
                        <label class="form-label" for="current_password">Current password <i class="bi bi-shield-lock text-muted"></i></label>
                        <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" spellcheck="false">
                        <div class="form-text">Original admin: to set a new password, enter the current one.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="role">Role</label>
                        <select class="form-select" id="role" name="role" data-lock-self data-default="user">
                            <?php foreach (UserModel::ROLES as $k => $label): ?>
                                <option value="<?= $k ?>" <?= $o('role', 'user') === $k ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end pb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" data-lock-self
                                <?= (! $hasInput || $o('is_active')) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>

                    <!-- Sidebar sections this user may open (admins see everything) -->
                    <div class="col-12" data-menu-box>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0">Menu access</label>
                            <div class="d-flex gap-3 small">
                                <a href="#" data-menu-all>Select all</a><a href="#" data-menu-none>Clear</a>
                            </div>
                        </div>
                        <div class="gt-menu-grid">
                            <label class="gt-menu-opt is-fixed"><input type="checkbox" checked disabled><i class="bi bi-house"></i><span>Home</span></label>
                            <?php foreach (\App\Libraries\MenuAccess::options() as $slug => [$label, $icon]): ?>
                                <label class="gt-menu-opt"><input type="checkbox" name="menu[]" value="<?= esc($slug, 'attr') ?>" data-menu-opt><i class="bi <?= esc($icon, 'attr') ?>"></i><span><?= esc($label) ?></span></label>
                            <?php endforeach ?>
                        </div>
                        <div class="form-text">Only the ticked sections show in this user's menu, and the rest are blocked. Admins always see everything.</div>
                    </div>
                    <div class="col-12" data-menu-admin hidden>
                        <div class="gt-menu-note"><i class="bi bi-shield-check"></i>Admins see every menu option.</div>
                    </div>

                    <!-- Dealers only: the client they belong to, and their logo -->
                    <div class="col-12" data-dealer-only>
                        <div class="gt-dealer-box">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="client_id">Client</label>
                                    <select class="form-select" id="client_id" name="client_id" data-default="">
                                        <option value="">Choose the client…</option>
                                        <?php foreach ($clients as $c): ?>
                                            <option value="<?= $c['id'] ?>" <?= $o('client_id') === (string) $c['id'] ? 'selected' : '' ?>>
                                                <?= esc($c['name']) ?><?= $c['company'] ? ' · ' . esc($c['company']) : '' ?><?= $c['is_active'] ? '' : ' (inactive)' ?>
                                            </option>
                                        <?php endforeach ?>
                                    </select>
                                    <div class="form-text"><?= $clients ? 'The dealer works on behalf of this client.' : 'There are no clients yet: create one in Clients first.' ?></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="logo">Dealer logo <span class="text-muted text-lowercase">(png, jpg or webp · max 2 MB)</span></label>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="gt-dealer-logo" id="logoPreview"><i class="bi bi-image"></i></div>
                                        <input type="file" class="form-control" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">
                                    </div>
                                    <div class="form-check mt-2" id="logoRemoveWrap" hidden>
                                        <input class="form-check-input" type="checkbox" id="remove_logo" name="remove_logo" value="1" data-default="0">
                                        <label class="form-check-label" for="remove_logo">Remove the current logo</label>
                                    </div>
                                </div>
                            </div>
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
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/crud-modal.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/crud-modal.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('#gtFormModal form');
    var pw = document.getElementById('password');
    var eye = document.querySelector('#pwToggle i');
    var CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    var SYMBOLS = '!@#$%&*?';

    function generate() {
        var buf = new Uint32Array(12);
        crypto.getRandomValues(buf);
        var out = '';
        for (var i = 0; i < 10; i++) out += CHARS[buf[i] % CHARS.length];
        // One symbol + one digit so it satisfies most password policies.
        return out + SYMBOLS[buf[10] % SYMBOLS.length] + (buf[11] % 10);
    }
    function show(visible) {
        pw.type = visible ? 'text' : 'password';
        eye.className = 'bi ' + (visible ? 'bi-eye-slash' : 'bi-eye');
    }

    // Dealers: show the client and logo fields, and require the client.
    var role = document.getElementById('role'), client = document.getElementById('client_id');
    var logo = document.getElementById('logo'), preview = document.getElementById('logoPreview');
    var current = '';
    function dealerFields() {
        var dealer = role.value === 'dealer', admin = role.value === 'admin';
        form.querySelector('[data-menu-box]').hidden = admin;
        form.querySelector('[data-menu-admin]').hidden = !admin;
        form.querySelectorAll('[data-dealer-only]').forEach(function (n) { n.hidden = !dealer; });
        client.required = dealer;
    }
    function showLogo(src) {
        preview.innerHTML = '';
        if (!src) { preview.innerHTML = '<i class="bi bi-image"></i>'; return; }
        var img = document.createElement('img'); img.src = src; img.alt = 'Logo'; preview.appendChild(img);
    }
    // Menu access preset by role: User and Dealer get Orders, Quotes and New Quote; Factory Point only Factory Point.
    // Applied when the role changes and on a new user; it can still be adjusted by hand before saving.
    var ROLE_MENU = { user: ['orders', 'quotes', 'new-quote'], dealer: ['orders', 'quotes', 'new-quote'], factory: ['factory'] };
    function roleMenu() {
        var preset = ROLE_MENU[role.value];
        if (!preset) return;
        form.querySelectorAll('[data-menu-opt]:not(:disabled)').forEach(function (c) { c.checked = preset.indexOf(c.value) !== -1; });
    }
    role.addEventListener('change', dealerFields);
    role.addEventListener('change', roleMenu);
    form.querySelector('[data-menu-all]').addEventListener('click', function (e) { e.preventDefault(); form.querySelectorAll('[data-menu-opt]:not(:disabled)').forEach(function (c) { c.checked = true; }); });
    form.querySelector('[data-menu-none]').addEventListener('click', function (e) { e.preventDefault(); form.querySelectorAll('[data-menu-opt]:not(:disabled)').forEach(function (c) { c.checked = false; }); });
    logo.addEventListener('change', function () {
        var f = logo.files[0];
        showLogo(f ? URL.createObjectURL(f) : current);
    });
    document.getElementById('remove_logo').addEventListener('change', function () { showLogo(this.checked ? '' : current); });

    // New user: pre-fill a generated password (visible so it can be shared). Edit: leave empty.
    form.addEventListener('gt:filled', function () {
        var id = form.querySelector('[name="_id"]').value, isNew = id === '';
        pw.value = isNew ? generate() : '';
        show(isNew);

        var btn = id ? document.querySelector('[data-gt-edit][data-id="' + id + '"]') : null;
        var item = btn ? JSON.parse(btn.dataset.item) : null;
        current = item ? (item.logo_url || '') : '';
        // The original admin: a new password needs the current one too.
        var cur = document.getElementById('current_password'), isProt = !!(item && item.protected);
        document.getElementById('curPwWrap').hidden = !isProt;
        cur.value = ''; cur.disabled = !isProt; cur.required = false;
        var un = document.getElementById('username');
        un.readOnly = isProt; un.classList.toggle('bg-light', isProt);
        un.title = isProt ? 'The original admin username cannot be changed' : '';

        // Menu access: saved list, or all ticked (new users, and users saved before this existed).
        var menu = item && Array.isArray(item.menu) ? item.menu : null;
        form.querySelectorAll('[data-menu-opt]').forEach(function (c) {
            c.checked = menu === null ? c.value !== 'users' && c.value !== 'settings' || !!item : menu.indexOf(c.value) !== -1;
            c.disabled = !!(item && item.is_self);
        });
        if (isNew) roleMenu();
        logo.value = '';
        showLogo(current);
        document.getElementById('logoRemoveWrap').hidden = !current;
        dealerFields();
    });

    // A username is never repeated (capitals or not, spaces around it don't count): warned while typing, checked again on save.
    var takenNames = <?= json_encode(array_map(static fn ($u) => ['id' => (int) $u['id'], 'u' => mb_strtolower(trim((string) $u['username'])), 'name' => $u['name']], $users)) ?>;
    function checkUsername() {
        var un = document.getElementById('username'), id = parseInt(form.querySelector('[name="_id"]').value || '0', 10);
        var v = un.value.trim().toLowerCase(), other = v ? takenNames.find(function (t) { return t.u === v && t.id !== id; }) : null;
        var msg = /\s/.test(un.value.trim()) ? 'The username cannot have spaces.' : (other ? 'This username is already used by ' + other.name + '. Choose another username.' : '');
        un.setCustomValidity(msg); un.classList.toggle('is-invalid', !!msg);
        document.getElementById('usernameTaken').textContent = msg;
    }
    document.getElementById('username').addEventListener('input', checkUsername);
    form.addEventListener('gt:filled', checkUsername);

    pw.addEventListener('input', function () {
        var cur = document.getElementById('current_password');
        cur.required = !cur.disabled && pw.value !== '';
    });
    document.getElementById('pwGenerate').addEventListener('click', function () {
        var cur = document.getElementById('current_password');
        setTimeout(function () { cur.required = !cur.disabled && pw.value !== ''; });
    });
    document.getElementById('pwToggle').addEventListener('click', function () { show(pw.type === 'password'); });
    document.getElementById('pwGenerate').addEventListener('click', function () { pw.value = generate(); show(true); });
    document.getElementById('pwCopy').addEventListener('click', function () {
        if (!pw.value) return;
        var icon = this.querySelector('i');
        var done = function () { icon.className = 'bi bi-clipboard-check'; setTimeout(function () { icon.className = 'bi bi-clipboard'; }, 1500); };
        if (navigator.clipboard) navigator.clipboard.writeText(pw.value).then(done);
        else { pw.type = 'text'; pw.select(); document.execCommand('copy'); done(); }
    });
});
</script>
<?= $this->endSection() ?>
