<?php
$company = gt_setting('app_name', 'Glass Trust');
// Settings → Labels: ZPL goes to the Zebra printer instead of the print dialog.
if (\App\Libraries\LabelPrint::isZpl()) {
    echo \App\Libraries\LabelPrint::zplPage($rack['code'] . ' label', \App\Libraries\LabelPrint::rackZpl($rack));

    return;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= esc($rack['code']) ?> · Rack label</title>
<?= gt_favicon_tag() ?>
<style>
    /* One 4 x 2 in label (landscape), for a thermal label printer; Settings → Labels can change the size (below). */
    @page { size: 4in 2in; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; }
    .label { width: 4in; height: 2in; padding: .1in .14in; display: grid; grid-template-rows: auto minmax(0, 1fr) auto; gap: .04in; overflow: hidden; }
    .mid { min-width: 0; align-self: center; }
    .top { display: flex; align-items: center; justify-content: space-between; gap: .1in; border-bottom: 1.5px solid #000; padding-bottom: .04in; }
    .top img { height: .36in; width: auto; }
    .top span { font-size: 9pt; font-weight: 800; letter-spacing: .18em; }
    /* The rack code always on one line: the script below shrinks it to the width of the label. */
    .code { text-align: center; font-size: 30pt; font-weight: 900; line-height: 1; letter-spacing: .03em; white-space: nowrap; overflow: hidden; }
    .name { text-align: center; font-size: 9pt; font-weight: 700; margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bc svg { width: 100%; height: .42in; display: block; }
    /* QR code (Settings → Printed codes): square, beside its code. */
    .bc.is-qr { display: flex; align-items: center; justify-content: center; gap: .14in; }
    .bc.is-qr svg { width: .56in !important; height: .56in !important; margin: 0 !important; }
    .bc.is-qr div { font-size: 12pt; letter-spacing: .06em; }
    .bc.is-qr svg { width: .66in !important; height: .66in !important; }   /* racks are scanned from further away; the whole QR fits under the code */
    /* 1 x 4 in: rack number on the left, the barcode / QR on the right. */
    .lbl-1x4 .label { padding: .05in .08in; grid-template-columns: 1fr 1.6in; grid-template-rows: auto 1fr; grid-template-areas: "top bc" "mid bc"; column-gap: .08in; row-gap: 0; }
    .lbl-1x4 .top { grid-area: top; border-bottom: 0; padding-bottom: 0; justify-content: flex-start; }
    .lbl-1x4 .top img { display: none; }
    .lbl-1x4 .top span { font-size: 7pt; }
    .lbl-1x4 .mid { grid-area: mid; align-self: center; }
    .lbl-1x4 .code { text-align: left; font-size: 15pt; white-space: nowrap; }
    .lbl-1x4 .name { text-align: left; font-size: 7pt; }
    .lbl-1x4 .bc { grid-area: bc; align-self: center; }
    .lbl-1x4 .bc svg { height: .8in; }
    .lbl-1x4 .bc.is-qr { justify-content: flex-end; }
    .lbl-1x4 .bc.is-qr svg { width: .84in !important; height: .84in !important; }
    /* 4 x 4 and 4 x 6 in: the same label, larger. */
    .lbl-4x4 .label, .lbl-4x6 .label { padding: .16in .18in; gap: .1in; }
    .lbl-4x4 .top img { height: .62in; } .lbl-4x6 .top img { height: .8in; }
    .lbl-4x4 .top span { font-size: 14pt; } .lbl-4x6 .top span { font-size: 18pt; }
    .lbl-4x4 .code { font-size: 34pt; } .lbl-4x6 .code { font-size: 40pt; }
    .lbl-4x4 .name { font-size: 15pt; } .lbl-4x6 .name { font-size: 20pt; }
    .lbl-4x4 .bc svg { height: 1in; } .lbl-4x6 .bc svg { height: 1.6in; }
    .lbl-4x4 .bc.is-qr svg { width: 1.5in !important; height: 1.5in !important; } .lbl-4x6 .bc.is-qr svg { width: 2.4in !important; height: 2.4in !important; }
    @media screen { body { background: #e9edf0; padding: 24px; } .label { background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.2); margin: 0 auto; } }
</style>
<?= \App\Libraries\LabelPrint::css() ?>
</head>
<body class="<?= \App\Libraries\LabelPrint::bodyClass() ?>">
<div class="label">
    <div class="top"><img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>"><span>RACK</span></div>
    <div class="mid">
        <div class="code"><?= esc($rack['code']) ?></div>
        <?php if ($rack['name']): ?><div class="name"><?= esc($rack['name']) ?></div><?php endif ?>
    </div>
    <div class="bc<?= \App\Libraries\Barcode::type() === 'qr' ? ' is-qr' : '' ?>"><?= \App\Libraries\Barcode::svg($rack['code'], 2.2, 46) ?></div>
</div>
<script>
// Shrink the rack code until it fits on one line (GT-RACK-0000007 is too wide at full size), then print.
function fitCode() {
    var el = document.querySelector('.code');
    if (!el) return;
    var fs = parseFloat(getComputedStyle(el).fontSize);
    while (el.scrollWidth > el.clientWidth + 1 && fs > 8) { fs -= 0.5; el.style.fontSize = fs + 'px'; }
}
window.onload = function () { fitCode(); window.focus(); window.print(); };
</script>
</body>
</html>
