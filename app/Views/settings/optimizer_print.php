<?php
use App\Libraries\OptimizerSettings;

$company = gt_setting('app_name', 'Glass Trust');
$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
$mm      = static fn ($v) => rtrim(rtrim(number_format((float) $v * 25.4, 1, '.', ''), '0'), '.');
$icons   = ['Cutting' => '✂', 'Processes' => '⚙', 'Edge deletion (LE)' => '▭', 'Labels' => '🏷', 'View & export' => '◉', 'Remnants' => '◰'];
$groups  = [];
foreach (OptimizerSettings::FIELDS as $k => $f) {
    $groups[$f[0]][$k] = $f;
}
[$remW, $remH] = OptimizerSettings::remnantMin();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Optimizer parameters · <?= esc($company) ?></title>
<?= function_exists('gt_favicon_tag') ? gt_favicon_tag() : '' ?>
<style>
    @page { size: letter; margin: 10mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font: 9.5px/1.35 "Inter", "Segoe UI", system-ui, -apple-system, sans-serif; color: #0e1c29; background: #e9eef2; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .page { width: 8.5in; min-height: 11in; margin: 18px auto; padding: 0.45in 0.5in; background: #fff; box-shadow: 0 6px 30px rgba(14, 28, 41, .15); }
    header { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding-bottom: 14px; border-bottom: 3px solid #0f6e8c; }
    header img { height: 46px; width: auto; display: block; }
    header .co { font-size: 16px; font-weight: 800; }
    header .meta { text-align: right; color: #55636e; font-size: 10px; }
    header .meta b { color: #0e1c29; }
    .title { display: flex; justify-content: space-between; align-items: flex-end; margin: 16px 0 12px; }
    .title h1 { margin: 0; font-size: 22px; letter-spacing: -.02em; }
    .title .eyebrow { color: #0f6e8c; font-size: 9px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
    .title .legend { font-size: 9.5px; color: #55636e; display: flex; gap: 10px; align-items: center; }
    .dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; background: #e08a00; vertical-align: middle; }
    .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; align-items: start; }
    .card { border: 1px solid #dbe3e9; border-radius: 12px; overflow: hidden; break-inside: avoid; }
    .card h2 { margin: 0; padding: 7px 12px; font-size: 11px; letter-spacing: .06em; text-transform: uppercase; color: #fff; background: linear-gradient(90deg, #0f6e8c, #1a8fb3); }
    .card h2 span { margin-right: 6px; }
    .row { display: grid; grid-template-columns: 1fr auto; gap: 6px; align-items: center; padding: 4px 10px; border-top: 1px solid #eef2f5; }
    .row:first-of-type { border-top: 0; }
    .row .k { color: #33424e; }
    .row .v { font-weight: 700; text-align: right; white-space: nowrap; }
    .row .v small { font-weight: 500; color: #7a8893; font-size: 8.5px; margin-left: 4px; }
    .chip { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 9.5px; font-weight: 700; }
    .on { background: #dcfae6; color: #067647; }
    .off { background: #eef2f5; color: #7a8893; }
    footer { margin-top: 14px; padding-top: 8px; border-top: 1px solid #dbe3e9; display: flex; justify-content: space-between; color: #7a8893; font-size: 9px; }
    .bar { position: sticky; top: 0; display: flex; justify-content: center; gap: 10px; padding: 10px; background: #0e1c29; color: #fff; font: 600 13px system-ui, sans-serif; }
    .bar button { font: 600 13px system-ui, sans-serif; padding: 6px 16px; border: 0; border-radius: 8px; background: #2f9e5b; color: #fff; cursor: pointer; }
    @media print { body { background: #fff; } .page { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">Optimizer parameters <button type="button" onclick="window.print()">&#128424; Print / Save as PDF</button></div>
<div class="page">
    <header>
        <div class="d-flex">
            <?php if (gt_setting('logo')): ?><img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>"><?php else: ?><div class="co"><?= esc($company) ?></div><?php endif ?>
        </div>
        <div class="meta">
            <div><b><?= esc($company) ?></b></div>
            <div>Printed <?= esc(date('M j, Y · g:i a')) ?></div>
            <div>By <b><?= esc((string) session('user_name')) ?></b></div>
        </div>
    </header>

    <div class="title">
        <div>
            <div class="eyebrow">Settings · Optimizer</div>
            <h1>Optimizer parameters</h1>
        </div>
        <div class="legend"><span><span class="dot"></span> Changed from the default</span><span>Sizes in inches · mm</span></div>
    </div>

    <div class="grid">
    <?php foreach ($groups as $gName => $fields): ?>
        <section class="card">
            <h2><span><?= $icons[$gName] ?? '•' ?></span><?= esc($gName) ?></h2>
            <?php foreach ($fields as $k => [, $label, $type, $def, , $opt]):
                $v       = OptimizerSettings::get($k);
                $changed = (string) $v !== (string) $def && ! ($type === 'number' && $v !== '' && $def !== '' && (float) $v === (float) $def); ?>
                <div class="row">
                    <div class="k"><?= $changed ? '<span class="dot"></span> ' : '' ?><?= esc($label) ?></div>
                    <div class="v">
                        <?php if ($type === 'bool'): ?>
                            <span class="chip <?= $v === '1' ? 'on' : 'off' ?>"><?= $v === '1' ? 'On' : 'Off' ?></span>
                        <?php elseif ($type === 'select'): ?>
                            <?= esc($opt[$v] ?? $v) ?>
                        <?php elseif ($type === 'number'): ?>
                            <?php if ($v === '' && $k === 'optimizer_remnant_min_w'): ?><?= $num($remW) ?>"<small><?= $mm($remW) ?> mm · from General</small>
                            <?php elseif ($v === '' && $k === 'optimizer_remnant_min_h'): ?><?= $num($remH) ?>"<small><?= $mm($remH) ?> mm · from General</small>
                            <?php elseif ($v === ''): ?><?= $num($def) ?>"<small><?= $mm($def) ?> mm</small>
                            <?php else: ?><?= $num($v) ?>"<small><?= $mm($v) ?> mm</small><?php endif ?>
                        <?php else: ?>
                            <?= esc($v !== '' ? $v : '—') ?>
                        <?php endif ?>
                    </div>
                </div>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
    </div>

    <footer>
        <span><?= esc($company) ?> · Optimizer parameters used by “Send to optimizer” in Process Orders</span>
        <span><?= esc(date('Y-m-d H:i')) ?></span>
    </footer>
</div>
<script>window.addEventListener('load', function () { setTimeout(function () { window.focus(); window.print(); }, 300); });</script>
</body>
</html>
