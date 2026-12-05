/* =====================================================================
   SimplePage – Kamera aus Punkten (Hintergrund)
   Vorlage: Referenzen/ – Punktwolken-Objekt mit HUD-Ringen (Screenshot)
   und Raster-Punktfeld mit Fadenkreuz (image.png).

   - Eine spiegellose Systemkamera wird aus ~6000 Oberflächenpunkten
     erzeugt (Gehäuse, Griff, Sucher, Objektiv mit Ringen, Räder, Auslöser)
   - dreht sich langsam, neigt sich zur Maus, Punkte weichen dem Zeiger aus
   - beim ersten Aufruf fliegen die Punkte zusammen, Staub driftet nach unten
   - eine Scan-Ebene färbt Punkte kurz in der Akzentfarbe
   - Leistung: nur ein kleines Canvas um die Kamera, max. 40 fps, pausiert im
     Hintergrund-Tab; "Bewegung reduzieren" / Vorschau → ein ruhiges Standbild
   ===================================================================== */
(function () {
    'use strict';
    var d = document, root = d.documentElement;
    if (!d.body || !d.body.classList.contains('sp') || !window.HTMLCanvasElement) return;
    // Beschriftung im HUD: Name und Initialen der Website (body data-site-label / data-site-initials, inc/layout.php)
    var LBL = (d.body.getAttribute('data-site-label') || 'SIMPLEPAGE').replace(/[<>&]/g, '');
    var INIT = (d.body.getAttribute('data-site-initials') || 'SP').replace(/[<>&]/g, '');
    // eigene 3D-Modelle (Verwaltung → 3D-Modelle): { schlüssel: { kind: object, name, credit, src } }
    var SP_MODELS = window.SP_MODELS || {};
    var esc = function (s) { return String(s == null ? '' : s).replace(/[<>&"]/g, ''); };

    var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    // Pagebuilder-Vorschau: bewegt sich nur, wenn dort „Animation“ eingeschaltet ist (spart sonst Rechenleistung)
    var still = reduce || (root.classList.contains('pb-preview') && !root.classList.contains('pb-preview-anim'));
    var calm = root.classList.contains('sp-calm');

    /* ------------------------------------------------------------------ Aufbau */
    var wrap = d.createElement('div');
    wrap.className = 'sp-bg';
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML =
        '<canvas class="sp-halftone"></canvas>' +
        '<i class="sp-cross-h"></i><i class="sp-cross-v"></i>' +
        '<span class="sp-cross-mark"></span>' +
        '<span class="sp-coord"></span>' +
        '<canvas class="sp-camera"></canvas>';
    d.body.insertBefore(wrap, d.body.firstChild);
    root.classList.add('sp-cam-on');
    var cv = wrap.querySelector('.sp-camera'), ctx = cv.getContext('2d');
    var ht = wrap.querySelector('.sp-halftone'), hctx = ht.getContext('2d');

    /* ------------------------------------------------------------------ Kamera-Geometrie (Einheiten ≈ cm) */
    var P = [];          // Zielpunkte [x,y,z, Typ]  Typ: 0 Gehäuse, 1 Objektiv, 2 Glas/Akzent
    var rnd = Math.random;
    function add(x, y, z, t) { P.push(x, y, z, t || 0); }

    // Quader-Oberfläche (zentriert), Punkte nach Fläche verteilt; Kanten leicht verdichtet
    function box(cx, cy, cz, w, h, dp, n, t, skipFront) {
        var faces = [
            [w * h, function (u, v) { return [cx + (u - .5) * w, cy + (v - .5) * h, cz + dp / 2]; }, 'front'],
            [w * h, function (u, v) { return [cx + (u - .5) * w, cy + (v - .5) * h, cz - dp / 2]; }],
            [w * dp, function (u, v) { return [cx + (u - .5) * w, cy + h / 2, cz + (v - .5) * dp]; }],
            [w * dp, function (u, v) { return [cx + (u - .5) * w, cy - h / 2, cz + (v - .5) * dp]; }],
            [h * dp, function (u, v) { return [cx + w / 2, cy + (u - .5) * h, cz + (v - .5) * dp]; }],
            [h * dp, function (u, v) { return [cx - w / 2, cy + (u - .5) * h, cz + (v - .5) * dp]; }],
        ];
        var total = 0;
        faces.forEach(function (f) { total += f[0]; });
        faces.forEach(function (f) {
            if (skipFront && f[2] === 'front') return;
            var k = Math.round(n * f[0] / total);
            for (var i = 0; i < k; i++) {
                var u = rnd(), v = rnd();
                if (rnd() < .28) { if (rnd() < .5) u = rnd() < .5 ? 0 : 1; else v = rnd() < .5 ? 0 : 1; }   // Kanten
                var p = f[1](u, v);
                add(p[0], p[1], p[2], t);
            }
        });
    }
    // Zylinder entlang z (Mantel + optional Deckel), Ringe = dichtere Kreise
    function cyl(cx, cy, z0, z1, r, n, t, cap) {
        for (var i = 0; i < n; i++) {
            var a = rnd() * Math.PI * 2, z = z0 + rnd() * (z1 - z0);
            add(cx + Math.cos(a) * r, cy + Math.sin(a) * r, z, t);
        }
        if (cap) for (var j = 0; j < n * .5; j++) {
            var b = rnd() * Math.PI * 2, rr = r * Math.sqrt(rnd());
            add(cx + Math.cos(b) * rr, cy + Math.sin(b) * rr, z1, t);
        }
    }
    function ring(cx, cy, z, r, n, t) {
        for (var i = 0; i < n; i++) { var a = (i / n) * Math.PI * 2; add(cx + Math.cos(a) * r, cy + Math.sin(a) * r, z, t); }
    }
    // Zylinder senkrecht (Räder oben)
    function dial(cx, cy, cz, r, hgt, n) {
        for (var i = 0; i < n; i++) {
            var a = rnd() * Math.PI * 2, top = rnd() < .45;
            var rr = top ? r * Math.sqrt(rnd()) : r;
            add(cx + Math.cos(a) * rr, cy + (top ? hgt : rnd() * hgt), cz + Math.sin(a) * rr, 0);
        }
    }

    function buildCamera(scale) {
        P = [];
        var s = scale;
        // Gehäuse
        box(0, 0, 0, 13, 7.6, 4.2, 1900 * s, 0, true);
        // Vorderseite ohne Bajonett-Öffnung
        for (var i = 0; i < 520 * s; i++) {
            var x = (rnd() - .5) * 13, y = (rnd() - .5) * 7.6;
            if ((x + .6) * (x + .6) + (y + .3) * (y + .3) < 3.6 * 3.6) continue;
            add(x, y, 2.1, 0);
        }
        // Griff rechts (aus Sicht des Betrachters links vorn)
        box(-5.1, -.4, 2.7, 2.8, 6.6, 1.6, 420 * s, 0);
        // Sucherbuckel + Blitzschuh
        box(-.6, 4.85, -.3, 4.8, 2.1, 3.4, 420 * s, 0);
        box(-.6, 6.0, -.3, 2.2, .3, 1.8, 60 * s, 0);
        // Okular hinten
        box(-.6, 4.6, -2.4, 2.4, 1.4, .9, 90 * s, 0);
        // Räder & Auslöser
        dial(3.6, 3.8, .2, 1.05, .8, 170 * s);
        dial(-4.2, 3.8, .4, .95, .7, 140 * s);
        dial(-4.9, 3.8, 2.6, .45, .5, 60 * s);
        // Display hinten (leicht abgesetzt)
        box(.6, -.3, -2.25, 9.4, 5.6, .2, 260 * s, 0);
        // Objektiv: Bajonett, Tubus, Fokus-/Zoomring, Frontlinse
        var lx = -.6, ly = -.3;
        cyl(lx, ly, 2.1, 2.7, 3.55, 260 * s, 1);
        cyl(lx, ly, 2.7, 8.6, 3.25, 900 * s, 1);
        for (var z = 3.2; z < 5.6; z += .32) ring(lx, ly, z, 3.36, 90, 1);   // Riffelung Zoomring
        for (var z2 = 6.4; z2 < 7.8; z2 += .28) ring(lx, ly, z2, 3.33, 80, 1); // Fokusring
        cyl(lx, ly, 8.6, 9.0, 3.45, 160 * s, 1);
        // Frontglas: konzentrische Ringe + Spiegelung (Akzent)
        for (var r = .4, ri = 0; r < 3.2; r += .42, ri++) ring(lx, ly, 8.75 - r * .06, r, Math.round(26 + r * 22), ri % 3 === 1 ? 2 : 1);
        for (var g = 0; g < 160 * s; g++) {
            var a = rnd() * Math.PI * 2, rr = 3.1 * Math.sqrt(rnd());
            add(lx + Math.cos(a) * rr, ly + Math.sin(a) * rr, 8.5 - rr * .08, rnd() < .12 ? 2 : 1);
        }
        // Mittelpunkt: Kamera um ihr Zentrum (inkl. Objektiv) drehen
        for (var k = 0; k < P.length; k += 4) P[k + 2] -= 3.2;
    }

    /* ---------- Weitere Motive (wählbar in Verwaltung → Design bzw. je Seite im Pagebuilder) ---------- */
    var PROP = [];   // drehende Propellerblätter: je Punkt [Mitte x, Mitte z, Radius, Startwinkel]
    function addProp(cx, y, cz, r, a0) { P.push(cx + Math.cos(a0) * r, y, cz + Math.sin(a0) * r, 3); PROP[P.length / 4 - 1] = [cx, cz, r, a0]; }
    // waagrechter Ring (x-z-Ebene)
    function hring(cx, cy, cz, r, n, t) {
        for (var i = 0; i < n; i++) { var a = (i / n) * Math.PI * 2; add(cx + Math.cos(a) * r, cy, cz + Math.sin(a) * r, t); }
    }
    // Strebe von A nach B mit etwas Dicke
    function strut(a, b, th, n, t) {
        for (var i = 0; i < n; i++) {
            var u = rnd();
            add(a[0] + (b[0] - a[0]) * u + (rnd() - .5) * th, a[1] + (b[1] - a[1]) * u + (rnd() - .5) * th * .6, a[2] + (b[2] - a[2]) * u + (rnd() - .5) * th, t);
        }
    }

    // Drohne (Quadrocopter im Stil einer DJI Mini): Rumpf, 4 Arme, Motoren, drehende Propeller, Gimbal-Kamera vorn
    function buildDrone(s) {
        P = []; PROP = [];
        box(0, 0, 0, 5.4, 2.6, 11, 1300 * s, 0);               // Rumpf
        box(0, 1.65, -.8, 4.2, .9, 7, 380 * s, 0);              // Rückenpartie
        box(0, -.2, -6.4, 3.6, 1.8, 1.8, 160 * s, 0);           // Akku hinten
        box(0, -.9, 6.3, 2.4, 2.2, 1.7, 220 * s, 0);            // Gimbal
        cyl(0, -.9, 7.15, 7.9, .85, 120 * s, 1);                // Objektiv
        for (var r = .2, ri = 0; r < .8; r += .2, ri++) ring(0, -.9, 7.95, r, 18 + ri * 8, ri % 2 ? 2 : 1);
        var arms = [[1, 1], [-1, 1], [1, -1], [-1, -1]];
        arms.forEach(function (sg) {
            var from = [sg[0] * 2.5, .2, sg[1] * 3.6], to = [sg[0] * 9.2, .5, sg[1] * 7.4];
            strut(from, to, .9, 360 * s, 0);                     // Arm
            dial(to[0], .1, to[2], 1.05, 1.3, 130 * s);          // Motor
            hring(to[0], 1.75, to[2], 5.3, 90, 1);               // Kreis, den die Propeller beschreiben
            hring(to[0], 1.75, to[2], 5.0, 60, 1);
            for (var bl = 0; bl < 2; bl++) {                     // zwei Blätter je Propeller (drehen sich)
                var base = bl * Math.PI + (sg[0] + sg[1]) * .4;
                for (var q = 0; q < 70 * s; q++) {
                    var rr = .6 + rnd() * 4.5;
                    addProp(to[0], 1.75 + (rnd() - .5) * .15, to[2], rr, base + (rnd() - .5) * (.22 - rr * .02));
                }
            }
            strut([to[0], -.4, to[2]], [to[0] * .96, -2.4, to[2] * .96], .35, 50 * s, 0);   // Landebein
        });
    }

    // Objektiv (Teleobjektiv, z. B. 150–500 mm): Bajonett, Tubus mit Zoom-/Fokusring, Stativschelle, Gegenlichtblende
    function buildLens(s) {
        P = []; PROP = [];
        cyl(0, 0, 0, 1.2, 3.5, 260 * s, 0);                      // Bajonett
        for (var rb = 2.2; rb < 3.4; rb += .5) ring(0, 0, 0, rb, 50, 2);   // Kontakte/Hinterlinse
        cyl(0, 0, 1.2, 6, 4.1, 620 * s, 0);                      // hinterer Tubus
        for (var z = 6.4; z < 9.4; z += .26) ring(0, 0, z, 4.35, 90, 1);   // Fokusring (Riffelung)
        cyl(0, 0, 9.6, 12, 4.4, 300 * s, 0);
        cyl(0, 0, 12, 13.2, 4.75, 180 * s, 1);                   // Schalter-Ring
        for (var z2 = 13.6; z2 < 19.4; z2 += .26) ring(0, 0, z2, 4.95, 100, 1);   // Zoomring
        cyl(0, 0, 19.6, 22.6, 5.25, 520 * s, 0);                 // Front
        for (var r = .5, ri = 0; r < 4.9; r += .5, ri++) ring(0, 0, 22.3 - r * .1, r, Math.round(30 + r * 18), ri % 3 === 1 ? 2 : 1);   // Frontlinse
        cyl(0, 0, 22.6, 27.5, 5.8, 520 * s, 0);                  // Gegenlichtblende
        ring(0, 0, 27.5, 5.8, 120, 1);
        // Stativschelle mit Fuß
        for (var c = 0; c < 2; c++) ring(0, 0, 4.4 + c * .9, 4.45, 90, 1);
        box(0, -5.6, 4.85, 1.6, 2.6, 1.6, 120 * s, 0);
        box(0, -7.1, 4.85, 2.2, .6, 6.5, 160 * s, 0);
        for (var k = 0; k < P.length; k += 4) P[k + 2] -= 13.5;   // um die Mitte drehen
    }

    /* Punktwolke aus einem eigenen 3D-Modell (uploads/models/<schlüssel>.js, erzeugt aus einer GLB-Datei):
       p = Int16 x/y/z in ±1000, t = Typ je Punkt (1 Raster, 2 Akzent, alles andere wird als Fläche gezeichnet),
       o = Int8 Flächenrichtung je Punkt → abgewandte Seite wird beim Zeichnen ausgeblendet (wirkt massiv statt durchsichtig).
       Weitere Felder der Datei (z. B. w, k, m) werden nicht ausgewertet – das Modell steht als ruhendes Objekt. */
    var NRM = [];
    function buildFromPoints(data, s) {
        P = []; PROP = []; NRM = [];
        var nr = data.o ? atob(data.o) : null, sb = function (ch) { return ch > 127 ? ch - 256 : ch; };
        var raw = atob(data.p), tr = atob(data.t), pv = new Int16Array(raw.length / 2), k = 8 / 1000;
        for (var b = 0; b < pv.length; b++) { var lo = raw.charCodeAt(b * 2), hi = raw.charCodeAt(b * 2 + 1); pv[b] = (hi << 8 | lo) << 16 >> 16; }
        var keep = Math.min(1, s / 1.35);
        for (var i = 0; i < data.n; i++) {
            if (rnd() > keep) continue;
            var t = tr.charCodeAt(i);
            add(pv[i * 3] * k, pv[i * 3 + 1] * k, pv[i * 3 + 2] * k, t === 1 || t === 2 ? t : 0);
            if (nr) NRM[P.length / 4 - 1] = [sb(nr.charCodeAt(i * 3)) / 127, sb(nr.charCodeAt(i * 3 + 1)) / 127, sb(nr.charCodeAt(i * 3 + 2)) / 127];
        }
    }


    /* ---------- Länder (Daten: assets/js/shapes.js) und eigene Form aus einem Bild ----------
       Flach in der x-y-Ebene (±10 Einheiten), mit etwas Tiefe, damit beim Schwenken ein 3D-Eindruck entsteht. */
    var HOME = null;     // optional [Längengrad, Breitengrad]: Markierung, wenn der Ort im Land liegt
    var U = 10 / 1000;   // Daten liegen in ±1000

    function inPoly(rings, x, y) {   // gerade-ungerade-Regel über alle Ringe
        var inside = false;
        for (var r = 0; r < rings.length; r++) {
            var p = rings[r], n = p.length;
            for (var i = 0, j = n - 2; i < n; j = i, i += 2) {
                var xi = p[i], yi = p[i + 1], xj = p[j], yj = p[j + 1];
                if ((yi > y) !== (yj > y) && x < (xj - xi) * (y - yi) / (yj - yi) + xi) inside = !inside;
            }
        }
        return inside;
    }
    // Punkte gleichmäßig entlang geschlossener Linien verteilen; cb(x, y)
    function alongLines(lines, n, cb) {
        var segs = [], total = 0;
        lines.forEach(function (l) {
            var m = l.length / 2;
            for (var i = 0; i < m; i++) {
                var j = (i + 1) % m, x0 = l[i * 2], y0 = l[i * 2 + 1], x1 = l[j * 2], y1 = l[j * 2 + 1];
                var len = Math.hypot(x1 - x0, y1 - y0);
                segs.push([x0, y0, x1, y1, len]); total += len;
            }
        });
        segs.forEach(function (sg) {
            var k = Math.max(1, Math.round(n * sg[4] / total));
            for (var q = 0; q < k; q++) { var u = rnd(); cb(sg[0] + (sg[2] - sg[0]) * u, sg[1] + (sg[3] - sg[1]) * u); }
        });
    }
    function shell(x, y, depth, t) {   // Kontur mit Vorder-/Rückseite und Wand dazwischen
        var r = rnd(), z = r < .4 ? depth : r < .7 ? -depth : (rnd() - .5) * 2 * depth;
        add(x + (rnd() - .5) * .06, y + (rnd() - .5) * .06, z, t);
    }
    function beacon(x, y) {   // Markierung: senkrechter Stab + Ring in Akzentfarbe
        for (var i = 0; i < 70; i++) add(x, y, .5 + rnd() * 2.8, 2);
        ring(x, y, .5, .55, 40, 2);
        ring(x, y, .5, 1.05, 56, 1);
    }

    function buildShape(s) {
        P = []; PROP = [];
        var lines = SHAPE.p.map(function (l) { return l.map(function (v) { return v * U; }); });
        // Land: Kontur + gerasterte Fläche (wie das Halbton-Punktfeld) + optionale Markierung (HOME)
        alongLines(lines, 2300 * s, function (x, y) { shell(x, y, .45, 0); });
        var step = .36 / Math.sqrt(s);
        for (var y = -10; y <= 10; y += step) {
            for (var x = -10 + ((Math.round(y / step) & 1) ? step / 2 : 0); x <= 10; x += step) {
                if (inPoly(lines, x, y)) add(x, y, .45, 1);
            }
        }
        if (SHAPE.g && HOME) {
            var hx = (HOME[0] * SHAPE.g[2] - SHAPE.g[0]) / SHAPE.g[3] * 2000 * U, hy = (HOME[1] - SHAPE.g[1]) / SHAPE.g[3] * 2000 * U;
            if (inPoly(lines, hx, hy)) beacon(hx, hy);
        }
    }

    // Eigene Form aus einem Bild (Maske wird vor dem Start aus dem Bild gelesen, siehe unten)
    var MASK = null;
    /* Farbige Bildpunkte (Typ 20): Farbe je Punkt als Index in eine feste Palette (8 Stufen je Kanal = 512 Farben) →
       beim Zeichnen nach Farbe gruppiert, damit nur wenige Farbwechsel nötig sind. PCOL = Farbindex je Punkt (beim Aufbau). */
    var IMGPAL = [], PCOL = [], pcol = null, cbuckets = [], PAL_S = 255 / 7, IMG_UNIT = 0;
   // IMG_UNIT: Rasterabstand der Farbpunkte (Welt-Einheiten) → Punktgröße folgt dem Abstand
    for (var pr = 0; pr < 8; pr++) for (var pg = 0; pg < 8; pg++) for (var pb = 0; pb < 8; pb++) { IMGPAL.push([Math.round(pr * PAL_S), Math.round(pg * PAL_S), Math.round(pb * PAL_S)]); cbuckets.push([]); }
    // „Normales Bild“ (ohne Punkte): das freigestellte Bild selbst wird gezeichnet (IMG_CUT), Punkte nur fürs Intro
    var PLAIN_IMG = false, IMG_CUT = null, IMG_RECT = null, IMG_TEX = null, IMG_SIL = null;   // IMG_TEX: fertige Punkt-Textur des Punktbilds; IMG_SIL: deckende Unterlage (Umriss)
    // Farbe → Palette mit schwachem Streuraster (dz 0…1, auf ±30 % gedämpft): Verläufe zerfallen nicht in Stufen, Flächen bleiben ruhig
    function palIndex(r, g, b, dz) { var o = .5 + (dz - .5) * .3, q = function (v) { return Math.max(0, Math.min(7, Math.floor(v / PAL_S + o))); }; return q(r) * 64 + q(g) * 8 + q(b); }
    // Darstellung des eigenen Bildes: shape = Silhouette (dunkle Form), photo = Punktbild (jeder Punkt trägt die Helligkeit des Fotos)
    var IMG_MODE = ({ photo: 1, plain: 1 })[d.body.getAttribute('data-bg-image-mode')] ? d.body.getAttribute('data-bg-image-mode') : 'shape';
    PLAIN_IMG = IMG_MODE === 'plain';
    // Größe des eigenen Bildes (data-bg-img-size, Faktor 0,3–2); die Gesamtgröße (data-bg-size) skaliert zusätzlich.
    // Wirkt auf Punkte und Textur/normales Bild (IMG_RECT).
    var IMG_K = Math.max(.3, Math.min(2, parseFloat(d.body.getAttribute('data-bg-img-size')) || 1));
    // Farben des Bildes aus (Schalter je Seite bzw. Design): Punkte in der Punktfarbe der Animation, nur Helligkeitsstufen
    // (Punktbild Typ 15–19, Silhouette Typ 1) – ruhiger und näher an den übrigen Motiven. Beim normalen Bild ohne Wirkung.
    var IMG_COLOR = PLAIN_IMG || d.body.getAttribute('data-bg-image-color') !== '0';
    // Detailgrad (je Seite, 50–300 %): unter 200 % Punktwolke (alle Animationen und Intros), ab 200 % feines Punktbild als
    // Standbild (keine Animation). 1 = 100 %
    var DETAIL = Math.max(.5, Math.min(3, (parseInt(d.body.getAttribute('data-bg-detail'), 10) || 200) / 100));
    var IMG_STILL = DETAIL >= 2;

    function buildImage(s) {
        P = []; PROP = []; PCOL = [];
        if (!MASK) return buildCamera(s);
        var C = MASK.rgb;   // Farbe je Rasterzelle (r, g, b)
        // farbiger Punkt: Typ 20, Farbe aus dem Bild (mit Streuraster auf die Palette)
        var addCol = function (x, y, z, cell) { add(x, y, z, 20); PCOL[P.length / 4 - 1] = palIndex(C[cell * 3], C[cell * 3 + 1], C[cell * 3 + 2], rnd()); };
        // weniger Leistung (Handy, schwaches Gerät, automatische Anpassung): nur jede 2./3. Rasterzeile und -spalte, Punkte entsprechend größer
        var stp = s >= 1.1 ? 1 : s >= .6 ? 2 : 3;
        if (MASK.lum) {   // Punktbild: dichtes Raster über das Motiv, jeder Punkt in der Farbe des Bildes, leicht versetzt wie ein Druckraster
            // farbig: regelmäßiges Raster ohne Ausdünnen (zufällige Lücken wirken als dunkle „Würmer“), Punkte überlappen leicht
            var lw = MASK.w, lh = MASK.h, L = MASK.lum, u2 = 20 * IMG_K / Math.max(lw, lh), kp = C ? 1 : Math.min(1, s / .9);
            IMG_UNIT = u2 * 1.06 * stp;
            IMG_RECT = [-lw / 2 * u2, lh / 2 * u2, lw / 2 * u2, -lh / 2 * u2];   // links, oben, rechts, unten (Welt-Einheiten) – für „Normales Bild“
            for (var py = 0; py < lh; py += stp) {
                for (var px = 0; px < lw; px += stp) {
                    var cell0 = py * lw + px, lv = L[cell0];
                    if (lv === 255 || rnd() > kp) continue;   // 255 = durchsichtig
                    var jx = !C && (py & 1) ? .5 : 0;   // Druckraster-Versatz nur beim einfarbigen Punktbild
                    // leichte Tiefe: helle bzw. dunkle Stellen treten etwas hervor → das Bild wirkt beim Schwenken plastisch
                    var X0 = (px + jx - lw / 2) * u2, Y0 = (lh / 2 - py) * u2, Z0 = (lv / 4 - .5) * (C ? .35 : .9);   // farbig: wenig Tiefe, sonst verwischen feine Linien beim Schwenken
                    if (C) addCol(X0, Y0, Z0, cell0); else add(X0, Y0, Z0, 15 + lv);
                }
            }
            return;
        }
        // Form: Umriss und Zeichenlinien in Punktfarbe, Flächen in den Farben des Bildes
        var w = MASK.w, hgt = MASK.h, m = MASK.m, det = MASK.det, unit = 20 * IMG_K / Math.max(w, hgt), keep = Math.min(1, s / 1.1);
        IMG_UNIT = unit * 1.15 * stp;   // Flächen im Schachbrett-Raster: etwas größere Punkte
        var at = function (x, y) { return x >= 0 && y >= 0 && x < w && y < hgt && m[y * w + x]; };
        for (var y = 0; y < hgt; y += stp) {
            for (var x = 0; x < w; x += stp) {
                var cell = y * w + x;
                if (!m[cell]) continue;
                var X = (x - w / 2) * unit, Y = (hgt / 2 - y) * unit;
                var edge = !at(x - 1, y) || !at(x + 1, y) || !at(x, y - 1) || !at(x, y + 1);
                if (edge) { for (var e = 0; e < 2; e++) if (rnd() < keep) shell(X, Y, .45, 0); }
                else if (det && det[cell]) { if (rnd() < keep) add(X + (rnd() - .5) * .04, Y + (rnd() - .5) * .04, .46, 0); }   // Zeichenlinie im Inneren
                else if (!((x + y) % 2) && rnd() < keep) { if (C) addCol(X, Y, .45, cell); else add(X, Y, .45, 1); }   // Farbfläche (Schachbrett-Raster: dicht, aber Linien bleiben lesbar)
            }
        }
    }
    /* Motiv vom Hintergrund trennen (auf einem größeren Arbeitsbild, damit Kanten und Schachbrett-Felder sauber erkannt werden).
       1. Echte Transparenz (Alpha) → entscheidet allein.
       2. Sonst Hintergrund vom Bildrand her bestimmen und per Flutfüllung vom Rand aus entfernen:
          · grauer/weißer/schwarzer Rand (auch ein ins Bild „eingebranntes“ Transparenz-Schachbrett, wie bei vielen Download-PNGs)
          · einfarbiger Rand (Studio-Hintergrund)
          Eingeschlossene Schachbrett-Inseln (z. B. zwischen Arm und Körper) werden ebenfalls entfernt.
       3. Unruhiger Rand (normales Foto) → ganzes Bild ist Motiv.
       Ergebnis: Uint8Array (1 = Motiv) oder null (kein Motiv erkennbar). */
    function bgMask(px, w, h) {
        var n = w * h, fg = new Uint8Array(n), i;
        var sat = function (q) { var r = px[q * 4], g = px[q * 4 + 1], b = px[q * 4 + 2]; return (Math.max(r, g, b) - Math.min(r, g, b)) / 255; };
        var lumOf = function (q) { return (px[q * 4] * .299 + px[q * 4 + 1] * .587 + px[q * 4 + 2] * .114) / 255; };
        var clear = 0;
        for (i = 0; i < n; i++) if (px[i * 4 + 3] < 128) clear++;
        function dropLight() {   // helle Krümel und losgelöster Nebel (siehe unten)
            var lab = new Int32Array(n).fill(-1), small = Math.max(40, n * .0015), comps = [], fgTot = 0, biggest = 0;
            for (var i1 = 0; i1 < n; i1++) {
                if (!fg[i1] || lab[i1] >= 0) continue;
                var cmp = [i1], kk = 0, light = 0; lab[i1] = i1;
                while (kk < cmp.length) {
                    var cc = cmp[kk++], ccx = cc % w;
                    if (sat(cc) < .12 && lumOf(cc) > .62) light++;
                    if (ccx > 0 && fg[cc - 1] && lab[cc - 1] < 0) { lab[cc - 1] = i1; cmp.push(cc - 1); }
                    if (ccx < w - 1 && fg[cc + 1] && lab[cc + 1] < 0) { lab[cc + 1] = i1; cmp.push(cc + 1); }
                    if (cc >= w && fg[cc - w] && lab[cc - w] < 0) { lab[cc - w] = i1; cmp.push(cc - w); }
                    if (cc < n - w && fg[cc + w] && lab[cc + w] < 0) { lab[cc + w] = i1; cmp.push(cc + w); }
                }
                comps.push([cmp, light]); fgTot += cmp.length; if (cmp.length > biggest) biggest = cmp.length;
            }
            comps.forEach(function (cp) {
                var len = cp[0].length, lf = cp[1] / len;
                if ((len <= small && lf > .6) || (len < biggest && len <= fgTot * .15 && lf > .8)) cp[0].forEach(function (o) { fg[o] = 0; });
            });
        }
        if (clear > n * .02) {   // echte Transparenz
            for (i = 0; i < n; i++) fg[i] = px[i * 4 + 3] >= 128 ? 1 : 0;
            dropLight();
            return cleanMask(fg, w, h);
        }
        // Randpixel (2 px breit)
        var border = [];
        for (var bx = 0; bx < w; bx++) for (var bb = 0; bb < 2; bb++) { border.push(bb * w + bx, (h - 1 - bb) * w + bx); }
        for (var by = 2; by < h - 2; by++) for (var bc = 0; bc < 2; bc++) { border.push(by * w + bc, by * w + (w - 1 - bc)); }
        var neutral = border.filter(function (q) { return sat(q) < .09; });
        var isBg, checker = null, bgL = null, chkInfo = null;
        if (neutral.length > border.length * .75) {
            // grauer Hintergrund: Helligkeitsbereich des Randes (ohne Ausreißer)
            var ls = neutral.map(lumOf).sort(function (a, b) { return a - b; });
            var lo = ls[Math.floor(ls.length * .03)] - .045, hi = ls[Math.floor(ls.length * .97)] + .045;
            bgL = ls[ls.length >> 1];   // typischer Hintergrundton (für Lücken im Motiv)
            isBg = function (q) { if (sat(q) >= .1) return false; var l = lumOf(q); return l >= lo && l <= hi; };
            // Schachbrett? → zwei deutliche Helligkeits-Gruppen am Rand
            var mid = (ls[Math.floor(ls.length * .1)] + ls[Math.floor(ls.length * .9)]) / 2;
            var dark = ls.filter(function (l) { return l < mid; }), light = ls.filter(function (l) { return l >= mid; });
            if (dark.length > ls.length * .2 && light.length > ls.length * .2) {
                var dm = dark[dark.length >> 1], lm = light[light.length >> 1];
                if (lm - dm > .06) checker = [dm, lm];
            }
        } else {
            // einfarbiger Rand? (mittlere Farbe, Streuung klein)
            var mr = 0, mg = 0, mb = 0;
            border.forEach(function (q) { mr += px[q * 4]; mg += px[q * 4 + 1]; mb += px[q * 4 + 2]; });
            mr /= border.length; mg /= border.length; mb /= border.length;
            var dist = function (q) { var dr = px[q * 4] - mr, dg = px[q * 4 + 1] - mg, db = px[q * 4 + 2] - mb; return Math.sqrt(dr * dr + dg * dg + db * db) / 255; };
            var near = border.filter(function (q) { return dist(q) < .12; }).length;
            if (near < border.length * .8) return null;   // normales Foto ohne einheitlichen Hintergrund → ganzes Bild
            isBg = function (q) { return dist(q) < .14; };
        }
        var bg = new Uint8Array(n), stack = [];
        if (checker) {
            /* Schachbrett („eingebrannte“ Transparenz): Hintergrund ist, was zum MUSTER passt – eine Feldbreite daneben der andere
               Grauton (in mind. 2 Richtungen), diagonal derselbe. Reine Helligkeit reicht nicht: ein rein weißes Kleid hat genau den
               Ton der hellen Felder, aber nie das Muster. Gilt überall im Bild (auch eingeschlossene Reste zwischen Arm und Körper). */
            var tone = function (q) { if (sat(q) >= .1) return -1; var l = lumOf(q); return Math.abs(l - checker[0]) < .035 ? 0 : Math.abs(l - checker[1]) < .035 ? 1 : -1; };
            // Feldgröße: Länge der gleichfarbigen Abschnitte am oberen und linken Rand (Median); beim Verkleinern schwankt sie um 1 px
            var runs = [], run = 0, prev = -2;
            for (var rx = 0; rx < w; rx++) { var tr = tone(rx); if (tr === prev) run++; else { if (prev >= 0 && run > 1) runs.push(run); run = 1; prev = tr; } }
            prev = -2; run = 0;
            for (var ry = 0; ry < h; ry++) { var tc = tone(ry * w); if (tc === prev) run++; else { if (prev >= 0 && run > 1) runs.push(run); run = 1; prev = tc; } }
            runs.sort(function (a, b) { return a - b; });
            var sq = runs.length >= 4 ? runs[runs.length >> 1] : 0;
            if (sq < 2 || sq >= Math.min(w, h) / 6) return null;   // kein messbares Schachbrett → lieber das ganze Bild
            var tn = new Int8Array(n);
            for (i = 0; i < n; i++) tn[i] = tone(i);
            // genaue Lage des Musters (für das Herausrechnen hinter halb durchsichtigen Stellen, siehe unblendChecker):
            // jede Feldgrenze einzeln bestimmen – über alle Zeilen bzw. Spalten gesammelt bilden senkrechte bzw. waagerechte
            // Grenzen deutliche Häufungen. Funktioniert auch, wenn die Felder (durch Verkleinern der Vorlage) unterschiedlich breit sind.
            var gridLines = function (len, other, at) {
                var hist = new Float32Array(len * 2 + 2), rowsUsed = 0;
                for (var o = 0; o < other; o++) {
                    var lastT = -1, lastP = -1, any = false;
                    for (var p = 0; p < len; p++) {
                        var tt = at(p, o);
                        if (tt < 0) continue;
                        if (lastT >= 0 && tt !== lastT && p - lastP <= 3) { hist[Math.round(lastP + p + 1)]++; any = true; }   // Grenze bei (lastP+p+1)/2, halbe Pixel
                        lastT = tt; lastP = p;
                    }
                    if (any) rowsUsed++;
                }
                if (rowsUsed < 4) return null;
                // Gitter Schritt für Schritt: von der stärksten Grenze aus je eine Feldbreite weiter; dort die stärkste Häufung in der
                // Nähe nehmen (Feldbreiten schwanken leicht), sonst die erwartete Lage. Zufällige Übergänge im Motiv liegen fast nie
                // genau dort und werden so übergangen (eine falsche Linie würde hell/dunkel für alles dahinter vertauschen).
                var thr = Math.max(3, rowsUsed * .05);
                var peakNear = function (pos, rad) {   // Schwerpunkt der stärksten Häufung im Fenster pos ± rad (Pixel) oder null
                    var b0 = Math.max(1, Math.floor((pos - rad) * 2)), b1 = Math.min(hist.length - 2, Math.ceil((pos + rad) * 2)), best = -1, bv = 0;
                    for (var bb = b0; bb <= b1; bb++) { var s3 = hist[bb - 1] + hist[bb] + hist[bb + 1]; if (s3 > bv) { bv = s3; best = bb; } }
                    if (best < 0 || bv < Math.max(2, thr * .35)) return null;   // nahe der erwarteten Lage genügt eine schwächere Häufung
                    return ((best - 1) * hist[best - 1] + best * hist[best] + (best + 1) * hist[best + 1]) / bv / 2;
                };
                var anchorB = 1, anchorV = 0;
                for (var ab = 1; ab < hist.length - 1; ab++) { var sv = hist[ab - 1] + hist[ab] + hist[ab + 1]; if (sv > anchorV) { anchorV = sv; anchorB = ab; } }
                if (anchorV < thr) return null;
                var anchor = peakNear(anchorB / 2, 1);
                if (anchor === null) return null;
                var step = sq, full = [anchor];
                for (var dir = -1; dir <= 1; dir += 2) {   // erst nach links/oben, dann nach rechts/unten
                    var cur = anchor, st = step;
                    while (dir < 0 ? cur - st > -st : cur + st < len + st) {
                        var exp = cur + dir * st, f2 = peakNear(exp, st * .3);
                        var nxt = f2 === null ? exp : f2;
                        if (f2 !== null) st = st * .7 + Math.abs(nxt - cur) * .3;   // Feldbreite sanft nachführen
                        if (dir < 0) full.unshift(nxt); else full.push(nxt);
                        cur = nxt;
                    }
                }
                return full;
            };
            var GX = gridLines(w, h, function (p, o) { return tn[o * w + p]; }), GY = gridLines(h, w, function (p, o) { return tn[p * w + o]; });
            // Zuordnung hell/dunkel und Feldtöne: weiter unten, sobald feststeht, welche Pixel sicher Schachbrett sind (chkParity)
            var chkParity = function () {
                if (!GX || !GY) return;
                var cellIdx = function (G, v) { var lo3 = 0, hi3 = G.length - 1; if (v < G[0]) return -1; while (lo3 < hi3) { var mid3 = (lo3 + hi3 + 1) >> 1; if (G[mid3] <= v) lo3 = mid3; else hi3 = mid3 - 1; } return lo3; };
                // hell/dunkel je Feld: Vorlagen sind oft nicht durchgehend (Muster springt um ein Feld) → Zuordnung je Gegend.
                // Stimmen je Feld sammeln (sicher erkannte Schachbrett-Pixel), dann je Feld aus der Umgebung entscheiden
                var NX = GX.length - 1, NY = GY.length - 1, vote = new Int32Array(NX * NY), sB = [[0, 0, 0, 0], [0, 0, 0, 0]];
                for (var py2 = 0; py2 < h; py2 += 2) for (var px2 = 0; px2 < w; px2 += 2) {
                    var q5 = py2 * w + px2, t5 = tn[q5];
                    if (t5 < 0 || bg[q5] !== 1) continue;   // nur sicher erkanntes Schachbrett (nicht z. B. ein weißes Kleid im Feldton)
                    var ci = cellIdx(GX, px2 + .5), cj = cellIdx(GY, py2 + .5);
                    if (ci < 0 || cj < 0 || ci >= NX || cj >= NY) continue;
                    vote[cj * NX + ci] += (((ci + cj) & 1) === t5) ? 1 : -1;
                    sB[t5][0] += px[q5 * 4]; sB[t5][1] += px[q5 * 4 + 1]; sB[t5][2] += px[q5 * 4 + 2]; sB[t5][3]++;
                }
                // Sprünge im Muster verlaufen über ganze Feldreihen bzw. -spalten → je Reihe und je Spalte ein Versatz (0/1),
                // abwechselnd an alle sicheren Felder angepasst. Jede Reihe/Spalte hat am Bildrand genug sauberen Hintergrund.
                var rowP = new Int8Array(NY), colP = new Int8Array(NX);
                for (var itr = 0; itr < 4; itr++) {
                    for (var rj = 0; rj < NY; rj++) { var sr = 0; for (var ri = 0; ri < NX; ri++) sr += vote[rj * NX + ri] * (colP[ri] ? -1 : 1); rowP[rj] = sr >= 0 ? 0 : 1; }
                    for (var ci3 = 0; ci3 < NX; ci3++) { var sc3 = 0; for (var cj3 = 0; cj3 < NY; cj3++) sc3 += vote[cj3 * NX + ci3] * (rowP[cj3] ? -1 : 1); colP[ci3] = sc3 >= 0 ? 0 : 1; }
                }
                var PG = new Int8Array(NX * NY), agree = 0, tot2 = 0;
                for (var cj2 = 0; cj2 < NY; cj2++) for (var ci2 = 0; ci2 < NX; ci2++) {
                    var pg = rowP[cj2] ^ colP[ci2], own = vote[cj2 * NX + ci2];
                    PG[cj2 * NX + ci2] = pg;
                    if (own) { tot2 += Math.abs(own); if ((own > 0) === (pg === 0)) agree += Math.abs(own); }
                }
                var par = 0, fit = agree / Math.max(1, tot2);
                if (fit > .9 && sB[0][3] && sB[1][3]) {
                    chkInfo = { GX: GX, GY: GY, par: par, PG: PG, NX: NX, fit: fit,
                        B: [[sB[0][0] / sB[0][3], sB[0][1] / sB[0][3], sB[0][2] / sB[0][3]], [sB[1][0] / sB[1][3], sB[1][1] / sB[1][3], sB[1][2] / sB[1][3]]] };
                } else chkInfo = { fail: fit };
            };
            var T = function (x, y) { return x >= 0 && y >= 0 && x < w && y < h ? tn[y * w + x] : -1; };
            // streng: 3 von 4 Richtungen gegensätzlich und 2 Diagonalen gleich – echte Schachbrett-Pixel erfüllen das (fast) immer,
            // zufällige Treffer in einem weißen Kleid mit grauen Schatten kaum noch (am Bildrand zählt eine fehlende Richtung mit)
            var isCheck = function (x, y, t0, s) {
                var o = 1 - t0, need = (x - s < 0 || x + s >= w ? 1 : 0) + (y - s < 0 || y + s >= h ? 1 : 0);
                var opp = (T(x + s, y) === o) + (T(x - s, y) === o) + (T(x, y + s) === o) + (T(x, y - s) === o);
                if (opp < 3 - need) return false;
                return (T(x + s, y + s) === t0) + (T(x - s, y - s) === t0) + (T(x + s, y - s) === t0) + (T(x - s, y + s) === t0) >= 2 - need;
            };
            for (var yy = 0; yy < h; yy++) for (var xx = 0; xx < w; xx++) {
                var t0 = tn[yy * w + xx];
                if (t0 >= 0 && (isCheck(xx, yy, t0, sq) || isCheck(xx, yy, t0, sq + 1) || isCheck(xx, yy, t0, sq - 1))) bg[yy * w + xx] = 1;
            }
            // vereinzelte Treffer (kleiner als zwei Felder) verwerfen, bevor von ihnen aus etwas wächst – echtes Schachbrett bildet
            // zusammenhängende Flächen über viele Felder (auch eingeschlossene Reste zwischen Arm und Körper sind größer)
            var labB = new Int32Array(n).fill(-1), minB = Math.max(30, sq * sq * 2);
            for (i = 0; i < n; i++) {
                if (bg[i] !== 1 || labB[i] >= 0) continue;
                var cb = [i], kb = 0; labB[i] = i;
                while (kb < cb.length) {   // Nachbarn bis 2 px Abstand: über die gemischte Fuge zwischen zwei Feldern hinweg
                    var pb = cb[kb++], xb = pb % w, yb = (pb - xb) / w;
                    for (var ob = -2; ob <= 2; ob++) for (var oa = -2; oa <= 2; oa++) {
                        var xn = xb + oa, yn = yb + ob;
                        if (xn < 0 || yn < 0 || xn >= w || yn >= h) continue;
                        var pn = yn * w + xn;
                        if (bg[pn] === 1 && labB[pn] < 0) { labB[pn] = i; cb.push(pn); }
                    }
                }
                if (cb.length < minB) cb.forEach(function (o) { bg[o] = 0; });
            }
            chkParity();   // jetzt ist sicher, welche Pixel Schachbrett sind
            // Schachbrett hinter halb durchsichtigen Stellen (feine Haarsträhnen, Schleier, Glut): die Feldtöne sind dort mit dem Motiv
            // gemischt, das Muster bleibt aber – eine Feldbreite daneben deutlich heller bzw. dunkler, diagonal gleich hell
            var Lm = new Float32Array(n), cg = checker[1] - checker[0];
            for (i = 0; i < n; i++) Lm[i] = lumOf(i);
            var Lx = function (x, y) { return x >= 0 && y >= 0 && x < w && y < h ? Lm[y * w + x] : NaN; };
            var Bg = function (x, y) { return x >= 0 && y >= 0 && x < w && y < h && bg[y * w + x] === 1; };
            // Pixel gehört zum (überlagerten) Schachbrett, wenn eine Feldbreite daneben – in mind. 2 Richtungen – bereits sicher
            // erkannte Schachbrett-Felder liegen, die deutlich heller bzw. dunkler sind (immer in dieselbe Richtung).
            // Mitten im Motiv (Kleid, Gesicht) liegen dort keine erkannten Felder → nie betroffen, egal wie das Muster aussieht.
            var relCheck = function (x, y, s) {
                var l0 = Lx(x, y), dir = 0, cnt = 0;
                [[s, 0], [-s, 0], [0, s], [0, -s]].forEach(function (o) {
                    if (!Bg(x + o[0], y + o[1])) return;
                    var dd = l0 - Lx(x + o[0], y + o[1]);
                    if (Math.abs(dd) >= cg * .3) { var sg = dd > 0 ? 1 : -1; if (!dir) dir = sg; if (sg === dir) cnt++; }
                });
                return cnt >= 2;
            };
            // in Runden: neu erkannte Felder dienen in der nächsten Runde als Nachbarn (Strähnen über mehreren Feldern)
            for (var round = 0; round < 4; round++) {
                var addL = [];
                for (var yr = 0; yr < h; yr++) for (var xr = 0; xr < w; xr++) {
                    var qr = yr * w + xr;
                    if (bg[qr] || sat(qr) >= .16 || Lm[qr] < checker[0] - .2) continue;
                    if (relCheck(xr, yr, sq) || relCheck(xr, yr, sq + 1)) addL.push(qr);
                }
                addL.forEach(function (o) { bg[o] = 2; });   // 2 = in dieser Runde gefunden (zählt erst ab der nächsten als sicher)
                for (i = 0; i < n; i++) if (bg[i] === 2) bg[i] = 1;
                if (addL.length < 20) break;
            }
            // Ränder der Felder (Pixel nahe einer Feldkante, deren Gegenstück schon in der Fuge liegt): Feldtöne neben Hintergrund
            // nachziehen, höchstens eine halbe Feldbreite – danach die Fugen (Mischtöne zwischen den beiden Feldtönen), 2 px
            var grow = function (ok, passes) {
                for (var pass = 0; pass < passes; pass++) {
                    var nxt = [];
                    for (var q3 = 0; q3 < n; q3++) {
                        if (bg[q3] || !ok(q3)) continue;
                        var x3 = q3 % w;
                        if ((x3 > 0 && bg[q3 - 1]) || (x3 < w - 1 && bg[q3 + 1]) || (q3 >= w && bg[q3 - w]) || (q3 < n - w && bg[q3 + w])) nxt.push(q3);
                    }
                    if (!nxt.length) break;
                    nxt.forEach(function (o) { bg[o] = 1; });
                }
            };
            // verzerrte/verwischte Schachbrett-Reste am Bildrand (gestreckte Felder, kein regelmäßiges Muster): vom Bildrand aus über
            // farblose helle Pixel, die das Muster-Raster nicht erfasst hat. Nur über noch nicht erkannte Pixel – also nie „über das
            // Schachbrett hinweg“ in ein weißes Kleid; an farbigen Motivteilen (Haar, Haut) stoppt es.
            var neutralLight = function (q) { return sat(q) < .08 && lumOf(q) >= checker[0] - .06; };
            border.forEach(function (q) { if (!bg[q] && neutralLight(q)) { bg[q] = 3; stack.push(q); } });
            while (stack.length) {
                var pz = stack.pop(), xz = pz % w;
                if (xz > 0 && !bg[pz - 1] && neutralLight(pz - 1)) { bg[pz - 1] = 3; stack.push(pz - 1); }
                if (xz < w - 1 && !bg[pz + 1] && neutralLight(pz + 1)) { bg[pz + 1] = 3; stack.push(pz + 1); }
                if (pz >= w && !bg[pz - w] && neutralLight(pz - w)) { bg[pz - w] = 3; stack.push(pz - w); }
                if (pz < n - w && !bg[pz + w] && neutralLight(pz + w)) { bg[pz + w] = 3; stack.push(pz + w); }
            }
            for (i = 0; i < n; i++) if (bg[i] === 3) bg[i] = 1;
            grow(function (q) { return tn[q] >= 0; }, Math.max(1, Math.ceil(sq / 2)));
            var lo2 = checker[0] + .035, hi2 = checker[1] - .035;
            grow(function (q) { if (sat(q) >= .1) return false; var l = lumOf(q); return l > lo2 && l < hi2; }, 2);
        } else {
            // einfarbiger bzw. grauer Hintergrund: Flutfüllung vom Rand aus
            border.forEach(function (q) { if (!bg[q] && isBg(q)) { bg[q] = 1; stack.push(q); } });
            while (stack.length) {
                var p = stack.pop(), x = p % w, y = (p - x) / w;
                if (x > 0 && !bg[p - 1] && isBg(p - 1)) { bg[p - 1] = 1; stack.push(p - 1); }
                if (x < w - 1 && !bg[p + 1] && isBg(p + 1)) { bg[p + 1] = 1; stack.push(p + 1); }
                if (y > 0 && !bg[p - w] && isBg(p - w)) { bg[p - w] = 1; stack.push(p - w); }
                if (y < h - 1 && !bg[p + w] && isBg(p + w)) { bg[p + w] = 1; stack.push(p + w); }
            }
            // eingeschlossene Hintergrund-Lücken (z. B. zwischen Haarsträhnen): flache Flächen im Hintergrundton – ein weißes Kleid
            // hat Schatten und Falten, eine Lücke im weißen Hintergrund ist dagegen völlig gleichmäßig.
            // Hintergrund-Töne aus dem schon erkannten Hintergrund (bis zu zwei, z. B. Weiß + Grau eines teilweisen Schachbretts)
            var bh = new Uint32Array(256), bcount = 0;
            for (i = 0; i < n; i += 2) if (bg[i]) { bh[Math.round(lumOf(i) * 255)]++; bcount++; }
            var pk1 = 0; for (var hb3 = 1; hb3 < 256; hb3++) if (bh[hb3] > bh[pk1]) pk1 = hb3;
            var pk2 = -1; for (var hb4 = 0; hb4 < 256; hb4++) if (Math.abs(hb4 - pk1) > 12 && bh[hb4] > bcount * .05 && (pk2 < 0 || bh[hb4] > bh[pk2])) pk2 = hb4;
            var nearTone = function (l) { var v = l * 255; return Math.abs(v - pk1) < 8 || (pk2 >= 0 && Math.abs(v - pk2) < 8); };
            var seen = new Uint8Array(n);
            for (i = 0; i < n; i++) {
                if (bg[i] || seen[i] || !isBg(i)) continue;
                var comp = [i], k = 0, s1 = 0, s2 = 0, nt = 0; seen[i] = 1;
                while (k < comp.length) {
                    var c = comp[k++], cx2 = c % w, l2 = lumOf(c);
                    s1 += l2; s2 += l2 * l2; if (nearTone(l2)) nt++;
                    if (cx2 > 0 && !seen[c - 1] && !bg[c - 1] && isBg(c - 1)) { seen[c - 1] = 1; comp.push(c - 1); }
                    if (cx2 < w - 1 && !seen[c + 1] && !bg[c + 1] && isBg(c + 1)) { seen[c + 1] = 1; comp.push(c + 1); }
                    if (c >= w && !seen[c - w] && !bg[c - w] && isBg(c - w)) { seen[c - w] = 1; comp.push(c - w); }
                    if (c < n - w && !seen[c + w] && !bg[c + w] && isBg(c + w)) { seen[c + w] = 1; comp.push(c + w); }
                }
                var mean = s1 / comp.length, sd = Math.sqrt(Math.max(0, s2 / comp.length - mean * mean));
                // genau der Hintergrundton (grau: Helligkeit ±1,2 %, farbig: nahezu gleiche Farbe) – eine fast weiße Logo-Fläche bleibt
                var sameTone = bgL !== null ? Math.abs(mean - bgL) < .012 : comp.reduce(function (s, o) { return s + dist(o); }, 0) / comp.length < .04;
                // gleichmäßig im Hintergrundton (leichtes Bildrauschen erlaubt) – oder fast nur aus den Hintergrund-Tönen (Schachbrett-Rest)
                if (comp.length >= 12 && ((sd < .025 && sameTone) || (pk2 >= 0 && nt > comp.length * .85))) comp.forEach(function (o) { bg[o] = 1; });
            }
        }
        for (i = 0; i < n; i++) fg[i] = bg[i] ? 0 : 1;
        // helle Krümel: kleine, losgelöste Motiv-Stückchen, die grau/weiß wie der Hintergrund sind (Reste an Kanten) → weg.
        // Farbige kleine Teile (Funken, Glut) bleiben.
        // Dazu: losgelöste Schleier/Nebel (halb durchsichtiges Weiß über dem Schachbrett, z. B. am Bildrand) – größere Teile,
        // die nicht zum Hauptmotiv gehören und fast nur aus Hellgrau/Weiß bestehen. (Auch für Bilder mit echter Transparenz.)
        dropLight();
        var res = cleanMask(fg, w, h);
        if (res && chkInfo && chkInfo.GX) res.chk = chkInfo;   // Lage des Schachbretts für unblendChecker()
        return res;
    }
    // einzelne Krümel entfernen (Kantenreste des Hintergrunds), kein Motiv → null
    function cleanMask(fg, w, h) {
        var n = w * h, out = new Uint8Array(n), cnt = 0;
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
            var q = y * w + x;
            if (!fg[q]) continue;
            var nb = (x > 0 && fg[q - 1]) + (x < w - 1 && fg[q + 1]) + (y > 0 && fg[q - w]) + (y < h - 1 && fg[q + w]);
            if (nb >= 2) { out[q] = 1; cnt++; }
        }
        return cnt < n * .01 ? null : out;
    }
    /* Eingebranntes Schachbrett aus dem Bild herausrechnen (Quelle in voller Auflösung) → Leinwand mit echter Transparenz.
       An halb durchsichtigen Stellen (Haarspitzen, Schleier, Glut) ist das Schachbrett mit dem Motiv gemischt:
         Farbe = a · Motiv + (1 − a) · Feldton.   Ein Feldbreite daneben liegt der andere Feldton unter (fast) demselben Motiv:
         Helligkeit dort = a · Motiv + (1 − a) · anderer Ton  →  Unterschied = (1 − a) · (Ton − anderer Ton)  →  a.
       Aus a folgt die echte Farbe des Motivs. Deckende Stellen sehen über beiden Tönen gleich aus → a = 1, bleiben unverändert.
       Je Pixel wird das Maximum aus vier Richtungen genommen (am Rand eines deckenden Motivs zeigt eine Richtung ins Motiv). */
    function unblendChecker(img, nw, nh, fg, W, H) {
        var K = fg.chk, c = d.createElement('canvas'); c.width = nw; c.height = nh;
        var g = c.getContext('2d'); g.drawImage(img, 0, 0);
        var id = g.getImageData(0, 0, nw, nh), p = id.data, n = nw * nh, sc = W / nw;
        var BL = [(K.B[0][0] * .299 + K.B[0][1] * .587 + K.B[0][2] * .114) / 255, (K.B[1][0] * .299 + K.B[1][1] * .587 + K.B[1][2] * .114) / 255];
        var dB = BL[1] - BL[0];
        if (Math.abs(dB) < .04) return null;
        var Bavg = [(K.B[0][0] + K.B[1][0]) / 2, (K.B[0][1] + K.B[1][1]) / 2, (K.B[0][2] + K.B[1][2]) / 2];
        // Feldton und Abstand zur nächsten Feldgrenze (in Arbeitsbild-Pixeln) an einer Stelle des Quellbilds – über die einzeln
        // gemessenen Grenzlinien GX/GY (Binärsuche)
        var idx = function (G, v) { var lo = 0, hi = G.length - 2; if (v < G[0]) return 0; while (lo < hi) { var m = (lo + hi + 1) >> 1; if (G[m] <= v) lo = m; else hi = m - 1; } return lo; };
        var info = function (x, y) {
            var xc = (x + .5) * sc, yc = (y + .5) * sc, i = idx(K.GX, xc), j = idx(K.GY, yc);
            var edge = Math.min(xc - K.GX[i], K.GX[i + 1] - xc, yc - K.GY[j], K.GY[j + 1] - yc);
            return [((i + j) & 1) ^ K.PG[Math.min(K.GY.length - 2, j) * K.NX + Math.min(K.NX - 1, i)], edge];   // hell/dunkel je Gegend
        };
        var L = function (q) { return (p[q * 4] * .299 + p[q * 4 + 1] * .587 + p[q * 4 + 2] * .114) / 255; };
        var med = function (G) { var g2 = []; for (var k = 1; k < G.length; k++) g2.push(G[k] - G[k - 1]); g2.sort(function (a, b) { return a - b; }); return g2[g2.length >> 1]; };
        var dx = Math.max(1, Math.round(med(K.GX) / sc)), dy = Math.max(1, Math.round(med(K.GY) / sc));
        // Schutz für deckende Motivteile: kräftig farbige Pixel bleiben deckend, widersprüchliche Vergleiche ebenso (siehe unten),
        // und hell/dunkel wird je Feld auf Plausibilität geprüft – so entstehen auch mitten im Motiv keine Löcher
        var nearBg = function () { return true; };
        var satP = function (q) { var r = p[q * 4], g2 = p[q * 4 + 1], b = p[q * 4 + 2], mx = Math.max(r, g2, b); return mx ? (mx - Math.min(r, g2, b)) / mx : 0; };
        // Schätzung der Deckkraft a an einem Pixel: vier Vergleiche eine Feldbreite daneben (dort der andere Feldton).
        // flip: hell/dunkel dieses Felds vertauscht annehmen. Ergebnis: sortierte Einzelwerte (leer = kein Vergleich möglich)
        var estA = function (x, y, t, flip) {
            var tt = t ^ flip, l1 = L(y * nw + x), as = [];
            [[dx, 0], [-dx, 0], [0, dy], [0, -dy]].forEach(function (o) {
                var x2 = x + o[0], y2 = y + o[1];
                if (x2 < 0 || y2 < 0 || x2 >= nw || y2 >= nh) return;
                var i2 = info(x2, y2);
                if (i2[0] === t || i2[1] < .7) return;   // dort muss der andere Ton liegen, nicht auf einer Fuge
                as.push(1 - (l1 - L(y2 * nw + x2)) / (BL[tt] - BL[1 - tt]));
            });
            return as.sort(function (a, b) { return a - b; });
        };
        var medOf = function (as) { return as.length % 2 ? as[as.length >> 1] : (as[as.length / 2 - 1] + as[as.length / 2]) / 2; };
        var usable = function (x, y, q) { return maskAt(fg, W, H, nw, nh, x, y) && nearBg(x, y) && satP(q) <= .45; };
        // je Feld prüfen, ob hell/dunkel dort vertauscht ist (Vorlagen mit Sprüngen im Muster): die Annahme, die mehr
        // physikalisch mögliche Werte liefert (0 ≤ a < 1 an halb durchsichtigen Stellen), gewinnt; deckende Felder bleiben neutral
        var NXc = K.GX.length - 1, flipCell = new Int8Array(NXc * (K.GY.length - 1)), plaus = [new Int32Array(flipCell.length), new Int32Array(flipCell.length)];
        for (var ys = 0; ys < nh; ys += 3) for (var xs = 0; xs < nw; xs += 3) {
            var qs = ys * nw + xs;
            if (!usable(xs, ys, qs)) continue;
            var its = info(xs, ys);
            if (its[1] < 1.2) continue;
            var cell = idx(K.GY, (ys + .5) * sc) * NXc + idx(K.GX, (xs + .5) * sc);
            for (var fl = 0; fl < 2; fl++) {
                var ar = estA(xs, ys, its[0], fl);
                if (ar.length >= 2) { var mm = medOf(ar); if (mm > -.08 && mm < .9 && ar[ar.length - 1] - ar[0] < .6) plaus[fl][cell]++; }
            }
        }
        for (var cf = 0; cf < flipCell.length; cf++) flipCell[cf] = plaus[1][cf] > plaus[0][cf] * 1.4 + 3 ? 1 : 0;
        var A = new Float32Array(n).fill(-1);   // −1 = Hintergrund (durchsichtig), NaN = auf einer Fuge (später aus Nachbarn)
        for (var y = 0; y < nh; y++) for (var x = 0; x < nw; x++) {
            var q = y * nw + x;
            if (!maskAt(fg, W, H, nw, nh, x, y)) continue;
            if (!nearBg(x, y) || satP(q) > .45) { A[q] = 1; continue; }   // mitten im Motiv bzw. kräftig farbig → deckend
            var it = info(x, y);
            if (it[1] < .7) { A[q] = NaN; continue; }
            var fc = flipCell[idx(K.GY, (y + .5) * sc) * NXc + idx(K.GX, (x + .5) * sc)];
            var as = estA(x, y, it[0], fc);
            // Median (eine Richtung, die auf eine andere Strähne fällt, verfälscht nichts). Widersprechen sich die Vergleiche
            // stark (Struktur im Motiv statt durchscheinendes Muster), bleibt der Pixel deckend.
            if (!as.length || as[as.length - 1] - as[0] > .45) { A[q] = 1; continue; }   // echte Transparenz: alle Richtungen einig
            A[q] = Math.max(0, Math.min(1, medOf(as)));
        }
        // Fugen und Rauschen: Mittel der Nachbarn (3×3, nur Motiv-Pixel), zwei Durchgänge
        for (var pass = 0; pass < 2; pass++) {
            var A2 = A.slice();
            for (var y3 = 1; y3 < nh - 1; y3++) for (var x3 = 1; x3 < nw - 1; x3++) {
                var q3 = y3 * nw + x3;
                if (A[q3] === -1) continue;
                var s = 0, cnt = 0;
                for (var oy = -1; oy <= 1; oy++) for (var ox = -1; ox <= 1; ox++) { var v3 = A[q3 + oy * nw + ox]; if (v3 >= 0) { s += v3; cnt++; } }
                if (cnt) A2[q3] = isNaN(A[q3]) ? s / cnt : (A[q3] + s / cnt) / 2;
            }
            A = A2;
        }
        for (var q4 = 0; q4 < n; q4++) {
            var a4 = A[q4];
            if (a4 === -1 || isNaN(a4)) { p[q4 * 4 + 3] = a4 === -1 ? 0 : p[q4 * 4 + 3]; continue; }
            if (a4 > .96) continue;   // deckend: unverändert
            if (a4 < .05) { p[q4 * 4 + 3] = 0; continue; }
            var x4 = q4 % nw, y4 = (q4 - x4) / nw, i4 = info(x4, y4);
            var t4f = i4[0] ^ flipCell[idx(K.GY, (y4 + .5) * sc) * NXc + idx(K.GX, (x4 + .5) * sc)];
            var B = i4[1] < .7 ? Bavg : K.B[t4f];   // auf der Fuge: Mischton beider Felder
            for (var ch = 0; ch < 3; ch++) p[q4 * 4 + ch] = Math.max(0, Math.min(255, (p[q4 * 4 + ch] - (1 - a4) * B[ch]) / a4));
            p[q4 * 4 + 3] = Math.round(a4 * 255);
            // halb durchsichtiges Weiß/Hellgrau = Nebel/Schleier über dem Schachbrett (z. B. am Bildrand) → ganz weg; farbiges Leuchten bleibt
            var r4 = p[q4 * 4], g4 = p[q4 * 4 + 1], b4 = p[q4 * 4 + 2], mx4 = Math.max(r4, g4, b4);
            if (a4 < .85 && mx4 > 215 && (mx4 - Math.min(r4, g4, b4)) / mx4 < .1) p[q4 * 4 + 3] = 0;
        }
        g.putImageData(id, 0, 0);
        return c;
    }
    // deckende Unterlage: Motiv-Raster (255 = durchsichtig) als Fläche in der Seitenfarbe; Rand leicht eingezogen,
    // damit neben den äußersten Punkten kein Saum in Hintergrundfarbe über den Ringen liegt
    function silhouette(M, bg) {
        var w = M.w, h = M.h, L = M.lum, c = d.createElement('canvas'); c.width = w; c.height = h;
        var g = c.getContext('2d'), id = g.createImageData(w, h), p = id.data;
        var m = function (x, y) { return x >= 0 && y >= 0 && x < w && y < h && L[y * w + x] !== 255; };
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) if (m(x, y) && m(x - 1, y) && m(x + 1, y) && m(x, y - 1) && m(x, y + 1)) p[(y * w + x) * 4 + 3] = 255;
        g.putImageData(id, 0, 0);
        g.globalCompositeOperation = 'source-in'; g.fillStyle = bg; g.fillRect(0, 0, w, h);
        return { c: c, src: M, bg: bg };
    }
    // Motiv-Maske (Arbeitsbild W×H) an einer Stelle des Quellbilds (nw×nh) abfragen
    function maskAt(fg, W, H, nw, nh, x, y) { return !fg || fg[Math.min(H - 1, Math.floor(y * H / nh)) * W + Math.min(W - 1, Math.floor(x * W / nw))]; }
    // „Normales Bild“: Quelle in voller Auflösung, Hintergrund durchsichtig
    function cutImage(img, nw, nh, fg, W, H) {
        var c = d.createElement('canvas'); c.width = nw; c.height = nh;
        var g = c.getContext('2d'); g.drawImage(img, 0, 0);
        if (fg) {
            var id = g.getImageData(0, 0, nw, nh), p = id.data;
            for (var y = 0; y < nh; y++) for (var x = 0; x < nw; x++) if (!maskAt(fg, W, H, nw, nh, x, y)) p[(y * nw + x) * 4 + 3] = 0;
            g.putImageData(id, 0, 0);
        }
        return c;
    }
    /* Punktbild als Textur: ein Punkt etwa alle 1,35 Bildschirm-Pixel (an Größe der Leinwand und Pixeldichte ausgerichtet,
       260–820 Punkte auf der langen Seite), jeder Punkt in der exakten Farbe des Bildes (keine Palette), Kanten wie Tuschelinien
       abgedunkelt. Punkt = 3×3 Pixel mit weichen Ecken → runde, sich fast berührende Punkte. Wird einmal erzeugt und je Bild nur
       noch als Ganzes gezeichnet – kostet kaum Rechenzeit, egal wie viele Punkte. */
    function dotTexture(img, nw, nh, fg, W, H) {
        var small = innerWidth < 760, size = small ? innerWidth * 1.05 : Math.min(760, Math.max(innerWidth, innerHeight) * .62);
        // Abstand der Punkte: 200 % = 1,35 Bildschirm-Pixel, 250 % ≈ 1,1, 300 % = 0,9 (dann fast wie das Foto)
        var dpr = Math.min(window.devicePixelRatio || 1, 1.75), G = Math.round(Math.max(260, Math.min(1100, size * dpr * .92 / (1.35 * 2 / DETAIL))));
        var gw = nw >= nh ? G : Math.max(1, Math.round(G * nw / nh)), gh = nw >= nh ? Math.max(1, Math.round(G * nh / nw)) : G, n = gw * gh;
        // Farbe je Punkt: Bild auf das Punktraster verkleinern (der Browser mittelt dabei sauber)
        var cc = d.createElement('canvas'); cc.width = gw; cc.height = gh;
        var cg = cc.getContext('2d'); cg.imageSmoothingQuality = 'high'; cg.drawImage(img, 0, 0, gw, gh);
        var col = cg.getImageData(0, 0, gw, gh).data, on = new Uint8Array(n), lum = new Float32Array(n);
        for (var y = 0; y < gh; y++) for (var x = 0; x < gw; x++) {
            var q = y * gw + x, sx = (x + .5) * nw / gw, sy = (y + .5) * nh / gh;
            on[q] = maskAt(fg, W, H, nw, nh, sx, sy) && col[q * 4 + 3] > 24 ? 1 : 0;   // auch halb durchsichtige Stellen (Haarspitzen)
            lum[q] = (col[q * 4] * .299 + col[q * 4 + 1] * .587 + col[q * 4 + 2] * .114) / 255;
        }
        var C = 3, tex = d.createElement('canvas'); tex.width = gw * C; tex.height = gh * C;
        var tg = tex.getContext('2d'), td = tg.createImageData(gw * C, gh * C), tp = td.data, TW = gw * C;
        for (var y2 = 0; y2 < gh; y2++) for (var x2 = 0; x2 < gw; x2++) {
            var c0 = y2 * gw + x2;
            if (!on[c0]) continue;
            var r = col[c0 * 4], g = col[c0 * 4 + 1], b = col[c0 * 4 + 2], dk = 1;
            if (x2 > 0 && y2 > 0 && x2 < gw - 1 && y2 < gh - 1) {   // Kante (Sobel) → wie eine Tuschelinie abdunkeln
                var L = function (o) { return on[o] ? lum[o] : lum[c0]; };
                var gxv = (L(c0 - gw + 1) + 2 * L(c0 + 1) + L(c0 + gw + 1)) - (L(c0 - gw - 1) + 2 * L(c0 - 1) + L(c0 + gw - 1));
                var gyv = (L(c0 + gw - 1) + 2 * L(c0 + gw) + L(c0 + gw + 1)) - (L(c0 - gw - 1) + 2 * L(c0 - gw) + L(c0 - gw + 1));
                var gr = Math.hypot(gxv, gyv);
                if (gr > .7) dk = Math.max(.5, 1 - (gr - .7) * .7);
            }
            for (var dy = 0; dy < C; dy++) for (var dx = 0; dx < C; dx++) {
                // Ecken etwas dunkler statt durchsichtig → runder Punkt, aber deckend (sonst scheint der Hintergrund
                // als dunkles Gitter durch das Motiv); Transparenz des Bildes selbst bleibt
                var o4 = ((y2 * C + dy) * TW + x2 * C + dx) * 4, kc = dk * (dx !== 1 && dy !== 1 ? .8 : 1);
                tp[o4] = r * kc; tp[o4 + 1] = g * kc; tp[o4 + 2] = b * kc;
                tp[o4 + 3] = col[c0 * 4 + 3];
            }
        }
        tg.putImageData(td, 0, 0);
        return tex;
    }
    function loadMask(src, done) {
        var img = new Image();
        if (!/^(\/|uploads\/)/.test(src) && src.indexOf(location.origin) !== 0) img.crossOrigin = 'anonymous';
        img.onload = function () {
            try {
                // Arbeitsbild für die Freistellung (Punktbild/normales Bild: bis 900 px, Silhouette 640 px), Raster (Punkte) kleiner
                var nw = img.naturalWidth, nh = img.naturalHeight, detail = IMG_MODE !== 'shape';
                var kw = Math.min(1, (detail ? 900 : 640) / Math.max(nw, nh)), W = Math.max(1, Math.round(nw * kw)), H = Math.max(1, Math.round(nh * kw));
                var cw = d.createElement('canvas'); cw.width = W; cw.height = H;
                var gw = cw.getContext('2d'); gw.drawImage(img, 0, 0, W, H);
                var bigImg = gw.getImageData(0, 0, W, H), big = bigImg.data, fgBig = bgMask(big, W, H), clean = null;
                // eingebranntes Schachbrett: aus halb durchsichtigen Stellen herausrechnen → Quelle mit echter Transparenz,
                // danach alles (Maske, Farben, Punkte) aus dieser sauberen Fassung
                if (fgBig && fgBig.chk && (clean = unblendChecker(img, nw, nh, fgBig, W, H))) {
                    img = clean;
                    gw.clearRect(0, 0, W, H); gw.drawImage(clean, 0, 0, W, H);
                    bigImg = gw.getImageData(0, 0, W, H); big = bigImg.data;
                    fgBig = bgMask(big, W, H);   // jetzt über die Transparenz
                }
                // „Normales Bild“: freigestellte Fassung in voller Auflösung der Quelle (Hintergrund durchsichtig, Haarspitzen halb durchsichtig)
                if (PLAIN_IMG) IMG_CUT = clean || cutImage(img, nw, nh, fgBig, W, H);
                // Punktbild: Punkte in voller Bildschirm-Auflösung als fertige Textur (siehe dotTexture) – die Punktwolke dient nur noch dem Intro
                if (IMG_MODE === 'photo' && IMG_STILL && IMG_COLOR) IMG_TEX = dotTexture(img, nw, nh, clean ? null : fgBig, W, H);
                // freigestelltes Motiv: feineres Raster (der Hintergrund kostet keine Punkte mehr)
                // Normales Bild / Punktbild mit Textur: Punkte nur fürs Intro → grobes Raster
                // Detailgrad: 150 % = 340 Punkte (Punktbild) bzw. 280 (Silhouette) auf der langen Seite, linear skaliert;
                // Silhouette als Standbild (ab 200 %) wird nur einmal gezeichnet – darf daher noch feiner sein
                var max = PLAIN_IMG ? 150 : IMG_TEX ? 200 : Math.round((IMG_MODE === 'photo' ? (fgBig ? 340 : 260) : (fgBig ? 280 : 220)) * DETAIL / 1.5);
                if (!IMG_COLOR) max = Math.min(max, IMG_MODE === 'photo' ? 230 : 260);   // einfarbig: Druckraster mit Lücken – feiner wirkt nur grau
                var k = max / Math.max(nw, nh);
                var w = Math.max(1, Math.round(nw * k)), hh = Math.max(1, Math.round(nh * k)), n = w * hh;
                // Raster: Helligkeit und Motiv-Anteil je Rasterzelle aus dem Arbeitsbild mitteln
                // feines Raster (dichter als das Arbeitsbild) → Zelle = nächstes Pixel des Arbeitsbilds bzw. Mittel mehrerer Pixel
                var lumA = new Float32Array(n), fgA = new Uint8Array(n), rgbA = new Uint8Array(n * 3), sx = W / w, sy = H / hh;
                for (var gy = 0; gy < hh; gy++) for (var gx = 0; gx < w; gx++) {
                    var x0 = Math.min(W - 1, Math.floor(gx * sx)), x1 = Math.max(x0 + 1, Math.floor((gx + 1) * sx)), y0 = Math.min(H - 1, Math.floor(gy * sy)), y1 = Math.max(y0 + 1, Math.floor((gy + 1) * sy));
                    var sl = 0, sf = 0, sc = 0, sr = 0, sg = 0, sb = 0;
                    for (var yy = y0; yy < y1 && yy < H; yy++) for (var xx = x0; xx < x1 && xx < W; xx++) {
                        var q = yy * W + xx, on = fgBig ? fgBig[q] : 1;
                        sc++; sf += on;
                        if (on) { sr += big[q * 4]; sg += big[q * 4 + 1]; sb += big[q * 4 + 2]; sl += (big[q * 4] * .299 + big[q * 4 + 1] * .587 + big[q * 4 + 2] * .114) / 255; }
                    }
                    var cell = gy * w + gx;
                    fgA[cell] = sf * 2 >= sc ? 1 : 0;
                    lumA[cell] = sf ? sl / sf : 1;
                    if (sf) { rgbA[cell * 3] = sr / sf; rgbA[cell * 3 + 1] = sg / sf; rgbA[cell * 3 + 2] = sb / sf; }
                }
                var filled = 0;
                for (var f0 = 0; f0 < n; f0++) filled += fgA[f0];
                if (filled < 20) { MASK = null; done(); return; }   // kein erkennbares Motiv
                // Zeichenlinien: starke Helligkeitssprünge (Sobel), z. B. Gesicht, Hände, Falten, Umrisse einzelner Teile
                var gradA = new Float32Array(n);
                for (var dy = 1; dy < hh - 1; dy++) for (var dx = 1; dx < w - 1; dx++) {
                    var c0 = dy * w + dx;
                    if (!fgA[c0]) continue;
                    var L = function (o) { return fgA[o] ? lumA[o] : lumA[c0]; };
                    var gxv = (L(c0 - w + 1) + 2 * L(c0 + 1) + L(c0 + w + 1)) - (L(c0 - w - 1) + 2 * L(c0 - 1) + L(c0 + w - 1));
                    var gyv = (L(c0 + w - 1) + 2 * L(c0 + w) + L(c0 + w + 1)) - (L(c0 - w - 1) + 2 * L(c0 - w) + L(c0 - w + 1));
                    gradA[c0] = Math.hypot(gxv, gyv);
                }
                if (IMG_MODE !== 'shape') {
                    // Linien wie eine Tuschezeichnung: Farbe an starken Kanten abdunkeln → Motiv bleibt auch bei kleinen Punkten lesbar
                    for (var lc = 0; lc < n; lc++) if (gradA[lc] > .6) { var dk = Math.max(.35, 1 - (gradA[lc] - .6) * .9); rgbA[lc * 3] *= dk; rgbA[lc * 3 + 1] *= dk; rgbA[lc * 3 + 2] *= dk; }
                    // Punktbild: Helligkeit je Rasterzelle auf 5 Stufen; Kontrast auf den Bereich des Motivs strecken (flaue Bilder wirken sonst grau)
                    var hist = new Uint32Array(256), cnt = 0;
                    for (var q2 = 0; q2 < n; q2++) if (fgA[q2]) { hist[Math.round(lumA[q2] * 255)]++; cnt++; }
                    // 3 % der dunkelsten bzw. hellsten Zellen abschneiden (einzelne Lichter/Schatten verderben sonst die Stufen)
                    var lo = 0, hi = 1, acc0 = 0;
                    for (var hb = 0; hb < 256; hb++) { acc0 += hist[hb]; if (acc0 >= cnt * .03) { lo = hb / 255; break; } }
                    acc0 = 0;
                    for (var hb2 = 255; hb2 >= 0; hb2--) { acc0 += hist[hb2]; if (acc0 >= cnt * .03) { hi = hb2 / 255; break; } }
                    var span = Math.max(.05, hi - lo), lum = new Uint8Array(n);
                    for (var r = 0; r < n; r++) lum[r] = !fgA[r] ? 255 : Math.max(0, Math.min(4, Math.floor((lumA[r] - lo) / span * 4.99)));
                    MASK = { w: w, h: hh, lum: lum, rgb: IMG_COLOR ? rgbA : null };
                    done(); return;
                }
                // Form: Silhouette + Zeichenlinien im Inneren
                var det = new Uint8Array(n);
                for (var dc = 0; dc < n; dc++) if (gradA[dc] > .55) det[dc] = 1;
                MASK = { w: w, h: hh, m: fgA, det: det, rgb: IMG_COLOR ? rgbA : null };
            } catch (e) { MASK = null; }   // fremde Bilder ohne Freigabe (CORS) → Kamera
            done();
        };
        img.onerror = function () { done(); };
        img.src = src;
    }

    /* Ausrufezeichen (Fehlerseiten in error/): Balken mit abgerundetem Querschnitt, nach unten schmaler, darunter ein
       Punkt als Kugel. Flächen tragen Richtungen (NRM) → abgewandte Seite wird ausgeblendet, wirkt massiv.
       Kanten der Vorderseite und ein Teil des Punkts in Akzentfarbe. */
    function buildAlert(s) {
        P = []; PROP = []; NRM = [];
        var yB = -2.3, yT = 7.6, wB = .95, wT = 1.75, hd = 1.15, NE = 6;   // Balken: unten/oben, halbe Breite unten/oben, halbe Tiefe
        function se(c, e) { return (c < 0 ? -1 : 1) * Math.pow(Math.abs(c), e); }
        function put(x, y, z, t, nx, ny, nz) { add(x, y, z, t); var l = Math.hypot(nx, ny, nz) || 1; NRM[P.length / 4 - 1] = [nx / l, ny / l, nz / l]; }
        // Mantel des Balkens (Superellipse = Rechteck mit runden Ecken)
        var nSide = Math.round(3400 * s);
        for (var i = 0; i < nSide; i++) {
            var y = yB + rnd() * (yT - yB), hw = wB + (wT - wB) * (y - yB) / (yT - yB), a = rnd() * Math.PI * 2;
            var ca = Math.cos(a), sa = Math.sin(a), x = hw * se(ca, 2 / NE), z = hd * se(sa, 2 / NE);
            var nx = se(x / hw, NE - 1) / hw, nz = se(z / hd, NE - 1) / hd;
            var edge = Math.abs(z) > hd * .96 && Math.abs(x) > hw * .9;   // senkrechte Kanten vorn/hinten
            put(x, y, z, edge && z > 0 && rnd() < .6 ? 2 : 0, nx, -.04 * (wT - wB), nz);
        }
        // Deckel oben (leicht gewölbt) und Boden
        [[yT, 1], [yB, -1]].forEach(function (cap) {
            var hw = cap[1] > 0 ? wT : wB, n = Math.round(420 * s);
            for (var k = 0; k < n; k++) {
                var x = (rnd() * 2 - 1) * hw, z = (rnd() * 2 - 1) * hd;
                if (Math.pow(Math.abs(x / hw), NE) + Math.pow(Math.abs(z / hd), NE) > 1) { k--; continue; }
                var bulge = cap[1] > 0 ? .35 * (1 - (x * x) / (hw * hw)) : 0;
                put(x, cap[0] + bulge, z, 0, 0, cap[1], 0);
            }
            // Kante des Deckels (vorn) betonen
            for (var e = 0; e < Math.round(160 * s); e++) {
                var ae = rnd() * Math.PI * 2, xe = hw * se(Math.cos(ae), 2 / NE), ze = hd * se(Math.sin(ae), 2 / NE);
                put(xe, cap[0] + (cap[1] > 0 ? .35 * (1 - (xe * xe) / (hw * hw)) : 0), ze, ze > 0 ? 2 : 0, xe, cap[1] * .6, ze);
            }
        });
        // Punkt darunter: Kugel, gut ein Drittel der Punkte in Akzentfarbe
        var cy = -5.6, R = 1.5, nDot = Math.round(1300 * s);
        for (var d = 0; d < nDot; d++) {
            var u = rnd() * 2 - 1, ph = rnd() * Math.PI * 2, r2 = Math.sqrt(1 - u * u);
            var dx = r2 * Math.cos(ph), dy = u, dz = r2 * Math.sin(ph);
            put(dx * R, cy + dy * R, dz * R, rnd() < .38 ? 2 : 0, dx, dy, dz);
        }
    }

    /* Tastatur (75 %-Layout, mechanisch): Gehäuse, Tastenkappen mit schrägen Flanken, Spiralkabel.
       Animation: die Tasten des eingestellten Textes (data-kb-text) werden nacheinander gedrückt (Taste sinkt ein und leuchtet in der Akzentfarbe),
       danach wird eine Weile zufällig „getippt“. KEYP: Punkt → Tasten-Nr. + 1, KEYS: Tasten mit Beschriftung. */
    var KEYP = [], KEYS = [], KEY_SEQ = [];
    function buildKeyboard(s) {
        P = []; PROP = []; NRM = []; KEYP = []; KEYS = [];
        var ROWS = [
            [['Esc', 1], 'F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7', 'F8', 'F9', 'F10', 'F11', 'F12', 'Prt', 'Del'],
            ['^', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', 'ß', '´', ['Bksp', 2]],
            [['Tab', 1.5], 'Q', 'W', 'E', 'R', 'T', 'Z', 'U', 'I', 'O', 'P', 'Ü', '+', ['#', 1.5]],
            [['Caps', 1.75], 'A', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L', 'Ö', 'Ä', ['Enter', 2.25]],
            [['Shift', 2.25], 'Y', 'X', 'C', 'V', 'B', 'N', 'M', ',', '.', '-', ['RShift', 1.75], 'Up'],
            [['Ctrl', 1.25], ['Win', 1.25], ['Alt', 1.25], ['Space', 6.25], ['AltGr', 1.25], ['Fn', 1.25], 'Left', 'Down', 'Right'],
        ];
        var PITCH = 1, KW = 15, z0 = -2.85;
        ROWS.forEach(function (row, r) {
            var x = -KW / 2, z = z0 + r * PITCH + (r ? .3 : 0);   // F-Reihe etwas abgesetzt
            row.forEach(function (k) {
                var lab = typeof k === 'string' ? k : k[0], w = typeof k === 'string' ? 1 : k[1];
                var id = KEYS.length, cx = x + w / 2, accent = lab === 'Esc' || lab === 'Enter';
                KEYS.push({ l: lab, x: cx, z: z });
                // Kappe: unten (y 0) fast so groß wie das Raster, oben schmaler (y .48), leicht gewölbte Oberseite
                var bw = w * PITCH - .16, bd = PITCH - .16, tw = bw - .26, td = bd - .28, h = .5;
                var nTop = Math.round(26 * (w * .7 + .3) * s), nSide = Math.round(11 * w * s);
                for (var i = 0; i < nTop; i++) {
                    var u = rnd() - .5, v = rnd() - .5;
                    if (rnd() < .6) { if (rnd() < .5) u = u < 0 ? -.5 : .5; else v = v < 0 ? -.5 : .5; }   // Kante betonen
                    add(cx + u * tw, h - (1 - 4 * u * u) * .03, z + v * td - .04, accent && (Math.abs(u) === .5 || Math.abs(v) === .5) ? 2 : 0);
                    KEYP[P.length / 4 - 1] = id + 1;
                }
                for (var j = 0; j < nSide; j++) {
                    var q = rnd(), hh = rnd(), sd = Math.floor(rnd() * 4), sx, sz;
                    var ww = bw + (tw - bw) * hh, dd = bd + (td - bd) * hh;
                    if (sd < 2) { sx = (q - .5) * ww; sz = (sd ? .5 : -.5) * dd; } else { sx = (sd === 2 ? .5 : -.5) * ww; sz = (q - .5) * dd; }
                    add(cx + sx, hh * h, z + sz - hh * .04, accent && hh < .12 ? 2 : 0);
                    KEYP[P.length / 4 - 1] = id + 1;
                }
                x += w * PITCH;
            });
        });
        // Gehäuse: Wanne um das Tastenfeld (Rand oben sichtbar), Unterseite angedeutet
        var cw = KW + .7, cd = 6.3 + .75, czc = z0 + (5 * PITCH + .3) / 2;
        box(0, -.45, czc, cw, .9, cd, 1500 * s, 0);
        for (var e = 0; e < 420 * s; e++) {   // obere Kante innen/außen als klare Linie
            var a = rnd() * 4, inner = rnd() < .5 ? .2 : 0, ex, ez;
            var hw = cw / 2 - inner, hd = cd / 2 - inner;
            if (a < 2) { ex = (rnd() - .5) * 2 * hw; ez = (a < 1 ? -1 : 1) * hd; } else { ex = (a < 3 ? -1 : 1) * hw; ez = (rnd() - .5) * 2 * hd; }
            add(ex, 0, czc + ez, inner ? 0 : 1);
        }
        // Spiralkabel hinten links: Windungen entlang einer leicht ansteigenden Linie nach hinten
        var c0 = [-4.6, -.2, czc - cd / 2], c1 = [-5.4, .4, czc - cd / 2 - 4.2];
        for (var c = 0; c < 520 * s; c++) {
            var u2 = rnd(), ang = u2 * Math.PI * 2 * 11;
            add(c0[0] + (c1[0] - c0[0]) * u2 + Math.cos(ang) * .22, c0[1] + (c1[1] - c0[1]) * u2 + Math.sin(ang) * .22, c0[2] + (c1[2] - c0[2]) * u2, 1);
        }
        for (var m = 0; m < P.length; m += 4) P[m + 2] -= czc - 1;   // Mitte ausgleichen (Kabel hinten zählt halb)
        KEYS.forEach(function (k) { k.z -= czc - 1; });
        // Text aus Verwaltung → Design („Text der Tastatur“), Standard SimplePage; Zeichen ohne passende Taste werden übersprungen
        KEY_SEQ = [];
        String(KB_TEXT).toUpperCase().split('').forEach(function (ch) {
            var lab = ch === ' ' ? 'Space' : ch;
            for (var i = 0; i < KEYS.length; i++) if (KEYS[i].l === lab) { KEY_SEQ.push(i); break; }
        });
        if (!KEY_SEQ.length) KEY_SEQ = [0];
    }
    // Druck je Taste (0…1) zur Zeit t: 0–2,6 s „SimplePage“, kurze Pause, dann zufälliges Tippen; Zyklus 7 s
    var KEY_STEP = .32;
    var KB_TEXT = (d.body.getAttribute('data-kb-text') || LBL).slice(0, 40);
    function keyCurve(e) { return e < 0 ? 0 : e < .06 ? e / .06 : e < .2 ? 1 : Math.max(0, 1 - (e - .2) / .14); }
    function keyPresses(t, out) {
        out.fill(0);
        var seqEnd = KEY_SEQ.length * KEY_STEP, cycle = seqEnd + 4.6, tt = Math.max(0, t);
        var ph = tt % cycle, cyc = Math.floor(tt / cycle);
        KEY_SEQ.forEach(function (k, i) { out[k] = Math.max(out[k], keyCurve(ph - i * KEY_STEP)); });
        for (var r = 0; r < 14; r++) {   // zufällige Anschläge (je Zyklus andere Tasten, aber ohne Flackern)
            var ts = seqEnd + .8 + r * .2 + Math.sin(r * 7.1 + cyc) * .05, k2 = Math.floor((Math.sin(r * 12.9898 + cyc * 78.233) * 43758.5453 % 1 + 1) % 1 * KEYS.length);
            out[k2] = Math.max(out[k2], keyCurve(ph - ts) * .8);
        }
        return out;
    }

    // Objekt aus einer hochgeladenen Punkt-Datei (uploads/models/<schlüssel>.js); fehlt sie, erscheint die Kamera
    function pointsObject(key, label, credit) {
        return { build: function (s) { var d2 = window.SP_POINTS && window.SP_POINTS[key]; return d2 ? buildFromPoints(d2, s) : buildCamera(s); },
                 scale: .88, label: label, credit: credit };
    }
    var MODELS = {
        camera: { build: buildCamera, scale: 1,   label: LBL + ' / KAMERA' },
        drone:  { build: buildDrone,  scale: .6,  label: LBL + ' / DROHNE' },
        lens:   { build: buildLens,   scale: .52, label: LBL + ' / OBJEKTIV' },
        keyboard: { build: buildKeyboard, scale: 1.05, label: LBL + ' / KEYBOARD', keys: true },
        alert:  { build: buildAlert,  scale: .82, label: LBL + ' / FEHLER' },   // nur Fehlerseiten (error/)
        shape:  { build: buildShape,  scale: .66, label: '' },
        image:  { build: buildImage,  scale: .88, label: IMG_MODE === 'photo' ? LBL + ' / PUNKTBILD' : IMG_MODE === 'plain' ? LBL + ' / BILD' : LBL + ' / FORM' },
    };
    // eigene 3D-Modelle: nur die Art „object“ (ruhende Punktwolke)
    Object.keys(SP_MODELS).forEach(function (k) {
        var m = SP_MODELS[k] || {};
        if (m.kind === 'object' && !MODELS.hasOwnProperty(k)) MODELS[k] = pointsObject(k, LBL + ' / ' + esc(m.name || k).toUpperCase(), m.credit ? '3D: ' + esc(m.credit) : '');
    });
    var BGKEY = d.body.getAttribute('data-bg');
    // Länder (Art „c“) aus assets/js/shapes.js
    var SHAPE = window.SP_SHAPES && window.SP_SHAPES.hasOwnProperty(BGKEY) ? window.SP_SHAPES[BGKEY] : null;
    if (SHAPE && SHAPE.k !== 'c') SHAPE = null;
    var MODEL = SHAPE ? MODELS.shape : BGKEY !== 'shape' && MODELS.hasOwnProperty(BGKEY) ? MODELS[BGKEY] : MODELS.camera;
    // Größe der Animation (Einstellungen → Design bzw. je Seite): Faktor 0,3…2 auf die Darstellung des Motivs
    var BG_SIZE = Math.max(.3, Math.min(2, parseFloat(d.body.getAttribute('data-bg-size')) || 1));
    var FOLLOW = d.body.getAttribute('data-bg-follow') !== '0';
    // Intro beim ersten Aufruf (Verwaltung → Design): fly = Punkte fliegen zusammen (Standard), none = sofort da
    var INTRO = d.body.getAttribute('data-bg-intro') === 'none' ? 'none' : 'fly';
    var AUTO_Q = d.body.getAttribute('data-bg-auto') !== '0';                    // Leistung automatisch anpassen
    // Startwert: schwache Geräte (wenige Kerne / wenig Speicher) gleich mit weniger Punkten
    var QUALITY = AUTO_Q && ((navigator.hardwareConcurrency || 8) <= 2 || (navigator.deviceMemory || 8) <= 2) ? .6 : 1;
    // Datensparmodus / „weniger Daten“: von Anfang an weniger Punkte und weniger Bilder pro Sekunde
    var LOW_POWER = !!(navigator.connection && navigator.connection.saveData) || matchMedia('(prefers-reduced-data: reduce)').matches;
    if (LOW_POWER && AUTO_Q) QUALITY = Math.min(QUALITY, .7);
    var Q_MAX = QUALITY, BATTERY_LOW = false, lastInput = performance.now();
    // Akku fast leer (≤ 25 %) und nicht am Laden → 25 statt 40 Bilder pro Sekunde
    if (navigator.getBattery) navigator.getBattery().then(function (bat) {
        var upd = function () { BATTERY_LOW = !bat.charging && bat.level <= .25; };
        upd(); bat.addEventListener('levelchange', upd); bat.addEventListener('chargingchange', upd);
    }).catch(function () { /* egal */ });
    // niemand bewegt Maus oder scrollt seit 45 s → 20 Bilder pro Sekunde (die Animation läuft ruhig weiter)
    ['pointermove', 'pointerdown', 'keydown', 'scroll', 'wheel', 'touchstart'].forEach(function (ev) { addEventListener(ev, function () { lastInput = performance.now(); }, { passive: true }); });
    function frameMs(now) { return BATTERY_LOW || LOW_POWER ? 40 : now - lastInput > 45000 ? 50 : 24; }

    // Eigenes Bild als Standbild (Detailgrad ab 200 %) oder „Normales Bild“: kein Zusammenfliegen – das Motiv ist ein fertiges
    // Bild. Standbild: zusätzlich keine Bewegung (wird einmal gezeichnet, bei Größen-/Farbwechsel neu).
    // Unter 200 % besteht das Motiv aus Punkten → Intro und Animation wie bei den anderen Motiven.
    if (MODEL === MODELS.image && (IMG_STILL || PLAIN_IMG)) INTRO = 'none';
    var STILL0 = still;   // ursprünglicher Wert (Bild nicht lesbar → Kamera läuft normal)
    if (MODEL === MODELS.image && IMG_STILL) still = true;
    var IS_DRONE = MODEL === MODELS.drone;
    var FLAT = MODEL === MODELS.shape || MODEL === MODELS.image || MODEL === MODELS.alert;   // von vorn, schwenkt nur leicht
    wrap.querySelector('.sp-coord').innerHTML = SHAPE
        ? '<b>' + INIT + '</b> ' + SHAPE.c + '<br>' + SHAPE.n.toUpperCase().replace(/[<>&]/g, '')
        : '<b>' + INIT + '</b><br>' + MODEL.label
          + (MODEL.credit && window.SP_POINTS && window.SP_POINTS[BGKEY] ? '<br>' + MODEL.credit : '');   // Namensnennung des 3D-Modells

    /* ------------------------------------------------------------------ Zustand */
    var W = 0, H = 0, DPR = 1, N = 0;
    var KEYID = null, KEYPR = null;   // Tastatur: Taste je Punkt + Druck je Taste
    var DOT_K = 1;   // Punktgröße: beim eigenen Bild kleiner (siehe setup)
    var pos, start, seed, prop, nrm;  // Float32Arrays: Zielpunkte, Startpunkte, Zufall je Punkt, Propeller-Daten, Flächenrichtung
    var dust = [];                 // driftende Staubpartikel
    var t0 = performance.now(), last = 0, raf = 0, running = false;
    var mouse = { x: -9999, y: -9999, tx: 0, ty: 0, sx: 0, sy: 0 };
    var col = { ink: [230, 232, 236], acc: [47, 107, 255], alpha: 1 };

    function readColors() {
        var dark = root.classList.contains('dark');
        // Hellmodus: dunkle Punkte auf hellem Grund wirken viel kräftiger als helle auf dunklem – vorher fast schwarz (36,38,44 · 80 %),
        // dichte Motive wurden zum dunklen Klecks. Jetzt Graphit und deutlich durchsichtiger.
        col.ink = dark ? [226, 229, 235] : [70, 74, 84];
        col.alpha = dark ? 1 : .62;
        var acc = getComputedStyle(d.body).getPropertyValue('--sp-accent-rgb').trim().split(/\s+/).map(Number);
        if (acc.length === 3 && !acc.some(isNaN)) col.acc = acc;
        // eigene Farbe der Animation (Verwaltung → Design bzw. je Seite); ohne = Akzentfarbe der Website
        var own = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(d.body.getAttribute('data-bg-color') || '');
        if (own) {
            col.acc = [parseInt(own[1], 16), parseInt(own[2], 16), parseInt(own[3], 16)];
            wrap.style.setProperty('--sp-accent-rgb', col.acc.join(' '));   // Fadenkreuz und Beschriftung (CSS) in derselben Farbe
        }
        drawHalftone();
    }

    /* Anker: steht auf der Seite ein Element mit data-camera (z. B. Startseiten-Hero),
       sitzt die Kamera genau dort und scrollt mit; sonst fest im Hintergrund (72 % / 46 %). */
    var anchor = d.querySelector('[data-camera]');
    var onScreen = true;
    if (anchor) wrap.classList.add('is-anchored');
    function place() {
        if (!anchor) return;
        var r = anchor.getBoundingClientRect();
        wrap.style.setProperty('--cx', (r.left + r.width / 2) + 'px');
        wrap.style.setProperty('--cy', (r.top + r.height / 2) + 'px');
        var vis = r.bottom > -H * .4 && r.top < innerHeight + H * .4;
        if (vis !== onScreen) { onScreen = vis; if (vis && !still) play(); else if (!vis) pause(); }
    }

    /* Leinwände auf ganze Bildschirmpixel legen: Lage per CSS (left: 72 %, translate −50 %) ergibt oft halbe Pixel –
       dann wird die Leinwand interpoliert und feine Punkte wirken unscharf. */
    function snapPx() {
        [cv, ht].forEach(function (c) {
            if (!c) return;
            c.style.transform = '';
            var r = c.getBoundingClientRect(), dp = window.devicePixelRatio || 1;
            var dx = Math.round(r.left * dp) / dp - r.left, dy = Math.round(r.top * dp) / dp - r.top;
            if (Math.abs(dx) > .01 || Math.abs(dy) > .01) c.style.transform = 'translate(-50%, -50%) translate(' + dx.toFixed(3) + 'px, ' + dy.toFixed(3) + 'px)';
        });
    }
    addEventListener('resize', function () { requestAnimationFrame(snapPx); });

    function setup() {
        var small = innerWidth < 760;
        var size = anchor
            ? Math.round(Math.max(380, Math.min(760, anchor.offsetWidth * 1.9)))
            : Math.round(Math.min(small ? innerWidth * 1.05 : 760, Math.max(innerWidth, innerHeight) * .62));
        DPR = Math.min(window.devicePixelRatio || 1, 1.75);
        W = H = size;
        cv.width = ht.width = Math.round(W * DPR);
        cv.height = ht.height = Math.round(H * DPR);
        cv.style.width = ht.style.width = W + 'px';
        cv.style.height = ht.style.height = H + 'px';
        ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
        hctx.setTransform(DPR, 0, 0, DPR, 0, 0);
        snapPx();

        PROP = []; KEYP = []; NRM = []; PCOL = [];
        MODEL.build((small ? .8 : 1.35) * (IS_DRONE ? 1.5 : 1) * QUALITY);   // Drohne: mehr Punkte; QUALITY sinkt bei schwachen Geräten
        N = P.length / 4;
        pos = new Float32Array(P);
        pcol = null;
        if (PCOL.length) { pcol = new Int16Array(N).fill(-1); PCOL.forEach(function (v, idx) { if (v !== undefined) pcol[idx] = v; }); }   // Farbe je Punkt (eigenes Bild)
        prop = new Float32Array(N * 4);
        PROP.forEach(function (v, idx) { if (v) prop.set(v, idx * 4); });
        nrm = NRM.length ? new Float32Array(N * 3) : null;
        if (nrm) NRM.forEach(function (v, idx) { if (v) nrm.set(v, idx * 3); });
        // Tastatur: Tasten-Nr. je Punkt
        KEYID = null; KEYPR = null;
        if (KEYP.length && KEYS.length) { KEYID = new Int16Array(N); KEYP.forEach(function (v, idx) { if (v) KEYID[idx] = v; }); KEYPR = new Float32Array(KEYS.length); }
        DOT_K = MODEL === MODELS.image ? .74 : 1;   // eigenes Bild: dichtes Raster → feine Punkte
        start = new Float32Array(N * 3);
        seed = new Float32Array(N);
        for (var i = 0; i < N; i++) {
            // Startwolke: großer, flacher Schweif (wie verwehter Staub)
            var a = rnd() * Math.PI * 2, r = 14 + rnd() * 26;
            start[i * 3] = Math.cos(a) * r;
            start[i * 3 + 1] = -8 - rnd() * 30;
            start[i * 3 + 2] = Math.sin(a) * r;
            seed[i] = rnd();
        }
        dust = [];
        var nd = small ? 260 : 520;
        for (var j = 0; j < nd; j++) dust.push(newDust(true));
        readColors();
    }
    function newDust(anywhere) {
        // Staub sammelt sich unterhalb/rechts der Kamera (Schweif wie im Referenzbild)
        return {
            x: (rnd() - .35) * W * .9, y: anywhere ? (rnd() - .2) * H * .7 : -H * .05 + rnd() * H * .1,
            vx: (rnd() - .3) * .12, vy: .08 + rnd() * .22, s: rnd() < .15 ? 1.6 : 1, a: .15 + rnd() * .5, life: rnd()
        };
    }

    /* ------------------------------------------------------------------ Raster-Punktfeld (image.png) */
    function drawHalftone() {
        if (!W) return;
        hctx.clearRect(0, 0, W, H);
        var step = W < 500 ? 9 : 11, cx = W * .5, cy = H * .5, R = W * .5;
        var dark = root.classList.contains('dark');
        for (var y = step / 2; y < H; y += step) {
            for (var x = step / 2; x < W; x += step) {
                var dx = (x - cx) / R, dy = (y - cy) / R;
                var dist = Math.sqrt(dx * dx * .8 + dy * dy * 1.3);
                // Rauschen über Sinus-Mischung → unregelmäßige Wolke wie Höhenkarte
                var n = .5 + .25 * Math.sin(x * .031 + y * .017) + .25 * Math.sin(x * .011 - y * .043 + 1.7);
                var v = Math.max(0, 1 - dist) * n;
                if (v < .12) continue;
                var r = Math.min(step * .36, v * step * .5);
                hctx.fillStyle = 'rgba(' + col.acc.join(',') + ',' + (v * (dark ? .32 : .26)).toFixed(3) + ')';
                hctx.fillRect(x - r, y - r, r * 2, r * 2);
            }
        }
    }

    /* ------------------------------------------------------------------ Zeichnen */
    var buckets = [[], [], [], [], []];   // nach Helligkeit gruppiert → wenige fillStyle-Wechsel
    var DARK_NOW = false;

    /* Leistung automatisch anpassen: misst die tatsächliche Bildrate; liegt sie dauerhaft unter ~22 fps,
       werden weniger Punkte gezeichnet (bis 35 %). Pausen und Hintergrund-Tabs zählen nicht mit. */
    var perf = { prev: 0, sum: 0, n: 0, good: 0 };
    // eigenes Bild ausblenden (zu wenig Leistung): Animation anhalten, Ebene verstecken; Grund steht in data-sp-off (Entwicklertools)
    var IMG_OFF = false;
    function imageOff(why) {
        IMG_OFF = true;
        pause();
        wrap.style.display = 'none';
        root.setAttribute('data-sp-off', why);
    }
    function perfSample(now, cap) {
        if (!AUTO_Q || still) return;
        var dtm = now - perf.prev; perf.prev = now;
        if (dtm <= 0 || dtm > 250 || d.hidden) return;
        perf.sum += dtm; perf.n++;
        if (perf.n >= 80) {
            var avg = perf.sum / perf.n; perf.sum = 0; perf.n = 0;
            // eigenes Bild: läuft es trotz kleinster Stufe nicht flüssig (z. B. älteres Handy), wird es gar nicht angezeigt
            if (avg > Math.max(45, cap * 1.85) && QUALITY <= .36 && MODEL === MODELS.image) { imageOff('langsam'); return; }
            if (avg > Math.max(45, cap * 1.85) && QUALITY > .36) {
                QUALITY = Math.max(.35, QUALITY * .7); perf.good = 0;
                setup(); place();
                root.setAttribute('data-sp-quality', QUALITY.toFixed(2));   // zum Nachsehen in den Entwicklertools
            } else if (avg < cap * 1.12 && QUALITY < Q_MAX && ++perf.good >= 3) {   // läuft wieder flüssig → Punkte schrittweise zurück
                QUALITY = Math.min(Q_MAX, QUALITY * 1.25); perf.good = 0;
                setup(); place();
                root.setAttribute('data-sp-quality', QUALITY.toFixed(2));
            }
        }
    }
    function frame(now) {
        raf = 0;
        if (!running) return;
        var cap = frameMs(now);   // 24 ms ≈ 40 fps, Akku/Datensparen 25 fps, Ruhe 20 fps
        if (now - last < cap && !still) { raf = requestAnimationFrame(frame); return; }
        perfSample(now, cap);
        last = now;
        var t = (now - t0) / 1000;

        // Intro beim ersten Aufruf: Punkte fliegen zusammen (fly) bzw. sind sofort da (none); zum Schluss bremsen sie ab
        var intro = still || calm ? 'none' : INTRO;
        var p = intro === 'fly' ? Math.min(1, t / 2.6) : 1;
        var ease = 1 - Math.pow(1 - p, 3);

        // Maus weich nachführen
        mouse.sx += (mouse.tx - mouse.sx) * .05;
        mouse.sy += (mouse.ty - mouse.sy) * .05;

        // flache Motive (Land, Bild, Ausrufezeichen) schauen nach vorn und schwenken nur leicht
        // Tastatur: schräg von oben, damit die Tasten sichtbar sind · eigenes Bild: fast von vorn (sonst wirkt es verzerrt)
        var rotY = (MODEL.keys ? (still ? -.35 : -.3 + Math.sin(t * .12) * .35)
                 : FLAT ? (MODEL === MODELS.image ? (still ? -.12 : Math.sin(t * .15) * .22) : still ? -.3 : Math.sin(t * .15) * .45)
                 : (still ? -.95 : -.95 + Math.sin(t * .12) * .5)) + mouse.sx * .35;
        // Drohne/Kamera leicht von unten, Tastatur von oben
        var rotX = (IS_DRONE ? -.42 : MODEL === MODELS.image ? -.06 : FLAT ? -.16 : MODEL.keys ? .62 : -.28) + Math.sin(t * .09) * .06 + mouse.sy * .2;
        var cyR = Math.cos(rotY), syR = Math.sin(rotY), cxR = Math.cos(rotX), sxR = Math.sin(rotX);
        var scale = W / (anchor ? 25 : 21) * MODEL.scale * BG_SIZE, fov = 46 / MODEL.scale, cx = W * .5, cy = H * .5;
        var scan = ((t * .22) % 1.4 - .2) * 16 - 8;   // Scan-Ebene in y (Modell-Koordinaten)
        var bob = IS_DRONE && !still ? Math.sin(t * 1.4) * .45 : 0;   // Drohne schwebt
        var spin = still ? 0 : t * 16;   // Propeller drehen
        function project(x3, y3, z3) {
            var Xp = x3 * cyR + z3 * syR, Zp = -x3 * syR + z3 * cyR;
            var Yp = y3 * cxR - Zp * sxR; Zp = y3 * sxR + Zp * cxR;
            var fp = fov / (fov - Zp);
            return [cx + Xp * scale * fp, cy - Yp * scale * fp, fp];
        }

        ctx.clearRect(0, 0, W, H);
        for (var b = 0; b < 5; b++) buckets[b].length = 0;
        if (pcol) for (var cb0 = 0; cb0 < cbuckets.length; cb0++) cbuckets[cb0].length = 0;
        DARK_NOW = root.classList.contains('dark');   // für das Punktbild (Helligkeit je nach Hell/Dunkel)
        var acc = [];

        if (KEYPR) { if (still) KEYPR.fill(0); else keyPresses(t, KEYPR); }
        var mx = mouse.x, my = mouse.y, R2 = 70 * 70;
        for (var i = 0; i < N; i++) {
            var k = i * 4, s3 = i * 3;
            var x = pos[k], y = pos[k + 1], z = pos[k + 2], type = pos[k + 3];
            if (type === 3) {   // Propellerblatt: um die Motorachse drehen
                var ang = prop[k + 3] + spin;
                x = prop[k] + Math.cos(ang) * prop[k + 2];
                z = prop[k + 1] + Math.sin(ang) * prop[k + 2];
            }
            var hotKey = false;
            if (KEYID && KEYID[i]) {   // Tastatur: gedrückte Taste sinkt ein und leuchtet
                var kp = KEYPR[KEYID[i] - 1];
                if (kp) { y -= kp * .3; hotKey = kp > .35; }
            }
            y += bob;
            if (ease < 1) {   // Intro „Zusammenfliegen“
                var e = Math.min(1, Math.max(0, ease * 1.25 - seed[i] * .25));
                x = start[s3] + (x - start[s3]) * e;
                y = start[s3 + 1] + (y - start[s3 + 1]) * e;
                z = start[s3 + 2] + (z - start[s3 + 2]) * e;
            }
            // leichtes "Atmen" der Punkte
            // nicht bei Bildpunkten (Typ 20): bei dem feinen Raster wäre das fast ein ganzer Punktabstand → wirkt grieselig
            if (!still && type < 20) { var w = Math.sin(t * 1.3 + seed[i] * 40) * .05; x += w; y += w * .6; }
            if (nrm && ease >= 1) {   // Rückseite (vom Betrachter abgewandt) weglassen
                var nI = i * 3, nX = nrm[nI], nY = nrm[nI + 1], nZ = nrm[nI + 2];
                var nzR = -nX * syR + nZ * cyR;
                if (nY * sxR + nzR * cxR < -.12) continue;
            }
            // Drehung Y, dann X
            var X = x * cyR + z * syR, Z = -x * syR + z * cyR;
            var Y = y * cxR - Z * sxR; Z = y * sxR + Z * cxR;
            var f = fov / (fov - Z);
            var sx = cx + X * scale * f, sy = cy - Y * scale * f;
            if (type === 20 && (PLAIN_IMG || IMG_TEX) && ease >= 1) continue;   // Normales Bild / Punkt-Textur: nach dem Intro wird das Bild als Ganzes gezeichnet
            // Zeiger: Punkte weichen aus
            var ddx = sx - mx, ddy = sy - my, dd = ddx * ddx + ddy * ddy;
            if (dd < R2) { var push = (1 - dd / R2) * 18 / (Math.sqrt(dd) + 1); sx += ddx * push; sy += ddy * push; }
            var depth = (Z / MODEL.scale + 9) / 18;   // 0 hinten … 1 vorn
            var lvl = Math.max(0, Math.min(4, Math.floor(depth * 4.99)));
            var sz = (f > 1.05 ? 1.7 : 1.25) * DOT_K;
            if (type === 20) cbuckets[pcol[i]].push(sx, sy, Math.max(sz * .8, IMG_UNIT * scale * f));   // eigenes Bild: Farbe aus dem Bild (ohne Scan-Licht, damit die Farben stimmen)
            else if (hotKey || type === 2 || (!still && !KEYID && Math.abs(y - scan) < .35 && seed[i] > .35)) acc.push(sx, sy, sz + .3);
            // Punktbild: Helligkeit aus dem Foto – im Dunkelmodus leuchten helle Stellen, im hellen Modus sind dunkle Stellen kräftig
            else if (type >= 15 && type <= 19) {   // wie ein Druckraster: kräftige Stellen = größere Punkte, schwächste Stufe stark ausgedünnt
                var bl = DARK_NOW ? type - 15 : 19 - type;
                // Punktgröße folgt dem Rasterabstand (sonst bleiben bei feinem Raster nur winzige, blasse Punkte): Stufe 0 … 4 = 40 … 100 %
                if (bl || seed[i] < .45) buckets[bl].push(sx, sy, Math.max(sz * (.55 + bl * .2), IMG_UNIT * scale * f * (.4 + bl * .15)));
            }
            else buckets[lvl].push(sx, sy, sz);
        }

        // eigenes Bild: Unterlage, normales Bild bzw. Punkt-Textur, dann die farbigen Punkte (je Palettenfarbe ein Durchgang)
        // Unterlage: Umriss des Motivs deckend in der Seitenfarbe, damit Ringe und Fadenkreuz nicht durch
        // die Lücken der Punktwolke (Detailgrad unter 200 %) bzw. halb durchsichtige Haarspitzen scheinen
        if (MASK && MASK.lum && IMG_RECT && ease > 0) {
            var silBg = getComputedStyle(d.body).backgroundColor;
            if (!IMG_SIL || IMG_SIL.src !== MASK || IMG_SIL.bg !== silBg) IMG_SIL = silhouette(MASK, silBg);
            var sTL = project(IMG_RECT[0], IMG_RECT[1], 0), sTR = project(IMG_RECT[2], IMG_RECT[1], 0), sBL = project(IMG_RECT[0], IMG_RECT[3], 0);
            var sw = IMG_SIL.c.width, sh = IMG_SIL.c.height;
            ctx.save();
            ctx.globalAlpha = Math.min(1, ease);
            ctx.transform((sTR[0] - sTL[0]) / sw, (sTR[1] - sTL[1]) / sw, (sBL[0] - sTL[0]) / sh, (sBL[1] - sTL[1]) / sh, sTL[0], sTL[1]);
            ctx.imageSmoothingEnabled = true;
            ctx.drawImage(IMG_SIL.c, 0, 0);
            ctx.restore();
        }
        // „Normales Bild“ bzw. Punkt-Textur des Punktbilds: als Ganzes gezeichnet, mit derselben Drehung wie die Punkte
        var flatImg = PLAIN_IMG ? IMG_CUT : IMG_TEX;
        if (flatImg && IMG_RECT && ease > 0) {
            var pTL = project(IMG_RECT[0], IMG_RECT[1], 0), pTR = project(IMG_RECT[2], IMG_RECT[1], 0), pBL = project(IMG_RECT[0], IMG_RECT[3], 0);
            var iw = flatImg.width, ih = flatImg.height;
            ctx.save();
            ctx.globalAlpha = Math.min(1, ease);   // voll deckend: das Motiv liegt vor dem Hintergrund
            ctx.transform((pTR[0] - pTL[0]) / iw, (pTR[1] - pTL[1]) / iw, (pBL[0] - pTL[0]) / ih, (pBL[1] - pTL[1]) / ih, pTL[0], pTL[1]);
            ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(flatImg, 0, 0);
            ctx.restore();
        }
        if (pcol) {
            var cA = (.35 + .65 * ease) * (DARK_NOW ? 1 : .92) * (flatImg ? Math.max(0, 1 - ease) : 1), lift = DARK_NOW ? 34 : 0;
            for (var ci = 0; ci < cbuckets.length; ci++) {
                var carr = cbuckets[ci];
                if (!carr.length) continue;
                var pc = IMGPAL[ci], kL = lift * (1 - (pc[0] + pc[1] + pc[2]) / 765);
                ctx.fillStyle = 'rgba(' + Math.round(pc[0] + kL) + ',' + Math.round(pc[1] + kL) + ',' + Math.round(pc[2] + kL) + ',' + cA.toFixed(3) + ')';
                for (var cq = 0; cq < carr.length; cq += 3) ctx.fillRect(carr[cq], carr[cq + 1], carr[cq + 2], carr[cq + 2]);
            }
        }
        var alphas = [.2, .34, .5, .7, .95];
        for (var L = 0; L < 5; L++) {
            var arr = buckets[L];
            ctx.fillStyle = 'rgba(' + col.ink.join(',') + ',' + (alphas[L] * col.alpha * (.35 + .65 * ease)) + ')';
            for (var q = 0; q < arr.length; q += 3) ctx.fillRect(arr[q], arr[q + 1], arr[q + 2], arr[q + 2]);
        }
        ctx.fillStyle = 'rgba(' + col.acc.join(',') + ',.95)';
        for (var a2 = 0; a2 < acc.length; a2 += 3) ctx.fillRect(acc[a2], acc[a2 + 1], acc[a2 + 2], acc[a2 + 2]);

        // Staub
        ctx.fillStyle = 'rgba(' + col.ink.join(',') + ',1)';
        for (var j = 0; j < dust.length; j++) {
            var dt = dust[j];
            if (!still) {
                dt.x += dt.vx; dt.y += dt.vy; dt.life += .002;
                if (dt.y > H * .5 || dt.life > 1) { dust[j] = newDust(false); dust[j].x = (rnd() - .4) * W * .6; continue; }
            }
            ctx.globalAlpha = dt.a * Math.sin(Math.min(1, dt.life) * Math.PI) * col.alpha * ease;
            ctx.fillRect(cx + dt.x, cy + H * .12 + dt.y, dt.s, dt.s);
        }
        ctx.globalAlpha = 1;

        if (!still) raf = requestAnimationFrame(frame);
    }

    /* ------------------------------------------------------------------ Steuerung */
    function play() {
        if (running || IMG_OFF) return;   // eigenes Bild wegen zu wenig Leistung ausgeblendet → bleibt aus
        running = true;
        if (!raf) raf = requestAnimationFrame(frame);
    }
    function pause() { running = false; if (raf) cancelAnimationFrame(raf); raf = 0; }

    var rectCache = null;
    function rect() { return rectCache || (rectCache = cv.getBoundingClientRect()); }
    // Handy/Tablet: Finger sind keine Maus – beim Wischen würden die Punkte ausweichen und das Motiv kippen (und an der letzten
    // Fingerstelle „hängen“ bleiben). Daher nur echte Mauszeiger auswerten; reine Touch-Geräte bekommen gar keinen Mauseffekt.
    var MOUSE_OK = !matchMedia('(hover: none)').matches;
    addEventListener('pointermove', function (e) {
        if (!FOLLOW || !MOUSE_OK) return;   // abschaltbar in Verwaltung → Design bzw. je Seite im Pagebuilder
        if (e.pointerType && e.pointerType !== 'mouse') { mouse.x = mouse.y = -9999; mouse.tx = mouse.ty = 0; return; }
        var r = rect();
        mouse.x = e.clientX - r.left; mouse.y = e.clientY - r.top;
        mouse.tx = (e.clientX / innerWidth - .5) * 2;
        mouse.ty = (e.clientY / innerHeight - .5) * 2;
    }, { passive: true });
    addEventListener('pointerleave', function () { mouse.x = mouse.y = -9999; });
    var placing = 0;
    addEventListener('scroll', function () {
        rectCache = null;
        if (anchor && !placing) placing = requestAnimationFrame(function () { placing = 0; place(); });
    }, { passive: true });

    var rs, lastW = -1;
    function onResize() {
        if (innerWidth === lastW && W) return;   // nur Höhe geändert (z. B. Adressleiste) → nichts neu bauen
        clearTimeout(rs);
        rs = setTimeout(function () { lastW = innerWidth; rectCache = null; setup(); place(); if (still) { running = true; frame(performance.now()); running = false; } }, 200);
    }
    addEventListener('resize', onResize);
    // auch in iframes (Pagebuilder-Vorschau), die erst versteckt (Breite 0) geladen und später sichtbar werden
    if (window.ResizeObserver) new ResizeObserver(onResize).observe(root);
    d.addEventListener('visibilitychange', function () { if (d.hidden) pause(); else if (!still && onScreen) play(); });
    new MutationObserver(function () { readColors(); if (still) { running = true; frame(performance.now()); running = false; } })
        .observe(root, { attributes: true, attributeFilter: ['class'] });

    function boot() {
        t0 = performance.now();
        lastW = innerWidth;
        setup();
        place();
        if (still) { running = true; frame(performance.now()); running = false; }
        else play();
    }
    // eigene Form: erst das Bild lesen (misslingt das, erscheint die Kamera)
    // sehr schwaches Gerät (≤ 2 Kerne oder ≤ 2 GB Speicher): eigenes Bild mit vielen Farbpunkten gar nicht erst laden
    if (MODEL === MODELS.image && AUTO_Q && !PLAIN_IMG && !IMG_STILL && ((navigator.hardwareConcurrency || 8) <= 2 || (navigator.deviceMemory || 8) <= 2)) imageOff('schwaches Gerät');
    else if (MODEL === MODELS.image) loadMask(d.body.getAttribute('data-bg-image') || '', function () {
        if (!MASK) { MODEL = MODELS.camera; FLAT = false; still = STILL0; wrap.querySelector('.sp-coord').innerHTML = '<b>' + INIT + '</b><br>' + MODEL.label; }
        boot();
    });
    else boot();
})();
