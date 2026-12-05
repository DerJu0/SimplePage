/* =====================================================================
   SimplePage – Signal-Check (Gegenstück zu inc/captcha.php)
   .sp-cap im Formular: Rechenaufgabe im Hintergrund (SHA-256), bei Bedarf „Bild scharf stellen“
   oder Rechenfrage in Worten. Spricht per POST mit Kopfzeile X-SP-Cap dieselbe Adresse an.
   Bis zur Freigabe sind die Absende-Knöpfe des Formulars gesperrt.
   ===================================================================== */
(function () {
    'use strict';

    /* ---------- SHA-256 (synchron, schnell genug für ~65 000 Versuche) ---------- */
    var K = [0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2];
    var W = new Array(64);
    function rr(x, n) { return (x >>> n) | (x << (32 - n)); }
    // nur ASCII (Salz = hex, n = Ziffern) → kein UTF-8-Umweg nötig; liefert die ersten 32 Bit als Zahl
    function sha256first(s) {
        var l = s.length, words = [], i, j;
        for (i = 0; i < l; i++) words[i >> 2] |= s.charCodeAt(i) << (24 - (i % 4) * 8);
        words[l >> 2] |= 0x80 << (24 - (l % 4) * 8);
        var len = ((l + 8) >> 6) * 16 + 16;
        for (i = 0; i < len; i++) words[i] = words[i] | 0;
        words[len - 1] = l * 8;
        var h0 = 0x6a09e667, h1 = 0xbb67ae85, h2 = 0x3c6ef372, h3 = 0xa54ff53a, h4 = 0x510e527f, h5 = 0x9b05688c, h6 = 0x1f83d9ab, h7 = 0x5be0cd19;
        for (j = 0; j < len; j += 16) {
            var a = h0, b = h1, c = h2, d = h3, e = h4, f = h5, g = h6, h = h7;
            for (i = 0; i < 64; i++) {
                W[i] = i < 16 ? words[j + i] : (rr(W[i - 2], 17) ^ rr(W[i - 2], 19) ^ (W[i - 2] >>> 10)) + W[i - 7] + (rr(W[i - 15], 7) ^ rr(W[i - 15], 18) ^ (W[i - 15] >>> 3)) + W[i - 16] | 0;
                var t1 = h + (rr(e, 6) ^ rr(e, 11) ^ rr(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + W[i] | 0;
                var t2 = (rr(a, 2) ^ rr(a, 13) ^ rr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c)) | 0;
                h = g; g = f; f = e; e = d + t1 | 0; d = c; c = b; b = a; a = t1 + t2 | 0;
            }
            h0 = h0 + a | 0; h1 = h1 + b | 0; h2 = h2 + c | 0; h3 = h3 + d | 0; h4 = h4 + e | 0; h5 = h5 + f | 0; h6 = h6 + g | 0; h7 = h7 + h | 0;
        }
        return h0 >>> 0;
    }

    function post(body) {
        return fetch(location.pathname + location.search, {
            method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-SP-Cap': '1' }, body: JSON.stringify(body),
        }).then(function (r) { return r.json().catch(function () { return { error: 'Keine Antwort vom Server.' }; }); });
    }
    // gleichbleibender Zufall aus dem Startwert des Servers (Szene im Sucher)
    function rng(seed) { return function () { seed |= 0; seed = seed + 0x6D2B79F5 | 0; var t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; }; }
    function el(tag, cls, html) { var x = document.createElement(tag); if (cls) x.className = cls; if (html != null) x.innerHTML = html; return x; }

    function scene(seed) {
        var R = rng(seed), hue = 10 + R() * 35, s = '';
        s += '<defs><linearGradient id="spcapSky' + seed + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl(' + (hue + 200) + ' 40% 12%)"/><stop offset="1" stop-color="hsl(' + hue + ' 60% 22%)"/></linearGradient></defs>';
        s += '<rect width="320" height="180" fill="url(#e5capSky' + seed + ')"/>';
        for (var i = 0; i < 26; i++) s += '<circle cx="' + (R() * 320).toFixed(1) + '" cy="' + (R() * 70).toFixed(1) + '" r="' + (R() * 1.4 + .3).toFixed(2) + '" fill="#fff" opacity="' + (R() * .8 + .2).toFixed(2) + '"/>';
        s += '<path d="M0 120 Q80 ' + (95 + R() * 20).toFixed(1) + ' 160 112 T320 ' + (100 + R() * 20).toFixed(1) + ' V180 H0Z" fill="#14161a"/>';
        s += '<rect y="148" width="320" height="32" fill="#1d2a44"/><path d="M0 152 H320" stroke="#3b5288" stroke-width="1" opacity=".6"/>';   // See
        for (var i2 = 0; i2 < 7; i2++) { var x = 14 + i2 * 46 + R() * 14, th = 22 + R() * 16; s += '<path d="M' + x.toFixed(1) + ' ' + (124 - th).toFixed(1) + ' l9 ' + th.toFixed(1) + ' h-18z" fill="#1f2a24"/>'; }   // Bäume
        s += '<g transform="translate(' + (130 + R() * 40).toFixed(1) + ' 124)"><rect x="-20" y="-16" width="40" height="22" fill="#e8ecf4"/><path d="M-25 -16 L0 -34 L25 -16Z" fill="#2f6bff"/>'
            + '<rect x="-5" y="-6" width="10" height="12" fill="#1b1d21"/><rect x="-15" y="-11" width="7" height="7" fill="hsl(' + (hue + 25) + ' 100% 72%)"/><rect x="8" y="-11" width="7" height="7" fill="hsl(' + (hue + 25) + ' 100% 72%)"/></g>';   // Haus
        return s;
    }

    function init(box) {
        if (box.dataset.ready) return;
        box.dataset.ready = '1';
        var form = box.closest('form'), input = box.querySelector('input[name=spcap]'), btn = box.querySelector('.sp-cap-box');
        var title = box.querySelector('.sp-cap-txt b'), state = box.querySelector('.sp-cap-txt small'), bar = box.querySelector('.sp-cap-bar span');
        var level = box.dataset.level, wid = box.dataset.cap, busy = false, solved = false, chal = null;
        var submits = form ? Array.prototype.slice.call(form.querySelectorAll('button[type=submit], input[type=submit]')) : [];
        function lock(on) { submits.forEach(function (b) { b.disabled = on; }); }
        lock(true);
        if (form) form.addEventListener('submit', function (e) {   // Enter im Feld o. Ä.: ohne Freigabe nicht absenden
            if (solved) return;
            e.preventDefault(); e.stopImmediatePropagation();
            box.classList.remove('is-invisible');
            shake(); say(level === 'invisible' ? 'Einen Moment – Prüfung läuft …' : 'Bitte zuerst bestätigen.');
            if (level === 'invisible' && !busy) start();
        }, true);

        function say(t) { state.textContent = t; }
        function shake() { box.classList.remove('is-bad'); void box.offsetWidth; box.classList.add('is-bad'); }
        function reset(msg) {
            busy = false; chal = null; box.classList.remove('is-run', 'is-focus', 'is-alt');
            var f = box.querySelector('.sp-cap-focus'); if (f) f.remove();
            bar.style.width = '0'; btn.disabled = false;
            title.textContent = 'Ich bin ein Mensch'; say(msg || 'Ein Klick genügt');
            if (level === 'invisible') setTimeout(start, 600);
        }
        function done(token) {
            solved = true; busy = false; input.value = token;
            box.classList.remove('is-run', 'is-focus', 'is-alt', 'is-bad'); box.classList.add('is-ok');
            var f = box.querySelector('.sp-cap-focus'); if (f) f.remove();
            btn.disabled = true; title.textContent = 'Bestätigt'; say('Kein Bot – danke!');
            lock(false);
            if (box.hasAttribute('data-auto') && form) { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
            setTimeout(function () { solved = false; input.value = ''; lock(true); box.classList.remove('is-ok'); reset('Abgelaufen – bitte noch einmal bestätigen'); }, 9.5 * 60000);   // Freigabe gilt 10 Min.
        }
        function fail(r) {
            if (r && r.restart) { shake(); reset(r.error || 'Bitte noch einmal.'); return true; }
            return false;
        }

        function start() {
            if (busy || solved) return;
            busy = true; btn.disabled = true; box.classList.remove('is-bad'); box.classList.add('is-run');
            say('Signal wird geprüft …');
            post({ a: 'new', w: wid }).then(function (c) {
                if (c.error) { busy = false; box.classList.remove('is-run'); btn.disabled = false; say(c.error); shake(); return; }
                chal = c;
                var zeros = c.zeros | 0, limit = Math.pow(2, 32 - 4 * zeros), n = 0, expect = Math.pow(16, zeros), t0 = Date.now();
                (function chunk() {
                    var end = n + 3000;
                    for (; n < end; n++) if (sha256first(c.salt + n) < limit) break;
                    if (n < end) {   // gefunden
                        bar.style.width = '100%';
                        post({ a: 'pow', id: c.id, n: String(n) }).then(function (r) {
                            if (fail(r)) return;
                            if (r.token) return done(r.token);
                            if (r.next === 'focus') return focus(r);
                            busy = false; say(r.error || 'Fehler – bitte noch einmal.'); btn.disabled = false; box.classList.remove('is-run');
                        });
                        return;
                    }
                    bar.style.width = Math.min(92, 100 * (1 - Math.exp(-n / expect))).toFixed(1) + '%';
                    setTimeout(chunk, Date.now() - t0 > 20000 ? 10 : 0);
                })();
            }).catch(function () { busy = false; box.classList.remove('is-run'); btn.disabled = false; say('Keine Verbindung – bitte noch einmal.'); });
        }
        btn.addEventListener('click', start);

        /* ---------- Zusatzaufgabe: Bild scharf stellen ---------- */
        function focus(r) {
            box.classList.remove('is-run', 'is-invisible'); box.classList.add('is-focus');
            title.textContent = 'Noch ein Schritt'; say('Stell das Bild scharf');
            var wrap = el('div', 'sp-cap-focus'), target = +r.target, pos = +r.start, moves = 0, holdT = 0, sending = false;
            wrap.innerHTML = '<div class="sp-cap-fhead"><b>Stell das Bild scharf</b><button type="button" class="sp-cap-link" data-alt>Ohne Bild lösen</button></div>'
                + '<div class="sp-cap-vf"><svg class="sp-cap-scene" viewBox="0 0 320 180" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' + scene(r.seed | 0) + '</svg>'
                + '<div class="sp-cap-hud" aria-hidden="true"><span class="c c1"></span><span class="c c2"></span><span class="c c3"></span><span class="c c4"></span><span class="rec">REC</span><span class="fv"></span><span class="af"></span><span class="st">Fokusring ziehen</span></div></div>'
                + '<div class="sp-cap-ring" tabindex="0" role="slider" aria-label="Fokusring – mit Pfeiltasten drehen, bis das Bild scharf ist" aria-valuemin="0" aria-valuemax="100"><div class="sp-cap-ticks"></div><div class="sp-cap-nums"></div><span class="sp-cap-mark"></span></div>'
                + '<div class="sp-cap-rhint"><span>◀ Nah</span><span>Ziehen · Pfeiltasten</span><span>Fern ▶</span></div>'
                + '<div class="sp-cap-alt"><label></label><div><input class="input" inputmode="numeric" autocomplete="off" aria-label="Antwort"><button type="button" class="btn">Prüfen</button></div></div>'
                + '<p class="sp-cap-err" role="alert"></p>';
            box.append(wrap);
            var sc = wrap.querySelector('.sp-cap-scene'), vf = wrap.querySelector('.sp-cap-vf'), ring = wrap.querySelector('.sp-cap-ring'), err = wrap.querySelector('.sp-cap-err');
            var nums = wrap.querySelector('.sp-cap-nums');
            nums.innerHTML = ['0.3', '0.5', '0.8', '1.2', '2', '3', '5', '10', '∞'].map(function (t, i) { return '<span style="left:' + (i * 12.5) + '%">' + t + ' m</span>'; }).join('');
            function set(p, user) {
                pos = Math.max(0, Math.min(100, p)); if (user) moves++;
                var off = Math.abs(pos - target);
                sc.style.filter = 'blur(' + Math.min(9, off * .32).toFixed(2) + 'px)';
                wrap.querySelector('.sp-cap-ticks').style.backgroundPositionX = (-pos * 6) + 'px';
                nums.style.transform = 'translateX(' + (50 - pos) + '%)';
                wrap.querySelector('.fv').textContent = 'MF · ' + (0.3 * Math.pow(40, pos / 100)).toFixed(1) + ' m';
                ring.setAttribute('aria-valuenow', String(Math.round(pos)));
                var sharp = off < 2.2;
                vf.classList.toggle('is-sharp', sharp);
                wrap.querySelector('.st').textContent = sharp ? 'SCHARF – kurz halten' : off < 8 ? 'Fast …' : 'Fokusring ziehen';
                clearTimeout(holdT);
                if (sharp && user) holdT = setTimeout(send, 650);
            }
            function send() {
                if (sending) return; sending = true;
                post({ a: 'focus', id: r.id || chal.id, pos: pos, moves: moves }).then(function (x) {
                    sending = false;
                    if (fail(x)) return;
                    if (x.token) return done(x.token);
                    err.textContent = x.error || 'Bitte noch einmal.';
                });
            }
            set(pos, false);
            var drag = null;
            ring.addEventListener('pointerdown', function (e) { drag = { x: e.clientX, p: pos }; ring.setPointerCapture(e.pointerId); });
            ring.addEventListener('pointermove', function (e) { if (drag) set(drag.p - (e.clientX - drag.x) / ring.clientWidth * 60, true); });
            ring.addEventListener('pointerup', function () { drag = null; });
            ring.addEventListener('pointercancel', function () { drag = null; });
            ring.addEventListener('keydown', function (e) {
                var st = e.shiftKey ? 5 : 1;
                if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { e.preventDefault(); set(pos - st, true); }
                if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { e.preventDefault(); set(pos + st, true); }
            });
            // ohne Bild: Frage in Worten
            var altIn = wrap.querySelector('.sp-cap-alt input'), altQ = wrap.querySelector('.sp-cap-alt label');
            function ask() {
                post({ a: 'alt', id: chal.id }).then(function (x) {
                    if (fail(x)) return;
                    box.classList.add('is-alt'); altQ.textContent = x.q || ''; altIn.value = ''; altIn.focus();
                });
            }
            function answer() {
                post({ a: 'answer', id: chal.id, answer: altIn.value }).then(function (x) {
                    if (fail(x)) return;
                    if (x.token) return done(x.token);
                    err.textContent = x.error || 'Leider falsch.'; shake(); ask();
                });
            }
            wrap.querySelector('[data-alt]').addEventListener('click', ask);
            wrap.querySelector('.sp-cap-alt button').addEventListener('click', answer);
            altIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); answer(); } });
            setTimeout(function () { ring.focus({ preventScroll: true }); }, 60);
        }

        if (level === 'invisible') setTimeout(start, 300);
    }

    function boot() { Array.prototype.forEach.call(document.querySelectorAll('.sp-cap'), init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
