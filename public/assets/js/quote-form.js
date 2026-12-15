/**
 * New / edit quote form: dynamic item rows, client price list, live totals, size limits and PO check.
 * Totals are only a preview — the server recalculates everything when saving.
 */
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('quoteForm');
    if (!form) return;

    var $ = function (id) { return document.getElementById(id); };
    var glass = JSON.parse(form.dataset.glass || '[]');
    var limits = JSON.parse(form.dataset.limits || 'null');
    var PRICES_URL = form.dataset.pricesUrl, CHECK_URL = form.dataset.checkUrl, QUOTE_ID = form.dataset.quoteId;
    var LB = parseFloat(form.dataset.lbfactor) || 13;   // lb per sq ft per inch of glass
    var glassById = {};
    glass.forEach(function (g) { glassById[g.id] = g; });

    var tbody = $('qItems'), tpl = $('qRowTpl');
    var clientSel = $('client_id'), taxInput = $('tax_percent'), discInput = $('discount_percent');
    var defaultTax = parseFloat(taxInput.defaultValue) || 0;
    var DEALER = form.dataset.dealer === '1'; // dealers always get their client's price per sq ft
    var PRICE_EDIT = form.dataset.priceEdit === '1'; // only admins type a price; everyone else gets the list price
    var BO_EDIT = form.dataset.bo === '1'; // B/O checkbox of each line: admins and users only
    var priceMap = {};            // glass_id -> this client's price per sq ft
    var rushMap = {};             // glass_id -> this client's Super Rush price per sq ft (0 = the glass's)
    var rushBox = $('super_rush'); // Super Rush: every item uses the client's super rush price, else the glass's
    var rowSeq = 0;

    function money(n) { return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function trim(n) { return (Math.round(n * 1000) / 1000).toString(); }
    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function lbs(n) { return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' lb'; }

    function fits(w, h) {
        if (!limits) return true;
        var ok = function (a, b) { return a >= limits.minW && b >= limits.minH && a <= limits.maxW && b <= limits.maxH; };
        return ok(w, h) || ok(h, w);
    }

    // A piece can be cut from a sheet of its glass, turned 90° if needed. null = this page does not check sheets.
    function sheetProblem(g, w, h) {
        if (!g || !g.sheets || !(w > 0) || !(h > 0)) return null;
        if (!g.sheets.length) return 'none';
        var ok = g.sheets.some(function (s) {
            return (w <= s[0] + 1e-9 && h <= s[1] + 1e-9) || (h <= s[0] + 1e-9 && w <= s[1] + 1e-9);
        });
        return ok ? null : 'small';
    }
    function sheetList(g) { return g.sheets.map(function (s) { return trim(s[0]) + '″ × ' + trim(s[1]) + '″'; }).join(', '); }

    // ---------------------------------------------------------------- rows
    function field(row, name) { return row.querySelector('[data-f="' + name + '"]'); }

    // Every saved line has a permanent unique ID (GL-000123); new lines get theirs when the quote is saved.
    function setUid(row, uid) {
        field(row, 'uid').value = uid || '';
        var l = row.querySelector('[data-uid-label]');
        l.textContent = uid || 'ID on save';
        l.classList.toggle('is-new', !uid);
    }

    // Super Rush price when it is on, else the client's price, else the glass's base (street) price.
    function basePrice(gid) {
        if (!glassById[gid]) return '';
        if (rushBox && rushBox.checked) {
            if (rushMap[gid] > 0) return rushMap[gid]; // the client's Super Rush price
            if (glassById[gid].rush > 0) return glassById[gid].rush;
        }
        if (priceMap[gid] != null && priceMap[gid] !== '') return priceMap[gid];
        return glassById[gid].base;
    }

    // The price is never left empty: a cleared or invalid box goes back to the list price.
    function ensurePrice(row) {
        var price = field(row, 'price'), gid = parseInt(field(row, 'glass_id').value, 10);
        if (!gid || (price.value.trim() !== '' && num(price.value) >= 0 && !isNaN(parseFloat(price.value)))) return;
        var bp = basePrice(gid);
        price.value = bp === '' ? '' : Number(bp).toFixed(2);
        row.dataset.dirty = '0';
        update(row, true);
    }

    function addRow(v, dirty) {
        v = v || {};
        var row = tpl.content.firstElementChild.cloneNode(true);
        var idx = rowSeq++;
        row.dataset.dirty = dirty ? '1' : '0';

        var sel = field(row, 'glass_id');
        sel.innerHTML = '<option value="" disabled>Select glass…</option>' + glass.map(function (g) {
            return '<option value="' + g.id + '">' + g.label.replace(/&/g, '&amp;').replace(/</g, '&lt;') + (g.active ? '' : ' (inactive)') + '</option>';
        }).join('');

        ['mark', 'reference', 'glass_id', 'width', 'height', 'quantity', 'price', 'uid'].forEach(function (f) {
            var el = field(row, f);
            el.name = 'items[' + idx + '][' + f + ']';
            if (v[f] !== undefined && v[f] !== null && v[f] !== '') el.value = v[f];
        });
        if (!sel.value) sel.selectedIndex = 0;
        setUid(row, v.uid || '');
        // B/O: a checkbox per line (only effect: the glass shows in blue with "B/O" in Factory Point's box list).
        var bo = field(row, 'back_order');
        if (bo) {
            if (BO_EDIT) {
                bo.name = 'items[' + idx + '][back_order]';
                bo.checked = !!(v.back_order && Number(v.back_order));
                bo.dataset.keep = '1'; // stays editable on an order
                row.classList.toggle('is-bo', bo.checked);
                bo.addEventListener('change', function () { row.classList.toggle('is-bo', bo.checked); });
            } else {
                bo.closest('label').remove();
            }
        }

        var price = field(row, 'price');
        if (!PRICE_EDIT) {
            price.readOnly = true; price.tabIndex = -1;
            price.title = 'Only administrators can change the price';
            price.classList.add('bg-light');
        }
        if (v.price !== undefined && v.price !== '' && v.price !== null) price.value = Number(v.price).toFixed(2);

        row.addEventListener('input', function (e) {
            if (e.target === price) row.dataset.dirty = '1';
            update(row);
        });
        price.addEventListener('change', function () { ensurePrice(row); summary(); });
        price.addEventListener('blur', function () { ensurePrice(row); summary(); });
        sel.addEventListener('change', function () {
            // A new glass takes its list price (an admin's hand-typed price stays).
            if (!PRICE_EDIT) row.dataset.dirty = '0';
            if (row.dataset.dirty !== '1' && sel.value) {
                var p = basePrice(parseInt(sel.value, 10));
                if (p !== '') price.value = Number(p).toFixed(2);
            }
            update(row);
        });
        row.querySelector('.gt-qremove').addEventListener('click', function () { row.remove(); summary(); });
        if (ITEM_STATUSES && v.uid) addStatusCell(row, v.uid, v.status, v);

        tbody.appendChild(row);
        update(row, true);
        return row;
    }

    // Orders: a status per line (starts as "ordered"). Shown as a colored label; it is not changed by hand.
    var ITEM_STATUSES = form.dataset.itemStatuses ? JSON.parse(form.dataset.itemStatuses) : null;
    function addStatusCell(row, uid, status, v) {
        var td = document.createElement('td'), b = document.createElement('span');
        v = v || {};
        status = ITEM_STATUSES[status] ? status : 'ordered';
        var qty = Math.max(1, parseInt(v.quantity, 10) || 1), cut = Math.min(qty, parseInt(v.cut, 10) || 0);
        b.className = 'gt-item-status is-' + status;
        b.dataset.status = status;
        b.textContent = ITEM_STATUSES[status];
        td.appendChild(b);
        // Some pieces of the line cut in Factory Point, not all yet: "Cut 2/4".
        if (cut > 0 && cut < qty && (status === 'ordered' || status === 'in_production')) {
            var c = document.createElement('span');
            c.className = 'gt-item-status is-cut gt-item-cutprog';
            c.textContent = 'Cut ' + cut + '/' + qty;
            td.appendChild(c);
        }
        // The rack each piece was put in (GT-RACK-001 ×2).
        var racks = {};
        (v.racks || []).forEach(function (r) { racks[r] = (racks[r] || 0) + 1; });
        Object.keys(racks).forEach(function (r) {
            var k = document.createElement('span');
            k.className = 'gt-item-rack';
            k.title = racks[r] + ' of ' + qty + ' piece' + (qty === 1 ? '' : 's') + ' in ' + r;
            k.innerHTML = '<i class="bi bi-bookshelf"></i>';
            k.appendChild(document.createTextNode(' ' + r + (qty > 1 ? ' ×' + racks[r] : '')));
            td.appendChild(k);
        });
        row.insertBefore(td, row.lastElementChild);
    }

    function update(row, silent) {
        var w = num(field(row, 'width').value), h = num(field(row, 'height').value);
        var qty = Math.max(0, parseInt(field(row, 'quantity').value, 10) || 0), price = num(field(row, 'price').value);
        // Billed sq ft: each dimension rounded UP to the next whole inch (32 -> 32, 32.75 -> 33).
        var bw = Math.ceil(Math.round(w * 1000) / 1000), bh = Math.ceil(Math.round(h * 1000) / 1000);
        var area = Math.round(bw * bh / 144 * 10000) / 10000;
        var total = Math.round(area * qty * Math.round(price * 100) / 100 * 100) / 100;
        row.querySelector('[data-area]').textContent = area > 0 ? (area * qty).toFixed(2) : '—';
        row.querySelector('[data-area]').title = area > 0 ? 'Billed as ' + bw + '″ × ' + bh + '″ = ' + area.toFixed(2) + ' sq ft each' : '';
        row.querySelector('[data-total]').textContent = w > 0 && h > 0 && qty > 0 ? money(total) : '—';
        row._total = w > 0 && h > 0 && qty > 0 ? total : 0;
        row._area = w > 0 && h > 0 ? area * qty : 0;
        var g = glassById[parseInt(field(row, 'glass_id').value, 10)];
        // Weight = area (sq ft) x thickness (in) x 13 lb, for the whole line (qty pieces).
        var wt = g && g.thick && w > 0 && h > 0 && qty > 0 ? Math.round(area * qty * g.thick * LB * 100) / 100 : 0;
        row._weight = wt;
        row.querySelector('[data-weight]').textContent = wt > 0 ? lbs(wt) : '—';
        row.querySelector('[data-weight]').title = wt > 0 && qty > 1 ? lbs(Math.round(wt / qty * 100) / 100) + ' each' : '';
        row.querySelector('[data-desc]').textContent = g && g.desc ? g.desc : '';
        row._bad = w > 0 && h > 0 && !fits(w, h);
        row.classList.toggle('is-bad', row._bad);
        // No Glass Sheet of this glass is big enough for the piece (width or height bigger than every sheet).
        row._nosheet = sheetProblem(g, w, h);
        row.classList.toggle('is-nosheet', !!row._nosheet);
        var ns = row.querySelector('[data-nosheet]');
        ns.hidden = !row._nosheet;
        ns.title = row._nosheet === 'none' ? 'This glass has no active Glass Sheets.'
            : row._nosheet ? trim(w) + '″ × ' + trim(h) + '″ is bigger than every sheet of this glass (' + sheetList(g) + ').' : '';
        if (!silent) summary();
    }

    // ------------------------------------------------------------- summary
    function summary() {
        var rows = [].slice.call(tbody.querySelectorAll('.gt-qrow'));
        var sub = 0, area = 0, count = 0, weight = 0, warns = [], sheetWarns = [];
        rows.forEach(function (r, i) {
            sub += r._total || 0; area += r._area || 0; weight += r._weight || 0; count += parseInt(field(r, 'quantity').value, 10) || 0;
            if (r._bad) {
                warns.push('Item ' + (i + 1) + ': ' + trim(num(field(r, 'width').value)) + '″ × ' + trim(num(field(r, 'height').value)) + '″ is outside the size you can make.');
            }
            if (r._nosheet) {
                var g = glassById[parseInt(field(r, 'glass_id').value, 10)], mark = field(r, 'mark').value.trim(), uid = field(r, 'uid').value;
                sheetWarns.push('Item ' + (i + 1) + [mark, uid].filter(Boolean).map(function (x) { return ' · ' + x; }).join('') + ': '
                    + trim(num(field(r, 'width').value)) + '″ × ' + trim(num(field(r, 'height').value)) + '″ ' + g.label
                    + (r._nosheet === 'none' ? ' — this glass has no active Glass Sheets.' : ' — bigger than every sheet (' + sheetList(g) + ').'));
            }
        });
        sub = Math.round(sub * 100) / 100;
        var disc = Math.round(sub * Math.min(100, Math.max(0, num(discInput.value))) / 100 * 100) / 100;
        var tax = Math.round((sub - disc) * Math.min(100, Math.max(0, num(taxInput.value))) / 100 * 100) / 100;

        $('sumItems').textContent = rows.length + ' line' + (rows.length === 1 ? '' : 's') + ' · ' + count + ' pc';
        $('sumArea').textContent = area.toFixed(2) + ' sq ft';
        $('sumWeight').textContent = lbs(Math.round(weight * 100) / 100);
        $('sumSubtotal').textContent = money(sub);
        $('sumDiscount').textContent = disc > 0 ? '−' + money(disc) : money(0);
        $('sumTax').textContent = money(tax);
        $('sumTotal').textContent = money(Math.round((sub - disc + tax + extraCharges()) * 100) / 100);
        $('qEmpty').hidden = rows.length > 0;

        var box = $('qWarn');
        box.hidden = !warns.length;
        box.textContent = '';
        if (warns.length) {
            var icon = document.createElement('i');
            icon.className = 'bi bi-exclamation-triangle-fill';
            var list = document.createElement('div');
            warns.forEach(function (w) { var d = document.createElement('div'); d.textContent = w; list.appendChild(d); });
            box.appendChild(icon);
            box.appendChild(list);
        }

        var sbox = $('qSheetWarn');
        if (sbox) {
            sbox.hidden = !sheetWarns.length;
            sbox.textContent = '';
            if (sheetWarns.length) {
                var si = document.createElement('i');
                si.className = 'bi bi-exclamation-octagon-fill';
                var sl = document.createElement('div'), st = document.createElement('strong');
                st.textContent = sheetWarns.length === 1 ? '1 item cannot be cut: no Glass Sheet is big enough' : sheetWarns.length + ' items cannot be cut: no Glass Sheet is big enough';
                sl.appendChild(st);
                sheetWarns.forEach(function (w) { var d = document.createElement('div'); d.textContent = w; sl.appendChild(d); });
                sbox.appendChild(si);
                sbox.appendChild(sl);
            }
        }
    }
    var delivInput = $('delivery_price'), extraInput = $('extra_amount');
    function extraCharges() { return Math.round((Math.max(0, num(delivInput.value)) + Math.max(0, num(extraInput.value))) * 100) / 100; }
    discInput.addEventListener('input', summary);
    delivInput.addEventListener('input', summary);
    extraInput.addEventListener('input', summary);
    taxInput.addEventListener('input', summary);

    // ------------------------------------------------------------ customer
    var paneClient = $('paneClient'), paneWalkin = $('paneWalkin');
    var walkinFields = ['walkin_name', 'walkin_company', 'walkin_phone', 'walkin_email', 'walkin_address', 'walkin_tax_exempt', 'save_client'];

    function mode() { return form.querySelector('input[name="customer_type"]:checked').value; }

    function setTaxExempt(exempt) {
        $('sumExempt').hidden = !exempt;
        if (exempt) { taxInput.value = '0'; taxInput.disabled = true; }
        else if (!DEALER) { if (taxInput.disabled) taxInput.value = String(defaultTax); taxInput.disabled = false; }
    }

    function applyCustomer(applyPrices) {
        var walkin = mode() === 'walkin';
        paneClient.hidden = walkin;
        paneWalkin.hidden = !walkin;
        clientSel.disabled = walkin; clientSel.required = !walkin;
        walkinFields.forEach(function (id) { $(id).disabled = !walkin; });
        $('walkin_name').required = walkin;
        syncWalkinTax();

        if (walkin) {
            // Walk-ins are quoted at the company (base) prices and are taxed.
            priceMap = {}; rushMap = {};
            setTaxExempt($('walkin_tax_exempt').checked);
            walkinSummary();
            if (applyPrices) refreshPrices();
            summary();
            return;
        }
        applyClient(applyPrices);
    }

    // The tax ID box only matters for an exempt walk-in.
    function syncWalkinTax() {
        var on = mode() === 'walkin' && $('walkin_tax_exempt').checked;
        $('walkin_tax_id').disabled = !on;
        $('walkin_tax_id').closest('.col-md-7').style.visibility = on ? 'visible' : 'hidden';
    }

    function walkinSummary() {
        var n = $('walkin_name').value.trim(), c = $('walkin_company').value.trim();
        $('sumClient').textContent = n ? 'Walk-in · ' + n + (c ? ' — ' + c : '') : 'Walk-in customer';
    }

    function refreshPrices() {
        // Rows the user has not priced by hand follow the active price source (client list or base prices).
        tbody.querySelectorAll('.gt-qrow').forEach(function (row) {
            var gid = parseInt(field(row, 'glass_id').value, 10);
            var bp = gid ? basePrice(gid) : '';
            if (row.dataset.dirty !== '1' && gid) field(row, 'price').value = bp === '' ? '' : Number(bp).toFixed(2);
            update(row, true);
        });
    }

    // Shows the selected client's details in the same boxes a walk-in uses (read only).
    function clientInfo(opt) {
        var box = $('clientInfo'), d = opt && opt.value ? opt.dataset : null;
        if (DEALER) box.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
        box.hidden = !d;
        if (!d) return;
        ['name', 'company', 'phone', 'email', 'address'].forEach(function (k) { $('ci_' + k).value = d[k] || ''; });
        $('ci_terms').textContent = d.terms ? 'Payment terms: ' + d.terms : '';
        $('ci_exempt').hidden = d.exempt !== '1';
        $('ci_taxid').textContent = d.taxid ? ' · ' + d.taxid : '';
    }

    function applyClient(applyPrices) {
        var opt = clientSel.selectedOptions[0];
        var has = opt && opt.value;
        clientInfo(opt);
        $('sumClient').textContent = has ? opt.textContent.trim().replace(/\s+/g, ' ') + (opt.dataset.terms ? ' · ' + opt.dataset.terms : '') : 'No client selected';
        setTaxExempt(has && opt.dataset.exempt === '1');

        if (!has) { priceMap = {}; rushMap = {}; if (applyPrices) refreshPrices(); summary(); return; }
        fetch(PRICES_URL + '/' + opt.value + '/prices', { headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (mode() !== 'client') return;
                priceMap = {}; rushMap = {};
                d.rows.forEach(function (r) { priceMap[r.glass_id] = r.price; rushMap[r.glass_id] = r.rush; });
                if (applyPrices) { refreshPrices(); summary(); }
            })
            .catch(function () { /* base prices stay as the fallback */ });
    }

    // Choosing another customer re-prices every item with that customer's prices.
    function resetPrices() { tbody.querySelectorAll('.gt-qrow').forEach(function (row) { row.dataset.dirty = '0'; }); }
    // Admins may type a new client email: the Email quote button uses it right away.
    if ($('ci_email').name) $('ci_email').addEventListener('input', function () { var o = clientSel.selectedOptions[0]; if (o && o.value) o.dataset.email = this.value.trim(); });
    clientSel.addEventListener('change', function () { resetPrices(); priceMap = {}; rushMap = {}; refreshPrices(); applyClient(true); });
    if (rushBox) rushBox.addEventListener('change', function () {
        // Switching Super Rush on or off re-prices every item, including the ones priced by hand.
        tbody.querySelectorAll('.gt-qrow').forEach(function (row) { row.dataset.dirty = '0'; });
        refreshPrices();
        summary();
    });
    form.querySelectorAll('input[name="customer_type"]').forEach(function (r) {
        r.addEventListener('change', function () { resetPrices(); applyCustomer(true); });
    });
    ['walkin_name', 'walkin_company'].forEach(function (id) { $(id).addEventListener('input', walkinSummary); });
    $('walkin_tax_exempt').addEventListener('change', function () {
        syncWalkinTax();
        setTaxExempt(this.checked);
        if (this.checked) $('walkin_tax_id').focus();
        summary();
    });

    $('useClientAddress').addEventListener('click', function () {
        if (mode() === 'walkin') {
            var wa = $('walkin_address').value.trim();
            if (wa) $('job_address').value = wa; else $('walkin_address').focus();
            return;
        }
        var opt = clientSel.selectedOptions[0];
        if (opt && opt.dataset.address) $('job_address').value = opt.dataset.address;
        else clientSel.focus();
    });
    // ------------------------------------------------------------------ PO
    // The PO is generated by the server and cannot be edited.
    var po = $('po_number');

    // -------------------------------------------------------------- buttons
    $('addItem').addEventListener('click', function () {
        var row = addRow({}, false);
        field(row, 'mark').focus();
        // New rows start with the glass of the previous one: quotes usually repeat a glass.
        var prev = row.previousElementSibling;
        if (prev && field(prev, 'glass_id').value) {
            var sel = field(row, 'glass_id');
            sel.value = field(prev, 'glass_id').value;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    // Enter moves to the next field instead of submitting the form.
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'TEXTAREA' || e.target.type === 'submit' || e.target.tagName === 'BUTTON') return;
        e.preventDefault();
        var f = [].slice.call(form.querySelectorAll('input, select, textarea')).filter(function (x) { return !x.disabled && x.type !== 'hidden'; });
        var n = f[f.indexOf(e.target) + 1];
        if (n) n.focus();
    });

    // ---- saving: a quote that already exists is saved in place (no navigation, no reload)
    var errBox = $('qErrors'), currentPo = po.value;

    function showErrors(list) {
        errBox.textContent = '';
        var icon = document.createElement('i');
        icon.className = 'bi bi-exclamation-triangle-fill';
        var box = document.createElement('div');
        list.forEach(function (m) { var d = document.createElement('div'); d.textContent = m; box.appendChild(d); });
        errBox.appendChild(icon);
        errBox.appendChild(box);
        errBox.hidden = false;
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function clearErrors() { errBox.hidden = true; errBox.textContent = ''; }

    // The CSRF token rotates on every request: keep every copy on the page current.
    function refreshCsrf(c) {
        if (!c) return;
        document.querySelectorAll('input[name="' + c.name + '"]').forEach(function (i) { i.value = c.hash; });
    }

    function setBusy(on) {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        if (on) { btn.dataset.html = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving…'; }
        else { btn.disabled = false; if (btn.dataset.html) btn.innerHTML = btn.dataset.html; }
    }

    function applyUids(uids) {
        var rows = tbody.querySelectorAll('.gt-qrow');
        rows.forEach(function (r, i) { if (uids && uids[i]) setUid(r, uids[i]); });
    }

    // The email/print buttons were built with the old PO in their texts.
    function syncPo(newPo) {
        [mailBtnRef()].forEach(function (b) {
            if (!b || b.disabled || !currentPo || currentPo === newPo) return;
            ['title', 'subject', 'message'].forEach(function (k) { if (b.dataset[k]) b.dataset[k] = b.dataset[k].split(currentPo).join(newPo); });
        });
        currentPo = newPo;
    }
    function mailBtnRef() { return $('mailQuote'); }

    // reloadTo: page to open when the server asks for a reload (Pass to order reopens the wizard there).
    // Resolves true when the quote was saved.
    function saveInPlace(reloadTo) {
        clearErrors();
        setBusy(true);
        var saved = false;
        return fetch(form.action, {
            method: 'POST', body: new FormData(form), credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                refreshCsrf(d.csrf);
                if (d.ok) {
                    if (d.reload) { if (reloadTo) location.href = reloadTo; else location.reload(); return; }
                    applyUids(d.uids);
                    formDirty = false;
                    saved = true;
                    syncPo(d.po_number);
                    GTToast.show(d.message);
                } else {
                    showErrors(d.errors || ['The quote could not be saved.']);
                }
            })
            .catch(function () { showErrors(['Could not reach the server, or your session expired. Reload the page and try again.']); })
            .then(function () { setBusy(false); return saved; });
    }

    form.addEventListener('submit', function (e) {
        // Drop rows that were never filled in.
        tbody.querySelectorAll('.gt-qrow').forEach(function (r) {
            if (!field(r, 'glass_id').value && !field(r, 'width').value && !field(r, 'height').value) r.remove();
        });
        if (QUOTE_ID) { e.preventDefault(); saveInPlace(); return; }
        var btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; setTimeout(function () { btn.disabled = false; }, 4000); }
    });
    // Printing uses the saved quote: warn when there are unsaved edits.
    var printBtn = $('printQuote'), formDirty = false;
    form.addEventListener('input', function () { formDirty = true; });
    form.addEventListener('change', function () { formDirty = true; });
    // Adding or removing a line, or copying the customer address, changes the quote without an input event.
    form.addEventListener('click', function (e) {
        if (e.target.closest('#addItem, .gt-qremove, #useClientAddress')) formDirty = true;
    });
    if (printBtn) {
        printBtn.addEventListener('click', function (e) {
            if (!formDirty) return;
            e.preventDefault();
            GTConfirm.ask({
                title: 'Print the saved quote?',
                text: 'You have unsaved changes. The printout shows the last saved version of this quote.',
                confirmLabel: 'Print anyway', danger: false, icon: 'bi-printer'
            }).then(function (yes) { if (yes) window.open(printBtn.href, '_blank', 'noopener'); });
        });
    }

    // Email: send to the customer's address, and warn about unsaved edits (the email uses the saved quote).
    var mailBtn = $('mailQuote');
    if (mailBtn && !mailBtn.disabled) {
        mailBtn.addEventListener('click', function (e) {
            var to = '';
            if (mode() === 'walkin') to = $('walkin_email').value.trim();
            else { var opt = clientSel.selectedOptions[0]; to = opt && opt.dataset.email ? opt.dataset.email : ''; }
            mailBtn.dataset.to = to;
            if (!formDirty) return;
            e.stopPropagation();
            GTConfirm.ask({
                title: 'Email the saved quote?',
                text: 'You have unsaved changes. The email will contain the last saved version of this quote.',
                confirmLabel: 'Continue', danger: false, icon: 'bi-envelope'
            }).then(function (yes) { if (yes) GTMail.open(mailBtn); });
        }, true);
    }

    // Pass to order: the wizard works with the saved quote, so warn about unsaved edits first.
    var passBtn = $('passToOrder');
    if (passBtn) {
        passBtn.addEventListener('click', function (e) {
            if (!formDirty) return;
            e.stopPropagation();
            e.preventDefault();
            GTConfirm.ask({
                title: 'Unsaved changes',
                text: 'This quote has changes that are not saved yet. The order is made from the saved quote. Save the changes and continue to the order, or cancel to keep editing.',
                confirmLabel: 'Save & continue', danger: false, icon: 'bi-exclamation-triangle'
            }).then(function (yes) {
                if (!yes) return;
                // Same as the Save button: drop rows that were never filled in, then save and open the wizard.
                tbody.querySelectorAll('.gt-qrow').forEach(function (r) {
                    if (!field(r, 'glass_id').value && !field(r, 'width').value && !field(r, 'height').value) r.remove();
                });
                summary();
                saveInPlace(window.location.pathname + '?order=' + encodeURIComponent(passBtn.dataset.id)).then(function (ok) {
                    if (ok) GTOrderWizard.open(passBtn);
                });
            });
        }, true);
    }

    // --------------------------------------------------------------- start
    var initial = JSON.parse(form.dataset.rows || '[]'), dirty = form.dataset.rowsDirty === '1';
    initial.forEach(function (r) { addRow(r, dirty); });
    applyCustomer(DEALER);
    if (!initial.length) summary();
    summary();
    // Once the quote is an order it is locked (runs last, after the rows and the customer pane were built).
    // Opened from Orders: everything is locked except the notes, delivery and the extra charge.
    var orderEdit = form.dataset.locked === 'order', keep = ['notes', 'delivery_price', 'extra_amount', 'extra_label', 'project_name', 'job_address'];
    if (form.dataset.locked === '1' || orderEdit) {
        form.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(function (i) { if (!orderEdit || (keep.indexOf(i.id) < 0 && !i.dataset.keep)) i.disabled = true; });
        $('addItem').hidden = true;
        if (!orderEdit) $('useClientAddress').hidden = true;
        document.querySelectorAll('.gt-qremove').forEach(function (b) { b.hidden = true; });
        if (!orderEdit) form.addEventListener('submit', function (e) { e.preventDefault(); }, true);
    }
});
