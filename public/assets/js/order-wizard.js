/**
 * "Pass to order" wizard.
 *   Admins and users: 1) print the cut list  2) email the acknowledgement PDF  3) customer signature (here or by email)  4) create the order.
 *   Dealers: only sign. Signing sends the quote to production and notifies the admins and users.
 * Open it from any [data-gt-order] button (data-id, data-po), or with ?order=<quote id> in the URL (links in notifications).
 *
 * Rules (also enforced by the server): only admins and users see the cut list, send the acknowledgement and create
 * orders; they may pass a quote without a signature.
 */
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('gtOrderModal');
    if (!el) return;

    var $ = function (id) { return document.getElementById(id); };
    var modal = bootstrap.Modal.getOrCreateInstance(el);
    var root = $('gtOrderModal').dataset.base || '';

    var state = null, step = 'cut', steps = [], quoteId = null, poll = null, pad = null;

    // --------------------------------------------------------------- helpers
    function url(path) { return root + '/' + quoteId + path; }

    function csrf() { return document.querySelector('input[type="hidden"][name^="csrf"]'); }
    function refreshCsrf(c) {
        if (!c) return;
        document.querySelectorAll('input[name="' + c.name + '"]').forEach(function (i) { i.value = c.hash; });
    }
    function postForm(path, data) {
        var t = csrf(), fd = new FormData();
        fd.append(t.name, t.value);
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url(path), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (d) { refreshCsrf(d.csrf); d._status = r.status; return d; }); });
    }
    function getState() {
        return fetch(url('/order-state'), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { refreshCsrf(d.csrf); state = d; return d; });
    }
    function showError(msg) {
        var b = $('woError');
        b.textContent = '';
        if (!msg) { b.hidden = true; return; }
        var i = document.createElement('i'); i.className = 'bi bi-exclamation-triangle-fill';
        var d = document.createElement('div'); d.textContent = msg;
        b.appendChild(i); b.appendChild(d); b.hidden = false;
        b.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function isSigned() { return state && state.sign.status === 'signed'; }
    function ackSent() { return state && state.ack && !!state.ack.sentAt; }
    function idx(s) { return steps.indexOf(s); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    // ----------------------------------------------------------------- steps
    function render() {
        var cur = idx(step);
        el.querySelectorAll('#woSteps li').forEach(function (li) {
            var k = li.dataset.s, i = idx(k);
            li.hidden = i < 0;
            li.querySelector('span').textContent = i + 1;
            li.classList.toggle('is-active', step !== 'done' && k === step);
            li.classList.toggle('is-done', step === 'done' || (i >= 0 && i < cur) || (k === 'sign' && isSigned() && step !== 'sign') || (k === 'ack' && ackSent() && step !== 'ack'));
        });
        $('woSteps').hidden = steps.length < 2;
        el.querySelectorAll('section[data-step]').forEach(function (s) { s.hidden = s.dataset.step !== step; });

        $('woFooter').hidden = step === 'done';
        $('woBack').style.visibility = cur <= 0 ? 'hidden' : 'visible';
        $('woNext').hidden = cur === steps.length - 1;

        var canGo = step === 'cut' || step === 'ack' || (step === 'sign' && (isSigned() || state.canSkip));
        $('woNext').disabled = !canGo;
        var hint = '';
        if (step === 'ack' && !ackSent()) hint = 'Optional: you can continue without sending it.';
        if (step === 'sign' && !isSigned() && state.staff) hint = state.canSkip ? 'You can continue without a signature.' : 'A signature is required to continue.';
        $('woNextHint').textContent = hint;

        if (step === 'ack') renderAck();
        if (step === 'sign') renderSign();
        if (step === 'order') renderOrderStep();
    }
    function go(s) {
        showError('');
        step = s;
        if (s === 'cut' && !$('woFrame').getAttribute('src')) {
            $('woFrame').src = url('/cutlist') + '?embed=1';
            $('woOpenCut').href = url('/cutlist');
        }
        if (s === 'ack' && !$('woAckFrame').getAttribute('src')) {
            $('woAckFrame').src = url('/acknowledgement') + '#view=FitH';
            $('woAckDownload').href = url('/acknowledgement') + '?download=1';
        }
        render();
        if (s === 'sign') { setTimeout(function () { if (pad) pad.resize(); }, 60); startPolling(); } else stopPolling();
    }

    // ---------------------------------------------------- step 2: acknowledgement
    function renderAck() {
        var box = $('woAckStatus');
        box.className = 'gt-wo-status';
        if (ackSent()) {
            box.classList.add('is-ok');
            box.innerHTML = '<i class="bi bi-envelope-check-fill"></i><div><strong>Acknowledgement sent</strong><span>To ' + esc(state.ack.sentTo) + ' · ' + esc(state.ack.sentAt) + '. You can send it again if something changed.</span></div>';
        } else {
            box.classList.add('is-none');
            box.innerHTML = '<i class="bi bi-file-earmark-pdf"></i><div><strong>Not sent yet</strong><span>Email the customer a PDF with every piece, size and price so they can check the order before production.</span></div>';
        }
        $('woAckMailOff').hidden = state.mailOk;
        $('woAckForm').hidden = !state.mailOk;
        $('woAckSend').querySelector('span').textContent = ackSent() ? 'Send again' : 'Send acknowledgement';
    }

    $('woAckSend').addEventListener('click', function () {
        var b = $('woAckSend');
        b.disabled = true; var html = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending…';
        showError('');
        postForm('/acknowledgement', { to: $('woAckTo').value.trim(), cc: $('woAckCc').value.trim(), message: $('woAckMsg').value.trim() })
            .then(function (d) {
                if (!d.ok) { showError(d.error || 'The acknowledgement could not be sent.'); return; }
                GTToast.show(d.message);
                return getState().then(function () { render(); });
            })
            .catch(function () { showError('Could not reach the server. Try again.'); })
            .then(function () { b.disabled = false; b.innerHTML = html; if (step === 'ack') renderAck(); });
    });

    // ----------------------------------------------------------- step 2: sign
    function renderSign() {
        var s = state.sign, box = $('woSignStatus');
        box.className = 'gt-wo-status';
        if (s.status === 'signed') {
            box.classList.add('is-ok');
            box.innerHTML = '<i class="bi bi-patch-check-fill"></i><div><strong>Signed</strong><span>' + esc(s.signer) + ' · ' + esc(s.signedAt) + ' · ' + (s.via === 'email' ? 'from the emailed link' : 'in person') + '</span></div>' +
                '<img src="' + root + '/' + quoteId + '/signature?v=' + encodeURIComponent(s.signedAt || '') + '" alt="Signature">';
        } else if (s.status === 'pending' && !s.expired) {
            box.classList.add('is-wait');
            box.innerHTML = '<span class="spinner-border spinner-border-sm"></span><div><strong>Waiting for the customer to sign</strong><span>Link sent to ' + esc(s.sentTo) + ' · ' + esc(s.sentAt) + '. This updates by itself.</span></div>';
        } else if (s.status === 'pending') {
            box.classList.add('is-warn');
            box.innerHTML = '<i class="bi bi-hourglass-bottom"></i><div><strong>The link expired</strong><span>Send a new one to ' + esc(s.sentTo) + ' or sign here.</span></div>';
        } else {
            box.classList.add('is-none');
            box.innerHTML = '<i class="bi bi-pen"></i><div><strong>Not signed yet</strong><span>' + (state.staff
                ? 'Get the customer’s signature, or continue without it.'
                : 'Sign to send this quote to production. Our team will be notified right away.') + '</span></div>';
        }

        renderAcceptance();

        // Dealers may sign again (it sends a new request); staff cannot overwrite a signature.
        var locked = isSigned() && state.staff;
        // Once signed, staff only see the status and the acceptance details: the drawing pad is not needed.
        ['woSignTabs', 'woPaneHere', 'woPaneEmail'].forEach(function (id) { $(id).classList.toggle('gt-wo-signed-hide', locked); });
        $('woPaneHere').style.opacity = locked ? .45 : 1;
        $('woPaneHere').style.pointerEvents = locked ? 'none' : 'auto';
        $('woPaneEmail').style.opacity = locked ? .45 : 1;
        $('woPaneEmail').style.pointerEvents = locked ? 'none' : 'auto';

        var mailOff = !state.mailOk;
        $('woMailOff').hidden = !mailOff;
        $('woMailForm').hidden = mailOff;
        var pending = s.status === 'pending';
        $('woCheck').hidden = !pending;
        $('woSendReq').querySelector('span').textContent = pending ? 'Send a new link' : 'Send for signature';
    }

    // ------------------------------------------- step 3: acceptance details
    function fmtDate(d) {
        if (!d) return '';
        var p = d.split('-');
        return new Date(+p[0], +p[1] - 1, +p[2]).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    }
    function renderAcceptance() {
        var show = isSigned() && state.staff, a = state.accept || {};
        $('woAcc').hidden = !show;
        if (!show) return;
        var saved = !!a.name;
        // Until edited, the quote prints the signer, its own PO and the signing date.
        $('woAccSummary').textContent = (a.name || a.defaultName) + ' · PO / reference ' + (a.reference || a.defaultReference) + ' · ' + fmtDate(a.date || a.defaultDate);
        $('woAccToggle').querySelector('span').textContent = saved ? 'Edit details' : 'Fill acceptance details';
        $('woAccPrint').href = root + '/' + quoteId + '/print';
    }
    function openAccForm() {
        var a = state.accept || {};
        $('woAccName').value = a.name || a.defaultName || '';
        $('woAccRef').value = a.reference || a.defaultReference || '';
        $('woAccDate').value = a.date || a.defaultDate || '';
        $('woAccForm').hidden = false;
        $('woAccName').focus();
    }
    $('woAccToggle').addEventListener('click', function () {
        if ($('woAccForm').hidden) openAccForm(); else $('woAccForm').hidden = true;
    });
    $('woAccCancel').addEventListener('click', function () { $('woAccForm').hidden = true; });
    $('woAccSave').addEventListener('click', function () {
        var b = $('woAccSave');
        b.disabled = true; var html = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving…';
        showError('');
        postForm('/acceptance', { name: $('woAccName').value.trim(), reference: $('woAccRef').value.trim(), date: $('woAccDate').value })
            .then(function (d) {
                if (!d.ok) { showError(d.error || 'The details could not be saved.'); return; }
                GTToast.show(d.message);
                $('woAccForm').hidden = true;
                return getState().then(function () { render(); });
            })
            .catch(function () { showError('Could not reach the server. Try again.'); })
            .then(function () { b.disabled = false; b.innerHTML = html; });
    });

    function modeNow() { return el.querySelector('input[name="wo_mode"]:checked').value; }
    function applyMode() {
        var here = modeNow() === 'here';
        $('woPaneHere').hidden = !here;
        $('woPaneEmail').hidden = here;
        if (here) setTimeout(function () { if (pad) pad.resize(); }, 40);
    }
    el.querySelectorAll('input[name="wo_mode"]').forEach(function (r) { r.addEventListener('change', applyMode); });

    function updateSaveBtn() {
        $('woSaveSig').disabled = !pad || pad.isEmpty() || !$('woAccept').checked || !$('woName').value.trim();
    }
    $('woAccept').addEventListener('change', updateSaveBtn);
    $('woName').addEventListener('input', updateSaveBtn);
    $('woClearSig').addEventListener('click', function () { if (pad) pad.clear(); });

    $('woSaveSig').addEventListener('click', function () {
        var b = $('woSaveSig');
        b.disabled = true; var html = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving…';
        showError('');
        postForm('/sign', { name: $('woName').value.trim(), signature: pad.toDataURL(), accept: $('woAccept').checked ? '1' : '' })
            .then(function (d) {
                if (!d.ok) { showError(d.error || 'The signature could not be saved.'); return; }
                if (d.requested) {
                    return getState().then(function () { showRequested(true); el.dataset.changed = '1'; });
                }
                GTToast.show('Signature saved.');
                return getState().then(function () { render(); });
            })
            .catch(function () { showError('Could not reach the server. Try again.'); })
            .then(function () { b.innerHTML = html; updateSaveBtn(); });
    });

    $('woSendReq').addEventListener('click', function () {
        var b = $('woSendReq');
        b.disabled = true; var html = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending…';
        showError('');
        postForm('/sign-request', { to: $('woTo').value.trim(), message: $('woMsg').value.trim() })
            .then(function (d) {
                if (!d.ok) { showError(d.error || 'The request could not be sent.'); return; }
                GTToast.show(d.message);
                return getState().then(function () { render(); startPolling(); });
            })
            .catch(function () { showError('Could not reach the server. Try again.'); })
            .then(function () { b.disabled = false; b.innerHTML = html; renderSign(); });
    });

    function refreshStatus(announce) {
        return getState().then(function (d) {
            if (announce && d.sign.status === 'signed') GTToast.show('The customer signed the quote.');
            if (step === 'sign') render();
        }).catch(function () {});
    }
    $('woCheck').addEventListener('click', function () { refreshStatus(true); });

    // While we wait for the customer, look for the signature every few seconds.
    function startPolling() {
        stopPolling();
        if (!state || state.sign.status !== 'pending') return;
        poll = setInterval(function () {
            if (step !== 'sign' || !state || state.sign.status !== 'pending') { stopPolling(); return; }
            refreshStatus(true);
        }, 6000);
    }
    function stopPolling() { if (poll) { clearInterval(poll); poll = null; } }

    // ---------------------------------------------------------- step 1: print
    $('woPrintCut').addEventListener('click', function () {
        var f = $('woFrame');
        try { f.contentWindow.focus(); f.contentWindow.print(); }
        catch (e) { window.open(url('/cutlist'), '_blank', 'noopener'); }
    });

    // ------------------------------------------------------- step 3: the order
    function renderOrderStep() {
        var signed = isSigned(), box = $('woSummary');
        box.innerHTML =
            '<div class="gt-wo-sum-row"><span>Quote</span><b>' + esc(state.po) + '</b></div>' +
            '<div class="gt-wo-sum-row"><span>Customer</span><b>' + esc(state.customer.name) + '</b></div>' +
            '<div class="gt-wo-sum-row"><span>Pieces</span><b>' + state.items + ' line' + (state.items === 1 ? '' : 's') + '</b></div>' +
            (state.request ? '<div class="gt-wo-sum-row"><span>Requested</span><b>' + esc(state.request.by || 'Dealer') + ' · ' + esc(state.request.at) + '</b></div>' : '') +
            '<div class="gt-wo-sum-row"><span>Acknowledgement</span><b>' + (ackSent()
                ? '<span class="gt-wo-pill ok"><i class="bi bi-envelope-check-fill"></i>Sent to ' + esc(state.ack.sentTo) + '</span>'
                : '<span class="gt-wo-pill warn"><i class="bi bi-envelope"></i>Not sent</span>') + '</b></div>' +
            '<div class="gt-wo-sum-row"><span>Signature</span><b>' + (signed
                ? '<span class="gt-wo-pill ok"><i class="bi bi-patch-check-fill"></i>Signed by ' + esc(state.sign.signer) + '</span>'
                : '<span class="gt-wo-pill warn"><i class="bi bi-exclamation-circle"></i>Not signed</span>') + '</b></div>';

        renderFiles();

        $('woCreate').disabled = !signed;
        $('woSkip').hidden = signed || !state.canSkip;
        $('woNote').className = 'gt-wo-note' + (signed ? '' : ' is-warn');
        $('woNote').textContent = signed
            ? 'The quote is signed. Create the order to send it to production.'
            : (state.canSkip
                ? 'The customer has not signed. You can still pass it to an order without a signature; it will be recorded as passed without signature by you.'
                : 'Dealers must have the quote signed by the customer before it can become an order. Go back and collect the signature.');
    }

    // ------------------------------------------- step 4: attached files
    // Admins and users may attach files (drawings, customer PO, photos...) unless the quote came from the API.
    function fileSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function renderFiles() {
        var show = !!(state && state.staff && state.filesOk && !state.viaApi);
        $('woFiles').hidden = !show;
        if (!show) return;
        $('woFilesInput').accept = (state.fileTypes || []).map(function (t) { return '.' + t; }).join(',');
        $('woFilesHint').textContent = 'Optional. They show in the quote and in the order. Up to ' + (state.fileMaxMb || 10) + ' MB each.';
        var list = $('woFilesList');
        list.innerHTML = '';
        (state.files || []).forEach(function (f) {
            var li = document.createElement('li');
            li.innerHTML = '<i class="bi bi-file-earmark"></i><a href="' + esc(f.url) + '" target="_blank" rel="noopener">' + esc(f.name) + '</a>' +
                '<small>' + fileSize(f.size) + '</small>' +
                '<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Remove file" data-file="' + f.id + '"><i class="bi bi-x-lg"></i></button>';
            list.appendChild(li);
        });
    }
    $('woFilesInput').addEventListener('change', function () {
        var input = $('woFilesInput');
        if (!input.files.length) return;
        var t = csrf(), fd = new FormData();
        fd.append(t.name, t.value);
        Array.prototype.forEach.call(input.files, function (f) { fd.append('files[]', f); });
        var pick = $('woFilesPick'), label = pick.querySelector('span');
        pick.classList.add('disabled'); label.textContent = 'Uploading…';
        showError('');
        fetch(url('/files'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                refreshCsrf(d.csrf);
                if (!d.ok) { showError(d.error || 'The files could not be attached.'); return; }
                state.files = d.files;
                GTToast.show(d.message);
                renderFiles();
                el.dataset.changed = '1';   // reload on close so the quote shows its files
            })
            .catch(function () { showError('Could not upload the files. Try again.'); })
            .then(function () { input.value = ''; pick.classList.remove('disabled'); label.textContent = 'Attach files'; });
    });
    $('woFilesList').addEventListener('click', function (e) {
        var b = e.target.closest('[data-file]');
        if (!b) return;
        var t = csrf(), fd = new FormData();
        fd.append(t.name, t.value);
        b.disabled = true;
        fetch(root + '/files/' + b.dataset.file + '/delete', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                refreshCsrf(d.csrf);
                if (!d.ok) { showError(d.error || 'The file could not be removed.'); b.disabled = false; return; }
                state.files = d.files;
                renderFiles();
                el.dataset.changed = '1';
            })
            .catch(function () { showError('Could not reach the server. Try again.'); b.disabled = false; });
    });

    function createOrder(unsigned) {
        showError('');
        var btns = [$('woCreate'), $('woSkip')];
        btns.forEach(function (b) { b.disabled = true; });
        postForm('/order', unsigned ? { unsigned: '1' } : {})
            .then(function (d) {
                if (!d.ok) { showError(d.error || 'The order could not be created.'); return; }
                state.order = d.order;
                step = 'done';
                $('woDoneTitle').textContent = 'Order ' + d.order.number + ' created';
                $('woDoneText').textContent = (unsigned ? 'It was passed without the customer’s signature.' : 'The signed quote is now an order.') +
                    (state.files && state.files.length ? ' ' + state.files.length + ' attached file' + (state.files.length === 1 ? '' : 's') + ' went with it.' : '');
                render();
                el.dataset.changed = '1';
            })
            .catch(function () { showError('Could not reach the server. Try again.'); })
            .then(function () { renderOrderStep(); });
    }
    $('woCreate').addEventListener('click', function () { createOrder(false); });
    $('woSkip').addEventListener('click', function () {
        GTConfirm.ask({
            title: 'Pass without signature?',
            text: 'The customer has not signed the quote. The order will be created anyway and recorded as passed without a signature.',
            confirmLabel: 'Pass to order', danger: false, icon: 'bi-box-seam'
        }).then(function (yes) { if (yes) createOrder(true); });
    });

    $('woNext').addEventListener('click', function () { go(steps[idx(step) + 1]); });
    $('woBack').addEventListener('click', function () { go(steps[idx(step) - 1]); });

    function showRequested(justNow) {
        step = 'done';
        $('woDoneTitle').textContent = 'Sent to production';
        $('woDoneText').textContent = justNow
            ? 'Thank you! Our team was notified and will process the order.'
            : 'You sent this quote to production on ' + state.request.at + '. Our team will process the order.';
        $('woDoneOrders').hidden = true;
        render();
    }
    $('woDoneClose').addEventListener('click', function () { modal.hide(); });

    // Pieces taken off the quote because no glass sheet fits them: let the customer know the order changed.
    function removedNote(list) {
        if (!list || !list.length) return '';
        var lines = list.map(function (r) {
            return '- ' + (r.mark ? r.mark + ': ' : '') + r.size + (r.glass ? ', ' + r.glass : '') + (r.qty > 1 ? ' (qty ' + r.qty + ')' : '');
        });
        return '\n\nPlease note: there were changes to your order. The following piece' + (list.length === 1 ? ' was' : 's were') +
            ' removed because ' + (list.length === 1 ? 'it is' : 'they are') + ' larger than the glass sheets we have available, so ' +
            (list.length === 1 ? 'it' : 'they') + ' cannot be made:\n' + lines.join('\n') +
            '\n' + (list.length === 1 ? 'It is' : 'They are') + ' listed as "Not included" in the attached acknowledgement and ' + (list.length === 1 ? 'is' : 'are') + ' not charged.';
    }

    // --------------------------------------------------------------- open/close
    function open(btn) {
        quoteId = btn.dataset.id;
        root = el.dataset.base;
        state = null; step = 'cut'; steps = []; showError('');
        $('woSub').textContent = 'Quote ' + btn.dataset.po;
        $('woLoading').hidden = false;
        el.querySelectorAll('section[data-step]').forEach(function (s) { s.hidden = true; });
        $('woFooter').hidden = true;
        $('woFrame').removeAttribute('src');
        $('woAckFrame').removeAttribute('src');
        $('woAccForm').hidden = true;
        $('woDoneOrders').hidden = false;
        $('woAccept').checked = false;
        el.dataset.changed = '';
        modal.show();

        getState().then(function (d) {
            $('woLoading').hidden = true;
            $('woName').value = d.customer.name || '';
            $('woTo').value = d.customer.email || '';
            $('woMsg').value = 'Hello ' + (d.customer.name.split(' ')[0] || 'there') + ',\n\nPlease review the cut list for quote ' + d.po + ' and sign it so we can start your order.\n\nThank you!';
            $('woAckTo').value = d.customer.email || '';
            $('woAckCc').value = '';
            $('woAckMsg').value = 'Hello ' + (d.customer.name.split(' ')[0] || 'there') + ',\n\nAttached is the acknowledgement of your order ' + d.po + '. Please check every glass type, size and quantity and let us know right away if anything needs to change.' + removedNote(d.removed) + '\n\nThank you!';
            if (!btn.dataset.po) $('woSub').textContent = 'Quote ' + d.po;
            document.querySelector('input[name="wo_mode"][value="here"]').checked = true;
            applyMode();

            // Admins and users run every step; dealers only sign (that sends the quote to production).
            steps = d.staff ? ['cut', 'ack', 'sign', 'order'] : ['sign'];
            el.querySelectorAll('[data-staff-only]').forEach(function (n) { n.hidden = !d.staff; });
            $('woSaveSig').querySelector('span').textContent = d.staff ? 'Save signature' : 'Sign & send to production';
            $('woAccept').nextElementSibling.textContent = d.staff
                ? 'The customer reviewed the cut list and the quote, and accepts them.'
                : 'I reviewed the quote (glass, sizes, quantities and prices) and accept it.';
            if (d.order) {
                step = 'done';
                $('woDoneTitle').textContent = 'This quote is already order ' + d.order.number;
                $('woDoneText').textContent = d.order.signed ? 'It was signed by the customer.' : 'It was passed without a signature.';
                render();
                return;
            }
            if (!d.staff && d.request) { showRequested(false); return; }
            go(steps[0]);
            if (!pad) pad = new GTSignaturePad($('woCanvas'), { onChange: updateSaveBtn });
            else pad.clear();
            updateSaveBtn();
        }).catch(function () {
            $('woLoading').hidden = true;
            showError('Could not load the quote. Close this window and try again.');
        });
    }

    el.addEventListener('hidden.bs.modal', function () {
        stopPolling();
        if (el.dataset.changed === '1') window.location.reload();   // the quote is now an order
    });

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-gt-order]');
        if (!b || b.disabled || b.dataset.manual === '1') return;
        e.preventDefault();
        open(b);
    });
    window.GTOrderWizard = { open: open };

    // Links from notifications: /quotes?order=<id> opens the wizard on that quote.
    var qs = new URLSearchParams(window.location.search), deep = qs.get('order');
    if (deep && /^\d+$/.test(deep)) {
        qs.delete('order');
        history.replaceState(null, '', window.location.pathname + (qs.toString() ? '?' + qs : '') + window.location.hash);
        var b = document.querySelector('[data-gt-order][data-id="' + deep + '"]');
        open(b || { dataset: { id: deep, po: '' } });
    }
});
