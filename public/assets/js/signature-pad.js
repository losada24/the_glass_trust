/**
 * Minimal signature pad (mouse, touch and pen) on a <canvas>. No dependencies.
 *
 *   var pad = new GTSignaturePad(canvas, { onChange: fn });
 *   pad.isEmpty(); pad.clear(); pad.toDataURL();   // transparent PNG with the ink only
 */
(function () {
    function Pad(canvas, opts) {
        opts = opts || {};
        var ctx = canvas.getContext('2d');
        var drawing = false, last = null, empty = true;
        var ink = opts.color || '#0e1c29';
        var onChange = opts.onChange || function () {};
        var ready = false;      // the first sizing happens before the caller has the pad object

        function size() {
            var r = canvas.getBoundingClientRect(), ratio = Math.max(window.devicePixelRatio || 1, 1);
            if (!r.width) return;
            canvas.width = Math.round(r.width * ratio);
            canvas.height = Math.round(r.height * ratio);
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.lineWidth = 2.4; ctx.strokeStyle = ink;
            empty = true;
            if (ready) onChange(true);
        }

        function pos(e) {
            var r = canvas.getBoundingClientRect();
            return { x: e.clientX - r.left, y: e.clientY - r.top };
        }

        canvas.style.touchAction = 'none';       // the page must not scroll while signing
        canvas.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            try { canvas.setPointerCapture(e.pointerId); } catch (err) { /* capture is only a nicety */ }
            drawing = true; last = pos(e);
            ctx.beginPath(); ctx.arc(last.x, last.y, 1.2, 0, Math.PI * 2); ctx.fillStyle = ink; ctx.fill();
            if (empty) { empty = false; onChange(false); }
        });
        canvas.addEventListener('pointermove', function (e) {
            if (!drawing) return;
            e.preventDefault();
            var p = pos(e), mid = { x: (last.x + p.x) / 2, y: (last.y + p.y) / 2 };
            ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.quadraticCurveTo(last.x, last.y, mid.x, mid.y); ctx.lineTo(p.x, p.y); ctx.stroke();
            last = p;
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) {
            canvas.addEventListener(t, function () { drawing = false; });
        });
        window.addEventListener('resize', function () { if (empty) size(); });

        this.clear = function () { var r = canvas.getBoundingClientRect(); ctx.clearRect(0, 0, r.width, r.height); empty = true; onChange(true); };
        this.isEmpty = function () { return empty; };
        this.toDataURL = function () { return canvas.toDataURL('image/png'); };
        this.resize = size;
        size();
        ready = true;
    }

    window.GTSignaturePad = Pad;
})();
