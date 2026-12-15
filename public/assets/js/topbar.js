/**
 * Top bar behaviour: global search dropdown and the light/dark toggle.
 */
(function () {
    // ---------- Theme ----------
    var root = document.documentElement;
    var toggle = document.getElementById('gtThemeToggle');
    function syncIcon() {
        if (!toggle) return;
        var dark = root.getAttribute('data-bs-theme') === 'dark';
        toggle.querySelector('i').className = 'bi ' + (dark ? 'bi-sun' : 'bi-moon');
    }
    if (toggle) {
        toggle.addEventListener('click', function () {
            var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-bs-theme', next);
            try { localStorage.setItem('gt-theme', next); } catch (e) {}
            syncIcon();
        });
        syncIcon();
    }

    // ---------- Global search ----------
    var box = document.getElementById('gtGSearch');
    if (!box) return;
    var input = document.getElementById('gtGSearchInput');
    var panel = document.getElementById('gtGSearchPanel');
    var timer = null, seq = 0, items = [], active = -1;
    var SEARCH_URL = box.dataset.url;

    function hide() { panel.hidden = true; active = -1; }
    function setActive(i) {
        items.forEach(function (el, n) { el.classList.toggle('is-active', n === i); });
        active = i;
        if (items[i]) items[i].scrollIntoView({ block: 'nearest' });
    }
    function message(icon, text) {
        panel.innerHTML = '<div class="gt-gs-msg"><i class="bi ' + icon + '"></i><span></span></div>';
        panel.querySelector('span').textContent = text;
        panel.hidden = false;
        items = [];
    }

    function render(data) {
        items = [];
        if (!data.groups.length) { message('bi-search', 'No results for “' + data.q + '”'); return; }
        panel.textContent = '';
        data.groups.forEach(function (g) {
            var head = document.createElement('div');
            head.className = 'gt-gs-head';
            head.innerHTML = '<i class="bi ' + g.icon + '"></i><span></span><a>View all</a>';
            head.querySelector('span').textContent = g.label;
            var all = head.querySelector('a');
            all.href = g.url;
            panel.appendChild(head);
            g.items.forEach(function (it) {
                var a = document.createElement('a');
                a.className = 'gt-gs-item';
                a.href = it.url;
                a.innerHTML = '<strong></strong><small></small>';
                a.querySelector('strong').textContent = it.title;
                a.querySelector('small').textContent = it.sub;
                panel.appendChild(a);
                items.push(a);
            });
        });
        panel.hidden = false;
        setActive(-1);
    }

    function run() {
        var q = input.value.trim();
        if (q.length < 2) { hide(); return; }
        var my = ++seq;
        message('bi-hourglass-split', 'Searching…');
        fetch(SEARCH_URL + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { if (my === seq) render(d); })
            .catch(function () { if (my === seq) message('bi-exclamation-circle', 'Search failed. Try again.'); });
    }

    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 180); });
    input.addEventListener('focus', function () { if (input.value.trim().length >= 2 && panel.children.length) panel.hidden = false; });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) setActive((active + 1) % items.length); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) setActive((active - 1 + items.length) % items.length); }
        else if (e.key === 'Enter') {
            var target = items[active] || items[0];
            if (target) { e.preventDefault(); window.location.href = target.href; }
        } else if (e.key === 'Escape') { hide(); input.blur(); }
    });
    document.addEventListener('mousedown', function (e) { if (!box.contains(e.target)) hide(); });

    // "/" focuses the global search, unless the page has its own table search (which claims "/").
    document.addEventListener('keydown', function (e) {
        var tag = (e.target.tagName || '').toLowerCase();
        if (e.key !== '/' || tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
        if (document.querySelector('.modal.show') || document.querySelector('[data-gt-datatable], #sheetSearch')) return;
        e.preventDefault();
        input.focus();
    });
})();
