<?php
use App\Models\RemnantModel;

$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
$company = gt_setting('app_name', 'Glass Trust');
// Outline of the piece, scaled into a 100 x 100 box; an L shape loses its cut-out corner.
$w  = max(0.1, (float) $r['width']);
$h  = max(0.1, (float) $r['height']);
$k  = 92 / max($w, $h);
$W  = $w * $k;
$H  = $h * $k;
$ox = (100 - $W) / 2;
$oy = (100 - $H) / 2;
$pts = [[0, 0], [$W, 0], [$W, $H], [0, $H]];
if ($r['shape'] === 'L') {
    $nw = min((float) $r['notch_width'], $w) * $k;
    $nh = min((float) $r['notch_height'], $h) * $k;
    $pts = [[0, 0], [$W - $nw, 0], [$W - $nw, $nh], [$W, $nh], [$W, $H], [0, $H]];   // cut-out top right
    $c   = $r['notch_corner'] ?: 'tr';
    $pts = array_map(static fn ($p) => [str_contains($c, 'l') ? $W - $p[0] : $p[0], $c[0] === 'b' ? $H - $p[1] : $p[1]], $pts);
}
$poly = implode(' ', array_map(static fn ($p) => round($ox + $p[0], 2) . ',' . round($oy + $p[1], 2), $pts));
// Settings → Labels: ZPL goes to the Zebra printer instead of the print dialog.
if (\App\Libraries\LabelPrint::isZpl()) {
    echo \App\Libraries\LabelPrint::zplPage($r['code'] . ' label', \App\Libraries\LabelPrint::remnantZpl($r));

    return;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= esc($r['code']) ?> · Label</title>
<?= gt_favicon_tag() ?>
<style>
    /* One 4 x 2 in label (landscape), for a thermal label printer; Settings → Labels can change the size (below). */
    @page { size: 4in 2in; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; }
    .label { width: 4in; height: 2in; padding: .09in .12in; display: grid; grid-template-rows: auto 1fr auto; gap: .04in; overflow: hidden; }
    .top { display: flex; align-items: center; justify-content: space-between; gap: .08in; border-bottom: 1.5px solid #000; padding-bottom: .04in; }
    .top img { height: .4in; width: auto; }
    .top .code { text-align: right; font-weight: 800; font-size: 16pt; letter-spacing: .02em; line-height: 1; }
    .top .code small { display: block; font-size: 7pt; font-weight: 700; letter-spacing: .06em; margin-top: 2px; }
    .mid { display: grid; grid-template-columns: .62in 1fr; gap: .1in; min-height: 0; align-items: center; }
    .mid svg { width: .62in; height: .62in; display: block; }
    .size { font-size: 14pt; font-weight: 800; line-height: 1.05; white-space: nowrap; }
    .size span { font-size: 8pt; font-weight: 700; }
    .mm { font-size: 8pt; font-weight: 700; line-height: 1.1; margin-top: 1px; }   /* the size in mm, under the inches */
    .glass { font-size: 7.5pt; font-weight: 700; line-height: 1.15; margin-top: 2px; }
    .info { font-size: 7pt; line-height: 1.25; margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bc { text-align: center; }
    .bc svg { width: 100%; height: .34in; display: block; }
    .bc div { font-size: 7pt; font-weight: 700; letter-spacing: .1em; }
    /* QR code (Settings → Printed codes): square, beside its code. */
    .bc.is-qr { display: flex; align-items: center; justify-content: center; gap: .14in; }
    .bc.is-qr svg { width: .56in !important; height: .56in !important; margin: 0 !important; }
    .bc.is-qr div { font-size: 12pt; letter-spacing: .06em; }
    .is-qr-label .mid svg { width: .5in; height: .5in; }
    .is-qr-label .mid { grid-template-columns: .5in 1fr; }
    /* 1 x 4 in: code and size on the left, the barcode / QR on the right (no outline). */
    .lbl-1x4 .label { padding: .05in .08in; grid-template-columns: 1fr 1.6in; grid-template-rows: auto 1fr; grid-template-areas: "top bc" "mid bc"; column-gap: .08in; row-gap: .02in; }
    .lbl-1x4 .top { grid-area: top; border-bottom: 0; padding-bottom: 0; justify-content: flex-start; }
    .lbl-1x4 .top img, .lbl-1x4 .mid > svg, .lbl-1x4 .info { display: none; }
    .lbl-1x4 .top .code { text-align: left; font-size: 12pt; }
    .lbl-1x4 .top .code small { font-size: 6.5pt; margin-top: 1px; }
    .lbl-1x4 .mid, .lbl-1x4 .is-qr-label .mid { grid-area: mid; grid-template-columns: 1fr; align-items: start; }
    .lbl-1x4 .size { font-size: 11pt; }
    .lbl-1x4 .mm { font-size: 6.5pt; }
    .lbl-1x4 .glass { font-size: 6.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lbl-1x4 .bc { grid-area: bc; align-self: center; }
    .lbl-1x4 .bc svg { height: .66in; }
    .lbl-1x4 .bc div { font-size: 6pt; }
    .lbl-1x4 .bc.is-qr { justify-content: flex-end; }
    .lbl-1x4 .bc.is-qr svg { width: .84in !important; height: .84in !important; }
    .lbl-1x4 .bc.is-qr div { display: none; }
    /* 4 x 4 and 4 x 6 in: the same label, larger. */
    .lbl-4x4 .label, .lbl-4x6 .label { padding: .14in .16in; gap: .08in; }
    .lbl-4x4 .top img { height: .62in; } .lbl-4x6 .top img { height: .8in; }
    .lbl-4x4 .top .code { font-size: 21pt; } .lbl-4x6 .top .code { font-size: 25pt; }
    .lbl-4x4 .top .code small { font-size: 10pt; } .lbl-4x6 .top .code small { font-size: 12pt; }
    .lbl-4x4 .mid, .lbl-4x4 .is-qr-label .mid { grid-template-columns: 1.15in 1fr; gap: .14in; }
    .lbl-4x6 .mid, .lbl-4x6 .is-qr-label .mid { grid-template-columns: 1fr; gap: .14in; justify-items: start; align-content: center; }
    .lbl-4x4 .mid svg, .lbl-4x4 .is-qr-label .mid svg { width: 1.15in; height: 1.15in; }
    .lbl-4x6 .mid svg { width: 1.7in; height: 1.7in; } .lbl-4x6 .is-qr-label .mid svg { width: 1.3in; height: 1.3in; }
    .lbl-4x4 .size { font-size: 22pt; } .lbl-4x6 .size { font-size: 28pt; }
    .lbl-4x4 .size span { font-size: 14pt; } .lbl-4x6 .size span { font-size: 18pt; }
    .lbl-4x4 .glass { font-size: 11.5pt; } .lbl-4x6 .glass { font-size: 15pt; }
    .lbl-4x4 .mm { font-size: 12pt; } .lbl-4x6 .mm { font-size: 15pt; }
    .lbl-4x4 .info { font-size: 10pt; white-space: normal; } .lbl-4x6 .info { font-size: 13pt; white-space: normal; }
    .lbl-4x4 .bc svg { height: .8in; } .lbl-4x6 .bc svg { height: 1.2in; }
    .lbl-4x4 .bc div { font-size: 11pt; } .lbl-4x6 .bc div { font-size: 14pt; }
    .lbl-4x4 .bc.is-qr svg { width: 1.3in !important; height: 1.3in !important; } .lbl-4x6 .bc.is-qr svg { width: 1.9in !important; height: 1.9in !important; }
    .lbl-4x4 .bc.is-qr div { font-size: 18pt; white-space: nowrap; } .lbl-4x6 .bc.is-qr div { font-size: 22pt; white-space: nowrap; }
    @media screen { body { background: #e9edf0; padding: 24px; } .label { background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.2); margin: 0 auto; } }
</style>
<?= \App\Libraries\LabelPrint::css() ?>
</head>
<body class="<?= \App\Libraries\LabelPrint::bodyClass() ?>">
<div class="label<?= \App\Libraries\Barcode::type() === 'qr' ? ' is-qr-label' : '' ?>">
    <div class="top">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="code"><?= esc($r['code']) ?><small>REMNANT · <?= esc(strtoupper(RemnantModel::SHAPES[$r['shape']] ?? '')) ?></small></div>
    </div>
    <div class="mid">
        <svg viewBox="0 0 100 100" aria-hidden="true"><polygon points="<?= $poly ?>" fill="#e6e6e6" stroke="#000" stroke-width="3"/></svg>
        <div>
            <div class="size"><?= $num($r['width']) ?>" × <?= $num($r['height']) ?>"<?php if ((int) $r['quantity'] > 1): ?> <span>× <?= (int) $r['quantity'] ?></span><?php endif ?></div>
            <div class="mm"><?= \App\Libraries\LabelPrint::mm((float) $r['width'], (float) $r['height']) ?></div>
            <?php if ($r['shape'] === 'L'): ?><div class="info">Corner cut <?= $num($r['notch_width']) ?>" × <?= $num($r['notch_height']) ?>" · <?= esc(strtolower(RemnantModel::CORNERS[$r['notch_corner']] ?? '')) ?></div><?php endif ?>
            <div class="glass"><?= esc(\App\Models\GlassModel::label($r)) ?></div>
            <div class="info"><?= esc(implode(' · ', array_filter([$r['location'] ? 'Location ' . $r['location'] : '', $r['source'] ? 'From ' . $r['source'] : '']))) ?></div>
        </div>
    </div>
    <div class="bc<?= \App\Libraries\Barcode::type() === 'qr' ? ' is-qr' : '' ?>"><?= \App\Libraries\Barcode::svg($r['code'], 2, 40) ?><div><?= esc($r['code']) ?></div></div>
</div>
<script>window.onload = function () { window.focus(); window.print(); };</script>
</body>
</html>
