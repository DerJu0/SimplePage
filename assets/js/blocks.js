/* =====================================================================
   SimplePage – Verhalten der neuen Pagebuilder-Bausteine (lädt site.js nur, wenn ein [data-spb] auf der Seite ist)
   hotspots Bild mit Hotspots: Punkt/Listeneintrag → Text-Blase
   tabs     Reiter: Klick und Pfeiltasten (Barrierefreiheit wie bei WAI-ARIA-Tabs)
   notice   Hinweis-Box: „Schließen“ wird im Browser gemerkt
   popup    Pop-up: Knopf/Link auf #Name, beim Betreten der Seite, Esc/Rand/× schließt
   map      Karte: erst nach Klick laden (Datenschutz)
   pano     360°-Panorama: ziehen, Pfeiltasten, langsames Drehen
   polaroid Polaroid-Stapel: oberstes Foto anklicken → legt sich nach hinten
   galfold  Galerie einklappen (offen/erste Reihe/Vorschaubilder – Feld „Einklappen“ im Baustein „Galerie“)
   jumpnav  Navigation (Sprungmarken): weich zum Baustein springen, aktuellen Abschnitt markieren, mitlaufende Leiste
   loupe    Bild mit Lupe · story Foto-Story · parallax Parallax-Ebenen
   hscroll  Horizontales Scroll-Band · booking Termin-Anfrage (Kalender) · press Presse-Download · live Live-Status
   ===================================================================== */
(function () {
'use strict';
var d = document, still = matchMedia('(prefers-reduced-motion: reduce)').matches;
var $ = function (s, r) { return (r || d).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };
var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* egal */ } } };

// Pop-ups der Seite: Name → öffnen. Ein Klick-Abfänger für alle Links auf #Name (auch aus anderen Bausteinen)
var POPS = {};
window.SPPop = function (id) { if (POPS[id]) POPS[id](); };   // für die Pagebuilder-Vorschau (dort blockiert die Vorschau alle Links)
d.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href*="#"]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
    var u; try { u = new URL(a.href, location.href); } catch (err) { return; }
    var id = decodeURIComponent(u.hash.slice(1));
    if (!id || !POPS[id] || u.pathname !== location.pathname) return;
    e.preventDefault();
    POPS[id]();
});

var INIT = {
    hotspots: function (el) {
        var spots = $$('[data-hs]', el), pops = $$('[data-hs-pop]', el), lis = $$('[data-hs-li]', el), cur = null;
        var show = function (i) {
            cur = cur === i ? null : i;
            pops.forEach(function (p) { p.hidden = +p.getAttribute('data-hs-pop') !== cur; });
            spots.forEach(function (s) { var on = +s.getAttribute('data-hs') === cur; s.classList.toggle('is-on', on); s.setAttribute('aria-expanded', on ? 'true' : 'false'); });
            lis.forEach(function (l) { l.classList.toggle('is-on', +l.getAttribute('data-hs-li') === cur); });
        };
        spots.forEach(function (s) { s.addEventListener('click', function (e) { e.stopPropagation(); show(+s.getAttribute('data-hs')); }); });
        lis.forEach(function (l) {
            var i = +l.getAttribute('data-hs-li');
            l.addEventListener('click', function () { show(i); });
            l.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(i); } });
        });
        d.addEventListener('click', function (e) { if (cur !== null && !e.target.closest('.pb-hs-pop, [data-hs-li]')) show(cur); });
        d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && cur !== null) show(cur); });
    },

    tabs: function (el) {
        var tabs = $$('[role="tab"]', el), panels = $$('[role="tabpanel"]', el);
        var sel = function (i, focus) {
            tabs.forEach(function (t, k) { t.setAttribute('aria-selected', k === i ? 'true' : 'false'); t.tabIndex = k === i ? 0 : -1; });
            panels.forEach(function (p, k) { p.hidden = k !== i; if (k === i) { p.classList.remove('is-in'); void p.offsetWidth; p.classList.add('is-in'); } });
            if (focus) tabs[i].focus();
        };
        tabs.forEach(function (t, i) {
            t.addEventListener('click', function () { sel(i); });
            t.addEventListener('keydown', function (e) {
                var n = tabs.length, k = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                if (k) { e.preventDefault(); sel((i + k + n) % n, true); }
                else if (e.key === 'Home') { e.preventDefault(); sel(0, true); }
                else if (e.key === 'End') { e.preventDefault(); sel(n - 1, true); }
            });
        });
    },

    notice: function (el) {
        var key = 'sp-note-' + el.getAttribute('data-note-id');
        if (store.get(key) === '1' && !d.documentElement.hasAttribute('data-pb-preview')) { el.hidden = true; return; }
        var x = $('[data-note-close]', el);
        if (x) x.addEventListener('click', function () { store.set(key, '1'); el.classList.add('is-out'); setTimeout(function () { el.hidden = true; }, 250); });
    },

    // Pop-up: <dialog> im Baustein; öffnet über Links auf #Name (eigener „i“-Knopf, Hinweis-Box-Symbol, beliebige Knöpfe),
    // beim Betreten der Seite (Verzögerung, „wie oft“) oder wenn die Adresse mit #Name aufgerufen wird
    popup: function (el) {
        var dlg = $('dialog', el), id = el.getAttribute('data-pop');
        if (!dlg || !id) return;
        var preview = el.hasAttribute('data-pb') || el.hasAttribute('data-pop-preview');   // nur in der Pagebuilder-Vorschau → dort nicht von selbst öffnen
        // Dialog an <body> hängen: Eltern mit transform/overflow (Einblend-Animationen) sollen ihn nicht beeinflussen
        d.body.appendChild(dlg);
        var open = function () {
            if (dlg.open) return;
            // Link aus einem anderen Pop-up → das alte schließen statt zu stapeln (Fokus geht danach an dessen Auslöser zurück)
            var prev = null;
            $$('dialog.pb-pop-dlg[open]').forEach(function (o) { prev = o._splast; o._splast = null; if (o.close) o.close(); else o.removeAttribute('open'); });
            dlg._splast = prev || d.activeElement;
            if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
            d.documentElement.classList.add('pb-pop-lock');
        };
        var close = function () {
            if (!dlg.open) return;
            dlg.classList.add('is-out');
            setTimeout(function () { dlg.classList.remove('is-out'); if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); done(); }, still ? 0 : 180);
        };
        // Aufräumen nach dem Schließen – direkt aus close() und zusätzlich beim close-Ereignis (anderer Weg zu, z. B. Browser selbst);
        // nur wenn wirklich zu: manche Browser melden ein close-Ereignis schon, während der Dialog noch offen ist
        var done = function () {
            if (dlg.open) return;
            d.documentElement.classList.toggle('pb-pop-lock', !!$('dialog.pb-pop-dlg[open]'));
            if (location.hash === '#' + id && history.replaceState) history.replaceState(null, '', location.pathname + location.search);
            var back = dlg._splast; dlg._splast = null;   // null = an ein anderes Pop-up übergeben → Fokus nicht wegnehmen
            if (back && back.focus) try { back.focus({ preventScroll: true }); } catch (e) { /* egal */ }
        };
        dlg.addEventListener('close', function () { setTimeout(done, 0); });
        dlg.addEventListener('cancel', function (e) { e.preventDefault(); close(); });   // Esc: mit Ausblenden
        dlg.addEventListener('click', function (e) {
            if (e.target.closest('[data-pop-close]')) { close(); return; }
            if (e.target === dlg) {   // Klick auf den abgedunkelten Rand
                var r = dlg.getBoundingClientRect();
                if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) close();
            }
        });
        POPS[id] = open;
        if (location.hash === '#' + id) setTimeout(open, 300);
        else if (el.getAttribute('data-pop-trigger') === 'enter' && !preview) {
            var freq = el.getAttribute('data-pop-freq'), key = 'sp-pop-' + id + '-' + el.getAttribute('data-pop-ver');
            var seen = freq === 'once' ? store.get(key) === '1' : freq === 'session' ? (function () { try { return sessionStorage.getItem(key) === '1'; } catch (e) { return false; } })() : false;
            if (!seen) setTimeout(function () {
                if (freq === 'once') store.set(key, '1');
                if (freq === 'session') try { sessionStorage.setItem(key, '1'); } catch (e) { /* egal */ }
                open();
            }, (+el.getAttribute('data-pop-delay') || 0) * 1000);
        }
    },

    map: function (el) {
        var b = $('[data-map-embed]', el);
        if (!b) return;
        b.addEventListener('click', function () {
            var f = d.createElement('iframe');
            f.src = b.getAttribute('data-map-embed'); f.title = b.getAttribute('data-map-title') || 'Karte';
            f.loading = 'lazy'; f.referrerPolicy = 'no-referrer-when-downgrade'; f.className = 'pb-map-frame';
            b.parentNode.classList.add('is-loaded'); b.replaceWith(f);
        });
    },

    // Polaroid-Stapel: oberstes Foto anklicken (oder Enter) → fliegt zur Seite und legt sich nach hinten
    polaroid: function (el) {
        var cards = $$('.pb-pol-card', el), order = cards.map(function (_, i) { return i; }), busy = false;
        var place = function () {
            var n = order.length;
            order.forEach(function (ci, pos) {   // pos 0 = unten, n-1 = oben
                var c = cards[ci], top = pos === n - 1;
                c.style.zIndex = pos + 1; c.style.setProperty('--o', n - 1 - pos);
                c.classList.toggle('is-top', top); c.tabIndex = top ? 0 : -1; c.setAttribute('aria-hidden', top ? 'false' : 'true');
            });
        };
        var next = function () {
            if (busy || order.length < 2) return;
            var c = cards[order[order.length - 1]], hadFocus = d.activeElement === c;
            busy = true; c.classList.add('is-out');
            setTimeout(function () {
                order.unshift(order.pop()); c.classList.remove('is-out'); place(); busy = false;
                if (hadFocus) cards[order[order.length - 1]].focus();
            }, still ? 0 : 380);
        };
        cards.forEach(function (c) {
            c.addEventListener('click', function () { if (c.classList.contains('is-top')) next(); });
            c.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && c.classList.contains('is-top')) { e.preventDefault(); next(); } });
        });
        place();
    },

    /* Galerie einklappen (data-fold): open = offen, einklappbar · peek = eingeklappt, erste Reihe sichtbar · strip = eingeklappt, kleine Vorschaubilder.
       Ohne JS bleibt die Galerie ganz offen. Passt alles in eine Reihe (peek/open), gibt es keinen Knopf. CSS: .pb-galc in site.css */
    galfold: function (sec) {
        var gal = $(':scope > .pb-gal', sec); if (!gal) return;
        var figs = $$('.pb-gal-fig', gal), n = figs.length; if (n < 2) return;
        var fold = sec.getAttribute('data-fold'), MODE = fold === 'strip' ? 'strip' : 'peek';
        var CHEV = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
        var body = d.createElement('div');
        body.className = 'pb-galc-body'; body.id = 'pb-galc-' + Math.random().toString(36).slice(2, 8);
        gal.before(body); body.append(gal);
        sec.classList.add('pb-galc', 'mode-' + MODE);

        // Höhe der ersten Reihe (bei Masonry: Unterkante des höchsten Bildes, das oben beginnt)
        var firstRow = function () {
            var top = figs[0].getBoundingClientRect().top, h = 0;
            figs.forEach(function (f) { var r = f.getBoundingClientRect(); if (r.top - top < 8) h = Math.max(h, r.bottom - top); });
            return Math.ceil(h);
        };

        // Knopf: in die Kopfzeile neben den Zähler – ohne Überschrift eine eigene Zeile darüber
        var btn = d.createElement('button');
        btn.type = 'button'; btn.className = 'btn btn-ghost pb-galc-toggle'; btn.setAttribute('aria-controls', body.id);
        var head = $(':scope > .panel-head', sec);
        if (head) {
            var chip = $(':scope > .chip', head), wrap = d.createElement('div');
            wrap.className = 'pb-galc-head';
            if (chip) { chip.before(wrap); wrap.append(chip); } else head.append(wrap);
            wrap.append(btn);
        } else {
            var solo = d.createElement('div'); solo.className = 'pb-galc-solo'; solo.append(btn); body.before(solo);
        }

        // Vorschau: Verlauf + „Alle n Bilder anzeigen“
        var more = d.createElement('div'); more.className = 'pb-galc-more';
        more.innerHTML = '<button type="button" class="btn btn-silver"><span>Alle ' + n + ' Bilder anzeigen</span></button>';
        body.append(more);

        // Leiste: bis zu 6 kleine Vorschaubilder + „+n“
        var strip = null;
        if (MODE === 'strip') {
            strip = d.createElement('div'); strip.className = 'pb-galc-strip';
            var show = Math.min(n, 6);
            for (var i = 0; i < show; i++) {
                var im = $('img', figs[i]), t = d.createElement('button');
                t.type = 'button'; t.setAttribute('aria-label', 'Galerie aufklappen (Bild ' + (i + 1) + ')'); t.setAttribute('data-idx', i);
                if (im) { var c = d.createElement('img'); c.src = im.currentSrc || im.src; c.alt = ''; c.loading = 'lazy'; c.decoding = 'async'; t.append(c); }
                strip.append(t);
            }
            if (n > show) { var r = d.createElement('button'); r.type = 'button'; r.className = 'pb-galc-rest'; r.textContent = '+' + (n - show); r.setAttribute('aria-label', 'Alle ' + n + ' Bilder anzeigen'); strip.append(r); }
            body.before(strip);
        }

        var open = true, tm = 0;
        var set = function (o, anim) {
            open = o;
            sec.classList.toggle('is-open', o); sec.classList.toggle('is-closed', !o);
            btn.setAttribute('aria-expanded', String(o));
            btn.innerHTML = CHEV + '<span>' + (o ? 'Einklappen' : (MODE === 'strip' ? 'Aufklappen' : 'Alle zeigen')) + '</span>';
            var target = o ? gal.scrollHeight : (MODE === 'peek' ? firstRow() : 0);
            clearTimeout(tm);
            if (!anim || still) body.style.maxHeight = o ? 'none' : target + 'px';
            else {
                body.style.maxHeight = body.getBoundingClientRect().height + 'px';
                void body.offsetHeight;   // Startwert übernehmen, dann animieren
                body.style.maxHeight = target + 'px';
                if (o) tm = setTimeout(function () { if (open) body.style.maxHeight = 'none'; }, 560);   // offen: danach ohne Grenze (Bilder dürfen wachsen)
            }
            // Versteckte Bilder nicht per Tab/Screenreader erreichbar
            var cut = firstRow(), top0 = gal.getBoundingClientRect().top;
            figs.forEach(function (f) { f.inert = !o && (MODE === 'strip' || f.getBoundingClientRect().top - top0 >= cut - 4); });
        };
        // Passt alles in eine Reihe: Einklappen bringt nichts → Knopf weg, Galerie offen
        var oneRow = function () { return MODE === 'peek' && firstRow() >= gal.scrollHeight - 4; };
        var init = function () {
            var no = oneRow();
            btn.hidden = no; sec.classList.toggle('is-flat', no);
            set(no ? true : fold === 'open' ? true : false, false);
        };

        btn.addEventListener('click', function () {
            var o = !open; set(o, true);
            if (!o && sec.getBoundingClientRect().top < 0) sec.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });   // beim Zuklappen nicht im Leeren stehen
        });
        $('button', more).addEventListener('click', function () { set(true, true); });
        if (strip) strip.addEventListener('click', function (e) {
            var t = e.target.closest('button'); if (!t) return;
            set(true, true);
            var ix = t.getAttribute('data-idx');
            if (ix !== null) setTimeout(function () { var g = $('.gallery-item', figs[+ix]); if (g) g.focus({ preventScroll: true }); }, 60);
        });

        // Bilder laden nach (lazy) bzw. Fenstergröße ändert sich → Höhen nachziehen
        var refit = function () { if (!open) set(false, false); else if (oneRow() !== sec.classList.contains('is-flat')) init(); };
        $$('img', gal).forEach(function (im) { if (!im.complete) im.addEventListener('load', refit, { once: true }); });
        var rt; addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(refit, 120); });
        init();
    },

    pano: function (el) {
        var img = $('.pb-pano-img', el), deg = $('[data-pano-deg]', el), cmp = $('.pb-pano-cmp i', el);
        var loop = el.getAttribute('data-loop') === '1', auto = el.getAttribute('data-auto') === '1' && !still;
        var W = 0, off = 0, drag = null, idle = 0, vis = true, raf = 0;
        var pic = new Image();
        pic.onload = function () { img.style.backgroundImage = 'url("' + pic.src + '")'; fit(); el.classList.add('is-ready'); tick(); };
        // Panoramen sind oft 5–15 MB groß → erst laden, wenn der Baustein in die Nähe des Bildschirms kommt
        var load = function () { if (!pic.src) pic.src = el.getAttribute('data-src'); };
        if ('IntersectionObserver' in window) {
            var lio = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { lio.disconnect(); load(); } }, { rootMargin: '600px 0px' });
            lio.observe(el);
        } else load();
        function fit() { var h = el.clientHeight; W = pic.naturalWidth ? Math.round(pic.naturalWidth * h / pic.naturalHeight) : 0; img.style.backgroundSize = W + 'px 100%'; img.style.backgroundRepeat = loop ? 'repeat-x' : 'no-repeat'; set(); }
        function set() {
            if (!W) return;
            if (!loop) off = Math.min(0, Math.max(el.clientWidth - W, off));   // ohne Rundum: am Rand anhalten
            img.style.backgroundPosition = off + 'px 0';
            var a = Math.round(((-off % W + W) % W) / W * 360);
            if (deg) deg.textContent = a + '°';
            if (cmp) cmp.style.transform = 'rotate(' + a + 'deg)';
        }
        function tick() {
            raf = 0;
            if (auto && vis && !drag && performance.now() > idle && !d.hidden) { off -= .35; if (!loop && off <= el.clientWidth - W) off = 0; set(); }
            if (auto && vis) raf = requestAnimationFrame(tick);
        }
        el.addEventListener('pointerdown', function (e) { drag = e.clientX; el.classList.add('is-drag'); el.setPointerCapture(e.pointerId); });
        el.addEventListener('pointermove', function (e) { if (drag === null) return; off += e.clientX - drag; drag = e.clientX; set(); });
        var end = function () { drag = null; el.classList.remove('is-drag'); idle = performance.now() + 3000; };
        el.addEventListener('pointerup', end); el.addEventListener('pointercancel', end);
        el.addEventListener('keydown', function (e) { var k = { ArrowLeft: 60, ArrowRight: -60 }[e.key]; if (k) { e.preventDefault(); off += k; idle = performance.now() + 3000; set(); } });
        addEventListener('resize', fit);
        if ('IntersectionObserver' in window) new IntersectionObserver(function (es) { vis = es[0].isIntersecting; if (vis && !raf && auto) tick(); }).observe(el);
    },

    /* Navigation (Sprungmarken): Klick → weich zum Baustein (unter der festen Kopfzeile und einer mitlaufenden Leiste),
       Adresse bekommt #ziel ohne neuen Verlaufseintrag; der Abschnitt im Bild wird markiert (aria-current), die Leiste scrollt
       am Handy mit. Mitlaufend: --jn-top = Unterkante der Kopfzeile der Website. */
    jumpnav: function (el) {
        var links = $$('a[data-jn]', el), list = $('.pb-jn-list', el);
        var items = links.map(function (a) { return { a: a, t: d.getElementById(a.getAttribute('data-jn')) }; }).filter(function (x) { return x.t; });
        if (!items.length) return;
        var sticky = el.classList.contains('is-sticky');
        // Baustein mit Design-Einstellungen liegt in einem Rahmen .pb-d – dann läuft der Rahmen mit (sticky wirkt sonst nur darin)
        var host = sticky && el.parentElement && el.parentElement.classList.contains('pb-d') ? el.parentElement : null;
        if (host) host.classList.add('pb-jn-host');
        // Steht die Leiste oben? Sie sitzt an der Mitlauf-Linie und der Baustein davor ist schon darüber hinaus → kompakt (ohne Überschrift).
        // (Kein Merker-Element: das gäbe in der Inhaltsspalte zusätzlichen Abstand.)
        var box = host || el;
        var isStuck = function () {
            if (!sticky) return false;
            var top = headBottom() + 8, r = box.getBoundingClientRect(), prev = box.previousElementSibling;
            return Math.abs(r.top - top) < 2 && (prev ? prev.getBoundingClientRect().bottom < top - 4 : scrollY > 0);
        };
        var headBottom = function () { var tb = d.getElementById('topbar'); if (!tb) return 0; var r = tb.getBoundingClientRect(); return r.bottom > 0 && getComputedStyle(tb).position.match(/fixed|sticky/) ? r.bottom : 0; };
        var offset = function () { return headBottom() + (sticky ? el.offsetHeight + 8 : 0) + 14; };
        var setTop = function () { var v = Math.round(headBottom() + 8) + 'px'; el.style.setProperty('--jn-top', v); if (host) host.style.setProperty('--jn-top', v); };
        items.forEach(function (x) {
            x.a.addEventListener('click', function (e) {
                if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
                e.preventDefault();   // auch in der Pagebuilder-Vorschau (dort sind Links sonst gesperrt)
                var y = x.t.getBoundingClientRect().top + scrollY - offset();
                scrollTo({ top: Math.max(0, y), behavior: still ? 'auto' : 'smooth' });
                try { history.replaceState(null, '', '#' + x.a.getAttribute('data-jn')); } catch (err) { /* egal */ }
                if (!x.t.hasAttribute('tabindex')) x.t.setAttribute('tabindex', '-1');
                setTimeout(function () { try { x.t.focus({ preventScroll: true }); } catch (err) { /* egal */ } }, still ? 0 : 450);
                mark(x);
            });
        });
        var cur = null;
        var mark = function (x) {
            if (x === cur) return;
            cur = x;
            items.forEach(function (y) { var on = y === x; y.a.classList.toggle('is-on', on); if (on) y.a.setAttribute('aria-current', 'true'); else y.a.removeAttribute('aria-current'); });
            // Leiste (am Handy waagerecht scrollbar): aktiven Eintrag sichtbar halten, ohne die Seite zu bewegen
            if (x && list && list.scrollWidth > list.clientWidth) { var l = x.a.offsetLeft - (list.clientWidth - x.a.offsetWidth) / 2; list.scrollTo({ left: Math.max(0, l), behavior: still ? 'auto' : 'smooth' }); }
        };
        var queued = false;
        var spy = function () {
            queued = false;
            if (sticky) el.classList.toggle('is-stuck', isStuck());
            var line = offset() + 30, hit = null;
            items.forEach(function (x) { if (x.t.getBoundingClientRect().top <= line) hit = x; });
            // ganz unten angekommen: letzter Eintrag, auch wenn sein Baustein nicht bis oben reicht
            if (innerHeight + scrollY >= d.documentElement.scrollHeight - 4) hit = items[items.length - 1];
            mark(hit);
        };
        addEventListener('scroll', function () { if (!queued) { queued = true; requestAnimationFrame(spy); } }, { passive: true });
        addEventListener('resize', function () { setTop(); spy(); });
        setTop(); spy();
    },

    /* Bild mit Lupe: Linse folgt Maus/Finger, zeigt die größte Bildfassung (lädt erst beim ersten Darüberfahren).
       Am Handy: Finger halten → Lupe über dem Finger, Ziehen bewegt sie (Seite scrollt dabei nicht). */
    loupe: function (el) {
        var box = $('.pb-lp-box', el), lens = $('.pb-lp-lens', el); if (!box || !lens) return;
        var z = parseFloat(box.getAttribute('data-zoom')) || 2.5, loaded = false, hold = null, touchOn = false;
        var load = function () { if (!loaded) { loaded = true; lens.style.backgroundImage = 'url("' + box.getAttribute('data-full').replace(/"/g, '%22') + '")'; } };
        var move = function (e) {
            var r = box.getBoundingClientRect(), x = Math.max(0, Math.min(r.width, e.clientX - r.left)), y = Math.max(0, Math.min(r.height, e.clientY - r.top)), dd = lens.offsetWidth / 2;
            lens.style.left = x + 'px'; lens.style.top = y + 'px';
            lens.style.backgroundSize = (r.width * z) + 'px ' + (r.height * z) + 'px';
            lens.style.backgroundPosition = (dd - x * z) + 'px ' + (dd - y * z) + 'px';
        };
        var on = function (e) { load(); box.classList.add('is-on'); move(e); };
        var off = function () { box.classList.remove('is-on', 'is-touch'); touchOn = false; clearTimeout(hold); };
        box.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') on(e); });
        box.addEventListener('pointermove', function (e) { if (e.pointerType === 'mouse' || touchOn) move(e); });
        box.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') off(); });
        // Touch: kurz halten (250 ms) – so bleibt normales Scrollen über das Bild möglich
        box.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse') return;
            load(); clearTimeout(hold);
            hold = setTimeout(function () { touchOn = true; box.classList.add('is-touch'); on(e); try { box.setPointerCapture(e.pointerId); } catch (err) { /* egal */ } }, 250);
        });
        box.addEventListener('pointerup', function (e) { if (e.pointerType !== 'mouse') off(); });
        box.addEventListener('pointercancel', function (e) { if (e.pointerType !== 'mouse') off(); });
        box.addEventListener('touchmove', function (e) { if (touchOn) e.preventDefault(); }, { passive: false });
        box.addEventListener('contextmenu', function (e) { if (touchOn) e.preventDefault(); });
    },

    /* Foto-Story: die Karte in der Bildschirmmitte bestimmt das Bild; Bühne sitzt unter der festen Kopfzeile */
    story: function (el) {
        var imgs = $$('[data-st-img]', el), cards = $$('[data-st]', el), no = $('[data-st-no]', el);
        headVar(el);
        var show = function (i) {
            imgs.forEach(function (im) { im.classList.toggle('is-on', +im.getAttribute('data-st-img') === i); });
            if (no) no.textContent = (i + 1 < 10 ? '0' : '') + (i + 1);
            // nächstes Bild schon laden (lazy würde sonst erst beim Einblenden laden)
            var nx = imgs[i + 1]; if (nx && nx.loading === 'lazy') nx.loading = 'eager';
        };
        // aktiv = letzte Karte, deren Oberkante die Bildschirmmitte erreicht hat (auch bei Sprüngen, z. B. über Sprungmarken)
        var cur = 0;
        onScroll(el, function () {
            var line = innerHeight * .58, hit = 0;
            cards.forEach(function (c, k) { if (c.getBoundingClientRect().top < line) hit = k; });
            if (hit !== cur) { cur = hit; show(hit); }
        });
    },

    /* Parallax-Ebenen: Abstand der Kachelmitte zur Bildschirmmitte × Tempo der Ebene × Stärke */
    parallax: function (el) {
        if (still) return;
        var k = parseFloat(el.getAttribute('data-depth')) || 1, layers = $$('[data-speed]', el);
        onScroll(el, function () {
            var r = el.getBoundingClientRect(), c = r.top + r.height / 2 - innerHeight / 2;
            layers.forEach(function (l) { l.style.transform = 'translate3d(0,' + (c * parseFloat(l.getAttribute('data-speed')) * k).toFixed(1) + 'px,0)'; });
        });
    },

    /* Horizontales Scroll-Band: Höhe = Bandbreite − sichtbare Breite + Bandhöhe; Scrollen schiebt das Band seitlich.
       Bei „Weniger Bewegung“ bleibt es seitlich wischbar (Grundzustand ohne .is-pin). */
    hscroll: function (el) {
        if (still) return;
        var track = $('.pb-hs-track', el), pin = $('.pb-hs-pin', el), row = $('.pb-hs-row', el); if (!track || !pin || !row) return;
        el.classList.add('is-pin'); headVar(el);
        var dist = 0;
        var size = function () {
            dist = Math.max(0, row.scrollWidth - pin.clientWidth);
            track.style.height = dist > 0 ? (pin.offsetHeight + dist) + 'px' : '';
        };
        var tick = function () {
            if (!dist) { row.style.transform = ''; return; }
            var top = parseFloat(getComputedStyle(pin).top) || 0, r = track.getBoundingClientRect();
            var p = Math.max(0, Math.min(1, (top - r.top) / dist));
            row.style.transform = 'translate3d(' + (-dist * p).toFixed(1) + 'px,0,0)';
        };
        size();
        $$('img', row).forEach(function (im) { if (!im.complete) im.addEventListener('load', function () { size(); tick(); }, { once: true }); });
        addEventListener('resize', function () { size(); tick(); });
        onScroll(el, tick, true);
    },

    /* Termin-Anfrage: Monatskalender aus den Server-Daten (belegt, frühester/spätester Tag, Wochentage) */
    booking: function (el) {
        var cal = $('.pb-bk-cal', el); if (!cal) return;
        var busy = {}; try { JSON.parse(cal.getAttribute('data-busy') || '[]').forEach(function (x) { busy[x] = 1; }); } catch (e) { /* egal */ }
        var min = cal.getAttribute('data-min'), max = cal.getAttribute('data-max'), wd = cal.getAttribute('data-wd'), sel = cal.getAttribute('data-sel') || '';
        var grid = $('.pb-bk-days', el), label = $('.pb-bk-month', el), prev = $('[data-bk-prev]', el), next = $('[data-bk-next]', el);
        var inp = $('[data-bk-date]', el), picked = $('[data-bk-picked]', el);
        var iso = function (y, m, dd) { return y + '-' + (m < 9 ? '0' : '') + (m + 1) + '-' + (dd < 10 ? '0' : '') + dd; };
        var start = (sel || min).split('-'), y = +start[0], m = +start[1] - 1;
        var today = new Date(), tIso = iso(today.getFullYear(), today.getMonth(), today.getDate());
        var long = function (s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]).toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); };
        var pick = function (s) { sel = s; inp.value = s; picked.textContent = long(s); picked.classList.add('is-set'); draw(); };
        var draw = function () {
            label.textContent = new Date(y, m, 1).toLocaleDateString('de-DE', { month: 'long', year: 'numeric' });
            var first = (new Date(y, m, 1).getDay() + 6) % 7, days = new Date(y, m + 1, 0).getDate(), html = '';
            ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'].forEach(function (n) { html += '<span class="pb-bk-dn" aria-hidden="true">' + n + '</span>'; });
            for (var k = 0; k < first; k++) html += '<span></span>';
            for (var dd = 1; dd <= days; dd++) {
                var s = iso(y, m, dd), w = (first + dd - 1) % 7, isB = !!busy[s];
                var no = s < min || s > max || isB || (wd === 'weekend' && w < 4) || (wd === 'weekday' && w > 4);
                html += '<button type="button" class="pb-bk-day' + (isB ? ' is-busy' : '') + (s === sel ? ' is-sel' : '') + (s === tIso ? ' is-today' : '') + '" data-d="' + s + '"'
                    + (no ? ' disabled' : '') + ' aria-pressed="' + (s === sel) + '" aria-label="' + long(s) + (isB ? ', belegt' : no ? ', nicht wählbar' : ', frei') + '">' + dd + '</button>';
            }
            grid.innerHTML = html;
            // Monate vor dem frühesten bzw. nach dem spätesten wählbaren Tag gibt es nicht
            prev.disabled = iso(m === 0 ? y - 1 : y, m === 0 ? 11 : m - 1, 1).slice(0, 7) < min.slice(0, 7);
            next.disabled = iso(m === 11 ? y + 1 : y, m === 11 ? 0 : m + 1, 1).slice(0, 7) > max.slice(0, 7);
        };
        grid.addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (b && !b.disabled) pick(b.getAttribute('data-d')); });
        prev.addEventListener('click', function () { if (--m < 0) { m = 11; y--; } draw(); });
        next.addEventListener('click', function () { if (++m > 11) { m = 0; y++; } draw(); });
        draw();
        if (sel) picked.classList.add('is-set');
        // Senden ohne gewählten Tag: Hinweis statt leerer Anfrage
        var form = cal.closest('form');
        if (form) form.addEventListener('submit', function (e) {
            if (!inp.value) { e.preventDefault(); picked.classList.remove('is-set'); picked.textContent = 'Bitte zuerst im Kalender einen freien Tag wählen'; picked.style.borderColor = 'var(--sp-err)'; grid.scrollIntoView({ block: 'nearest', behavior: still ? 'auto' : 'smooth' }); }
        });
    },

    /* Presse-Download: Zähler, „Alle auswählen“ */
    press: function (el) {
        var boxes = $$('input[data-pr-box]:not(:disabled)', el), zip = $('[data-pr-zip]', el), n = $('[data-pr-n]', el), all = $('[data-pr-all]', el);
        var upd = function () {
            var c = boxes.filter(function (b) { return b.checked; }).length;
            if (n) n.textContent = c; if (zip) zip.disabled = !c;
            if (all) $('span', all).textContent = c && c === boxes.length ? 'Auswahl aufheben' : 'Alle auswählen';
        };
        boxes.forEach(function (b) { b.addEventListener('change', upd); });
        if (all) all.addEventListener('click', function () { var on = !boxes.every(function (b) { return b.checked; }); boxes.forEach(function (b) { b.checked = on; }); upd(); });
        upd();
    },

    /* Cover-Regal: Sortieren (Menü), Suche (Titel, Kategorie, Ort), Zähler, 3D-Neigung zur Maus.
       Die Großansicht (data-gallery) nimmt nur sichtbare Cover in der aktuellen Reihenfolge. */
    cover: function (el) {
        var list = $('[data-cv-list]', el), items = $$('.pb-cv-item', el), sel = $('[data-cv-sort]', el), q = $('[data-cv-q]', el);
        var cnt = $('[data-cv-count]', el), empty = $('[data-cv-empty]', el);
        var by = function (a, b, k) { return (a.getAttribute('data-' + k) || '').localeCompare(b.getAttribute('data-' + k) || '', 'de'); };
        var idx = function (a, b) { return +a.getAttribute('data-i') - +b.getAttribute('data-i'); };
        function sort() {
            var v = sel.value;
            items.slice().sort(function (a, b) {
                if (v === 'new') return by(b, a, 'date') || idx(a, b);
                if (v === 'old') return by(a, b, 'date') || idx(a, b);
                if (v === 'cat') return by(a, b, 'cat') || by(a, b, 't');
                if (v === 'list') return idx(a, b);
                return by(a, b, 't') || idx(a, b);
            }).forEach(function (it) { list.appendChild(it); });
        }
        function filter() {
            var s = q.value.trim().toLowerCase(), n = 0;
            items.forEach(function (it) {
                var ok = !s || ['t', 'cat', 'place'].some(function (k) { return (it.getAttribute('data-' + k) || '').indexOf(s) > -1; });
                it.hidden = !ok; if (ok) n++;
            });
            if (cnt) cnt.textContent = '(' + n + ')';
            if (empty) empty.hidden = n > 0;
        }
        if (sel) sel.addEventListener('change', sort);
        if (q) q.addEventListener('input', filter);
        // 3D-Neigung zur Maus (nur mit Maus, nicht bei „weniger Bewegung“)
        if (still || !matchMedia('(hover: hover)').matches) return;
        items.forEach(function (it) {
            var card = it.firstElementChild;
            card.addEventListener('mousemove', function (e) {
                var r = card.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
                card.style.transform = 'translateY(-6px) rotateY(' + (x * 16).toFixed(1) + 'deg) rotateX(' + (-y * 16).toFixed(1) + 'deg)';
            });
            card.addEventListener('mouseleave', function () { card.style.transform = ''; });
        });
    },

    /* Musik (Waveform): Hintergrundmusik aus audio.js (window.SP_BGM).
       wave: Spitzen des ganzen Titels (einmal im Browser berechnet und gespeichert), gespielter Teil in Akzentfarbe.
       live: Balken aus dem Analyser – bis der läuft (erst nach dem ersten Klick) ruhige Wellenbewegung. */
    wave: function (el) {
        var preview = d.documentElement.classList.contains('pb-preview');
        // „Auch auf Handys“ aus → dort läuft keine Musik, also auch keine Anzeige
        if (!preview && el.getAttribute('data-mobile') === '0' && matchMedia('(hover: none) and (pointer: coarse)').matches) { el.hidden = true; return; }
        var cv = $('canvas', el), cx = cv.getContext('2d'), stEl = $('[data-wave-state]', el), tmEl = $('[data-wave-time]', el);
        if (!cx) return;
        var src = el.getAttribute('data-src'), live = el.getAttribute('data-style') === 'live', mirror = el.getAttribute('data-mirror') === '1';
        var KEY = 'sp-wave:' + src, peaks = null, bgm = window.SP_BGM || null, data = null;
        var W = 0, H = 0, dpr = 1, vis = true, raf = 0, loaded = false, lastSt = '';
        var STATE = { playing: 'Läuft gerade', paused: 'Pausiert', waiting: 'Startet mit dem ersten Klick auf der Seite' };
        var fmt = function (s) { s = Math.max(0, Math.floor(s || 0)); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); };
        var colors = function () {
            var cs = getComputedStyle(el), a = cs.getPropertyValue('--sp-accent-rgb').trim().split(/\s+/);
            return { acc: a.length === 3 ? 'rgb(' + a.join(',') + ')' : '#ff7a00', rest: cs.getPropertyValue('--sp-line').trim() || '#3a3d44' };
        };
        var col = colors();
        function size() {
            var r = cv.getBoundingClientRect();
            dpr = Math.min(2, window.devicePixelRatio || 1);
            W = Math.max(1, Math.round(r.width * dpr)); H = Math.max(1, Math.round(r.height * dpr));
            if (cv.width !== W) cv.width = W;
            if (cv.height !== H) cv.height = H;
        }
        // Spitzen des Titels: aus dem Browser-Speicher oder einmal dekodieren (300 Werte 0…1)
        function loadPeaks() {
            if (loaded) return; loaded = true;
            var c = store.get(KEY);
            if (c) { try { peaks = JSON.parse(c); draw(); return; } catch (e) { /* neu berechnen */ } }
            var OAC = window.OfflineAudioContext || window.webkitOfflineAudioContext;
            if (!OAC || !window.fetch) return;
            fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.arrayBuffer(); }).then(function (buf) {
                var ctx = new OAC(1, 2, 44100);
                return new Promise(function (ok, no) { ctx.decodeAudioData(buf, ok, no); });
            }).then(function (ab) {
                var N = 300, a = ab.getChannelData(0), b = ab.numberOfChannels > 1 ? ab.getChannelData(1) : null;
                var step = Math.max(1, Math.floor(a.length / N)), out = [], mx = 0;
                for (var i = 0; i < N; i++) {
                    var m = 0, s = i * step, e = Math.min(a.length, s + step);
                    for (var j = s; j < e; j += 8) { var v = Math.abs(a[j]); if (b) v = Math.max(v, Math.abs(b[j])); if (v > m) m = v; }
                    out.push(m); if (m > mx) mx = m;
                }
                peaks = out.map(function (v) { return Math.round(Math.pow(v / (mx || 1), 0.8) * 100) / 100; });
                store.set(KEY, JSON.stringify(peaks));
                draw();
            }).catch(function () { /* ohne Spitzen: gleichmäßige Wellenform */ });
        }
        function st() { return bgm ? bgm.state() : 'waiting'; }
        function draw(now) {
            if (!W) size();
            var a = bgm && bgm.audio, dur = a && isFinite(a.duration) ? a.duration : 0, cur = a ? a.currentTime : 0;
            var s = st(), playing = s === 'playing', t = (now || performance.now()) / 1000;
            var bw = 3 * dpr, gap = 2 * dpr, n = Math.max(8, Math.floor((W + gap) / (bw + gap))), half = mirror ? H / 2 : H;
            var an = live && playing && bgm ? bgm.analyser() : null;
            if (an) { if (!data) data = new Uint8Array(an.frequencyBinCount); an.getByteFrequencyData(data); }
            var prog = live ? (playing ? 1 : 0) : (dur ? cur / dur : 0);
            cx.clearRect(0, 0, W, H);
            for (var i = 0; i < n; i++) {
                var f = i / n, v;
                if (live) {
                    if (an) v = data[Math.floor(Math.pow(f, 1.4) * data.length * 0.72)] / 255;   // tiefe Töne breiter, die obersten Bins sind fast leer
                    else v = 0.12 + (playing && !still ? 0.1 * (Math.sin(f * 9 + t * 2.4) + 1) : 0.04 * (Math.sin(f * 9) + 1));
                } else if (peaks) {
                    var p0 = Math.floor(f * peaks.length), p1 = Math.max(p0 + 1, Math.floor((i + 1) / n * peaks.length)); v = 0;
                    for (var k = p0; k < p1 && k < peaks.length; k++) if (peaks[k] > v) v = peaks[k];
                } else v = 0.25 + 0.18 * Math.abs(Math.sin(f * 23)) + 0.12 * Math.abs(Math.sin(f * 7));
                var hh = Math.max(1.5 * dpr, v * half * 0.94);
                cx.fillStyle = (i + 0.5) / n <= prog ? col.acc : col.rest;
                cx.fillRect(i * (bw + gap), mirror ? half - hh : H - hh, bw, mirror ? hh * 2 : hh);
            }
            if (s !== lastSt && stEl && !preview) { lastSt = s; stEl.textContent = STATE[s] || STATE.waiting; el.classList.toggle('is-playing', playing); }
            if (tmEl) tmEl.textContent = dur ? fmt(cur) + ' / ' + fmt(dur) : fmt(cur);
        }
        function loop(now) { raf = 0; draw(now); if (vis && st() === 'playing') raf = requestAnimationFrame(loop); }
        function kick() { if (!raf && vis) raf = requestAnimationFrame(loop); }
        var hooked = false;
        function hook() {   // Laufzeit ist erst nach den Metadaten bekannt; Sprünge (gespeicherte Stelle) neu zeichnen
            if (hooked || !bgm) return; hooked = true;
            ['loadedmetadata', 'seeked'].forEach(function (ev) { bgm.audio.addEventListener(ev, function () { draw(); }); });
        }
        hook();
        d.addEventListener('sp:bgm', function () { bgm = window.SP_BGM; hook(); kick(); });
        // Zustand der Musik wechselt (Start nach Klick, Pause im Hintergrund) → neu zeichnen bzw. Schleife starten
        var tag = $('[data-bgm]');
        if (tag && 'MutationObserver' in window) new MutationObserver(kick).observe(tag, { attributes: true, attributeFilter: ['data-state'] });
        addEventListener('resize', function () { size(); col = colors(); draw(); });
        // Hell/Dunkel umschalten ändert die Farben
        new MutationObserver(function () { col = colors(); draw(); }).observe(d.documentElement, { attributes: true, attributeFilter: ['class'] });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) { vis = es[0].isIntersecting; if (vis) { if (!live) loadPeaks(); kick(); } }, { rootMargin: '300px 0px' }).observe(el);
        } else { if (!live) loadPeaks(); }
        size(); draw(); kick();
    },

    /* Live-Status: läuft der Zeitraum ab, während die Seite offen ist → ausblenden (nicht in der Vorschau) */
    live: function (el) {
        var until = +el.getAttribute('data-until'); if (!until || d.documentElement.classList.contains('pb-preview')) return;
        var left = until - Date.now();
        if (left <= 0) el.hidden = true;
        else if (left < 864e5) setTimeout(function () { el.hidden = true; }, left);
    }
};

// Unterkante der festen Kopfzeile als --sp-head (für „sticky“ unter der Kopfzeile)
function headVar(el) {
    var set = function () {
        var tb = d.getElementById('topbar'), v = 0;
        if (tb && /fixed|sticky/.test(getComputedStyle(tb).position)) { var r = tb.getBoundingClientRect(); v = Math.max(0, r.bottom); }
        el.style.setProperty('--sp-head', Math.round(v) + 'px');
    };
    set(); addEventListener('resize', set);
}
// Scroll-Schleife nur, solange der Baustein (nahe) im Bild ist
function onScroll(el, fn, always) {
    var vis = true, q = false;
    var run = function () { q = false; if (vis || always) fn(); };
    addEventListener('scroll', function () { if (!q) { q = true; requestAnimationFrame(run); } }, { passive: true });
    addEventListener('resize', run);
    if ('IntersectionObserver' in window) new IntersectionObserver(function (es) { vis = es[0].isIntersecting; if (vis) run(); }, { rootMargin: '200px 0px' }).observe(el);
    fn();
}

$$('[data-spb]').forEach(function (el) {
    var f = INIT[el.getAttribute('data-spb')];
    if (f && !el._spb) { el._spb = 1; try { f(el); } catch (e) { /* ein fehlerhafter Baustein soll die anderen nicht stören */ } }
});
})();
