<?php
helper('branding');

$company  = gt_setting('app_name', 'Glass Trust');
$cPhone   = gt_setting('company_phone');
$cEmail   = gt_setting('company_email');
$m        = static fn ($n) => '$' . number_format((float) $n, 2);
$totalPieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
$totalSqft   = array_sum(array_map(static fn ($i) => (float) $i['area_sqft'] * (int) $i['quantity'], $items));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Review &amp; sign <?= esc($quote['po_number']) ?> · <?= esc($company) ?></title>
    <link rel="icon" href="<?= gt_asset('favicon') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= base_url('assets/css/cutlist.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/cutlist.css') ?>" rel="stylesheet">
    <style>
        .sign-pad-wrap { margin-top: 10px; }
        .sign-canvas { display: block; width: 100%; height: 190px; background: #fbfdff; border: 2px dashed #b9d3e0; border-radius: 14px; }
        .sign-canvas.has-ink { border-style: solid; border-color: var(--teal); }
        .row-btns { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; }
        .link-btn { background: none; border: 0; color: var(--teal-dark); font: inherit; font-weight: 600; cursor: pointer; padding: 4px 0; }
        label.f { display: block; margin: 14px 0 4px; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        input[type=text] { width: 100%; padding: 12px 14px; font: inherit; font-size: 16px; border: 1px solid var(--line); border-radius: 10px; background: #f8fbfd; }
        .accept { display: flex; gap: 10px; align-items: flex-start; margin: 16px 0; padding: 12px 14px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; }
        .accept input { margin-top: 3px; width: 18px; height: 18px; flex: none; }
        .go { width: 100%; padding: 15px; font-size: 16px; }
        .err { display: none; margin-top: 12px; padding: 10px 14px; border-radius: 10px; background: #fff1ec; border: 1px solid rgba(220, 38, 38, .3); color: #9f1c1c; font-size: 13px; }
        .done { display: none; text-align: center; padding: 26px 8px 8px; }
        .done .ic { display: grid; place-items: center; width: 68px; height: 68px; margin: 0 auto 12px; border-radius: 22px; font-size: 32px; color: #fff; background: linear-gradient(135deg, #34d399, #12794a); }
        .terms { white-space: pre-line; color: #3d5466; font-size: 12px; }
        .intro { margin: 0 0 14px; color: var(--muted); }
        .total-big { margin-top: 10px; display: flex; justify-content: space-between; align-items: baseline; padding: 12px 14px; background: #f5f9fc; border: 1px solid var(--line); border-radius: 12px; }
        .total-big strong { font-size: 22px; letter-spacing: -.02em; }
    </style>
</head>
<body>
<main class="sheet">
    <header class="doc">
        <img src="<?= gt_asset('logo') ?>" alt="<?= esc($company) ?>">
        <div class="co">
            <strong><?= esc($company) ?></strong>
            <?php if ($cPhone): ?><div>Tel: <?= esc($cPhone) ?></div><?php endif ?>
            <?php if ($cEmail): ?><div><?= esc($cEmail) ?></div><?php endif ?>
        </div>
    </header>

    <div class="head">
        <div>
            <h1>Review &amp; sign</h1>
            <div class="po">Quote <b><?= esc($quote['po_number']) ?></b> · <?= esc($cust['name']) ?></div>
        </div>
    </div>
    <p class="intro">Please check every piece below — the drawing, the measures (in inches, width &times; height) and the quantity — then sign at the bottom to accept the quote.</p>

    <?= view('quotes/_cut_items', ['items' => $items]) ?>

    <div class="totals-line">
        <span>Pieces <b><?= (int) $totalPieces ?></b></span>
        <span>Area <b><?= number_format($totalSqft, 2) ?> sq ft</b></span>
    </div>
    <div class="total-big"><span>Total<?= (float) $quote['tax_amount'] > 0 ? ' (tax included)' : '' ?></span><strong><?= $m($quote['total']) ?></strong></div>

    <?php if ($quote['terms']): ?>
        <section class="sign-box"><h3>Terms</h3><div class="terms"><?= esc($quote['terms']) ?></div></section>
    <?php endif ?>

    <section class="sign-box" id="signBox">
        <h3>Your signature</h3>
        <form id="signForm" autocomplete="off">
            <?= csrf_field() ?>
            <label class="f" for="signer">Your full name</label>
            <input type="text" id="signer" name="name" maxlength="120" value="<?= esc($cust['name']) ?>" required>

            <label class="f">Sign with your finger or mouse</label>
            <div class="sign-pad-wrap">
                <canvas class="sign-canvas" id="signCanvas" aria-label="Signature box"></canvas>
                <div class="row-btns"><span style="color:var(--muted);font-size:12px">Draw inside the box</span><button type="button" class="link-btn" id="signClear">Clear</button></div>
            </div>

            <label class="accept"><input type="checkbox" id="accept" name="accept" value="1"><span>I have reviewed the pieces, measures and total of quote <b><?= esc($quote['po_number']) ?></b> and I accept it.</span></label>
            <button type="submit" class="btn primary go" id="signGo" disabled>Sign &amp; accept</button>
            <div class="err" id="signErr" role="alert"></div>
        </form>
        <div class="done" id="signDone">
            <div class="ic">&#10003;</div>
            <h1 style="margin:0 0 6px;font-size:22px">Thank you!</h1>
            <p style="margin:0;color:var(--muted)">Your signature was received. We will start working on your order.</p>
        </div>
    </section>

    <footer class="doc"><div>Link valid until <?= date('F j, Y', strtotime((string) $quote['sign_expires_at'])) ?></div><div><?= esc($company) ?></div></footer>
</main>

<script src="<?= base_url('assets/js/sheet-draw.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/sheet-draw.js') ?>"></script>
<script src="<?= base_url('assets/js/signature-pad.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/signature-pad.js') ?>"></script>
<script>
document.querySelectorAll('.cut-draw[data-sheet]').forEach(function (el) { GTSheet.render(el, JSON.parse(el.dataset.sheet)); });

(function () {
    var form = document.getElementById('signForm'), canvas = document.getElementById('signCanvas');
    var go = document.getElementById('signGo'), accept = document.getElementById('accept'), err = document.getElementById('signErr');
    var pad = new GTSignaturePad(canvas, { onChange: function (empty) { canvas.classList.toggle('has-ink', !empty); update(); } });

    function update() { go.disabled = !pad || pad.isEmpty() || !accept.checked || !document.getElementById('signer').value.trim(); }
    accept.addEventListener('change', update);
    document.getElementById('signer').addEventListener('input', update);
    document.getElementById('signClear').addEventListener('click', function () { pad.clear(); });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (go.disabled) return;
        err.style.display = 'none';
        go.disabled = true; go.textContent = 'Sending…';

        var fd = new FormData(form);
        fd.set('signature', pad.toDataURL());
        fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) {
                    form.style.display = 'none';
                    document.getElementById('signDone').style.display = 'block';
                    document.getElementById('signBox').scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }
                if (d.csrf) form.querySelector('input[name="' + d.csrf.name + '"]').value = d.csrf.hash;
                err.textContent = d.error || 'Something went wrong. Please try again.';
                err.style.display = 'block';
                go.textContent = 'Sign & accept'; update();
            })
            .catch(function () {
                err.textContent = 'Could not send your signature. Check your connection and try again.';
                err.style.display = 'block';
                go.textContent = 'Sign & accept'; update();
            });
    });
})();
</script>
</body>
</html>
