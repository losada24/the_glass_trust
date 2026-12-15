/**
 * Generic create/edit modal.
 *  - #gtFormModal contains one <form data-base="…"> whose fields are filled from a row's JSON.
 *  - Buttons: [data-gt-new] opens it empty, [data-gt-edit][data-item='{…}'] opens it filled.
 *  - After a failed server validation the page reloads with data-reopen on the modal; we
 *    reopen it without touching the values the server already restored (old input).
 */
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('gtFormModal');
    if (!el) return;

    var modal = bootstrap.Modal.getOrCreateInstance(el);
    var form = el.querySelector('form');
    var title = el.querySelector('.modal-title');
    var base = form.dataset.base;
    var labels = { newTitle: form.dataset.newTitle, editTitle: form.dataset.editTitle };
    var idField = form.querySelector('[name="_id"]');

    function fields() {
        return Array.prototype.filter.call(form.elements, function (f) {
            return f.name && f.name.indexOf('csrf') !== 0 && f.name !== '_id';
        });
    }

    // Action URL, title, which controls are locked, whether password is required.
    function setMode(item) {
        var editing = !!item;
        form.action = editing ? base + '/' + item.id : base;
        idField.value = editing ? item.id : '';
        title.textContent = editing ? labels.editTitle : labels.newTitle;
        form.querySelectorAll('[data-only-new]').forEach(function (n) { n.hidden = editing; });
        form.querySelectorAll('[data-only-edit]').forEach(function (n) { n.hidden = !editing; });
        form.querySelectorAll('[data-required-new]').forEach(function (n) { n.required = !editing; });
        form.querySelectorAll('[data-lock-self]').forEach(function (n) { n.disabled = !!(item && item.is_self); });
    }

    function fillValues(item) {
        fields().forEach(function (f) {
            if (f.type === 'checkbox') {
                f.checked = item ? !!Number(item[f.name]) : f.dataset.default !== '0';
            } else if (f.type === 'password') {
                f.value = '';
            } else if (f.tagName === 'SELECT') {
                var v = item && item[f.name] != null ? item[f.name] : (f.dataset.default || '');
                f.value = v;
                if (f.selectedIndex === -1) f.selectedIndex = 0;
            } else {
                f.value = item && item[f.name] != null ? item[f.name] : (f.dataset.default || '');
            }
        });
    }

    function open(item) {
        setMode(item);
        fillValues(item);
        form.dispatchEvent(new CustomEvent('gt:filled', { bubbles: true }));
        modal.show();
    }

    document.querySelectorAll('[data-gt-new]').forEach(function (b) {
        b.addEventListener('click', function () { open(null); });
    });
    document.querySelectorAll('[data-gt-edit]').forEach(function (b) {
        b.addEventListener('click', function () { open(JSON.parse(b.dataset.item)); });
    });

    el.addEventListener('shown.bs.modal', function () {
        var first = fields().find(function (f) { return !f.disabled && f.type !== 'hidden'; });
        if (first) first.focus();
    });

    function reopen(id) {
        var item = null;
        if (id) {
            var btn = document.querySelector('[data-gt-edit][data-id="' + id + '"]');
            item = btn ? JSON.parse(btn.dataset.item) : { id: id };
        }
        setMode(item);
        // Deferred so page-specific listeners (registered after this script) also run.
        setTimeout(function () { form.dispatchEvent(new CustomEvent('gt:filled', { bubbles: true })); }, 0);
        modal.show();
    }

    if (el.dataset.reopen !== undefined) {
        reopen(el.dataset.reopen);
    } else if (el.dataset.reopenAfter !== undefined) {
        // A "duplicate" alert is showing: bring the form back once it is dismissed.
        var dup = document.getElementById('gtDuplicateModal');
        if (dup) dup.addEventListener('hidden.bs.modal', function () { reopen(el.dataset.reopenAfter); });
        else reopen(el.dataset.reopenAfter);
    }
});
