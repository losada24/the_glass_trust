<?php
use App\Controllers\Dashboard;

helper('branding');
$pageTitle = $title ?? 'Dashboard';
$bodyClass = 'gt-app';
?>
<?= $this->extend('layouts/base') ?>

<?= $this->section('body') ?>
<div class="gt-shell">
    <aside class="gt-sidebar" id="gtSidebar">
        <a href="<?= site_url('dashboard') ?>" class="gt-brand">
            <img src="<?= gt_asset('logo') ?>" alt="<?= esc(gt_setting('app_name')) ?>">
        </a>
        <nav class="gt-nav">
            <?php foreach (Dashboard::MENU as $slug => [$label, $icon, $path]):
                if (! \App\Libraries\MenuAccess::can($slug)) {
                    continue;   // switched off for this user (Users → Menu access)
                } ?>
                <a href="<?= site_url($path) ?>" class="gt-nav-link <?= ($active ?? '') === $slug ? 'active' : '' ?>">
                    <i class="bi <?= $icon ?>"></i><span><?= esc($label) ?></span>
                    <?php if ($slug === 'sheets' && ($lowCount = count(gt_low_stock()))): ?>
                        <em class="gt-nav-badge" title="<?= $lowCount ?> low on stock"><?= $lowCount ?></em>
                    <?php endif ?>
                </a>
                <?php if (in_array($slug, ['home', 'new-quote', 'remnants', 'racks', 'factory', 'accounting'], true) || ($slug === 'sheets' && ! \App\Libraries\MenuAccess::can('remnants'))): ?>
                    <hr class="gt-nav-divider">
                <?php endif ?>
            <?php endforeach ?>
            <?php if (\App\Models\UserModel::isProtected((int) session('user_id'))): ?>
                <a href="<?= site_url('deploy') ?>" class="gt-nav-link <?= ($active ?? '') === 'deploy' ? 'active' : '' ?>"><i class="bi bi-cloud-upload"></i><span>Deploy</span></a>
            <?php endif ?>
        </nav>

        <div class="gt-date" id="gtDate">
            <div class="gt-date-day" data-d="day">--</div>
            <div class="gt-date-info">
                <div class="gt-date-weekday" data-d="weekday">&nbsp;</div>
                <div class="gt-date-month" data-d="month">&nbsp;</div>
            </div>
            <div class="gt-date-time" data-d="time">--:--</div>
        </div>
    </aside>

    <div class="gt-main">
        <header class="gt-topbar">
            <button class="gt-icon-btn d-lg-none" type="button" aria-label="Menu" onclick="document.getElementById('gtSidebar').classList.toggle('open')">
                <i class="bi bi-list"></i>
            </button>

            <nav class="gt-crumbs" aria-label="Breadcrumb">
                <a href="<?= site_url('dashboard') ?>">Dashboard</a>
                <i class="bi bi-chevron-right"></i>
                <span><?= esc($title ?? '') ?></span>
            </nav>

            <div class="gt-top-actions">
                <!-- Global search -->
                <div class="gt-gsearch" id="gtGSearch" data-url="<?= site_url('search') ?>">
                    <i class="bi bi-search"></i>
                    <input type="search" id="gtGSearchInput" placeholder="Search glass, sheets, clients or users…" autocomplete="off" spellcheck="false" aria-label="Global search">
                    <kbd class="gt-kbd" title="Press / to search">/</kbd>
                    <div class="gt-gsearch-panel" id="gtGSearchPanel" hidden></div>
                </div>

                <!-- Notifications: production requests (admins and users) + low-stock sheets -->
                <?php
                $alerts = \App\Libraries\MenuAccess::can('sheets') ? gt_low_stock() : [];
                $notes  = gt_notifications();
                $nCount = count($alerts) + count($notes);
                ?>
                <div class="dropdown" id="gtBell" data-poll="<?= site_url('notifications/poll') ?>" data-popup="<?= gt_setting('alert_popup_on', '1') === '1' ? '1' : '0' ?>" data-max="<?= $notes ? max(array_map('intval', array_column($notes, 'id'))) : 0 ?>" data-alerts="<?= count($alerts) ?>">
                    <button class="gt-icon-btn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <?php if ($nCount): ?><span class="gt-bell-dot<?= $notes ? ' is-req' : '' ?>"><?= $nCount ?></span><?php endif ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end gt-notif">
                        <div class="gt-notif-head">Notifications<?php if ($nCount): ?><span><?= $nCount ?></span><?php endif ?></div>
                        <div class="gt-notif-list">
                        <?php if (! $nCount): ?>
                            <div class="gt-notif-empty"><i class="bi bi-check2-circle"></i>You're all caught up</div>
                        <?php endif ?>
                        <?php foreach ($notes as $n): ?>
                            <?php $lvl = \App\Models\NotificationModel::level((string) $n['type'], (string) $n['body']);
                            [$icStyle, $icon] = \App\Models\NotificationModel::LEVEL_ICONS[$lvl]; ?>
                            <div class="gt-notif-row" data-id="<?= (int) $n['id'] ?>">
                                <a class="gt-notif-item is-req" href="<?= site_url('notifications/' . $n['id']) ?>">
                                    <span class="gt-notif-ic is-req"<?= $icStyle !== '' ? ' style="' . $icStyle . '"' : '' ?>><i class="bi <?= $icon ?>"></i></span>
                                    <span>
                                        <strong><?= esc($n['title']) ?></strong>
                                        <small><?= esc((string) $n['body']) ?> · <?= esc(date('M j, g:i A', strtotime((string) $n['created_at']))) ?></small>
                                    </span>
                                </a>
                                <button type="button" class="gt-notif-x" data-url="<?= site_url('notifications/' . $n['id'] . '/dismiss') ?>" aria-label="Delete notification" title="Delete">&times;</button>
                            </div>
                        <?php endforeach ?>
                        <?php foreach (array_slice($alerts, 0, 6) as $l): ?>
                            <a class="gt-notif-item" href="<?= site_url('sheets') ?>">
                                <span class="gt-notif-ic <?= (int) $l['quantity'] === 0 ? 'is-zero' : '' ?>"><i class="bi bi-exclamation-triangle-fill"></i></span>
                                <span>
                                    <strong><?= (int) $l['quantity'] === 0 ? 'Out of stock' : 'Low stock' ?> · <?= (int) $l['quantity'] ?> left</strong>
                                    <small><?= esc($l['thickness']) ?> <?= esc($l['laminate']) ?> · <?= esc($l['exterior_tint']) ?> / <?= esc($l['interior_glass']) ?> · <?= rtrim(rtrim(number_format((float) $l['width'], 3, '.', ''), '0'), '.') ?>&Prime;&times;<?= rtrim(rtrim(number_format((float) $l['height'], 3, '.', ''), '0'), '.') ?>&Prime; (min <?= (int) $l['min_alert'] ?>)</small>
                                </span>
                            </a>
                        <?php endforeach ?>
                        <?php if (count($alerts) > 6): ?><a class="gt-notif-more" href="<?= site_url('sheets') ?>">View all <?= count($alerts) ?> alerts</a><?php endif ?>
                        </div>
                        <?php // Clear all: deletes every notification of the bell, the Super Rush / overdue ones too (low-stock alerts go away when the sheets are restocked) ?>
                        <form method="post" action="<?= site_url('notifications/clear') ?>" class="gt-notif-clear"<?= $notes ? '' : ' hidden' ?>>
                            <?= csrf_field() ?>
                            <button type="submit"><i class="bi bi-trash3"></i> Clear all</button>
                        </form>
                    </div>
                </div>

                <!-- Light / dark -->
                <button class="gt-icon-btn" type="button" id="gtThemeToggle" aria-label="Toggle dark mode" title="Light / dark">
                    <i class="bi bi-moon"></i>
                </button>

                <!-- User -->
                <div class="dropdown">
                    <button class="gt-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="gt-user-avatar"><?= esc(strtoupper(mb_substr((string) session('user_name'), 0, 1))) ?></span>
                        <span class="gt-user-name"><?= esc(session('user_name')) ?></span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#gtPasswordModal"><i class="bi bi-key me-2"></i>Change password</button></li>
                        <li><a class="dropdown-item" href="<?= site_url('settings') ?>"><i class="bi bi-sliders me-2"></i>Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= site_url('logout') ?>"><i class="bi bi-box-arrow-right me-2"></i>Sign out</a></li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="gt-content">
            <?php /* Validation errors from a modal form are shown inside that modal. */ ?>
            <?php if (session('errors') && old('_id') === null): ?>
                <div class="alert alert-danger"><ul class="mb-0">
                    <?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                </ul></div>
            <?php endif ?>
            <?= $this->renderSection('content') ?>
        </main>
    </div>
</div>

<div class="modal fade gt-form-modal" id="gtPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= site_url('account/password') ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title">Change password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($pwErrors = session('pw_errors')): ?>
                    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                        <?php foreach ($pwErrors as $e): ?><li><?= esc($e) ?></li><?php endforeach ?>
                    </ul></div>
                <?php endif ?>
                <div class="mb-3">
                    <label class="form-label" for="current_password">Current password</label>
                    <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="new_password">New password</label>
                    <input type="password" class="form-control" id="new_password" name="new_password" minlength="6" required autocomplete="new-password">
                    <div class="form-text">At least 6 characters.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="confirm_password">Confirm new password</label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required autocomplete="new-password">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Update password</button>
            </div>
        </form>
    </div>
</div>

<?php if (gt_mail_configured()): $mailCfg = \App\Libraries\Mailer::settings(); ?>
<!-- Email a document (quote, price list…) -->
<div class="modal fade gt-form-modal" id="gtMailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="" autocomplete="off">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title">Send by email</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="gt-mail-from"><i class="bi bi-send"></i><span>From <b><?= esc($mailCfg['from_name'] ?: gt_setting('app_name', 'Glass Trust')) ?></b> &lt;<?= esc($mailCfg['from_email']) ?>&gt;</span></div>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="mail_to">To</label>
                        <input type="email" class="form-control" id="mail_to" name="mail_to" required maxlength="190" placeholder="client@example.com">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="mail_cc">Cc <span class="text-muted text-lowercase">(optional)</span></label>
                        <input type="email" class="form-control" id="mail_cc" name="mail_cc" maxlength="190">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mail_subject">Subject</label>
                        <input class="form-control" id="mail_subject" name="mail_subject" required maxlength="200">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mail_message">Message</label>
                        <textarea class="form-control" id="mail_message" name="mail_message" rows="6" maxlength="3000"></textarea>
                        <div class="form-text">The document is included in the email below your message, with your logo.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gt" id="gtMailSend"><i class="bi bi-send me-1"></i>Send email</button>
            </div>
        </form>
    </div>
</div>
<?php endif ?>

<!-- Confirmation dialog (used by every delete / reset). Custom overlay so it can sit on top of any Bootstrap modal. -->
<div class="gt-confirm" id="gtConfirm" hidden>
    <div class="gt-confirm-card" role="alertdialog" aria-modal="true" aria-labelledby="gtConfirmTitle" aria-describedby="gtConfirmText">
        <div class="gt-confirm-icon" id="gtConfirmIcon"><i class="bi bi-trash3"></i></div>
        <h5 id="gtConfirmTitle">Are you sure?</h5>
        <p id="gtConfirmText" class="text-muted"></p>
        <div class="gt-confirm-actions">
            <button type="button" class="btn btn-light" id="gtConfirmCancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="gtConfirmOk">Delete</button>
        </div>
    </div>
</div>

<?php if (session('success')): ?>
    <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3" style="z-index:2000">
        <div class="toast gt-toast" id="gtToast" role="status" data-bs-delay="4000">
            <div class="gt-toast-icon"><i class="bi bi-check-lg"></i></div>
            <div class="gt-toast-body"><strong>Success</strong><span><?= esc(session('success')) ?></span></div>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            <div class="gt-toast-bar"></div>
        </div>
    </div>
<?php endif ?>

<?php if ($dup = session('duplicate')): ?>
    <div class="modal fade gt-modal" id="gtDuplicateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center p-4">
                    <div class="gt-modal-icon"><i class="bi bi-exclamation-triangle"></i></div>
                    <h5 class="mt-3 mb-1"><?= esc(session('duplicate_title') ?? 'This glass already exists') ?></h5>
                    <p class="text-muted mb-3"><?= esc(session('duplicate_text') ?? 'A glass with this exact combination is already registered.') ?></p>
                    <dl class="gt-combo">
                        <?php foreach ($dup as $label => $value): ?>
                            <dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd>
                        <?php endforeach ?>
                    </dl>
                    <button type="button" class="btn btn-gt w-100" data-bs-dismiss="modal">Got it</button>
                </div>
            </div>
        </div>
    </div>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<style>
.gt-live-toasts { position: fixed; right: 16px; bottom: 16px; z-index: 2000; display: flex; flex-direction: column; gap: 10px; width: 360px; max-width: calc(100vw - 32px); }
.gt-live-toast { position: relative; display: flex; gap: 12px; padding: 12px 34px 12px 12px; border-radius: 14px; background: var(--gt-card, #fff); color: var(--gt-ink, #0e1c29); text-decoration: none; box-shadow: 0 12px 32px rgba(14, 28, 41, .22); border-left: 4px solid #1a8bb0; animation: gt-live-in .25s ease-out; }
.gt-live-toast:hover { color: var(--gt-ink, #0e1c29); }
.gt-live-toast.is-late, .gt-live-toast.is-rush { border-left-color: #c0392b; }
.gt-live-toast.is-soon { border-left-color: #f59e0b; }
.gt-live-toast strong { display: block; font-size: .88rem; }
.gt-live-toast small { display: block; color: var(--gt-muted, #64768a); font-size: .78rem; line-height: 1.3; }
.gt-live-x { position: absolute; top: 6px; right: 8px; border: 0; background: none; color: var(--gt-muted, #64768a); font-size: 1.2rem; line-height: 1; }
[data-bs-theme="dark"] .gt-live-toast { background: #16232f; color: #e6edf3; }
/* The bell shows about 3 notifications; the rest scroll inside the panel with a thin scrollbar. */
.gt-notif-list { max-height: 340px; overflow-y: auto; overscroll-behavior: contain; margin-right: -4px; padding-right: 4px; scrollbar-width: thin; scrollbar-color: rgba(100, 118, 138, .35) transparent; }
.gt-notif-list::-webkit-scrollbar { width: 6px; }
.gt-notif-list::-webkit-scrollbar-track { background: transparent; }
.gt-notif-list::-webkit-scrollbar-thumb { background: rgba(100, 118, 138, .3); border-radius: 999px; }
.gt-notif-list:hover::-webkit-scrollbar-thumb { background: rgba(100, 118, 138, .55); }
[data-bs-theme="dark"] .gt-notif-list { scrollbar-color: rgba(230, 237, 243, .25) transparent; }
[data-bs-theme="dark"] .gt-notif-list::-webkit-scrollbar-thumb { background: rgba(230, 237, 243, .22); }
.gt-notif-clear { margin: 6px 0 0 !important; padding-top: 6px; border-top: 1px solid rgba(100, 118, 138, .15); }
.gt-notif-row { position: relative; }
.gt-notif-row > .gt-notif-item { padding-right: 34px; }
.gt-notif-x { position: absolute; top: 8px; right: 8px; width: 24px; height: 24px; display: flex; align-items: center; justify-content: center; border: 0; border-radius: 50%; background: none; color: var(--gt-muted, #64768a); font-size: 1.15rem; line-height: 1; opacity: .55; }
.gt-notif-x:hover, .gt-notif-x:focus-visible { opacity: 1; background: rgba(192, 57, 43, .1); color: #c0392b; }
.gt-notif-x:disabled { opacity: .25; }
.gt-notif-clear[hidden], .gt-notif-empty[hidden] { display: none !important; }
@keyframes gt-live-in { from { transform: translateY(12px); opacity: 0; } to { transform: none; opacity: 1; } }
</style>
<script src="<?= base_url('assets/js/topbar.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/topbar.js') ?>"></script>
<script>
/* Live bell: refreshes the notifications every minute; a new one (an API order, a deadline alert…) pops up with a sound
   and, once the browser allows it, as a desktop notification. Settings → Lead times turns the pop-up off. */
(function () {
    var bell = document.getElementById('gtBell');
    if (!bell || !window.fetch || !bell.dataset.poll) return;
    var KEY = 'gt_notif_seen', popup = bell.dataset.popup === '1', alerts = parseInt(bell.dataset.alerts, 10) || 0;
    var ICONS = <?= json_encode(\App\Models\NotificationModel::LEVEL_ICONS) ?>;
    var first = <?= json_encode(array_map(static fn ($n) => ['id' => (int) $n['id'], 'title' => (string) $n['title'], 'body' => (string) $n['body'], 'url' => site_url('notifications/' . $n['id']), 'level' => \App\Models\NotificationModel::level((string) $n['type'], (string) $n['body'])], array_slice($notes ?? [], 0, 6)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    function seen() { try { return parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) { return -1; } }
    function setSeen(v) { try { localStorage.setItem(KEY, String(v)); } catch (e) {} }
    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
    function icon(level) {
        var ic = ICONS[level] || ICONS.info, s = el('span', 'gt-notif-ic is-req');
        if (ic[0]) s.setAttribute('style', ic[0]);
        s.appendChild(el('i', 'bi ' + ic[1]));
        return s;
    }

    function render(items, count) {
        var menu = bell.querySelector('.gt-notif'), list = menu.querySelector('.gt-notif-list');
        menu.querySelectorAll('.gt-notif-row[data-id]').forEach(function (n) { n.remove(); });
        var at = null;
        items.forEach(function (n) {
            var row = el('div', 'gt-notif-row'), a = el('a', 'gt-notif-item is-req'), t = el('span'), x = el('button', 'gt-notif-x');
            row.dataset.id = n.id; a.href = n.url;
            t.appendChild(el('strong', '', n.title));
            t.appendChild(el('small', '', (n.body || '') + ' · ' + n.when));
            a.appendChild(icon(n.level)); a.appendChild(t);
            x.type = 'button'; x.dataset.url = n.dismiss; x.title = 'Delete'; x.setAttribute('aria-label', 'Delete notification'); x.innerHTML = '&times;';
            row.appendChild(a); row.appendChild(x);
            if (at) at.after(row); else list.prepend(row);
            at = row;
        });
        counts(count);
    }
    function counts(count) {
        var menu = bell.querySelector('.gt-notif'), head = menu.querySelector('.gt-notif-head'), total = count + alerts;
        var empty = menu.querySelector('.gt-notif-empty'), clear = menu.querySelector('.gt-notif-clear');
        if (!empty && !total) { empty = el('div', 'gt-notif-empty'); empty.appendChild(el('i', 'bi bi-check2-circle')); empty.appendChild(document.createTextNode("You're all caught up")); menu.querySelector('.gt-notif-list').prepend(empty); }
        if (empty) empty.hidden = total > 0;
        if (clear) clear.hidden = count === 0;
        var btn = bell.querySelector('.gt-icon-btn'), dot = btn.querySelector('.gt-bell-dot'), hs = head.querySelector('span');
        if (total) {
            if (!dot) { dot = el('span', 'gt-bell-dot'); btn.appendChild(dot); }
            dot.textContent = total; dot.classList.toggle('is-req', count > 0);
            if (!hs) { hs = el('span'); head.appendChild(hs); }
            hs.textContent = total;
        } else {
            if (dot) dot.remove();
            if (hs) hs.remove();
        }
    }

    var box = null;
    function toast(n) {
        if (!box) { box = el('div', 'gt-live-toasts'); box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
        var t = el('a', 'gt-live-toast is-' + (n.level || 'info')), txt = el('span'), x = el('button', 'gt-live-x');
        t.href = n.url;
        txt.appendChild(el('strong', '', n.title));
        txt.appendChild(el('small', '', n.body || ''));
        x.type = 'button'; x.setAttribute('aria-label', 'Close'); x.innerHTML = '&times;';
        x.addEventListener('click', function (e) { e.preventDefault(); t.remove(); });
        t.appendChild(icon(n.level)); t.appendChild(txt); t.appendChild(x);
        box.prepend(t);
        setTimeout(function () { t.remove(); }, n.level === 'late' || n.level === 'rush' || n.level === 'api' ? 30000 : 15000);
    }
    function beep() {
        try {
            var C = window.AudioContext || window.webkitAudioContext, c = new C(), o = c.createOscillator(), g = c.createGain();
            o.type = 'sine'; o.frequency.value = 880; g.gain.setValueAtTime(0.0001, c.currentTime);
            g.gain.exponentialRampToValueAtTime(0.25, c.currentTime + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + 0.5);
            o.connect(g); g.connect(c.destination); o.start(); o.stop(c.currentTime + 0.55);
        } catch (e) {}
    }
    function desktop(n) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        try { var d = new Notification(n.title, { body: n.body || '', tag: 'gt-' + n.id }); d.onclick = function () { window.focus(); location.href = n.url; }; } catch (e) {}
    }
    function announce(items) {
        var s = seen(), max = items.reduce(function (m, i) { return Math.max(m, i.id); }, parseInt(bell.dataset.max, 10) || 0);
        if (s < 0) return;                       // no storage: the bell still updates, no pop-ups
        if (s === 0) { setSeen(max); return; }   // first visit on this browser: nothing old pops up
        var fresh = items.filter(function (i) { return i.id > s; });
        if (fresh.length && popup) {
            fresh.slice(0, 3).reverse().forEach(toast);
            if (fresh.length > 3) toast({ id: 0, title: (fresh.length - 3) + ' more new notifications', body: 'Open the bell to see them all.', url: '#', level: 'info' });
            fresh.slice(0, 3).forEach(desktop);
            beep();
        }
        if (max > s) setSeen(max);
    }
    // Desktop notifications need the user's OK once: asked the first time the bell is opened.
    bell.querySelector('.gt-icon-btn').addEventListener('click', function () {
        if (popup && 'Notification' in window && Notification.permission === 'default') { try { Notification.requestPermission(); } catch (e) {} }
    });

    // × on a notification and "Clear all": deleted without reloading the page (a plain form post when scripts fail).
    var csrf = bell.querySelector('.gt-notif-clear input[type=hidden]');
    function send(url, done) {
        var f = new FormData();
        if (csrf) f.append(csrf.name, csrf.value);
        fetch(url, { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.csrf) document.querySelectorAll('input[name="' + d.csrf.name + '"]').forEach(function (i) { i.value = d.csrf.hash; });
                if (d && d.ok) { done(); counts(d.count); } else if (d && d.error) { alert(d.error); }
            })
            .catch(function () { location.reload(); });
    }
    bell.addEventListener('click', function (e) {
        var x = e.target.closest('.gt-notif-x');
        if (!x) return;
        e.preventDefault(); e.stopPropagation();
        var row = x.closest('.gt-notif-row');
        x.disabled = true;
        send(x.dataset.url, function () { if (row) row.remove(); });
    });
    var clearForm = bell.querySelector('.gt-notif-clear');
    if (clearForm) clearForm.addEventListener('submit', function (e) {
        e.preventDefault();
        send(clearForm.action, function () { bell.querySelectorAll('.gt-notif-row[data-id]').forEach(function (n) { n.remove(); }); });
    });

    announce(first);
    var stop = false;
    function poll() {
        if (stop) return;
        fetch(bell.dataset.poll, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
            .then(function (d) { if (!d || !d.ok) { stop = true; return; } render(d.items, d.count); announce(d.items); })
            .catch(function () { stop = true; }); // signed out or offline: stop until the next page load
    }
    setInterval(poll, 60000);
})();
/* GTMail.open(button): fills and opens the "Send by email" modal from a [data-gt-mail] button. */
(function () {
    var modalEl = document.getElementById('gtMailModal');
    if (!modalEl) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var form = modalEl.querySelector('form');

    function fill(b) {
        form.action = b.dataset.action;
        modalEl.querySelector('.modal-title').textContent = b.dataset.title || 'Send by email';
        document.getElementById('mail_to').value = b.dataset.to || '';
        document.getElementById('mail_cc').value = b.dataset.cc || '';
        document.getElementById('mail_subject').value = b.dataset.subject || '';
        document.getElementById('mail_message').value = b.dataset.message || '';
    }
    function open(b) {
        fill(b);
        // Bootstrap cannot stack modals: close the one this button lives in first.
        var parent = b.closest('.modal.show');
        if (parent) {
            parent.addEventListener('hidden.bs.modal', function once() { parent.removeEventListener('hidden.bs.modal', once); modal.show(); });
            bootstrap.Modal.getInstance(parent).hide();
        } else {
            modal.show();
        }
    }
    window.GTMail = { open: open };

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-gt-mail]');
        if (!b || b.disabled || b.dataset.mailManual === '1') return;
        e.preventDefault();
        open(b);
    });
    modalEl.addEventListener('shown.bs.modal', function () {
        var to = document.getElementById('mail_to');
        (to.value ? document.getElementById('mail_message') : to).focus();
    });
    form.addEventListener('submit', function () {
        var s = document.getElementById('gtMailSend');
        s.disabled = true; s.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending…';
    });
})();

/* GTConfirm.ask({title, text, confirmLabel, danger, icon}) -> Promise<boolean>
   Forms with data-confirm="message" are intercepted and only submitted after the user confirms. */
(function () {
    var root = document.getElementById('gtConfirm');
    var title = document.getElementById('gtConfirmTitle'), text = document.getElementById('gtConfirmText');
    var ok = document.getElementById('gtConfirmOk'), cancel = document.getElementById('gtConfirmCancel');
    var icon = document.getElementById('gtConfirmIcon');
    var resolver = null, lastFocus = null;

    function close(result) {
        root.classList.remove('is-open');
        setTimeout(function () { root.hidden = true; }, 160);
        document.removeEventListener('keydown', onKey, true);
        if (lastFocus && lastFocus.focus) lastFocus.focus();
        if (resolver) { var r = resolver; resolver = null; r(result); }
    }
    function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(false); }
        else if (e.key === 'Tab') { e.preventDefault(); (document.activeElement === ok ? cancel : ok).focus(); }
    }

    window.GTToast = {
        // Same look as the server-side toast, for actions that do not reload the page.
        show: function (message) {
            var box = document.getElementById('gtToastBox');
            if (!box) {
                box = document.createElement('div');
                box.id = 'gtToastBox';
                box.className = 'toast-container position-fixed top-0 start-50 translate-middle-x p-3';
                box.style.zIndex = 2000;
                document.body.appendChild(box);
            }
            var t = document.createElement('div');
            t.className = 'toast gt-toast';
            t.setAttribute('role', 'status');
            t.setAttribute('data-bs-delay', '3500');
            t.innerHTML = '<div class="gt-toast-icon"><i class="bi bi-check-lg"></i></div><div class="gt-toast-body"><strong>Success</strong><span></span></div>' +
                '<button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button><div class="gt-toast-bar" style="animation-duration:3.5s"></div>';
            t.querySelector('span').textContent = message;
            box.appendChild(t);
            t.addEventListener('hidden.bs.toast', function () { t.remove(); });
            bootstrap.Toast.getOrCreateInstance(t).show();
        }
    };

    window.GTConfirm = {
        ask: function (o) {
            o = o || {};
            lastFocus = document.activeElement;
            title.textContent = o.title || 'Are you sure?';
            text.textContent = o.text || '';
            ok.textContent = o.confirmLabel || 'Confirm';
            var danger = o.danger !== false;
            ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-gt');
            icon.className = 'gt-confirm-icon' + (danger ? '' : ' is-warn');
            cancel.hidden = !!o.hideCancel;
            icon.innerHTML = '<i class="bi ' + (o.icon || (danger ? 'bi-trash3' : 'bi-arrow-counterclockwise')) + '"></i>';
            root.hidden = false;
            requestAnimationFrame(function () { root.classList.add('is-open'); (o.hideCancel ? ok : cancel).focus(); });
            document.addEventListener('keydown', onKey, true);
            return new Promise(function (resolve) { resolver = resolve; });
        }
    };
    ok.addEventListener('click', function () { close(true); });
    cancel.addEventListener('click', function () { close(false); });
    root.addEventListener('mousedown', function (e) { if (e.target === root) close(false); });

    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f.matches || !f.matches('form[data-confirm]') || f._confirmed) return;
        e.preventDefault();
        GTConfirm.ask({
            title: f.dataset.confirmTitle || 'Delete this item?',
            text: f.dataset.confirm,
            confirmLabel: f.dataset.confirmLabel || 'Delete'
        }).then(function (yes) { if (yes) { f._confirmed = true; f.submit(); } });
    }, true);
})();

document.addEventListener('DOMContentLoaded', function () {
    var t = document.getElementById('gtToast');
    if (t) bootstrap.Toast.getOrCreateInstance(t).show();
<?php if (session('pw_errors')): ?>
    bootstrap.Modal.getOrCreateInstance(document.getElementById('gtPasswordModal')).show();
<?php endif ?>
    var m = document.getElementById('gtDuplicateModal');
    if (m) bootstrap.Modal.getOrCreateInstance(m).show();
});
(function () {
    var el = document.getElementById('gtDate');
    if (!el) return;
    var set = function (k, v) { el.querySelector('[data-d="' + k + '"]').textContent = v; };
    function tick() {
        var n = new Date();
        set('day', String(n.getDate()).padStart(2, '0'));
        set('weekday', n.toLocaleDateString('en-US', { weekday: 'long' }));
        set('month', n.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }));
        set('time', n.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }));
    }
    tick();
    setInterval(tick, 15000);
})();
</script>
<?= $this->endSection() ?>
