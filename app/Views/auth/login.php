<?php
helper('branding');
$pageTitle = 'Sign in';
$bodyClass = 'gt-auth';
?>
<?= $this->extend('layouts/base') ?>

<?= $this->section('body') ?>
<style>
    body.gt-auth { background: #071521; overflow-x: hidden; }

    /* ---------- Animated background ---------- */
    .gtl-bg { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none;
        background: radial-gradient(1200px 800px at 50% 120%, #0f4f6a 0%, transparent 60%),
                    linear-gradient(160deg, #06121c 0%, #0a2233 45%, #0b3346 100%); }
    .gtl-blob { position: absolute; border-radius: 50%; filter: blur(70px); opacity: .55; mix-blend-mode: screen; }
    .gtl-blob.b1 { width: 520px; height: 520px; left: -120px; top: -120px; background: #22b4d9; animation: gtlDrift1 18s ease-in-out infinite alternate; }
    .gtl-blob.b2 { width: 460px; height: 460px; right: -140px; bottom: -120px; background: #1a8bb0; animation: gtlDrift2 22s ease-in-out infinite alternate; }
    .gtl-blob.b3 { width: 340px; height: 340px; right: 18%; top: 8%; background: #7fd6f0; opacity: .3; animation: gtlDrift3 26s ease-in-out infinite alternate; }
    @keyframes gtlDrift1 { to { transform: translate(180px, 140px) scale(1.15); } }
    @keyframes gtlDrift2 { to { transform: translate(-200px, -120px) scale(1.2); } }
    @keyframes gtlDrift3 { to { transform: translate(-160px, 220px) scale(.85); } }

    /* glass mosaic */
    .gtl-mosaic { --cols: 16; --rows: 9; position: absolute; inset: 0; width: 100vw; height: 100vh; height: 100dvh; display: grid; gap: 7px; padding: 7px; overflow: hidden;
        grid-template-columns: repeat(var(--cols), 1fr); grid-auto-rows: calc((100vh - 7px * (var(--rows) + 1)) / var(--rows)); grid-auto-flow: dense; }
    @media (max-aspect-ratio: 4/3) { .gtl-mosaic { --cols: 10; --rows: 10; } }
    .gtl-tile { position: relative; overflow: hidden; border-radius: 8px;
        border: 1px solid rgba(255,255,255,var(--b, .16));
        background: linear-gradient(var(--ang, 135deg), rgba(140,220,245,var(--a, .10)), rgba(255,255,255,.015) 70%);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.22), inset 0 -10px 20px rgba(0,0,0,.18);
        opacity: 0; animation: gtlTileIn .7s var(--in, 0s) cubic-bezier(.2,.8,.2,1) forwards; }
    .gtl-tile.w2 { grid-column: span 2; }
    .gtl-tile.h2 { grid-row: span 2; }
    .gtl-tile::after { content: ""; position: absolute; inset: 0;
        background: linear-gradient(115deg, transparent 38%, rgba(255,255,255,.38) 50%, transparent 62%);
        background-size: 260% 100%; background-position: 160% 0; animation: gtlGlint var(--gd, 9s) var(--g, 0s) ease-in-out infinite; }
    .gtl-tile.glow { animation: gtlTileIn .7s var(--in, 0s) cubic-bezier(.2,.8,.2,1) forwards, gtlPulse 5s calc(var(--in, 0s) + 1s) ease-in-out infinite alternate; }
    @keyframes gtlTileIn { 0% { opacity: 0; transform: scale(.6) rotate(-4deg); } 100% { opacity: 1; transform: none; } }
    @keyframes gtlPulse { 0% { background-color: rgba(34,180,217,0); } 100% { background-color: rgba(34,180,217,.22); } }
    @keyframes gtlGlint { 0%, 70% { background-position: 160% 0; } 100% { background-position: -60% 0; } }
    .gtl-spot { position: absolute; inset: 0; mix-blend-mode: screen;
        background: radial-gradient(420px circle at var(--mx, 50%) var(--my, 40%), rgba(120,215,245,.22), transparent 60%); }
    .gtl-vignette { position: absolute; inset: 0; background: radial-gradient(ellipse at center, rgba(5,15,24,.55) 0%, rgba(5,15,24,.15) 45%, rgba(5,15,24,.6) 100%); }

    /* ---------- Stage & card ---------- */
    .gtl-stage { position: relative; z-index: 1; min-height: 100vh; width: 100%; display: flex; align-items: center; justify-content: center; padding: 24px 16px; }
    .gtl-card-wrap { position: relative; width: 100%; max-width: 430px; border-radius: 30px; padding: 1.5px;
        background: conic-gradient(from var(--gtl-angle, 0deg), rgba(34,180,217,.0), rgba(34,180,217,.9), rgba(255,255,255,.9), rgba(34,180,217,.0) 40%, rgba(34,180,217,.0));
        animation: gtlEnter .9s cubic-bezier(.2,.8,.2,1) both, gtlSpin 6s linear infinite;
        box-shadow: 0 40px 100px rgba(0,0,0,.45), 0 0 80px rgba(34,180,217,.18); }
    @property --gtl-angle { syntax: '<angle>'; initial-value: 0deg; inherits: false; }
    @keyframes gtlSpin { to { --gtl-angle: 360deg; } }
    @keyframes gtlEnter {
        0%   { opacity: 0; transform: translateY(46px) scale(.94); filter: blur(12px); }
        100% { opacity: 1; transform: none; filter: none; }
    }
    .gtl-card { position: relative; border-radius: 28.5px; padding: 40px 38px 30px; overflow: hidden;
        background: rgba(255,255,255,.93); backdrop-filter: blur(24px) saturate(1.4); -webkit-backdrop-filter: blur(24px) saturate(1.4); }
    .gtl-card::before { content: ""; position: absolute; inset: -40% -60%; pointer-events: none;
        background: linear-gradient(115deg, transparent 42%, rgba(255,255,255,.75) 50%, transparent 58%);
        transform: translateX(-60%); animation: gtlSheen 1.4s .55s ease-out both; }
    @keyframes gtlSheen { 0% { opacity: 1; } 80% { opacity: 1; } 100% { transform: translateX(60%); opacity: 0; } }

    .gtl-logo { display: block; width: 80%; margin: 0 auto 6px; filter: drop-shadow(0 12px 20px rgba(15,60,90,.22));
        animation: gtlPop .8s .35s cubic-bezier(.2,1.3,.4,1) both; }
    @keyframes gtlPop { 0% { opacity: 0; transform: scale(.7) translateY(10px); } 100% { opacity: 1; transform: none; } }
    .gtl-sub { text-align: center; color: #6b7c8a; font-size: .9rem; margin: 0 0 26px; animation: gtlUp .6s .6s ease-out both; }

    .gtl-item { animation: gtlUp .6s ease-out both; }
    .gtl-d1 { animation-delay: .7s; }
    .gtl-d2 { animation-delay: .82s; }
    .gtl-d3 { animation-delay: .94s; }
    @keyframes gtlUp { 0% { opacity: 0; transform: translateY(14px); } 100% { opacity: 1; transform: none; } }

    .gtl-card .input-group { border-radius: 14px; transition: box-shadow .2s ease, transform .2s ease; }
    .gtl-card .input-group:focus-within { box-shadow: 0 0 0 .25rem rgba(34,180,217,.18); transform: translateY(-1px); }
    .gtl-card .input-group:focus-within .input-group-text { color: #1a8bb0; }
    .gtl-card .form-control:focus { box-shadow: none; }
    .gtl-eye { cursor: pointer; border-left: 0; transition: color .15s ease; }
    .gtl-eye:hover { color: #1a8bb0; }
    .gtl-card .form-control#password { border-right: 0; }
    .gtl-card .input-group-text, .gtl-card .form-control { background-color: #f4f8fb; }

    .gtl-btn { position: relative; overflow: hidden; padding: .8rem 1.1rem; font-weight: 600; letter-spacing: .02em; border-radius: 14px; }
    .gtl-btn i { transition: transform .2s ease; }
    .gtl-btn:hover i { transform: translateX(4px); }
    .gtl-btn::after { content: ""; position: absolute; top: 0; bottom: 0; width: 40%; left: -60%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,.45), transparent); transform: skewX(-20deg); animation: gtlBtnShine 4.5s 1.6s ease-in-out infinite; }
    @keyframes gtlBtnShine { 0% { left: -60%; } 30%, 100% { left: 130%; } }

    .gtl-foot { text-align: center; margin-top: 22px; font-size: .75rem; color: rgba(255,255,255,.55); letter-spacing: .08em; text-transform: uppercase; animation: gtlUp .6s 1.1s ease-out both; }

    .gtl-card .alert { animation: gtlShake .45s .9s both; }
    @keyframes gtlShake { 0%,100% { transform: none; } 20%,60% { transform: translateX(-6px); } 40%,80% { transform: translateX(6px); } }

    [data-bs-theme="dark"] .gtl-card { background: rgba(14,26,38,.88); }
    [data-bs-theme="dark"] .gtl-logo { filter: drop-shadow(0 0 2px rgba(255,255,255,.9)) drop-shadow(0 0 10px rgba(255,255,255,.35)); }
    [data-bs-theme="dark"] .gtl-card .input-group-text, [data-bs-theme="dark"] .gtl-card .form-control { background-color: rgba(255,255,255,.05); }
    [data-bs-theme="dark"] .gtl-card::before { background: linear-gradient(115deg, transparent 42%, rgba(255,255,255,.12) 50%, transparent 58%); }

    @media (max-width: 480px) { .gtl-card { padding: 32px 22px 24px; } .gtl-mosaic { --cols: 5; --rows: 11; } }
    @media (prefers-reduced-motion: reduce) {
        .gtl-tile { opacity: 1; }
        .gtl-bg *, .gtl-bg *::after, .gtl-card-wrap, .gtl-card::before, .gtl-logo, .gtl-sub, .gtl-item, .gtl-btn::after, .gtl-foot, .gtl-card .alert { animation: none !important; }
    }
</style>

<div class="gtl-bg" aria-hidden="true">
    <div class="gtl-blob b1"></div>
    <div class="gtl-blob b2"></div>
    <div class="gtl-blob b3"></div>
    <div class="gtl-mosaic">
        <?php mt_srand(7); for ($i = 0; $i < 160; $i++):
            $r = mt_rand(0, 99);
            $cls = $r < 10 ? ' w2 h2' : ($r < 22 ? ' w2' : ($r < 32 ? ' h2' : ''));
            if (mt_rand(0, 99) < 14) $cls .= ' glow';
            $style = sprintf('--a:%.2f;--b:%.2f;--ang:%ddeg;--in:%.2fs;--g:%.1fs;--gd:%ds',
                mt_rand(4, 22) / 100, mt_rand(10, 26) / 100, mt_rand(100, 250), mt_rand(0, 90) / 100, mt_rand(10, 120) / 10, mt_rand(8, 14)); ?>
            <div class="gtl-tile<?= $cls ?>" style="<?= $style ?>"></div>
        <?php endfor ?>
    </div>
    <div class="gtl-spot"></div>
    <div class="gtl-vignette"></div>
</div>

<div class="gtl-stage">
    <div style="width: 100%; max-width: 430px;">
        <div class="gtl-card-wrap">
            <div class="gtl-card">
                <img class="gtl-logo" src="<?= gt_asset('logo') ?>" alt="<?= esc(gt_setting('app_name')) ?>">
                <p class="gtl-sub">Welcome back. Sign in to continue.</p>

                <?php if (session('error')): ?>
                    <div class="alert alert-danger py-2"><?= esc(session('error')) ?></div>
                <?php elseif (session('notice')): ?>
                    <div class="alert alert-success py-2"><?= esc(session('notice')) ?></div>
                <?php elseif (\App\Libraries\SystemLock::isLocked()): ?>
                    <div class="alert alert-warning py-2"><?= esc(\App\Libraries\SystemLock::MESSAGE) ?></div>
                <?php endif ?>

                <form method="post" action="<?= site_url('login') ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3 gtl-item gtl-d1">
                        <label class="form-label" for="login">Username or email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control" id="login" name="login" value="<?= esc(old('login')) ?>" required autofocus>
                        </div>
                    </div>
                    <div class="mb-4 gtl-item gtl-d2">
                        <label class="form-label" for="password">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required>
                            <button class="input-group-text gtl-eye" type="button" id="gtlEye" aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>
                    <button class="btn btn-gt gtl-btn w-100 gtl-item gtl-d3" type="submit">Sign in <i class="bi bi-arrow-right ms-1"></i></button>
                </form>
            </div>
        </div>
        <div class="gtl-foot">Glass Manufacturing</div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var eye = document.getElementById('gtlEye'), pw = document.getElementById('password');
    if (eye && pw) eye.addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        eye.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        eye.title = eye.getAttribute('aria-label');
        pw.focus();
    });
})();
(function () {
    var bg = document.querySelector('.gtl-bg');
    if (!bg || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    window.addEventListener('pointermove', function (e) {
        bg.style.setProperty('--mx', e.clientX + 'px');
        bg.style.setProperty('--my', e.clientY + 'px');
    });
})();
</script>
<?= $this->endSection() ?>
