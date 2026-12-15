/**
 * Draws a remnant (leftover piece of a sheet) as an inline SVG, to scale:
 *  - a rectangle, or an L shape (the cut-out corner shown dashed with its size),
 *  - tinted by the glass exterior tint,
 *  - overall width on the bottom and height on the left.
 *
 *  GTRemnant.render(element, { shape, width, height, notch_width, notch_height, notch_corner, exterior })
 */
(function () {
    var TINTS = {
        'Clear': ['#cdeefa', '#4fb4d8'], 'Grey': ['#9aa7b1', '#3a4650'], 'Green': ['#8fd8b5', '#1f7f56'],
        'Bronze': ['#ddb27c', '#8a5a1f'], 'Low E 366': ['#a9dbf1', '#2b8bb5']
    };
    function fmt(n) { return (Math.round(parseFloat(n) * 1000) / 1000).toString(); }
    function el(tag, attrs, text) {
        var e = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        if (text != null) e.textContent = text;
        return e;
    }

    function render(host, o) {
        var W = parseFloat(o.width), H = parseFloat(o.height);
        host.textContent = '';
        if (!(W > 0) || !(H > 0)) {
            host.innerHTML = '<div class="gt-rem-empty"><i class="bi bi-bounding-box"></i>Enter the width and height to see the shape</div>';
            return;
        }
        var L = o.shape === 'L', nw = L ? parseFloat(o.notch_width) || 0 : 0, nh = L ? parseFloat(o.notch_height) || 0 : 0;
        var ok = !L || (nw > 0 && nh > 0 && nw < W && nh < H);
        var c = o.notch_corner || 'tr';

        var BOX_W = 320, BOX_H = 220, PAD_L = 46, PAD_B = 40, PAD = 14;
        var s = Math.min(BOX_W / W, BOX_H / H), w = W * s, h = H * s;
        var vbW = PAD_L + w + PAD, vbH = PAD + h + PAD_B;
        var svg = el('svg', { viewBox: '0 0 ' + vbW + ' ' + vbH, class: 'gt-rem-svg', role: 'img', 'aria-label': 'Remnant ' + fmt(W) + ' by ' + fmt(H) });
        var tint = TINTS[o.exterior] || TINTS.Clear;
        var X = function (x) { return PAD_L + ((c === 'tl' || c === 'bl') ? W - x : x) * s; };
        var Y = function (y) { return PAD + ((c === 'br' || c === 'bl') ? H - y : y) * s; };

        // Outline drawn as if the cut-out were top right, then mirrored for the other corners.
        var pts = L && ok ? [[0, 0], [W - nw, 0], [W - nw, nh], [W, nh], [W, H], [0, H]] : [[0, 0], [W, 0], [W, H], [0, H]];
        svg.appendChild(el('polygon', { points: pts.map(function (p) { return X(p[0]) + ',' + Y(p[1]); }).join(' '), fill: tint[0], stroke: tint[1], 'stroke-width': 2, 'stroke-linejoin': 'round', 'fill-opacity': 0.85 }));
        // A soft reflection line so it reads as glass.
        svg.appendChild(el('line', { x1: X(W * 0.12), y1: Y(H * 0.85), x2: X(W * 0.38), y2: Y(H * 0.55), stroke: '#fff', 'stroke-width': 3, 'stroke-linecap': 'round', opacity: 0.6 }));

        if (L && ok) {
            var x0 = Math.min(X(W - nw), X(W)), y0 = Math.min(Y(0), Y(nh));
            svg.appendChild(el('rect', { x: x0, y: y0, width: nw * s, height: nh * s, fill: 'none', stroke: '#e07a7a', 'stroke-width': 1.4, 'stroke-dasharray': '5 4' }));
            var t = el('text', { x: x0 + nw * s / 2, y: y0 + nh * s / 2 + 4, 'text-anchor': 'middle', class: 'gt-rem-notch' }, fmt(nw) + '" × ' + fmt(nh) + '"');
            svg.appendChild(t);
        }

        // Dimension lines: width under the piece, height on the left.
        var by = PAD + h + 16, lx = PAD_L - 16;
        svg.appendChild(el('line', { x1: PAD_L, y1: by, x2: PAD_L + w, y2: by, class: 'gt-rem-dim' }));
        svg.appendChild(el('line', { x1: PAD_L, y1: by - 5, x2: PAD_L, y2: by + 5, class: 'gt-rem-dim' }));
        svg.appendChild(el('line', { x1: PAD_L + w, y1: by - 5, x2: PAD_L + w, y2: by + 5, class: 'gt-rem-dim' }));
        svg.appendChild(el('text', { x: PAD_L + w / 2, y: by + 16, 'text-anchor': 'middle', class: 'gt-rem-label' }, fmt(W) + '"'));
        svg.appendChild(el('line', { x1: lx, y1: PAD, x2: lx, y2: PAD + h, class: 'gt-rem-dim' }));
        svg.appendChild(el('line', { x1: lx - 5, y1: PAD, x2: lx + 5, y2: PAD, class: 'gt-rem-dim' }));
        svg.appendChild(el('line', { x1: lx - 5, y1: PAD + h, x2: lx + 5, y2: PAD + h, class: 'gt-rem-dim' }));
        svg.appendChild(el('text', { x: lx - 8, y: PAD + h / 2, 'text-anchor': 'middle', class: 'gt-rem-label', transform: 'rotate(-90 ' + (lx - 8) + ' ' + (PAD + h / 2) + ')' }, fmt(H) + '"'));

        host.appendChild(svg);
    }

    window.GTRemnant = { render: render };
})();
