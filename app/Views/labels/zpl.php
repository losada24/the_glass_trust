<?php
use App\Libraries\LabelPrint;

[$w, $h] = LabelPrint::dims();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title) ?> · ZPL label</title>
<?= gt_favicon_tag() ?>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px 16px; background: #e9edf0; color: #0e1c29; font: 14px/1.45 Arial, Helvetica, sans-serif; }
    .box { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.15); padding: 20px 22px; }
    h1 { margin: 0 0 2px; font-size: 18px; }
    .sub { color: #55636e; font-size: 12.5px; margin-bottom: 14px; }
    .status { padding: 10px 12px; border-radius: 8px; background: #f2f6f8; border: 1px solid #d6e0e6; margin-bottom: 14px; }
    .status.ok { background: #edf7f0; border-color: #b8d7c2; color: #236746; }
    .status.bad { background: #fff4f2; border-color: #efc4bf; color: #a9312c; }
    .row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
    select { padding: 8px; border: 1px solid #cbd5db; border-radius: 8px; font: inherit; min-width: 220px; }
    button { padding: 9px 16px; border: 1px solid #cbd5db; border-radius: 8px; background: #fff; font: inherit; font-weight: 600; cursor: pointer; }
    button.primary { background: #0e7490; border-color: #0e7490; color: #fff; }
    pre { margin: 0; max-height: 260px; overflow: auto; padding: 10px 12px; background: #0e1c29; color: #d7e6ef; border-radius: 8px; font: 12px/1.4 ui-monospace, Consolas, monospace; white-space: pre-wrap; word-break: break-all; }
    .help { color: #55636e; font-size: 12.5px; margin-top: 12px; }
    .help li { margin-bottom: 3px; }
    /* Print: only the ZPL, between the passthrough marks ${ }$ of the Zebra (ZDesigner) Windows driver, which sends it raw to the printer. */
    #passthrough { display: none; }
    @page { size: <?= $w ?>in <?= $h ?>in; margin: 0; }
    @media print {
        body { background: #fff; padding: 0; }
        .box { display: none; }
        #passthrough { display: block; margin: 0; font: 6pt/1 'Courier New', monospace; color: #000; white-space: pre-wrap; word-break: break-all; }
    }
</style>
</head>
<body>
<div class="box">
    <h1><?= esc($title) ?></h1>
    <div class="sub">ZPL label · <?= esc(LabelPrint::SIZES[LabelPrint::size()][0]) ?> · <?= LabelPrint::dpi() ?> dpi (Settings → Labels)</div>

    <div id="status" class="status">Looking for the Zebra printer…</div>
    <div class="row">
        <select id="printer" aria-label="Zebra printer" hidden></select>
        <button type="button" class="primary" id="send">Print on Zebra</button>
        <button type="button" id="print" title="Opens the print dialog: pick the Zebra printer">Print</button>
        <button type="button" id="download">Download .zpl</button>
        <button type="button" id="copy">Copy ZPL</button>
        <button type="button" onclick="if (window.parent !== window) window.parent.postMessage('gt-label-close', location.origin); else window.close();">Close</button>
    </div>
    <pre id="zpl"><?= esc($zpl) ?></pre>
    <ul class="help">
        <li>Printing goes through <b>Zebra Browser Print</b>, installed on this computer with the printer set as default. The first time, Browser Print asks to allow this site: accept it.</li>
        <li><b>Print</b> opens the print dialog to pick any printer. The Zebra must use the ZDesigner driver with <b>passthrough</b> turned on (Printing preferences → Advanced Setup → Miscellaneous → Enable passthrough mode, characters <code>${</code> and <code>}$</code>); it then prints the ZPL as a label instead of the code as text.</li>
        <li>Without Browser Print: <b>Download .zpl</b> and send the file to the printer (Zebra Setup Utilities → Send file), or copy the ZPL into the printer tool.</li>
    </ul>
</div>
<div id="passthrough">${<?= esc(str_replace(["\r", "\n"], '', $zpl)) ?>}$</div>
<script>
(function () {
    var zpl = <?= json_encode($zpl) ?>, file = <?= json_encode($file) ?>;
    var st = document.getElementById('status'), sel = document.getElementById('printer'), devices = [];
    // Zebra Browser Print listens on this computer: https on 9101, http on 9100.
    var bases = location.protocol === 'https:' ? ['https://127.0.0.1:9101/', 'http://127.0.0.1:9100/'] : ['http://127.0.0.1:9100/', 'https://127.0.0.1:9101/'];
    var base = null;
    function status(text, cls) { st.textContent = text; st.className = 'status' + (cls ? ' ' + cls : ''); }
    function get(path) {
        var tries = base ? [base] : bases.slice();
        function next() {
            if (!tries.length) return Promise.reject(new Error('Browser Print not found'));
            var b = tries.shift();
            return fetch(b + path).then(function (r) { if (!r.ok) throw new Error(r.status); base = b; return r.text(); }).catch(next);
        }
        return next();
    }
    function remembered() { try { return localStorage.getItem('gtZebraPrinter') || ''; } catch (e) { return ''; } }
    function remember(uid) { try { localStorage.setItem('gtZebraPrinter', uid); } catch (e) {} }
    function chosen() { return devices.find(function (d) { return d.uid === sel.value; }) || devices[0]; }

    function find() {
        return get('available').then(function (t) {
            var all = (JSON.parse(t || '{}').printer) || [];
            return get('default?type=printer').then(function (d) {
                var def = d ? JSON.parse(d) : null;
                if (def && def.uid && !all.some(function (p) { return p.uid === def.uid; })) all.unshift(def);
                devices = all;
                sel.innerHTML = '';
                all.forEach(function (p) { var o = document.createElement('option'); o.value = p.uid; o.textContent = p.name + (p.connection ? ' · ' + p.connection : ''); sel.appendChild(o); });
                var want = remembered() || (def && def.uid) || '';
                if (want && all.some(function (p) { return p.uid === want; })) sel.value = want;
                sel.hidden = all.length < 2;
                if (!all.length) throw new Error('none');
            });
        });
    }
    function send() {
        var dev = chosen();
        if (!dev) { status('No Zebra printer found. Check that Zebra Browser Print is running and the printer is on, or download the .zpl file.', 'bad'); return; }
        remember(dev.uid);
        status('Sending to ' + dev.name + '…');
        fetch(base + 'write', { method: 'POST', headers: { 'Content-Type': 'text/plain;charset=UTF-8' }, body: JSON.stringify({ device: dev, data: zpl }) })
            .then(function (r) { if (!r.ok) throw new Error(r.status); status('Sent to ' + dev.name + '.', 'ok'); })
            .catch(function () { status('The printer did not take the label. Check that ' + dev.name + ' is on and connected, then press Print on Zebra again.', 'bad'); });
    }

    document.getElementById('send').addEventListener('click', function () {
        if (devices.length) return send();
        find().then(send).catch(function () { send(); });
    });
    document.getElementById('print').addEventListener('click', function () { window.print(); });
    sel.addEventListener('change', function () { remember(sel.value); });
    document.getElementById('download').addEventListener('click', function () {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([zpl], { type: 'text/plain' }));
        a.download = file;
        document.body.appendChild(a); a.click(); a.remove();
    });
    document.getElementById('copy').addEventListener('click', function () {
        var b = this;
        (navigator.clipboard ? navigator.clipboard.writeText(zpl) : Promise.reject()).then(function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy ZPL'; }, 1500); })
            .catch(function () { var r = document.createRange(); r.selectNodeContents(document.getElementById('zpl')); getSelection().removeAllRanges(); getSelection().addRange(r); });
    });

    // Like the normal labels print on open, the ZPL label goes to the printer on open.
    find().then(send).catch(function () {
        status('Zebra Browser Print was not found on this computer. Start it (or install it from zebra.com) and press Print on Zebra, or download the .zpl file.', 'bad');
    });
})();
</script>
</body>
</html>
