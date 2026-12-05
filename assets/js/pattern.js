/* =====================================================================
   SimplePage – Hintergrund-Muster + Hintergrund-Effekte (Grundfläche hinter der Punkt-Animation)
   Gesteuert über Attribute am <html> (inc/layout.php → bg_pattern_attrs()):
     data-bgp        Muster. rings/dots sind reines CSS, diese zeichnet das Skript:
       iso      Isometrisches Raster (30°), driftet; Lichtband läuft diagonal durch
       squares  Konzentrische Quadrate mit Eckmarken, Skala und wandernden Segmenten
       diamonds wie squares, um 45° gedreht (Rauten)
       net      Konstellation – treibende Punkte verbinden sich, Maus zieht Linien
       hex      Wabenraster, einzelne Zellen leuchten auf, Puls-Ring von der Mitte
       bokeh    weiche, unscharfe Lichtkreise treiben langsam nach oben
       contour  topografische Höhenlinien, die sich langsam verschieben
       aurora   Polarlicht – senkrechte Lichtvorhänge in Abstufungen der Akzentfarbe
     data-bgp-str    Stärke (0.6 / 1 / 1.5)
     data-bgp-mouse  „1“ = Muster leuchtet unter dem Mauszeiger auf (auch Kreise/Punktraster)
   Leistung: ein Canvas, max. 30 fps, pausiert im Hintergrund-Tab; statische Teile werden
   vorgezeichnet. Bei Kreisen/Punktraster läuft die Schleife nur, solange Maus/Klick etwas zeigen.
   „Bewegung reduzieren“ / Pagebuilder-Vorschau ohne Animation → Standbild, keine Effekte.
   ===================================================================== */
(function () {
    'use strict';
    var d = document, root = d.documentElement;
    var MODES = { iso: 1, squares: 1, diamonds: 1, net: 1, hex: 1, bokeh: 1, contour: 1, aurora: 1 };
    var mode = root.getAttribute('data-bgp') || 'rings';
    var canvasMode = !!MODES[mode];
    var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var still = reduce || (root.classList.contains('pb-preview') && !root.classList.contains('pb-preview-anim'));
    var fine = matchMedia('(hover: hover) and (pointer: fine)').matches;
    var mouseFx = root.getAttribute('data-bgp-mouse') === '1' && fine && !still;
    if ((!canvasMode && !mouseFx) || !window.HTMLCanvasElement) return;

    var str = Math.max(.3, Math.min(2, parseFloat(root.getAttribute('data-bgp-str')) || 1));
    var cv = d.createElement('canvas');
    cv.className = 'sp-pattern';
    cv.setAttribute('aria-hidden', 'true');
    var ctx = cv.getContext('2d');
    var W = 0, H = 0, dpr = 1, FX = 0, FY = 0;
    var ACC = [47, 107, 255], INK = [255, 255, 255], inkK = 1, dark = true;
    var mouse = { x: -9999, y: -9999, sx: -9999, sy: -9999, on: 0 };

    function colors() {
        var cs = getComputedStyle(root);
        var c = (cs.getPropertyValue('--sp-accent-rgb') || '').trim().split(/[\s,]+/).map(Number);
        if (c.length >= 3 && c.every(function (n) { return n >= 0 && n <= 255; })) ACC = c.slice(0, 3);
        dark = root.classList.contains('dark');
        INK = dark ? [255, 255, 255] : [20, 22, 26];
        inkK = dark ? 1 : 1.25;   // dunkle Linien auf hellem Grund etwas kräftiger, sonst verschwinden sie
        auroraSprite = null;
    }
    function rgba(c, al) { return 'rgba(' + (c[0] | 0) + ',' + (c[1] | 0) + ',' + (c[2] | 0) + ',' + Math.max(0, Math.min(1, al)) + ')'; }
    function a(al) { return rgba(ACC, al * str); }
    function w(al) { return rgba(INK, al * str * inkK); }
    function fade(x, y) {   // 1 am Fokus → 0 zum Rand
        var dd = Math.hypot((x - FX) / W, (y - FY) / H);
        return Math.max(0, 1 - dd * 1.5);
    }

    /* ---------------------------------------------------------------- Isometrisch */
    var ISO_S = 44, isoPath = null, isoTan = Math.tan(Math.PI / 6);
    function buildIso() {
        // Pfad einmal bauen (eine Rasterzeile Überstand), beim Zeichnen nur verschieben
        var s = ISO_S, tan = isoTan, dx = s / (2 * tan), p = new Path2D();
        var k0 = Math.floor((-W * tan - 2 * s) / s), k1 = Math.ceil((H + W * tan + 2 * s) / s);
        for (var k = k0; k <= k1; k++) {
            var b = k * s;
            p.moveTo(-dx, b - dx * tan); p.lineTo(W + dx, b + (W + dx) * tan);
            p.moveTo(-dx, b + dx * tan); p.lineTo(W + dx, b - (W + dx) * tan);
        }
        for (var x = -dx; x < W + 2 * dx; x += dx) { p.moveTo(x, -s); p.lineTo(x, H + s); }
        isoPath = p;
    }
    function drawIso(t) {
        // Verschiebung entlang einer 30°-Linie um eine Rasterweite = nahtlos
        var s = ISO_S, ph = (t * .18) % 1, ox = ph * s / (2 * isoTan), oy = ph * s / 2;
        var R = Math.max(W, H) * .8;
        ctx.lineWidth = 1;
        ctx.save(); ctx.translate(ox, oy);
        var g = ctx.createRadialGradient(FX - ox, FY - oy, 0, FX - ox, FY - oy, R);
        g.addColorStop(0, w(.11)); g.addColorStop(.55, w(.05)); g.addColorStop(1, w(0));
        ctx.strokeStyle = g; ctx.stroke(isoPath);
        ctx.restore();
        if (still) return;
        // Lichtband (Linien x + y = c) läuft diagonal durch
        var wp = ((t * .09) % 1.6 - .3) * (W + H), bw = 170;
        ctx.save();
        ctx.beginPath(); ctx.moveTo(wp - bw, 0); ctx.lineTo(wp + bw, 0); ctx.lineTo(wp + bw - H, H); ctx.lineTo(wp - bw - H, H); ctx.clip();
        var lg = ctx.createLinearGradient((wp - bw) / 2, (wp - bw) / 2, (wp + bw) / 2, (wp + bw) / 2);
        lg.addColorStop(0, a(0)); lg.addColorStop(.5, a(.42)); lg.addColorStop(1, a(0));
        ctx.translate(ox, oy); ctx.strokeStyle = lg; ctx.stroke(isoPath);
        ctx.restore();
    }

    /* ---------------------------------------------------------------- Quadrate / Rauten */
    function drawSquares(t, rot) {
        ctx.save(); ctx.translate(FX, FY); ctx.rotate(rot);
        var n = 7, base = 150, step = 96;
        ctx.lineWidth = 1;
        for (var i = 0; i < n; i++) {
            var r = base + i * step, al = Math.max(0, .1 - i * .011);
            ctx.strokeStyle = w(al);
            ctx.setLineDash(i % 3 === 2 ? [3, 6] : []);
            ctx.strokeRect(-r, -r, r * 2, r * 2);
            ctx.setLineDash([]);
            // Eckmarken
            ctx.strokeStyle = w(al * 2.2);
            var m = 10, cs = [[-1, -1], [1, -1], [1, 1], [-1, 1]];
            ctx.beginPath();
            for (var c = 0; c < 4; c++) {
                var sx = cs[c][0], sy = cs[c][1];
                ctx.moveTo(sx * r, sy * (r - m)); ctx.lineTo(sx * r, sy * r); ctx.lineTo(sx * (r - m), sy * r);
            }
            ctx.stroke();
            // Skala auf dem dritten Rahmen (oben und links), jede fünfte Marke länger
            if (i === 2) {
                ctx.strokeStyle = w(.12); ctx.beginPath();
                for (var k = -10; k <= 10; k++) {
                    var p = k * r / 10, len = k % 5 === 0 ? 9 : 4;
                    ctx.moveTo(p, -r); ctx.lineTo(p, -r + len);
                    ctx.moveTo(-r, p); ctx.lineTo(-r + len, p);
                }
                ctx.stroke();
            }
            // Segmente in Akzentfarbe laufen am Rahmen entlang (gegenläufig)
            if (i === 1 || i === 4) {
                var per = r * 8, sl = per * .07, sp = i === 1 ? 55 : -36;
                var pos = still ? per * (i === 1 ? .12 : .6) : ((t * sp) % per + per) % per;
                ctx.strokeStyle = a(.75); ctx.lineWidth = 2;
                ctx.setLineDash([sl, per - sl]); ctx.lineDashOffset = -pos;
                ctx.strokeRect(-r, -r, r * 2, r * 2);
                ctx.setLineDash([]); ctx.lineDashOffset = 0; ctx.lineWidth = 1;
            }
        }
        ctx.restore();
    }

    /* ---------------------------------------------------------------- Konstellation */
    var pts = [];
    function buildNet() {
        var n = Math.round(Math.max(30, Math.min(150, W * H / 10000)));
        pts = [];
        for (var i = 0; i < n; i++) pts.push({
            x: Math.random() * W, y: Math.random() * H,
            vx: (Math.random() - .5) * .5, vy: (Math.random() - .5) * .5,
            r: Math.random() * 1.4 + .6, hot: Math.random() < .12
        });
    }
    function drawNet(dt) {
        var D = 150, M = 180, k = dt * 30, i, j, p, q, dd;
        if (!still) for (i = 0; i < pts.length; i++) {
            p = pts[i];
            p.x += p.vx * k; p.y += p.vy * k;
            if (p.x < -20) p.x = W + 20; else if (p.x > W + 20) p.x = -20;
            if (p.y < -20) p.y = H + 20; else if (p.y > H + 20) p.y = -20;
            dd = Math.hypot(p.x - mouse.x, p.y - mouse.y);
            if (dd < M) { p.x += (mouse.x - p.x) * .004 * k; p.y += (mouse.y - p.y) * .004 * k; }
        }
        ctx.lineWidth = 1;
        for (i = 0; i < pts.length; i++) {
            p = pts[i];
            for (j = i + 1; j < pts.length; j++) {
                q = pts[j];
                var dx = p.x - q.x, dy = p.y - q.y;
                if (dx > D || dx < -D || dy > D || dy < -D) continue;
                dd = Math.sqrt(dx * dx + dy * dy);
                if (dd < D) {
                    var al = (1 - dd / D) * .18 * Math.max(.3, fade((p.x + q.x) / 2, (p.y + q.y) / 2));
                    ctx.strokeStyle = p.hot && q.hot ? a(al * 2.6) : w(al);
                    ctx.beginPath(); ctx.moveTo(p.x, p.y); ctx.lineTo(q.x, q.y); ctx.stroke();
                }
            }
            dd = Math.hypot(p.x - mouse.x, p.y - mouse.y);
            if (dd < M) {
                ctx.strokeStyle = a((1 - dd / M) * .5);
                ctx.beginPath(); ctx.moveTo(p.x, p.y); ctx.lineTo(mouse.x, mouse.y); ctx.stroke();
            }
        }
        for (i = 0; i < pts.length; i++) {
            p = pts[i];
            ctx.fillStyle = p.hot ? a(.85) : w(.4 * Math.max(.3, fade(p.x, p.y)));
            ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.2832); ctx.fill();
        }
    }

    /* ---------------------------------------------------------------- Waben */
    var HEX_R = 26, hexGrid = null, lit = {}, litN = 0;
    function hexAt(c, r) { var hw = Math.sqrt(3) * HEX_R; return [c * hw + (r & 1 ? hw / 2 : 0), r * HEX_R * 1.5]; }
    function hexPath(g, cx, cy, rr) {
        g.beginPath();
        for (var k = 0; k < 6; k++) {
            var an = Math.PI / 6 + k * Math.PI / 3, x = cx + Math.cos(an) * rr, y = cy + Math.sin(an) * rr;
            if (k) g.lineTo(x, y); else g.moveTo(x, y);
        }
        g.closePath();
    }
    function buildHex() {
        // statisches Raster einmal auf ein eigenes Canvas zeichnen
        hexGrid = d.createElement('canvas');
        hexGrid.width = W * dpr; hexGrid.height = H * dpr;
        var g = hexGrid.getContext('2d');
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.lineWidth = 1;
        var cols = Math.ceil(W / (Math.sqrt(3) * HEX_R)) + 2, rows = Math.ceil(H / (HEX_R * 1.5)) + 2;
        for (var r = -1; r < rows; r++) for (var c = -1; c < cols; c++) {
            var pc = hexAt(c, r), fa = fade(pc[0], pc[1]);
            if (fa < .02) continue;
            g.strokeStyle = w(.07 * fa);
            hexPath(g, pc[0], pc[1], HEX_R - 1.5); g.stroke();
        }
        hexGrid._cols = cols; hexGrid._rows = rows;
        lit = {}; litN = 0;
        if (still) for (var i = 0; i < 9; i++) lit[(Math.random() * cols | 0) + ',' + (Math.random() * rows | 0)] = .4 + Math.random() * .6;
    }
    function drawHex(t, dt) {
        ctx.drawImage(hexGrid, 0, 0, W, H);
        if (!still && litN < 24 && Math.random() < dt * 4) {
            lit[(Math.random() * hexGrid._cols | 0) + ',' + (Math.random() * hexGrid._rows | 0)] = 1; litN++;
        }
        ctx.lineWidth = 1;
        for (var key in lit) {
            var L = lit[key], cr = key.split(','), pc = hexAt(+cr[0], +cr[1]), fa = Math.max(.4, fade(pc[0], pc[1]));
            hexPath(ctx, pc[0], pc[1], HEX_R - 1.5);
            ctx.fillStyle = a(L * .12 * fa); ctx.fill();
            ctx.strokeStyle = a(L * .6 * fa); ctx.stroke();
            if (!still) { L -= dt * .6; if (L <= 0) { delete lit[key]; litN--; } else lit[key] = L; }
        }
        if (still) return;
        // Puls-Ring vom Fokus nach außen
        var max = Math.max(W, H), pr = (t * 110) % max;
        ctx.strokeStyle = a(.08 * (1 - pr / max)); ctx.lineWidth = 30;
        ctx.beginPath(); ctx.arc(FX, FY, pr, 0, 6.2832); ctx.stroke();
        ctx.lineWidth = 1;
    }

    /* ---------------------------------------------------------------- Bokeh */
    var bokeh = [];
    function buildBokeh() {
        var n = Math.round(Math.max(14, Math.min(34, W * H / 50000)));
        bokeh = [];
        for (var i = 0; i < n; i++) bokeh.push({ x: Math.random() * W, y: Math.random() * H, r: 14 + Math.random() * 54,
            vx: (Math.random() - .5) * 10, vy: -(2 + Math.random() * 8), c: Math.random(), ph: Math.random() * 7 });
    }
    function drawBokeh(t, dt) {
        ctx.globalCompositeOperation = dark ? 'lighter' : 'source-over';
        for (var i = 0; i < bokeh.length; i++) {
            var b = bokeh[i];
            if (!still) {
                b.x += b.vx * dt; b.y += b.vy * dt;
                if (b.y < -b.r) { b.y = H + b.r; b.x = Math.random() * W; }
                if (b.x < -b.r) b.x = W + b.r; else if (b.x > W + b.r) b.x = -b.r;
            }
            var col = b.c < .55 ? ACC : b.c < .8 ? (dark ? [255, 236, 210] : [120, 110, 100]) : [110, 150, 255];
            var al = (.09 + .05 * Math.sin(t * .8 + b.ph)) * (b.r < 26 ? 1.4 : 1) * str * (dark ? 1 : .8);
            var g = ctx.createRadialGradient(b.x, b.y, 0, b.x, b.y, b.r);
            g.addColorStop(0, rgba(col, al * .65)); g.addColorStop(.82, rgba(col, al)); g.addColorStop(1, rgba(col, 0));
            ctx.fillStyle = g; ctx.beginPath(); ctx.arc(b.x, b.y, b.r, 0, 6.2832); ctx.fill();
        }
        ctx.globalCompositeOperation = 'source-over';
    }

    /* ---------------------------------------------------------------- Höhenlinien */
    var CS = 14, cField = null, cCols = 0, cRows = 0;
    var SEGS = [null, [[3, 0]], [[0, 1]], [[3, 1]], [[1, 2]], [[3, 0], [1, 2]], [[0, 2]], [[3, 2]], [[2, 3]], [[0, 2]], [[0, 1], [2, 3]], [[1, 2]], [[1, 3]], [[0, 1]], [[0, 3]], null];
    function buildContour() { cCols = Math.ceil(W / CS) + 1; cRows = Math.ceil(H / CS) + 1; cField = new Float32Array(cCols * cRows); }
    function fieldAt(x, y, t) {
        return Math.sin(x * .0085 + t * .1) + Math.sin(y * .012 - t * .075) + Math.sin((x + y) * .0055 + t * .05)
            + .7 * Math.sin(Math.hypot(x - FX, y - FY) * .014 - t * .2);
    }
    function drawContour(t) {
        var i, j, v = cField;
        for (j = 0; j < cRows; j++) for (i = 0; i < cCols; i++) v[j * cCols + i] = fieldAt(i * CS, j * CS, t);
        var levels = [-2.2, -1.4, -.6, .2, 1, 1.8];
        for (var li = 0; li < levels.length; li++) {
            var L = levels[li], hot = li === 3;
            ctx.strokeStyle = hot ? a(.5) : w(li % 2 ? .07 : .11); ctx.lineWidth = hot ? 1.4 : 1;
            ctx.beginPath();
            for (j = 0; j < cRows - 1; j++) for (i = 0; i < cCols - 1; i++) {
                var A = v[j * cCols + i], B = v[j * cCols + i + 1], C = v[(j + 1) * cCols + i + 1], D = v[(j + 1) * cCols + i];
                var code = (A > L ? 1 : 0) | (B > L ? 2 : 0) | (C > L ? 4 : 0) | (D > L ? 8 : 0), segs = SEGS[code];
                if (!segs) continue;
                var x = i * CS, y = j * CS;
                var e = [[x + CS * (L - A) / (B - A), y], [x + CS, y + CS * (L - B) / (C - B)], [x + CS * (L - D) / (C - D), y + CS], [x, y + CS * (L - A) / (D - A)]];
                for (var s = 0; s < segs.length; s++) { var p = e[segs[s][0]], q = e[segs[s][1]]; ctx.moveTo(p[0], p[1]); ctx.lineTo(q[0], q[1]); }
            }
            ctx.stroke();
        }
        ctx.lineWidth = 1;
    }

    /* ---------------------------------------------------------------- Polarlicht */
    // Lichtvorhänge: senkrechte Streifen (vorgezeichneter Farbverlauf, gestreckt) entlang wogender Linien
    var auroraSprite = null;
    function sprite(col) {
        var c = d.createElement('canvas'); c.width = 1; c.height = 128;
        var g = c.getContext('2d'), gr = g.createLinearGradient(0, 0, 0, 128);
        gr.addColorStop(0, rgba(col, 0)); gr.addColorStop(.78, rgba(col, 1)); gr.addColorStop(1, rgba(col, 0));
        g.fillStyle = gr; g.fillRect(0, 0, 1, 128); return c;
    }
    function drawAurora(t) {
        if (!auroraSprite) {
            var mix = function (c, k, m) { return c.map(function (x, i) { return x * (1 - k) + m[i] * k; }); };
            auroraSprite = [sprite(ACC), sprite(mix(ACC, .45, [255, 255, 255])), sprite(mix(ACC, .5, [120, 60, 200]))];
        }
        var bands = [[.4, 1, .9], [.55, .75, 1.25], [.3, .55, .6]], step = 5;
        ctx.globalCompositeOperation = dark ? 'lighter' : 'source-over';
        for (var bi = 0; bi < bands.length; bi++) {
            var base = bands[bi][0], k = bands[bi][1], sp = bands[bi][2], img = auroraSprite[bi];
            for (var x = 0; x < W; x += step) {
                var y = H * base + Math.sin(x * .005 + t * .3 * sp + bi) * 34 + Math.sin(x * .014 - t * .45) * 12;
                var h = (90 + Math.sin(x * .009 + t * .55 + bi * 2) * 50) * k;
                ctx.globalAlpha = Math.max(0, (.07 + .05 * Math.sin(x * .018 + t * 1 + bi)) * k * str * (dark ? 1 : 1.3));
                ctx.drawImage(img, x, y - h, step, h + 10);
            }
        }
        ctx.globalAlpha = 1; ctx.globalCompositeOperation = 'source-over';
    }

    /* ---------------------------------------------------------------- Maus: Muster leuchtet unter dem Zeiger */
    var RING_R = [280, 330, 380, 460, 540];   // wie die CSS-Kreise (body.sp + ::before/::after)
    function drawMouse() {
        if (!mouseFx || mouse.on < .02) return;
        var R = 150, g;
        if (canvasMode) {
            // vorhandene Linien/Punkte unter dem Zeiger in der Akzentfarbe einfärben
            ctx.globalCompositeOperation = 'source-atop';
            g = ctx.createRadialGradient(mouse.sx, mouse.sy, 0, mouse.sx, mouse.sy, R);
            g.addColorStop(0, rgba(ACC, .95 * mouse.on)); g.addColorStop(1, rgba(ACC, 0));
            ctx.fillStyle = g; ctx.fillRect(mouse.sx - R, mouse.sy - R, R * 2, R * 2);
            ctx.globalCompositeOperation = 'source-over';
            return;
        }
        // Kreise / Punktraster (CSS): Akzent-Kopie zeichnen und auf den Bereich um den Zeiger beschneiden
        ctx.save();
        ctx.beginPath(); ctx.arc(mouse.sx, mouse.sy, R, 0, 6.2832); ctx.clip();
        if (mode === 'rings') {
            var cx = W * .72, cy = H * .46;
            ctx.strokeStyle = rgba(ACC, .8); ctx.lineWidth = 1.5;
            for (var i = 0; i < RING_R.length; i++) { ctx.beginPath(); ctx.arc(cx, cy, RING_R[i], 0, 6.2832); ctx.stroke(); }
        }
        ctx.fillStyle = rgba(ACC, .9);
        var x0 = Math.floor((mouse.sx - R) / 20) * 20 + 10, y0 = Math.floor((mouse.sy - R) / 20) * 20 + 10;
        for (var x = x0; x < mouse.sx + R; x += 20) for (var y = y0; y < mouse.sy + R; y += 20) ctx.fillRect(x - 1, y - 1, 2, 2);
        ctx.globalCompositeOperation = 'destination-in';
        g = ctx.createRadialGradient(mouse.sx, mouse.sy, 0, mouse.sx, mouse.sy, R);
        g.addColorStop(0, 'rgba(0,0,0,' + mouse.on + ')'); g.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = g; ctx.fillRect(mouse.sx - R, mouse.sy - R, R * 2, R * 2);
        ctx.restore();
    }

    /* ---------------------------------------------------------------- Ablauf */
    var netW = 0;
    function resize() {
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = innerWidth; H = innerHeight;
        cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        // Fokus wie die bisherigen Kreise (72 % / 46 %), auf dem Handy wie das Motiv (60 % / 34 %)
        var small = W <= 760;
        FX = W * (small ? .6 : .72); FY = H * (small ? .34 : .46);
        var grown = !netW || Math.abs(W - netW) > 60;   // Handy: Adressleiste ändert nur die Höhe → Teilchen behalten
        if (mode === 'iso') buildIso();
        else if (mode === 'net') { if (!pts.length || grown) buildNet(); }
        else if (mode === 'hex') buildHex();
        else if (mode === 'bokeh') { if (!bokeh.length || grown) buildBokeh(); }
        else if (mode === 'contour') buildContour();
        netW = W;
        if (still) draw(8, 0); else wake();
    }
    function draw(t, dt) {
        // Fenster ohne Größe (z. B. ausgeblendetes Vorschau-iframe): nichts zeichnen – drawImage mit 0 × 0 wirft sonst je Bild einen Fehler
        if (W < 1 || H < 1 || (hexGrid && !hexGrid.width)) return;
        ctx.clearRect(0, 0, W, H);
        if (canvasMode) {
            if (mode === 'iso') drawIso(t);
            else if (mode === 'squares') drawSquares(t, 0);
            else if (mode === 'diamonds') drawSquares(t, Math.PI / 4);
            else if (mode === 'net') drawNet(dt);
            else if (mode === 'bokeh') drawBokeh(t, dt);
            else if (mode === 'contour') drawContour(t);
            else if (mode === 'aurora') drawAurora(t);
            else drawHex(t, dt);
        }
        drawMouse();
    }

    var t0 = performance.now(), last = t0, raf = 0, idle = 0;
    function frame(now) {
        raf = 0;
        var gap = mode === 'contour' ? 48 : 32;   // max. ~30 fps (Höhenlinien ~20 fps)
        if (now - last >= gap) {
            var dt = Math.min(.1, (now - last) / 1000); last = now;
            // Maus sanft folgen, Leuchten blendet beim Verlassen aus
            if (mouseFx) {
                var k = Math.min(1, dt * 12);
                if (mouse.x > -9000) { mouse.sx = mouse.sx < -9000 ? mouse.x : mouse.sx + (mouse.x - mouse.sx) * k; mouse.sy = mouse.sy < -9000 ? mouse.y : mouse.sy + (mouse.y - mouse.sy) * k; }
                mouse.on = Math.max(0, Math.min(1, mouse.on + (mouse.x > -9000 && now - mouse.t < 1500 ? dt * 4 : -dt * 1.5)));
            }
            draw((now - t0) / 1000, dt);
            // Kreise/Punktraster: nur weiterzeichnen, solange etwas zu sehen ist
            idle = !canvasMode && mouse.on < .01 ? idle + 1 : 0;
        }
        if (!d.hidden && idle < 3) raf = requestAnimationFrame(frame);
        else if (idle >= 3) ctx.clearRect(0, 0, W, H);
    }
    function wake() { if (!raf && !still && !d.hidden) { idle = 0; last = performance.now(); raf = requestAnimationFrame(frame); } }

    function start() {
        d.body.insertBefore(cv, d.body.firstChild);
        colors(); resize();
        addEventListener('resize', function () { clearTimeout(start._r); start._r = setTimeout(resize, 120); });
        // Hell/Dunkel gewechselt → Farben neu, vorgezeichnete Teile neu (andere Klassenwechsel ignorieren)
        var wasDark = root.classList.contains('dark');
        new MutationObserver(function () {
            var dk = root.classList.contains('dark');
            if (dk === wasDark) return;
            wasDark = dk; colors();
            if (mode === 'hex') buildHex();
            if (still) draw(8, 0); else wake();
        }).observe(root, { attributes: true, attributeFilter: ['class'] });
        if (still) return;
        if (mode === 'net' || mouseFx) {
            addEventListener('mousemove', function (e) { mouse.x = e.clientX; mouse.y = e.clientY; mouse.t = performance.now(); if (mouseFx) wake(); }, { passive: true });
            d.addEventListener('mouseleave', function () { mouse.x = mouse.y = -9999; });
        }
        d.addEventListener('visibilitychange', function () { if (!d.hidden && canvasMode) wake(); });
        if (canvasMode) wake();
    }
    if (d.body) start(); else d.addEventListener('DOMContentLoaded', start);
})();
