/* =====================================================================
   SimplePage – Interaktionen
   Hell/Dunkel, Mobilmenü, Lightbox, Kontaktformular (mehrstufig),
   Pressefoto-Suche, Link teilen/kopieren, Bild-Fallback
   ===================================================================== */
(function () {
    'use strict';
    var d = document, root = d.documentElement;
    root.classList.add('js');

    var $ = function (s, c) { return (c || d).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); };

    /* ---------- Bausteine mit eigenem Skript: blocks.js nur nachladen, wenn die Seite einen solchen Baustein enthält (gleiche Version wie site.js) ---------- */
    var SELF = d.currentScript && d.currentScript.src;
    // Adresse mit eigener Version (data-js vom Server, ?v=Änderungszeit der Datei) – sonst bliebe nach einem Update die alte Fassung im Browser-Cache
    var lazyJs = function (name, el) {
        var s = d.createElement('script');
        s.src = (el && el.getAttribute('data-js')) || SELF.replace(/site\.js(\?[^#]*)?$/, name);
        s.defer = true;
        d.head.appendChild(s);
    };
    if (SELF && $('[data-xpano]')) lazyJs('xpano.js', $('[data-xpano]'));   // Erweitertes Bild (Kugel, Little Planet, Panorama)
    if (SELF && $('[data-spb]')) lazyJs('blocks.js', $('[data-spb]'));   // Bausteine: Hotspots, Reiter, Hinweis, Karte, Panorama, Lupe …

    /* ---------- Blog-Übersicht: Kategorien-Filter, Suche und „Mehr laden“ (inc/sections.php, [data-blogfilter]) ---------- */
    $$('[data-blogfilter]').forEach(function (sec) {
        var cards = $$('[data-bf-text]', sec), q = $('[data-bf-q]', sec), more = $('[data-bf-more]', sec);
        var page = +sec.getAttribute('data-page') || 9, shown = page, tag = '', kw = '', kwName = '';
        var kwBar = $('[data-bf-kwbar]', sec);
        // Kategorie (…/blog#motorsport) bzw. Schlagwort (…/blog#tag:porsche) aus der Adresse übernehmen – so lassen sich Filter verlinken
        var fromHash = decodeURIComponent((location.hash || '').slice(1)).toLowerCase();
        if (fromHash.indexOf('tag:') === 0) {
            kw = fromHash.slice(4);
            var hit = cards.filter(function (c) { return ('|' + c.getAttribute('data-bf-kw') + '|').indexOf('|' + kw + '|') >= 0; })[0];
            if (!hit) kw = '';
            kwName = kw.replace(/-/g, ' ');
        } else if (fromHash && $('[data-bf-tag="' + fromHash.replace(/"/g, '') + '"]', sec)) tag = fromHash;
        function apply() {
            var t = q ? q.value.trim().toLowerCase() : '', hits = 0;
            if (kwBar) { kwBar.hidden = !kw; var kn = $('[data-bf-kwname]', kwBar); if (kn) kn.textContent = '#' + kwName; }
            cards.forEach(function (c) {
                var ok = (!kw || ('|' + c.getAttribute('data-bf-kw') + '|').indexOf('|' + kw + '|') >= 0)
                    && (!tag || ('|' + c.getAttribute('data-bf-tags') + '|').indexOf('|' + tag + '|') >= 0)
                    && (!t || t.split(/\s+/).every(function (w) { return c.getAttribute('data-bf-text').indexOf(w) >= 0; }));
                if (ok) hits++;
                c.hidden = !ok || hits > shown;
            });
            $$('[data-bf-tag]', sec).forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-bf-tag') === tag); b.setAttribute('aria-pressed', b.getAttribute('data-bf-tag') === tag ? 'true' : 'false'); });
            var none = $('.blog-none', sec); if (none) none.hidden = hits > 0;
            if (more) more.parentNode.hidden = hits <= shown;
        }
        $$('[data-bf-tag]', sec).forEach(function (b) {
            b.addEventListener('click', function () {
                tag = b.getAttribute('data-bf-tag'); shown = page; apply();
                try { history.replaceState(null, '', tag ? '#' + encodeURIComponent(tag) : location.pathname + location.search); } catch (e) { /* egal */ }
            });
        });
        var kc = $('[data-bf-kwclear]', sec);
        if (kc) kc.addEventListener('click', function () { kw = ''; shown = page; apply(); try { history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* egal */ } });
        if (q) q.addEventListener('input', function () { shown = page; apply(); });
        if (more) more.addEventListener('click', function () { shown += page; apply(); });
        apply();
    });

    /* ---------- Bildschutz (Verwaltung → Einstellungen → Allgemein, body[data-protect]) ----------
       Rechtsklick („Bild speichern unter“, „Bild kopieren“), Herausziehen und langes Drücken auf dem Handy sind für Bilder,
       Videos, Hintergrundbilder und die Lightbox gesperrt. Kein echter Kopierschutz (Screenshots bleiben möglich) – aber
       das bequeme Speichern ist weg. Links und Textfelder behalten ihr normales Menü. */
    if (d.body && d.body.getAttribute('data-protect') === '1') {
        var PROT = 'img, picture, video, canvas, svg image, [data-lightbox], [data-full], .lb, .pb-pf-dialog, [style*="background-image"]';
        var prot = function (e) { var t = e.target; return t && t.closest && !t.closest('input, textarea, [contenteditable]') && t.closest(PROT); };
        d.addEventListener('contextmenu', function (e) { if (prot(e)) e.preventDefault(); });
        d.addEventListener('dragstart', function (e) { if (prot(e)) e.preventDefault(); });
        d.addEventListener('copy', function (e) {   // markierte Bilder nicht mitkopieren (Text schon)
            var s = window.getSelection && window.getSelection();
            if (s && s.rangeCount && !String(s).trim() && s.getRangeAt(0).cloneContents().querySelector('img')) e.preventDefault();
        });
        root.classList.add('img-protect');
    }

    /* ---------- Hell/Dunkel ---------- */
    $$('[data-theme-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var dark = root.classList.toggle('dark');
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        });
    });
    // Hell/Dunkel live übernehmen, wenn es woanders umgestellt wird (Verwaltung/Pagebuilder, andere Tabs, Vorschau-iframe)
    addEventListener('storage', function (e) {
        if (d.body.classList.contains('pg-theme-fixed')) return;   // Seite erzwingt Hell bzw. Dunkel (Pagebuilder → Seite → Darstellung)
        if (e.key === 'theme' && (e.newValue === 'dark' || e.newValue === 'light')) root.classList.toggle('dark', e.newValue === 'dark');
    });

    /* ---------- „Nach oben“-Knopf und Lesefortschritt (Pagebuilder → Seite → Layout: body[data-to-top], body[data-read-progress]) ---------- */
    (function () {
        var top = d.body.getAttribute('data-to-top') === '1', prog = d.body.getAttribute('data-read-progress') === '1';
        if (!top && !prog) return;
        var btn = null, bar = null;
        if (top) {
            btn = d.createElement('button');
            btn.type = 'button'; btn.className = 'to-top'; btn.title = 'Nach oben'; btn.setAttribute('aria-label', 'Nach oben');
            btn.innerHTML = '<svg class="ico" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>'
                // Fortschrittsring (Styles in site.css): zeigt, wie weit die Seite gelesen ist
                + '<svg class="to-top-ring" viewBox="0 0 48 48" aria-hidden="true"><rect x="1.1" y="1.1" width="45.8" height="45.8" rx="14" pathLength="100" stroke-dasharray="100" stroke-dashoffset="100"/></svg>';
            btn.addEventListener('click', function () { scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); });
            d.body.appendChild(btn);
        }
        var ring = btn ? btn.querySelector('.to-top-ring rect') : null;
        if (prog) { bar = d.createElement('div'); bar.className = 'read-progress'; bar.setAttribute('aria-hidden', 'true'); d.body.appendChild(bar); }
        var ticking = false;
        function update() {
            ticking = false;
            var y = scrollY || root.scrollTop, max = Math.max(1, root.scrollHeight - innerHeight);
            if (btn) { btn.classList.toggle('is-on', y > innerHeight * .6); if (ring) ring.setAttribute('stroke-dashoffset', (100 - Math.min(1, y / max) * 100).toFixed(1)); }
            if (bar) bar.style.transform = 'scaleX(' + Math.min(1, y / max) + ')';
        }
        addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
        addEventListener('resize', update);
        update();
    })();
    // ohne eigene Wahl: der Geräte-Einstellung folgen, auch wenn sie sich ändert
    var mq = matchMedia('(prefers-color-scheme: dark)');
    (mq.addEventListener ? mq.addEventListener.bind(mq, 'change') : mq.addListener.bind(mq))(function (e) {
        var t = null;
        try { t = localStorage.getItem('theme'); } catch (err) {}
        if (!t && document.body.dataset.themeDefault !== 'dark' && document.body.dataset.themeDefault !== 'light') root.classList.toggle('dark', e.matches);
    });

    /* ---------- Mobilmenü ---------- */
    var topbar = $('#topbar'), menuBtn = $('[data-menu-toggle]');
    if (topbar && menuBtn) {
        var setMenu = function (open) {
            topbar.classList.toggle('menu-open', open);
            menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        menuBtn.addEventListener('click', function () { setMenu(!topbar.classList.contains('menu-open')); });
        d.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
        d.addEventListener('click', function (e) { if (!topbar.contains(e.target)) setMenu(false); });
    }

    /* ---------- Untermenüs im Hauptmenü (.tn-item, Ausgabe site_nav_html in inc/layout.php) ----------
       Der Name bleibt ein normaler Link; nur der Pfeil öffnet/schließt die Unterpunkte (bei „Kein Link“ der ganze Eintrag, .tn-group). „Gestapelt“ (Handy, Kopf
       Seitlich/Vollbild – .tn-sub ist dann position: static): mehrere dürfen offen sein, ein aktiver Unterpunkt ist schon offen.
       Sonst (Feld unter dem Eintrag): immer nur eines offen, Klick daneben / Fokus weg / Esc schließt. */
    var tnItems = $$('.tn-item');
    if (tnItems.length) {
        var tnStacked = function (it) { return getComputedStyle(it.querySelector('.tn-sub')).position === 'static'; };
        var tnSet = function (it, open) { it.classList.toggle('is-open', open); it.querySelector('.tn-sub-btn, .tn-group').setAttribute('aria-expanded', open ? 'true' : 'false'); };
        var tnClose = function (except) { tnItems.forEach(function (it) { if (it !== except && !tnStacked(it)) tnSet(it, false); }); };
        tnItems.forEach(function (it) {
            var b = it.querySelector('.tn-sub-btn, .tn-group');
            if (it.classList.contains('has-active') && tnStacked(it)) tnSet(it, true);
            b.addEventListener('click', function (e) {
                e.stopPropagation();
                var open = !it.classList.contains('is-open');
                tnClose(it);
                tnSet(it, open);
                if (open && !tnStacked(it) && e.detail === 0) { var f = it.querySelector('.tn-sub-link'); if (f) f.focus(); }   // per Tastatur → erster Unterpunkt
            });
            it.addEventListener('focusout', function (e) { if (!tnStacked(it) && !it.contains(e.relatedTarget)) tnSet(it, false); });
        });
        d.addEventListener('click', function (e) { if (!e.target.closest('.tn-item')) tnClose(); });
        d.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var open = tnItems.filter(function (it) { return it.classList.contains('is-open') && !tnStacked(it); })[0];
            if (open) { tnClose(); open.querySelector('.tn-sub-btn, .tn-group').focus(); }
        });
    }

    /* ---------- Bild-Fallback (z. B. wenn das alte CDN ein Bild nicht mehr liefert) ---------- */
    var markMissing = function (img) { if (img.parentElement) img.parentElement.classList.add('img-missing'); };
    $$('img').forEach(function (img) {
        if (img.complete && img.naturalWidth === 0 && img.src) markMissing(img);
        img.addEventListener('error', function () { markMissing(img); });
    });

    /* ---------- Kameradaten (EXIF) in der Bildecke ----------
       data-exif kommt vom Server (inc/blocks.php → img_exif_line); kleine Vorschaubilder (< 180 px) bleiben ohne */
    // Breite wird beobachtet: auch Bilder in zunächst versteckten Galerien (z. B. Projekt-Details) bekommen die Angabe, sobald sie sichtbar sind
    var exifRO = 'ResizeObserver' in window ? new ResizeObserver(function (list) {
        list.forEach(function (en) { var s = en.target.querySelector(':scope > .img-exif'); if (s) s.hidden = en.contentRect.width < 180; });
    }) : null;
    $$('img[data-exif]').forEach(function (img) {
        var box = img.parentElement;
        if (!box || box.querySelector(':scope > .img-exif')) return;
        var s = d.createElement('span');
        s.className = 'img-exif'; s.setAttribute('aria-hidden', 'true');
        s.textContent = img.getAttribute('data-exif');
        s.hidden = true;
        box.classList.add('has-exif');
        if (getComputedStyle(box).position === 'static') box.style.position = 'relative';   // nur wenn nötig (absolut gesetzte Rahmen bleiben)
        box.appendChild(s);
        if (exifRO) exifRO.observe(box); else s.hidden = box.getBoundingClientRect().width < 180;
    });

    /* ---------- Lightbox ---------- */
    var lb = $('#lightbox');
    if (lb) {
        var lbImg = $('img', lb), lbCap = $('.lb-cap', lb), lbCount = $('.lb-count', lb), lbExif = $('.lb-exif', lb);
        var group = [], idx = 0, lastFocus = null;
        var show = function (i) {
            idx = (i + group.length) % group.length;
            var el = group[idx];
            lbImg.src = el.getAttribute('data-full') || $('img', el).src;
            lbImg.alt = $('img', el) ? $('img', el).alt : '';
            lbCap.textContent = el.getAttribute('data-credit') || '';
            if (lbExif) {   // Kameradaten mit Objektiv (falls bekannt)
                var ei = el.matches('img[data-exif]') ? el : $('img[data-exif]', el);
                lbExif.textContent = ei ? ei.getAttribute('data-exif') + (ei.getAttribute('data-exif-lens') ? ' · ' + ei.getAttribute('data-exif-lens') : '') : '';
            }
            lbCount.textContent = group.length > 1 ? (idx + 1) + ' / ' + group.length : '';
        };
        var open = function (el) {
            var name = el.getAttribute('data-gallery');
            group = $$('[data-gallery="' + name + '"]').filter(function (g) { return g.offsetParent !== null; });
            lb.classList.toggle('lb-single', group.length < 2);
            lastFocus = d.activeElement;
            show(group.indexOf(el));
            lb.hidden = false;
            d.body.classList.add('lb-open');
            $('.lb-close', lb).focus();
        };
        var close = function () {
            lb.hidden = true; lbImg.removeAttribute('src');
            d.body.classList.remove('lb-open');
            if (lastFocus) lastFocus.focus();
        };
        d.addEventListener('click', function (e) {
            var t = e.target.closest('[data-gallery]');
            if (t) { e.preventDefault(); open(t); }
        });
        lb.addEventListener('click', function (e) {
            var a = e.target.closest('[data-lb]');
            if (a) { var k = a.getAttribute('data-lb'); if (k === 'close') close(); else show(idx + (k === 'next' ? 1 : -1)); }
            else if (e.target === lb) close();
        });
        d.addEventListener('keydown', function (e) {
            if (lb.hidden) return;
            if (e.key === 'Escape') close();
            else if (e.key === 'ArrowRight') show(idx + 1);
            else if (e.key === 'ArrowLeft') show(idx - 1);
            else if (e.key === 'Tab') { // Fokus im Dialog halten
                var f = $$('button', lb).filter(function (b) { return b.offsetParent !== null && getComputedStyle(b).visibility !== 'hidden'; });
                var first = f[0], last = f[f.length - 1];
                if (e.shiftKey && d.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && d.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        });
        // Wischen auf dem Handy
        var x0 = null;
        lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        lb.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0; x0 = null;
            if (Math.abs(dx) > 50) show(idx + (dx < 0 ? 1 : -1));
        });
    }

    /* ---------- Pressefotos filtern ---------- */
    var search = $('[data-filter]');
    if (search) {
        var items = $$('[data-filter-item]'), empty = $('[data-filter-empty]'), count = $('[data-filter-count]');
        var run = function () {
            var q = search.value.trim().toLowerCase(), n = 0;
            items.forEach(function (it) {
                var hit = !q || it.getAttribute('data-filter-item').toLowerCase().indexOf(q) !== -1;
                it.hidden = !hit; if (hit) n++;
            });
            if (empty) empty.hidden = n !== 0;
            if (count) count.textContent = n + (n === 1 ? ' Einsatz' : ' Einsätze');
        };
        search.addEventListener('input', run);
    }

    /* ---------- Link kopieren / teilen ---------- */
    $$('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var url = b.getAttribute('data-copy'), label = $('span', b), old = label.textContent;
            var done = function () { label.textContent = 'Kopiert!'; setTimeout(function () { label.textContent = old; }, 1800); };
            if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () { prompt('Link kopieren:', url); });
            else prompt('Link kopieren:', url);
        });
    });
    $$('[data-share]').forEach(function (b) {
        if (!navigator.share) { b.hidden = true; return; }
        b.addEventListener('click', function () {
            navigator.share({ title: d.title, url: b.getAttribute('data-share') }).catch(function () {});
        });
    });

    /* ---------- Kontaktformular: mehrstufig mit Prüfung je Schritt ---------- */
    // jedes Formular für sich (früher nur das erste – ein zweiter Kontakt-Baustein blieb in Schritt 1 hängen)
    $$('[data-steps]').forEach(function (form) {
        var sets = $$('.fieldset', form), stepEls = $$('.step', form.parentElement), cur = 0;
        var errorText = function (f) {
            if (f.validity.valueMissing) return f.type === 'radio' ? 'Bitte wähle eine Kategorie.' : (f.type === 'checkbox' ? 'Bitte bestätige den Hinweis.' : 'Dies ist ein Pflichtfeld.');
            if (f.validity.typeMismatch && f.type === 'email') return 'Bitte gib eine gültige E-Mail-Adresse ein (mit @ und Punkt).';
            if (f.validity.tooShort) return 'Bitte mindestens ' + f.minLength + ' Zeichen eingeben.';
            if (f.validity.rangeUnderflow) return 'Das Datum darf nicht in der Vergangenheit liegen.';
            return f.validationMessage;
        };
        var check = function (set) {
            var ok = true, firstBad = null;
            $$('.field', set).forEach(function (field) {
                var inputs = $$('input, textarea, select', field), bad = null;
                inputs.forEach(function (f) { if (!bad && !f.checkValidity()) bad = f; });
                field.classList.toggle('has-error', !!bad);
                var msg = $('.field-error', field);
                if (bad) { ok = false; if (msg) msg.textContent = errorText(bad); if (!firstBad) firstBad = bad; }
            });
            if (firstBad) firstBad.focus();
            return ok;
        };
        var go = function (i) {
            cur = Math.max(0, Math.min(sets.length - 1, i));
            sets.forEach(function (s, n) { s.classList.toggle('is-current', n === cur); });
            stepEls.forEach(function (s, n) {
                s.classList.toggle('is-active', n === cur);
                s.classList.toggle('is-done', n < cur);
                if (n === cur) s.setAttribute('aria-current', 'step'); else s.removeAttribute('aria-current');
            });
            var first = $('input:not([type=hidden]), textarea, select', sets[cur]);
            if (first && d.activeElement && form.contains(d.activeElement)) first.focus();
        };
        // erster Schritt mit Fehler (nach Server-Prüfung) oder Start
        var start = 0;
        sets.forEach(function (s, n) { if (!start && $('.has-error', s)) start = n; });
        go(start);
        form.addEventListener('click', function (e) {
            var b = e.target.closest('[data-step]');
            if (!b) return;
            e.preventDefault();
            var dir = b.getAttribute('data-step');
            if (dir === 'next') { if (check(sets[cur])) go(cur + 1); }
            else go(cur - 1);
        });
        // Fehler beim Tippen zurücksetzen
        form.addEventListener('input', function (e) {
            var field = e.target.closest('.field');
            if (field && field.classList.contains('has-error') && e.target.checkValidity()) field.classList.remove('has-error');
        });
        form.addEventListener('submit', function (e) {
            for (var i = 0; i < sets.length; i++) {
                if (!check(sets[i])) { e.preventDefault(); go(i); check(sets[i]); return; }
            }
            var btn = $('button[type=submit]', form);
            if (btn) { btn.disabled = true; $('span', btn).textContent = 'Wird gesendet …'; }
        });
        // Enter im Textfeld eines Zwischenschritts = Weiter
        form.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.tagName === 'INPUT' && cur < sets.length - 1) {
                e.preventDefault();
                if (check(sets[cur])) go(cur + 1);
            }
        });
    });

    /* ---------- Baustein Vorher/Nachher: Regler verschiebt die Trennlinie ---------- */
    $$('.pb-ba').forEach(function (fig) {
        var r = $('.pb-ba-range', fig);
        if (r) r.addEventListener('input', function () { fig.style.setProperty('--pos', r.value + '%'); });
    });

    var reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Baustein Bild-Slider: Wischen (CSS scroll-snap), Pfeile, Punkte, Pfeiltasten, optional automatisch ----------
       Automatik hält an bei Maus darüber, Fokus, verstecktem Tab, „Bewegung reduzieren“ und nach eigenem Blättern. */
    $$('[data-slider]').forEach(function (sl) {
        var track = $('.pb-sl-track', sl), slides = $$('.pb-sl-slide', sl), dots = $$('[data-sl-dot]', sl);
        if (!track || slides.length < 2) return;
        var cur = 0, timer = 0, paused = false, hover = false;
        var go = function (i, smooth) {
            cur = (i + slides.length) % slides.length;
            track.scrollTo({ left: slides[cur].offsetLeft - track.offsetLeft, behavior: smooth === false || reduceMotion ? 'auto' : 'smooth' });
        };
        var mark = function () {
            var i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
            cur = Math.max(0, Math.min(slides.length - 1, i));
            dots.forEach(function (d, k) { d.classList.toggle('is-active', k === cur); d.setAttribute('aria-selected', k === cur ? 'true' : 'false'); });
        };
        var t = 0;
        track.addEventListener('scroll', function () { clearTimeout(t); t = setTimeout(mark, 60); }, { passive: true });
        var stopAuto = function () { paused = true; sl.classList.add('is-paused'); clearInterval(timer); };
        $('[data-sl-prev]', sl).addEventListener('click', function () { stopAuto(); go(cur - 1); });
        $('[data-sl-next]', sl).addEventListener('click', function () { stopAuto(); go(cur + 1); });
        dots.forEach(function (d) { d.addEventListener('click', function () { stopAuto(); go(+d.getAttribute('data-sl-dot')); }); });
        track.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); stopAuto(); go(cur + (e.key === 'ArrowLeft' ? -1 : 1)); }
        });
        track.addEventListener('pointerdown', function () { stopAuto(); }, { passive: true });   // selbst gewischt → Automatik aus
        var secs = +sl.getAttribute('data-autoplay') || 0, pauseBtn = $('[data-sl-pause]', sl);
        if (secs > 0 && !reduceMotion) {
            var start = function () {
                clearInterval(timer);
                timer = setInterval(function () { if (!paused && !hover && !document.hidden) go(cur + 1); }, secs * 1000);
            };
            sl.addEventListener('mouseenter', function () { hover = true; });
            sl.addEventListener('mouseleave', function () { hover = false; });
            sl.addEventListener('focusin', function () { hover = true; });
            sl.addEventListener('focusout', function () { hover = false; });
            if (pauseBtn) pauseBtn.addEventListener('click', function () {
                paused = !paused; sl.classList.toggle('is-paused', paused);
                pauseBtn.setAttribute('aria-label', paused ? 'Automatisches Weiterblättern starten' : 'Automatisches Weiterblättern anhalten');
                if (!paused) start();
            });
            start();
        } else if (pauseBtn) { pauseBtn.hidden = true; }
        addEventListener('resize', function () { go(cur, false); });
    });

    /* ---------- Baustein Vorher/Nachher (Serie): Vergleiche durchklicken (Pfeile, Vorschaubilder, Pfeiltasten) ---------- */
    $$('[data-baslides]').forEach(function (box) {
        var items = $$('[data-bas-item]', box), thumbs = $$('[data-bas-go]', box), no = $('[data-bas-no]', box), cur = 0;
        if (items.length < 2) return;
        var show = function (i) {
            cur = (i + items.length) % items.length;
            items.forEach(function (it, k) { it.hidden = k !== cur; });
            thumbs.forEach(function (b, k) { b.classList.toggle('is-active', k === cur); b.setAttribute('aria-selected', k === cur ? 'true' : 'false'); });
            if (no) no.textContent = cur + 1;
        };
        $('[data-bas-prev]', box).addEventListener('click', function () { show(cur - 1); });
        $('[data-bas-next]', box).addEventListener('click', function () { show(cur + 1); });
        thumbs.forEach(function (b) { b.addEventListener('click', function () { show(+b.getAttribute('data-bas-go')); }); });
        box.addEventListener('keydown', function (e) {
            if (e.target.classList.contains('pb-ba-range')) return;   // Regler nutzt die Pfeiltasten selbst
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); show(cur + (e.key === 'ArrowLeft' ? -1 : 1)); }
        });
    });

    /* ---------- Baustein Countdown: zählt jede Sekunde (bzw. Minute) herunter; danach Text oder ausblenden ---------- */
    $$('[data-countdown]').forEach(function (cd) {
        var target = Date.parse(cd.getAttribute('data-countdown')), nums = $$('[data-cd]', cd);
        if (isNaN(target)) return;
        var tick = function () {
            var left = Math.max(0, Math.floor((target - Date.now()) / 1000));
            var v = [Math.floor(left / 86400), Math.floor(left % 86400 / 3600), Math.floor(left % 3600 / 60), left % 60];
            nums.forEach(function (n) {
                var k = +n.getAttribute('data-cd'), s = n.nextElementSibling;
                n.textContent = k ? String(v[k]).padStart(2, '0') : v[k];
                if (s) s.textContent = v[k] === 1 ? s.getAttribute('data-sg') : s.getAttribute('data-pl');
            });
            if (left <= 0) {
                cd.setAttribute('data-done', '');
                clearInterval(iv);
                if (cd.getAttribute('data-after') === 'hide' && !root.classList.contains('pb-preview')) { var sec = cd.closest('section'); if (sec) sec.hidden = true; }
            }
        };
        var iv = setInterval(tick, nums.length > 3 ? 1000 : 15000);
        tick();
    });

    /* ---------- Baustein Video: YouTube/Vimeo erst nach Klick laden (kein Kontakt zu Google/Vimeo vorher) ---------- */
    $$('.pb-video-load').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = d.createElement('iframe');
            f.src = b.getAttribute('data-embed');
            f.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
            f.allowFullscreen = true;
            // Titel für Screenreader: Überschrift des Bausteins, sonst „Video“
            var sec = b.closest('section'), hd = sec && sec.querySelector('h2, h3, .h2');
            f.title = hd && hd.textContent.trim() ? 'Video: ' + hd.textContent.trim() : 'Video';
            b.replaceWith(f);
            f.focus();
        });
    });

    /* ---------- Stumm laufende Schleifen-Videos (Video, Text & Video): Pause-Knopf, „Weniger Bewegung“ = angehalten,
       außerhalb des Bildschirms pausiert (spart Akku und mobile Daten) ---------- */
    $$('video[data-loop]').forEach(function (v) {
        var btn = v.parentElement.querySelector('.pb-video-pause'), user = false;
        var setBtn = function () { if (!btn) return; var p = v.paused; btn.setAttribute('aria-pressed', p ? 'true' : 'false'); btn.setAttribute('aria-label', p ? 'Video abspielen' : 'Video anhalten'); btn.classList.toggle('is-paused', p); };
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) { v.removeAttribute('autoplay'); v.pause(); user = true; }
        v.addEventListener('play', setBtn); v.addEventListener('pause', setBtn); setBtn();
        if (btn) btn.addEventListener('click', function () { if (v.paused) { user = false; v.play(); } else { user = true; v.pause(); } });
        if ('IntersectionObserver' in window) new IntersectionObserver(function (es) {
            es.forEach(function (en) { if (en.isIntersecting) { if (!user) v.play().catch(function () {}); } else v.pause(); });
        }).observe(v);
    });

    /* ---------- Baustein Instagram (Original-Einbettung): erst nach Klick laden – vorher kein Kontakt zu Instagram/Meta ---------- */
    var igLoad = function (b) {
        var f = d.createElement('iframe');
        f.src = b.getAttribute('data-embed');
        f.title = 'Instagram-Beitrag';
        f.loading = 'lazy';
        f.setAttribute('scrolling', 'no');
        f.allow = 'encrypted-media';
        b.replaceWith(f);
    };
    $$('.pb-ig-load').forEach(function (b) { b.addEventListener('click', function () { igLoad(b); }); });
    $$('[data-ig-all]').forEach(function (b) {
        b.addEventListener('click', function () {
            $$('.pb-ig-load', b.closest('section')).forEach(igLoad);
            b.hidden = true;
        });
    });

    /* ---------- Baustein Zahlen: beim Hinscrollen hochzählen ---------- */
    var counts = $$('.pb-count[data-to]');
    if (counts.length) {
        var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
        var fmt = function (el, v) {
            var dec = (el.getAttribute('data-to').split('.')[1] || '').length;
            el.textContent = v.toLocaleString('de-DE', { minimumFractionDigits: dec, maximumFractionDigits: dec, useGrouping: el.getAttribute('data-fmt') === 'de' || v >= 10000 });
        };
        var run = function (el) {
            var to = parseFloat(el.getAttribute('data-to')) || 0, t0 = null;
            if (reduce || !to) { fmt(el, to); return; }
            fmt(el, 0);
            var step = function (ts) {
                if (!t0) t0 = ts;
                var p = Math.min(1, (ts - t0) / 1600), e = 1 - Math.pow(1 - p, 3);
                fmt(el, to * e);
                if (p < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        };
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (es) {
                es.forEach(function (en) { if (en.isIntersecting) { io.unobserve(en.target); run(en.target); } });
            }, { threshold: .4 });
            // Endwert bleibt im HTML stehen (Druck, kein Hinscrollen); erst kurz vor dem Hochzählen auf 0 setzen
            counts.forEach(function (el) { io.observe(el); });
        } else counts.forEach(run);
    }

    /* ---------- Baustein Portfolio: Filter nach Kategorie + Detailansicht ---------- */
    $$('[data-pf]').forEach(function (pf) {
        var items = $$('.pb-pf-item', pf), none = $('[data-pf-none]', pf), count = $('[data-pf-count]', pf);
        $$('[data-pf-filter]', pf).forEach(function (b) {
            b.addEventListener('click', function () {
                var cat = b.getAttribute('data-pf-filter'), n = 0;
                $$('[data-pf-filter]', pf).forEach(function (x) { var on = x === b; x.classList.toggle('is-active', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
                items.forEach(function (it) { var hit = !cat || it.getAttribute('data-cat') === cat; it.hidden = !hit; if (hit) n++; });
                if (none) none.hidden = n !== 0;
                if (count) count.textContent = n + (n === 1 ? ' Projekt' : ' Projekte');
            });
        });
        // Detailansichten an den Seitenrand hängen: sonst begrenzt der Kasten (backdrop-filter) das feste Overlay
        $$('.pb-pf-dialog', pf).forEach(function (dl) { d.body.appendChild(dl); });
    });
    var pfOpen = null, pfLast = null;
    var pfClose = function () {
        if (!pfOpen) return;
        $$('video', pfOpen).forEach(function (v) { v.pause(); });
        $$('iframe', pfOpen).forEach(function (f) { f.src = 'about:blank'; });   // YouTube/Vimeo anhalten
        pfOpen.hidden = true; pfOpen = null;
        d.body.classList.remove('pf-open');
        if (pfLast) pfLast.focus();
    };
    d.addEventListener('click', function (e) {
        var o = e.target.closest('[data-pf-open]');
        if (o) {
            var dl = d.getElementById(o.getAttribute('data-pf-open'));
            if (!dl) return;
            pfLast = o; pfOpen = dl; dl.hidden = false;
            d.body.classList.add('pf-open');
            var c = $('[data-pf-close]', dl); if (c) c.focus();
            return;
        }
        if (pfOpen && (e.target.closest('[data-pf-close]') || e.target === pfOpen)) pfClose();
    });
    d.addEventListener('keydown', function (e) {
        if (!pfOpen || (lb && !lb.hidden)) return;   // erst die Lightbox schließen
        if (e.key === 'Escape') pfClose();
        else if (e.key === 'Tab') {
            var f = $$('button, a[href], iframe, video[controls]', pfOpen).filter(function (x) { return x.offsetParent !== null; });
            if (!f.length) return;
            if (e.shiftKey && d.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
            else if (!e.shiftKey && d.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
        }
    }, true);   // vor der Lightbox prüfen: Escape schließt zuerst nur die Großansicht

    /* ---------- Baustein Showreel: Hintergrundvideo nur sichtbar abspielen, anhalten per Knopf, „Bewegung reduzieren“ = Standbild ---------- */
    $$('[data-reel]').forEach(function (sec) {
        var v = $('video[data-autoplay]', sec), btn = $('[data-reel-toggle]', sec);
        if (!v) return;
        var still = matchMedia('(prefers-reduced-motion: reduce)').matches, user = still ? 'pause' : '', visible = true;
        var paint = function () {
            var playing = !v.paused;
            sec.classList.toggle('is-playing', playing);
            if (btn) { btn.setAttribute('aria-label', playing ? 'Video anhalten' : 'Video abspielen'); $('span', btn).className = playing ? 'is-pause' : 'is-play'; }
        };
        var sync = function () {
            if (user !== 'pause' && visible) { var p = v.play(); if (p && p.catch) p.catch(function () {}); } else v.pause();
        };
        v.addEventListener('play', paint); v.addEventListener('pause', paint);
        v.addEventListener('playing', function () { sec.classList.add('is-loaded'); });
        if (btn) btn.addEventListener('click', function () { user = v.paused ? 'play' : 'pause'; sync(); });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) { visible = es[0].isIntersecting; sync(); }, { threshold: .15 }).observe(sec);
        } else sync();
        paint();
    });
})();
