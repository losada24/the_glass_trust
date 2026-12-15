/**
 * Draws a laminated glass sheet as an inline SVG:
 *  - three stacked layers (interior glass, laminate, exterior tint in front), each tinted by its spec,
 *  - the rectangle keeps the real width / height proportion,
 *  - dimension lines with the measurements on the left (height) and bottom (width).
 *
 *  GTSheet.render(element, { width, height, interior, exterior, laminate })
 *
 *  Extra options (used by the Glass catalog, where a glass has no size):
 *    dims: false   no dimension lines; width / height default to a 4:3 sheet
 *    single: true  one sheet only (Shower / Partition): just the interior colour, no laminate
 *    tags: false   no OUTSIDE / INSIDE tags (small thumbnails)
 */
(function () {
    var uid = 0;

    // [fill, edge, opacity, label colour]
    var TINTS = {
        'Clear':     ['#b9e6f7', '#4fb4d8', 0.80, '#0b5873'],
        'Grey':      ['#6f7f8c', '#3a4650', 0.92, '#ffffff'],
        'Green':     ['#43b983', '#1f7f56', 0.90, '#ffffff'],
        'Bronze':    ['#c4883f', '#8a5a1f', 0.92, '#ffffff'],
        'Low E 366': ['#7cc6e8', '#2b8bb5', 0.88, '#06485f']
    };
    var LAMINATES = {
        'Clear PVB': ['#f4fbfe', '#b5d8e6', 0.55, '#0b5873'],
        'White PVB': ['#ffffff', '#cfcfc6', 0.97, '#4a4a44'],
        'Grey PVB':  ['#8b959d', '#505b63', 0.92, '#ffffff']
    };
    function pick(map, key, fallback) { return map[key] || map[fallback]; }
    function fmt(n) {
        n = parseFloat(n);
        return (Math.round(n * 1000) / 1000).toString();
    }
    function svgEl(tag, attrs, text) {
        var e = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        if (text != null) e.textContent = text;
        return e;
    }

    function render(host, o) {
        var dims = o.dims !== false, single = !!o.single;
        var w = parseFloat(o.width), h = parseFloat(o.height);
        if (!dims && !(w > 0 && h > 0)) { w = 48; h = 36; }
        host.textContent = '';
        if (!(w > 0) || !(h > 0)) {
            host.innerHTML = '<div class="gt-sheet-empty"><i class="bi bi-aspect-ratio"></i><span>Enter width and height</span></div>';
            return;
        }

        var id = 'gts' + (++uid);
        var VW = 320, VH = 230;
        var offset = single ? 0 : 13;         // layer stagger (bigger = more of each colour is visible)
        var box = dims ? { x: 58, y: 34, w: 236 - offset * 2, h: 138 - offset * 2 }
                       : { x: 40, y: 24, w: 240 - offset * 2, h: 170 - offset * 2 };
        var s = Math.min(box.w / w, box.h / h);
        var rw = w * s, rh = h * s;
        var rx = box.x + (box.w - rw) / 2 + offset;     // front layer origin
        var ry = box.y + (box.h - rh) / 2 + offset * 2;

        var ext = pick(TINTS, o.exterior, 'Clear');
        var inn = pick(TINTS, o.interior, 'Clear');
        var lam = pick(LAMINATES, o.laminate, 'Clear PVB');

        var svg = svgEl('svg', { viewBox: '0 0 ' + VW + ' ' + VH, role: 'img', 'class': 'gt-sheet-svg',
            'aria-label': dims ? 'Glass sheet ' + fmt(w) + ' by ' + fmt(h) + ' inches' : 'Glass preview' });
        var defs = svgEl('defs', {});
        defs.innerHTML =
            '<linearGradient id="' + id + 'shine" x1="0" y1="0" x2="1" y2="1">' +
            '<stop offset="0" stop-color="#fff" stop-opacity=".75"/><stop offset=".35" stop-color="#fff" stop-opacity=".12"/>' +
            '<stop offset=".5" stop-color="#fff" stop-opacity="0"/><stop offset=".62" stop-color="#fff" stop-opacity=".35"/>' +
            '<stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>' +
            '<filter id="' + id + 'sh" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="10" stdDeviation="8" flood-color="#0f3c5a" flood-opacity=".22"/></filter>' +
            '<clipPath id="' + id + 'clip"><rect x="' + rx + '" y="' + ry + '" width="' + rw + '" height="' + rh + '" rx="3"/></clipPath>';
        svg.appendChild(defs);

        // Layers, back to front: interior, laminate, exterior (the outside glass is the one in front).
        var layers = single ? [{ c: inn, dx: 0, dy: 0 }] : [
            { c: inn, dx: offset * 2, dy: -offset * 2 },
            { c: lam, dx: offset, dy: -offset },
            { c: ext, dx: 0, dy: 0 }
        ];
        var g = svgEl('g', { filter: 'url(#' + id + 'sh)' });
        layers.forEach(function (l) {
            g.appendChild(svgEl('rect', {
                x: rx + l.dx, y: ry + l.dy, width: rw, height: rh, rx: 3,
                fill: l.c[0], 'fill-opacity': l.c[2], stroke: l.c[1], 'stroke-width': 1.4
            }));
        });
        svg.appendChild(g);

        // Glass shine on the front layer + inner bevel line.
        svg.appendChild(svgEl('rect', { x: rx, y: ry, width: rw, height: rh, rx: 3, fill: 'url(#' + id + 'shine)' }));
        svg.appendChild(svgEl('rect', { x: rx + 3, y: ry + 3, width: rw - 6, height: rh - 6, rx: 2, fill: 'none', stroke: '#fff', 'stroke-opacity': .55, 'stroke-width': 1 }));

        if (dims) drawDims();
        function drawDims() {
            // Dimension lines.
            var C = '#4d6679';
            var dim = svgEl('g', { stroke: C, 'stroke-width': 1.2, fill: 'none', 'stroke-linecap': 'round' });
            var by = ry + rh + 22;                       // bottom line (width)
            dim.appendChild(svgEl('line', { x1: rx, y1: by, x2: rx + rw, y2: by }));
            dim.appendChild(svgEl('line', { x1: rx, y1: by - 5, x2: rx, y2: by + 5 }));
            dim.appendChild(svgEl('line', { x1: rx + rw, y1: by - 5, x2: rx + rw, y2: by + 5 }));
            dim.appendChild(svgEl('line', { x1: rx, y1: ry + rh + 4, x2: rx, y2: by - 7, 'stroke-dasharray': '2 3', 'stroke-opacity': .5 }));
            dim.appendChild(svgEl('line', { x1: rx + rw, y1: ry + rh + 4, x2: rx + rw, y2: by - 7, 'stroke-dasharray': '2 3', 'stroke-opacity': .5 }));
            var lx = rx - 22;                            // left line (height)
            dim.appendChild(svgEl('line', { x1: lx, y1: ry, x2: lx, y2: ry + rh }));
            dim.appendChild(svgEl('line', { x1: lx - 5, y1: ry, x2: lx + 5, y2: ry }));
            dim.appendChild(svgEl('line', { x1: lx - 5, y1: ry + rh, x2: lx + 5, y2: ry + rh }));
            dim.appendChild(svgEl('line', { x1: rx - 4, y1: ry, x2: lx + 7, y2: ry, 'stroke-dasharray': '2 3', 'stroke-opacity': .5 }));
            dim.appendChild(svgEl('line', { x1: rx - 4, y1: ry + rh, x2: lx + 7, y2: ry + rh, 'stroke-dasharray': '2 3', 'stroke-opacity': .5 }));
            svg.appendChild(dim);

            function label(x, y, text, rotate) {
                var tw = text.length * 6.6 + 14;
                var grp = svgEl('g', rotate ? { transform: 'translate(' + x + ' ' + y + ') rotate(-90)' } : { transform: 'translate(' + x + ' ' + y + ')' });
                grp.appendChild(svgEl('rect', { x: -tw / 2, y: -9, width: tw, height: 18, rx: 9, fill: '#fff', stroke: '#d5e2ea' }));
                grp.appendChild(svgEl('text', { x: 0, y: 4, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 600, fill: '#16303f', 'font-family': 'Inter, system-ui, sans-serif' }, text));
                svg.appendChild(grp);
            }
            label(rx + rw / 2, by, fmt(w) + '"', false);
            label(lx, ry + rh / 2, fmt(h) + '"', true);
        }

        host.appendChild(svg);

        // Layer tags: make interior / exterior colours unmistakable on the drawing itself.
        function tag(cx, cy, text, c) {
            var tw = text.length * 6.2 + 16;
            var grp = svgEl('g', { transform: 'translate(' + cx + ' ' + cy + ')' });
            grp.appendChild(svgEl('rect', { x: -tw / 2, y: -9, width: tw, height: 18, rx: 9, fill: c[0], stroke: '#fff', 'stroke-width': 2 }));
            grp.appendChild(svgEl('text', { x: 0, y: 3.8, 'text-anchor': 'middle', 'font-size': 9.5, 'font-weight': 700, 'letter-spacing': .6, fill: c[3], 'font-family': 'Inter, system-ui, sans-serif' }, text));
            svg.appendChild(grp);
        }
        if (o.tags !== false && !single) {
            tag(rx + rw + offset * 2 - 22, ry - offset * 2 + 1, 'INSIDE', inn);
            tag(rx + 34, ry + rh - 14, 'OUTSIDE', ext);
        }

        if (o.legend === false) return;     // compact mode (cut list): the colours are named in the text next to it

        // Colour legend: large swatches for outside / laminate / inside.
        var legend = document.createElement('div');
        legend.className = 'gt-sheet-legend' + (single ? ' is-single' : '');
        (single ? [['Glass color', o.interior, inn]] : [['Outside', o.exterior, ext], ['Laminate', o.laminate, lam], ['Inside', o.interior, inn]]).forEach(function (r) {
            if (!r[1]) return;
            var chip = document.createElement('div');
            chip.className = 'gt-sheet-swatch';
            chip.innerHTML = '<i style="background:' + r[2][0] + ';opacity:1;box-shadow:inset 0 0 0 2px ' + r[2][1] + '"></i><span><small>' + r[0] + '</small><b></b></span>';
            chip.querySelector('b').textContent = r[1];
            legend.appendChild(chip);
        });
        host.appendChild(legend);
    }
    window.GTSheet = { render: render };
})();
