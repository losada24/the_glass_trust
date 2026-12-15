<?php
use App\Models\UserModel;

helper('branding');

$company = gt_setting('app_name', 'Glass Trust');
$cStreet = gt_setting('company_address');
$cCity   = trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))])));
$cPhone  = gt_setting('company_phone');
$cEmail  = gt_setting('company_email');
$date    = static fn ($d) => $d ? date('F j, Y g:i A', strtotime($d)) : '—';
$org     = $u['role'] === 'dealer' ? trim(($u['client_company'] ?: '') . ($u['client_name'] ? ' · ' . $u['client_name'] : ''), ' ·') : '';
$rows    = [
    'Name'      => $u['name'],
    'User code' => sprintf('USR-%04d', (int) $u['id']),
    'Type'      => UserModel::ROLES[$u['role']] ?? $u['role'],
    'Status'    => (int) $u['is_active'] === 1 ? 'Active' : 'Inactive',
    'Email'     => $u['email'],
    'Phone'     => $u['phone'],
    'Company'   => $u['company'],
    'Address'   => $u['address'],
];
if ($u['role'] === 'dealer') {
    $rows['Client'] = $org ?: 'Not linked yet';
}
$rows += ['Created' => $date($u['created_at']), 'Last sign-in' => $date($u['last_login'])];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($u['name']) ?> · User info · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink: #0e1c29; --muted: #64768a; --line: #dfe7ee; --teal: #1a8bb0; --teal-dark: #0f6e8c; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #eef3f9; color: var(--ink); font: 13.5px/1.45 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 10px; padding: 12px 24px; background: rgba(255, 255, 255, .92); border-bottom: 1px solid var(--line); }
        .bar span { margin-right: auto; font-weight: 600; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border: 1px solid var(--line); border-radius: 10px; background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; }
        .btn.primary { color: #fff; border: 0; background: linear-gradient(135deg, #22b4d9, var(--teal-dark)); }
        .sheet { max-width: 820px; margin: 24px auto; padding: 40px 44px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(15, 60, 90, .12); }
        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 18px; border-bottom: 3px solid var(--teal); }
        header.doc img { display: block; height: 70px; width: auto; max-width: 250px; object-fit: contain; }
        .co { text-align: right; font-size: 12px; color: var(--muted); }
        .co strong { display: block; margin-bottom: 2px; font-size: 15px; color: var(--ink); }
        h1 { margin: 22px 0 2px; font-size: 26px; letter-spacing: -.02em; }
        .sub { color: var(--muted); margin-bottom: 18px; }
        h2 { margin: 22px 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--teal-dark); }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        td:first-child { width: 170px; color: var(--muted); font-weight: 600; }
        .login { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
        .login div { border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; }
        .login span { display: block; font-size: 10.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        .login b { display: block; margin-top: 4px; font-size: 15px; word-break: break-all; }
        .login .pw b { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .04em; }
        .login .none { color: var(--muted); font-size: 12px; font-weight: 500; }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .chips span { border: 1px solid var(--line); border-radius: 99px; padding: 3px 10px; font-size: 12px; font-weight: 600; }
        .note { margin-top: 18px; padding: 10px 14px; border-radius: 10px; background: #fff7e6; color: #8a5a0b; font-size: 12px; }
        .sign { display: grid; grid-template-columns: 1fr 1fr 150px; gap: 28px; margin-top: 46px; }
        .sign div { padding-top: 6px; border-top: 1px solid var(--ink); font-size: 11px; color: var(--muted); }
        @page { size: letter; margin: 12mm; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; } }
        @media (max-width: 700px) { .sheet { padding: 22px 16px; } .login { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="bar">
    <span><?= esc($u['name']) ?> · user info</span>
    <button class="btn primary" onclick="window.print()">&#128424;&nbsp;Print</button>
    <button class="btn" onclick="window.close()">Close</button>
</div>
<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="co">
            <strong><?= esc($company) ?></strong>
            <?php if ($cStreet): ?><div><?= esc($cStreet) ?></div><?php endif ?>
            <?php if ($cCity): ?><div><?= esc($cCity) ?></div><?php endif ?>
            <?php if ($cPhone): ?><div>Tel: <?= esc($cPhone) ?></div><?php endif ?>
            <?php if ($cEmail): ?><div><?= esc($cEmail) ?></div><?php endif ?>
        </div>
    </header>

    <h1><?= esc($u['name']) ?></h1>
    <div class="sub">User account · printed <?= date('F j, Y') ?></div>

    <h2>How to sign in</h2>
    <div class="login">
        <div><span>Address</span><b><?= esc(site_url('login')) ?></b></div>
        <div><span>Username or email</span><b><?= esc($u['username'] ?: $u['email']) ?></b></div>
        <div class="pw"><span>Password</span><?= $password !== null ? '<b>' . esc($password) . '</b>' : '<b class="none">Not shown: passwords are stored encrypted. Set a new one in Users and print right after saving.</b>' ?></div>
    </div>

    <h2>User data</h2>
    <table>
        <?php foreach ($rows as $k => $v): ?><tr><td><?= esc($k) ?></td><td><?= esc((string) ($v ?: '—')) ?></td></tr><?php endforeach ?>
    </table>

    <h2>Sections this user can open</h2>
    <div class="chips"><?php foreach ($sections as $s): ?><span><?= esc($s) ?></span><?php endforeach ?></div>

    <?php if ($password !== null): ?><div class="note">Keep this sheet private. The user should change the password after signing in for the first time.</div><?php endif ?>

    <div class="sign"><div>Delivered by</div><div>Received by (name &amp; signature)</div><div>Date</div></div>
</main>
<script>window.onload = function () { window.focus(); window.print(); };</script>
</body>
</html>
