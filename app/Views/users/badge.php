<?php
use App\Libraries\Barcode;
use App\Models\UserModel;

$company = gt_setting('app_name', 'Glass Trust');
$qr      = Barcode::type() === 'qr';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= count($users) === 1 ? esc($users[0]['name']) . ' · Badge' : 'User badges' ?></title>
<?= gt_favicon_tag() ?>
<style>
    /* ID badges, credit-card size (2.125 x 3.375 in, portrait), several per letter page. */
    @page { size: letter; margin: .4in; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; color: #0e1c29; font-family: Arial, Helvetica, sans-serif; }
    .sheet { display: flex; flex-wrap: wrap; gap: .2in; }
    .badge { width: 2.125in; height: 3.375in; border: 1px solid #b9c6cf; border-radius: .12in; overflow: hidden; display: flex; flex-direction: column; align-items: center; text-align: center; break-inside: avoid; page-break-inside: avoid; }
    .band { width: 100%; background: linear-gradient(135deg, #0e7490, #0b4f6c); padding: .1in .1in .32in; }
    .band img { height: .42in; max-width: 100%; background: #fff; border-radius: .06in; padding: .03in .06in; }
    .avatar { width: .78in; height: .78in; border-radius: 50%; margin-top: -.3in; background: #e6f3f7; border: .04in solid #fff; display: flex; align-items: center; justify-content: center; font-size: 22pt; font-weight: 800; color: #0e7490; overflow: hidden; }
    .avatar { position: relative; }
    .avatar img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; background: #fff; }
    .name { font-size: 12.5pt; font-weight: 800; line-height: 1.1; margin: .06in .1in 0; }
    .role { margin-top: .04in; font-size: 7pt; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: #fff; background: #0e7490; border-radius: 99px; padding: .02in .1in; }
    .co { font-size: 7.5pt; color: #55636e; margin-top: .05in; padding: 0 .1in; }
    .user { font-size: 7.5pt; margin-top: .02in; }
    .code { margin-top: auto; padding: 0 .12in .08in; width: 100%; }
    .code svg { width: 100%; height: .38in; display: block; }
    .code svg.gt-qr { width: .78in !important; height: .78in !important; margin: 0 auto !important; }
    .code div { font-size: 7pt; font-weight: 700; letter-spacing: .12em; margin-top: 1px; }
    .foot { width: 100%; background: #0b4f6c; color: #fff; font-size: 6.5pt; letter-spacing: .08em; padding: .04in; }
    @media screen { body { background: #e9edf0; padding: 24px; } .badge { background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.18); } }
</style>
</head>
<body>
<div class="sheet">
<?php foreach ($users as $u):
    $code     = sprintf('USR-%04d', (int) $u['id']);
    $initials = strtoupper(implode('', array_map(static fn ($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim((string) $u['name'])) ?: [], 0, 2))));
    // A dealer works for their client; everyone else for this company.
    $org      = $u['role'] === 'dealer' ? ($u['client_company'] ?: $u['client_name'] ?: $u['company']) : ($u['company'] ?: $company); ?>
    <div class="badge">
        <div class="band"><img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>"></div>
        <div class="avatar"><?= esc($initials ?: '?') ?><?php if ($u['role'] === 'dealer' && $u['logo']): ?><img src="<?= base_url($u['logo']) ?>" alt="" onerror="this.remove()"><?php endif ?></div>
        <div class="name"><?= esc($u['name']) ?></div>
        <div class="role"><?= esc(UserModel::ROLES[$u['role']] ?? $u['role']) ?></div>
        <?php if ($org): ?><div class="co"><?= esc($org) ?></div><?php endif ?>
        <?php if ($u['username']): ?><div class="user">@<?= esc($u['username']) ?></div><?php endif ?>
        <div class="code"><?= Barcode::svg($code, 1.4, 40) ?><div><?= esc($code) ?></div></div>
        <div class="foot"><?= esc(strtoupper($company)) ?></div>
    </div>
<?php endforeach ?>
</div>
<script>window.onload = function () { window.focus(); window.print(); };</script>
</body>
</html>
