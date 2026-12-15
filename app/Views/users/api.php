<?php
helper('branding');

$company = gt_setting('app_name', 'Glass Trust');
$cStreet = gt_setting('company_address');
$cCity   = trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))])));
$cPhone  = gt_setting('company_phone');
$cEmail  = gt_setting('company_email');
$base    = rtrim(site_url('api/v1'), '/');
$login   = (string) ($u['username'] ?: $u['email']);
$org     = trim(($u['client_company'] ?: '') . ($u['client_name'] ? ' · ' . $u['client_name'] : ''), ' ·');
$pwShown = $password !== null ? $password : 'YOUR_PASSWORD';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($u['name']) ?> · API access · <?= esc($company) ?></title>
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
    
        pre { margin: 6px 0 0; padding: 12px 14px; border-radius: 10px; background: #0e1c29; color: #e6f1f8; font: 11.5px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; white-space: pre-wrap; word-break: break-word; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; background: #eef3f9; padding: 1px 5px; border-radius: 5px; }
        .ep td:first-child { width: 250px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; color: var(--ink); }
        .ep td:first-child b { color: var(--teal-dark); }
        p { margin: 6px 0; }
        ul { margin: 6px 0; padding-left: 20px; }
        .codes td:first-child { width: 70px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        @media print { pre { break-inside: avoid; } h2 { break-after: avoid; } }
    </style>
</head>
<body>
<div class="bar">
    <span><?= esc($u['name']) ?> · API access</span>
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

    <h1>API access</h1>
    <div class="sub"><?= esc($u['name']) ?><?= $org !== '' ? ' · ' . esc($org) : '' ?> · printed <?= date('F j, Y') ?></div>

    <h2>Credentials</h2>
    <div class="login">
        <div><span>API address</span><b><?= esc($base) ?></b></div>
        <div><span>Username</span><b><?= esc($login) ?></b></div>
        <div class="pw"><span>Password</span><?= $password !== null ? '<b>' . esc($password) . '</b>' : '<b class="none">The same password used to sign in to ' . esc($company) . '. It is stored encrypted and cannot be printed: set a new one in Users and print right after saving.</b>' ?></div>
    </div>
    <?php if ((int) $u['is_active'] !== 1 || ! $u['client_name']): ?>
        <div class="note">This account <?= (int) $u['is_active'] !== 1 ? 'is inactive' : 'is not linked to a client yet' ?>: the API will refuse it until an admin fixes it in Users.</div>
    <?php endif ?>

    <h2>How it works</h2>
    <p>Every request signs in with <b>HTTP Basic authentication</b> using the username and password above, and sends and receives <b>JSON</b>. Orders are priced with your price list and go straight to production: our team is notified and confirms them as orders.</p>

    <h2>Endpoints</h2>
    <table class="ep">
        <tr><td><b>GET</b> /glass</td><td>The glass you can order, with its <code>glass_id</code>, your price per sq ft and the super rush price.</td></tr>
        <tr><td><b>POST</b> /orders</td><td>Sends a new order. Returns the PO number and the code (<code>GL-…</code>) of each piece.</td></tr>
        <tr><td><b>GET</b> /orders/{PO or reference}</td><td>Where an order is: production requested, order number and the status of each piece.</td></tr>
        <tr><td><b>GET</b> /racks/{rack code}</td><td>Your glass in a rack (scan the rack label).</td></tr>
    </table>

    <h2>Example: list the glass</h2>
    <pre>curl -u "<?= esc($login) ?>:<?= esc($pwShown) ?>" <?= esc($base) ?>/glass</pre>

    <h2>Example: send an order</h2>
    <pre>curl -u "<?= esc($login) ?>:<?= esc($pwShown) ?>" -H "Content-Type: application/json" \
     -X POST <?= esc($base) ?>/orders -d '{
  "reference": "YOUR-PO-123",
  "project_name": "Smith residence",
  "job_address": "123 Main St",
  "super_rush": false,
  "items": [
    { "glass_id": 5, "width": 36, "height": 80, "quantity": 2, "mark": "W-1", "reference": "reference item" }
  ]
}'</pre>
    <ul>
        <li><code>reference</code> (order): your own order number. The same reference is never received twice.</li>
        <li><code>width</code> / <code>height</code>: inches (decimals allowed). <code>quantity</code>: whole number, 1 or more.</li>
        <li><code>mark</code>: optional, up to 60 characters. Item <code>reference</code>: optional, up to 180 characters. They are printed on every document and label.</li>
        <li><code>super_rush</code>: <code>true</code> prices every item at the glass's super rush price.</li>
        <li>Up to 500 items per order.</li>
    </ul>

    <h2>Example: follow an order</h2>
    <pre>curl -u "<?= esc($login) ?>:<?= esc($pwShown) ?>" <?= esc($base) ?>/orders/YOUR-PO-123</pre>

    <h2>Answers</h2>
    <table class="codes">
        <tr><td>200 / 201</td><td>OK (<code>"ok": true</code>).</td></tr>
        <tr><td>401</td><td>Wrong username or password. After 10 failed tries the address must wait 15 minutes.</td></tr>
        <tr><td>403</td><td>The account cannot use the API (inactive or not linked to a client).</td></tr>
        <tr><td>404</td><td>Order or rack not found.</td></tr>
        <tr><td>409</td><td>That order reference was already received (the answer includes its PO).</td></tr>
        <tr><td>422</td><td>Something in the order is not valid: <code>errors</code> lists each problem by item.</td></tr>
        <tr><td>503</td><td>The system is temporarily locked. Try again later.</td></tr>
    </table>

    <div class="note">Keep these credentials private: anyone with them can send orders for your account.</div>
</main>
<script>window.onload = function () { window.focus(); window.print(); };</script>
</body>
</html>
