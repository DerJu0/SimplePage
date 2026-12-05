/* =====================================================================
   SimplePage – Effekte für Inhalte
   - Einblend-Effekt je Baustein (Pagebuilder → Baustein → Design → Einblenden):
     Hülle .pb-d mit an-<up|side|zoom|iris|none>, ad-<150|300|600> (Verzögerung), ao-always (jedes Mal)
   - Überschriften-Effekt (body[data-head-fx] = words | type | swirl): Seitentitel und Kachel-Überschriften,
     nur beim ersten Aufruf einer Seite (nicht bei html.sp-calm)
   - 3D-Neigung der Bilder (body[data-img-tilt]): nur am Computer mit Maus
   Bei „Bewegung reduzieren“ passiert nichts; in der Pagebuilder-Vorschau nur mit eingeschalteter Animation.
   ===================================================================== */
(function () {
    'use strict';
    var d = document, root = d.documentElement, body = d.body;
    if (!body || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var preview = root.classList.contains('pb-preview'), previewAnim = root.classList.contains('pb-preview-anim');
    if (preview && !previewAnim) return;
    var $$ = function (s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); };

    /* ---------------------------------------------------------------- Einblenden je Baustein */
    var blocks = $$('.pb-d[class*=" an-"]:not(.an-none)');
    if (blocks.length && 'IntersectionObserver' in window) {
        blocks.forEach(function (b) { b.classList.add('an-pre'); });
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) {
                var b = e.target, always = b.classList.contains('ao-always');
                if (e.isIntersecting) {
                    b.classList.remove('an-pre');
                    if (b.classList.contains('an-iris')) setTimeout(function () { if (!b.classList.contains('an-pre')) b.classList.add('an-done'); }, 1600);
                    if (!always) io.unobserve(b);
                } else if (always && e.boundingClientRect.top > 0) {   // nur zurücksetzen, wenn er unten aus dem Bild ist (kein Springen beim Hochscrollen)
                    b.classList.remove('an-done'); b.classList.add('an-pre');
                }
            });
        }, { threshold: .15, rootMargin: '0px 0px -6% 0px' });
        blocks.forEach(function (b) { io.observe(b); });
    }

    /* ---------------------------------------------------------------- Überschriften */
    var hfx = body.getAttribute('data-head-fx');
    if (hfx && !root.classList.contains('sp-calm')) {
        var heads = $$('main h1, .page-title, main .h2').filter(function (h, i, all) {
            return all.indexOf(h) === i && h.textContent.trim().length > 1 && h.textContent.length < 120 && !h.closest('[data-no-fx]');
        });
        // Text in Wörter bzw. Buchstaben teilen; Kind-Elemente (z. B. <em>) bleiben erhalten
        var split = function (h) {
            var parts = [];
            h.setAttribute('aria-label', h.textContent.replace(/\s+/g, ' ').trim());
            (function walk(node) {
                Array.prototype.slice.call(node.childNodes).forEach(function (n) {
                    if (n.nodeType === 3) {
                        var frag = d.createDocumentFragment();
                        n.textContent.split(/(\s+)/).forEach(function (w) {
                            if (!w) return;
                            if (/^\s+$/.test(w)) { frag.appendChild(d.createTextNode(' ')); return; }
                            var ws = d.createElement('span'); ws.className = 'hfx-w'; ws.setAttribute('aria-hidden', 'true');
                            if (hfx === 'words') { ws.textContent = w; parts.push(ws); }
                            else Array.prototype.forEach.call(w, function (ch) { var c = d.createElement('span'); c.className = 'hfx-c'; c.textContent = ch; ws.appendChild(c); parts.push(c); });
                            frag.appendChild(ws);
                        });
                        n.parentNode.replaceChild(frag, n);
                    } else if (n.nodeType === 1 && !/^(BR|SVG|IMG)$/.test(n.nodeName)) walk(n);
                });
            })(h);
            return parts;
        };
        var play = function (h) {
            var parts = split(h);
            h.classList.add('hfx-' + hfx);
            if (hfx === 'words') parts.forEach(function (p, i) { p.style.setProperty('--d', Math.min(i, 14) * 110 + 'ms'); });
            else if (hfx === 'swirl') parts.forEach(function (p, i) {
                p.style.cssText = '--x:' + ((Math.random() - .5) * 160 | 0) + 'px;--y:' + ((Math.random() - .5) * 100 | 0) + 'px;--r:' + ((Math.random() - .5) * 400 | 0) + 'deg;--d:' + Math.min(i, 40) * 30 + 'ms';
            });
            else {   // Schreibmaschine: Buchstabe für Buchstabe mit blinkendem Strich, ca. 2 s je Überschrift
                var i = 0, step = Math.max(22, Math.min(65, 1800 / parts.length));
                var tm = setInterval(function () {
                    if (i > 0) parts[i - 1].classList.remove('cur');
                    if (i >= parts.length) { clearInterval(tm); var lastP = parts[parts.length - 1]; lastP.classList.add('cur'); setTimeout(function () { lastP.classList.remove('cur'); }, 1400); return; }
                    parts[i].classList.add('on', 'cur'); i++;
                }, step);
            }
        };
        if (heads.length) {
            var io2 = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) {
                es.forEach(function (e) { if (e.isIntersecting) { io2.unobserve(e.target); play(e.target); } });
            }, { threshold: .4 }) : null;
            heads.forEach(function (h) { if (io2) io2.observe(h); else play(h); });
        }
    }

    /* ---------------------------------------------------------------- 3D-Neigung der Bilder */
    if (body.getAttribute('data-img-tilt') === '1' && matchMedia('(hover: hover) and (pointer: fine)').matches) {
        var SKIP = '.hero-logo, .brand, .topbar, .lightbox, .pv-logo, [data-no-fx], .btn, .icon-btn';
        // geneigt wird der Rahmen des Bildes (Link/Figur), wenn er nicht viel größer als das Bild ist – sonst das Bild selbst
        var target = function (img) {
            var box = img.closest('a, figure, .media, .ph'), ir = img.getBoundingClientRect();
            if (box) { var br = box.getBoundingClientRect(); if (br.width * br.height <= ir.width * ir.height * 1.6) return box; }
            return img;
        };
        var cur = null;
        d.addEventListener('mousemove', function (e) {
            var img = e.target.closest && e.target.closest('main img, main picture');
            if (img && img.tagName === 'PICTURE') img = img.querySelector('img') || img;
            var el = img && !img.closest(SKIP) && img.getBoundingClientRect().width >= 140 ? target(img) : null;
            if (cur && cur !== el) { cur.style.transform = ''; cur.classList.remove('is-tilt'); cur = null; }
            if (!el) return;
            var r = el.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
            el.classList.add('sp-tilt', 'is-tilt');
            el.style.transform = 'perspective(800px) rotateY(' + (x * 12).toFixed(2) + 'deg) rotateX(' + (-y * 10).toFixed(2) + 'deg) scale(1.025)';
            el.style.setProperty('--tilt-sx', (-x * 18).toFixed(1) + 'px'); el.style.setProperty('--tilt-sy', (14 - y * 14).toFixed(1) + 'px');
            cur = el;
        }, { passive: true });
        d.addEventListener('mouseleave', function () { if (cur) { cur.style.transform = ''; cur.classList.remove('is-tilt'); cur = null; } });
    }
})();
