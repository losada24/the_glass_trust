/**
 * Lightweight data table (no dependencies).
 *
 * Markup contract (see glass/index.php):
 *   <div data-gt-datatable>
 *     .gt-dt-search input[type=search]  + .gt-search-clear
 *     select.gt-dt-length               (rows per page)
 *     select[data-dt-filter="x"]        (optional: shows only rows whose data-x equals the chosen value; "" = all)
 *     table > thead th[data-sort="text|num"]  (sortable columns)
 *           > tbody tr[data-dt-row][data-search="…"]  (cells may carry data-sort="…")
 *     .gt-dt-info, .gt-dt-pager
 *   </div>
 */
(function () {
    function norm(s) {
        return s.toLowerCase().replace(/[“”"″']/g, '').replace(/(\d)\s*[x×]\s*(\d)/g, '$1x$2').trim();
    }

    function init(root) {
        var table = root.querySelector('table');
        var tbody = table.tBodies[0];
        var rows = [].slice.call(tbody.querySelectorAll('tr[data-dt-row]'));
        rows.forEach(function (r, i) { r._i = i; });

        var input = root.querySelector('.gt-dt-search input');
        var clearBtn = root.querySelector('.gt-search-clear');
        var lenSel = root.querySelector('.gt-dt-length');
        var info = root.querySelector('.gt-dt-info');
        var pager = root.querySelector('.gt-dt-pager');
        var noMatch = tbody.querySelector('tr[data-dt-nomatch]');
        var heads = [].slice.call(table.tHead.rows[0].cells);
        var filters = [].slice.call(root.querySelectorAll('select[data-dt-filter]'));

        var state = { q: '', col: null, dir: 1, page: 1, per: parseInt(lenSel.value, 10) || 10 };

        // Sort icons on sortable headers.
        heads.forEach(function (th, idx) {
            if (!th.dataset.sort) return;
            th.classList.add('gt-sortable');
            th.setAttribute('tabindex', '0');
            th.setAttribute('aria-sort', 'none');
            var ic = document.createElement('span');
            ic.className = 'gt-sort';
            ic.innerHTML = '<i class="bi bi-caret-up-fill"></i><i class="bi bi-caret-down-fill"></i>';
            th.appendChild(ic);
            var go = function () {
                if (state.col === idx) state.dir = -state.dir; else { state.col = idx; state.dir = 1; }
                state.page = 1;
                render();
            };
            th.addEventListener('click', go);
            th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
        });

        function key(row, col) {
            var cell = row.cells[col];
            var v = cell.dataset.sort !== undefined ? cell.dataset.sort : cell.textContent.trim();
            return heads[col].dataset.sort === 'num' ? (parseFloat(v) || 0) : v.toLowerCase();
        }

        function render() {
            var terms = norm(state.q).split(/\s+/).filter(Boolean);
            var list = rows.filter(function (r) {
                var hay = (r.dataset.search || r.textContent).toLowerCase().replace(/"/g, '');
                return terms.every(function (t) { return hay.indexOf(t) !== -1; })
                    && filters.every(function (f) { return !f.value || (r.dataset[f.dataset.dtFilter] || '') === f.value; });
            });

            list.sort(function (a, b) {
                if (state.col === null) return a._i - b._i;
                var x = key(a, state.col), y = key(b, state.col);
                var c = typeof x === 'number' ? x - y : x.localeCompare(y, undefined, { numeric: true });
                return (c || a._i - b._i) * state.dir;
            });

            var total = list.length;
            var per = state.per === 0 ? Math.max(total, 1) : state.per;
            var pages = Math.max(1, Math.ceil(total / per));
            state.page = Math.min(state.page, pages);
            var start = (state.page - 1) * per;
            var pageRows = list.slice(start, start + per);

            rows.forEach(function (r) { r.hidden = true; });
            pageRows.forEach(function (r) { r.hidden = false; tbody.appendChild(r); });
            if (noMatch) { noMatch.hidden = !(rows.length && total === 0); tbody.appendChild(noMatch); }

            heads.forEach(function (th, idx) {
                if (!th.dataset.sort) return;
                th.setAttribute('aria-sort', state.col === idx ? (state.dir === 1 ? 'ascending' : 'descending') : 'none');
            });

            var filtering = filters.some(function (f) { return !!f.value; });
            var filtered = (terms.length || filtering) ? ' (filtered from ' + rows.length + ')' : '';
            info.textContent = total === 0
                ? (rows.length ? 'No matching entries' + filtered : 'No entries')
                : 'Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries' + filtered;

            clearBtn.hidden = !input.value;
            buildPager(pages);
        }

        function buildPager(pages) {
            pager.textContent = '';
            if (pages <= 1) return;
            function btn(label, page, opts) {
                opts = opts || {};
                var b = document.createElement('button');
                b.type = 'button';
                b.innerHTML = label;
                b.className = 'gt-page' + (opts.active ? ' active' : '');
                b.disabled = !!opts.disabled;
                if (opts.aria) b.setAttribute('aria-label', opts.aria);
                if (!opts.disabled && page) b.addEventListener('click', function () { state.page = page; render(); });
                pager.appendChild(b);
            }
            btn('<i class="bi bi-chevron-left"></i>', state.page - 1, { disabled: state.page === 1, aria: 'Previous page' });
            var shown = [];
            for (var p = 1; p <= pages; p++) {
                if (p === 1 || p === pages || Math.abs(p - state.page) <= 1) shown.push(p);
            }
            var last = 0;
            shown.forEach(function (p) {
                if (p - last > 1) { var d = document.createElement('span'); d.className = 'gt-page-dots'; d.textContent = '…'; pager.appendChild(d); }
                btn(String(p), p, { active: p === state.page });
                last = p;
            });
            btn('<i class="bi bi-chevron-right"></i>', state.page + 1, { disabled: state.page === pages, aria: 'Next page' });
        }

        input.addEventListener('input', function () { state.q = input.value; state.page = 1; render(); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') { input.value = ''; state.q = ''; state.page = 1; render(); } });
        clearBtn.addEventListener('click', function () { input.value = ''; state.q = ''; state.page = 1; render(); input.focus(); });
        filters.forEach(function (f) { f.addEventListener('change', function () { state.page = 1; render(); }); });
        lenSel.addEventListener('change', function () { state.per = parseInt(lenSel.value, 10); state.page = 1; render(); });

        // "/" focuses the search box.
        document.addEventListener('keydown', function (e) {
            var tag = (e.target.tagName || '').toLowerCase();
            if (e.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !document.querySelector('.modal.show')) {
                e.preventDefault();
                input.focus();
            }
        });

        // Deep link from the global search: /clients?q=name
        var preset = new URLSearchParams(window.location.search).get('q');
        if (preset) { input.value = preset; state.q = preset; }
        // …and /orders?status=ready presets a filter.
        filters.forEach(function (f) {
            var v = new URLSearchParams(window.location.search).get(f.dataset.dtFilter);
            if (v && f.querySelector('option[value="' + v.replace(/"/g, '') + '"]')) f.value = v;
        });

        render();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-gt-datatable]').forEach(init);
    });
})();
