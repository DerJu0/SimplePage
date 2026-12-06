/* =====================================================================
   SimplePage – Baustein „Erweitertes Bild“ (inc/blocks.php → xpano), lädt site.js nur, wenn [data-xpano] auf der Seite ist
   Arten (data-mode):
     sphere   Kugel 360° × 180° (DJI „Kugel“, 2:1-Bild): WebGL-Ansicht zum Umsehen, Zoom per Zwei-Finger/Mausrad (Vollbild)
     planet   Little Planet aus demselben 2:1-Bild (stereografische Projektion) – Ziehen dreht den Planeten
     p180     Panorama 180° · wide Weitwinkel: Bild füllt die Höhe, seitlich ziehen, pendelt langsam hin und her
     vertical Vertikal: Bild füllt die Breite, schwenkt beim Scrollen von oben nach unten
     auto     nach Seitenverhältnis: 2:1 → Kugel, ab 2,2:1 → Panorama, schmaler als 0,8:1 → Vertikal, sonst Weitwinkel
   Projektion (Shader): „allgemeine Perspektive“ – Augpunkt im Abstand dd hinter der Kugelmitte. dd = 0 → normale
   Kamera (gnomonisch), dd = 1 → stereografisch (Little Planet). Dazwischen wird beim Eintauchen stufenlos überblendet.
   Bilder: zuerst die verkleinerte Fassung (data-lo, schneller Start), danach das Original (data-src) für volle Schärfe –
   begrenzt auf die Texturgröße der Grafikkarte (Handy höchstens 4096 px, sonst 8192 px).
   Ohne WebGL: Kugel/Planet werden als rundum laufendes Panorama gezeigt.
   ===================================================================== */
(function () {
'use strict';
var d = document, still = matchMedia('(prefers-reduced-motion: reduce)').matches;
var touchDev = matchMedia('(hover: none) and (pointer: coarse)').matches;
var DEG = Math.PI / 180;
var clamp = function (v, a, b) { return Math.max(a, Math.min(b, v)); };
var ease = function (t) { return t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2; };

var VS = 'attribute vec2 p;varying vec2 v;void main(){v=p;gl_Position=vec4(p,0.,1.);}';
var FS = [
    'precision highp float;',
    'varying vec2 v;uniform sampler2D t;uniform vec2 asp;uniform float sc,dd,yaw,pit;',
    'void main(){',
    '  vec3 D=vec3(v*asp*sc,-1.);',
    '  float a=dot(D,D);',
    '  float tt=(dd+sqrt(max(dd*dd-a*(dd*dd-1.),0.)))/a;',     // Strahl vom Augpunkt (0,0,dd) bis zur Einheitskugel
    '  vec3 P=vec3(0.,0.,dd)+tt*D;',
    '  float cp=cos(pit),sp=sin(pit);P=vec3(P.x,cp*P.y-sp*P.z,sp*P.y+cp*P.z);',   // Neigung (positiv = nach oben)
    '  float cy=cos(yaw),sy=sin(yaw);P=vec3(cy*P.x+sy*P.z,P.y,-sy*P.x+cy*P.z);',   // Drehung
    '  float lon=atan(P.x,-P.z),lat=asin(clamp(P.y,-1.,1.));',
    '  gl_FragColor=texture2D(t,vec2(fract(lon/6.2831853+.5),.5-lat/3.1415927));',
    '}'
].join('\n');

function loadImg(src, cb) {
    var im = new Image();
    im.decoding = 'async';
    im.onload = function () { cb(im); };
    im.onerror = function () { cb(null); };
    im.src = src;
}

function init(el) {
    if (el.dataset.ready) return;
    el.dataset.ready = '1';
    var stage = el.querySelector('.pb-xp-stage'), prev = el.querySelector('.pb-xp-prev');
    var hint = el.querySelector('[data-xp-hint]'), hud = el.querySelector('.pb-xp-hud');
    var bPlanet = el.querySelector('[data-xp-planet]'), bFull = el.querySelector('[data-xp-full]'), bClose = el.querySelector('[data-xp-close]');
    var mode = el.dataset.mode || 'auto';
    var auto = el.dataset.auto === '1' && !still, intro = el.dataset.intro === '1' && !still;
    var yaw0 = (parseFloat(el.dataset.yaw) || 0) * DEG;
    var vis = true, raf = 0, dirty = true, idle = 0, touched = false, ptrs = {}, nPtr = 0;
    var api = null;   // { draw(), drag(dx,dy), zoom(f), key(k), resize(), anim() → bool }

    // ---------- Vollbild (eigene Ebene – klappt auch auf dem iPhone, das Element-Vollbild nicht kennt) ----------
    var full = false, hold = null;
    function setFull(on) {
        if (on === full) return;
        full = on;
        // Kästen mit Glas-Effekt/Transform fangen position:fixed ein → im Vollbild direkt unter <body>, Platzhalter hält die Lücke
        if (on) {
            hold = d.createElement('div');
            hold.style.height = el.offsetHeight + 'px';
            el.parentNode.insertBefore(hold, el);
            d.body.appendChild(el);
        } else if (hold) {
            hold.parentNode.insertBefore(el, hold);
            hold.remove(); hold = null;
        }
        el.classList.toggle('is-full', on);
        d.documentElement.classList.toggle('pb-xp-lock', on);
        bClose.hidden = !on;
        if (on) el.focus({ preventScroll: true });
        if (api) api.resize();
        dirty = true; kick();
    }
    bFull.addEventListener('click', function (e) { e.stopPropagation(); setFull(!full); });
    bClose.addEventListener('click', function (e) { e.stopPropagation(); setFull(false); });
    d.addEventListener('keydown', function (e) { if (full && e.key === 'Escape') setFull(false); });

    function used() {   // erste Bedienung: Hinweis ausblenden, Eigenbewegung kurz anhalten
        idle = performance.now() + 3500;
        if (!touched) { touched = true; if (hud) hud.classList.add('is-used'); }
    }
    function kick() { if (!raf && vis && !d.hidden) raf = requestAnimationFrame(frame); }
    function frame(now) {
        raf = 0;
        if (!api) return;
        var more = api.anim(now);
        if (dirty || more) { api.draw(); dirty = false; }
        if (more) kick();
    }

    // ---------- Zeiger: Ziehen, Zwei-Finger-Zoom, Mausrad (nur im Vollbild – sonst scrollt die Seite) ----------
    var last = null, pinch = 0;
    el.addEventListener('pointerdown', function (e) {
        if (e.target.closest('button')) return;
        ptrs[e.pointerId] = { x: e.clientX, y: e.clientY }; nPtr = Object.keys(ptrs).length;
        if (nPtr === 1) last = { x: e.clientX, y: e.clientY, t: performance.now() };
        if (nPtr === 2) { var k = Object.keys(ptrs); pinch = Math.hypot(ptrs[k[0]].x - ptrs[k[1]].x, ptrs[k[0]].y - ptrs[k[1]].y); }
        try { el.setPointerCapture(e.pointerId); } catch (err) { /* egal */ }
        el.classList.add('is-drag'); used();
    });
    el.addEventListener('pointermove', function (e) {
        if (!ptrs[e.pointerId] || !api) return;
        ptrs[e.pointerId] = { x: e.clientX, y: e.clientY };
        if (nPtr >= 2) {
            var k = Object.keys(ptrs), dist = Math.hypot(ptrs[k[0]].x - ptrs[k[1]].x, ptrs[k[0]].y - ptrs[k[1]].y);
            if (pinch) api.zoom(pinch / dist);
            pinch = dist;
        } else if (last) {
            var now = performance.now();
            api.drag(e.clientX - last.x, e.clientY - last.y, now - last.t);
            last = { x: e.clientX, y: e.clientY, t: now };
        }
        used(); dirty = true; kick();
    });
    var up = function (e) {
        delete ptrs[e.pointerId]; nPtr = Object.keys(ptrs).length;
        if (!nPtr) { el.classList.remove('is-drag'); last = null; pinch = 0; if (api && api.release) api.release(); kick(); }
    };
    el.addEventListener('pointerup', up); el.addEventListener('pointercancel', up);
    el.addEventListener('wheel', function (e) {
        if (!full || !api) return;
        e.preventDefault(); api.zoom(e.deltaY > 0 ? 1.08 : 1 / 1.08); used(); dirty = true; kick();
    }, { passive: false });
    el.addEventListener('keydown', function (e) {
        if (!api || !api.key(e.key)) return;
        e.preventDefault(); used(); dirty = true; kick();
    });

    // ---------- Sichtbarkeit: nur zeichnen, wenn im Bild ----------
    if ('IntersectionObserver' in window) new IntersectionObserver(function (es) { vis = es[0].isIntersecting; if (vis) kick(); }).observe(el);
    d.addEventListener('visibilitychange', function () { if (!d.hidden) kick(); });
    var ro = 'ResizeObserver' in window ? new ResizeObserver(function () { if (api) { api.resize(); dirty = true; kick(); } }) : null;
    if (ro) ro.observe(el); else addEventListener('resize', function () { if (api) { api.resize(); dirty = true; kick(); } });

    function ready() {
        el.classList.add('is-ready');
        dirty = true; kick();
    }
    function fail() { el.classList.add('is-error'); if (hint) hint.textContent = 'Bild konnte nicht geladen werden'; }

    // ---------- Kugel / Little Planet (WebGL) ----------
    function sphere(img, planet) {
        var cv = d.createElement('canvas');
        stage.appendChild(cv);
        var gl = cv.getContext('webgl', { antialias: false, premultipliedAlpha: false, preserveDrawingBuffer: false }) || cv.getContext('experimental-webgl');
        if (!gl) { cv.remove(); return false; }
        var sh = function (type, src) { var s = gl.createShader(type); gl.shaderSource(s, src); gl.compileShader(s); return gl.getShaderParameter(s, gl.COMPILE_STATUS) ? s : null; };
        var vs = sh(gl.VERTEX_SHADER, VS), fs = sh(gl.FRAGMENT_SHADER, FS);
        if (!vs || !fs) { cv.remove(); return false; }
        var pr = gl.createProgram(); gl.attachShader(pr, vs); gl.attachShader(pr, fs); gl.linkProgram(pr);
        if (!gl.getProgramParameter(pr, gl.LINK_STATUS)) { cv.remove(); return false; }
        gl.useProgram(pr);
        var buf = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, buf);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
        var loc = gl.getAttribLocation(pr, 'p'); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
        var U = {}; ['asp', 'sc', 'dd', 'yaw', 'pit'].forEach(function (n) { U[n] = gl.getUniformLocation(pr, n); });
        var tex = gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D, tex);
        [[gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE], [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE], [gl.TEXTURE_MIN_FILTER, gl.LINEAR], [gl.TEXTURE_MAG_FILTER, gl.LINEAR]]
            .forEach(function (p) { gl.texParameteri(gl.TEXTURE_2D, p[0], p[1]); });
        var maxTex = Math.min(gl.getParameter(gl.MAX_TEXTURE_SIZE) || 4096, touchDev ? 4096 : 8192);
        var upload = function (im) {   // zu große Bilder auf die erlaubte Breite verkleinern (Seitenverhältnis bleibt)
            var src = im, w = im.naturalWidth, h = im.naturalHeight;
            if (w > maxTex || h > maxTex) {
                var k = Math.min(maxTex / w, maxTex / h), c = d.createElement('canvas');
                c.width = Math.floor(w * k); c.height = Math.floor(h * k);
                c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
                src = c;
            }
            gl.bindTexture(gl.TEXTURE_2D, tex);
            gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false);
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, src);
        };
        try { upload(img); } catch (err) { cv.remove(); return false; }

        // Ansichten: normal (Umsehen) und Planet; s = aktueller Zustand, tw = laufende Überblendung
        var FOV0 = 75;
        var LOOK = function () { return { dd: 0, pit: 0, sc: Math.tan(FOV0 / 2 * DEG) }; };
        var PLAN = function () { return { dd: 1, pit: -90 * DEG, sc: 1.55 }; };
        var s = planet ? PLAN() : LOOK();
        s.yaw = yaw0;
        var isPlanet = planet, tw = null, vel = 0, velP = 0;
        if (!planet && intro) { var p0 = PLAN(); s.dd = p0.dd; s.pit = p0.pit; s.sc = p0.sc; s.yaw = yaw0 - 140 * DEG; tw = { from: Object.assign({}, s), to: Object.assign(LOOK(), { yaw: yaw0 }), t0: 0, dur: 2800 }; }
        var tween = function (to) { tw = { from: Object.assign({}, s), to: Object.assign(to, { yaw: s.yaw + (isPlanet ? 0 : 0) }), t0: 0, dur: still ? 1 : 1400 }; };
        bPlanet.hidden = false;
        bPlanet.classList.toggle('is-on', isPlanet);
        bPlanet.addEventListener('click', function (e) {
            e.stopPropagation(); used();
            isPlanet = !isPlanet; bPlanet.classList.toggle('is-on', isPlanet);
            tween(isPlanet ? PLAN() : LOOK());
            if (hint) hint.textContent = isPlanet ? 'Ziehen zum Drehen' : 'Ziehen zum Umsehen';
            dirty = true; kick();
        });
        if (hint) hint.textContent = isPlanet ? 'Ziehen zum Drehen' : 'Ziehen zum Umsehen';
        var W = 1, H = 1;
        api = {
            resize: function () {
                var r = Math.min(window.devicePixelRatio || 1, 2);
                W = Math.max(1, Math.round(el.clientWidth * r)); H = Math.max(1, Math.round(el.clientHeight * r));
                cv.width = W; cv.height = H; gl.viewport(0, 0, W, H);
            },
            draw: function () {
                gl.uniform2f(U.asp, W / H, 1); gl.uniform1f(U.sc, s.sc); gl.uniform1f(U.dd, s.dd);
                gl.uniform1f(U.yaw, s.yaw); gl.uniform1f(U.pit, s.pit);
                gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
            },
            drag: function (dx, dy, dt) {
                tw = null;
                var k = 2 * s.sc / el.clientHeight;          // Pixel → Winkel (ungefähr, passend zur Zoomstufe)
                var ay = dx * k * (isPlanet ? 1.3 : 1), ap = dy * k;
                s.yaw += ay;
                s.pit = isPlanet ? clamp(s.pit + ap * .6, -90 * DEG, -35 * DEG) : clamp(s.pit + ap, -85 * DEG, 85 * DEG);
                if (dt > 0) { vel = ay / dt * 16; velP = isPlanet ? 0 : ap / dt * 16; }
            },
            release: function () { if (still) { vel = velP = 0; } },
            zoom: function (f) {
                tw = null;
                s.sc = isPlanet ? clamp(s.sc * f, 1.1, 4.5) : clamp(s.sc * f, Math.tan(15 * DEG), Math.tan(55 * DEG));
            },
            key: function (k) {
                var st = 6 * DEG;
                if (k === 'ArrowLeft') s.yaw -= st; else if (k === 'ArrowRight') s.yaw += st;
                else if (k === 'ArrowUp') s.pit = isPlanet ? clamp(s.pit + st, -90 * DEG, -35 * DEG) : clamp(s.pit + st, -85 * DEG, 85 * DEG);
                else if (k === 'ArrowDown') s.pit = isPlanet ? clamp(s.pit - st, -90 * DEG, -35 * DEG) : clamp(s.pit - st, -85 * DEG, 85 * DEG);
                else if (k === '+' || k === '=') api.zoom(1 / 1.12); else if (k === '-') api.zoom(1.12);
                else return false;
                tw = null; return true;
            },
            anim: function (now) {
                var more = false;
                if (tw) {
                    if (!tw.t0) tw.t0 = now;
                    var k = ease(Math.min(1, (now - tw.t0) / tw.dur));
                    ['dd', 'pit', 'sc', 'yaw'].forEach(function (n) { s[n] = tw.from[n] + (tw.to[n] - tw.from[n]) * k; });
                    if (k >= 1) tw = null; more = true;
                }
                if (nPtr === 0 && (Math.abs(vel) > 1e-5 || Math.abs(velP) > 1e-5)) {   // Schwung nach dem Loslassen
                    s.yaw += vel; s.pit = isPlanet ? s.pit : clamp(s.pit + velP, -85 * DEG, 85 * DEG);
                    vel *= .92; velP *= .92; more = true;
                }
                if (auto && !tw && nPtr === 0 && now > idle && vis && !d.hidden) { s.yaw += (isPlanet ? .0016 : .0007); more = true; }
                return more;
            }
        };
        api.resize();
        // danach das Original (falls größer als die Startfassung) – volle Schärfe
        var hi = el.dataset.src;
        if (hi && hi !== img.src && img.naturalWidth < maxTex) {
            loadImg(hi, function (im) { if (im && im.naturalWidth > img.naturalWidth) { try { upload(im); dirty = true; kick(); } catch (err) { /* bleibt bei der Startfassung */ } } });
        }
        return true;
    }

    // ---------- Flache Panoramen: 180°, Weitwinkel, Vertikal (auch Ersatz für Kugel ohne WebGL) ----------
    function flat(img, kind, loop) {
        var pic = d.createElement('div'); pic.className = 'pb-xp-flat';
        pic.style.backgroundImage = 'url("' + img.src.replace(/"/g, '%22') + '")';
        stage.appendChild(pic);
        var vert = kind === 'vertical', len = 0, view = 0, off = 0, dir = -1, vel = 0;
        if (hint) hint.textContent = vert ? 'Scrollen zum Schwenken' : 'Ziehen zum Schwenken';
        var fit = function () {
            var w = el.clientWidth, h = el.clientHeight, iw = img.naturalWidth, ih = img.naturalHeight;
            if (vert) { len = Math.round(ih * w / iw); view = h; pic.style.backgroundSize = '100% ' + len + 'px'; }
            else { len = Math.round(iw * h / ih); view = w; pic.style.backgroundSize = len + 'px 100%'; }
            pic.style.backgroundRepeat = loop ? (vert ? 'repeat-y' : 'repeat-x') : 'no-repeat';
            el.classList.toggle('is-fits', !loop && len <= view);   // passt ganz hinein → mittig, kein Ziehen
            set();
        };
        var set = function () {
            if (!loop) off = len <= view ? (view - len) / 2 : clamp(off, view - len, 0);
            pic.style.backgroundPosition = vert ? '50% ' + off + 'px' : off + 'px 50%';
        };
        // Vertikal: Schwenk folgt dem Scrollen der Seite (kein Konflikt mit dem Finger auf dem Handy); im Vollbild ziehen
        var onScroll = function () {
            if (!vert || full || len <= view) return;
            var r = el.getBoundingClientRect(), p = clamp((innerHeight - r.top) / (innerHeight + r.height), 0, 1);
            off = -(len - view) * p; set();
        };
        if (vert) { addEventListener('scroll', onScroll, { passive: true }); }
        api = {
            resize: function () { fit(); onScroll(); },
            draw: function () { set(); },
            drag: function (dx, dy, dt) {
                if (vert && !full && !(last && !touchDev)) return;
                var m = vert ? dy : dx;
                off += m; if (dt > 0) vel = m / dt * 16;
            },
            release: function () { if (still) vel = 0; },
            zoom: function () { /* flach: kein Zoom */ },
            key: function (k) {
                var m = { ArrowLeft: 80, ArrowRight: -80, ArrowUp: 80, ArrowDown: -80 }[k];
                if (m === undefined || (vert ? /Left|Right/.test(k) : /Up|Down/.test(k))) return false;
                off += m; return true;
            },
            anim: function (now) {
                var more = false;
                if (nPtr === 0 && Math.abs(vel) > .05) { off += vel; vel *= .92; more = true; }
                // Eigenbewegung (nur waagerecht): langsam hin und her bzw. rundum
                if (!vert && auto && nPtr === 0 && now > idle && vis && !d.hidden && len > view) {
                    off += .35 * dir;
                    if (!loop && (off <= view - len || off >= 0)) dir = -dir;
                    more = true;
                }
                return more;
            }
        };
        fit(); onScroll();
        return true;
    }

    // ---------- Start: Bild laden, sobald der Baustein in die Nähe kommt ----------
    function start() {
        loadImg(el.dataset.lo || el.dataset.src, function (img) {
            if (!img) { if (el.dataset.lo && el.dataset.lo !== el.dataset.src) loadImg(el.dataset.src, go); else fail(); return; }
            go(img);
        });
    }
    function go(img) {
        if (!img) { fail(); return; }
        var r = img.naturalWidth / img.naturalHeight, m = mode;
        if (m === 'auto') m = Math.abs(r - 2) < .08 ? 'sphere' : r >= 2.2 ? 'p180' : r < .8 ? 'vertical' : 'wide';
        el.classList.add('mode-' + m);
        var ok = (m === 'sphere' || m === 'planet') ? sphere(img, m === 'planet') : flat(img, m, false);
        if (!ok) { el.classList.remove('mode-' + m); el.classList.add('mode-p180', 'is-nogl'); flat(img, 'p180', true); }   // ohne WebGL: rundum laufend
        ready();
    }
    if ('IntersectionObserver' in window) {
        var lio = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { lio.disconnect(); start(); } }, { rootMargin: '500px 0px' });
        lio.observe(el);
    } else start();
}

d.querySelectorAll('[data-xpano]').forEach(init);
window.SPXPano = init;   // für nachgeladene Inhalte / Pagebuilder-Vorschau
})();
