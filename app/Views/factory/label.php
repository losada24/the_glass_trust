<?php
$num     = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
// weight_lb is the whole line; the label goes on one piece.
$company = gt_setting('app_name', 'Glass Trust');
$cust    = trim($g['cust']['company'] !== '' ? $g['cust']['company'] : $g['cust']['name']);
// Settings → Labels: ZPL goes to the Zebra printer instead of the print dialog.
if (\App\Libraries\LabelPrint::isZpl()) {
    echo \App\Libraries\LabelPrint::zplPage($g['uid'] . ' label', \App\Libraries\LabelPrint::glassZpl($g));

    return;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= esc($g['uid']) ?> · Label</title>
<?= gt_favicon_tag() ?>
<style>
    /* One 4 x 2 in label (landscape), for a thermal label printer; Settings → Labels can change the size (below). */
    @page { size: 4in 2in; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; }
    .label { width: 4in; height: 2in; padding: .09in .12in; display: grid; grid-template-rows: auto auto 1fr; gap: .03in; overflow: hidden; }
    .top { display: flex; align-items: center; justify-content: space-between; gap: .08in; border-bottom: 1.5px solid #000; padding-bottom: .04in; }
    .top img { height: .42in; width: auto; }
    .top .code { text-align: right; font-weight: 800; font-size: 15pt; letter-spacing: .02em; line-height: 1; }
    .top .code small { display: block; font-size: 7pt; font-weight: 700; letter-spacing: 0; margin-top: 2px; }
    .mid { display: grid; grid-template-columns: 1.25fr 1fr; gap: .1in; min-height: 0; }
    .mid > div { min-width: 0; }
    .size { font-size: 14.5pt; font-weight: 800; line-height: 1.05; white-space: nowrap; overflow: hidden; }
    .size span { font-size: 9pt; font-weight: 700; }
    .size i { font-style: normal; font-size: .62em; font-weight: 700; }   /* not used: the size is 48 7/8" */
    .mm { font-size: 8pt; font-weight: 700; line-height: 1.1; }
    /* The reference is always whole (never cut with …): last of the details, across their columns, wrapped if long. */
    .info div.ref { grid-column: 1 / -1; white-space: normal; overflow: visible; overflow-wrap: anywhere; }
    .info div.ref b { min-width: 0; margin-right: 4px; }
    /* The reference value big and bold, so it is easy to read (it scales with .info on every label size; fitRef() makes a long one smaller if it would touch the code). */
    .info div.ref .ref-v { font-weight: 800; font-size: 1.4em; line-height: 1.1; }
    /* 2 x 4 in: the value on its own line under "Reference", and the QR at the left, so the reference has the space under the details. */
    .lbl-2x4 .info div.ref .ref-v { display: block; font-size: 1.55em; margin-top: 1px; }
    .lbl-2x4 .bc.is-qr { justify-content: flex-start; }
    .ref-1x4 { display: none; }
    .glass { font-size: 7.5pt; font-weight: 700; line-height: 1.15; margin-top: 2px; }
    .desc { font-size: 7pt; line-height: 1.2; margin-top: 2px; }
    .info { font-size: 7pt; line-height: 1.3; }
    .info b { display: inline-block; min-width: .46in; }
    .info div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bc { text-align: center; align-self: end; }
    .bc svg { width: 100%; height: .3in; display: block; }
    .bc div { font-size: 7pt; font-weight: 700; letter-spacing: .1em; }
    /* QR code (Settings → Printed codes): square, beside its code. */
    .bc.is-qr { display: flex; align-items: center; justify-content: center; gap: .14in; }
    .bc.is-qr svg { width: .56in !important; height: .56in !important; margin: 0 !important; }
    .bc.is-qr div { font-size: 12pt; letter-spacing: .06em; }
    /* 1 x 4 in: code and size on the left, the barcode / QR on the right. */
    .lbl-1x4 .label { padding: .05in .08in; grid-template-columns: 1fr 1.6in; grid-template-rows: auto 1fr; grid-template-areas: "top bc" "mid bc"; column-gap: .08in; row-gap: .02in; }
    .lbl-1x4 .top { grid-area: top; border-bottom: 0; padding-bottom: 0; justify-content: flex-start; }
    .lbl-1x4 .top img, .lbl-1x4 .info, .lbl-1x4 .desc { display: none; }
    .lbl-1x4 .top .code { text-align: left; font-size: 12pt; }
    .lbl-1x4 .top .code small { font-size: 6.5pt; margin-top: 1px; }
    .lbl-1x4 .mid { grid-area: mid; grid-template-columns: 1fr; }
    .lbl-1x4 .size { font-size: 11pt; }
    .lbl-1x4 .mm { font-size: 6.5pt; }
    .lbl-1x4 .ref-1x4 { display: block; font-size: 7pt; font-weight: 800; line-height: 1.1; overflow-wrap: anywhere; }   /* no details on this size, only the reference */
    .lbl-1x4 .glass { font-size: 6.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lbl-1x4 .bc { grid-area: bc; align-self: center; }
    .lbl-1x4 .bc svg { height: .66in; }
    .lbl-1x4 .bc div { font-size: 6pt; }
    .lbl-1x4 .bc.is-qr { justify-content: flex-end; }
    .lbl-1x4 .bc.is-qr svg { width: .84in !important; height: .84in !important; }
    .lbl-1x4 .bc.is-qr div { display: none; }
    /* 4 x 4 and 4 x 6 in: the same label, larger, the details under the size in two columns. */
    .lbl-4x4 .label, .lbl-4x6 .label { padding: .14in .16in; gap: .08in; grid-template-rows: auto 1fr auto; }
    .lbl-4x4 .top img { height: .62in; } .lbl-4x6 .top img { height: .8in; }
    .lbl-4x4 .top .code { font-size: 22pt; } .lbl-4x6 .top .code { font-size: 24pt; }
    .lbl-4x4 .top .code small { font-size: 10pt; } .lbl-4x6 .top .code small { font-size: 12pt; }
    .lbl-4x4 .mid, .lbl-4x6 .mid { grid-template-columns: 1fr; gap: .1in; align-content: start; }
    .lbl-4x4 .size { font-size: 24pt; } .lbl-4x6 .size { font-size: 27pt; }
    .lbl-4x4 .size span { font-size: 14pt; } .lbl-4x6 .size span { font-size: 15pt; }
    .lbl-4x4 .glass { font-size: 11.5pt; } .lbl-4x6 .glass { font-size: 15pt; }
    .lbl-4x4 .desc { font-size: 9.5pt; } .lbl-4x6 .desc { font-size: 12pt; }
    .lbl-4x4 .mm { font-size: 12pt; } .lbl-4x6 .mm { font-size: 15pt; }
    .lbl-4x4 .info, .lbl-4x6 .info { display: grid; grid-template-columns: 1fr 1fr; column-gap: .14in; }
    .lbl-4x4 .info { font-size: 10pt; } .lbl-4x6 .info { font-size: 13pt; line-height: 1.45; }
    .lbl-4x4 .info b { min-width: .75in; } .lbl-4x6 .info b { min-width: .95in; }
    .lbl-4x4 .bc svg { height: .65in; } .lbl-4x6 .bc svg { height: 1.2in; }
    .lbl-4x4 .bc div { font-size: 11pt; } .lbl-4x6 .bc div { font-size: 14pt; }
    .lbl-4x4 .bc.is-qr svg { width: 1.05in !important; height: 1.05in !important; } .lbl-4x6 .bc.is-qr svg { width: 1.9in !important; height: 1.9in !important; }
    .lbl-4x4 .bc.is-qr div { font-size: 18pt; white-space: nowrap; } .lbl-4x6 .bc.is-qr div { font-size: 22pt; white-space: nowrap; }
    @media screen { body { background: #e9edf0; padding: 24px; } .label { background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.2); margin: 0 auto; } }
</style>
<?= \App\Libraries\LabelPrint::css() ?>
</head>
<body class="<?= \App\Libraries\LabelPrint::bodyClass() ?>">
<div class="label">
    <div class="top">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="code"><?= esc($g['uid']) ?><small><?= esc($g['po_number']) ?><?= $g['order_number'] ? ' · ' . esc($g['order_number']) : '' ?></small></div>
    </div>
    <div class="mid">
        <div>
            <?php $in = static fn ($v) => esc(\App\Libraries\LabelPrint::inches((float) $v)) . '"'; ?>
            <div class="size"><?= $in($g['width']) ?> × <?= $in($g['height']) ?> <span>× <?= (int) $g['quantity'] ?></span></div>
            <div class="mm"><?= \App\Libraries\LabelPrint::mm((float) $g['width'], (float) $g['height']) ?></div>
            <div class="glass"><?= esc($g['glass_label']) ?></div>
            <?php if ($g['description']): ?><div class="desc"><?= esc($g['description']) ?></div><?php endif ?>
            <?php if (($g['reference'] ?? '') !== ''): ?><div class="ref-1x4"><b>Ref</b> <?= esc($g['reference']) ?></div><?php endif ?>
        </div>
        <div class="info">
            <div><b>Mark</b> <?= esc($g['mark'] !== '' && $g['mark'] !== null ? $g['mark'] : '—') ?></div>
            <div><b>Weight</b> <?= $num(round((int) $g['quantity'] > 0 ? (float) $g['weight_lb'] / (int) $g['quantity'] : (float) $g['weight_lb'], 1)) ?> lb<?= (int) $g['quantity'] > 1 ? ' each' : '' ?></div>
            <div><b>Line</b> <?= (int) $g['line_no'] ?> of <?= (int) $g['line_count'] ?></div>
            <div><b>Client</b> <?= esc($cust ?: '—') ?></div>
            <div><b>Project</b> <?= esc($g['project_name'] ?: '—') ?></div>
            <div class="ref"><b>Reference</b><span class="ref-v"><?= esc(($g['reference'] ?? '') ?: '—') ?></span></div>
        </div>
    </div>
    <div class="bc<?= \App\Libraries\Barcode::type() === 'qr' ? ' is-qr' : '' ?>"><?= \App\Libraries\Barcode::svg($g['uid'], 2, 40) ?><div><?= esc($g['uid']) ?></div></div>
</div>
<script>
// The size on one line: shrink it if the fractions make it wider than its column, then print.
function fitSize() {
    var el = document.querySelector('.size');
    if (!el) return;
    var fs = parseFloat(getComputedStyle(el).fontSize);
    while (el.scrollWidth > el.clientWidth + 1 && fs > 7) { fs -= 0.5; el.style.fontSize = fs + 'px'; }
}
// The reference big and bold; if a long one would touch the barcode / QR or leave the label, make it smaller (never below the other details).
function fitRef() {
    var r = document.querySelector('.info .ref-v'), bc = document.querySelector('.bc'), lb = document.querySelector('.label');
    if (!r || !bc || !lb || !r.offsetParent) return;
    var over = function () {
        var a = r.getBoundingClientRect(), l = lb.getBoundingClientRect();
        if (a.bottom > l.bottom - parseFloat(getComputedStyle(lb).paddingBottom) + 1) return true;
        for (var i = 0; i < bc.children.length; i++) {
            var b = bc.children[i].getBoundingClientRect();
            if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom - 1) return true;
        }
        return false;
    };
    var fs = parseFloat(getComputedStyle(r).fontSize), min = parseFloat(getComputedStyle(r.parentNode).fontSize);
    while (over() && fs > min) { fs -= 0.5; r.style.fontSize = fs + 'px'; }
}
window.onload = function () { fitSize(); fitRef(); window.focus(); window.print(); };
</script>
</body>
</html>
