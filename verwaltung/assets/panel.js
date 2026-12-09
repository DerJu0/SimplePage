/* =====================================================================
   SimplePage Pagebuilder – Editor
   Seitenübersicht → Seite öffnen → Bausteine hinzufügen, per Drag & Drop
   sortieren, Felder ausfüllen → Live-Vorschau → Speichern / Veröffentlichen.
   Die Formulare entstehen automatisch aus PB.blocks (inc/blocks.php).
   ===================================================================== */
(function () {
    'use strict';

    const PB = window.PB;
    const SITE_NAME = String(PB.siteName || 'SimplePage');   // Name der Website (Einstellungen) – Vorschlag für Schriftzüge
    const IS_PB = PB.mode === 'pagebuilder';   // /pagebuilder/ = Seiten bauen; sonst /verwaltung/
    // Rechte des angemeldeten Zugangs – blendet nur Bereiche aus; geprüft wird zusätzlich auf dem Server (api.php)
    const PERM = PB.perms || { admin: true, pages: true, settings: true, content: Object.keys(PB.collections || {}) };
    // Rechte: Bereich ('pages') oder Einzelrecht ('pages.delete', 'content.delete' mit Inhaltsart) – wie pb_can() auf dem Server
    const can = (what, col) => {
        if (PERM.admin) return true;
        const dot = what.indexOf('.');
        if (dot > 0) {
            if ((PERM.deny || []).includes(what)) return false;
            const area = what.slice(0, dot);
            return area === 'content' ? (col ? PERM.content.includes(col) : PERM.content.length > 0) : !!PERM[area];
        }
        return what === 'content' ? PERM.content.includes(col) : !!PERM[what];
    };
    // Gestaltung → 3D-Modelle: Recht „Einstellungen“ mit Einzelrecht „Design“ (der Server prüft model_save/model_delete genauso)
    const canModels = () => can('settings.design');
    const pageRoute = (slug) => (slug === 'startseite' ? '' : slug);   // die Seite „startseite“ ist die Startseite (/)
    const BLOCKS = PB.blocks;
    const app = document.getElementById('app');

    /* ------------------------------------------------------------------ Helfer */
    const PROPS = new Set(['value', 'checked', 'disabled', 'selected', 'multiple', 'hidden']);
    function h(tag, props, ...kids) {
        const el = document.createElement(tag);
        if (props) {
            for (const [k, v] of Object.entries(props)) {
                if (v == null || v === false) continue;
                if (k === 'class') el.className = v;
                else if (k === 'html') el.innerHTML = v;            // nur für vertrauenswürdige Icons
                else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
                else if (PROPS.has(k)) el[k] = v;
                else el.setAttribute(k, v === true ? '' : v);
            }
        }
        for (const kid of kids.flat(Infinity)) {
            if (kid == null || kid === false) continue;
            el.append(kid.nodeType ? kid : document.createTextNode(String(kid)));
        }
        return el;
    }
    // Symbole, die nur die Oberfläche braucht (nicht in ICONS von inc/layout.php)
    PB.icons = Object.assign({ dots: 'M5 12h.01 M12 12h.01 M19 12h.01', info: 'M12 16v-4 M12 8h.01 M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        keys: 'M4 6h16a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2V8a2 2 0 012-2z M6 10h.01 M10 10h.01 M14 10h.01 M18 10h.01 M7 14h10' }, PB.icons);
    function icon(name, cls) {
        const paths = (PB.icons[name] || PB.icons.link).split(' M')
            .map((d, i) => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' + (i ? 'M' + d : d) + '"/>').join('');
        const w = document.createElement('span');
        w.innerHTML = '<svg class="' + (cls || 'ico') + '" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' + paths + '</svg>';
        return w.firstChild;
    }
    const clone = (o) => JSON.parse(JSON.stringify(o));
    const scheduled = (p) => !!(p && p.publishAt && new Date(p.publishAt.replace(' ', 'T')) > new Date());   // Seite mit Veröffentlichung in der Zukunft
    const uid = () => Math.random().toString(36).slice(2, 10);
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
    const srcOf = (v) => (v && v.indexOf('uploads/') === 0 ? PB.site + v : v);
    /* Vorschaubild im Editor: kleine Fassung (uploads/_sizes/<datei>.640.webp) statt des Originals – sechs 24-MP-Fotos
       in einer Liste lassen sonst das Scrollen hängen. Gibt es keine Fassung (kleines Bild, GIF, fremde Adresse), kommt das Original. */
    const thumbOf = (v) => (v && /^uploads\/[^/]+\.(jpe?g|png|webp)$/i.test(v) ? PB.site + 'uploads/_sizes/' + v.slice(8) + '.640.webp' : srcOf(v));
    function thumbImg(v, props) {
        const img = h('img', Object.assign({ alt: '', loading: 'lazy', decoding: 'async' }, props || {}));
        const small = thumbOf(v), orig = srcOf(v);
        if (small !== orig) img.addEventListener('error', () => { if (img.src !== new URL(orig, location.href).href) img.src = orig; }, { once: true });
        img.src = small;
        return img;
    }
    // Schutz: append()/replaceChildren() schreiben null/false sonst als Text („null“) – leere Einträge überall ignorieren
    ['append', 'replaceChildren', 'prepend'].forEach((m) => {
        const orig = Element.prototype[m];
        Element.prototype[m] = function (...kids) { return orig.apply(this, kids.filter((k) => k != null && k !== false)); };
    });
    const fmtDate = (iso) => { const d = new Date(iso); return isNaN(d) ? '' : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' }) + ', ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }); };
    const btn = (label, ico, onclick, cls, title) => h('button', { type: 'button', class: 'btn ' + (cls || 'btn-ghost'), onclick, title }, ico && icon(ico), label && h('span', null, label));
    const iconBtn = (ico, title, onclick, cls) => h('button', { type: 'button', class: 'pb-ibtn ' + (cls || ''), title, 'aria-label': title, onclick }, icon(ico));

    async function api(action, opt) {
        opt = opt || {};
        const init = { method: opt.method || (opt.body || opt.form ? 'POST' : 'GET'), headers: { 'X-CSRF': PB.csrf }, credentials: 'same-origin' };
        if (opt.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opt.body); }
        if (opt.form) init.body = opt.form;
        const r = await fetch(PB.api + '?action=' + action + (opt.query || ''), init);
        let j = {};
        try { j = await r.json(); } catch (e) { throw new Error('Unerwartete Antwort vom Server (' + r.status + ').'); }
        if (r.status === 401) { toast('Sitzung abgelaufen – bitte neu anmelden.', 'err'); setTimeout(() => location.reload(), 1600); }
        if (!r.ok) { const e = new Error(j.error || 'Unbekannter Fehler'); e.field = j.field; throw e; }
        return j;
    }
    // Wie api(…, { form }), aber mit Fortschritt beim Hochladen (fetch kennt keinen Upload-Fortschritt) – onProg(gesendet, gesamt)
    function apiUpload(action, form, onProg) {
        return new Promise((resolve, reject) => {
            const x = new XMLHttpRequest();
            x.open('POST', PB.api + '?action=' + action);
            x.setRequestHeader('X-CSRF', PB.csrf);
            x.withCredentials = true;
            x.upload.onprogress = (e) => { if (e.lengthComputable && onProg) onProg(e.loaded, e.total); };
            x.onerror = () => reject(new Error('Keine Verbindung zum Server.'));
            x.onload = () => {
                let j = {};
                try { j = JSON.parse(x.responseText); } catch (e) { reject(new Error('Unerwartete Antwort vom Server (' + x.status + ').')); return; }
                if (x.status === 401) { toast('Sitzung abgelaufen – bitte neu anmelden.', 'err'); setTimeout(() => location.reload(), 1600); }
                if (x.status < 200 || x.status >= 300) { const e = new Error(j.error || 'Unbekannter Fehler'); e.field = j.field; reject(e); return; }
                resolve(j);
            };
            x.send(form);
        });
    }
    /* Restzeit beim Hochladen: Geschwindigkeit = gleitender Mittelwert der letzten ~8 s */
    function transferMeter() {
        let s = [], rate = 0; const t0 = performance.now();
        return (done, total) => {
            const now = performance.now();
            s.push([now, done]);
            while (s.length > 2 && now - s[0][0] > 8000) s.shift();
            const dt = (now - s[0][0]) / 1000;
            if (dt >= .5) { const r = Math.max(0, (done - s[0][1]) / dt); rate = rate ? rate * .6 + r * .4 : r; }
            return { rate, left: total > 0 && rate > 0 && now - t0 > 1200 ? Math.max(0, (total - done) / rate) : null };
        };
    }
    const fmtLeft = (sec) => {
        if (sec == null || !isFinite(sec)) return 'Restzeit wird berechnet …';
        sec = Math.ceil(sec); const two = (n) => String(n).padStart(2, '0');
        return sec >= 3600 ? Math.floor(sec / 3600) + ':' + two(Math.floor(sec % 3600 / 60)) + ':' + two(sec % 60) + ' h verbleibend' : two(Math.floor(sec / 60)) + ':' + two(sec % 60) + ' min verbleibend';
    };
    const fmtRate = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB/s' : Math.max(1, Math.round(b / 1024)) + ' KB/s');

    /* ------------------------------------------------------------------ Toasts & Dialoge */
    const toasts = h('div', { class: 'pb-toasts', role: 'status' });
    document.body.append(toasts);
    function toast(msg, type) {
        const t = h('div', { class: 'pb-toast ' + (type || 'ok') }, icon(type === 'err' ? 'press' : 'check'), h('span', null, msg));
        toasts.append(t);
        setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 300); }, type === 'err' ? 5000 : 2400);
    }

    function modal(title, body, actions, opts) {
        opts = opts || {};
        const box = h('div', { class: 'pb-modal panel ' + (opts.cls || ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': title });
        const back = h('div', { class: 'pb-backdrop' }, box);
        const close = () => { back.remove(); document.removeEventListener('keydown', onKey); if (opts.onclose) opts.onclose(); };
        const onKey = (e) => { if (e.key === 'Escape') close(); };
        box.append(...[
            h('div', { class: 'pb-modal-head' }, h('h2', { class: 'h3' }, title), iconBtn('close', 'Schließen', close)),
            h('div', { class: 'pb-modal-body' }, body),
            actions && actions.length ? h('div', { class: 'pb-modal-foot' }, actions) : null
        ].filter(Boolean));   // append() schreibt null sonst als Text „null“
        back.addEventListener('mousedown', (e) => { if (e.target === back) close(); });
        document.addEventListener('keydown', onKey);
        document.body.append(back);
        const f = box.querySelector('input, textarea, select, .pb-tile');
        if (f) setTimeout(() => f.focus(), 30);
        return { close, box };
    }
    /** Eingabe-Dialog (ein Textfeld); liefert den Text oder null */
    function askText(title, label, value, okLabel) {
        return new Promise((resolve) => {
            let done = false;
            const inp = h('input', { class: 'input', type: 'text', value: value || '', maxlength: '80' });
            const ok = () => { const v = inp.value.trim(); if (!v) return; done = true; m.close(); resolve(v); };
            inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') ok(); });
            const m = modal(title, h('div', { class: 'field' }, h('label', { class: 'label' }, label), inp), [
                btn('Abbrechen', null, () => { done = true; m.close(); resolve(null); }),
                btn(okLabel || 'OK', 'check', ok, 'btn-primary'),
            ], { onclose: () => { if (!done) resolve(null); } });
        });
    }
    /** Link für Text-Felder: Seite / Webadresse / E-Mail / Telefon → { text, url } (url mit mailto:/tel:/https://) oder null */
    const LINK_KINDS = { page: ['Seite', 'z. B. kontakt oder blog', 'Seite wählen oder Adresse eingeben'], web: ['Webadresse', 'https://…', 'Öffnet in einem neuen Tab'],
        mail: ['E-Mail', 'name@beispiel.de', 'Öffnet das E-Mail-Programm des Besuchers'], tel: ['Telefon', '+49 123 456789', 'Auf dem Handy direkt anrufen'] };
    function linkUrl(kind, v) {
        v = v.trim();
        if (!v) return '';
        if (/^(mailto:|tel:|https?:\/\/|#)/i.test(v)) return v.replace(/^tel:(.*)$/i, (m, n) => 'tel:' + n.replace(/[^\d+]/g, ''));
        if (kind === 'mail' || /^[^\s@()]+@[^\s@()]+\.[a-z]{2,}$/i.test(v)) return 'mailto:' + v;
        if (kind === 'tel') return 'tel:' + v.replace(/[^\d+]/g, '');
        if (kind === 'web' || /^www\./i.test(v)) return 'https://' + v.replace(/^\/+/, '');
        return v.replace(/^\/+/, '');
    }
    function linkDialog(selText) {
        return new Promise((resolve) => {
            let done = false, kind = 'page';
            const txt = h('input', { class: 'input', type: 'text', value: selText || '', maxlength: '120', placeholder: 'Wie der Link im Text heißt' });
            const to = h('input', { class: 'input mono', type: 'text', list: 'pb-links', maxlength: '300' });
            const toLbl = h('label', { class: 'label' }), toHint = h('span', { class: 'hint' }), err = h('span', { class: 'hint pb-err' });
            const kinds = h('div', { class: 'pb-seg pb-seg-wide', role: 'group', 'aria-label': 'Art des Links' });
            const setKind = (k) => {
                kind = k;
                kinds.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b.dataset.k === k));
                toLbl.textContent = k === 'page' ? 'Seite' : k === 'web' ? 'Adresse' : k === 'mail' ? 'E-Mail-Adresse' : 'Telefonnummer';
                to.placeholder = LINK_KINDS[k][1]; to.type = k === 'mail' ? 'email' : k === 'tel' ? 'tel' : 'text';
                to.toggleAttribute('list', k === 'page'); if (k === 'page') to.setAttribute('list', 'pb-links');
                toHint.textContent = LINK_KINDS[k][2]; err.textContent = '';
            };
            Object.entries(LINK_KINDS).forEach(([k, [l]]) => kinds.append(h('button', { type: 'button', 'data-k': k, onclick: () => { setKind(k); to.focus(); } }, l)));
            // Eingabe erkennt die Art selbst (E-Mail-Adresse, Telefonnummer, www./https://)
            to.addEventListener('input', () => {
                const v = to.value.trim(); err.textContent = '';
                if (/^mailto:|^[^\s@]+@[^\s@]+$/i.test(v) && kind !== 'mail') setKind('mail');
                else if (/^tel:|^\+?\d[\d\s/()-]{5,}$/.test(v) && kind !== 'tel') setKind('tel');
                else if (/^(https?:\/\/|www\.)/i.test(v) && kind !== 'web') setKind('web');
            });
            const ok = () => {
                const url = linkUrl(kind, to.value);
                if (!url) { err.textContent = 'Bitte ein Ziel angeben.'; to.focus(); return; }
                if (kind === 'mail' && !/^mailto:[^\s@]+@[^\s@]+\.[a-z]{2,}$/i.test(url)) { err.textContent = 'Das sieht nicht wie eine E-Mail-Adresse aus.'; to.focus(); return; }
                if (kind === 'tel' && !/^tel:\+?\d{4,}$/.test(url)) { err.textContent = 'Bitte eine Telefonnummer eingeben.'; to.focus(); return; }
                const text = txt.value.trim().replace(/[\[\]]/g, '') || to.value.trim().replace(/^(mailto:|tel:|https?:\/\/)/i, '').replace(/[\[\]]/g, '');
                done = true; m.close(); resolve({ text, url });
            };
            [txt, to].forEach((i) => i.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); ok(); } }));
            setKind('page');
            const m = modal('Link einfügen', h('div', { class: 'pb-linkdlg' }, kinds,
                h('div', { class: 'field' }, toLbl, to, toHint, err),
                h('div', { class: 'field' }, h('label', { class: 'label' }, 'Linktext'), txt, h('span', { class: 'hint' }, 'Leer = die Adresse selbst'))), [
                btn('Abbrechen', null, () => { done = true; m.close(); resolve(null); }),
                btn('Einfügen', 'check', ok, 'btn-primary'),
            ], { onclose: () => { if (!done) resolve(null); } });
            setTimeout(() => to.focus(), 40);
        });
    }
    /* Google Search Console: Bestätigungsdatei (googleXXXX.html) hochladen – liegt danach im Hauptordner der Website.
       Es gibt genau eine Datei: Ist sie da, ist „Hochladen“ gesperrt; „Entfernen“ gibt den Knopf wieder frei. */
    function googleVerifyPanel() {
        const box = h('div', { class: 'field pb-gverify' });
        const render = () => {
            const f = S.set.googleFile || '';
            const input = h('input', { type: 'file', accept: '.html,text/html', hidden: true, onchange: async (e) => {
                const file = e.target.files[0]; e.target.value = '';
                if (!file) return;
                if (!/^google[0-9a-f]{8,40}\.html$/.test(file.name)) { toast('Das ist keine Google-Bestätigungsdatei (Name wie „google1234abcd.html“).', 'err'); return; }
                const fd = new FormData(); fd.append('file', file); fd.append('csrf', PB.csrf);
                up.disabled = true;
                try { const r = await api('google_verify_upload', { form: fd }); S.set.googleFile = r.googleFile; toast('Bestätigungsdatei hochgeladen – jetzt in der Search Console auf „Bestätigen“ klicken'); }
                catch (err) { toast(err.message, 'err'); }
                render();
            } });
            const up = btn(f ? 'Hochgeladen' : 'Bestätigungsdatei hochladen', f ? 'check' : 'upload', () => input.click(), f ? 'btn-ghost pb-sm' : 'btn-primary pb-sm',
                f ? 'Es ist bereits eine Bestätigungsdatei vorhanden – zum Austauschen erst entfernen' : 'HTML-Datei aus der Google Search Console auswählen');
            up.disabled = !!f;
            const del = f ? btn('Entfernen', 'trash', async () => {
                if (!(await confirmBox('Bestätigungsdatei „' + f + '“ entfernen? Google prüft die Inhaberschaft regelmäßig – ohne Datei (oder Meta-Tag unter SEO) geht sie verloren.', 'Entfernen', true))) return;
                try { const r = await api('google_verify_delete', { body: {} }); S.set.googleFile = r.googleFile || ''; toast('Bestätigungsdatei entfernt'); } catch (err) { toast(err.message, 'err'); }
                render();
            }, 'btn-ghost pb-sm is-danger') : null;
            box.replaceChildren(
                h('span', { class: 'label' }, 'Google Search Console – Inhaberschaft bestätigen'),
                h('p', { class: 'hint' }, f
                    ? ['Bestätigt über die Datei ', h('a', { href: PB.site + f, target: '_blank', rel: 'noopener', class: 'mono' }, f), ' im Hauptordner. Der Meta-Tag unter „SEO“ ist dadurch aus.']
                    : 'In der Search Console „HTML-Datei“ als Bestätigungsmethode wählen, die Datei herunterladen und hier hochladen. Danach dort auf „Bestätigen“ klicken.'),
                h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, up, del, input));
        };
        render();
        return box;
    }
    function confirmBox(text, okLabel, danger, extra) {   // extra: zusätzliches Element unter dem Text (z. B. Häkchen)
        return new Promise((resolve) => {
            let done = false;
            const m = modal('Bitte bestätigen', extra ? h('div', null, h('p', null, text), extra) : h('p', null, text), [
                btn('Abbrechen', null, () => { done = true; m.close(); resolve(false); }),
                btn(okLabel || 'OK', danger ? 'trash' : 'check', () => { done = true; m.close(); resolve(true); }, danger ? 'btn-danger' : 'btn-primary'),
            ], { onclose: () => { if (!done) resolve(false); } });
        });
    }

    /* ------------------------------------------------------------------ Zustand */
    const S = {
        view: 'list', pages: [], page: null, original: '', dirty: false,
        tab: 'blocks', open: new Set(), openItems: new Set(), selected: -1,
        device: 'desktop', pane: 'edit', hist: [], hi: -1,
    };

    /* ------------------------------------------------------------------ Bausteine anlegen */
    function defaults(fields) {
        const d = {};
        fields.forEach((f) => { d[f.key] = f.type === 'list' ? clone(f.items || []) : clone(f.default); });   // items = Beispiel-Einträge
        return d;
    }
    function listField(type, key) { return BLOCKS[type].fields.find((f) => f.key === key); }
    function newItem(lf, preset) { return Object.assign(defaults(lf.fields), preset || {}); }

    const STARTER_ITEMS = {
        features: [{ icon: 'star', title: 'Erster Vorteil', text: 'Kurz beschreiben, was dich auszeichnet.' }, { icon: 'check', title: 'Zweiter Vorteil', text: 'Ein Satz genügt.' }, { icon: 'bolt', title: 'Dritter Vorteil', text: 'Klar und konkret.' }],
        cards: [{ title: 'Erste Karte', text: 'Kurzer Text.' }, { title: 'Zweite Karte', text: 'Kurzer Text.' }, { title: 'Dritte Karte', text: 'Kurzer Text.' }],
    };
    function newBlock(type, preset) {
        const data = defaults(BLOCKS[type].fields);
        if (STARTER_ITEMS[type]) data.items = STARTER_ITEMS[type].map((p) => newItem(listField(type, 'items'), p));
        if (type === 'row' && !(preset && preset.mode)) data.mode = 'blocks';   // neues „Nebeneinander“ = Gruppe (gespeicherte bleiben „Felder“)
        return { id: uid(), type, hidden: false, data: Object.assign(data, preset || {}) };
    }

    const TEMPLATES = {
        empty:   { label: 'Leere Seite', icon: 'doc', desc: 'Du fängst ganz von vorne an.', blocks: () => [] },
        landing: { label: 'Landingpage', icon: 'home', desc: 'Titelbereich, Text & Bild, Merkmale, Karten und Aufruf.', blocks: (t) => [
            newBlock('hero', { tag: SITE_NAME.toUpperCase() + '  │  ' + t.toUpperCase(), title: t, accent: '', btn2_label: 'Mehr erfahren', btn2_url: '#mehr' }),
            newBlock('split', { kicker: 'Über uns', title: 'Wer wir sind' }), newBlock('features'), newBlock('cards'), newBlock('cta')] },
        gallery: { label: 'Bildstrecke', icon: 'grid', desc: 'Kopfzeile, Text und eine große Galerie.', head: true, blocks: () => [
            newBlock('text', { kicker: 'Bildstrecke', title: 'Über diese Bilder', body: 'Wann, wo und womit die Bilder entstanden sind.' }),
            newBlock('gallery', { title: 'Bilder' }), newBlock('latest', { source: 'blog', title: 'Mehr aus dem Blog' })] },
        info:    { label: 'Textseite', icon: 'text', desc: 'Kopfzeile, Text, Zitat und Kontakt-Aufruf.', head: true, blocks: () => [
            newBlock('text'), newBlock('quote'), newBlock('cta', { style: 'plain' })] },
        event:   { label: 'Event-Bericht', icon: 'calendar', desc: 'Titelbereich, Zahlen, Ablauf, Galerie, Video und Aufruf.', blocks: (t) => [
            newBlock('hero', { tag: SITE_NAME.toUpperCase() + '  │  EVENT', title: t, accent: '', text: 'Wann und wo – und was diesen Tag besonders gemacht hat.', btn1_label: 'Bilder ansehen', btn1_url: '#bilder', ring: false }),
            newBlock('counter', { kicker: 'Der Tag in Zahlen' }), newBlock('timeline', { kicker: 'Ablauf', title: 'So lief der Tag' }),
            newBlock('gallery', { kicker: 'Bilder', title: 'Die besten Momente' }), newBlock('video', { kicker: 'Film', title: 'Das Video zum Event' }),
            newBlock('cta', { kicker: 'Dein Event?', title: 'Lass uns deinen Tag festhalten' })] },
        services: { label: 'Leistungen & Preise', icon: 'bolt', desc: 'Titelbereich, Merkmale, Pakete, Vorher/Nachher, FAQ und Aufruf.', blocks: (t) => [
            newBlock('hero', { tag: SITE_NAME.toUpperCase() + '  │  LEISTUNGEN', title: t, accent: '', btn1_label: 'Pakete ansehen', btn1_url: '#pakete', ring: false }),
            newBlock('features', { kicker: 'Leistungen', title: 'Was du bekommst' }), newBlock('pricing'), newBlock('beforeafter'),
            newBlock('faq'), newBlock('cta')] },
    };
    // eigene Vorlagen (in der Verwaltung gespeicherte Seiten) – werden beim Öffnen von „Neue Seite“ geladen
    let OWN_TEMPLATES = [];

    /* ------------------------------------------------------------------ Verlauf (Rückgängig) */
    function pushHistory() {
        const snap = JSON.stringify(S.page);
        if (S.hist[S.hi] === snap) return;
        S.hist = S.hist.slice(0, S.hi + 1);
        S.hist.push(snap);
        if (S.hist.length > 80) S.hist.shift();
        S.hi = S.hist.length - 1;
        updateTop();
    }
    const pushHistorySoon = debounce(pushHistory, 450);
    function undo() { pushHistory(); if (S.hi > 0) restore(--S.hi); }
    function redo() { if (S.hi < S.hist.length - 1) restore(++S.hi); }
    function restore(i) {
        S.page = JSON.parse(S.hist[i]);
        S.dirty = true;
        renderSide(); updateTop(); refreshPreview();
    }

    /* ------------------------------------------------------------------ Änderungen */
    function changed(structural) {
        if (S.view === 'collection') { S.dirty = true; colDirtyUI(); if (structural) renderEntryForm(); return; }
        if (S.view === 'settings') {
            S.dirty = true; setDirtyUI();
            if (S.set.group === 'design' && S.set.data.accent) applyAccent(S.set.data.accent);
            if (S.set.group === 'design' && !structural) scheduleBgPreview();
            if (structural) renderSettingsForm();
            else if (S.set.group === 'seo' || S.set.group === 'general') { const old = setMain.querySelector('.pb-serp'); if (old) old.replaceWith(serpPreview()); }
            if (structural && DLG_RERENDER) DLG_RERENDER();   // offener Motiv-Dialog (Zahnrad) zeigt die neue Auswahl
            return;
        }
        S.dirty = true;
        updateTop();
        if (structural) { renderSide(); pushHistory(); } else pushHistorySoon();
        if (structural && DLG_RERENDER) DLG_RERENDER();
        schedulePreview();
    }
    /* Einstellungs-Dialog eines Motivs (Zahnrad): links angedockt, damit die Vorschau rechts sichtbar bleibt.
       renderFn() liefert den Inhalt; nach strukturellen Änderungen (changed(true)) wird er neu aufgebaut. */
    let DLG_RERENDER = null;
    function dockDialog(title, renderFn, actionsFn) {
        let m = null;
        const body = h('div', { class: 'pb-form pb-dock-body' });
        const render = () => {
            const sc = m && m.box.querySelector('.pb-modal-body'), top = sc ? sc.scrollTop : 0;
            body.replaceChildren(...[].concat(renderFn()).flat().filter(Boolean));
            if (sc) sc.scrollTop = top;
        };
        render();
        m = modal(title, body, actionsFn ? actionsFn(() => m.close(), render) : [btn('Fertig', 'check', () => m.close(), 'btn-primary')],
            { cls: 'pb-modal-dock', onclose: () => { if (DLG_RERENDER === render) DLG_RERENDER = null; } });
        m.box.parentElement.classList.add('is-dock');
        dockDrag(m.box);
        DLG_RERENDER = render;
        return m;
    }
    /* Andock-Dialoge (Motiv … einstellen) an der Kopfzeile frei verschieben – Lage im Browser gemerkt,
       Doppelklick auf die Kopfzeile = zurück an den Standardplatz. Auf dem Handy (mittig, volle Breite) aus. */
    let DOCK_POS = (() => { try { return JSON.parse(localStorage.getItem('pb-dock-pos') || 'null'); } catch (e) { return null; } })();
    function dockDrag(box) {
        const head = box.querySelector('.pb-modal-head');
        if (!head || matchMedia('(max-width: 760px)').matches) return;
        head.classList.add('is-drag');
        head.title = 'Ziehen zum Verschieben · Doppelklick: zurück an den Standardplatz';
        const place = (x, y) => {
            const w = box.offsetWidth;
            x = Math.min(Math.max(x, 120 - w), innerWidth - 120);   // Kopfzeile bleibt immer greifbar
            y = Math.min(Math.max(y, 8), innerHeight - 56);
            Object.assign(box.style, { position: 'fixed', left: x + 'px', top: y + 'px', margin: '0', animation: 'none', maxHeight: Math.max(240, innerHeight - y - 12) + 'px' });
            return { x, y };
        };
        if (DOCK_POS) requestAnimationFrame(() => place(DOCK_POS.x, DOCK_POS.y));
        let drag = null;
        head.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button, a, input, select')) return;
            const r = box.getBoundingClientRect();
            drag = { dx: e.clientX - r.left, dy: e.clientY - r.top };
            head.setPointerCapture(e.pointerId);
            box.classList.add('is-dragging');
            e.preventDefault();
        });
        head.addEventListener('pointermove', (e) => { if (drag) place(e.clientX - drag.dx, e.clientY - drag.dy); });
        const end = () => {
            if (!drag) return;
            drag = null;
            box.classList.remove('is-dragging');
            const r = box.getBoundingClientRect();
            DOCK_POS = { x: Math.round(r.left), y: Math.round(r.top) };
            try { localStorage.setItem('pb-dock-pos', JSON.stringify(DOCK_POS)); } catch (err) { /* egal */ }
        };
        head.addEventListener('pointerup', end);
        head.addEventListener('pointercancel', end);
        head.addEventListener('dblclick', (e) => {
            if (e.target.closest('button, input')) return;
            DOCK_POS = null;
            try { localStorage.removeItem('pb-dock-pos'); } catch (err) { /* egal */ }
            ['position', 'left', 'top', 'margin', 'animation', 'maxHeight'].forEach((k) => { box.style[k] = ''; });
        });
    }
    /* Einstellungen eines Bausteins: frei verschiebbares Fenster (wie „Motiv einstellen“, dockDrag) – ohne Abdunkeln, damit
       Vorschau und Liste bedienbar bleiben; ein Klick auf einen anderen Baustein (Liste oder Vorschau) wechselt den Inhalt.
       Welcher Baustein offen ist, steht in S.open (höchstens einer); renderSide() ruft syncBlockWin() auf. */
    let BWIN = null;
    function closeBlockWin() {
        if (!BWIN) return;
        const col = BWIN.box.parentElement;
        BWIN.box.remove();
        if (col && col.classList) { col.classList.remove('has-insp'); setTimeout(pvPlace, 50); }
        document.removeEventListener('keydown', BWIN.onKey);
        BWIN = null;
        if (S.open && S.open.size) S.open = new Set();
        if (side) side.querySelectorAll('.pb-block.is-open').forEach((x) => x.classList.remove('is-open'));
    }
    function syncBlockWin() {
        // Editor neu aufgebaut (neue Spalten): altes Fenster hängt nicht mehr im Dokument → neu anlegen
        if (BWIN && !BWIN.box.isConnected) { document.removeEventListener('keydown', BWIN.onKey); BWIN = null; }
        const id = S.open && S.open.size ? [...S.open][0] : null;
        const i = id && S.page && side && side.isConnected ? S.page.blocks.findIndex((x) => x.id === id) : -1;
        if (i < 0) { closeBlockWin(); return; }
        const b = S.page.blocks[i], def = BLOCKS[b.type], n = S.page.blocks.length;
        if (!BWIN) {
            // Titel = Namensfeld: leer = Bausteintyp (Platzhalter), eigener Name erscheint nur im Pagebuilder
            const title = h('input', { class: 'h3 pb-bwin-name', type: 'text', maxlength: '60', spellcheck: 'false',
                title: 'Klicken zum Umbenennen – der Name erscheint nur hier im Pagebuilder, nicht auf der Website' });
            title.addEventListener('input', () => { if (BWIN && BWIN.onName) BWIN.onName(title.value); });
            title.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); title.blur(); } });
            title.addEventListener('blur', () => { const v = title.value.replace(/\s+/g, ' ').trim(); if (v !== title.value) { title.value = v; if (BWIN && BWIN.onName) BWIN.onName(v); } });
            const ico = h('span', { class: 'pb-bwin-ico' }), sub = h('small', { class: 'pb-bwin-sub' }), acts = h('span', { class: 'pb-block-actions pb-bwin-acts' });
            const head = h('div', { class: 'pb-modal-head' }, ico, h('div', { class: 'pb-bwin-t' }, title, sub), acts, iconBtn('close', 'Schließen (Esc)', closeBlockWin));
            const body = h('div', { class: 'pb-modal-body' });
            // Pagebuilder: feste Spalte rechts neben der Vorschau (verdeckt sie nicht) – sonst wie früher frei verschiebbar
            const col = app.querySelector('.pb-main.pb-edit');
            const box = h('div', { class: 'pb-modal panel pb-modal-dock pb-bwin' + (col ? ' is-insp' : ''), role: col ? 'complementary' : 'dialog', 'aria-modal': col ? null : 'false' },
                head, body, h('div', { class: 'pb-modal-foot' }, btn('Fertig', 'check', closeBlockWin, 'btn-primary')));
            if (col) { col.append(box); col.classList.add('has-insp'); setTimeout(pvPlace, 50); }
            else { document.body.append(box); dockDrag(box); }
            // Esc schließt – aber nicht, solange ein anderer Dialog (Bestätigen, Mediathek …) offen ist oder gezogen wird
            const onKey = (e) => { if (e.key === 'Escape' && !document.querySelector('.pb-backdrop') && !pbDrag.cur) closeBlockWin(); };
            document.addEventListener('keydown', onKey);
            BWIN = { box, ico, title, sub, acts, body, onKey, id: null };
        }
        // Baustein in einer Gruppe bearbeiten (S.child): eigener Inhalt im selben Fenster, „Zurück zur Gruppe“
        const ch = S.child && isGroup(b) ? grpKids(b).find((x) => x.id === S.child) : null;
        if (S.child && !ch) S.child = null;
        if (ch) {
            const cdef = BLOCKS[ch.type], kids = grpKids(b), k = kids.indexOf(ch);
            const same2 = BWIN.id === ch.id, top2 = same2 ? BWIN.body.scrollTop : 0;
            BWIN.id = ch.id;
            const subT = () => 'In der Gruppe „' + blockLabel(b) + '“ · Spalte ' + (k + 1) + ' von ' + kids.length + (summary(ch) ? ' · ' + summary(ch) : '');
            const toGroup = () => { S.child = null; renderSide(); };
            BWIN.ico.replaceChildren(icon(cdef.icon));
            BWIN.title.placeholder = cdef.label;
            if (!same2 || document.activeElement !== BWIN.title) BWIN.title.value = ch.name || '';
            BWIN.title.setAttribute('aria-label', 'Name des Bausteins (leer = ' + cdef.label + ')');
            BWIN.box.setAttribute('aria-label', (ch.name || cdef.label) + ' einstellen');
            BWIN.sub.textContent = subT();
            BWIN.onName = (v) => {
                const t = v.replace(/\s+/g, ' ').trim().slice(0, 60);
                if (t) ch.name = t; else delete ch.name;
                BWIN.sub.textContent = subT();
                S.dirty = true; updateTop(); pushHistorySoon();
            };
            BWIN.acts.replaceChildren(
                iconBtn('back', 'Zurück zur Gruppe', toGroup),
                iconBtn('up', 'Nach links', () => grpMove(b, k, k - 1)),
                iconBtn('down', 'Nach rechts', () => grpMove(b, k, k + 1)),
                iconBtn('outdent', 'Aus der Gruppe nehmen (darunter einfügen)', () => grpOut(b, k)),
                iconBtn('trash', 'Löschen', () => grpDel(b, k), 'is-danger'));
            BWIN.body.replaceChildren(
                h('button', { type: 'button', class: 'pb-linkbtn pb-gback', onclick: toGroup }, icon('back'), h('span', null, 'Zurück zur Gruppe „' + blockLabel(b) + '“')),
                h('div', { class: 'field pb-field pb-gw-field' }, h('label', { class: 'label' }, 'Breite in der Gruppe'), grpWSeg(ch)),
                compactBody(ch, cdef, { parent: b, onSummary: () => { if (BWIN) BWIN.sub.textContent = subT(); } }));
            BWIN.body.scrollTop = top2;
            return;
        }
        const same = BWIN.id === b.id, top = same ? BWIN.body.scrollTop : 0;
        BWIN.id = b.id;
        const subText = () => (b.name ? def.label + ' · ' : '') + 'Baustein ' + (i + 1) + ' von ' + n + (b.hidden ? ' · ausgeblendet' : '') + (summary(b) ? ' · ' + summary(b) : '');
        BWIN.ico.replaceChildren(icon(def.icon));
        BWIN.title.placeholder = def.label;   // kurz – rechts daneben stehen die Knöpfe; „einstellen“ steht im aria-label
        if (!same || document.activeElement !== BWIN.title) BWIN.title.value = b.name || '';
        BWIN.title.setAttribute('aria-label', 'Name des Bausteins (leer = ' + def.label + ')');
        BWIN.box.setAttribute('aria-label', blockLabel(b) + ' einstellen');
        BWIN.sub.textContent = subText();
        BWIN.onName = (v) => {
            const t = v.replace(/\s+/g, ' ').trim().slice(0, 60);
            if (t) b.name = t; else delete b.name;
            BWIN.sub.textContent = subText();
            BWIN.box.setAttribute('aria-label', blockLabel(b) + ' einstellen');
            syncListName(b);
            S.dirty = true; updateTop(); pushHistorySoon();   // ohne Vorschau neu zu laden – der Name erscheint nicht auf der Website
        };
        BWIN.acts.replaceChildren(
            iconBtn('up', 'Nach oben', () => move(i, i - 1)),
            iconBtn('down', 'Nach unten', () => move(i, i + 1)),
            iconBtn('eye', b.hidden ? 'Wieder anzeigen' : 'Ausblenden', () => { b.hidden = !b.hidden; changed(true); }, b.hidden ? 'is-off' : ''),
            iconBtn('duplicate', 'Duplizieren', () => { const c = clone(b); c.id = uid(); S.page.blocks.splice(i + 1, 0, c); S.open = new Set([c.id]); S.selected = i + 1; changed(true); }),
            iconBtn('trash', 'Löschen', async () => {
                if (!(await confirmBox('Baustein „' + blockLabel(b) + (summary(b) ? ' – ' + summary(b) : '') + '“ löschen?', 'Löschen', true))) return;
                const k = S.page.blocks.indexOf(b); if (k < 0) return;
                S.page.blocks.splice(k, 1); S.selected = -1; S.open = new Set(); changed(true);
            }, 'is-danger'));
        BWIN.body.replaceChildren(compactBody(b, def, { onSummary: () => {
            syncListName(b);
            if (BWIN) BWIN.sub.textContent = subText();
        } }));
        BWIN.body.scrollTop = top;
    }
    // Editor verlassen (Seitenliste, Verwaltung …): Fenster mit schließen
    new MutationObserver(() => { if (BWIN && !(side && side.isConnected)) closeBlockWin(); }).observe(app, { childList: true });
    window.addEventListener('beforeunload', (e) => { if (S.dirty) { e.preventDefault(); e.returnValue = ''; } });

    /* ================================================================== SEITENÜBERSICHT */
    async function showList() {
        if (!can('pages')) return showOverview();   // Seitenliste gehört zum Pagebuilder-Recht
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem zur Übersicht wechseln?', 'Verwerfen', true))) return;
        S.view = 'list'; S.page = null; S.dirty = false;
        history.replaceState(null, '', location.pathname + (IS_PB ? '' : '?bereich=seiten'));
        app.replaceChildren(topbar(), h('div', { class: 'pb-loading' }, 'Seiten werden geladen …'));
        try { S.pages = (await api('list')).pages; } catch (e) { toast(e.message, 'err'); S.pages = []; }
        try { S.navSlugs = new Set((await api('nav')).items.filter((i) => i.type === 'page').map((i) => i.slug)); } catch (e) { S.navSlugs = null; }
        renderList();
    }

    /* ================================================================== NAVIGATION (obere Leiste der Website)
       Gespeichert in sp_settings 'nav' als flache Liste: {type: page|url|none, slug|url, label, icon, blank, sub}.
       sub = Unterpunkt des Haupteintrags darüber; „none“ = Kein Link (öffnet nur seine Unterpunkte, nie selbst Unterpunkt).
       Aufbau: oben Vorschau (Klick wählt), links Baum (Ziehen am Griff, weiter rechts = Unterpunkt), rechts Einstellungen
       des gewählten Eintrags (Art, Ziel, Symbol, Name, Position). Styles .pb-ne-* in panel.css. */
    async function navEditor(focusSlug) {
        let data;
        try { data = await api('nav'); } catch (e) { toast(e.message, 'err'); return; }
        const items = data.items.map((i) => Object.assign({ sub: false }, i));
        const pages = data.pages;
        const pageBy = Object.fromEntries(pages.map((p) => [p.slug, p]));
        let dirty = false;
        let sel = Math.max(0, items.findIndex((i) => i.type === 'page' && i.slug === focusSlug));
        if (!items.length) sel = -1;

        const nameOf = (it) => (it.label || '').trim() || (it.type === 'page' ? (pageBy[it.slug] ? pageBy[it.slug].title : it.slug) : it.type === 'url' ? it.url : '') || 'Ohne Namen';
        const parentIdx = (i) => { for (let j = i - 1; j >= 0; j--) if (!items[j].sub) return j; return -1; };
        const blockLen = (i) => { let n = 1; while (i + n < items.length && items[i + n].sub) n++; return n; };   // Haupteintrag + seine Unterpunkte
        const tops = () => items.filter((x) => !x.sub).length;
        const metaOf = (it) => it.type === 'page' ? (pageBy[it.slug] ? '/' + pageBy[it.slug].route : 'Seite fehlt') : it.type === 'url' ? (it.url || 'kein Ziel') : 'öffnet nur die Unterpunkte';
        const firstFree = () => (pages.find((p) => p.status === 'published' && !items.some((i) => i.type === 'page' && i.slug === p.slug)) || pages[0] || {}).slug;
        // Probleme je Eintrag: [Stufe, Hinweis, Schild]; „err“ außer „leer“/„fehlt“ verhindert das Speichern
        const problems = (it, i) => {
            const out = [];
            if (it.type === 'page' && !pageBy[it.slug]) out.push(['err', 'Die Seite gibt es nicht mehr – bitte eine andere wählen oder den Eintrag entfernen.', 'fehlt']);
            else if (it.type === 'page' && pageBy[it.slug].status !== 'published') out.push(['warn', 'Diese Seite ist ein Entwurf – sie erscheint erst im Menü, wenn sie online ist.', 'Entwurf']);
            if (it.type === 'url' && !it.url) out.push(['err', 'Ein eigener Link braucht ein Ziel.', 'ohne Ziel']);
            if ((it.type === 'url' || it.type === 'none') && !(it.label || '').trim()) out.push(['err', it.type === 'url' ? 'Ein eigener Link braucht einen Namen.' : 'Ein Eintrag ohne Link braucht einen Namen.', 'ohne Name']);
            if (it.type === 'none' && !it.sub && blockLen(i) === 1) out.push(['err', 'Noch keine Unterpunkte – ohne Unterpunkte erscheint dieser Eintrag nicht auf der Website.', 'leer']);
            return out;
        };

        const pvBar = h('div', { class: 'pb-ne-pv-bar' });
        const tree = h('div', { class: 'pb-ne-tree', role: 'listbox', 'aria-label': 'Einträge' });
        const insp = h('div', { class: 'pb-ne-insp' });
        const changed = () => { dirty = true; render(); };
        const select = (i) => { sel = i; render(); };
        const focusSel = () => { const r = tree.querySelector('.pb-ne-row.is-sel'); if (r) r.focus(); };

        function renderPreview() {
            const groups = [];
            items.forEach((it, i) => { if (it.sub && groups.length) groups[groups.length - 1].kids.push(i); else groups.push({ i, kids: [] }); });
            const pill = (i, extra) => {
                const it = items[i], off = it.type === 'page' && pageBy[it.slug] && pageBy[it.slug].status !== 'published';
                return h('button', { type: 'button', class: 'pb-ne-pill' + (i === sel ? ' is-sel' : '') + (it.type === 'none' ? ' is-group' : '') + (off ? ' is-off' : ''),
                    onclick: (e) => { e.stopPropagation(); select(i); } }, icon(it.icon || 'doc'), nameOf(it), extra);
            };
            pvBar.replaceChildren(...(groups.length ? groups.map((g) => h('div', { class: 'pb-ne-pv-grp' + (g.i === sel || g.kids.includes(sel) ? ' is-sel' : '') },
                pill(g.i, g.kids.length ? icon('down', 'ico pb-ne-car') : null),
                g.kids.length ? h('div', { class: 'pb-ne-drop' }, g.kids.map((k) => pill(k))) : null))
                : [h('span', { class: 'hint' }, 'Leer – oben steht dann kein Menü.')]));
            // offenes Untermenü liegt über der Fläche darunter → Platz freihalten
            const d = pvBar.querySelector('.pb-ne-pv-grp.is-sel .pb-ne-drop');
            pvBar.style.paddingBottom = d ? (d.offsetHeight + 6) + 'px' : '';
        }

        function renderTree() {
            const rows = [];
            items.forEach((it, i) => {
                const probs = problems(it, i);
                const badge = probs.length ? h('span', { class: 'pb-ne-badge is-' + probs[0][0] }, probs[0][2])
                    : it.type === 'none' ? h('span', { class: 'pb-ne-badge' }, 'Kein Link') : it.type === 'url' ? h('span', { class: 'pb-ne-badge' }, it.blank ? 'Link ↗' : 'Link') : null;
                rows.push(h('div', { class: 'pb-ne-row' + (it.sub ? ' is-sub' : '') + (it.type === 'none' ? ' is-group' : '') + (i === sel ? ' is-sel' : ''),
                    'data-i': i, tabindex: '0', role: 'option', 'aria-selected': i === sel ? 'true' : 'false',
                    onclick: () => { select(i); if (matchMedia('(max-width: 800px)').matches) insp.scrollIntoView({ behavior: 'smooth', block: 'start' }); },   // schmal: Einstellungen stehen unter der Liste
                    onkeydown: (e) => {
                        if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(i, e.key === 'ArrowUp' ? -1 : 1); focusSel(); }
                        else if (e.key === 'ArrowUp' && i > 0) { e.preventDefault(); select(i - 1); focusSel(); }
                        else if (e.key === 'ArrowDown' && i < items.length - 1) { e.preventDefault(); select(i + 1); focusSel(); }
                    } },
                    h('span', { class: 'pb-ne-grip', title: 'Ziehen zum Verschieben (weiter rechts loslassen = Unterpunkt)', onpointerdown: (e) => dragStart(e, i) }, icon('drag')),
                    icon(it.icon || 'doc', 'pb-ne-tile'),
                    h('span', { class: 'pb-ne-txt' }, h('span', { class: 'pb-ne-name' }, nameOf(it)), h('span', { class: 'pb-ne-meta' }, metaOf(it))),
                    badge));
                // unter der gewählten Gruppe: „+ Unterpunkt“
                const top = it.sub ? parentIdx(i) : i;
                if (top >= 0 && i === top + blockLen(top) - 1 && sel >= top && sel <= i && blockLen(top) - 1 < data.subMax)
                    rows.push(h('button', { type: 'button', class: 'pb-ne-addsub', onclick: () => addItem('page', top) }, icon('plus'), 'Unterpunkt zu „' + nameOf(items[top]) + '“'));
            });
            const add = h('div', { class: 'pb-ne-addmenu' });
            const addBtn = btn('Eintrag hinzufügen', 'plus', () => toggleAdd(add), 'btn-ghost pb-sm');
            addBtn.disabled = tops() >= data.max;
            add.append(addBtn);
            const addThis = focusSlug && pageBy[focusSlug] && !items.some((i) => i.type === 'page' && i.slug === focusSlug) && tops() < data.max
                ? btn('Diese Seite hinzufügen', 'plus', () => { items.push({ type: 'page', slug: focusSlug, label: '', icon: 'doc', sub: false }); sel = items.length - 1; changed(); }, 'btn-primary pb-sm') : null;
            tree.replaceChildren(
                h('div', { class: 'pb-ne-tree-head' }, h('span', null, 'Einträge'), h('span', { title: 'Haupteinträge (je bis zu ' + data.subMax + ' Unterpunkte)' }, tops() + ' / ' + data.max)),
                ...(rows.length ? rows : [h('div', { class: 'pb-ne-empty' }, 'Noch keine Einträge – „Eintrag hinzufügen“.')]),
                h('div', { class: 'pb-ne-tree-foot' }, addThis, add, h('span', { class: 'hint' }, 'Ziehen am Griff ⋮⋮ – weiter rechts = Unterpunkt')));
        }
        function toggleAdd(wrap) {
            const old = wrap.querySelector('.pb-ne-pop'); if (old) { old.remove(); return; }
            const pick = (t) => { pop.remove(); addItem(t, -1); };
            const pop = h('div', { class: 'pb-ne-pop', role: 'menu' },
                h('button', { type: 'button', role: 'menuitem', onclick: () => pick('page') }, icon('doc'), h('span', null, 'Seite', h('small', null, 'Eine Seite aus dem Pagebuilder'))),
                h('button', { type: 'button', role: 'menuitem', onclick: () => pick('url') }, icon('link'), h('span', null, 'Eigener Link', h('small', null, 'Adresse, Anker oder externe Website'))),
                h('button', { type: 'button', role: 'menuitem', onclick: () => pick('none') }, icon('folder'), h('span', null, 'Ohne Link', h('small', null, 'Nur Überschrift – öffnet seine Unterpunkte'))));
            wrap.append(pop);
            const off = (e) => { if (!wrap.contains(e.target)) { pop.remove(); document.removeEventListener('pointerdown', off, true); } };
            setTimeout(() => document.addEventListener('pointerdown', off, true), 0);
        }
        function addItem(type, parent) {
            const it = type === 'page' ? { type, slug: firstFree(), label: '', icon: 'doc' } : type === 'url' ? { type, url: '', label: '', icon: 'link', blank: false } : { type, label: '', icon: 'folder' };
            if (parent >= 0) { it.sub = true; const at = parent + blockLen(parent); items.splice(at, 0, it); sel = at; }
            else { it.sub = false; items.push(it); sel = items.length - 1; }
            changed();
            const f = insp.querySelector(type === 'page' ? 'select' : 'input.input'); if (f) f.focus();
        }
        // Position direkt wählen: Haupteintrag oder Unterpunkt eines bestimmten Eintrags (ans Ende von dessen Gruppe)
        function setParent(i, pRef) {
            const it = items[i];
            if (pRef == null) {
                if (!it.sub) return;
                if (tops() >= data.max) { toast('Höchstens ' + data.max + ' Haupteinträge.', 'err'); render(); return; }
                const old = parentIdx(i), end = old + blockLen(old);
                items.splice(i, 1); it.sub = false; items.splice(end - 1, 0, it); sel = end - 1;
            } else {
                if (!it.sub && blockLen(i) > 1) { toast('Hat selbst Unterpunkte – erst diese verschieben.', 'err'); render(); return; }
                const pi0 = items.indexOf(pRef);
                if (blockLen(pi0) - 1 >= data.subMax) { toast('Höchstens ' + data.subMax + ' Unterpunkte je Eintrag.', 'err'); render(); return; }
                items.splice(i, 1);
                const pi = items.indexOf(pRef), at = pi + blockLen(pi);
                it.sub = true; items.splice(at, 0, it); sel = at;
            }
            changed();
        }
        function move(i, dir) {
            if (items[i].sub) {                         // Unterpunkt: innerhalb seiner Gruppe (Gruppe wechseln: „Position“ oder Ziehen)
                const top = parentIdx(i), j = i + dir;
                if (j <= top || j >= top + blockLen(top)) return;
                items.splice(j, 0, items.splice(i, 1)[0]); sel = j;
            } else {                                    // Haupteintrag: mitsamt seinen Unterpunkten
                const n = blockLen(i), blk = items.slice(i, i + n);
                if (dir < 0) { const p = parentIdx(i); if (p < 0) return; items.splice(i, n); items.splice(p, 0, ...blk); sel = p; }
                else { const nx = i + n; if (nx >= items.length) return; const m2 = blockLen(nx); items.splice(i, n); items.splice(i + m2, 0, ...blk); sel = i + m2; }
            }
            changed();
        }
        async function remove(i) {
            const it = items[i], kids = it.sub ? 0 : blockLen(i) - 1;
            if (kids) {
                const keep = h('input', { type: 'checkbox', checked: true });
                const extra = h('label', { class: 'pb-del-media' }, keep, h('span', null, h('b', null, 'Unterpunkte behalten'), h('small', null, 'Sie werden zu Haupteinträgen. Ohne Haken werden sie mit entfernt.')));
                if (!(await confirmBox('„' + nameOf(it) + '“ mit ' + kids + ' Unterpunkt' + (kids === 1 ? '' : 'en') + ' aus dem Menü entfernen?', 'Entfernen', true, extra))) return;
                if (keep.checked) {
                    if (tops() - 1 + kids > data.max) { toast('Dann wären es mehr als ' + data.max + ' Haupteinträge.', 'err'); return; }
                    items.splice(i, 1); for (let k = i; k < i + kids; k++) items[k].sub = false;
                } else items.splice(i, kids + 1);
            } else items.splice(i, 1);
            if (items[0]) items[0].sub = false;
            sel = Math.min(i, items.length - 1);
            changed();
        }

        function renderInsp() {
            if (sel < 0 || !items[sel]) { insp.replaceChildren(h('div', { class: 'pb-ne-empty' }, items.length ? 'Links einen Eintrag wählen.' : 'Noch keine Einträge.')); return; }
            const it = items[sel], i = sel, p = it.sub ? parentIdx(i) : -1, kids = it.sub ? 0 : blockLen(i) - 1;
            const seg = (opts, cur, fn) => h('div', { class: 'pb-ne-seg', role: 'radiogroup', 'aria-label': 'Art des Eintrags' }, opts.map(([v, l, ico, dis, title]) =>
                h('button', { type: 'button', role: 'radio', 'aria-checked': v === cur ? 'true' : 'false', class: v === cur ? 'is-on' : '', disabled: !!dis, title: title || null, onclick: () => fn(v) }, icon(ico), l)));
            const type = seg([['page', 'Seite', 'doc'], ['url', 'Link', 'link'], ['none', 'Kein Link', 'folder', it.sub, it.sub ? 'Unterpunkte brauchen ein Ziel' : null]], it.type, (v) => {
                if (v === it.type) return;
                it.type = v;
                if (v === 'page' && !it.slug) it.slug = firstFree();
                if (v === 'url' && it.url == null) { it.url = ''; it.blank = false; }
                changed();
            });
            const liveName = () => { head.querySelector('.pb-ne-h').textContent = nameOf(it); renderTree(); renderPreview(); dirty = true; };
            let target;
            if (it.type === 'page') {
                target = h('div', { class: 'pb-ne-field' }, h('label', null, 'Seite'),
                    h('select', { class: 'select', onchange: (e) => { it.slug = e.target.value; changed(); } },
                        pages.map((pg) => h('option', { value: pg.slug, selected: pg.slug === it.slug }, pg.title + '  (/' + pg.route + ')' + (pg.status === 'published' ? '' : ' – Entwurf')))));
            } else if (it.type === 'url') {
                target = h('div', { class: 'pb-ne-field' }, h('label', null, 'Ziel'),
                    h('input', { class: 'input mono', type: 'text', maxlength: '300', value: it.url || '', placeholder: 'https://… oder z. B. kontakt#formular', oninput: (e) => { it.url = e.target.value.trim(); liveName(); } }),
                    h('label', { class: 'pb-switch pb-sm-switch' }, h('input', { type: 'checkbox', checked: !!it.blank, onchange: (e) => { it.blank = e.target.checked; renderTree(); dirty = true; } }), h('span', { class: 'pb-switch-ui' }), h('span', null, 'In neuem Tab öffnen')));
            } else {
                target = h('p', { class: 'hint pb-ne-p' }, 'Dieser Eintrag führt auf keine Seite – ein Klick klappt nur seine Unterpunkte auf.');
            }
            const label = h('input', { class: 'input', type: 'text', maxlength: '30', value: it.label || '',
                placeholder: it.type === 'page' && pageBy[it.slug] ? pageBy[it.slug].title + ' (Titel der Seite)' : 'Name im Menü',
                oninput: (e) => { it.label = e.target.value; liveName(); } });
            const iconSel = iconPick(it.icon || 'doc', (k) => { it.icon = k; changed(); });
            const parents = items.filter((x, j) => !x.sub && j !== i);
            const posSel = h('select', { class: 'select', disabled: kids > 0, onchange: (e) => setParent(i, e.target.value === '' ? null : parents[+e.target.value]) },
                h('option', { value: '', selected: !it.sub }, 'Haupteintrag (oben in der Leiste)'),
                parents.map((x, k) => h('option', { value: String(k), selected: it.sub && x === items[p], disabled: x.type === undefined }, '↳ Unterpunkt von „' + nameOf(x) + '“')));
            const head = h('div', { class: 'pb-ne-insp-head' }, icon(it.icon || 'doc', 'pb-ne-tile'),
                h('div', null, h('div', { class: 'pb-ne-h' }, nameOf(it)),
                    h('small', null, it.sub ? 'Unterpunkt von „' + nameOf(items[p]) + '“' : kids ? 'Haupteintrag · ' + kids + ' Unterpunkt' + (kids === 1 ? '' : 'e') : 'Haupteintrag')));
            const notes = problems(it, i).map(([lvl, msg]) => h('div', { class: 'pb-ne-note is-' + lvl }, icon(lvl === 'err' ? 'press' : 'info'), h('span', null, msg)));
            const canUp = it.sub ? i - 1 > parentIdx(i) : parentIdx(i) >= 0;
            const canDown = it.sub ? i + 1 < parentIdx(i) + blockLen(parentIdx(i)) : i + blockLen(i) < items.length;
            const up = btn('Nach oben', 'up', () => move(i, -1), 'btn-ghost pb-sm'); up.disabled = !canUp;
            const down = btn('Nach unten', 'down', () => move(i, 1), 'btn-ghost pb-sm'); down.disabled = !canDown;
            insp.replaceChildren(head, ...notes,
                h('div', { class: 'pb-ne-field' }, h('span', { class: 'pb-ne-flabel' }, 'Art'), type),
                target,
                h('div', { class: 'pb-ne-two' },
                    h('div', { class: 'pb-ne-field' }, h('label', null, 'Symbol'), iconSel),
                    h('div', { class: 'pb-ne-field' }, h('label', null, 'Name im Menü'), label)),
                h('div', { class: 'pb-ne-field' }, h('label', null, 'Position'), posSel,
                    kids ? h('p', { class: 'hint pb-ne-p' }, 'Hat selbst Unterpunkte – kann deshalb kein Unterpunkt werden.') : null),
                h('div', { class: 'pb-ne-insp-foot' }, up, down, btn('Entfernen', 'trash', () => remove(i), 'btn-ghost pb-sm pb-ne-del')));
        }
        function render() { renderPreview(); renderTree(); renderInsp(); }

        /* Ziehen am Griff: Zeile verschieben; ≥ 36 px weiter rechts loslassen (oder mitten in eine Gruppe) = Unterpunkt */
        function dragStart(e, i) {
            if (e.button !== 0) return;
            e.preventDefault(); e.stopPropagation();
            const it = items[i], n = it.sub ? 1 : blockLen(i);   // Haupteintrag zieht seine Unterpunkte mit
            const rowEls = [...tree.querySelectorAll('.pb-ne-row')];
            rowEls.slice(i, i + n).forEach((r) => r.classList.add('is-ghost'));
            const line = h('div', { class: 'pb-ne-line' }); tree.append(line);
            const startX = e.clientX; let target = null;
            const canSub = n === 1 && it.type !== 'none';
            const calc = (ev) => {
                const tr = tree.getBoundingClientRect();
                const others = rowEls.filter((r, k) => k < i || k >= i + n);
                let before = others.length;
                for (let k = 0; k < others.length; k++) { const r = others[k].getBoundingClientRect(); if (ev.clientY < r.top + r.height / 2) { before = k; break; } }
                const prevEl = others[before - 1], nextEl = others[before];
                let sub = canSub && before > 0 && (ev.clientX - startX > 36 || (prevEl.classList.contains('is-sub') && ev.clientX - startX > -24) || (nextEl && nextEl.classList.contains('is-sub')));
                const ref = nextEl ? nextEl.getBoundingClientRect() : prevEl ? prevEl.getBoundingClientRect() : tr;
                const y = nextEl ? ref.top - 3 : ref.bottom + 1;
                Object.assign(line.style, { top: (y - tr.top + tree.scrollTop) + 'px', left: (sub ? 46 : 10) + 'px', right: '10px' });
                target = { before, sub, others };
            };
            const mv = (ev) => calc(ev);
            const up = () => {
                document.removeEventListener('pointermove', mv); document.removeEventListener('pointerup', up); document.removeEventListener('pointercancel', up); line.remove();
                if (!target) { render(); return; }
                const idx = target.others.map((r) => +r.dataset.i);
                const blk = items.splice(i, n);
                let at = target.before < idx.length ? idx[target.before] : items.length + n;
                if (at > i) at -= n;
                blk[0].sub = target.sub;
                items.splice(at, 0, ...blk);
                if (items[0]) items[0].sub = false;
                // Gruppe würde zu groß → wieder Haupteintrag
                if (blk[0].sub) { const pp = parentIdx(at); if (blockLen(pp) - 1 > data.subMax) { blk[0].sub = false; toast('Höchstens ' + data.subMax + ' Unterpunkte je Eintrag.', 'err'); } }
                sel = at;
                changed();
            };
            document.addEventListener('pointermove', mv); document.addEventListener('pointerup', up); document.addEventListener('pointercancel', up);
            calc(e);
        }

        const save = async () => {
            const bad = items.findIndex((it, i) => problems(it, i).some((pr) => pr[0] === 'err' && pr[2] !== 'leer' && pr[2] !== 'fehlt'));
            if (bad >= 0) { select(bad); toast('Bitte zuerst den markierten Eintrag vervollständigen.', 'err'); return; }
            items.forEach((i) => { if (i.type === 'none') i.sub = false; });
            try {
                const r = await api('nav_save', { body: { items } });
                dirty = false; m.close();
                toast('Navigation gespeichert – gilt sofort auf der Website');
                S.navSlugs = new Set(r.items.filter((i) => i.type === 'page').map((i) => i.slug));
                if (S.view === 'list') renderList();
                if (S.view === 'edit' && typeof refreshPreview === 'function') refreshPreview();
            } catch (e) { toast(e.message, 'err'); }
        };
        const m = modal('Navigation (obere Leiste)', h('div', { class: 'pb-ne' },
            data.custom ? null : h('p', { class: 'hint pb-ne-p' }, 'Bisher kam das Menü aus „Im Hauptmenü anzeigen“ der Seiten – mit dem ersten Speichern gilt diese Liste.'),
            h('div', { class: 'pb-ne-pv' }, h('span', { class: 'pb-ne-flabel' }, 'Vorschau – anklicken zum Bearbeiten'), pvBar),
            h('div', { class: 'pb-ne-main' }, tree, insp)
        ), [btn('Abbrechen', null, async () => { if (!dirty || await confirmBox('Änderungen an der Navigation verwerfen?', 'Verwerfen', true)) m.close(); }), btn('Speichern', 'save', save, 'btn-primary')], { cls: 'pb-modal-wide pb-ne-modal' });
        render();
        setTimeout(() => { renderPreview(); focusSel(); }, 40);   // Platz fürs offene Untermenü erst nach dem Einblenden messbar
    }

    /* Seitenliste (Pagebuilder-Startseite und Verwaltung → Seiten): kompakte Liste mit Suche und Status-Filter.
       Zeile anklicken = bearbeiten; Status, Menü/Fußzeile, Bausteine und letzte Änderung auf einen Blick. */
    let listFilter = 'all', listQuery = '';
    // Einheitliche Listen: Sortierung (Spaltenkopf anklicken, nochmal = umgekehrt) und Mehrfachauswahl mit Sammelaktionen
    let listSort = { k: 'updated', dir: -1 };
    const listSel = new Set();
    /* Gemeinsame Werkzeugleiste aller Listen (Seiten, Inhalte): Suche + Filter-Chips mit Zählern.
       chips: [[Schlüssel, Name, Anzahl]] · cur: aktiver Chip · onChip(k) · onSearch(text) */
    function listTools(o) {
        const chip = ([k, l, n]) => n === 0 && k !== 'all' && k !== o.cur ? null : h('button', { type: 'button', class: o.cur === k ? 'is-active' : '', onclick: (e) => {
            e.currentTarget.parentNode.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b === e.currentTarget)); o.onChip(k);
        } }, l, n != null ? h('span', { class: 'pb-fcount' }, String(n)) : null);
        return h('div', { class: 'pb-tools' },
            h('input', { class: 'input pb-psearch', type: 'search', placeholder: o.placeholder || 'Durchsuchen …', value: o.query || '', 'aria-label': o.placeholder || 'Durchsuchen', oninput: (e) => o.onSearch(e.target.value) }),
            o.chips && o.chips.length ? h('div', { class: 'pb-filter', role: 'group', 'aria-label': 'Filter' }, o.chips.map(chip)) : null,
            o.extra || null);
    }
    async function bulkPages(kind) {
        const slugs = [...listSel];
        if (!slugs.length) return;
        const what = kind === 'delete' ? 'löschen' : kind === 'published' ? 'online stellen' : 'auf Entwurf stellen';
        // Löschen: Bilder, die nur auf diesen Seiten stecken, auf Wunsch mitlöschen (Bilder, die mehrere dieser Seiten teilen, bleiben)
        const cb = h('input', { type: 'checkbox', checked: true });
        const extra = kind === 'delete' ? h('label', { class: 'pb-del-media' }, cb, h('span', null, h('b', null, 'Bilder mitlöschen'),
            h('small', null, 'Nur Bilder, die nirgends sonst verwendet werden. Endgültig – auch beim Wiederherstellen fehlen sie dann.'))) : null;
        if (!(await confirmBox(slugs.length + ' Seite' + (slugs.length === 1 ? '' : 'n') + ' ' + what + '?' + (kind === 'delete' ? ' Gelöschte Seiten bleiben in der Datenbank und können wiederhergestellt werden.' : ''), kind === 'delete' ? 'Löschen' : 'Übernehmen', kind === 'delete', extra))) return;
        let ok = 0, gone = 0;
        for (const slug of slugs) {
            try {
                if (kind === 'delete') gone += (await api('delete', { body: { slug, media: cb.checked } })).mediaDeleted || 0;
                else {
                    const pg = (await api('load', { query: '&slug=' + encodeURIComponent(slug) })).page;
                    if (pg.status === kind) { ok++; continue; }
                    pg.status = kind;
                    await api('save', { body: { page: pg, original: slug, note: kind === 'published' ? 'Veröffentlicht' : 'Gespeichert' } });
                }
                ok++;
            } catch (e) { toast(slug + ': ' + e.message, 'err'); }
        }
        listSel.clear();
        toast(ok + ' Seite' + (ok === 1 ? '' : 'n') + ' ' + (kind === 'delete' ? 'gelöscht' : kind === 'published' ? 'online' : 'als Entwurf') + (gone ? ' · ' + gone + (gone === 1 ? ' Bild' : ' Bilder') + ' entfernt' : ''));
        showList();
    }
    function renderList() {
        S.navCounts = Object.assign({}, S.navCounts || {}, { pages: S.pages.length });
        const st = (p) => (p.status !== 'published' ? 'draft' : scheduled(p) ? 'plan' : 'ok');
        const counts = { all: S.pages.length, ok: 0, plan: 0, draft: 0, blog: 0 };
        S.pages.forEach((p) => { counts[st(p)]++; if (p.slug.startsWith('blog/')) counts.blog++; });
        const ago = (iso) => {
            const t = new Date(iso).getTime(); if (isNaN(t)) return '';
            const d = (Date.now() - t) / 1000;
            return d < 60 ? 'gerade eben' : d < 3600 ? 'vor ' + Math.max(1, Math.floor(d / 60)) + ' Min.' : d < 86400 ? 'vor ' + Math.floor(d / 3600) + ' Std.'
                : d < 172800 ? 'gestern' : d < 604800 ? 'vor ' + Math.floor(d / 86400) + ' Tagen' : new Date(t).toLocaleDateString('de-DE');
        };
        const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const rows = h('div', { class: 'pb-plist', role: 'list' });
        const emptyHit = h('p', { class: 'pb-cmd-empty', hidden: true }, 'Keine Seite gefunden.');
        // Spaltenköpfe (sortierbar) + Auswahl aller sichtbaren Seiten; Sammelleiste erscheint bei Auswahl
        [...listSel].forEach((s) => { if (!S.pages.some((p) => p.slug === s)) listSel.delete(s); });
        const SORTS = { title: (p) => norm(p.title), blocks: (p) => p.blockCount, updated: (p) => new Date(p.updated).getTime() || 0, status: (p) => ({ ok: 0, plan: 1, draft: 2 })[st(p)] };
        const head = h('div', { class: 'pb-phead' });
        const bulk = h('div', { class: 'pb-bulk', hidden: true });
        let shownNow = [];
        const paintBulk = () => {
            const n = listSel.size;
            bulk.hidden = !n;
            bulk.replaceChildren(h('b', null, n + ' ausgewählt'),
                can('pages.publish') ? btn('Online stellen', 'globe', () => bulkPages('published'), 'btn-ghost pb-sm') : null,
                can('pages.publish') ? btn('Als Entwurf', 'doc', () => bulkPages('draft'), 'btn-ghost pb-sm') : null,
                can('pages.delete') ? btn('Löschen', 'trash', () => bulkPages('delete'), 'btn-ghost pb-sm is-danger') : null,
                h('span', { style: 'flex:1' }), btn('Auswahl aufheben', 'close', () => { listSel.clear(); fill(); }, 'btn-ghost pb-sm'));
            const all = head.querySelector('input'); if (all) { all.checked = shownNow.length > 0 && shownNow.every((p) => listSel.has(p.slug)); all.indeterminate = !all.checked && shownNow.some((p) => listSel.has(p.slug)); }
        };
        const sortBtn = (k, l, cls) => h('button', { type: 'button', class: 'pb-phead-s ' + (cls || '') + (listSort.k === k ? ' is-on' : ''), title: 'Sortieren nach ' + l,
            onclick: () => { listSort = { k, dir: listSort.k === k ? -listSort.dir : (k === 'title' ? 1 : -1) }; fill(); } }, l, listSort.k === k ? h('i', null, listSort.dir > 0 ? '↑' : '↓') : null);
        const fill = () => {
            const q = norm(listQuery.trim());
            const shown = S.pages.filter((p) => (listFilter === 'all' || (listFilter === 'blog' ? p.slug.startsWith('blog/') : st(p) === listFilter))
                && (!q || norm(p.title + ' ' + p.slug).includes(q)));
            const key = SORTS[listSort.k] || SORTS.updated;
            shown.sort((a, b) => (key(a) > key(b) ? 1 : key(a) < key(b) ? -1 : 0) * listSort.dir);
            shownNow = shown;
            head.replaceChildren(
                h('input', { type: 'checkbox', class: 'pb-psel', title: 'Alle sichtbaren auswählen', 'aria-label': 'Alle sichtbaren auswählen',
                    onchange: (e) => { shown.forEach((p) => { if (e.target.checked) listSel.add(p.slug); else listSel.delete(p.slug); }); fill(); } }),
                sortBtn('title', 'Titel', 'is-grow'), sortBtn('blocks', 'Bausteine', 'pb-hide-xs'), sortBtn('updated', 'Geändert', 'pb-hide-xs'), sortBtn('status', 'Status'), h('span', { class: 'pb-phead-pad' }));
            rows.replaceChildren(...shown.map((p) => {
                const s = st(p), url = PB.site + pageRoute(p.slug);
                return h('div', { class: 'pb-prow' + (listSel.has(p.slug) ? ' is-sel' : ''), role: 'listitem', tabindex: '0', onclick: (e) => { if (!e.target.closest('.pb-ibtn, a, .pb-psel')) openPage(p.slug); },
                    onkeydown: (e) => { if (e.key === 'Enter' && e.target === e.currentTarget) openPage(p.slug); } },
                    h('input', { type: 'checkbox', class: 'pb-psel', checked: listSel.has(p.slug), 'aria-label': 'Auswählen: ' + p.title,
                        onchange: (e) => { if (e.target.checked) listSel.add(p.slug); else listSel.delete(p.slug); e.target.closest('.pb-prow').classList.toggle('is-sel', e.target.checked); paintBulk(); } }),
                    h('span', { class: 'pb-row-ico' }, icon(p.slug === 'startseite' ? 'home' : p.slug.startsWith('blog/') ? 'blog' : 'doc')),
                    h('span', { class: 'pb-row-txt' },
                        h('b', null, p.title),
                        h('small', null, h('a', { class: 'pb-slug mono', href: url, target: '_blank', rel: 'noopener', title: 'Auf der Website ansehen' }, '/' + pageRoute(p.slug)),
                            (S.navSlugs ? S.navSlugs.has(p.slug) : p.menu) ? h('span', { class: 'pb-tagmini' }, 'Menü') : null,
                            p.footer ? h('span', { class: 'pb-tagmini' }, 'Fußzeile') : null,
                            p.passHash ? h('span', { class: 'pb-tagmini' }, 'Passwort') : null)),
                    h('span', { class: 'pb-prow-meta pb-hide-xs' }, p.blockCount + ' Bausteine'),
                    h('span', { class: 'pb-prow-meta pb-hide-xs', title: fmtDate(p.updated) }, ago(p.updated)),
                    h('span', { class: 'pb-pill is-' + s, title: s === 'plan' ? 'Erscheint am ' + fmtDate(p.publishAt.replace(' ', 'T')) : null }, s === 'ok' ? 'Online' : s === 'plan' ? 'Geplant' : 'Entwurf'),
                    h('span', { class: 'pb-prow-actions' },
                        iconBtn('eye', 'Ansehen', () => window.open(url, '_blank', 'noopener')),
                        can('pages.delete') ? iconBtn('trash', 'Löschen', () => deletePage(p), 'is-danger') : null));
            }));
            emptyHit.hidden = shown.length > 0 || !S.pages.length;
            paintBulk();
        };
        const tools = listTools({ placeholder: 'Seiten durchsuchen …', query: listQuery, cur: listFilter,
            chips: [['all', 'Alle', counts.all], ['ok', 'Online', counts.ok], ['plan', 'Geplant', counts.plan], ['draft', 'Entwurf', counts.draft], ['blog', 'Blog', counts.blog]],
            onChip: (k) => { listFilter = k; fill(); }, onSearch: (v) => { listQuery = v; fill(); } });
        const empty = !S.pages.length;
        app.replaceChildren(
            topbar(),
            h('main', { class: 'pb-list pb-view' },
                viewHead(IS_PB ? 'Pagebuilder' : 'Website', 'Seiten', [
                    IS_PB ? null : h('a', { class: 'btn btn-ghost pb-sm', href: PB.pagebuilder }, icon('layers'), h('span', null, 'Pagebuilder öffnen')),
                    can('pages.nav') ? btn('Navigation', 'menu', () => navEditor(), 'btn-ghost pb-sm', 'Obere Navigationsleiste der Website einstellen') : null,
                    can('pages.create') ? btn('Neue Seite', 'plus', newPageDialog, 'btn-primary pb-sm') : null],
                    'Eigene Seiten aus fertigen Bausteinen – im Design der Website. Klick auf eine Seite öffnet sie zum Bearbeiten.'),
                empty
                    ? h('section', { class: 'pb-card pb-empty-state' },
                        h('div', { class: 'pb-steps' },
                            step('1', 'plus', 'Seite anlegen', 'Titel eingeben und eine Vorlage wählen.'),
                            step('2', 'layers', 'Bausteine füllen', 'Texte und Bilder eintragen, Reihenfolge per Ziehen ändern.'),
                            step('3', 'globe', 'Veröffentlichen', 'Auf „Online“ stellen und speichern – fertig.')),
                        can('pages.create') ? btn('Erste Seite erstellen', 'plus', newPageDialog, 'btn-primary') : null)
                    : h('section', { class: 'pb-card pb-card-flush' }, tools, head, rows, emptyHit, bulk)));
        fill();
    }

    const step = (n, ico, title, text) => h('div', { class: 'pb-step' }, h('span', { class: 'pb-step-n' }, n), icon(ico, 'gear-icon'), h('b', null, title), h('span', { class: 'muted' }, text));

    function newPageDialog() {
        let tpl = 'landing', slugTouched = false;
        const title = h('input', { class: 'input', type: 'text', placeholder: 'z. B. Hochzeitsfotografie', maxlength: '120' });
        const slug = h('input', { class: 'input mono', type: 'text', placeholder: 'adresse-der-seite', maxlength: '60' });
        const err = h('span', { class: 'field-error' });
        const suggest = debounce(async () => {
            if (slugTouched || !title.value.trim()) return;
            try { slug.value = (await api('slug', { body: { title: title.value } })).slug; } catch (e) { /* egal */ }
        }, 300);
        title.addEventListener('input', suggest);
        slug.addEventListener('input', () => { slugTouched = true; });
        const pick = (k) => (e) => { tpl = k; box.querySelectorAll('.pb-tile').forEach((x) => x.classList.toggle('is-active', x === e.currentTarget)); };
        const tiles = h('div', { class: 'pb-tiles pb-tiles-2' }, Object.entries(TEMPLATES).map(([k, t]) =>
            h('button', { type: 'button', class: 'pb-tile' + (k === tpl ? ' is-active' : ''), onclick: pick(k) }, icon(t.icon, 'gear-icon'), h('b', null, t.label), h('span', null, t.desc))));
        const own = h('div', { class: 'pb-tiles pb-tiles-2 pb-own-tpl' });
        const ownWrap = h('div', { class: 'field', hidden: true }, h('span', { class: 'label' }, 'Eigene Vorlagen'), own);
        const box = h('div', null, tiles, ownWrap);
        const renderOwn = () => {
            ownWrap.hidden = !OWN_TEMPLATES.length;
            own.replaceChildren(...OWN_TEMPLATES.map((t) => h('div', { class: 'pb-tile-wrap' },
                h('button', { type: 'button', class: 'pb-tile' + ('own:' + t.id === tpl ? ' is-active' : ''), onclick: pick('own:' + t.id) },
                    icon('duplicate', 'gear-icon'), h('b', null, t.label), h('span', null, (t.desc || 'Eigene Vorlage') + ' · ' + t.blocks.length + ' Bausteine')),
                !can('pages.templates') ? null : iconBtn('trash', 'Vorlage löschen', async () => {
                    if (!(await confirmBox('Vorlage „' + t.label + '“ löschen? Seiten, die damit erstellt wurden, bleiben erhalten.', 'Löschen', true))) return;
                    try { OWN_TEMPLATES = (await api('template_delete', { body: { id: t.id } })).templates; if (tpl === 'own:' + t.id) tpl = 'landing'; renderOwn(); toast('Vorlage gelöscht'); } catch (e) { toast(e.message, 'err'); }
                }, 'is-danger pb-tile-del'))));
        };
        api('templates').then((r) => { OWN_TEMPLATES = r.templates || []; renderOwn(); }).catch(() => {});
        const create = async () => {
            const t = title.value.trim();
            if (!t) { title.focus(); title.closest('.field').classList.add('has-error'); err.textContent = 'Bitte gib einen Titel ein.'; return; }
            const ownT = tpl.startsWith('own:') ? OWN_TEMPLATES.find((x) => 'own:' + x.id === tpl) : null;
            const T = ownT ? { head: ownT.page.showHead, blocks: () => clone(ownT.blocks).map((b) => Object.assign(b, { id: uid() })) } : TEMPLATES[tpl];
            const page = Object.assign({ title: t, slug: slug.value.trim(), description: '', status: 'draft', menu: false, menuLabel: '', menuIcon: 'doc',
                showHead: !!T.head, headTitle: '', headText: '' }, ownT ? clone(ownT.page) : {}, { blocks: T.blocks(t) });
            try {
                const r = await api('save', { body: { page, original: '' } });
                m.close();
                toast('Seite angelegt');
                openPage(r.page.slug, r.page);
            } catch (e) { toast(e.message, 'err'); if (e.field === 'slug') slug.focus(); }
        };
        title.addEventListener('keydown', (e) => { if (e.key === 'Enter') create(); });
        const m = modal('Neue Seite', h('div', { class: 'pb-form' },
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Titel der Seite'), title, err),
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Adresse'), h('div', { class: 'pb-prefix' }, h('span', null, decodeURI(PB.site)), slug),
                h('span', { class: 'hint' }, 'Wird automatisch aus dem Titel erzeugt. Nur Kleinbuchstaben, Zahlen und Bindestriche.')),
            h('div', { class: 'field' }, h('span', { class: 'label' }, 'Vorlage'), box)
        ), [btn('Abbrechen', null, () => m.close()), btn('Seite erstellen', 'plus', create, 'btn-primary')], { cls: 'pb-modal-wide' });
    }

    async function deletePage(p) {
        const legal = { impressum: 'Achtung: Ein Impressum ist für geschäftliche Websites in Deutschland Pflicht (§ 5 DDG). ', datenschutz: 'Achtung: Eine Datenschutzerklärung ist Pflicht (DSGVO). ', home: 'Achtung: Ohne diese Seite hat die Website keine Startseite mehr. ' }[p.system] || '';
        // Bilder, die nur diese Seite verwendet → Häkchen „mitlöschen“ (Standard an; sonst bleiben sie als „nur im Papierkorb“ in der Mediathek)
        let only = [];
        try { only = (await api('page_media', { query: '&slug=' + encodeURIComponent(p.slug) })).files || []; } catch (e) { /* dann ohne Angebot */ }
        const cb = h('input', { type: 'checkbox', checked: true });
        const extra = only.length ? h('label', { class: 'pb-del-media' }, cb, h('span', null, h('b', null, only.length + (only.length === 1 ? ' Bild' : ' Bilder') + ' mitlöschen'),
            h('small', null, 'Werden nur auf dieser Seite verwendet (' + only.slice(0, 3).map((x) => x.replace(/^uploads\//, '')).join(', ') + (only.length > 3 ? ' …' : '') + '). Endgültig – auch beim Wiederherstellen der Seite fehlen sie dann.'))) : null;
        if (!(await confirmBox(legal + 'Die Seite „' + p.title + '“ (/' + pageRoute(p.slug) + ') wird von der Website entfernt. Eine Sicherung bleibt in der Datenbank erhalten.', 'Seite löschen', true, extra))) return;
        try {
            const r = await api('delete', { body: { slug: p.slug, media: !!(only.length && cb.checked) } });
            toast('Seite gelöscht' + (r.mediaDeleted ? ' · ' + r.mediaDeleted + (r.mediaDeleted === 1 ? ' Bild' : ' Bilder') + ' entfernt' : ''));
            S.dirty = false; showList();
        } catch (e) { toast(e.message, 'err'); }
    }

    /* ================================================================== EDITOR */
    async function openPage(slug, preloaded) {
        // Bearbeitet wird immer im Pagebuilder (eigene Datei unterhalb der Verwaltung)
        if (!IS_PB) { S.dirty = false; location.href = PB.pagebuilder + '?seite=' + encodeURIComponent(slug); return; }
        let page = preloaded;
        if (!page) {
            try { page = (await api('load', { query: '&slug=' + encodeURIComponent(slug) })).page; } catch (e) { toast(e.message, 'err'); return; }
        }
        // alle Bausteine starten eingeklappt (Klick auf einen Baustein bzw. in die Vorschau klappt ihn auf)
        Object.assign(S, { view: 'edit', page, original: page.slug, dirty: false, tab: 'blocks', selected: -1, hist: [], hi: -1, savedHi: 0, saveNote: '', open: new Set(), openItems: new Set(), pset: '', bgTab: 'motif' });
        pushHistory();
        history.replaceState(null, '', '?seite=' + encodeURIComponent(page.slug));
        renderEditor();
    }

    let side, stage, frames, front = 0, topEls = {};

    function renderEditor() {
        side = h('aside', { class: 'pb-side panel' });
        frames = [h('iframe', { class: 'pb-frame is-front', title: 'Vorschau' }), h('iframe', { class: 'pb-frame', title: 'Vorschau', tabindex: '-1' })];
        // Vorschau ohne eigene Leiste (Gerät oben in der Mitte, Animation/Neu laden unter „⋯“); der Tipp erscheint einmal (pvTip)
        stage = h('section', { class: 'pb-stage panel', 'data-device': S.device },
            h('div', { class: 'pb-frame-wrap' }, h('div', { class: 'pb-frame-box' }, frames)));
        /* Symbol-Leiste links: immer nur eine Spalte offen – Bausteine, Hinzufügen, Seite, Hilfe. Noch einmal klicken = Spalte zu
           (S.sideOff), die Vorschau wird breiter. Einstellungen eines Bausteins als Spalte rechts (syncBlockWin). */
        const rail = h('nav', { class: 'pb-rail', 'aria-label': 'Bereiche' },
            [['blocks', 'layers', 'Bausteine dieser Seite'], ['add', 'plus', 'Baustein hinzufügen'], ['page', 'settings', 'Seite – Titel, Aussehen, Veröffentlichen'], null, ['help', 'info', 'Hilfe & Tastenkürzel']].map((x) => x
                ? h('button', { type: 'button', 'data-tab': x[0], title: x[2], 'aria-label': x[2], onclick: () => railGo(x[0]) }, icon(x[1]))
                : h('span', { class: 'pb-rail-grow' })));
        const main = h('div', { class: 'pb-main pb-edit' + (S.sideOff ? ' is-side-off' : ''), 'data-pane': S.pane }, rail, side, stage);
        const paneSwitch = h('div', { class: 'pb-pane-switch pb-seg' },
            h('button', { type: 'button', class: S.pane === 'edit' ? 'is-active' : '', onclick: (e) => setPane('edit', e) }, icon('cursor'), 'Bearbeiten'),
            h('button', { type: 'button', class: S.pane === 'preview' ? 'is-active' : '', onclick: (e) => setPane('preview', e) }, icon('eye'), 'Vorschau'));
        function setPane(p, e) { S.pane = p; main.dataset.pane = p; paneSwitch.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b === e.currentTarget)); }

        app.replaceChildren(topbar(), paneSwitch, main);
        renderSide();
        updateTop();
        refreshPreview();
        pvTip();
    }
    // Symbol-Leiste: Bereich wechseln bzw. (gleicher noch einmal) die Spalte zu-/aufklappen
    function railGo(k) {
        const main = app.querySelector('.pb-main.pb-edit');
        if (S.tab === k && !S.sideOff) S.sideOff = true;
        else { S.sideOff = false; S.tab = k; if (S.pane === 'preview') { const b = app.querySelector('.pb-pane-switch button'); if (b) b.click(); } }
        if (main) main.classList.toggle('is-side-off', !!S.sideOff);
        renderSide();
        setTimeout(pvPlace, 350);
    }
    // Tipp zur Vorschau: einmal unten einblenden (wegklicken = gemerkt), über „⋯“ wieder holbar
    function pvTip(force) {
        let seen = false;
        try { seen = localStorage.getItem('pb-tip-pv') === '1'; } catch (e) { /* egal */ }
        const box = stage && stage.querySelector('.pb-frame-wrap');
        if (!box || (seen && !force) || box.querySelector('.pb-pv-tip')) return;
        const tip = h('div', { class: 'pb-pv-tip', role: 'status' }, icon('info'),
            h('span', null, 'Baustein anklicken = auswählen · Texte direkt tippen · an der Kante zwischen Bausteinen erscheint „+“ · Bausteine aus „Hinzufügen“ in die Vorschau ziehen.'),
            iconBtn('close', 'Verstanden', () => { tip.remove(); try { localStorage.setItem('pb-tip-pv', '1'); } catch (e) { /* egal */ } }));
        box.append(tip);
    }

    /* Hell/Dunkel: Vorschau sofort mitziehen (beide iframes), und Umschalten in anderen Tabs/auf der Website übernehmen */
    function syncPreviewTheme(dark) {
        document.querySelectorAll('iframe.pb-frame').forEach((f) => {
            try { f.contentDocument.documentElement.classList.toggle('dark', dark); } catch (e) { /* noch nicht geladen */ }
        });
    }
    window.addEventListener('storage', (e) => {
        if (e.key !== 'theme' || (e.newValue !== 'dark' && e.newValue !== 'light')) return;
        document.documentElement.classList.toggle('dark', e.newValue === 'dark');
        syncPreviewTheme(e.newValue === 'dark');
    });

    /* ================================================================== TAB-ANIMATION
       Beim Öffnen eines Bereichs (Seitenleiste, Einstellungs-Gruppe, Inhaltsart) läuft kurz eine technische Animation über den Inhalt.
       Auswahl unter Konto → „Darstellung der Verwaltung“; gespeichert nur in diesem Browser (localStorage 'pb-tabfx'), wie Hell/Dunkel.
       Erkennung ohne Eingriff in die einzelnen Ansichten: ein MutationObserver auf #app merkt, wenn ein anderer Bereich fertig geladen ist
       (kein „… wird geladen“ mehr), und spielt die Animation dann einmal ab. „Animationen reduzieren“ im System → keine Animation. */
    const TABFX = { off: 'Aus', target: 'Zielerfassung', blueprint: 'Bauplan-Linien', glitch: 'Glitch', pixel: 'Pixel-Auflösung', random: 'Zufällig' };
    const TABFX_DESC = {
        off: 'Bereiche erscheinen sofort, ohne Animation.',
        target: 'Ein Fadenkreuz fährt über den Bereich, an jeder Karte rasten Eck-Klammern mit Koordinaten ein, dann erscheint die Karte.',
        blueprint: 'Ein Raster blitzt auf, die Ränder der Karten werden wie mit dem Plotter gezeichnet, danach erscheint der Inhalt.',
        glitch: 'Der Inhalt springt kurz in versetzten Streifen mit Farbversatz (Rot/Cyan) ein und rastet dann sauber ein.',
        pixel: 'Der Bereich ist mit Blöcken zugedeckt, die in zufälliger Reihenfolge verschwinden – einzelne blitzen in der Akzentfarbe auf.',
        random: 'Bei jedem Wechsel eine der vier Animationen.',
    };
    const tabFxGet = () => { try { const v = localStorage.getItem('pb-tabfx'); return TABFX[v] ? v : 'target'; } catch (e) { return 'target'; } };
    const tabFxSet = (v) => { try { localStorage.setItem('pb-tabfx', v); } catch (e) { /* egal */ } };
    // Tempo der Tab-Animation (Konto → Darstellung, nur dieser Browser): Faktor auf alle Zeiten
    const TABFX_SPEEDS = { slow: ['Langsam', 1.6], normal: ['Normal', 1], fast: ['Schnell', .6] };
    const tabFxSpeed = () => { try { const v = localStorage.getItem('pb-tabfx-speed'); return TABFX_SPEEDS[v] ? v : 'normal'; } catch (e) { return 'normal'; } };
    // Eigene Akzentfarbe der Verwaltung (Konto → Darstellung, nur dieser Browser; gesetzt per SPAdminAccent aus bootstrap.php)
    const adminAccent = () => { try { const v = localStorage.getItem('pb-admin-accent') || ''; return /^#[0-9a-f]{6}$/i.test(v) ? v : ''; } catch (e) { return ''; } };
    const TABFX_REDUCE = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    const tabFx = (() => {
        let lastKey = null, lastView = null, lastHost = null, waitSince = 0, run = null, queued = false;
        const T = (ms) => ms * TABFX_SPEEDS[tabFxSpeed()][1];
        const tabKey = () => S.view + ':' + (S.view === 'settings' && S.set ? S.set.group : S.view === 'collection' && S.col ? S.col.c : '');
        // Inhalt neben der Seitenleiste
        const host = () => [...app.children].reverse().find((e) => !e.classList.contains('pb-snav-wrap') && !e.classList.contains('pb-top'));
        const busy = (el) => el.classList.contains('pb-loading') || !!el.querySelector('.pb-loading');
        const CARD = '.pb-card, .pb-dcard, .pb-vhead, .pb-stage-bar, .pb-me, .pb-entry, .panel, .pb-quick > *';
        const visible = (el) => { const r = el.getBoundingClientRect(); return r.width > 30 && r.height > 16 && r.bottom > 0 && r.top < innerHeight && r.right > 0 && r.left < innerWidth; };
        const area = (el) => { const r = el.getBoundingClientRect(); return Math.max(0, Math.min(r.bottom, innerHeight) - Math.max(r.top, 0)) * Math.max(0, Math.min(r.right, innerWidth) - Math.max(r.left, 0)); };
        // Bausteine des Layouts: Kinder des Bereichs; reine Hüllen (display:contents, Scroll-Körper, Formulare, Listen) werden aufgeklappt
        const WRAP = '.pb-side-body, .pb-form, .pb-col-form, .pb-entries, .pb-contents, .pb-set-list, .pb-list, .pb-ov-side, .pb-ov-main, .pb-main';
        function blocks(el, depth) {
            return [...el.children].flatMap((c) => {
                if (c.matches('script, style, template, [hidden]') || c.closest('.pb-fx-layer')) return [];
                const cs = getComputedStyle(c);
                if (cs.display === 'none' || cs.visibility === 'hidden') return [];
                if (depth < 4 && (cs.display === 'contents' || (c.matches(WRAP) && !c.matches(CARD)))) return blocks(c, depth + 1);
                return [c];
            });
        }
        // Karten im Bereich (äußerste); decken sie den sichtbaren Bereich kaum ab (z. B. Einstellungs-Formular: nur die Kopfleiste
        // ist eine „Karte“), werden stattdessen die Bausteine des Layouts animiert – Felder, Abschnitte, Kopfleiste. Nur sichtbare, höchstens 14.
        function targets(scope, depth) {
            depth = depth || 0;
            const all = [...scope.querySelectorAll(CARD)];
            let list = all.filter((el) => { for (let p = el.parentElement; p && p !== scope; p = p.parentElement) if (p.matches(CARD)) return false; return true; }).filter(visible);
            const sa = Math.max(1, area(scope));
            // sehr große Karte (z. B. Hauptbereich der Einstellungen) → deren Inhalt einzeln animieren
            if (depth < 2) list = list.flatMap((c) => { if (area(c) < innerWidth * innerHeight * .35) return [c]; const inner = targets(c, depth + 1); return inner.length > 1 ? inner : [c]; });
            const cover = list.reduce((s, el) => s + area(el), 0) / sa;
            if (cover < .45) {
                // sehr große Blöcke (z. B. Protokoll-Liste, Backup-Bereich) eine Ebene weiter aufteilen
                const bl = blocks(scope, 0).filter(visible).flatMap((b) => { if (area(b) / sa < .45 || b.matches(CARD)) return [b]; const inner = blocks(b, 3).filter(visible); return inner.length > 1 ? inner : [b]; });
                if (bl.length) list = bl;
            }
            if (!list.length) list = [scope];
            return list.slice(0, 14);
        }
        function stop() {
            if (!run) return;
            run.timers.forEach(clearTimeout); if (run.raf) cancelAnimationFrame(run.raf);
            run.layer.remove();
            run.hidden.forEach(([el, o]) => { el.style.opacity = o; });
            run.glitch.forEach((el) => el.classList.remove('pb-fx-glitch'));
            run = null;
        }
        function play(mode, scope) {
            stop();
            if (mode === 'random') mode = ['target', 'blueprint', 'glitch', 'pixel'][Math.random() * 4 | 0];
            const cards = targets(scope); if (!cards.length) return;
            const layer = h('div', { class: 'pb-fx-layer', 'aria-hidden': 'true' }); document.body.appendChild(layer);
            const R = run = { layer, timers: [], hidden: [], glitch: [], raf: 0 };
            const later = (ms, f) => R.timers.push(setTimeout(f, T(ms)));
            const hide = (el) => { R.hidden.push([el, el.style.opacity]); el.style.opacity = '0'; };
            const show = (el, from) => {
                const i = R.hidden.findIndex((x) => x[0] === el); if (i >= 0) { el.style.opacity = R.hidden[i][1]; R.hidden.splice(i, 1); }
                el.animate([{ opacity: 0, transform: from || 'none' }, { opacity: 1, transform: 'none' }], { duration: T(320), easing: 'cubic-bezier(.2,.7,.2,1)' });
            };
            const end = (ms) => later(ms, () => { if (run === R) stop(); });
            const box = scope.getBoundingClientRect();
            if (mode === 'target') {
                const hz = h('div', { class: 'pb-fx-cross-h' }), vt = h('div', { class: 'pb-fx-cross-v' }); layer.append(hz, vt);
                hz.animate([{ top: box.top + 'px', opacity: 1 }, { top: box.bottom + 'px', opacity: 1, offset: .9 }, { top: box.bottom + 'px', opacity: 0 }], { duration: T(650), easing: 'ease-in-out', fill: 'forwards' });
                vt.animate([{ left: box.left + 'px', opacity: 1 }, { left: box.right + 'px', opacity: 1, offset: .9 }, { left: box.right + 'px', opacity: 0 }], { duration: T(650), easing: 'ease-in-out', fill: 'forwards' });
                cards.forEach((c, i) => {
                    const q = c.getBoundingClientRect(), dl = 60 + i * 90; hide(c);
                    [['tl', 0, 0], ['tr', 1, 0], ['bl', 0, 1], ['br', 1, 1]].forEach(([k, kx, ky]) => {
                        const b = h('span', { class: 'pb-fx-br is-' + k }); layer.appendChild(b);
                        const x = q.left + kx * (q.width - 14), y = q.top + ky * (q.height - 14), ox = (kx ? 1 : -1) * 18, oy = (ky ? 1 : -1) * 18;
                        b.animate([{ left: x + ox + 'px', top: y + oy + 'px', opacity: 0 }, { left: x + 'px', top: y + 'px', opacity: 1, offset: .6 }, { left: x + 'px', top: y + 'px', opacity: 1 }, { left: x + 'px', top: y + 'px', opacity: 0 }],
                            { duration: T(620), delay: T(dl), fill: 'both', easing: 'cubic-bezier(.2,.8,.2,1)' });
                    });
                    const co = h('span', { class: 'pb-fx-coord', style: 'left:' + q.left + 'px;top:' + Math.max(0, q.top - 16) + 'px' },
                        'X ' + String(Math.round(q.left - box.left)).padStart(4, '0') + ' · Y ' + String(Math.round(q.top - box.top)).padStart(4, '0'));
                    layer.appendChild(co);
                    co.animate([{ opacity: 0 }, { opacity: 1, offset: .3 }, { opacity: 1, offset: .8 }, { opacity: 0 }], { duration: T(620), delay: T(dl), fill: 'both' });
                    later(dl + 300, () => show(c, 'scale(.98)'));
                });
                end(800 + cards.length * 90);
            } else if (mode === 'blueprint') {
                const bp = h('div', { class: 'pb-fx-bp', style: 'left:' + box.left + 'px;top:' + box.top + 'px;width:' + box.width + 'px;height:' + box.height + 'px' }); layer.appendChild(bp);
                bp.animate([{ opacity: 0 }, { opacity: 1, offset: .2 }, { opacity: 0 }], { duration: T(900), fill: 'forwards' });
                const NS = 'http://www.w3.org/2000/svg', svg = document.createElementNS(NS, 'svg'); svg.setAttribute('class', 'pb-fx-svg'); layer.appendChild(svg);
                cards.forEach((c, i) => {
                    const q = c.getBoundingClientRect(), per = 2 * (q.width + q.height), rr = document.createElementNS(NS, 'rect');
                    const rad = parseFloat(getComputedStyle(c).borderTopLeftRadius) || 0;
                    [['x', q.left + .5], ['y', q.top + .5], ['width', q.width - 1], ['height', q.height - 1], ['rx', rad], ['fill', 'none'], ['stroke-width', '1.6']].forEach(([a, v]) => rr.setAttribute(a, v));
                    rr.style.stroke = 'rgb(var(--sp-accent-rgb))'; rr.style.strokeDasharray = per; svg.appendChild(rr);
                    rr.animate([{ strokeDashoffset: per, opacity: 1 }, { strokeDashoffset: 0, opacity: 1, offset: .75 }, { strokeDashoffset: 0, opacity: 0 }], { duration: T(700), delay: T(i * 80), fill: 'both', easing: 'ease-in-out' });
                    hide(c); later(i * 80 + 380, () => show(c));
                });
                end(1000 + cards.length * 80);
            } else if (mode === 'glitch') {
                cards.forEach((c, i) => { c.style.animationDelay = T(i * 50) + 'ms'; c.style.animationDuration = T(420) + 'ms'; c.classList.add('pb-fx-glitch'); R.glitch.push(c); later(470 + i * 50, () => { c.classList.remove('pb-fx-glitch'); c.style.animationDelay = c.style.animationDuration = ''; }); });
                end(520 + cards.length * 50);
            } else if (mode === 'pixel') {
                // Deckfarbe: erster nicht durchsichtiger Hintergrund ab dem Bereich nach oben
                let bg = '';
                for (let el = scope; el && !bg; el = el.parentElement) { const c = getComputedStyle(el).backgroundColor; if (c && !/rgba\(.*,\s*0\)$|transparent/.test(c)) bg = c; }
                const cs = getComputedStyle(document.documentElement), acc = 'rgb(' + cs.getPropertyValue('--sp-accent-rgb').trim().split(/[\s,]+/).join(',') + ')';
                const x0 = Math.max(0, box.left), y0 = Math.max(0, box.top), w = Math.min(innerWidth, box.right) - x0, hh = Math.min(innerHeight, box.bottom) - y0;
                if (w < 10 || hh < 10) { stop(); return; }
                const dpr = Math.min(2, devicePixelRatio || 1), cv = h('canvas', { class: 'pb-fx-cv', style: 'left:' + x0 + 'px;top:' + y0 + 'px;width:' + w + 'px;height:' + hh + 'px' });
                cv.width = Math.round(w * dpr); cv.height = Math.round(hh * dpr); layer.appendChild(cv);
                const g = cv.getContext('2d'), B = Math.round(18 * dpr), cols = Math.ceil(cv.width / B), rows = Math.ceil(cv.height / B), cells = [];
                g.fillStyle = bg || (document.documentElement.classList.contains('dark') ? '#111' : '#fff'); g.fillRect(0, 0, cv.width, cv.height);
                for (let y = 0; y < rows; y++) for (let x = 0; x < cols; x++) cells.push([x, y, Math.random() * .7 + (y / rows) * .3]);
                cells.sort((a, b) => a[2] - b[2]);
                let t0 = 0, done = 0; const dur = T(620);
                const go = (now) => {
                    if (run !== R) return;
                    if (!t0) t0 = now; const k = Math.min(1, (now - t0) / dur), upto = Math.floor(k * cells.length);
                    for (; done < upto; done++) {
                        const c = cells[done]; g.clearRect(c[0] * B, c[1] * B, B, B);
                        if (Math.random() < .12 && done + 40 < cells.length) { const n = cells[done + 40]; g.fillStyle = acc; g.fillRect(n[0] * B + 2, n[1] * B + 2, B - 4, B - 4); }
                    }
                    if (k < 1) R.raf = requestAnimationFrame(go); else stop();
                };
                R.raf = requestAnimationFrame(go);
            }
        }
        function check() {
            queued = false;
            const key = tabKey();
            if (key === lastKey) return;
            if (S.view === 'edit' || TABFX_REDUCE) { lastKey = key; lastView = S.view; return; }
            const hst = host(); if (!hst) return;
            // nur Gruppe gewechselt (gleicher Rahmen, z. B. Einstellungs-Liste links bleibt) → nur der Hauptbereich; neuer Bereich aus der Seitenleiste → alles
            const scope = hst === lastHost && lastView === S.view ? (hst.querySelector('.pb-col-main') || hst) : hst;
            if (busy(scope)) { if (!waitSince) waitSince = Date.now(); if (Date.now() - waitSince < 4000) return; }
            waitSince = 0; lastKey = key; lastView = S.view; lastHost = hst;
            const mode = tabFxGet(); if (mode !== 'off') play(mode, scope);
        }
        new MutationObserver(() => { if (!queued) { queued = true; requestAnimationFrame(check); } }).observe(app, { childList: true, subtree: true });
        return { play: (mode) => { const hst = host(); if (hst && !TABFX_REDUCE) play(mode, hst.querySelector('.pb-col-main') || hst); } };
    })();

    /* ---------- Kopfleiste ---------- */
    /* ================================================================== SEITENLEISTE (Verwaltung + Seitenliste des Pagebuilders)
       Beschriftete Navigation links statt Symbol-Reitern oben.
       Nur der Seiten-Editor behält die schmale Leiste oben (mehr Platz für Bausteine und Vorschau).
       Handy: Leiste klappt über ein Menü-Symbol ein und aus. Strg+K öffnet die Suche über alle Bereiche und Seiten. */
    const closeNav = () => app.classList.remove('is-nav');
    // Administratoren verwalten dort alle Zugänge und Rechte, alle anderen nur das eigene Konto
    const KONTO_LABEL = () => (can('admin') ? 'Benutzer & Rechte' : 'Mein Konto');
    function navActive() {
        if (S.view === 'overview') return 'overview';
        if (S.view === 'messages') return 'messages';
        if (S.view === 'media') return 'media';
        if (S.view === 'models') return 'models';
        if (S.view === 'list') return 'pages';
        if (S.view === 'collection' && S.col) return 'col:' + S.col.c;
        if (S.view === 'settings' && S.set) return ['konto', 'design', 'backup', 'audit', 'live'].includes(S.set.group) ? S.set.group : 'settings';
        return '';
    }
    // Alle Ziele der Navigation – auch Grundlage der Suche. local = Funktion in dieser Oberfläche, sonst Adresse (Pagebuilder ↔ Verwaltung)
    function navTargets() {
        const V = PB.verwaltung;
        const loc = (fn, href) => (IS_PB ? { href } : { fn });   // im Pagebuilder führen Verwaltungs-Bereiche zur Verwaltung
        const n = S.navCounts || {};
        // 7. Feld „more“: selten genutzt → in der Seitenleiste unter „Website → Mehr“ (Suche findet sie trotzdem); Zähler: Zahl oder '!' (Warnung)
        // Hauptbereiche: Übersicht · Inhalte · Kontakt · Gestaltung · System (Gruppen klappen auf, siehe sideNav())
        const t = [['Start', 'overview', 'Übersicht', 'grid', loc(showOverview, V), n.todo || null]];
        if (can('pages')) t.push(['Inhalte', 'pages', 'Seiten', 'doc', { fn: showList }, n.pages]);
        // Inhaltsarten: die ersten vier direkt sichtbar (Blog, Pressefotos, Equipment …), weitere unter „Mehr“
        MY_COLS.forEach((k, i) => t.push(['Inhalte', 'col:' + k, COLS[k].label, COLS[k].icon, loc(() => openCollection(k), V + '?bereich=' + k), n[k], i >= 4]));
        // Mediathek: Bilder für Seiten und Inhalte – gehört zu „Inhalte“ (eine eigene Gruppe „Medien“ hätte nur diesen Eintrag)
        if (can('editor')) t.push(['Inhalte', 'media', 'Mediathek', 'image', loc(showMedia, V + '?bereich=mediathek')]);
        if (can('pages.nav')) t.push(['Inhalte', 'nav', 'Navigation', 'menu', { fn: () => navEditor() }]);
        if (!IS_PB && can('admin')) t.push(['Inhalte', 'newcol', 'Inhaltsart hinzufügen', 'plus', { fn: () => collectionDialog(null) }, null, true]);
        if (can('messages')) t.push(['Kontakt', 'messages', 'Anfragen', 'mail', loc(showMessages, V + '?bereich=anfragen'), n.messages || null]);
        // Gestaltung: Aussehen der Website (Design) und eigene 3D-Modelle gehören zusammen
        if (setAllowed('design')) t.push(['Gestaltung', 'design', 'Design', 'star', loc(() => openSettings('design'), V + '?einstellungen=design')]);
        if (canModels()) t.push(['Gestaltung', 'models', '3D-Modelle', 'box', loc(() => showModels(), V + '?bereich=modelle')]);
        const sg = Object.keys(SCHEMA).find((k) => !['backup', 'design', 'mail', 'audit', 'live', 'privacy', 'security'].includes(k) && setAllowed(k));   // erste erlaubte Gruppe
        if (sg) t.push(['System', 'settings', 'Einstellungen', 'settings', loc(() => openSettings(sg), V + '?einstellungen=' + sg)]);
        if (can('admin') && SCHEMA.backup) t.push(['System', 'backup', 'Backup', 'save', loc(() => openSettings('backup'), V + '?einstellungen=backup'), n.backupWarn ? '!' : null]);
        if (can('admin') && SCHEMA.live) t.push(['System', 'live', 'Live-Zugriffe', 'eye', loc(() => openSettings('live'), V + '?einstellungen=live')]);
        if (can('admin') && SCHEMA.audit) t.push(['System', 'audit', 'Änderungsprotokoll', 'layers', loc(() => openSettings('audit'), V + '?einstellungen=audit')]);
        t.push(['System', 'konto', KONTO_LABEL(), 'user', loc(() => openSettings('konto'), V + '?einstellungen=konto')]);
        return t;
    }
    function navLink(tg, act) {
        const [, key, label, ico, to, count] = tg;
        return h('a', { class: 'pb-snav-link' + (key === act ? ' is-active' : ''), href: to.href || '#', 'aria-current': key === act ? 'page' : null,
            // eingeklappte Leiste: Name als Tooltip · eigene Oberflächen: Hinweis, dass ein eigener Bereich öffnet
            title: to.ext ? label + ' – öffnet als eigener Bereich (zurück über „Verwaltung“ oben links)' : NAV_UI.mini ? label : null,
            onclick: to.fn ? (e) => { e.preventDefault(); closeNav(); to.fn(); } : () => closeNav() },
            icon(ico), h('span', null, label),
            count != null ? h('span', { class: 'pb-snav-count' + (count === '!' ? ' is-warn' : ['overview', 'messages'].includes(key) ? ' is-hot' : ''), title: key === 'overview' ? 'Offene Aufgaben' : count === '!' ? 'Letztes Backup ist älter als 14 Tage' : null }, String(count)) : to.ext || (IS_PB && to.href) ? icon('arrow', 'ico pb-snav-ext') : null);
    }
    // Seitenleiste: Gruppen einklappbar, „Mehr“ unter Website – beides im Browser gemerkt
    // open: aufgeklappte Gruppen (Standard zu – die Gruppe des aktiven Bereichs ist immer offen)
    const NAV_UI = (() => { try { return Object.assign({ open: {}, more: false }, JSON.parse(localStorage.getItem('pb-nav-ui') || '{}')); } catch (e) { return { open: {}, more: false }; } })();
    if (!NAV_UI.open || typeof NAV_UI.open !== 'object') NAV_UI.open = {};
    const NAV_ICO = { Inhalte: 'doc', Kontakt: 'mail', Medien: 'image', Gestaltung: 'star', System: 'settings' };
    const saveNavUi = () => { try { localStorage.setItem('pb-nav-ui', JSON.stringify(NAV_UI)); } catch (e) { /* egal */ } };
    // Seitenleiste neu aufbauen (Auf-/Zuklappen, neue Zähler) – ohne den Bereich daneben anzufassen
    function refreshNav() {
        const old = document.querySelector('.pb-snav-wrap');
        if (old) { const sc = old.querySelector('.pb-snav'); const top = sc ? sc.scrollTop : 0; const nw = sideNav(); old.replaceWith(nw); const ns = nw.querySelector('.pb-snav'); if (ns) ns.scrollTop = top; }
    }
    function sideNav() {
        const act = navActive();
        const groups = {};
        navTargets().forEach((t) => (groups[t[0]] = groups[t[0]] || []).push(t));
        const navGroup = (g, items) => {
            const main = items.filter((t) => !t[6]), more = items.filter((t) => t[6]);
            const showMore = NAV_UI.more || more.some((t) => t[1] === act);   // aktiver Bereich steckt unter „Mehr“ → aufgeklappt zeigen
            const hasAct = items.some((t) => t[1] === act);
            // „Start“ (Übersicht) hat keinen Gruppenkopf → nie einklappen, sonst verschwindet der Link in anderen Bereichen
            const closed = g !== 'Start' && !NAV_UI.open[g] && !hasAct && !NAV_UI.mini;   // eingeklappte Leiste: alle Symbole zeigen
            // Zähler zugeklappter Gruppen (z. B. neue Anfragen) am Gruppenkopf zeigen
            const sum = items.reduce((a, t) => a + (typeof t[5] === 'number' && t[1] === 'messages' ? t[5] : 0), 0);
            const warn = items.some((t) => t[5] === '!');
            const wrap = h('div', { class: 'pb-snav-grp' + (closed ? ' is-closed' : '') + (hasAct ? ' has-act' : '') });
            const body = h('div', { class: 'pb-snav-grp-body' }, main.map((t) => navLink(t, act)),
                more.length ? [
                    h('button', { type: 'button', class: 'pb-snav-link pb-snav-more', title: NAV_UI.mini ? (showMore ? 'Weniger' : 'Mehr (' + more.length + ')') : null, 'aria-expanded': showMore ? 'true' : 'false', onclick: () => { NAV_UI.more = !showMore; saveNavUi(); refreshNav(); } },
                        icon(showMore ? 'down' : 'arrow', 'ico pb-snav-more-ico'), h('span', null, showMore ? 'Weniger' : 'Mehr (' + more.length + ')')),
                    showMore ? h('div', { class: 'pb-snav-sub' }, more.map((t) => navLink(t, act))) : null] : null);
            if (g === 'Start') { wrap.append(body); return wrap; }
            wrap.append(h('button', { type: 'button', class: 'pb-snav-group', 'aria-expanded': closed ? 'false' : 'true', disabled: hasAct ? true : null,
                    title: hasAct ? null : closed ? g + ' aufklappen' : g + ' zuklappen', onclick: () => { NAV_UI.open[g] = closed; saveNavUi(); refreshNav(); } },
                icon(NAV_ICO[g] || 'layers', 'ico pb-snav-group-lead'), h('span', null, g),
                closed && (sum || warn) ? h('span', { class: 'pb-snav-count' + (warn ? ' is-warn' : ' is-hot') }, warn && !sum ? '!' : String(sum)) : null,
                icon('down', 'ico pb-snav-group-ico')), body);
            return wrap;
        };
        const me = String(PB.user || '');
        const themeBtn = h('button', { type: 'button', class: 'pb-ibtn', title: 'Hell/Dunkel umschalten', 'aria-label': 'Hell/Dunkel umschalten', onclick: () => {
            const dark = document.documentElement.classList.toggle('dark');
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) { /* egal */ }
            if (window.SPAdminAccent && adminAccent()) SPAdminAccent(adminAccent());   // Schriftton der eigenen Akzentfarbe an Hell/Dunkel anpassen
        } }, icon('moon', 'ico i-moon'), icon('sun', 'ico i-sun'));
        const logoutBtn = iconBtn('logout', 'Abmelden', async () => {
            if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen gehen verloren. Trotzdem abmelden?', 'Abmelden', true))) return;
            S.dirty = false; document.getElementById('logoutForm').submit();
        });
        const brand = (cls) => h('a', { class: 'pb-snav-brand ' + (cls || ''), href: IS_PB ? PB.pagebuilder : PB.verwaltung, onclick: (e) => { e.preventDefault(); closeNav(); if (IS_PB) showList(); else showOverview(); } },
            h('img', { src: PB.logo, alt: '', width: '34', height: '34' }), h('span', null, h('b', null, 'SimplePage'), h('small', null, IS_PB ? 'Pagebuilder' : 'Verwaltung')));
        return h('div', { class: 'pb-snav-wrap' },
            // Handy: schmale Leiste oben mit Menü-Symbol
            h('div', { class: 'pb-mbar' },
                iconBtn('menu', 'Menü', () => app.classList.toggle('is-nav')), brand('is-small'),
                iconBtn('search', 'Suchen (Strg+K)', openCmd)),
            h('aside', { class: 'pb-snav', 'aria-label': 'Navigation' },
                // Seitenleiste ein-/ausklappen (nur Symbole) – im Browser gemerkt
                h('div', { class: 'pb-snav-head' }, brand(),
                    h('button', { type: 'button', class: 'pb-ibtn pb-snav-mini', title: NAV_UI.mini ? 'Seitenleiste ausklappen' : 'Seitenleiste einklappen', 'aria-label': NAV_UI.mini ? 'Seitenleiste ausklappen' : 'Seitenleiste einklappen',
                        'aria-expanded': NAV_UI.mini ? 'false' : 'true', onclick: () => { NAV_UI.mini = !NAV_UI.mini; saveNavUi(); app.classList.toggle('pb-nav-mini', NAV_UI.mini); refreshNav(); window.dispatchEvent(new Event('resize')); } },
                        icon(NAV_UI.mini ? 'arrow' : 'back'))),
                h('button', { type: 'button', class: 'pb-snav-search', title: NAV_UI.mini ? 'Suchen (Strg+K)' : null, onclick: openCmd }, icon('search'), h('span', null, 'Suchen …'), h('kbd', null, 'Strg K')),
                h('div', { class: 'pb-snav-groups' }, Object.entries(groups).map(([g, items]) => navGroup(g, items))),
                h('div', { class: 'pb-snav-foot' },
                    h('a', { class: 'pb-snav-link', href: PB.site, target: '_blank', rel: 'noopener', title: NAV_UI.mini ? 'Website ansehen' : null }, icon('globe'), h('span', null, 'Website ansehen'), icon('arrow', 'ico pb-snav-ext')),
                    h('div', { class: 'pb-snav-user' },
                        h('span', { class: 'pb-avatar' }, me.slice(0, 1) || '?'),
                        h('span', { class: 'pb-snav-me' }, h('b', null, me), h('small', null, PERM.admin ? 'Administrator' : 'Bearbeiter')),
                        themeBtn, logoutBtn))),
            h('div', { class: 'pb-snav-bg', onclick: closeNav }));
    }

    /* Kopf eines Bereichs (Titel links, Aktionen rechts) – einheitlich für Übersicht, Seiten usw. */
    const viewHead = (crumb, title, actions, sub) => h('header', { class: 'pb-vhead' },
        h('div', { class: 'pb-vhead-txt' }, crumb ? h('div', { class: 'pb-crumb' }, crumb) : null, h('h1', { class: 'pb-vtitle' }, title), sub ? h('p', { class: 'pb-vsub' }, sub) : null),
        actions ? h('div', { class: 'pb-vhead-actions' }, actions) : null);

    /* ---------- Suche (Strg+K): Bereiche, Seiten, Einstellungen ---------- */
    let cmdEl = null;
    async function openCmd() {
        if (cmdEl) return;
        closeNav();
        const items = navTargets().filter((t) => !['newcol'].includes(t[1])).map((t) => ({ label: t[2], hint: t[0], ico: t[3], to: t[4] }));
        // Design, Backup und Protokoll stehen schon als Bereich (Seitenleiste) in der Liste – nicht doppelt
        Object.entries(SCHEMA).forEach(([k, g]) => { if (setAllowed(k) && !['design', 'backup', 'audit', 'live'].includes(k)) items.push({ label: g.label, hint: 'Einstellungen', ico: g.icon || 'settings', to: IS_PB ? { href: PB.verwaltung + '?einstellungen=' + k } : { fn: () => openSettings(k) } }); });
        if (can('pages')) {
            if (!S.pages) { try { S.pages = (await api('list')).pages; } catch (e) { S.pages = []; } }
            S.pages.forEach((p) => items.push({ label: p.title, hint: 'Seite · /' + pageRoute(p.slug), ico: p.slug.startsWith('blog/') ? 'blog' : 'doc', to: { fn: () => openPage(p.slug) } }));
        }
        // Einstellungen: jedes einzelne Feld (Beschriftung) und die Design-Bereiche sind direkt auffindbar
        const setItems = [];
        {
            Object.entries(SCHEMA).forEach(([k, g]) => {
                if (k === 'design' || !setAllowed(k)) return;
                g.fields.forEach((f) => {
                    if (f.type === 'heading' || f.type === 'note' || !f.label) return;
                    let label = String(f.label).split(' – ')[0].split(' (')[0].split(': ')[0];
                    if (label.length > 70) label = label.slice(0, 68).replace(/\s+\S*$/, '') + ' …';
                    setItems.push({ label, hint: 'Einstellung · ' + g.label, ico: g.icon || 'settings', set: true,
                        to: IS_PB ? { href: PB.verwaltung + '?einstellungen=' + k + '&feld=' + encodeURIComponent(f.key) } : { fn: async () => { await openSettings(k); goSetting(k, f.key); } } });
                });
            });
            if (setAllowed('design')) {
                // Design-Bereich öffnen
                const toSec = (sec) => IS_PB ? { href: PB.verwaltung + '?einstellungen=design&dsec=' + sec }
                    : { fn: async () => { await openSettings('design'); DSEC = sec; renderSettingsForm(); } };
                const grpOf = (sec) => (DGROUPS.find((g) => g[3].includes(sec)) || [])[1] || 'Design';
                // Stichwörter je Bereich: Beschriftungen aller Felder, die dorthin gehören (z. B. „Muster“ → Hintergrund-Muster)
                const fieldWords = {};
                SCHEMA.design.fields.forEach((f) => { if (f.label && f.type !== 'heading') (fieldWords[dsecOf(f.key)] = fieldWords[dsecOf(f.key)] || []).push(f.label); });
                Object.entries(DSECS).forEach(([sec, d]) => {
                    setItems.push({ label: d[0], hint: 'Design · ' + grpOf(sec), ico: d[1] || 'star', set: true, words: d[3].join(' ') + ' ' + (fieldWords[sec] || []).join(' '), to: toSec(sec) });
                });
                // jedes Design-Feld einzeln (Beschriftung bis zum ersten Trenner) → passender Bereich
                const seen = new Set();
                SCHEMA.design.fields.forEach((f) => {
                    if (f.type === 'heading' || !f.label) return;
                    let label = String(f.label).split(' – ')[0].split(' (')[0];
                    if (label.length > 70) label = label.slice(0, 68).replace(/\s+\S*$/, '') + ' …';
                    const sec = dsecOf(f.key), key = label + '|' + sec;
                    if (!DSECS[sec]) return;
                    if (seen.has(key)) return; seen.add(key);
                    setItems.push({ label, hint: 'Design · ' + DSECS[sec][0], ico: DSECS[sec][1] || 'star', set: true, words: String(f.label), to: toSec(sec) });
                });
            }
        }
        // „Zuletzt benutzt“ (nur dieser Browser): Beschriftung + Hinweis der letzten Ziele
        const RKEY = 'pb-cmd-recent';
        const recentGet = () => { try { return JSON.parse(localStorage.getItem(RKEY) || '[]') || []; } catch (e) { return []; } };
        const recentAdd = (it) => { try { localStorage.setItem(RKEY, JSON.stringify([[it.label, it.hint]].concat(recentGet().filter((r) => !(r[0] === it.label && r[1] === it.hint))).slice(0, 6))); } catch (e) { /* egal */ } };
        const input = h('input', { type: 'text', placeholder: 'Suchen: Bereiche, Seiten, Einstellungen, Inhalte, Anfragen …', autocomplete: 'off', 'aria-label': 'Suchen' });
        const list = h('div', { class: 'pb-cmd-list', role: 'listbox' });
        let sel = 0, hits = [], remote = [], remoteQ = '', seq = 0;
        const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const close = () => { if (cmdEl) { cmdEl.remove(); cmdEl = null; } };
        const go = (it) => { if (!it.remote) recentAdd(it); close(); if (it.to.fn) it.to.fn(); else location.href = it.to.href; };
        // Treffer aus der Datenbank (API search) → Ziel in dieser Oberfläche
        const V = PB.verwaltung;
        const loc = (fn, href) => (IS_PB ? { href } : { fn });
        const KIND = {
            page: ['doc', (g) => ({ fn: () => openPage(g.slug) })],
            entry: ['blog', (g) => loc(() => openCollection(g.c, g.id), V + '?bereich=' + g.c + '&id=' + g.id)],
            message: ['mail', (g) => loc(() => showMessages(g.id), V + '?bereich=anfragen')],
            media: ['image', (g) => loc(() => { mediaQ = g.q; mediaFilter = 'all'; mediaFolder = ''; mediaTag = ''; showMedia(); }, V + '?bereich=mediathek')],
            user: ['user', () => loc(() => openSettings('konto'), V + '?einstellungen=konto')],
        };
        const fetchRemote = debounce(async () => {
            const q = input.value.trim();
            if (q.length < 2) { remote = []; remoteQ = ''; render(); return; }
            const my = ++seq;
            try {
                const r = await api('search', { query: '&q=' + encodeURIComponent(q) });
                if (my !== seq || !cmdEl) return;
                remote = r.results.map((x) => ({ label: x.label, hint: x.hint, ico: (KIND[x.kind] || KIND.page)[0], to: (KIND[x.kind] || KIND.page)[1](x.go), remote: true }));
                remoteQ = q;
                render();
            } catch (e) { /* Suche im Hintergrund – Fehler ignorieren */ }
        }, 250);
        const render = () => {
            const q = norm(input.value.trim());
            const match = (it) => q.split(/\s+/).every((w) => norm(it.label + ' ' + it.hint + ' ' + (it.words || '')).includes(w));
            let local, recent = [];
            if (!q) {   // ohne Eingabe: zuerst „Zuletzt benutzt“, dann die Bereiche
                const all = items.concat(setItems);
                recent = recentGet().map(([l, hn]) => all.find((it) => it.label === l && it.hint === hn)).filter(Boolean).map((it) => Object.assign({}, it, { recent: true }));
                local = recent.concat(items.filter((it) => !recent.some((r) => r.label === it.label && r.hint === it.hint))).slice(0, 30);
            } else {
                // Treffer im Namen vor Treffern nur im Hinweis/Beschreibung
                const rank = (it) => { const l = norm(it.label); return l.startsWith(q) ? 0 : l.includes(q) ? 1 : 2; };
                local = items.filter(match).slice(0, 24).concat(setItems.filter(match).sort((a, b) => rank(a) - rank(b)).slice(0, 14));
            }
            const seen = new Set(local.map((it) => it.label + '|' + it.hint));
            hits = local.concat(q && remoteQ ? remote.filter((it) => !seen.has(it.label + '|' + it.hint)) : []).slice(0, 80);
            sel = Math.min(sel, Math.max(0, hits.length - 1));
            let firstRemote = true, firstSet = true, firstRest = true;
            list.replaceChildren(...(hits.length ? hits.flatMap((it, i) => {
                // Zwischenüberschriften: Zuletzt benutzt · Einstellungen · Treffer in Inhalten
                const head = it.recent && i === 0 ? h('div', { class: 'pb-cmd-group' }, 'Zuletzt benutzt')
                    : !it.recent && recent.length && firstRest && !q ? (firstRest = false, h('div', { class: 'pb-cmd-group' }, 'Bereiche'))
                    : it.set && q && firstSet ? (firstSet = false, h('div', { class: 'pb-cmd-group' }, 'Einstellungen'))
                    : it.remote && firstRemote ? (firstRemote = false, h('div', { class: 'pb-cmd-group' }, 'Treffer in Inhalten')) : null;
                return [head, h('button', { type: 'button', class: 'pb-cmd-item' + (i === sel ? ' is-sel' : ''), role: 'option', onclick: () => go(it), onmousemove: () => { if (sel !== i) { sel = i; render(); } } },
                    icon(it.ico), h('span', null, it.label), h('small', null, it.hint))];
            }) : [h('p', { class: 'pb-cmd-empty' }, input.value.trim().length >= 2 && remoteQ !== input.value.trim() ? 'Suche …' : 'Nichts gefunden.')]));
            const cur = list.querySelector('.is-sel'); if (cur) cur.scrollIntoView({ block: 'nearest' });
        };
        input.addEventListener('input', () => { sel = 0; render(); fetchRemote(); });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (hits.length) { sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + hits.length) % hits.length; render(); } }
            else if (e.key === 'Enter' && hits[sel]) { e.preventDefault(); go(hits[sel]); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); }
        });
        cmdEl = h('div', { class: 'pb-cmd', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Suchen', onclick: (e) => { if (e.target === cmdEl) close(); } },
            h('div', { class: 'pb-cmd-box' }, h('div', { class: 'pb-cmd-in' }, icon('search'), input, h('kbd', null, 'Esc')), list));
        document.body.append(cmdEl);
        render();
        setTimeout(() => input.focus(), 10);
    }
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && S.view !== 'edit' && !document.querySelector('.pb-backdrop')) { e.preventDefault(); if (cmdEl) { cmdEl.remove(); cmdEl = null; } else openCmd(); }
        if (e.key === 'Escape') closeNav();
    });

    function topbar() {
        const edit = S.view === 'edit';
        app.classList.toggle('pb-has-side', !edit);
        app.classList.toggle('pb-nav-mini', !edit && !!NAV_UI.mini);
        if (!edit) return sideNav();
        app.classList.remove('is-nav');
        topEls = {};
        if (IS_PB) return editTopbar();
        const bar = h('header', { class: 'pb-top' },
            h('a', { class: 'brand', href: IS_PB ? PB.pagebuilder : PB.verwaltung, onclick: (e) => { e.preventDefault(); if (IS_PB) showList(); else showOverview(); } },
                h('span', { class: 'brand-logo' }, h('img', { src: PB.logo, alt: '', width: '96', height: '42' })),
                h('span', { class: 'brand-text' }, h('strong', null, 'SimplePage'), h('small', null, IS_PB ? 'Pagebuilder' : 'Verwaltung'))),
            h('div', { class: 'pb-top-page' },
                iconBtn('back', 'Zur Seitenübersicht', showList),
                topEls.title = h('div', { class: 'pb-top-title' }),
                topEls.dirty = h('span', { class: 'pb-dirty', title: 'Ungespeicherte Änderungen' }),
                // Speicher-Status in Worten: „3 ungespeicherte Änderungen“ bzw. „Gespeichert“
                topEls.state = h('span', { class: 'pb-savestate' })),
            h('div', { class: 'pb-top-actions' },
                edit ? [
                    topEls.undo = iconBtn('undo', 'Rückgängig (Strg+Z)', undo),
                    topEls.redo = iconBtn('redo', 'Wiederholen (Strg+Y)', redo),
                    topEls.status = h('div', { class: 'pb-seg pb-status' + (can('pages.publish') ? '' : ' is-locked'), role: 'group', 'aria-label': 'Status', title: can('pages.publish') ? null : 'Status ändern: nur mit Recht „Veröffentlichen“' },
                        h('button', { type: 'button', 'data-s': 'draft', onclick: () => setStatus('draft') }, 'Entwurf'),
                        h('button', { type: 'button', 'data-s': 'published', onclick: () => setStatus('published') }, h('i', { class: 'pb-live-dot' }), 'Online')),
                    topEls.view = h('a', { class: 'btn btn-ghost pb-hide-sm', target: '_blank', rel: 'noopener', title: 'Seite auf der Website ansehen' }, icon('eye'), h('span', null, 'Ansehen')),
                    topEls.vers = iconBtn('clock', 'Versionen – frühere Stände ansehen und wiederherstellen', () => versionsDialog()),
                    topEls.save = btn('Speichern', 'save', () => save(), 'btn-primary', 'Speichern (Strg+S)'),
                    // nur bei Entwürfen: in einem Schritt speichern und online stellen
                    topEls.pub = can('pages.publish') ? btn('Speichern & veröffentlichen', 'globe', () => { S.page.status = 'published'; save('Veröffentlicht'); }, 'btn-accent pb-hide-sm', 'Seite speichern und gleich online stellen') : null,
                ] : null,
                edit ? h('a', { class: 'icon-btn pb-hide-sm', href: PB.verwaltung, title: 'Zur Verwaltung', 'aria-label': 'Zur Verwaltung', onclick: async (e) => {
                    if (S.dirty) { e.preventDefault(); if (await confirmBox('Ungespeicherte Änderungen verwerfen und zur Verwaltung wechseln?', 'Verwerfen', true)) { S.dirty = false; location.href = PB.verwaltung; } }
                } }, icon('settings')) : null,
                h('button', { type: 'button', class: 'icon-btn', title: 'Hell/Dunkel umschalten', 'aria-label': 'Hell/Dunkel umschalten', onclick: () => {
                    const dark = document.documentElement.classList.toggle('dark');
                    try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) { /* egal */ }
                    syncPreviewTheme(dark);
                } }, icon('moon', 'ico i-moon'), icon('sun', 'ico i-sun')),
                h('button', { type: 'button', class: 'icon-btn', title: 'Abmelden', 'aria-label': 'Abmelden', onclick: async () => {
                    if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen gehen verloren. Trotzdem abmelden?', 'Abmelden', true))) return;
                    S.dirty = false; document.getElementById('logoutForm').submit();
                } }, icon('logout'))
            ));
        return bar;
    }
    /* Obere Leiste im Pagebuilder (Seite bearbeiten), drei Gruppen:
         links  – Seite, Status (Online/Entwurf), Speicher-Stand
         Mitte  – Rückgängig/Wiederholen, Gerät der Vorschau
         rechts – Ansehen, [Speichern | ▾ Online/Entwurf, Speichern & veröffentlichen, Versionen], ⋯ (Verwaltung, Animation,
                  Vorschau neu laden, Hell/Dunkel, Tipps, Abmelden) */
    function popMenu(anchor, items) {
        document.querySelectorAll('.pb-pop').forEach((x) => x.remove());
        const m = h('div', { class: 'pb-pop', role: 'menu' }, items.filter(Boolean).map((it) => it === '-' ? h('hr')
            : h('button', { type: 'button', role: 'menuitem', class: it.on ? 'is-on' : '', disabled: !!it.disabled, title: it.title || null, onclick: () => { m.remove(); it.fn(); } },
                icon(it.ico), h('span', null, it.label), it.note ? h('small', null, it.note) : null)));
        document.body.append(m);
        const r = anchor.getBoundingClientRect();
        m.style.top = Math.round(r.bottom + 6) + 'px';
        m.style.right = Math.max(8, Math.round(innerWidth - r.right)) + 'px';
        // schmale Fenster: nie links oder unten aus dem Bild
        if (m.getBoundingClientRect().left < 8) Object.assign(m.style, { left: '8px', right: '8px', minWidth: '0' });
        const over = m.getBoundingClientRect().bottom - (innerHeight - 8);
        if (over > 0) Object.assign(m.style, { maxHeight: (innerHeight - r.bottom - 20) + 'px', overflowY: 'auto' });
        const off = (e) => { if (!m.contains(e.target) && !anchor.contains(e.target)) { m.remove(); document.removeEventListener('pointerdown', off, true); } };
        setTimeout(() => document.addEventListener('pointerdown', off, true), 0);
        const esc = (e) => { if (e.key === 'Escape') { m.remove(); document.removeEventListener('keydown', esc); } };
        document.addEventListener('keydown', esc);
    }
    /* Symbol-Auswahl mit deutscher Suche (Navigation, Felder vom Typ „icon“). Name → 'Deutscher Name|weitere Suchwörter'.
       Reine Bedien-Symbole (ICON_HIDE) stehen nicht zur Wahl. */
    const ICON_DE = {
        home: 'Haus|Startseite Home Zuhause', camera: 'Kamera|Foto Fotografie Fotoapparat', blog: 'Zeitung|Blog News Artikel Beitrag',
        mail: 'Brief|E-Mail Mail Post Kontakt Nachricht', press: 'Warnung|Achtung Hinweis Presse Dreieck', lens: 'Lupe|Objektiv Suche Zoom',
        mic: 'Mikrofon|Ton Audio Podcast Sprache', tripod: 'Stativ|Kamera Aufbau', filter: 'Filter|Trichter Sortieren', box: 'Paket|Box Karton Versand Lieferung',
        code: 'Code|Programmieren Entwicklung HTML', link: 'Link|Verweis Extern Öffnen', pin: 'Ort|Standort Karte Adresse Pin Anfahrt',
        calendar: 'Kalender|Termin Datum Event Veranstaltung', user: 'Person|Benutzer Profil Konto Über uns', users: 'Personen|Team Gruppe Leute',
        arrow: 'Pfeil rechts|Weiter Vor', back: 'Pfeil links|Zurück', menu: 'Menü|Liste Striche Navigation', close: 'Schließen|Kreuz X',
        moon: 'Mond|Nacht Dunkel', sun: 'Sonne|Tag Hell Licht', share: 'Teilen|Verbreiten Social', copy: 'Kopieren|Doppelt', check: 'Haken|Fertig OK Erledigt',
        search: 'Suche|Lupe Finden', shield: 'Schild|Sicherheit Schutz Datenschutz', doc: 'Dokument|Seite Datei Text Blatt', image: 'Bild|Foto Galerie',
        star: 'Stern|Favorit Bewertung Highlight', bolt: 'Blitz|Energie Schnell Strom', clock: 'Uhr|Zeit Öffnungszeiten Dauer', phone: 'Telefon|Anruf Handy Kontakt',
        video: 'Video|Film Kamera Clip', globe: 'Weltkugel|Welt Internet Sprache Website', quote: 'Sprechblase|Zitat Kommentar Chat Bewertung',
        cursor: 'Mauszeiger|Klick Zeiger', text: 'Text|Absatz Zeilen', grid: 'Raster|Kacheln Übersicht Galerie', layers: 'Ebenen|Stapel Schichten',
        plus: 'Plus|Hinzufügen Neu', trash: 'Papierkorb|Löschen Mülleimer', up: 'Pfeil hoch|Oben', down: 'Pfeil runter|Unten', eye: 'Auge|Ansehen Sichtbar Vorschau',
        undo: 'Rückgängig|Zurück', redo: 'Wiederholen|Vor', save: 'Speichern|Sichern', desktop: 'Computer|Bildschirm Monitor PC', tablet: 'Tablet|iPad',
        mobile: 'Handy|Smartphone Mobil Telefon', settings: 'Zahnrad|Einstellungen Optionen', upload: 'Hochladen|Upload', download: 'Herunterladen|Download',
        car: 'Auto|Fahrzeug Motorsport Rennen Wagen', logout: 'Abmelden|Ausgang Logout', split: 'Spalten|Aufteilen Vergleich', login: 'Anmelden|Eingang Login',
        pencil: 'Stift|Bearbeiten Schreiben', duplicate: 'Duplizieren|Kopie', folder: 'Ordner|Gruppe Sammlung Kategorie', tag: 'Etikett|Tag Schlagwort Preis',
        lock: 'Schloss|Gesperrt Privat Passwort', sign: 'Unterschrift|Signieren Vertrag', flag: 'Flagge|Fahne Ziel Rennen Land Sprache',
        heart: 'Herz|Liebe Favorit Gefällt', music: 'Musik|Note Song Audio', briefcase: 'Koffer|Arbeit Business Jobs Karriere Portfolio',
        cart: 'Warenkorb|Shop Einkaufen Kaufen', trophy: 'Pokal|Sieg Gewinner Auszeichnung Erfolge', building: 'Gebäude|Firma Unternehmen Büro Studio',
        info: 'Info|Information Hinweis', dots: 'Punkte|Mehr Weiteres', keys: 'Tastatur|Tasten',
    };
    const ICON_HIDE = new Set(['indent', 'outdent', 'drag']);
    const iconName = (k) => (ICON_DE[k] || k).split('|')[0];
    const iconFold = (s) => String(s).toLowerCase().replace(/ä/g, 'a').replace(/ö/g, 'o').replace(/ü/g, 'u').replace(/ß/g, 'ss');
    function iconPick(cur, onPick) {
        let val = cur && PB.icons[cur] ? cur : 'doc';
        const face = () => [icon(val, 'gear-icon'), h('span', { class: 'pb-ipick-name' }, iconName(val)), icon('down', 'ico pb-ipick-caret')];
        const b = h('button', { type: 'button', class: 'pb-ipick', title: 'Symbol wählen', 'aria-haspopup': 'dialog', onclick: () => open() }, face());
        function open() {
            document.querySelectorAll('.pb-ipop').forEach((x) => x.remove());
            const keys = Object.keys(PB.icons).filter((k) => !ICON_HIDE.has(k)).sort((a, z) => iconName(a).localeCompare(iconName(z), 'de'));
            const grid = h('div', { class: 'pb-ipop-grid', role: 'listbox' });
            const q = h('input', { class: 'input', type: 'search', placeholder: 'Symbol suchen – z. B. Flagge, Kamera, Team …', 'aria-label': 'Symbol suchen' });
            const draw = () => {
                const t = iconFold(q.value.trim());
                const hits = keys.filter((k) => !t || iconFold(k + ' ' + (ICON_DE[k] || '')).includes(t));
                grid.replaceChildren(...(hits.length ? hits.map((k) => h('button', { type: 'button', role: 'option', class: k === val ? 'is-on' : '', 'aria-selected': k === val ? 'true' : 'false', title: iconName(k),
                    onclick: () => { val = k; b.replaceChildren(...face()); close(); onPick(k); b.focus(); } }, icon(k), h('span', null, iconName(k))))
                    : [h('div', { class: 'pb-ipop-empty' }, 'Kein Symbol gefunden')]));
            };
            q.addEventListener('input', draw);
            q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); const f = grid.querySelector('button'); if (f) f.click(); } });
            const m = h('div', { class: 'pb-ipop', role: 'dialog', 'aria-label': 'Symbol wählen' }, q, grid);
            document.body.append(m);
            draw();
            const r = b.getBoundingClientRect(), w = Math.min(360, innerWidth - 16);
            m.style.width = w + 'px';
            m.style.left = Math.max(8, Math.min(r.left, innerWidth - w - 8)) + 'px';
            const below = innerHeight - r.bottom - 14;
            if (below >= 260 || below >= r.top) { m.style.top = Math.round(r.bottom + 6) + 'px'; m.style.maxHeight = Math.max(200, below) + 'px'; }
            else { m.style.bottom = Math.round(innerHeight - r.top + 6) + 'px'; m.style.maxHeight = (r.top - 14) + 'px'; }
            q.focus();
            const on = grid.querySelector('.is-on'); if (on) on.scrollIntoView({ block: 'nearest' });
            const off = (e) => { if (!m.contains(e.target) && !b.contains(e.target)) close(); };
            const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); close(); b.focus(); } };
            function close() { m.remove(); document.removeEventListener('pointerdown', off, true); document.removeEventListener('keydown', esc, true); }
            setTimeout(() => document.addEventListener('pointerdown', off, true), 0);
            document.addEventListener('keydown', esc, true);
        }
        return b;
    }
    function editTopbar() {
        const pubOk = can('pages.publish');
        const devices = h('div', { class: 'pb-seg pb-top-dev', role: 'group', 'aria-label': 'Gerät der Vorschau' },
            [['desktop', 'Computer'], ['tablet', 'Tablet'], ['mobile', 'Handy']].map(([k, l]) =>
                h('button', { type: 'button', class: S.device === k ? 'is-active' : '', title: 'Vorschau: ' + l, 'aria-label': 'Vorschau: ' + l, onclick: (e) => {
                    S.device = k; if (stage) stage.dataset.device = k;
                    devices.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b === e.currentTarget));
                    setTimeout(pvPlace, 400);
                } }, icon(k))));
        const saveMenu = (e) => popMenu(e.currentTarget, [
            { ico: 'globe', label: 'Online – für alle sichtbar', note: S.page.status === 'published' ? 'aktuell' : '', on: S.page.status === 'published', disabled: !pubOk, title: pubOk ? null : 'Nur mit Recht „Veröffentlichen“', fn: () => setStatus('published') },
            { ico: 'lock', label: 'Entwurf – nur hier sichtbar', note: S.page.status !== 'published' ? 'aktuell' : '', on: S.page.status !== 'published', disabled: !pubOk, fn: () => setStatus('draft') },
            S.page.status !== 'published' && pubOk ? { ico: 'save', label: 'Speichern & veröffentlichen', fn: () => { S.page.status = 'published'; save('Veröffentlicht'); } } : null,
            '-',
            { ico: 'clock', label: 'Versionen – frühere Stände', disabled: !S.original, fn: () => versionsDialog() }]);
        const moreMenu = (e) => popMenu(e.currentTarget, [
            { ico: 'settings', label: 'Zur Verwaltung', fn: async () => {
                if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen verwerfen und zur Verwaltung wechseln?', 'Verwerfen', true))) return;
                S.dirty = false; location.href = PB.verwaltung;
            } },
            { ico: 'bolt', label: 'Animation in der Vorschau', note: previewAnim ? 'an' : 'aus', fn: () => {
                previewAnim = !previewAnim;
                try { localStorage.setItem('pb-preview-anim', previewAnim ? '1' : '0'); } catch (err) { /* egal */ }
                refreshPreview();
            } },
            { ico: 'redo', label: 'Vorschau neu laden', fn: () => refreshPreview() },
            { ico: document.documentElement.classList.contains('dark') ? 'sun' : 'moon', label: 'Hell / Dunkel umschalten', fn: () => {
                const dark = document.documentElement.classList.toggle('dark');
                try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (err) { /* egal */ }
                syncPreviewTheme(dark);
            } },
            { ico: 'info', label: 'Tipp zur Vorschau wieder zeigen', fn: () => { try { localStorage.removeItem('pb-tip-pv'); } catch (err) { /* egal */ } pvTip(true); } },
            '-',
            { ico: 'logout', label: 'Abmelden', fn: async () => {
                if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen gehen verloren. Trotzdem abmelden?', 'Abmelden', true))) return;
                S.dirty = false; document.getElementById('logoutForm').submit();
            } }]);
        return h('header', { class: 'pb-top is-edit' },
            h('div', { class: 'pb-top-page' },
                h('a', { class: 'brand pb-top-logo', href: PB.pagebuilder, title: 'Zur Seitenübersicht', onclick: (e) => { e.preventDefault(); showList(); } },
                    h('span', { class: 'brand-logo' }, h('img', { src: PB.logo, alt: '', width: '96', height: '42' }))),
                iconBtn('back', 'Zur Seitenübersicht', showList),
                topEls.title = h('div', { class: 'pb-top-title' }),
                topEls.status = h('span', { class: 'pb-top-status' }),
                topEls.dirty = h('span', { class: 'pb-dirty', title: 'Ungespeicherte Änderungen' }),
                topEls.state = h('span', { class: 'pb-savestate' })),
            h('div', { class: 'pb-top-mid' },
                topEls.undo = iconBtn('undo', 'Rückgängig (Strg+Z)', undo),
                topEls.redo = iconBtn('redo', 'Wiederholen (Strg+Y)', redo),
                h('span', { class: 'pb-top-sep' }),
                devices),
            h('div', { class: 'pb-top-actions' },
                topEls.view = h('a', { class: 'btn btn-ghost', target: '_blank', rel: 'noopener', title: 'Seite auf der Website ansehen' }, icon('eye'), h('span', { class: 'pb-hide-sm' }, 'Ansehen')),
                h('div', { class: 'pb-savebtns' },
                    topEls.save = btn('Speichern', 'save', () => save(), 'btn-primary', 'Speichern (Strg+S)'),
                    topEls.saveMore = h('button', { type: 'button', class: 'btn btn-primary pb-savebtns-more', title: 'Online / Entwurf, Versionen', 'aria-label': 'Online / Entwurf, Versionen', onclick: saveMenu }, icon('down'))),
                h('button', { type: 'button', class: 'pb-ibtn pb-top-more', title: 'Mehr', 'aria-label': 'Mehr', onclick: moreMenu }, icon('dots'))));
    }
    function updateTop() {
        if (S.view !== 'edit' || !topEls.title) return;
        topEls.title.replaceChildren(h('b', null, S.page.title || 'Ohne Titel'), h('span', { class: 'mono' }, '/' + (S.page.slug || '')));
        topEls.dirty.hidden = !S.dirty;
        topEls.undo.disabled = S.hi <= 0 && JSON.stringify(S.page) === S.hist[S.hi];
        topEls.redo.disabled = S.hi >= S.hist.length - 1;
        if (topEls.status.classList.contains('pb-top-status')) {   // neue Leiste: Status als Kennzeichen am Titel
            const pub = S.page.status === 'published';
            topEls.status.textContent = pub ? 'Online' : 'Entwurf';
            topEls.status.classList.toggle('is-live', pub);
        } else {
            topEls.status.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b.dataset.s === S.page.status));
            topEls.status.dataset.state = S.page.status;
        }
        topEls.view.href = PB.site + pageRoute(S.original);
        topEls.save.classList.toggle('is-dirty', S.dirty);
        if (topEls.saveMore) topEls.saveMore.classList.toggle('is-dirty', S.dirty);
        // Zähler: Schritte im Verlauf seit dem letzten Speichern (Tippen wird zusammengefasst)
        const n = S.dirty ? Math.max(1, S.hi - (S.savedHi ?? 0)) : 0;
        topEls.state.textContent = n ? n + ' ungespeicherte Änderung' + (n === 1 ? '' : 'en') : S.original ? 'Gespeichert' : 'Neue Seite';
        topEls.state.classList.toggle('is-dirty', !!n);
        if (topEls.pub) topEls.pub.hidden = S.page.status === 'published';
        if (topEls.vers) topEls.vers.disabled = !S.original;
    }
    /* Versionen: jeder Speichern-Vorgang legt auf dem Server einen Stand an (inc/pages.php → pb_version_add, letzte 30).
       „Wiederherstellen“ lädt den Stand in den Editor (Adresse und Status bleiben) – Speichern übernimmt ihn. */
    async function versionsDialog() {
        if (!S.original) return;
        const body = h('div', { class: 'pb-vers' }, h('p', { class: 'hint' }, 'Lädt …'));
        const m = modal('Versionen – ' + (S.page.title || S.original), body, [btn('Schließen', 'close', () => m.close(), 'btn-ghost')], { cls: 'pb-modal-sm' });
        let list;
        try { list = (await api('versions', { query: '&slug=' + encodeURIComponent(S.original) })).versions; } catch (e) { body.replaceChildren(h('p', { class: 'hint' }, e.message)); return; }
        const when = (s) => { const d = new Date(s.replace(' ', 'T')), t = new Date(); const same = d.toDateString() === t.toDateString();
            const y = new Date(t); y.setDate(t.getDate() - 1);
            return (same ? 'Heute' : d.toDateString() === y.toDateString() ? 'Gestern' : d.toLocaleDateString('de-DE')) + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }); };
        if (!list.length) { body.replaceChildren(h('p', { class: 'hint' }, 'Noch keine gespeicherten Stände – ab dem nächsten Speichern erscheinen sie hier.')); return; }
        body.replaceChildren(h('p', { class: 'hint' }, 'Die letzten ' + list.length + ' gespeicherten Stände. Wiederherstellen lädt den Stand in den Editor – erst Speichern übernimmt ihn.'),
            ...list.map((v, i) => h('div', { class: 'pb-vers-row' + (i === 0 ? ' is-cur' : '') },
                h('span', { class: 'pb-vers-t' }, h('b', null, when(v.at)), h('small', null, [i === 0 ? 'Aktueller Stand' : v.note, v.user, v.blocks + ' Baustein' + (v.blocks === 1 ? '' : 'e'), v.status === 'published' ? 'online' : 'Entwurf'].filter(Boolean).join(' · '))),
                i === 0 ? h('span', { class: 'pb-chip is-ok' }, 'aktuell') : btn('Wiederherstellen', 'undo', async () => {
                    if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen gehen dabei verloren. Stand von ' + when(v.at) + ' laden?', 'Laden', true))) return;
                    try {
                        const r = await api('version', { query: '&slug=' + encodeURIComponent(S.original) + '&id=' + v.id });
                        const keep = { slug: S.page.slug, status: S.page.status, created: S.page.created, passHash: S.page.passHash };
                        pushHistory();
                        S.page = Object.assign(r.page, keep);
                        S.open = new Set(); S.selected = -1; S.saveNote = 'Version wiederhergestellt';
                        m.close(); changed(true);
                        toast('Stand von ' + when(v.at) + ' geladen – Speichern übernimmt ihn (Strg+Z macht es rückgängig)');
                    } catch (e) { toast(e.message, 'err'); }
                }, 'btn-ghost pb-sm'))));
    }
    function setStatus(s) {
        if (S.page.status === s) return;
        if (!can('pages.publish')) { toast('Veröffentlichen ist für deinen Zugang nicht freigeschaltet – ein Administrator kann die Seite online stellen.', 'err'); return; }
        S.page.status = s;
        changed(false);
        toast(s === 'published' ? 'Wird beim Speichern veröffentlicht' : 'Wird beim Speichern als Entwurf gespeichert');
    }

    /* ---------- Speichern ---------- */
    let saving = false;
    async function save(note) {
        if (saving) return;
        saving = true; topEls.save.disabled = true;
        try {
            // Notiz für „Versionen“: ausdrücklich übergeben (Veröffentlichen / Wiederherstellen) oder einfach „Gespeichert“
            const r = await api('save', { body: { page: S.page, original: S.original, note: typeof note === 'string' ? note : S.saveNote || 'Gespeichert',
                footerOrder: Array.isArray(S.page._footerOrder) ? S.page._footerOrder : undefined } });
            S.saveNote = '';
            // Fußzeile umsortiert: neue Positionen der übrigen Seiten übernehmen (Liste im Reiter „Seite“)
            if (r.footerOrders) {
                (S.pages || []).forEach((x) => { if (x.slug in r.footerOrders) x.menuOrder = r.footerOrders[x.slug]; });
                S.page.menuOrder = r.page.menuOrder; delete S.page._footerOrder;
            }
            const slugChanged = r.page.slug !== S.original;
            S.page.slug = r.page.slug; S.page.updated = r.page.updated; S.page.created = r.page.created;
            const hadPass = 'passNew' in S.page || 'passOn' in S.page;
            S.page.passHash = r.page.passHash || ''; delete S.page.passNew; delete S.page.passOn;   // Passwort nur als Hash behalten
            if (hadPass && S.tab === 'page') setTimeout(renderSide, 0);
            S.original = r.page.slug; S.dirty = false;
            pushHistory(); S.savedHi = S.hi;   // Zähler „ungespeicherte Änderungen“ ab hier
            history.replaceState(null, '', '?seite=' + encodeURIComponent(S.original));
            toast(S.page.status === 'published' ? 'Gespeichert und online' : 'Als Entwurf gespeichert');
            if (slugChanged && S.tab === 'page') renderSide();
            updateTop();
        } catch (e) {
            toast(e.message, 'err');
            if (e.field === 'slug') { S.tab = 'page'; S.pset = 'general'; renderSide(); const f = side.querySelector('[data-key=slug]'); if (f) f.focus(); }
        } finally { saving = false; topEls.save.disabled = false; }
    }

    /* ---------- Tastatur ---------- */
    document.addEventListener('keydown', (e) => {
        const mod = e.ctrlKey || e.metaKey;
        const k = (e.key || '').toLowerCase();
        if (S.view === 'collection' && mod && k === 's' && !document.querySelector('.pb-backdrop')) { e.preventDefault(); if (S.col && S.col.cur) saveEntry(); return; }
        if (S.view === 'settings' && mod && k === 's' && !document.querySelector('.pb-backdrop')) { e.preventDefault(); if (S.set.group !== 'konto') saveSettings(); return; }
        if (S.view !== 'edit' || document.querySelector('.pb-backdrop')) return;
        if (!mod) return;
        if (k === 's') { e.preventDefault(); save(); return; }
        const ae = document.activeElement;
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName) || ae.isContentEditable;   // auch Rich-Text-Felder
        if (typing) return;  // im Textfeld: Rückgängig des Browsers (nur der Text, nicht der ganze Baustein)
        if (k === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
        else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); redo(); }
    });

    /* ---------- Seitenleiste ---------- */
    function renderSide() {
        if (!side) return;
        const scroll = side.querySelector('.pb-side-body') ? side.querySelector('.pb-side-body').scrollTop : 0;
        if (!['blocks', 'add', 'page', 'help'].includes(S.tab)) S.tab = 'blocks';
        app.querySelectorAll('.pb-rail [data-tab]').forEach((b) => {
            const on = !S.sideOff && b.dataset.tab === S.tab;
            b.classList.toggle('is-active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        const head = (title, n, extra) => h('div', { class: 'pb-side-head' }, h('b', null, title), n != null ? h('i', null, String(n)) : null, extra || null);
        side.classList.remove('is-blocks', 'is-add');
        if (S.tab === 'blocks') {
            // Bausteine dieser Seite: kompakte Zeilen über die ganze Höhe, unten „Baustein hinzufügen“
            const body = h('div', { class: 'pb-side-body pb-bl-scroll' }, blockList());
            side.replaceChildren(head('Bausteine', S.page.blocks.length), body,
                h('div', { class: 'pb-side-foot' }, btn('Baustein hinzufügen', 'plus', () => railGo('add'), 'btn-ghost')));
            side.classList.add('is-blocks');
            body.scrollTop = scroll;
        } else if (S.tab === 'add') {
            // Hinzufügen: Suche, Kategorien, Liste – Klick = unter dem gewählten Baustein, ziehen = in die Vorschau (oder Liste) an die Stelle
            side.replaceChildren(head('Hinzufügen', null, iconBtn('close', 'Zurück zu den Bausteinen', () => { S.tab = 'blocks'; renderSide(); })), ...addPanel());
            side.classList.add('is-add');
        } else if (S.tab === 'help') {
            const keys = [['Strg + S', 'Speichern'], ['Strg + Z / Strg + Y', 'Rückgängig / Wiederholen'], ['Esc', 'Einstellungen schließen · Text: Änderung verwerfen'], ['Enter', 'Text in der Vorschau übernehmen']];
            const tips = [['Klick auf einen Baustein', 'auswählen und Einstellungen rechts öffnen'], ['Klick auf einen Text', 'direkt in der Vorschau tippen'], ['Kante zwischen Bausteinen', '„+“ fügt dort einen Baustein ein'],
                ['Griff ⠿ an der Werkzeugleiste', 'Baustein in der Vorschau verschieben'], ['Aus „Hinzufügen“ ziehen', 'in der Vorschau an die gewünschte Stelle ablegen'], ['Symbol noch einmal klicken', 'Spalte zuklappen – mehr Platz für die Vorschau']];
            const row = ([k, l]) => h('div', { class: 'pb-help-row' }, h('kbd', null, k), h('span', null, l));
            side.replaceChildren(head('Hilfe'), h('div', { class: 'pb-side-body' },
                h('p', { class: 'pb-side-sec' }, 'Tastenkürzel'), h('div', { class: 'pb-help' }, keys.map(row)),
                h('p', { class: 'pb-side-sec' }, 'In der Vorschau'), h('div', { class: 'pb-help' }, tips.map(row))));
        } else {
            const body = h('div', { class: 'pb-side-body' }, pageSettings());
            side.replaceChildren(head('Seite'), body);
            body.scrollTop = scroll;
        }
        syncBlockWin();
    }
    /* Hinzufügen (Spalte): Suche, Kategorien als Chips, Liste mit Skizze, Name und Beschreibung.
       Zeile ziehen → in die Vorschau (Einfügelinie) oder in die Liste ablegen · Klick → unter dem gewählten Baustein */
    let ADD_CAT = 'all';
    function addPanel() {
        const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const cats = palCats();
        const search = h('input', { class: 'input pb-add-search', type: 'search', placeholder: 'Baustein suchen …', 'aria-label': 'Baustein suchen', value: DOCK_Q, autocomplete: 'off' });
        const chips = h('div', { class: 'pb-add-cats', role: 'group', 'aria-label': 'Kategorie' });
        const list = h('div', { class: 'pb-side-body pb-add-list' });
        const row = (t) => {
            const el = h('button', { type: 'button', class: 'pb-add-row', 'data-type': t, title: 'Ziehen: in der Vorschau an die Stelle ablegen · Klick: unter dem gewählten Baustein einfügen' },
                blockThumb(t), h('span', { class: 'pb-add-txt' }, h('b', null, BLOCKS[t].label), h('small', null, BLOCKS[t].desc)), h('span', { class: 'pb-add-plus' }, icon('plus')));
            el.addEventListener('pointerdown', (e) => pbDragPress(e, { kind: 'new', type: t, src: el }));
            el.addEventListener('click', () => { if (pbDrag.suppressClick) return; addBlockAt(t, S.selected >= 0 ? S.selected + 1 : S.page.blocks.length); });
            return el;
        };
        const draw = () => {
            chips.replaceChildren(...[['all', 'Alle']].concat(cats.map((c) => [c[0], c[1].split(/ [&+] | /)[0]])).map(([k, l]) =>
                h('button', { type: 'button', class: ADD_CAT === k ? 'is-active' : '', 'aria-pressed': ADD_CAT === k ? 'true' : 'false', onclick: () => { ADD_CAT = k; draw(); list.scrollTop = 0; } }, l)));
            const q = norm(DOCK_Q.trim()), secs = [];
            cats.forEach(([k, name, types]) => {
                if (ADD_CAT !== 'all' && ADD_CAT !== k && !q) return;
                const hits = q ? types.filter((t) => { const s = norm(BLOCKS[t].label + ' ' + BLOCKS[t].desc + ' ' + (PAL_WORDS[t] || '') + ' ' + t); return q.split(/\s+/).every((w) => s.includes(w)); }) : types;
                if (hits.length) secs.push(h('p', { class: 'pb-dock-cat' }, name), ...hits.map(row));
            });
            list.replaceChildren(...(secs.length ? secs : [h('p', { class: 'hint' }, 'Kein Baustein gefunden.')]));
        };
        search.addEventListener('input', () => { DOCK_Q = search.value; draw(); });
        draw();
        return [h('div', { class: 'pb-add-top' }, search, chips), list,
            h('p', { class: 'pb-add-hint' }, icon('info'), h('span', null, 'Tipp: in die Vorschau ziehen, um die Stelle genau zu bestimmen.'))];
    }

    /* ---------- Bausteinliste ---------- */
    function blockList() {
        const list = h('div', { class: 'pb-blocks' });
        const blocks = S.page.blocks;
        if (!blocks.length) {
            list.append(h('div', { class: 'pb-empty' }, icon('layers'), h('span', null, 'Noch keine Bausteine'),
                h('small', { class: 'hint', style: 'text-transform:none;letter-spacing:0;font-family:var(--sp-font);font-weight:400' }, 'Klicke unten auf einen Baustein oder ziehe ihn hierher bzw. in die Vorschau.')));
        }
        blocks.forEach((b, i) => {
            list.append(insertLine(i));
            list.append(blockCard(b, i));
        });
        return list;
    }
    function insertLine(i) {
        return h('div', { class: 'pb-insert' }, h('button', { type: 'button', title: 'Hier einen Baustein einfügen', 'aria-label': 'Hier einen Baustein einfügen', onclick: () => palette(i) }, icon('plus')));
    }

    // Eigener Name (Baustein-Fenster → Titel): ersetzt in der Liste den Typ, der Typ rückt in die Unterzeile
    const blockLabel = (b) => b.name || BLOCKS[b.type].label;
    const listSub = (b) => { const s = summary(b); return b.name ? BLOCKS[b.type].label + (s ? ' · ' + s : '') : s; };
    function syncListName(b) {
        const t = side && side.querySelector('.pb-block[data-id="' + b.id + '"] .pb-block-title');
        if (!t) return;
        const nm = t.querySelector('.pb-block-name'), sm = t.querySelector('small');
        if (nm) { nm.textContent = blockLabel(b); nm.classList.toggle('is-own', !!b.name); }
        if (sm) sm.textContent = listSub(b);
    }
    function summary(b) {
        const d = b.data;
        if (b.type === 'post') {   // Blogbeitrag: welche Teile
            const parts = [['meta', 'Kopf'], ['gallery', 'Bilder'], ['share', 'Teilen'], ['more', 'Weitere']].filter(([k]) => d[k]).map(([, l]) => l);
            return (d.post ? d.post + ' · ' : '') + (parts.join(' · ') || 'nichts ausgewählt');
        }
        if (b.type === 'empty') return d.mode === 'hide' ? 'wird auf der Website ausgeblendet' : d.clear === false ? 'bleibt leer (Fläche der Gruppe)' : 'bleibt leer (durchsichtig)';
        if (isGroup(b)) {   // Gruppe: Bausteine darin
            const s = grpKids(b).map((c) => (BLOCKS[c.type] ? c.name || BLOCKS[c.type].label : '')).filter(Boolean).join(' · ');
            return 'Gruppe' + (s ? ': ' + s : ' (leer)');
        }
        if (b.type === 'buttons' && Array.isArray(d.items)) {   // Button: Beschriftungen statt „1 Einträge“
            const s = d.items.map((x) => x.label).filter(Boolean).join(' · ');
            return s.length > 48 ? s.slice(0, 46) + '…' : s;
        }
        const t = d.name || d.title || d.text || d.tag || d.kicker || d.caption || d.author || (b.type === 'html' && d.html ? String(d.html).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ') : '') || '';
        let s = String(t).replace(/[*#\[\]()]/g, '').trim();
        if (!s && Array.isArray(d.images)) s = d.images.length + ' Bilder';
        if (!s && Array.isArray(d.items)) s = d.items.length + ' Einträge';
        return s.length > 48 ? s.slice(0, 46) + '…' : s;
    }

    /* Baustein-Menü: Reiter „Inhalt“ | „Design“ je Baustein (Zähler = geänderte Design-Werte). Inhalt: wichtige Felder zuerst,
       Optionales unter „Weitere Optionen“. Design in Gruppen (Farben · Text · Layout · Sichtbarkeit) mit Schaltflächen und
       Farbfeldern statt langer Auswahllisten; Schriftarten und px-Werte unter „Feinjustierung“. Gespeichert wird in b.data / b.design. */
    const PBC_TAB = new Map();     // Baustein-ID → 'content' | 'design'
    const PBC_MORE = new Set();    // Baustein-IDs mit geöffneten „Weitere Optionen“
    const PBC_FINE = new Set();    // Baustein-IDs mit geöffneter Feinjustierung

    // Kurze Beschriftungen für Schaltflächen (die langen stehen als Tooltip dran)
    const PBC_SHORT = {
        textColor: { default: 'Standard', accent: 'Akzent', light: 'Hell', dark: 'Dunkel', mute: 'Grau', custom: 'Eigene' },
        bg: { default: 'Kasten', none: 'Ohne', accent: 'Akzent', dark: 'Dunkel', light: 'Hell', custom: 'Eigene' },
        mediaBg: { default: 'Dunkel', none: 'Transparent' },
        align: { default: 'Std.', left: 'Links', center: 'Mitte', right: 'Rechts' },
        size: { default: 'Std.', s: 'S', l: 'L', xl: 'XL' },
        pad: { default: 'Std.', s: 'Kompakt', l: 'Großzügig' },
        space: { default: 'Std.', s: 'Mehr', l: 'Viel mehr' },
        width: { default: 'Voll', wide: 'Schmaler', narrow: 'Schmal' },
        scale: { default: '100 %', p80: '80 %', p90: '90 %', p110: '110 %', p125: '125 %' },
        imgH: { default: 'Auto', s: 'Klein', m: 'Mittel', l: 'Groß' },
        radius: { default: 'Std.', square: 'Eckig', round: 'Rund' },
        deco: { default: 'An', off: 'Aus' },
        show: { default: 'Überall', desktop: 'Computer', mobile: 'Handy' },
        animDelay: { default: 'Keine', 150: '0,15 s', 300: '0,3 s', 600: '0,6 s' },
        animOnce: { default: 'Einmal', always: 'Jedes Mal' },
    };
    // Vorschau-Farbe der Farbfelder
    const PBC_DOT = { default: '', accent: 'var(--sp-accent)', light: '#f4f5f7', dark: '#131417', mute: '#8a8e97', none: 'transparent' };
    const PBC_GROUPS = [
        ['Farben', 'Text- und Hintergrundfarbe', ['textColor', 'textCustom', 'bg', 'bgCustom', 'mediaBg']],
        ['Text', 'Ausrichtung und Größe', ['align', 'size'], ['fontHead', 'fontText', 'textPx', 'headPx']],
        // 5. Eintrag: Untertitel der Feinjustierung (Standard: Schriftart, Größe in px)
        ['Größe', 'Gesamtgröße, Bilder, Breite', ['scale', 'imgH'], ['scalePct', 'imgPx', 'maxPx'], 'Größe in %, Bildhöhe und Breite in px'],
        ['Layout', 'Breite, Abstände, Ecken', ['width', 'pad', 'space', 'radius', 'deco']],
        ['Sichtbarkeit', 'Auf welchen Geräten', ['show']],
        ['Einblenden', 'Effekt beim Hereinscrollen', ['anim', 'animDelay', 'animOnce']],
    ];
    // Schriftarten je Baustein: CSS-Familie für die Schriftprobe (wie PB_FONT_VARS in inc/blocks.php; „f:Name“ = eigene Schrift aus fonts/)
    const PBC_FONTS = { sans: 'var(--sp-font)', wide: 'var(--sp-font-wide)', mono: 'var(--sp-font-mono)', barlow: '"Barlow"', inter: '"Inter"', jetbrains: '"JetBrains Mono", monospace' };
    const PBC_FONT_CSS = (v) => {
        // lokale Schriften (assets/css/fonts.css) einmal laden, damit die Probe stimmt
        if (!document.getElementById('sp-fonts-css') && window.PB && PB.site) document.head.append(h('link', { id: 'sp-fonts-css', rel: 'stylesheet', href: PB.site + 'assets/css/fonts.css' }));
        return PBC_FONTS[v] || (String(v).startsWith('f:') ? '"' + String(v).slice(2).replace(/"/g, '') + '"' : '');
    };
    /* Welche Design-Einstellung wirkt bei welchem Baustein? (sonst ausgeblendet statt wirkungslos)
       · mediaBg: nur bei Bausteinen mit Bildflächen (CSS .pb-d.mb-none in site.css)
       · bg/deco/pad/radius: wirken nur auf einen Kasten (.panel) – Abschnittstitel/Laufschrift/HTML nur mit Glas-Kasten,
         Abstand/Hinweis-Box nie; Showreel hat einen eigenen, festen Hintergrund; farbige Aufrufe (CTA) ebenso */
    const DS_MEDIA = new Set(['hero', 'content', 'split', 'splitvideo', 'image', 'gallery', 'cards', 'latest', 'video', 'portfolio', 'row', 'grid',
        'instagram', 'post', 'team', 'slider', 'beforeafter', 'baslides', 'bento', 'loupe', 'polaroid']);
    // Bausteine mit Bildfläche, die in einer Gruppe stehen können (CSS .pb-d.mb-none in site.css)
    const DS_MEDIA_GRP = new Set(['image', 'video', 'loupe', 'split', 'slider', 'beforeafter', 'polaroid']);
    function designApplies(b, key) {
        const t = b.type, d = b.data || {};
        const panelOn = t === 'heading' || t === 'html' || t === 'buttons' ? d.frame === 'panel' : t === 'marquee' ? !!d.frame : !['spacer', 'notice', 'popup'].includes(t);
        // Gruppe: nur, wenn ein Baustein mit Bildfläche darin ist (sonst hätte „Transparent“ nichts zum Umschalten)
        if (key === 'mediaBg') return t === 'row' && d.mode === 'blocks' ? (Array.isArray(d.blocks) && d.blocks.some((c) => c && DS_MEDIA_GRP.has(c.type))) : DS_MEDIA.has(t);
        if (['bg', 'bgCustom'].includes(key) && ['none', 'bare'].includes((b.design || {}).mediaBg)) return false;   // „Transparent“ nimmt den Kasten selbst weg
        if (['bg', 'bgCustom', 'deco'].includes(key)) return panelOn && t !== 'reel' && !(t === 'cta' && (d.style || 'plain') !== 'plain');
        if (['pad', 'radius'].includes(key)) return panelOn;
        if (key === 'textColor' || key === 'textCustom') return t !== 'reel';
        return true;
    }
    /* showIf: [Feld, Wert] · [Feld, [Wert, …]] · [Feld, '!Wert'] (alles außer) – für Baustein- und Listenfelder */
    function showIfOk(f, data) {
        if (!f.showIf) return true;
        const v = data[f.showIf[0]], want = f.showIf[1];
        if (Array.isArray(want)) return want.includes(String(v ?? ''));
        if (typeof want === 'string' && want.startsWith('!')) return String(v ?? '') !== want.slice(1);
        return v === want;
    }
    // Felder, die eher selten gebraucht werden → „Weitere Optionen“
    // main: true gewinnt immer (Feld bleibt trotz Checkbox/„optional“ im Hauptbereich)
    const PBC_isMore = (f) => !f.main && (f.type === 'checkbox' || /optional|bildnachweis|alternativtext|nur für suchmaschinen/i.test(f.label || ''));

    function compactBody(b, def, ctx) {
        const { onSummary } = ctx;
        // ältere Bausteine kennen später ergänzte Felder nicht → Standardwert eintragen (wie die Website), damit Editor und
        // Ausgabe dasselbe zeigen und der Wert bearbeitet bzw. gelöscht werden kann
        if (!b.data || typeof b.data !== 'object') b.data = {};
        def.fields.forEach((f) => { if (!(f.key in b.data)) b.data[f.key] = f.type === 'list' ? [] : clone(f.default); });
        const ds = b.design && typeof b.design === 'object' && !Array.isArray(b.design) ? b.design : (b.design = {});
        const all = (window.PB && PB.design) || [];
        const FD = Object.fromEntries(all.map((f) => [f.key, f]));
        const isSet = (f) => (f.type === 'select' && ds[f.key] && ds[f.key] !== 'default') || (f.type === 'number' && ds[f.key] !== undefined && ds[f.key] !== '');
        const count = () => all.filter(isSet).length;

        const body = h('div', { class: 'pb-block-body pbc' });
        const pane = h('div', { class: 'pbc-pane' });
        const badge = h('i', { class: 'pbc-badge' });
        const tabBtn = (k, ico, label, extra) => h('button', { type: 'button', role: 'tab', 'data-k': k, onclick: () => { PBC_TAB.set(b.id, k); draw(); } }, icon(ico), label, extra || null);
        const tabs = h('div', { class: 'pbc-tabs', role: 'tablist' }, tabBtn('content', 'text', 'Inhalt'), tabBtn('design', 'settings', 'Aussehen', badge));

        // Design-Wert setzen: „Standard“ = Wert entfernen (gespeichert werden nur Abweichungen)
        const setDs = (k, v) => { if (v === 'default' || v === '' || v == null) delete ds[k]; else ds[k] = v; changed(false); draw(); };

        function seg(f) {
            const cur = ds[f.key] || 'default', labels = PBC_SHORT[f.key] || {};
            return h('div', { class: 'pb-tri pbc-seg', role: 'group', 'aria-label': f.label },
                Object.entries(f.options).map(([v, l]) => h('button', { type: 'button', class: v === cur ? 'is-active' : '', title: l, 'aria-pressed': v === cur ? 'true' : 'false',
                    onclick: () => setDs(f.key, v) }, labels[v] || String(l).replace(/ …$/, ''))));
        }
        function swatches(f, customKey) {
            const cur = ds[f.key] || 'default', labels = PBC_SHORT[f.key] || {};
            const row = h('div', { class: 'pbc-swatches', role: 'group', 'aria-label': f.label },
                Object.entries(f.options).map(([v, l]) => h('button', { type: 'button', class: 'pbc-sw' + (v === cur ? ' is-active' : ''), title: l, 'aria-pressed': v === cur ? 'true' : 'false',
                    onclick: () => setDs(f.key, v) },
                    h('span', { class: 'pbc-dot is-' + v, style: v === 'custom' ? 'background:' + (ds[customKey] || FD[customKey].default) : PBC_DOT[v] ? 'background:' + PBC_DOT[v] : null }),
                    h('small', null, labels[v] || l))));
            if (cur !== 'custom') return row;
            const cf = FD[customKey];
            return [row, h('div', { class: 'pbc-custom' },
                h('input', { type: 'color', class: 'pb-color-input', value: ds[customKey] || cf.default, 'aria-label': cf.label, oninput: (e) => { ds[customKey] = e.target.value; changed(false); } }),
                Object.entries(cf.options || {}).map(([hex, name]) => h('button', { type: 'button', class: 'pb-swatch' + (ds[customKey] === hex ? ' is-active' : ''), title: name, style: 'background:' + hex,
                    onclick: () => setDs(customKey, hex) })))];
        }
        const row = (label, ctrl) => h('div', { class: 'pbc-row' }, h('span', { class: 'pbc-label' }, label), ctrl);
        const control = (f) => {
            if (!f || (f.showIf && ds[f.showIf[0]] !== f.showIf[1]) || !designApplies(b, f.key)) return null;
            if (f.key === 'textColor') return row('Text', swatches(f, 'textCustom'));
            if (f.key === 'bg') return row('Hintergrund', swatches(f, 'bgCustom'));
            if (f.key === 'textCustom' || f.key === 'bgCustom') return null;   // steckt in den Farbfeldern
            if (f.type === 'select' && !f.fonts && Object.keys(f.options).length <= 5) return row(f.label.replace(/ \(.*\)$/, ''), seg(f));
            if (f.fonts) {   // Schriftart (Überschrift/Text): Auswahl + Schriftprobe in der gewählten Schrift
                const demo = h('span', { class: 'pbc-font-demo', title: 'Schriftprobe' });
                const show = (v) => { const fam = PBC_FONT_CSS(v); demo.style.fontFamily = fam || ''; demo.textContent = !v || v === 'default' ? 'Standard-Schrift des Bausteins' : 'Aa Zz · Schriftprobe 123'; };
                const el = field(f, ds, null, b.id + ':design:' + f.key), sel = el.querySelector('select');
                if (sel) sel.addEventListener('change', () => show(sel.value));
                show(ds[f.key] || 'default');
                return h('div', { class: 'pbc-plain pbc-font' }, el, demo);
            }
            return h('div', { class: 'pbc-plain' }, field(f, ds, null, b.id + ':design:' + f.key));   // z. B. Schriftarten, px-Werte
        };

        function designPane() {
            const used = new Set();
            const groups = PBC_GROUPS.map(([title, sub, keys, fine, fineSub]) => {
                keys.concat(fine || []).forEach((k) => used.add(k));
                const fs = keys.map((k) => FD[k]).filter(Boolean);
                const n = fs.concat((fine || []).map((k) => FD[k]).filter(Boolean)).filter(isSet).length;
                const kids = fs.map(control).filter(Boolean);
                // Baustein-Felder, die ins Design gehören (designOnly, z. B. Glas-Effekt des Abschnittstitels): bei „Farben“ zeigen
                // Baustein in einer Gruppe: Hintergrund der Gruppe gilt auch hier, solange er keinen eigenen hat
                const pbg = ctx.parent && ctx.parent.design && ctx.parent.design.bg;
                if (title === 'Farben' && pbg && (!ds.bg || ds.bg === 'default')) kids.unshift(h('p', { class: 'hint pbc-hint pbc-inherit' }, icon('info'),
                    h('span', null, 'Übernimmt den Hintergrund der Gruppe: „' + ((PBC_SHORT.bg || {})[pbg] || pbg) + '“. Eine eigene Wahl hier gilt nur für diesen Baustein.')));
                if (title === 'Farben') def.fields.filter((f) => f.designOnly).forEach((f) => {
                    const opts = f.type === 'checkbox' ? { '': 'Transparent', '1': 'Glas' } : f.options;
                    const cur = f.type === 'checkbox' ? (b.data[f.key] ? '1' : '') : String(b.data[f.key] ?? f.default);
                    kids.unshift(row(f.label.replace(/ \(.*\)$/, ''), h('div', { class: 'pb-tri pbc-seg', role: 'group', 'aria-label': f.label },
                        Object.entries(opts).map(([v, l]) => h('button', { type: 'button', class: v === cur ? 'is-active' : '', 'aria-pressed': v === cur ? 'true' : 'false', title: l,
                            onclick: () => { b.data[f.key] = f.type === 'checkbox' ? v === '1' : v; if (onSummary) onSummary(); changed(false); draw(); } }, String(l).replace(/ \(.*\)$/, ''))))));
                });
                if (!kids.length) return null;
                if (fine && fine.some((k) => FD[k])) {
                    const fk = b.id + ':' + title, open = PBC_FINE.has(fk);   // je Gruppe eigener Merker (Text / Größe)
                    kids.push(h('button', { type: 'button', class: 'pbc-fine', 'aria-expanded': open ? 'true' : 'false', onclick: () => { if (open) PBC_FINE.delete(fk); else PBC_FINE.add(fk); draw(); } },
                        icon('down', 'pbc-fine-ico'), 'Feinjustierung', h('small', null, fineSub || 'Schriftart, Größe in px')));
                    if (open) kids.push(h('div', { class: 'pbc-fine-body' }, fine.map((k) => control(FD[k])),
                        h('p', { class: 'hint pbc-hint' }, title === 'Text'
                            ? 'Eigene Schriften: Schriftdateien (.woff2, .woff, .ttf, .otf) in den Ordner „fonts“ der Website legen, z. B. Montserrat-Regular.woff2 – nach dem Neuladen stehen sie unter „Schriftart“ zur Wahl.'
                            : 'Gesamtgröße verkleinert bzw. vergrößert Schrift, Abstände und Knöpfe gemeinsam. Zu hohe Bilder werden mittig zugeschnitten.')));
                }
                return h('section', { class: 'pbc-group' },
                    h('div', { class: 'pbc-ghead' }, h('b', null, title), h('small', null, sub), n ? h('i', { class: 'pbc-gcount' }, String(n)) : null),
                    kids);
            });
            // künftige Design-Felder, die keiner Gruppe zugeordnet sind, nicht verlieren
            const rest = all.filter((f) => !used.has(f.key)).map(control).filter(Boolean);
            if (rest.length) groups.push(h('section', { class: 'pbc-group' }, h('div', { class: 'pbc-ghead' }, h('b', null, 'Weiteres')), rest));
            const n = count();
            return [h('div', { class: 'pbc-groups' }, groups),
                n ? h('button', { type: 'button', class: 'pb-linkbtn pbc-reset', onclick: () => { Object.keys(ds).forEach((k) => delete ds[k]); changed(false); draw(); } },
                    'Design auf Standard zurücksetzen (' + n + ' ' + (n === 1 ? 'Änderung' : 'Änderungen') + ')') : null];
        }

        function contentPane() {
            // Felder, die zusammengehören, landen gemeinsam unter „Weitere Optionen“ (z. B. Button-Beschriftung + Button-Ziel –
            // sonst stand das Ziel sichtbar da, die Beschriftung aber versteckt)
            const pair = (f) => {
                if (f.key === 'url' || f.key === 'urlLabel') return def.fields.filter((g) => g.key === 'url' || g.key === 'urlLabel');   // Link + Beschriftung
                const m = /^(btn\d*)_/.exec(f.key); return m ? def.fields.filter((g) => g.key.startsWith(m[1] + '_')) : null;
            };
            const isMore = (f) => PBC_isMore(f) || !!(pair(f) || []).some((g) => g !== f && PBC_isMore(g));
            const main = def.fields.filter((f) => !isMore(f) && !f.designOnly), more = def.fields.filter((f) => isMore(f) && !f.designOnly);
            const fold = more.length >= 2 && main.length >= 1;   // nur einklappen, wenn es sich lohnt
            // showIf: Feld nur zeigen, wenn ein anderes Feld einen bestimmten Wert hat (z. B. Hintergrundbild nur bei „Eigenes Hintergrundbild“);
            // Felder, von denen andere abhängen, bauen den Baustein nach einer Änderung neu auf
            const deps = new Set(def.fields.filter((f) => f.showIf).map((f) => f.showIf[0]));
            const shown = (f) => showIfOk(f, b.data);
            const mk = (f) => !shown(f) ? null
                : field(f, b.data, deps.has(f.key) ? () => { if (onSummary) onSummary(); draw(); } : onSummary, b.id + ':' + f.key);
            const out = (fold ? main : def.fields.filter((f) => !f.designOnly)).map(mk).filter(Boolean);
            if (fold) {
                const open = PBC_MORE.has(b.id);
                out.push(h('button', { type: 'button', class: 'pbc-more', 'aria-expanded': open ? 'true' : 'false', onclick: () => { if (open) PBC_MORE.delete(b.id); else PBC_MORE.add(b.id); draw(); } },
                    icon(open ? 'up' : 'down'), (open ? 'Weniger anzeigen' : 'Weitere Optionen') + ' (' + more.length + ')'));
                if (open) out.push(h('div', { class: 'pbc-more-body' }, more.map(mk).filter(Boolean)));
            }
            return out;
        }

        function draw() {
            const k = PBC_TAB.get(b.id) || 'content';
            tabs.querySelectorAll('button').forEach((x) => { const on = x.dataset.k === k; x.classList.toggle('is-active', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); });
            const n = count();
            badge.textContent = n ? String(n) : '';
            badge.hidden = !n;
            const y = window.scrollY, sb = body.closest('.pb-side-body, .pb-modal-body'), st = sb ? sb.scrollTop : 0;
            pane.replaceChildren(...[].concat(k === 'design' ? designPane() : contentPane()).filter(Boolean));
            if (sb) sb.scrollTop = st; window.scrollTo(window.scrollX, y);
        }
        body.append(tabs, pane);
        draw();
        return body;
    }


    function blockCard(b, i) {
        const def = BLOCKS[b.type];
        const open = S.open.has(b.id);
        const sumEl = h('small', null, listSub(b));
        // Klick: Einstellungen im verschiebbaren Fenster öffnen (noch einmal = schließen) – die Liste bleibt kompakt
        const head = h('div', { class: 'pb-block-head', title: 'Klick: Einstellungen öffnen · am Griff ziehen: verschieben', onclick: (e) => {
            if (e.target.closest('.pb-ibtn') || pbDrag.suppressClick) return;   // nach dem Ziehen nicht öffnen
            const nowOpen = !S.open.has(b.id) || !!S.child;   // Gruppe mit offenem Baustein darin: zurück zur Gruppe
            S.open = nowOpen ? new Set([b.id]) : new Set();
            S.child = null;
            side.querySelectorAll('.pb-gkid.is-sel').forEach((x) => x.classList.remove('is-sel'));
            S.selected = i;
            side.querySelectorAll('.pb-block.is-open, .pb-block.is-selected').forEach((x) => { if (x !== card) x.classList.remove('is-open', 'is-selected'); });
            card.classList.toggle('is-open', nowOpen);
            card.classList.add('is-selected');
            syncBlockWin();
            highlight(true);
        } },
            h('span', { class: 'pb-drag', title: 'Ziehen zum Verschieben (auf den Papierkorb = löschen)' }, icon('drag')),
            // Gruppe: Bausteine darunter ein-/ausklappen (Übersicht)
            isGroup(b) ? h('button', { type: 'button', class: 'pb-gfold' + (GRP_FOLD.has(b.id) ? ' is-fold' : ''), 'aria-expanded': GRP_FOLD.has(b.id) ? 'false' : 'true',
                title: GRP_FOLD.has(b.id) ? 'Gruppe aufklappen' : 'Gruppe einklappen', 'aria-label': GRP_FOLD.has(b.id) ? 'Gruppe aufklappen' : 'Gruppe einklappen',
                onclick: (e) => { e.stopPropagation(); grpFoldToggle(b); } }, icon('down')) : null,
            icon(def.icon, 'pb-block-icon'),
            h('span', { class: 'pb-block-title', title: 'Doppelklick: umbenennen', ondblclick: (e) => {
                e.stopPropagation();
                S.open = new Set([b.id]); S.selected = i;
                card.classList.add('is-open', 'is-selected');
                syncBlockWin();
                if (BWIN) { BWIN.title.focus(); BWIN.title.select(); }
            } }, h('b', null, h('span', { class: 'pb-block-name' + (b.name ? ' is-own' : '') }, blockLabel(b)),
                // Sichtbarkeit (Design → „Sichtbar auf“): auch in der Liste markiert
                b.design && b.design.show ? h('span', { class: 'pb-only-chip', title: 'Design → Sichtbar auf' }, b.design.show === 'mobile' ? 'Nur Handy' : 'Nur Computer') : null), sumEl),
            h('span', { class: 'pb-block-actions' },
                iconBtn('up', 'Nach oben', () => move(i, i - 1)),
                iconBtn('down', 'Nach unten', () => move(i, i + 1)),
                iconBtn(b.hidden ? 'eye' : 'eye', b.hidden ? 'Wieder anzeigen' : 'Ausblenden', () => { b.hidden = !b.hidden; changed(true); }, b.hidden ? 'is-off' : ''),
                iconBtn('duplicate', 'Duplizieren', () => { const c = clone(b); c.id = uid(); S.page.blocks.splice(i + 1, 0, c); S.open = new Set([c.id]); S.selected = i + 1; changed(true); }),
                iconBtn('trash', 'Löschen', async () => {
                    if (!(await confirmBox('Baustein „' + blockLabel(b) + (summary(b) ? ' – ' + summary(b) : '') + '“ löschen?', 'Löschen', true))) return;
                    S.page.blocks.splice(i, 1); S.selected = -1; changed(true);
                }, 'is-danger')),
            h('span', { class: 'pb-chevron pb-gear', 'aria-hidden': 'true' }, icon('settings')));
        const gFold = isGroup(b) && GRP_FOLD.has(b.id);
        const card = h('div', { class: 'pb-block' + (open ? ' is-open' : '') + (b.hidden ? ' is-hidden' : '') + (S.selected === i ? ' is-selected' : '') + (isGroup(b) ? ' is-group' : '') + (gFold ? ' is-fold' : ''), 'data-i': i, 'data-id': b.id },
            head, isGroup(b) && !gFold ? grpKidsEl(b, true) : null);
        // Ziehen am Griff: verschieben mit Platzhalter-Lücke, auf den Papierkorb = löschen (pbDrag weiter unten)
        head.querySelector('.pb-drag').addEventListener('pointerdown', (e) => pbDragPress(e, { kind: 'move', id: b.id, type: b.type, src: card }));
        return card;
    }

    function move(from, to) {
        const bl = S.page.blocks;
        if (to < 0 || to >= bl.length || from === to) return;
        const pos = pbFlipSnap();
        const [b] = bl.splice(from, 1);
        bl.splice(to, 0, b);
        S.selected = to;
        changed(true);
        pbFlipPlay(pos);
        setTimeout(() => highlight(true), 600);
    }

    /* ------------------------------------------------------------------ „Nebeneinander“ als Gruppe
       Bausteine in b.data.blocks (je eine Spalte, Breite c.w). In der Liste eingerückt unter der Gruppe (grpKidsEl):
       Klick = im Einstellungs-Fenster bearbeiten (S.child), Griff = ziehen (auch heraus/hinein, pbDrag kind „child“),
       Hinzufügen über „+ Baustein in die Gruppe“ oder Ziehen auf die Gruppe. Erlaubte Typen/Höchstzahl aus BLOCKS.row → blocks. */
    const GRP_W = [['auto', 'Auto'], ['25', '1/4'], ['33', '1/3'], ['50', '1/2'], ['67', '2/3'], ['75', '3/4']];
    const isGroup = (b) => !!(b && b.type === 'row' && b.data && b.data.mode === 'blocks');
    const grpDef = () => listField('row', 'blocks') || {};
    const grpMax = () => grpDef().max || 4;
    const grpOk = (type) => (grpDef().types || []).includes(type) && !!BLOCKS[type];
    const grpKids = (g) => (Array.isArray(g.data.blocks) ? g.data.blocks : (g.data.blocks = []));
    // eingeklappte Gruppen in der Bausteinliste (Baustein-IDs, im Browser gemerkt)
    const GRP_FOLD = new Set((() => { try { return JSON.parse(localStorage.getItem('pb-grp-fold') || '[]') || []; } catch (e) { return []; } })());
    const grpFoldSave = () => { try { localStorage.setItem('pb-grp-fold', JSON.stringify([...GRP_FOLD].slice(-200))); } catch (e) { /* egal */ } };
    function grpFoldToggle(g, open) {
        if (open === undefined) open = GRP_FOLD.has(g.id);
        if (open) GRP_FOLD.delete(g.id); else GRP_FOLD.add(g.id);
        grpFoldSave(); renderSide();
    }
    function grpFind(cid) {
        for (const g of S.page.blocks) if (isGroup(g)) { const k = grpKids(g).findIndex((c) => c.id === cid); if (k > -1) return { g, k, c: grpKids(g)[k] }; }
        return null;
    }
    function openChild(g, c) {
        S.open = new Set([g.id]); S.child = c.id; S.selected = S.page.blocks.indexOf(g);
        renderSide(); highlight(true);
    }
    function grpAdd(g, type, at) {
        const kids = grpKids(g);
        if (kids.length >= grpMax() || !grpOk(type)) return;
        const c = Object.assign(newBlock(type), { w: 'auto' });
        if (type === 'image' && !c.data.ratio) c.data.ratio = '4/3';
        kids.splice(at == null ? kids.length : Math.max(0, Math.min(at, kids.length)), 0, c);
        if (GRP_FOLD.delete(g.id)) grpFoldSave();   // neuer Baustein soll in der Liste sichtbar sein
        S.open = new Set([g.id]); S.child = c.id; S.selected = S.page.blocks.indexOf(g);
        changed(true);
    }
    function grpMove(g, k, to) {
        const kids = grpKids(g); if (to < 0 || to >= kids.length) return;
        const [c] = kids.splice(k, 1); kids.splice(to, 0, c); changed(true);
    }
    function grpOut(g, k) {   // aus der Gruppe nehmen → direkt unter der Gruppe einfügen
        const [c] = grpKids(g).splice(k, 1); if (!c) return;
        delete c.w;
        const i = S.page.blocks.indexOf(g);
        S.page.blocks.splice(i + 1, 0, c);
        S.child = null; S.open = new Set([c.id]); S.selected = i + 1;
        changed(true);
    }
    async function grpDel(g, k) {
        const c = grpKids(g)[k]; if (!c) return;
        if (!(await confirmBox('„' + (c.name || BLOCKS[c.type].label) + (summary(c) ? ' – ' + summary(c) : '') + '“ aus der Gruppe löschen?', 'Löschen', true))) return;
        grpKids(g).splice(k, 1); if (S.child === c.id) S.child = null; changed(true);
    }
    function grpAddMenu(anchor, g) {
        popMenu(anchor, (grpDef().types || []).filter((t) => BLOCKS[t]).map((t) => ({ ico: BLOCKS[t].icon, label: BLOCKS[t].label, fn: () => grpAdd(g, t) })));
    }
    // Breite einer Spalte (Auto, 1/4 … 3/4)
    const grpWSeg = (c) => h('div', { class: 'pb-tri pb-gw', role: 'group', 'aria-label': 'Breite in der Gruppe' }, GRP_W.map(([v, l]) =>
        h('button', { type: 'button', class: (c.w || 'auto') === v ? 'is-active' : '', 'aria-pressed': (c.w || 'auto') === v ? 'true' : 'false', title: v === 'auto' ? 'Teilt sich den Platz mit den anderen' : l + ' der Breite',
            onclick: (e) => { e.stopPropagation(); c.w = v; changed(true); } }, l)));
    // Bausteine einer Gruppe: in der Liste (compact) und im Einstellungs-Fenster der Gruppe (mit Breite)
    function grpKidsEl(g, compact) {
        const kids = grpKids(g), full = kids.length >= grpMax();
        const box = h('div', { class: 'pb-gkids' + (compact ? ' is-list' : ''), 'data-gid': g.id });
        kids.forEach((c, k) => {
            const def = BLOCKS[c.type]; if (!def) return;
            const row = h('div', { class: 'pb-gkid' + (S.child === c.id ? ' is-sel' : '') + (c.hidden ? ' is-hidden' : ''), 'data-cid': c.id,
                title: 'Klick: bearbeiten · am Griff ziehen: verschieben (auch aus der Gruppe heraus)',
                onclick: (e) => { if (e.target.closest('.pb-ibtn, .pb-gw') || pbDrag.suppressClick) return; openChild(g, c); } },
                h('span', { class: 'pb-drag', title: 'Ziehen zum Verschieben' }, icon('drag')),
                icon(def.icon, 'pb-block-icon'),
                h('span', { class: 'pb-gkid-t' }, h('b', null, c.name || def.label), h('small', null, (compact ? (GRP_W.find((w) => w[0] === (c.w || 'auto')) || GRP_W[0])[1] + ' · ' : '') + summary(c))),
                compact ? null : grpWSeg(c),
                h('span', { class: 'pb-block-actions' },
                    iconBtn('up', 'Nach links (in der Liste: nach oben)', () => grpMove(g, k, k - 1)),
                    iconBtn('down', 'Nach rechts (in der Liste: nach unten)', () => grpMove(g, k, k + 1)),
                    iconBtn('outdent', 'Aus der Gruppe nehmen (darunter einfügen)', () => grpOut(g, k)),
                    iconBtn('trash', 'Löschen', () => grpDel(g, k), 'is-danger')));
            row.querySelector('.pb-drag').addEventListener('pointerdown', (e) => { e.stopPropagation(); pbDragPress(e, { kind: 'child', gid: g.id, id: c.id, type: c.type, src: row }); });
            box.append(row);
        });
        box.append(h('button', { type: 'button', class: 'pb-gadd', disabled: full ? true : null, onclick: (e) => { e.stopPropagation(); grpAddMenu(e.currentTarget, g); } },
            icon('plus'), h('span', null, full ? 'Gruppe ist voll (' + grpMax() + ' Bausteine)' : kids.length ? 'Baustein in die Gruppe' : 'Baustein in die Gruppe – oder einen hierher ziehen')));
        return box;
    }
    // Ablegen beim Ziehen: über den Bausteinen einer Gruppe (Liste) → { g, at, kz } oder null
    function grpZoneAt(x, y) {
        const d = pbDrag.cur, el = document.elementFromPoint(x, y);
        let kz = el && el.closest && el.closest('.pb-gkids[data-gid]');
        // eingeklappte Gruppe: Ablegen auf ihrer Zeile = ans Ende der Gruppe
        const folded = !kz && el && el.closest && el.closest('.pb-block.is-group.is-fold');
        if (folded) kz = folded;
        if (!d || !kz) return null;
        const g = S.page.blocks.find((b) => b.id === (folded ? folded.dataset.id : kz.dataset.gid));
        if (!isGroup(g) || !grpOk(d.type) || (d.kind === 'move' && d.id === g.id)) return null;
        if (grpKids(g).length >= grpMax() && !(d.kind === 'child' && d.gid === g.id)) return null;
        if (folded) return { g, at: grpKids(g).length, kz, rows: [], folded: true };
        const rows = [...kz.querySelectorAll(':scope > .pb-gkid')];
        let at = rows.length;
        for (let n = 0; n < rows.length; n++) { const r = rows[n].getBoundingClientRect(); if (y < r.top + r.height / 2) { at = n; break; } }
        return { g, at, kz, rows };
    }
    function grpMark(z) {
        document.querySelectorAll('.pb-gkids.is-into, .pb-block.is-into').forEach((x) => x.classList.remove('is-into'));
        document.querySelectorAll('.pb-gdrop').forEach((x) => x.remove());
        if (!z) return;
        z.kz.classList.add('is-into');
        if (!z.folded) z.kz.insertBefore(h('div', { class: 'pb-gdrop' }), z.rows[z.at] || z.kz.querySelector(':scope > .pb-gadd'));
    }

    /* ------------------------------------------------------------------ Drag-and-Drop (Bausteinleiste + Liste)
       Pointer-Events (Maus, Stift, Touch) statt HTML5-Drag: eigener „Geist“ am Zeiger, in der Liste eine Platzhalter-Lücke
       an der Einfügestelle, beim Verschieben unten ein Papierkorb (darauf ablegen = löschen, Strg+Z holt es zurück).
       Danach gleiten die Bausteine weich an ihre neue Stelle (FLIP). Esc bricht ab. */
    const pbReduce = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
    // Positionen der Bausteine merken → nach dem Neuaufbau weich an die neue Stelle gleiten lassen
    function pbFlipSnap() {
        const m = new Map();
        if (side && !pbReduce()) side.querySelectorAll('.pb-block[data-id]').forEach((el) => m.set(el.dataset.id, el.getBoundingClientRect().top));
        return m;
    }
    function pbFlipPlay(m) {
        if (!side || !m.size) return;
        side.querySelectorAll('.pb-block[data-id]').forEach((el) => {
            const t0 = m.get(el.dataset.id); if (t0 == null) return;
            const dy = t0 - el.getBoundingClientRect().top;
            if (Math.abs(dy) > 1 && el.animate) el.animate([{ transform: 'translateY(' + dy + 'px)' }, { transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.2,.8,.2,1)' });
        });
    }
    // Baustein an Stelle at einfügen (Leiste: Ziehen oder Klick, Dialog „Baustein hinzufügen“)
    function addBlockAt(type, at) {
        let recent = [];
        try { recent = JSON.parse(localStorage.getItem('pb-recent-blocks') || '[]') || []; } catch (e) { /* egal */ }
        try { localStorage.setItem('pb-recent-blocks', JSON.stringify([type].concat(recent.filter((t) => t !== type)).slice(0, 4))); } catch (e) { /* egal */ }
        at = Math.max(0, Math.min(at, S.page.blocks.length));
        const pos = pbFlipSnap(), b = newBlock(type);
        S.page.blocks.splice(at, 0, b);
        S.open = new Set([b.id]); S.selected = at; S.tab = 'blocks'; S.child = null;
        changed(true);
        pbFlipPlay(pos);
        const c = side && side.querySelector('.pb-block[data-id="' + b.id + '"]');
        if (c) { c.classList.add('is-new'); c.scrollIntoView({ behavior: pbReduce() ? 'auto' : 'smooth', block: 'nearest' }); }
        highlight(true);
    }
    // Vorschau-Skizze eines Bausteins (nur CSS, keine Bilder): Bausteinleiste und Dialog „Baustein hinzufügen“.
    // Kürzel: h Überschrift · l Zeile · s kurze Zeile · a Akzent · i Bild · b Knopf · gN Raster mit N Feldern · cN N Spalten
    // · t Zeitleiste · q Anführungszeichen · p Play · d Punkte · f Formularfeld · x Ziffernkästen · k Code · v Trenner · o Avatar · r Logo-Reihe
    const THUMBS = {
        hero: 'a h l s bb', reel: 'ip h', text: 'h l l s', split: '[i|h l s]', splitvideo: '[ip|h l s]', quote: 'q l s',
        image: 'I', gallery: 'g8', slider: 'I d', portfolio: 'g6 s', beforeafter: 'iv', baslides: 'iv d', video: 'ip', instagram: 'g6', logos: 'r',
        post: 'i h l l', content: 'c3', latest: 'c3', cards: 'c3', features: 'c3', timeline: 't', events: 't', counter: 'x', pricing: 'P', faq: 'F', downloads: 'D', countdown: 'x',
        contact: 'f f F2 b', cta: 'h b', buttons: '_ bb _', row: 'c3', grid: 'g4', heading: 'a h', jumpnav: 'bbb l l', spacer: '_', html: 'k',
        hotspots: 'I d', team: 'c3', table: 'h l l l', tabs: 'd h l s', notice: 'a l', popup: 'C', map: 'I b', marquee: 'h', social: 'd b', pano: 'I', bento: 'g4', polaroid: 'i s', steps: 'c3',
        empty: '_', loupe: 'I o', story: 'I l s', parallax: 'I h', hscroll: 'c3 s', booking: '[x x|f f b]', press: 'g4 b', live: 'a h s', wave: 's w', cover: 's g8', apifeed: 'k c3',
    };
    function blockThumb(type) {
        const el = h('span', { class: 'pb-bthumb', 'aria-hidden': 'true' });
        const one = (k) => {
            switch (k[0]) {
                case 'h': return '<i class="th-h"></i>';
                case 'l': return '<i class="th-l"></i>';
                case 's': return '<i class="th-l th-s"></i>';
                case 'a': return '<i class="th-a"></i>';
                case 'b': return '<span class="th-row">' + '<i class="th-b"></i>'.repeat(k.length) + '</span>';
                case 'i': return '<i class="th-i' + (k.includes('p') ? ' th-play' : '') + (k.includes('v') ? ' th-vs' : '') + '"></i>';
                case 'I': return '<i class="th-i th-big"></i>';
                case 'g': return '<span class="th-g" style="--n:' + (+k.slice(1) > 4 ? 4 : 2) + '">' + '<i></i>'.repeat(+k.slice(1)) + '</span>';
                case 'c': return '<span class="th-c">' + '<i></i>'.repeat(+k.slice(1)) + '</span>';
                case 't': return '<span class="th-t"><i></i><i></i><i></i></span>';
                case 'q': return '<i class="th-q">❝</i>';
                case 'd': return '<span class="th-d"><i></i><i></i><i></i></span>';
                case 'f': return '<i class="th-f"></i>';
                case 'F': return k === 'F2' ? '<i class="th-f th-f2"></i>' : '<span class="th-faq"><i></i><i></i><i></i></span>';
                case 'x': return '<span class="th-x"><i></i><i></i><i></i></span>';
                case 'k': return '<i class="th-k">&lt;/&gt;</i>';
                case 'v': return '<i class="th-v"></i>';
                case 'o': return '<i class="th-o"></i>';
                case 'r': return '<span class="th-r"><i></i><i></i><i></i><i></i></span>';
                case 'w': return '<span class="th-w">' + [35, 60, 85, 50, 95, 70, 40, 80, 55, 90, 45, 65, 30, 50].map((p) => '<i style="--h:' + p + '%"></i>').join('') + '</span>';
                case 'C': return '<i class="th-card"></i>';
                case 'P': return '<span class="th-c th-p"><i></i><i></i><i></i></span>';
                case 'D': return '<span class="th-faq th-dl"><i></i><i></i><i></i></span>';
                case '_': return '<i class="th-gap"></i>';
            }
            return '';
        };
        const spec = THUMBS[type] || 'h l s';
        // [links|rechts] = zwei Spalten
        el.innerHTML = (spec.match(/\[[^\]]+\]|\S+/g) || []).map((k) => {
            if (k[0] !== '[') return one(k);
            const [a, b] = k.slice(1, -1).split('|');
            return '<span class="th-2"><span>' + a.split(' ').map(one).join('') + '</span><span>' + b.split(' ').map(one).join('') + '</span></span>';
        }).join('');
        return el;
    }
    // Kategorien der Bausteine (wie im Dialog): [Schlüssel, Name, Typen]; unbekannte landen unter „Weitere“
    function palCats() {
        const known = new Set(PAL_CATS.flatMap((c) => c[2]));
        return PAL_CATS.map((c) => [c[0], c[1], c[2].filter(palOk)])
            .concat([['more', 'Weitere', Object.keys(BLOCKS).filter((t) => palOk(t) && !known.has(t))]]).filter((c) => c[2].length);
    }
    // Baustein zum Hinzufügen anbieten? „Musik (Waveform)“ nur, wenn unter Einstellungen → Musik eine Musik an ist (PB.bgm)
    function palOk(t) { return !!BLOCKS[t] && (t !== 'wave' || !!PB.bgm); }
    // Suchbegriff der Spalte „Hinzufügen“ (addPanel) – bleibt beim Neuaufbau erhalten
    let DOCK_Q = '';

    const pbDrag = { press: null, cur: null, suppressClick: false };
    function pbDragPress(e, info) {
        if (e.button !== 0 || S.view !== 'edit' || !side) return;
        // Touch auf einer Leisten-Kachel: erst nach kurzem Halten ziehen, sonst scrollt die Leiste normal
        pbDrag.press = Object.assign({ x: e.clientX, y: e.clientY, t0: performance.now(), touch: e.pointerType === 'touch' && info.kind === 'new' }, info);
        if (info.kind === 'move') e.preventDefault();
        // Maus/Stift: Zeiger festhalten, bis das Ziehen beginnt – sonst gehen Bewegungen direkt über der Vorschau an das iframe
        // verloren (danach übernimmt html.pb-dd-active: Vorschau ohne Mausereignisse)
        if (e.pointerType !== 'touch' && e.currentTarget && e.currentTarget.setPointerCapture) { try { e.currentTarget.setPointerCapture(e.pointerId); } catch (err) { /* egal */ } }
    }
    function pbDragStart(e) {
        const p = pbDrag.press; pbDrag.press = null;
        if (S.tab !== 'blocks') { S.tab = 'blocks'; renderSide(); }
        const def = BLOCKS[p.type];
        const ghost = h('div', { class: 'pb-dd-ghost' }, h('span', { class: 'pb-dd-gico' }, icon(def.icon)), h('span', null, h('b', null, def.label), h('small', null, p.kind === 'new' ? 'Neu einfügen' : 'Verschieben')));
        document.body.append(ghost);
        let trash = document.querySelector('.pb-dd-trash');
        if (!trash) document.body.append(trash = h('div', { class: 'pb-dd-trash', 'aria-hidden': 'true' }, icon('trash'), h('span', null, 'Hierher ziehen zum Löschen')));
        const d = pbDrag.cur = Object.assign({}, p, { ghost, trash, at: null, ph: null, overTrash: false, x: e.clientX, y: e.clientY });
        if (p.kind === 'move') {
            // Lücke so hoch wie der Baustein (geschlossen), der Baustein selbst wird ausgeblendet
            d.h = Math.min(260, p.src.querySelector('.pb-block-head').getBoundingClientRect().height + 2);
            trash.classList.add('is-on');
        } else {
            p.src.classList.add('is-src');
            if (p.kind === 'child') trash.classList.add('is-on');   // Baustein aus einer Gruppe: auch löschbar
        }
        document.documentElement.classList.add('pb-dd-active');
        pbDragMove(e);
        requestAnimationFrame(pbDragScroll);
    }
    function pbIndexAt(y) {
        const bl = S.page.blocks, d = pbDrag.cur;
        for (let i = 0; i < bl.length; i++) {
            if (d.kind === 'move' && bl[i].id === d.id) continue;
            const el = side.querySelector('.pb-block[data-id="' + bl[i].id + '"]'); if (!el) continue;
            const r = el.getBoundingClientRect(); if (y < r.top + r.height / 2) return i;
        }
        return bl.length;
    }
    function pbShowGap(at) {
        const d = pbDrag.cur, list = side.querySelector('.pb-blocks'); if (!list) return;
        if (!d.ph) d.ph = h('div', { class: 'pb-dd-ph' }, h('span', null, d.kind === 'new' ? BLOCKS[d.type].label + ' hier einfügen' : 'Hierher verschieben'));
        d.ph.style.height = (d.kind === 'move' ? d.h : 64) + 'px';
        if (d.kind === 'move' && d.src.style.display !== 'none') {   // eigene Lücke ersetzt den Baustein
            d.src.style.display = 'none'; const ln = d.src.previousElementSibling; if (ln && ln.classList.contains('pb-insert')) ln.style.display = 'none';
        }
        // vor dem Baustein blocks[at] (gezogenen überspringen) bzw. vor dem „Hinzufügen“-Knopf
        let ref = null; const bl = S.page.blocks;
        for (let i = at; i < bl.length; i++) { if (d.kind === 'move' && bl[i].id === d.id) continue; ref = side.querySelector('.pb-block[data-id="' + bl[i].id + '"]'); break; }
        if (ref && ref.previousElementSibling && ref.previousElementSibling.classList.contains('pb-insert')) ref = ref.previousElementSibling;
        const target = ref || list.querySelector('.pb-add') || null;
        const empty = list.querySelector('.pb-empty'); if (empty) empty.hidden = true;
        if (d.ph.nextSibling !== target || d.ph.parentNode !== list) list.insertBefore(d.ph, target);
    }
    function pbHideGap(dd) {
        const d = dd || pbDrag.cur; if (!d) return;
        if (d.ph) d.ph.remove();
        if (d.kind === 'move') { d.src.style.display = ''; const ln = d.src.previousElementSibling; if (ln && ln.classList.contains('pb-insert')) ln.style.display = ''; }
        const empty = side && side.querySelector('.pb-empty'); if (empty) empty.hidden = false;
    }
    /* Ablegen direkt in der Vorschau: Bausteine tragen dort data-pb="<Index>" (oberste Ebene). Liefert { at, y } –
       Einfügestelle und Höhe der Markierungslinie (Koordinaten des Fensters) – oder null, wenn der Zeiger nicht über der Vorschau ist. */
    function pbPreviewAt(x, y) {
        const fr = frames && frames[front];
        if (!fr || !fr.isConnected) return null;
        const r = fr.getBoundingClientRect();
        if (x < r.left || x > r.right || y < r.top || y > r.bottom) return null;
        let doc; try { doc = fr.contentDocument; } catch (e) { return null; }
        if (!doc) return null;
        const d = pbDrag.cur, iy = y - r.top;
        const els = Array.from(doc.querySelectorAll('[data-pb]')).filter((el) => !el.parentElement.closest('[data-pb]'))
            .map((el) => ({ i: +el.getAttribute('data-pb'), rc: el.getBoundingClientRect() })).filter((o) => o.rc.height > 0)
            .filter((o) => !(d && d.kind === 'move' && S.page.blocks[o.i] && S.page.blocks[o.i].id === d.id))
            .sort((a, b) => a.rc.top - b.rc.top);
        if (!els.length) return { at: S.page.blocks.length, y: r.top + 40 };
        for (const o of els) if (iy < o.rc.top + o.rc.height / 2) return { at: o.i, y: r.top + Math.max(6, o.rc.top - 9) };
        const last = els[els.length - 1];
        return { at: last.i + 1, y: r.top + Math.min(r.height - 6, last.rc.bottom + 9) };
    }
    function pbPreviewLine(pv) {
        const d = pbDrag.cur; if (!d) return;
        if (!pv) { if (d.line) d.line.hidden = true; return; }
        const fr = frames[front].getBoundingClientRect();
        if (!d.line) document.body.append(d.line = h('div', { class: 'pb-dd-pvline' }, h('span', null)));
        d.line.hidden = false;
        d.line.firstChild.textContent = d.kind === 'new' ? BLOCKS[d.type].label + ' hier einfügen' : 'Hierher verschieben';
        Object.assign(d.line.style, { left: (fr.left + 14) + 'px', width: (fr.width - 28) + 'px', top: Math.round(pv.y) + 'px' });
    }
    function pbDragMove(e) {
        const d = pbDrag.cur; if (!d) return;
        d.x = e.clientX; d.y = e.clientY;
        d.ghost.style.transform = 'translate(' + (e.clientX + 14) + 'px,' + (e.clientY + 12) + 'px)';
        const tr = d.trash.getBoundingClientRect();
        d.overTrash = (d.kind === 'move' || d.kind === 'child') && e.clientX > tr.left - 14 && e.clientX < tr.right + 14 && e.clientY > tr.top - 14 && e.clientY < tr.bottom + 14;
        d.trash.classList.toggle('is-hot', d.overTrash); d.ghost.classList.toggle('is-del', d.overTrash);
        // über den Bausteinen einer Gruppe (Liste): dort hinein ablegen
        const gz = d.overTrash ? null : grpZoneAt(e.clientX, e.clientY);
        d.into = gz;
        grpMark(gz);
        if (gz) { pbPreviewLine(null); d.overPv = false; side.classList.add('is-drop'); if (d.at !== null) { d.at = null; pbHideGap(); } return; }
        // über der Vorschau: Linie an der Einfügestelle (statt der Lücke in der Liste)
        const pv = d.overTrash ? null : pbPreviewAt(e.clientX, e.clientY);
        d.overPv = !!pv;
        pbPreviewLine(pv);
        if (pv) { side.classList.remove('is-drop'); if (d.at !== pv.at || d.ph && d.ph.isConnected) { pbHideGap(); } d.at = pv.at; return; }
        // Ablagefläche = Liste „Auf dieser Seite“ (nicht die Kacheln darunter – sonst würde schon ein kleines Ruckeln beim Klick ans Ende einfügen)
        const sr = side.getBoundingClientRect(), zone = side.querySelector('.pb-bl-scroll'), zb = zone ? zone.getBoundingClientRect().bottom + 16 : sr.bottom;
        const over = !d.overTrash && e.clientX > sr.left - 30 && e.clientX < sr.right + 30 && e.clientY > sr.top && e.clientY < zb;
        side.classList.toggle('is-drop', over);
        if (!over) { if (d.at !== null) { d.at = null; pbHideGap(); } return; }
        const at = pbIndexAt(e.clientY);
        if (at !== d.at || !(d.ph && d.ph.isConnected)) { d.at = at; pbShowGap(at); }
    }
    function pbDragEnd(cancel) {
        const d = pbDrag.cur; if (!d) return;
        pbDrag.cur = null;
        d.ghost.remove(); d.trash.classList.remove('is-on', 'is-hot'); d.src.classList.remove('is-src');
        if (d.line) d.line.remove();
        pbHideGap(d); side.classList.remove('is-drop'); document.documentElement.classList.remove('pb-dd-active');
        // Klick, der nach dem Ziehen auf die Kachel folgt, nicht als „anhängen“ werten
        pbDrag.suppressClick = true; setTimeout(() => { pbDrag.suppressClick = false; }, 0);
        grpMark(null);
        if (cancel) return;
        const bl = S.page.blocks;
        // Gruppe: aus einer Gruppe gezogen (child) bzw. in eine Gruppe abgelegt (d.into)
        const src = d.kind === 'child' ? grpFind(d.id) : null;
        if (d.kind === 'child' && !src) return;
        if (d.kind === 'child' && d.overTrash) {
            grpKids(src.g).splice(src.k, 1); if (S.child === d.id) S.child = null; changed(true);
            toast('„' + BLOCKS[d.type].label + '“ gelöscht – Strg+Z holt ihn zurück');
            return;
        }
        if (d.into) {
            const g = d.into.g; let at = d.into.at;
            if (GRP_FOLD.delete(g.id)) grpFoldSave();   // in eine eingeklappte Gruppe gelegt → aufklappen, damit man ihn sieht
            if (d.kind === 'new') { grpAdd(g, d.type, at); return; }
            let c;
            if (d.kind === 'child') { if (src.g === g && src.k < at) at--; [c] = grpKids(src.g).splice(src.k, 1); }
            else { const i = bl.findIndex((b) => b.id === d.id); if (i < 0) return; [c] = bl.splice(i, 1); }
            c.w = c.w || 'auto';
            grpKids(g).splice(Math.max(0, Math.min(at, grpKids(g).length)), 0, c);
            S.open = new Set([g.id]); S.child = c.id; S.selected = bl.indexOf(g);
            changed(true);
            return;
        }
        if (d.kind === 'child') {   // aus der Gruppe heraus in die Liste bzw. Vorschau
            if (d.at == null) return;
            const [c] = grpKids(src.g).splice(src.k, 1); delete c.w;
            const at = Math.max(0, Math.min(d.at, bl.length));
            bl.splice(at, 0, c);
            S.child = null; S.open = new Set([c.id]); S.selected = at;
            changed(true);
            return;
        }
        if (d.kind === 'move' && d.overTrash) {
            const i = bl.findIndex((b) => b.id === d.id); if (i < 0) return;
            const pos = pbFlipSnap();
            bl.splice(i, 1); S.selected = -1; changed(true); pbFlipPlay(pos);
            toast('„' + BLOCKS[d.type].label + '“ gelöscht – Strg+Z holt ihn zurück');
            return;
        }
        if (d.at == null) return;
        if (d.kind === 'new') { addBlockAt(d.type, d.at); return; }
        const from = bl.findIndex((b) => b.id === d.id); let to = d.at;
        if (to > from) to--;
        if (from >= 0 && to !== from) move(from, to);
    }
    document.addEventListener('pointermove', (e) => {
        const p = pbDrag.press;
        if (pbDrag.cur) { e.preventDefault(); pbDragMove(e); return; }
        if (!p || Math.hypot(e.clientX - p.x, e.clientY - p.y) < 5) return;
        if (p.touch && performance.now() - p.t0 < 300) { pbDrag.press = null; return; }   // Touch: gewischt = scrollen
        pbDragStart(e);
    }, { passive: false });
    document.addEventListener('pointerup', () => { pbDrag.press = null; if (pbDrag.cur) pbDragEnd(false); });
    document.addEventListener('pointercancel', () => { pbDrag.press = null; pbDragEnd(true); });
    // Esc bricht ab – in der Capture-Phase, damit andere Esc-Kürzel (Dialoge, Auswahl) nicht vorher greifen
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && pbDrag.cur) { e.preventDefault(); e.stopImmediatePropagation(); pbDragEnd(true); } }, true);
    // Rand-Scrollen der Liste beim Ziehen (läuft nur, solange gezogen wird)
    function pbDragScroll() {
        const d = pbDrag.cur; if (!d) return;
        const sb = side && side.querySelector('.pb-side-body');
        if (sb) {
            const r = sb.getBoundingClientRect(), m = 60;
            const v = d.y < r.top + m ? -(r.top + m - d.y) / 4 : d.y > r.bottom - m ? (d.y - (r.bottom - m)) / 4 : 0;
            if (v && d.x > r.left - 30 && d.x < r.right + 30) { sb.scrollTop += v; pbDragMove({ clientX: d.x, clientY: d.y }); }
        }
        // Vorschau: am oberen/unteren Rand mitscrollen, damit man jede Stelle der Seite erreicht
        if (d.overPv && frames && frames[front]) {
            const fr = frames[front].getBoundingClientRect(), m = 70;
            const v = d.y < fr.top + m ? -(fr.top + m - d.y) / 3 : d.y > fr.bottom - m ? (d.y - (fr.bottom - m)) / 3 : 0;
            if (v) { try { frames[front].contentWindow.scrollBy({ top: v, behavior: 'instant' }); } catch (e) { /* egal */ } pbDragMove({ clientX: d.x, clientY: d.y }); }
        }
        requestAnimationFrame(pbDragScroll);
    }

    /* Baustein hinzufügen: Suche (Name, Beschreibung, Stichworte), Kategorien als Reiter, „Zuletzt verwendet“ und kompakte Kacheln.
       Enter fügt den ersten Treffer ein. Unbekannte (neue) Bausteine landen automatisch unter „Weitere“. */
    const PAL_CATS = [
        ['start', 'Einstieg & Text', ['hero', 'reel', 'text', 'split', 'splitvideo', 'quote', 'team', 'notice', 'live', 'popup']],
        ['media', 'Bilder & Medien', ['image', 'gallery', 'cover', 'slider', 'portfolio', 'beforeafter', 'baslides', 'bento', 'polaroid', 'hotspots', 'loupe', 'story', 'parallax', 'hscroll', 'pano', 'xpano', 'video', 'wave', 'instagram', 'logos']],
        ['lists', 'Inhalte & Listen', ['post', 'content', 'latest', 'cards', 'features', 'timeline', 'events', 'counter', 'steps', 'pricing', 'faq', 'table', 'tabs', 'downloads', 'press', 'countdown']],
        ['action', 'Kontakt & Aufruf', ['buttons', 'contact', 'booking', 'cta', 'map', 'social']],
        ['layout', 'Layout & Extras', ['row', 'grid', 'heading', 'jumpnav', 'marquee', 'spacer', 'empty', 'html', 'apifeed']],
    ];
    const PAL_WORDS = {   // zusätzliche Suchbegriffe
        hero: 'header kopf start banner logo', text: 'absatz überschrift fließtext', split: 'nebeneinander spalten zwei text bild foto kombi', splitvideo: 'nebeneinander spalten zwei text video youtube vimeo mp4 film kombi', quote: 'kundenstimme testimonial bewertung',
        image: 'foto bild', gallery: 'fotos bilder lightbox raster', beforeafter: 'vergleich slider bearbeitung', video: 'youtube vimeo mp4 film',
        content: 'blog pressefotos equipment instagram marken', latest: 'neu aktuell blog beiträge', cards: 'kacheln links', features: 'vorteile symbole icons leistungen',
        timeline: 'ablauf chronik geschichte schritte', counter: 'statistik zahlen fakten', pricing: 'preis paket angebot kosten', faq: 'fragen antworten hilfe',
        contact: 'formular anfrage email nachricht', cta: 'button anfragen call to action', buttons: 'button knopf link schaltfläche verlinkung anfragen weiter mehr erfahren cta', spacer: 'leer abstand lücke luft trennlinie divider höhe', html: 'code embed einbettung iframe widget script',
        portfolio: 'projekte referenzen arbeiten filter kategorie showcase', reel: 'showreel hintergrundvideo video hero einstieg film trailer', logos: 'kunden partner sponsoren marken logo laufband vertrauen marken-wand wand kacheln markenfarbe',
        events: 'termine kalender veranstaltungen rennen einsätze datum archiv', downloads: 'datei pdf pressekit preisliste herunterladen zip',
        heading: 'überschrift abschnitt titel trennlinie kapitel gliederung',
        loupe: 'lupe zoom vergrößern detail ausschnitt großansicht bild foto',
        story: 'foto story reportage scrollytelling kapitel erzählung sticky bilder wechseln',
        parallax: 'parallax ebenen tiefe 3d scrollen bewegung hintergrund schriftzug', hscroll: 'horizontal seitlich band scroll galerie bilder wandern quer',
        booking: 'termin anfrage kalender buchung verfügbarkeit belegt frei datum shooting reservieren formular', press: 'presse download pressebilder zip auswahl auswählen herunterladen medien',
        live: 'live status heute vor ort jetzt gerade aktuell hinweis pulsierend banner event',
        cover: 'cover regal poster plakat hochformat ticket archiv projekte sammlung bibliothek sortieren suchen favorit neu kacheln',
        wave: 'musik waveform wellenform audio song titel sound equalizer spektrum hintergrundmusik player',
        apifeed: 'api json daten schnittstelle extern fremd live ergebnisse wetter feed rest endpoint tabelle kennzahlen abrufen',
        empty: 'leer leerer platz platzhalter frei lücke spalte gruppe nebeneinander hintergrund ausblenden',
        jumpnav: 'navigation anker sprungmarke sprung inhaltsverzeichnis menü springen abschnitte übersicht toc punkte leiste',
        post: 'blog beitrag artikel bericht autor datum ausrüstung galerie teilen weitere beiträge',
        slider: 'karussell slideshow diashow bilder wischen swipe galerie großbild', baslides: 'vergleich bildbearbeitung serie mehrere retusche farblook',
        countdown: 'timer zähler rennen start termin event countdown uhr zeit',
        instagram: 'insta social media posts feed reels beiträge folgen profil meta',
        row: 'nebeneinander spalten reihe 1x2 1x3 1x4 bilder texte zeile', grid: 'raster 2x2 2x3 2x4 kacheln über- und nebeneinander bilder texte matrix',
        hotspots: 'punkte markierungen bild erklärung technik details interaktiv annotation',
        team: 'personen mitarbeiter team über uns crew fotografen rollen profile',
        table: 'tabelle vergleich pakete technische daten spalten zeilen haken',
        tabs: 'reiter tabs register umschalten inhalte gliedern',
        notice: 'hinweis info warnung meldung banner ankündigung ausgebucht aktion box',
        popup: 'popup pop-up fenster dialog modal overlay info i-knopf willkommen begrüßung ankündigung newsletter cookie',
        map: 'karte standort adresse anfahrt route google maps openstreetmap',
        marquee: 'laufschrift laufband ticker text bewegung band schriftzug',
        social: 'social media instagram youtube tiktok facebook kanäle folgen links',
        pano: '360 panorama rundum ziehen drehen boxengasse fahrerlager vr',
        bento: 'bento raster mosaik galerie kacheln gemischt groß klein bilder',
        polaroid: 'polaroid sofortbild stapel collage behind the scenes fotos handschrift',
        steps: 'schritte ablauf prozess nummeriert anleitung buchung so gehts 1 2 3',
    };
    let PAL_CAT = 'all';
    function palette(at) {
        let recent = [];
        try { recent = (JSON.parse(localStorage.getItem('pb-recent-blocks') || '[]') || []).filter(palOk).slice(0, 4); } catch (e) { /* egal */ }
        const known = new Set(PAL_CATS.flatMap((c) => c[2]));
        const cats = PAL_CATS.map((c) => [c[0], c[1], c[2].filter(palOk)])
            .concat([['more', 'Weitere', Object.keys(BLOCKS).filter((t) => palOk(t) && !known.has(t))]]).filter((c) => c[2].length);
        const add = (type) => { m.close(); addBlockAt(type, at); };   // wie Ziehen/Klick in der Bausteinleiste (weiches Einrücken)
        const tile = (type) => h('button', { type: 'button', class: 'pb-ptile', title: BLOCKS[type].desc, onclick: () => add(type) },
            blockThumb(type),   // Vorschau-Skizze statt Symbol
            h('span', { class: 'pb-ptile-txt' }, h('b', null, BLOCKS[type].label), h('small', null, BLOCKS[type].desc)));
        const search = h('input', { class: 'input pb-pal-search', type: 'search', placeholder: 'Baustein suchen … (z. B. Bild, Formular, Abstand)', 'aria-label': 'Baustein suchen', autocomplete: 'off' });
        const tabs = h('div', { class: 'pb-pal-tabs', role: 'tablist' });
        const list = h('div', { class: 'pb-pal-list' });
        let first = null;
        const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        function render() {
            const q = norm(search.value.trim());
            tabs.hidden = !!q;
            tabs.replaceChildren(...[['all', 'Alle']].concat(cats.map((c) => [c[0], c[1]])).map(([k, l]) => h('button', { type: 'button', role: 'tab',
                class: PAL_CAT === k ? 'is-active' : '', 'aria-selected': PAL_CAT === k ? 'true' : 'false', onclick: () => { PAL_CAT = k; render(); } }, l)));
            first = null;
            const sections = [];
            if (q) {   // Suche: alle Treffer ohne Kategorien, Namens-Treffer zuerst
                const hits = Object.keys(BLOCKS).filter(palOk).map((t) => {
                    const name = norm(BLOCKS[t].label), rest = norm(BLOCKS[t].desc + ' ' + (PAL_WORDS[t] || '') + ' ' + t);
                    const words = q.split(/\s+/);
                    if (!words.every((w) => name.includes(w) || rest.includes(w))) return null;
                    return [t, name.startsWith(q) ? 0 : name.includes(q) ? 1 : 2];
                }).filter(Boolean).sort((a, b) => a[1] - b[1]).map((x) => x[0]);
                first = hits[0] || null;
                sections.push(hits.length ? h('div', { class: 'pb-pal-grid' }, hits.map(tile))
                    : h('p', { class: 'pb-pal-empty' }, 'Kein Baustein gefunden. Tipp: „Eigenes HTML“ kann fast alles einbetten.'));
            } else {
                if (PAL_CAT === 'all' && recent.length) sections.push(h('section', null, h('h3', { class: 'kicker pb-pal-head' }, 'Zuletzt verwendet'), h('div', { class: 'pb-pal-grid' }, recent.map(tile))));
                cats.filter((c) => PAL_CAT === 'all' || PAL_CAT === c[0]).forEach((c) => {
                    if (!first) first = c[2][0];
                    sections.push(h('section', null, PAL_CAT === 'all' ? h('h3', { class: 'kicker pb-pal-head' }, c[1]) : null, h('div', { class: 'pb-pal-grid' }, c[2].map(tile))));
                });
            }
            list.replaceChildren(...sections);
        }
        search.addEventListener('input', () => { list.scrollTop = 0; render(); });
        search.addEventListener('keydown', (e) => { if (e.key === 'Enter' && first) { e.preventDefault(); add(first); } });
        render();
        const m = modal('Baustein hinzufügen', h('div', { class: 'pb-pal' }, h('div', { class: 'pb-pal-top' }, h('div', { class: 'pb-pal-search-wrap' }, icon('search'), search), tabs), list), null, { cls: 'pb-modal-wide pb-modal-pal' });
        setTimeout(() => search.focus(), 30);
    }


    /* ---------- Hintergrund-Animation: kompakte Bausteine ----------
       tri(): Zeile „Beschriftung · [Standard | An | Aus]“ statt langer Auswahllisten. „Standard“ = Gestaltung → Design. */
    /* Animations-Effekte (PB.bg.animOff: Schlüssel → Wert für „Aus“): statt „Standard“ steht vorn „Aus“ – ohne eigene Wahl
       ist der Effekt aus (gilt für alle Animationen). Ein gespeichertes „Aus“ zählt wie „Standard“. */
    const ANIM_OFF = PB.bg.animOff || {};
    const animCur = (p, key) => { const v = p[key] && p[key] !== 'default' ? p[key] : 'default'; return key in ANIM_OFF && v === ANIM_OFF[key] ? 'default' : v; };
    const animEntries = (key, opts, defLabel) => key in ANIM_OFF
        ? [['default', opts[ANIM_OFF[key]] || 'Aus']].concat(Object.entries(opts).filter(([v]) => v !== ANIM_OFF[key]))
        : [['default', defLabel || 'Standard']].concat(Object.entries(opts));
    /* Eigene Wahl der Seite (≠ Standard aus Gestaltung → Design)? Orangener Punkt am Feld; Klick setzt nur diesen Wert zurück */
    const isOwn = (p, k) => animCur(p, k) !== 'default';
    function ownDot(p, k, reset) {
        if (!isOwn(p, k)) return null;
        return h('button', { type: 'button', class: 'pb-own', title: 'Eigene Wahl für diese Seite – klicken: auf Standard zurück', 'aria-label': 'Auf Standard zurücksetzen',
            onclick: (e) => { e.preventDefault(); e.stopPropagation(); if (reset) reset(); else p[k] = 'default'; changed(true); } });
    }
    function triRow(p, key, label, tip, opts) {
        opts = opts || { on: 'An', off: 'Aus' };
        const cur = animCur(p, key), anim = key in ANIM_OFF;
        return h('div', { class: 'pb-tri-row' },
            h('span', { class: 'pb-tri-label', title: tip || null }, label, tip ? h('i', { class: 'pb-tri-tip', 'aria-hidden': 'true' }, 'i') : null, ownDot(p, key)),
            h('div', { class: 'pb-tri', role: 'group', 'aria-label': label },
                animEntries(key, opts).map(([v, l]) => h('button', { type: 'button', class: v === cur ? 'is-active' : '',
                    title: v === 'default' ? (anim ? 'Standard: aus – nur mit eigener Wahl an' : 'Wie unter Gestaltung → Design eingestellt') : null,
                    onclick: () => { p[key] = v; changed(true); } }, l))));
    }

    /* Motiv „Eigenes Bild“: Silhouette (dunkle Form) oder Punktbild (jeder Punkt trägt die Helligkeit des Fotos) */
    function imgModeRow(cur, onSet) {
        cur = ['photo', 'plain'].includes(cur) ? cur : 'shape';
        return h('div', { class: 'pb-drow' },
            h('div', { class: 'pb-drow-l' }, h('b', null, 'Darstellung'),
                h('small', null, cur === 'photo' ? 'Punktbild: das ganze Motiv aus feinen Punkten – gut für Fotos, Artworks und Logos.'
                    : cur === 'plain' ? 'Normales Bild: das Bild selbst (Hintergrund wird automatisch entfernt), schwenkt sacht mit – ohne Punkte, braucht am wenigsten Leistung.'
                    : 'Silhouette: Umriss und Zeichenlinien aus Punkten, Flächen gefüllt – gut für Umrisse, Karten, Strecken.')),
            h('div', { class: 'pb-seg pb-seg-wide pb-dseg' }, [['shape', 'Silhouette'], ['photo', 'Punktbild'], ['plain', 'Normales Bild']].map(([v, l]) =>
                h('button', { type: 'button', class: v === cur ? 'is-active' : '', onclick: () => onSet(v) }, l))));
    }
    /* Farben des eigenen Bildes: Seite 'on'/'off', Design true/false. Aus = Punkte in der Farbe der Animation (nur Helligkeit) */
    const imgColorOn = (o) => !(o.bgImageColor === false || o.bgImageColor === 'off' || o.bgImageColor === '0' || o.bgImageColor === 0);
    function imgColorRow(on, onSet) {
        return h('div', { class: 'pb-drow' },
            h('div', { class: 'pb-drow-l' }, h('b', null, 'Farben'),
                h('small', null, on ? 'Farbig: jeder Punkt trägt die Farbe des Bildes.'
                    : 'Einfarbig: Punkte in der Farbe der Animation, nur hell und dunkel – ruhigere, sauberere Punkt-Animation (mit Scan-Licht wie bei den übrigen Motiven).')),
            h('div', { class: 'pb-seg pb-dseg' }, [[true, 'Farbig'], [false, 'Einfarbig']].map(([v, l]) =>
                h('button', { type: 'button', class: v === on ? 'is-active' : '', 'aria-pressed': v === on ? 'true' : 'false', onclick: () => onSet(v) }, l))));
    }
    /* Detailgrad des eigenen Bildes (50–300 %). Ab 200 % Standbild: Warnung, dass Intro und Animationen aus sind. withDefault: Seite */
    const DETAIL_STILL = 200;
    function detailRow(cur, onSet, withDefault, globalVal) {
        const vals = ['50', '75', '100', '125', '150', '200', '250', '300'];
        cur = vals.includes(String(cur)) ? String(cur) : withDefault ? 'default' : '200';
        const eff = +(cur === 'default' ? (globalVal || 200) : cur);
        const still = eff >= DETAIL_STILL;
        return h('div', { class: 'pb-drow' },
            h('div', { class: 'pb-drow-l' }, h('b', null, 'Detailgrad'),
                h('small', null, still ? 'Sehr fein: das Bild wird als feines Punktbild in voller Bildschirm-Auflösung gezeichnet.'
                    : 'Punktwolke: je höher, desto mehr Punkte (und Rechenleistung). Intro, Schwenken und Maus-Effekte laufen.')),
            h('select', { class: 'select pb-dsel', onchange: (e) => onSet(e.target.value) },
                (withDefault ? [['default', 'Standard (' + (globalVal || 200) + ' %)']] : []).concat(vals.map((v) => [v, v + ' %' + (+v >= DETAIL_STILL ? ' – Standbild' : '')]))
                    .map(([v, l]) => h('option', { value: v, selected: v === cur }, l))),
            still ? h('div', { class: 'notice pb-detail-warn' }, icon('shield'), h('div', null, h('b', null, 'Animationen sind abgeschaltet'),
                h('p', null, 'Ab ' + DETAIL_STILL + ' % ist das Motiv ein Standbild: kein Intro, kein Schwenken, keine Maus-Effekte. So bleibt die Seite auch auf schwächeren Geräten flüssig.'))) : null);
    }
    /* ---------- Seiten-Einstellungen: Übersicht → Bereich ----------
       Übersicht in Gruppen (Grundlagen · Aussehen · Erweitert), jede Zeile mit Status rechts. Ein Klick öffnet den Bereich als eigene
       Ansicht mit Zurück-Pfeil (statt Akkordeon). Lange Erklärtexte stehen als Tooltip (i) am Feld.
       S.pset = geöffneter Bereich ('' = Übersicht) · S.bgTab = Unterreiter der Hintergrund-Animation (Motiv · Effekte) */
    const PSET = {
        general: ['Allgemein', 'doc'], seo: ['SEO', 'search'], visibility: ['Sichtbarkeit', 'eye'],
        bg: ['Hintergrund-Animation', 'star'], look: ['Darstellung', 'sun'], pattern: ['Hintergrund-Muster', 'grid'], fx: ['Effekte & Einblenden', 'bolt'],
        layout: ['Layout', 'layers'], head: ['Kopfzeile', 'text'],
        css: ['Eigenes CSS', 'code'], lock: ['Passwort & Bot-Schutz', 'shield'], template: ['Als Vorlage speichern', 'duplicate'],
    };
    function psetGo(k, tab) {
        S.pset = k; S.psetDir = k ? 'fwd' : 'back';
        if (tab) S.bgTab = tab;
        const b = side && side.querySelector('.pb-side-body'); if (b) b.scrollTop = 0;
        renderSide();
    }
    const pcard = (title, kids, right) => h('section', { class: 'pb-pcard' }, title || right ? h('div', { class: 'pb-pcard-t' }, h('span', null, title), right || null) : null, kids);
    const pLocked = (p) => !!(p.passHash || p.passOn || p.passNew);
    const tipI = (t) => t ? h('i', { class: 'pb-tri-tip', title: t, 'aria-label': t, tabindex: '0' }, 'i') : null;

    /* Hintergrund-Animation: was zählt als „eigene Einstellung“ – nur, was zum aktuellen Motiv gehört */
    const BG_KEYS = { motif: ['bgModel', 'bgDetail', 'bgSize', 'bgImgSize'], fx: ['bgColor', 'bgFollow'] };
    const BG_ALL = [...new Set([].concat(BG_KEYS.motif, BG_KEYS.fx))];
    const bgModelOf = (p) => (p.bgModel && p.bgModel !== 'default' ? p.bgModel : PB.bg.globalModel) || 'none';
    const bgDetailOf = (p) => (p.bgDetail && p.bgDetail !== 'default' ? +p.bgDetail : +(PB.siteDetail || 200));
    function bgRelevant(p) {
        const r = new Set(['bgModel', 'bgSize', 'bgColor', 'bgFollow']);
        if (p.bgModel === 'image' || ((p.bgModel || 'default') === 'default' && PB.bg.globalModel === 'image')) r.add('bgImgSize');   // Größe des Bildes (auch beim Bild aus Design)
        if (p.bgModel === 'image' && p.bgImageMode !== 'plain') r.add('bgDetail');
        return r;
    }
    const bgOwnCount = (p, keys) => { const r = bgRelevant(p); return [...new Set(keys)].filter((k) => r.has(k) && isOwn(p, k)).length; };
    const bgTabCount = (p, t) => bgOwnCount(p, t === 'fx' ? BG_KEYS.fx : BG_KEYS.motif);
    const bgCount = (p) => bgOwnCount(p, BG_ALL);
    const motifGroup = (k) => (Object.entries(PB.bg.groups).find(([l, ks]) => l && ks.includes(k)) || [''])[0];

    /* Motiv wählen (Seite): gemeinsamer Dialog motifDialog(). „Übernehmen & einstellen“ springt zum Reiter mit den Einstellungen */
    function openMotifPicker(p) {
        motifDialog({
            value: p.bgModel || 'default', withDefault: true, image: p.bgImage,
            settingsOf: (k) => (k === 'image' ? 'Bild, Darstellung' : ''),
            onImagesChanged: () => renderSide(),
            onPick: (v, withSettings, img) => {
                p.bgModel = v;
                if (img) { p.bgImage = img.image; p.bgImageMode = img.mode || 'shape'; p.bgImageColor = img.color === false ? 'off' : 'on'; }   // gespeichertes eigenes Bild
                if (withSettings) S.bgTab = v === 'image' ? 'motif' : 'fx';
                changed(true);
            },
        });
    }

    function pageSettings() {
        const p = S.page;
        if (S.pset && !PSET[S.pset]) S.pset = '';
        const dir = S.psetDir; S.psetDir = '';
        const set = (k) => (v) => { p[k] = v; updateTop(); changed(false); };
        const F = (label, input, hint, tip) => h('div', { class: 'field' }, h('label', { class: 'label' }, label, tipI(tip)), input, hint && h('span', { class: 'hint' }, hint));
        const txt = (k, max, ph, extra) => h('input', Object.assign({ class: 'input', type: 'text', value: p[k] || '', maxlength: String(max), placeholder: ph || '', 'data-key': k, oninput: (e) => set(k)(e.target.value) }, extra || {}));
        const sw = (checked, onchange, label, sub, tip, dot) => h('label', { class: 'pb-switch pb-opt' },
            h('input', { type: 'checkbox', checked: !!checked, onchange: (e) => onchange(e.target.checked) }), h('span', { class: 'pb-switch-ui' }),
            h('span', { class: 'pb-opt-txt' }, h('b', null, label, tipI(tip), dot || null), sub ? h('small', null, sub) : null));
        const isHome = p.slug === 'startseite';
        // below: z. B. Reiter (Motiv/Effekte) – stehen mit in der klebenden Kopfzeile (eine Fläche, kein Abdeckstreifen nötig)
        const head = (title, extra, below) => h('div', { class: 'pb-pset-head' + (below ? ' has-below' : '') }, iconBtn('back', 'Zurück zur Übersicht', () => psetGo('')), h('b', null, title), extra || null, below || null);
        const chip = (t, cls) => h('span', { class: 'pb-chip' + (cls ? ' is-' + cls : '') }, t);

        /* ---------- Übersicht ---------- */
        function overview() {
            const m = bgModelOf(p), n = bgCount(p);
            const bgSub = [((p.bgModel || 'default') === 'default' ? 'Standard: ' : '') + (PB.bg.models[m] || m)]
                .concat(p.bgModel === 'image' ? [motifModeLabel({ mode: p.bgImageMode, color: imgColorOn(p) })] : []).join(' · ');
            const rows = {
                general: ['Titel, Adresse', chip('/' + pageRoute(p.slug), 'mono')],
                seo: [p.description || 'Google-Titel, Beschreibung',
                    p.noindex ? chip('Nicht indexiert') : pLocked(p) ? chip('Geschützt') : p.status === 'published' ? chip('In der Sitemap', 'ok') : chip('Sobald online')],
                visibility: [['Status', p.publishAt ? 'Planung' : null, S.original ? 'Vorschau-Link' : null, p.footer ? 'Fußzeile' : null].filter(Boolean).join(' · '),
                    p.status !== 'published' ? chip('Entwurf') : scheduled(p) ? chip('Geplant', 'warn') : h('span', { class: 'pb-chip is-ok' }, h('i', { class: 'pb-live-dot' }), 'Online')],
                bg: [bgSub, n ? chip(n + ' eigene', 'acc') : chip('Standard')],
                fx: [fxSummary(), fxOwn() ? chip(fxOwn() + ' eigene', 'acc') : chip('Standard')],
                look: [lookSummary(), ownChip(['pTheme', 'pAccent'])],
                pattern: [patName(pageBgApi().pattern()), pageBgOwn() ? chip('Eigener', 'acc') : chip('Wie die Website')],
                layout: [layoutSummary(), (p.hideNav || p.hideFoot || p.toTop || p.readProgress || isOwn(p, 'pWidth')) ? chip(p.hideNav && p.hideFoot ? 'Landingpage' : 'Eigenes', 'acc') : chip('Standard')],
                css: [p.pageCss && p.pageCss.trim() ? (p.pageCss.trim().split('\n').length === 1 ? '1 Zeile CSS' : p.pageCss.trim().split('\n').length + ' Zeilen CSS') : 'CSS nur für diese Seite', p.pageCss && p.pageCss.trim() ? chip('An', 'acc') : null],
                head: [p.showHead ? (p.headTitle || p.title || 'Überschrift über dem Inhalt') : 'Überschrift über dem Inhalt', chip(p.showHead ? 'An' : 'Aus', p.showHead ? 'acc' : '')],
                lock: [[pLocked(p) ? 'Passwort' : '', (p.captcha || 'off') !== 'off' ? 'Signal-Check' : ''].filter(Boolean).join(' + ') || 'Passwort oder Bot-Schutz',
                    chip(pLocked(p) || (p.captcha || 'off') !== 'off' ? 'An' : 'Aus', pLocked(p) || (p.captcha || 'off') !== 'off' ? 'acc' : '')],
                template: ['Für neue Seiten wiederverwenden', null],
            };
            const row = (k) => h('button', { type: 'button', class: 'pb-prow' + (k === 'bg' ? ' is-acc' : ''), 'data-pset': k, onclick: () => psetGo(k) },
                h('span', { class: 'pb-prow-ico' }, icon(PSET[k][1])),
                h('span', { class: 'pb-prow-txt' }, h('b', null, PSET[k][0]), h('small', null, rows[k][0])),
                rows[k][1], icon('arrow', 'ico pb-prow-chev'));
            const grp = (t, keys) => { keys = keys.filter(Boolean); return keys.length ? h('div', { class: 'pb-pgrp' }, h('div', { class: 'pb-pgrp-t' }, t), h('div', { class: 'pb-plist' }, keys.map(row))) : null; };
            // drei Reiter statt einer langen Liste: Inhalt · Aussehen · Veröffentlichen (Auswahl bleibt beim Zurückkommen erhalten)
            const PTABS = [
                ['content', 'Inhalt', [['Seite', ['general', 'head']], ['Wiederverwenden', [can('pages.templates') ? 'template' : null]]]],
                ['look', 'Aussehen', [['Hintergrund', ['bg', 'pattern']], ['Darstellung', ['look', 'fx', 'layout']], ['Erweitert', [can('admin') ? 'css' : null]]]],
                ['pub', 'Veröffentlichen', [['Status', ['visibility']], ['Suchmaschinen', ['seo']], ['Zugang', ['lock']]]],
            ];
            if (!PTABS.some((t) => t[0] === S.psetTab)) S.psetTab = 'content';
            const cur = PTABS.find((t) => t[0] === S.psetTab);
            return [
                h('div', { class: 'pb-seg pb-seg-wide pb-ptabs', role: 'tablist' }, PTABS.map(([k, l]) => h('button', { type: 'button', role: 'tab', class: S.psetTab === k ? 'is-active' : '',
                    'aria-selected': S.psetTab === k ? 'true' : 'false', onclick: () => { S.psetTab = k; renderSide(); } }, l))),
                ...cur[2].map(([t, keys]) => grp(t, keys)),
                // Löschen gehört nicht zu „Veröffentlichen“ – eigener Bereich ganz unten im Reiter „Inhalt“
                S.psetTab === 'content' && can('pages.delete') && S.original ? h('div', { class: 'pb-pgrp pb-pgrp-danger' }, h('div', { class: 'pb-pgrp-t' }, 'Seite entfernen'),
                    h('button', { type: 'button', class: 'pb-pdanger', onclick: () => deletePage({ title: p.title, slug: S.original, system: p.system }) }, icon('trash'), 'Diese Seite löschen …')) : null,
            ];
        }

        /* ---------- Bereiche ---------- */
        function general() {
            return [head('Allgemein'), pcard(null, [
                F('Titel der Seite', txt('title', 120, 'Titel'), isHome ? 'Die Startseite zeigt im Browser-Tab „Name | Slogan“ aus der Verwaltung.' : 'Erscheint im Browser-Tab und bei Google.'),
                F('Adresse', h('div', { class: 'pb-prefix' }, h('span', null, decodeURI(PB.site)), h('input', { class: 'input mono', type: 'text', value: p.slug, maxlength: '60', 'data-key': 'slug',
                    oninput: (e) => { p.slug = e.target.value.toLowerCase().replace(/[^a-z0-9/-]/g, '-'); e.target.value = p.slug; updateTop(); changed(false); } })),
                    isHome ? 'Die Seite mit der Adresse „startseite“ wird als Startseite (/) angezeigt.' : 'Ändern ändert auch den Link der Seite. Unterordner mit „/“ sind möglich (z. B. leistungen/beratung).')])];
        }
        function seo() {
            const box = h('div', { class: 'pb-serp-box pb-serp-sm' + (p.noindex ? ' is-off' : '') });
            const draw = () => {
                const t = p.seoTitle || (isHome ? '' : p.title) || p.title || 'Ohne Titel', d = p.description || 'Ohne Beschreibung wählt Google selbst einen Textausschnitt der Seite.';
                box.replaceChildren(h('div', { class: 'pb-serp-url' }, new URL(PB.site, location.href).host + decodeURI(new URL(PB.site, location.href).pathname) + pageRoute(p.slug)),
                    h('div', { class: 'pb-serp-title' }, t.length > 62 ? t.slice(0, 60) + ' …' : t), h('div', { class: 'pb-serp-desc' }, d.length > 160 ? d.slice(0, 157) + ' …' : d));
            };
            const cnt = h('span', { class: 'pb-count' });
            const drawCnt = () => { const n = (p.description || '').length; cnt.textContent = n + ' / 160'; cnt.className = 'pb-count' + (n >= 120 && n <= 160 ? ' is-good' : n > 160 ? ' is-bad' : ''); };
            draw(); drawCnt();
            return [head('SEO'),
                pcard('So erscheint die Seite bei Google', [box, S.original ? btn('Teilen-Vorschau (WhatsApp, Facebook …)', 'share', () => ogPreviewDialog('page', S.original), 'btn-ghost pb-sm') : null]),
                pcard(null, [
                    F('Titel für Google (optional)', txt('seoTitle', 120, isHome ? 'Name | Slogan' : p.title, { oninput: (e) => { set('seoTitle')(e.target.value); draw(); } }), 'Leer = Titel der Seite.'),
                    h('div', { class: 'field' }, h('label', { class: 'label pb-label-row' }, h('span', null, 'Beschreibung für Suchmaschinen'), cnt),
                        h('textarea', { class: 'textarea pb-ta-sm', maxlength: '300', value: p.description || '', placeholder: 'Ein bis zwei Sätze, worum es auf der Seite geht.', oninput: (e) => { set('description')(e.target.value); draw(); drawCnt(); } }),
                        h('span', { class: 'hint' }, 'Ideal sind 120–160 Zeichen.'))]),
                pcard(null, [
                    sw(p.noindex, (v) => { p.noindex = v; changed(true); }, 'Nicht bei Google und in der Sitemap', null, 'Die Seite wird für Google mit „noindex“ markiert und steht nicht in der sitemap.xml.'),
                    h('p', { class: 'hint' }, icon(p.status === 'published' && !p.noindex && !pLocked(p) ? 'check' : 'shield', 'pb-hint-ico'),
                        p.noindex ? ' Steht nicht in der sitemap.xml und wird für Google mit „noindex“ markiert.'
                            : pLocked(p) ? ' Passwortgeschützt – deshalb nicht in der Sitemap.'
                            : p.status === 'published' ? ' Steht in der sitemap.xml – Änderungen sind nach dem Speichern sofort dort eingetragen.'
                            : ' Kommt in die sitemap.xml, sobald die Seite online ist.')]),
                // eigenes Teilen-Bild (WhatsApp, Facebook …) – leer = Titelbild bzw. Standard aus Einstellungen → SEO & Teilen
                pcard('Teilen-Bild', [field({ key: 'ogImage', type: 'image', rerender: true, label: 'Eigenes Vorschaubild für diese Seite (am besten 1200 × 630 px)' }, p, null, 'page:ogImage'),
                    h('p', { class: 'hint' }, p.ogImage ? 'Wird beim Teilen dieser Seite gezeigt – vor dem Titelbild eines Beitrags.' : 'Leer = Standard-Vorschaubild aus Einstellungen → SEO & Teilen.')])];
        }
        function visibility() {
            // Seitenliste für „Danach weiterleiten auf“ (direkt per ?seite= geöffnet → noch nicht geladen)
            if (p.expireAt && !S.pages && !S.pagesLoading) { S.pagesLoading = true; api('list').then((r) => { S.pages = r.pages; S.pagesLoading = false; renderSide(); }).catch(() => { S.pagesLoading = false; }); }
            return [head('Sichtbarkeit'),
                pcard('Status', [
                    h('div', { class: 'pb-seg pb-seg-wide' },
                        h('button', { type: 'button', class: p.status === 'draft' ? 'is-active' : '', onclick: () => { setStatus('draft'); renderSide(); } }, 'Entwurf'),
                        h('button', { type: 'button', class: p.status === 'published' ? 'is-active' : '', onclick: () => { setStatus('published'); renderSide(); } }, h('i', { class: 'pb-live-dot' }), 'Online')),
                    // Status ist Teil der Seite: gilt (wie jede Änderung) erst nach „Speichern“ – auch oben in der Leiste umschaltbar
                    h('p', { class: 'hint pb-hint-sm' }, S.dirty ? 'Noch nicht gespeichert – der neue Status gilt erst nach „Speichern“ (Strg+S).' : 'Gilt nach dem Speichern. Derselbe Schalter steht auch oben in der Leiste.'),
                    // geplante Veröffentlichung: „Online“ gilt erst ab diesem Zeitpunkt
                    F('Veröffentlichen am (optional)', h('div', { class: 'pb-publish-at' },
                        h('input', { class: 'input', type: 'datetime-local', value: (p.publishAt || '').replace(' ', 'T'), onchange: (e) => {
                            p.publishAt = e.target.value ? e.target.value.replace('T', ' ') : '';
                            if (p.publishAt && p.status !== 'published') setStatus('published');   // Planen heißt: ab dann online
                            changed(true);
                        } }),
                        p.publishAt ? iconBtn('close', 'Zeitpunkt entfernen (sofort online)', () => { p.publishAt = ''; changed(true); }) : null),
                        p.publishAt && p.status === 'published'
                            ? (scheduled(p) ? 'Erscheint automatisch am ' + fmtDate(p.publishAt.replace(' ', 'T')) + ' Uhr – vorher nur für Angemeldete sichtbar.' : 'Der Zeitpunkt ist erreicht – die Seite ist online.')
                            : 'Leer = sofort beim Speichern.', 'Mit Datum erscheint die Seite erst dann. Der Status wird dafür auf „Online“ gestellt.')]),
                // Ablaufdatum: danach offline bzw. Weiterleitung auf eine andere Seite (z. B. Aktionen, Events)
                pcard('Ablaufdatum', [
                    F('Automatisch offline am (optional)', h('div', { class: 'pb-publish-at' },
                        h('input', { class: 'input', type: 'datetime-local', value: (p.expireAt || '').replace(' ', 'T'), onchange: (e) => { p.expireAt = e.target.value ? e.target.value.replace('T', ' ') : ''; changed(true); } }),
                        p.expireAt ? iconBtn('close', 'Ablaufdatum entfernen', () => { p.expireAt = ''; p.expireTo = ''; changed(true); }) : null),
                        p.expireAt ? (new Date(p.expireAt.replace(' ', 'T')) <= new Date() ? 'Abgelaufen – die Seite ist für Besucher nicht mehr erreichbar.' : 'Ab ' + fmtDate(p.expireAt.replace(' ', 'T')) + ' Uhr nicht mehr öffentlich.') : 'Leer = bleibt online.',
                        'Gegenstück zur geplanten Veröffentlichung – z. B. für Aktionen oder Events. Angemeldete sehen die Seite weiterhin.'),
                    p.expireAt ? F('Danach weiterleiten auf (optional)', selectEl(Object.assign({ '': 'Nicht weiterleiten (Seite nicht gefunden)' },
                        Object.fromEntries((S.pages || []).filter((x) => x.slug !== S.original).map((x) => [x.slug, x.title + ' (/' + pageRoute(x.slug) + ')']))), null, p.expireTo || '', (v) => { p.expireTo = v; changed(true); }),
                        'Besucher landen dann automatisch auf der gewählten Seite.') : null]),
                pcard('Teilen & Navigation', [
                    // Vorschau-Link: Entwurf ohne Anmeldung zeigen (z. B. zum Abstimmen)
                    S.original ? h('div', { class: 'pb-pinfo' }, h('span', { class: 'pb-prow-ico' }, icon('link')),
                        h('span', { class: 'pb-prow-txt' }, h('b', null, 'Vorschau-Link'), h('small', null, 'Geheim, ohne Anmeldung, 14 Tage gültig')),
                        btn('Erstellen', null, () => previewLinkDialog(pageRoute(S.original)), 'btn-ghost pb-sm')) : null,
                    h('div', { class: 'pb-pinfo' }, h('span', { class: 'pb-prow-ico' }, icon('menu')),
                        h('span', { class: 'pb-prow-txt' }, h('b', null, 'Obere Navigation'), h('small', null, 'Zentral für alle Seiten')),
                        can('pages.nav') ? btn('Bearbeiten', null, () => navEditor(S.original), 'btn-ghost pb-sm') : null)]),
                pcard('Fußzeile', [
                    sw(p.footer, (v) => { p.footer = v; changed(true); }, 'In der Fußzeile verlinken', 'z. B. Impressum, Datenschutz'),
                    p.footer ? h('div', { class: 'pb-nested' },
                        F('Name in der Fußzeile', txt('menuLabel', 30, p.title)),
                        F('Position in der Fußzeile', footerOrderEl(p), 'Ziehen oder mit den Pfeilen verschieben – gilt für alle Seiten der Fußzeile.')) : null])];
        }
        /* Fußzeile: Reihenfolge als Liste aller Fußzeilen-Seiten (statt Zahl „Kleine Zahl = weiter vorne“).
           Die neue Reihenfolge steht bis zum Speichern in p._footerOrder ('@self' = diese Seite, Rückgängig inklusive);
           der Server setzt daraus menuOrder 10, 20, 30 … für diese und die übrigen Seiten (verwaltung/api.php → save). */
        function footerOrderEl(p) {
            const box = h('ul', { class: 'pb-forder', 'aria-label': 'Reihenfolge der Fußzeile' });
            const name = (x) => x.menuLabel || x.title || x.slug;
            const items = () => {
                const list = (S.pages || []).filter((x) => x.footer && x.slug !== S.original)
                    .map((x) => ({ key: x.slug, label: name(x), order: x.menuOrder ?? 50, created: x.created || '', draft: x.status !== 'published' }))
                    .concat({ key: '@self', label: name(p) || 'Diese Seite', order: p.menuOrder ?? 50, created: p.created || '9999', self: true });
                if (Array.isArray(p._footerOrder)) {
                    const at = (k) => { const i = p._footerOrder.indexOf(k); return i < 0 ? 999 : i; };
                    return list.sort((a, b) => at(a.key) - at(b.key));
                }
                return list.sort((a, b) => a.order - b.order || String(a.created).localeCompare(String(b.created)));
            };
            const move = (from, to) => {
                const list = items();
                if (to < 0 || to >= list.length || from === to) return;
                const [x] = list.splice(from, 1); list.splice(to, 0, x);
                p._footerOrder = list.map((it) => it.key);
                const i = p._footerOrder.indexOf('@self'), n = list.length;
                p.menuOrder = Math.min(99, n <= 9 ? (i + 1) * 10 : i + 1);   // wie pb_footer_order_value()
                changed(false); draw();
            };
            let dragFrom = -1;
            function draw() {
                const list = items();
                box.replaceChildren(...list.map((it, i) => {
                    const li = h('li', { class: 'pb-forder-item' + (it.self ? ' is-self' : ''), draggable: 'true',
                            ondragstart: (e) => { dragFrom = i; li.classList.add('is-drag'); try { e.dataTransfer.setData('text/plain', String(i)); e.dataTransfer.effectAllowed = 'move'; } catch (er) { /* egal */ } },
                            ondragend: () => { li.classList.remove('is-drag'); box.querySelectorAll('.is-over').forEach((x) => x.classList.remove('is-over')); },
                            ondragover: (e) => { e.preventDefault(); li.classList.add('is-over'); },
                            ondragleave: () => li.classList.remove('is-over'),
                            ondrop: (e) => { e.preventDefault(); li.classList.remove('is-over'); if (dragFrom >= 0) move(dragFrom, i); dragFrom = -1; } },
                        h('span', { class: 'pb-forder-grip', title: 'Ziehen zum Verschieben', 'aria-hidden': 'true' }, '⋮⋮'),
                        h('span', { class: 'pb-forder-pos' }, String(i + 1)),
                        h('span', { class: 'pb-forder-name' }, it.label, it.self ? h('i', null, 'diese Seite') : it.draft ? h('small', null, 'Entwurf – noch nicht sichtbar') : null),
                        h('span', { class: 'pb-forder-btns' },
                            iconBtn('down', 'Weiter nach vorne', () => move(i, i - 1), 'pb-forder-up' + (i === 0 ? ' is-off' : '')),
                            iconBtn('down', 'Weiter nach hinten', () => move(i, i + 1), i === list.length - 1 ? 'is-off' : '')));
                    return li;
                }));
                box.querySelectorAll('.is-off').forEach((b) => (b.disabled = true));
            }
            draw();
            if (!S.pages) api('list').then((r) => { S.pages = r.pages || []; draw(); }).catch(() => { /* Liste fehlt – nur diese Seite */ });
            return box;
        }
        function headSec() {
            return [head('Kopfzeile'), pcard(null, [
                sw(p.showHead, (v) => { p.showHead = v; changed(true); }, 'Kopfzeile anzeigen', 'Überschrift und Untertitel über dem Inhalt'),
                p.showHead ? h('div', { class: 'pb-nested' },
                    F('Überschrift', txt('headTitle', 120, p.title), 'Leer = Titel der Seite.'),
                    F('Untertitel', h('textarea', { class: 'textarea pb-ta-sm', maxlength: '400', value: p.headText || '', oninput: (e) => set('headText')(e.target.value) })))
                    : h('p', { class: 'hint' }, 'Tipp: Ohne Kopfzeile eignet sich ein „Titelbereich“-Baustein als Einstieg.')])];
        }
        /* Effekte für Inhalte je Seite: Standard = Gestaltung → Design → Darstellung (PB.siteFx) */
        function fxEff() {
            const g = PB.siteFx || { read: true, head: 'words', tilt: true };
            return {
                read: p.fxRead === 'on' ? true : p.fxRead === 'off' ? false : g.read,
                head: FX_HEAD[p.fxHead] && p.fxHead !== 'default' ? p.fxHead : g.head,
                tilt: p.fxTilt === 'on' ? true : p.fxTilt === 'off' ? false : g.tilt,
            };
        }
        function fxOwn() { return ['fxRead', 'fxHead', 'fxTilt', 'fxMotion'].filter((k) => isOwn(p, k)).length; }
        function fxSummary() {
            const e = fxEff(), mo = p.fxMotion === 'on' ? true : p.fxMotion === 'off' ? false : G().motion !== false;
            return [mo ? 'Einblenden' : '', e.read ? 'Lesbarkeit' : '', e.head !== 'none' ? FX_HEAD[e.head] : '', e.tilt ? '3D-Bilder' : ''].filter(Boolean).join(' · ') || 'Alle aus';
        }
        /* Darstellung, Muster, Layout, Übergang je Seite: Standard = Gestaltung → Design (PB.siteFx) */
        const G = () => PB.siteFx || {};
        const ownChip = (keys) => { const n = keys.filter((k) => isOwn(p, k)).length; return n ? chip(n + ' eigene', 'acc') : chip('Standard'); };
        const THEME_TXT = { system: 'Wie Gerät', dark: 'Dunkel', light: 'Hell' };
        function lookSummary() {
            return [p.pTheme === 'dark' ? 'Immer dunkel' : p.pTheme === 'light' ? 'Immer hell' : 'Hell/Dunkel: Standard', p.pAccent ? 'Eigene Akzentfarbe' : ''].filter(Boolean).join(' · ');
        }
        function layoutSummary() {
            return [p.hideNav && p.hideFoot ? 'Landingpage' : [p.hideNav ? 'Ohne Menüleiste' : '', p.hideFoot ? 'Ohne Fußzeile' : ''].filter(Boolean).join(' · '),
                p.pWidth === 'narrow' ? 'Schmal' : p.pWidth === 'wide' ? 'Breit' : '', p.toTop ? 'Nach oben' : '', p.readProgress ? 'Lesefortschritt' : ''].filter(Boolean).join(' · ') || 'Menüleiste, Fußzeile, Breite, Nach-oben-Knopf';
        }
        function lookSec() {
            const g = G(), acc = p.pAccent || g.accent || '#2f6bff';
            return [head('Darstellung'), pcard(null, [
                triRow(p, 'pTheme', 'Hell / Dunkel', 'Erzwingt die Darstellung auf dieser Seite, z. B. eine Galerie immer dunkel. Der Umschalter für Besucher ist dann ausgeblendet.', { dark: 'Dunkel', light: 'Hell' }),
                h('div', { class: 'pb-tri-row' }, h('span', { class: 'pb-tri-label' }, 'Akzentfarbe', tipI('Eigene Farbe nur für diese Seite – z. B. für eine Partner- oder Markenseite. Gilt für Buttons, Markierungen und die Punkt-Animation.'), ownDot(p, 'pAccent', () => { p.pAccent = ''; })),
                    h('div', { class: 'pb-tri', role: 'group', 'aria-label': 'Akzentfarbe' },
                        h('button', { type: 'button', class: p.pAccent ? '' : 'is-active', onclick: () => { p.pAccent = ''; changed(true); } }, 'Standard'),
                        h('button', { type: 'button', class: p.pAccent ? 'is-active' : '', onclick: () => { if (!p.pAccent) { p.pAccent = Object.keys(PB.bg.colorPresets || {}).find((x) => x !== g.accent) || '#3aa0ff'; changed(true); } } }, 'Eigene'))),
                p.pAccent ? h('div', { class: 'pb-color-row pb-light-colors' },
                    h('input', { type: 'color', class: 'pb-color-input', value: acc, oninput: (e) => { p.pAccent = e.target.value; changed(false); } }),
                    Object.entries(PB.bg.colorPresets || {}).map(([hex, name]) => h('button', { type: 'button', class: 'pb-swatch' + (p.pAccent === hex ? ' is-active' : ''), title: name, style: 'background:' + hex, onclick: () => { p.pAccent = hex; changed(true); } }))) : null,
                ]),
                h('p', { class: 'hint' }, 'Standard aus Gestaltung → Design: ' + (THEME_TXT[g.theme] || 'Wie Gerät') + ' · Akzent ' + String(g.accent || '#2f6bff').toUpperCase() + '.')];
        }
        /* Hintergrund-Muster je Seite: EIN Schalter „Wie die Website“ / „Eigener Hintergrund“ statt Standard/An/Aus je Zeile.
           Eigener Hintergrund = p.bgPattern + p.bgPatOpts (beim Umschalten mit den Werten der Website gefüllt) · Editor: bgLayers() */
        const pageBgOwn = () => (!!p.bgPattern && p.bgPattern !== 'default') || Object.keys(patOpts()).length > 0;
        const pageBgApi = () => {
            const g = G(), glob = g.patOpts || {}, o = patOpts(), own = pageBgOwn();
            const F = Object.fromEntries((SCHEMA.design ? SCHEMA.design.fields : []).map((f) => [f.key, f]));
            const get = (k) => (own && k in o ? o[k] : (k in glob ? glob[k] : (F[k] || {}).default));
            const m = bgModelOf(p);
            return { F, get, readOnly: !own,
                setMany: (vals) => { Object.assign(o, vals); changed(true); },
                pattern: () => (own && p.bgPattern && p.bgPattern !== 'default' ? p.bgPattern : (g.pattern || 'rings')),
                setPattern: (v) => { p.bgPattern = v; },
                std: { own: (k) => k in o, clear: (keys) => { keys.forEach((k) => { delete o[k]; }); changed(true); } },   // „Std“ = wie Gestaltung → Design
                motif: { name: PB.bg.models[m] || m, sub: (p.bgModel || 'default') === 'default' ? 'Wie die Website' : 'Eigenes Motiv dieser Seite', go: () => psetGo('bg') } };
        };
        function patternSec() {
            const own = pageBgOwn(), g = G();
            return [head('Hintergrund-Muster'), pcard(null, [
                h('div', { class: 'pb-seg pb-seg-wide' }, [[false, 'Wie die Website'], [true, 'Eigener Hintergrund']].map(([v, l]) =>
                    h('button', { type: 'button', class: own === v ? 'is-active' : '', 'aria-pressed': own === v ? 'true' : 'false', onclick: () => {
                        if (v === own) return;
                        if (v) { p.bgPattern = g.pattern || 'rings'; p.bgPatOpts = {}; }   // Startpunkt = Muster der Website, alles andere „Std“
                        else { p.bgPattern = 'default'; p.bgPatOpts = {}; }
                        changed(true);
                    } }, l))),
                h('p', { class: 'hint' }, own ? 'Diese Seite hat ein eigenes Muster. Alles auf „Std“ folgt weiter Gestaltung → Design.'
                    : 'Die Seite übernimmt Gestaltung → Design: ' + patName(g.pattern || 'rings') + '. „Eigener Hintergrund“ übernimmt das Muster als Startpunkt, alles andere bleibt auf „Std“.')]),
                bgLayers(pageBgApi())];
        }
        /* Eigene Muster-Einstellungen dieser Seite (p.bgPatOpts: Schlüssel wie in Gestaltung → Design, fehlend = Standard).
           Gezeigt wird, was zum hier wirksamen Muster gehört; Prüfung: pb_pat_opts_clean() in inc/pages.php */
        const patOpts = () => { if (!p.bgPatOpts || Array.isArray(p.bgPatOpts) || typeof p.bgPatOpts !== 'object') p.bgPatOpts = {}; return p.bgPatOpts; };
        function layoutSec() {
            const landing = !!(p.hideNav && p.hideFoot);
            return [head('Layout'),
                pcard('Landingpage', [
                    sw(landing, (v) => { p.hideNav = v; p.hideFoot = v; changed(true); }, 'Landingpage-Modus', 'Menüleiste und Fußzeile aus – für Kampagnen- und Aktionsseiten', 'Die Seite steht für sich: kein Menü, keine Fußzeile. Ideal für Werbeanzeigen oder QR-Codes.'),
                    landing ? null : h('div', { class: 'pb-nested' },
                        sw(p.hideNav, (v) => { p.hideNav = v; changed(true); }, 'Menüleiste ausblenden'),
                        sw(p.hideFoot, (v) => { p.hideFoot = v; changed(true); }, 'Fußzeile ausblenden')),
                    p.hideNav ? h('div', { class: 'pb-pwarn' }, icon('shield'), h('span', null, 'Ohne Menüleiste gibt es keinen Weg zurück und keinen Hell/Dunkel-Umschalter – am besten einen Button „Zur Startseite“ einbauen.')) : null]),
                pcard('Inhalt', [
                    triRow(p, 'pWidth', 'Inhaltsbreite', 'Schmal (820 px) für Textseiten, breit (1600 px) für Galerien. Standard = 1280 px.', { narrow: 'Schmal', wide: 'Breit' }),
                    sw(p.toTop, (v) => { p.toTop = v; changed(true); }, '„Nach oben“-Knopf', 'Erscheint unten rechts, sobald man ein Stück gescrollt hat'),
                    sw(p.readProgress, (v) => { p.readProgress = v; changed(true); }, 'Lesefortschritt', 'Dünner Balken in Akzentfarbe am oberen Rand – gut für lange Seiten')])];
        }
        function cssSec() {
            return [head('Eigenes CSS'), pcard(null, [
                F('CSS nur für diese Seite', h('textarea', { class: 'textarea mono pb-css-ta', rows: '12', spellcheck: 'false', maxlength: '20000', placeholder: '.page-title { letter-spacing: .1em; }', value: p.pageCss || '', oninput: (e) => { p.pageCss = e.target.value; changed(false); } }),
                    'Wird nach dem Website-CSS geladen. In der Vorschau nach kurzer Pause sichtbar.', 'Nur für Admins. Fehler können das Aussehen dieser Seite stören – im Zweifel leeren.'),
                h('div', { class: 'pb-pwarn' }, icon('shield'), h('span', null, 'Nur mit der Berechtigung „Admin“ sichtbar und speicherbar.'))])];
        }
        function fxSec() {
            const g = PB.siteFx || { read: true, head: 'words', tilt: true };
            const std = 'Standard aus Gestaltung → Design → Darstellung: ' + [g.motion !== false ? 'Einblenden an' : 'Einblenden aus', g.read ? 'Lesbarkeit an' : 'Lesbarkeit aus', 'Überschriften ' + (FX_HEAD[g.head] || 'aus'), g.tilt ? '3D-Bilder an' : '3D-Bilder aus'].join(' · ') + '.';
            return [head('Effekte & Einblenden'), pcard(null, [
                triRow(p, 'fxMotion', 'Einblenden', 'Inhalte gleiten beim ersten Besuch sanft ins Bild. Für lange Textseiten (Impressum, Datenschutz) eher aus.', { on: 'An', off: 'Aus' }),
                triRow(p, 'fxRead', 'Lesbarkeit', 'Kacheln werden deckender; Texte auf freien Flächen (z. B. im Titelbereich über der Animation) bekommen einen weichen, unscharfen Hof.'),
                triRow(p, 'fxHead', 'Überschriften', 'Seitentitel und Kachel-Überschriften beim ersten Aufruf: Wort für Wort einblenden, wie getippt oder wirbelnd.', { none: 'Aus', words: 'Wörter', type: 'Tippen', swirl: 'Wirbel' }),
                triRow(p, 'fxTilt', '3D-Bilder', 'Bilder kippen beim Überfahren mit der Maus leicht zur Seite (nur am Computer).'),
                h('p', { class: 'hint' }, std),
                h('p', { class: 'hint' }, 'Den Einblend-Stil je Baustein (Hochgleiten, Seitlich, Zoomen …) stellst du am Baustein unter „Design → Einblenden“ ein.')])];
        }
        function lock() {
            const on = pLocked(p);
            return [head('Passwortschutz'), pcard(null, [
                // gespeichert wird nur ein Hash; „Neues Passwort“ ersetzt das bisherige
                sw(on, (v) => { p.passOn = v; if (!v) { p.passHash = ''; p.passNew = ''; } changed(true); }, 'Seite mit Passwort schützen', null,
                    'Besucher sehen den Inhalt erst nach Eingabe des Passworts. Nicht in der Sitemap, nicht bei Suchmaschinen. Angemeldete sehen die Seite immer.'),
                on ? h('div', { class: 'pb-nested' }, F(p.passHash ? 'Neues Passwort' : 'Passwort',
                    h('input', { class: 'input', type: 'text', autocomplete: 'off', spellcheck: 'false', maxlength: '200', value: p.passNew || '', placeholder: p.passHash ? '•••••• (gesetzt)' : 'Passwort festlegen',
                        oninput: (e) => { p.passNew = e.target.value; changed(false); } }),
                    (p.passHash ? 'Ein Passwort ist gesetzt (nur verschlüsselt gespeichert). Leer lassen = bisheriges behalten.' : 'Erst mit Passwort ist die Seite geschützt. Nach dem Speichern wird es nur verschlüsselt abgelegt.') + ' Mindestens 6 Zeichen.')) : null]),
                // Bot-Schutz „Signal-Check“ (inc/captcha.php): kurze Prüfung, bevor die Seite erscheint
                pcard('Bot-Schutz (Signal-Check)', [
                    h('div', { class: 'pb-tri pbc-seg pb-cap-seg', role: 'group', 'aria-label': 'Bot-Schutz' },
                        [['off', 'Aus', 'Kein Signal-Check'], ['invisible', 'Unsichtbar', 'Läuft im Hintergrund, nur bei Verdacht sichtbar'], ['normal', 'Normal', 'Ein Klick – Zusatzaufgabe nur bei Verdacht'], ['strict', 'Streng', 'Immer „Bild scharf stellen“']]
                            .map(([v, l, t]) => h('button', { type: 'button', title: t, class: (p.captcha || 'off') === v ? 'is-active' : '', 'aria-pressed': (p.captcha || 'off') === v ? 'true' : 'false',
                                onclick: () => { p.captcha = v; changed(true); } }, l))),
                    h('p', { class: 'hint' }, (p.captcha || 'off') === 'off'
                        ? 'Für sensible Seiten: Besucher bestätigen vor dem Öffnen kurz, dass sie keine Bots sind – ohne Google, ohne Cookies von Dritten.'
                        : 'Vor der Seite erscheint eine kurze Prüfung; bestanden gilt sie 1 Stunde. Angemeldete und die Vorschau sehen die Seite direkt. Formulare und Logins: Einstellungen → Bot-Schutz.')])];
        }
        function template() {
            const name = h('input', { class: 'input', type: 'text', maxlength: '80', value: p.title + ' (Vorlage)' });
            return [head('Als Vorlage speichern'), pcard(null, [
                h('p', { class: 'hint pb-hint-top' }, 'Speichert Bausteine, Design und Hintergrund-Animation als Vorlage. Bei „Neue Seite“ steht sie unter „Eigene Vorlagen“ (Titel, Adresse und SEO-Texte werden nicht übernommen).'),
                F('Name der Vorlage', name),
                btn('Als Vorlage speichern', 'duplicate', async () => {
                    const label = name.value.trim();
                    if (!label) { name.focus(); return; }
                    try {
                        await api('template_save', { body: { label, desc: '', page: S.page } });
                        toast('Vorlage „' + label + '“ gespeichert');
                    } catch (e) { toast(e.message, 'err'); }
                }, 'btn-primary pb-pblock')])];
        }

        /* ---------- Hintergrund-Animation ---------- */
        function bg() {
            const m = bgModelOf(p);
            const tabs = [['motif', 'Motiv']];
            if (m !== 'none') tabs.push(['fx', 'Effekte']);
            if (!tabs.some(([k]) => k === S.bgTab)) S.bgTab = 'motif';
            const n = bgCount(p);
            return [
                head('Hintergrund-Animation', h('button', { type: 'button', class: 'pb-pset-reset', disabled: !n, title: 'Alle eigenen Werte dieser Seite auf Standard (Gestaltung → Design)', onclick: async () => {
                    if (!(await confirmBox('Alle ' + bgCount(p) + ' eigenen Einstellungen der Hintergrund-Animation auf Standard zurücksetzen? Das eigene Bild und die Darstellung bleiben erhalten.', 'Zurücksetzen'))) return;
                    BG_ALL.forEach((k) => { p[k] = 'default'; });
                    changed(true); toast('Auf Standard zurückgesetzt');
                } }, icon('undo'), h('span', null, 'Standard')),
                tabs.length > 1 ? h('div', { class: 'pb-seg pb-seg-wide pb-pset-tabs', role: 'tablist' }, tabs.map(([k, l]) => {
                    const c = bgTabCount(p, k);
                    return h('button', { type: 'button', role: 'tab', class: S.bgTab === k ? 'is-active' : '', 'aria-selected': S.bgTab === k ? 'true' : 'false',
                        onclick: () => { S.bgTab = k; const b = side.querySelector('.pb-side-body'); if (b) b.scrollTop = 0; renderSide(); } }, l, c ? h('i', { class: 'pb-pset-badge' }, String(c)) : null);
                })) : null),
                S.bgTab === 'fx' ? bgFx() : bgMotif(m),
                h('p', { class: 'pb-pset-legend' }, h('span', { class: 'pb-own is-static' }), 'eigene Wahl dieser Seite (Klick setzt zurück) · alles andere folgt Gestaltung → Design. Bewegung in der Vorschau: Schalter „Animation“ oben.'),
            ];
        }
        function bgMotif(m) {
            const key = p.bgModel || 'default', img = p.bgModel === 'image';
            const out = [pcard('Motiv', h('div', { class: 'pb-pmotif' },
                h('span', { class: 'pb-motif-ico' }, motifSvg(motifIconOf(m))),
                h('span', { class: 'pb-motif-txt' }, h('b', null, PB.bg.models[m] || m),
                    h('small', null, key === 'default' ? 'Standard aus Gestaltung → Design' : (motifGroup(m) || 'Eigene Wahl') + ' · nur diese Seite')),
                btn('Ändern', 'pencil', () => openMotifPicker(p), 'btn-ghost pb-sm')), ownDot(p, 'bgModel'))];
            if (m === 'none') { out.push(h('p', { class: 'hint pb-pnote' }, 'Keine Animation – die Seite zeigt nur den ruhigen Hintergrund.')); return out; }
            if (key === 'default' && m === 'image') out.push(h('p', { class: 'hint pb-pnote' }, 'Bild und Darstellung stellst du hier ein, sobald du das Motiv für diese Seite auf „Eigenes Bild“ setzt – sonst gilt Gestaltung → Design.'));
            if (img) {
                out.push(pcard('Bild', [field({ key: 'bgImage', type: 'image', rerender: true, label: p.bgImageMode === 'photo' || p.bgImageMode === 'plain' ? 'Foto, Logo oder Grafik (JPG, PNG oder WebP)' : 'Silhouette als PNG (dunkle Form auf hellem oder transparentem Grund)' }, p, null, 'page:bgImage'),
                    bgImageSaveRow(p, () => renderSide())]));
                const mode = ['photo', 'plain'].includes(p.bgImageMode) ? p.bgImageMode : 'shape';
                out.push(pcard('Darstellung', [
                    h('div', { class: 'pb-modes' }, [['shape', 'Silhouette'], ['photo', 'Punktbild'], ['plain', 'Normales Bild']].map(([v, l]) =>
                        h('button', { type: 'button', class: 'pb-mode' + (mode === v ? ' is-active' : ''), 'aria-pressed': mode === v ? 'true' : 'false', onclick: () => { p.bgImageMode = v; changed(true); } }, h('i', { class: 'pb-mode-' + v }), l))),
                    h('p', { class: 'hint' }, BG_MODE_TXT[mode])]));
                if (mode !== 'plain') {
                    const col = imgColorOn(p);
                    out.push(pcard('Farben', [
                        h('div', { class: 'pb-tri pb-tri-full' }, [[true, 'Farbig'], [false, 'Einfarbig']].map(([v, l]) =>
                            h('button', { type: 'button', class: col === v ? 'is-active' : '', 'aria-pressed': col === v ? 'true' : 'false', onclick: () => { p.bgImageColor = v ? 'on' : 'off'; changed(true); } }, l))),
                        h('p', { class: 'hint' }, col ? 'Jeder Punkt trägt die Farbe des Bildes.' : 'Punkte in der Farbe der Animation, nur hell und dunkel – ruhigere Punkt-Animation mit Scan-Licht wie bei den übrigen Motiven.')]));
                    out.push(detailCard());
                }
            }
            const sizes = PB.bg.sizes || {};
            const short = (l) => String(l).replace(/ \(.*\)$/, '').replace(' %', '');
            // Größen-Karte: k = bgSize (alles zusammen) bzw. bgImgSize (nur das eigene Bild gegenüber dem Hintergrund)
            const sizeCard = (k, title, glob, hint) => pcard(title, [h('div', { class: 'pb-tri pb-tri-full' }, [['default', 'Std.']].concat(Object.entries(sizes).map(([s, l]) => [s, short(l)])).map(([v, l]) =>
                h('button', { type: 'button', class: (animCur(p, k) === v ? 'is-active' : ''), title: v === 'default' ? 'Standard (' + short(sizes[glob] || '100') + ' %)' : sizes[v], onclick: () => { p[k] = v; changed(true); } }, l))),
                hint ? h('p', { class: 'hint' }, hint) : null],
                h('span', { class: 'pb-pcard-r' }, animCur(p, k) === 'default' ? 'Standard = ' + short(sizes[glob] || '100') + ' %' : sizes[p[k]], ownDot(p, k)));
            const ownImg = p.bgModel === 'image' || ((p.bgModel || 'default') === 'default' && PB.bg.globalModel === 'image');
            out.push(sizeCard('bgSize', ownImg ? 'Größe (gesamt)' : 'Größe', PB.bg.globalSize, ownImg ? 'Bild und Hintergrund zusammen.' : null));
            if (ownImg) out.push(sizeCard('bgImgSize', 'Größe des Bildes', PB.bg.globalImgSize,
                'Nur das Bild – der Hintergrund bleibt gleich groß. So passt das Verhältnis, wenn das Bild viel Rand hat oder das Motiv zu klein bzw. zu groß wirkt.'));
            return out;
        }
        function detailCard() {
            const VALS = ['default', '50', '75', '100', '125', '150', '200', '250', '300'];
            const glob = +(PB.siteDetail || 200);
            const idx = Math.max(0, VALS.indexOf(String(p.bgDetail || 'default')));
            const lab = h('span', { class: 'pb-range-val' });
            const warn = h('div', { class: 'pb-pwarn' }, icon('shield'), h('span', null, h('b', null, 'Standbild'), ' – ab ' + DETAIL_STILL + ' % laufen Intro, Schwenken und Maus-Effekte nicht. Spart Leistung.'));
            const upd = (i) => { const v = VALS[i]; lab.textContent = v === 'default' ? 'Standard (' + glob + ' %)' : v + ' %'; warn.hidden = (v === 'default' ? glob : +v) < DETAIL_STILL; };
            const rng = h('input', { class: 'pb-range', type: 'range', min: '0', max: String(VALS.length - 1), step: '1', value: String(idx), 'aria-label': 'Detailgrad',
                oninput: (e) => upd(+e.target.value), onchange: (e) => { p.bgDetail = VALS[+e.target.value]; changed(true); } });
            upd(idx);
            return pcard('Detailgrad', [rng, h('div', { class: 'pb-range-scale' }, ['Std.', '50', '100', '150', '200', '300 %'].map((t) => h('span', null, t))), warn,
                h('p', { class: 'hint' }, 'Mehr Punkte = feiner, aber mehr Rechenleistung.')], h('span', { class: 'pb-pcard-r' }, lab, ownDot(p, 'bgDetail')));
        }
        function bgFx() {
            const out = [];
            const col = animCur(p, 'bgColor');
            const glob = PB.bg.globalColor ? 'eigene Farbe ' + PB.bg.globalColor.toUpperCase() : 'Akzentfarbe';
            out.push(pcard('Farbe', [
                h('div', { class: 'pb-tri pb-tri-full' }, [['default', 'Standard'], ['custom', 'Eigene Farbe']].map(([v, l]) =>
                    h('button', { type: 'button', class: col === v ? 'is-active' : '', onclick: () => { p.bgColor = v; if (v === 'custom' && !p.bgColorHex) p.bgColorHex = PB.bg.globalColor || '#2f6bff'; changed(true); } }, l))),
                col === 'custom' ? h('div', { class: 'pb-color-row pb-pcolors' },
                    h('input', { type: 'color', class: 'pb-color-input', value: p.bgColorHex || PB.bg.globalColor || '#2f6bff', 'aria-label': 'Eigene Farbe', oninput: (e) => { p.bgColorHex = e.target.value; changed(false); } }),
                    Object.entries(PB.bg.colorPresets || {}).map(([hex, name]) => h('button', { type: 'button', class: 'pb-swatch' + (p.bgColorHex === hex ? ' is-active' : ''), title: name, style: 'background:' + hex,
                        onclick: () => { p.bgColorHex = hex; changed(true); } })))
                    : h('p', { class: 'hint' }, 'Akzente, Scan-Linie und Raster wie unter Gestaltung → Design (zurzeit: ' + glob + ').')],
                h('span', { class: 'pb-pcard-r' }, ownDot(p, 'bgColor'))));
            out.push(pcard('Bewegung', [
                triRow(p, 'bgFollow', 'Folgt der Maus', 'Motiv neigt sich zur Maus, Punkte weichen dem Zeiger aus.'),
                p.bgModel === 'image' && p.bgImageMode !== 'plain' && bgDetailOf(p) >= DETAIL_STILL
                    ? h('div', { class: 'pb-pwarn' }, icon('shield'), h('span', null, 'Der Detailgrad steht auf Standbild – Maus-Effekte laufen dann nicht.')) : null]));
            return out;
        }

        const VIEWS = { general, seo, visibility, bg, look: lookSec, pattern: patternSec, fx: fxSec, layout: layoutSec, head: headSec, css: cssSec, lock, template };
        if (S.pset === 'css' && !can('admin')) S.pset = '';
        // Bereich ohne Berechtigung oder unbekannt → zurück zur Übersicht
        if (S.pset && !VIEWS[S.pset]) S.pset = '';
        if (S.pset === 'template' && !can('pages.templates')) S.pset = '';
        return h('div', { class: 'pb-pset' + (dir ? ' is-in-' + dir : '') }, S.pset ? VIEWS[S.pset]() : overview());
    }
    const FX_HEAD = { none: 'Aus', words: 'Wort für Wort', type: 'Schreibmaschine', swirl: 'Wirbel' };   // Überschriften-Effekt (headFx / fxHead)
    const BG_MODE_SHORT = { shape: 'Silhouette', photo: 'Punktbild', plain: 'Normales Bild' };
    // gespeichertes Bild: Darstellung + „einfarbig“ (Farben aus), z. B. „Punktbild · einfarbig“
    const motifModeLabel = (r) => (BG_MODE_SHORT[r.mode] || 'Silhouette') + (r.mode !== 'plain' && r.color === false ? ' · einfarbig' : '');
    const BG_MODE_TXT = {
        shape: 'Umriss und Zeichenlinien aus Punkten, Flächen gefüllt – gut für Logos, Karten, Strecken.',
        photo: 'Das ganze Motiv aus feinen Punkten – gut für Fotos und Artworks.',
        plain: 'Das Bild selbst (Hintergrund wird automatisch entfernt), schwenkt sacht mit – braucht am wenigsten Leistung.',
    };

    /* ================================================================== FELDER */
    const LINKS = [['', 'Startseite'], ['kontakt', 'Kontakt'], ['impressum', 'Impressum'], ['datenschutz', 'Datenschutz']];
    const linkList = h('datalist', { id: 'pb-links' });
    document.body.append(linkList);
    function refreshLinks() {
        // jede Adresse nur einmal: zuerst die echten Seiten (mit ihrem Titel), dann feste Ziele, die es noch nicht gibt
        // (früher standen „kontakt“, „blog“ … doppelt in der Auswahl – einmal fest, einmal als Seite)
        const seen = new Map();
        (S.pages || []).forEach((p) => { const v = pageRoute(p.slug); if (!seen.has(v)) seen.set(v, p.title + (p.status !== 'published' ? ' (Entwurf)' : '')); });
        LINKS.forEach(([v, l]) => { if (!seen.has(v)) seen.set(v, l); });
        // Kontaktformular mit vorgewählter Kategorie (inc/contact.php liest ?kategorie=)
        (PB.contactTargets || []).forEach((t) => { const v = pageRoute(t.slug) + '?kategorie=' + encodeURIComponent(t.cat); if (!seen.has(v)) seen.set(v, 'Kontakt · Kategorie „' + t.cat + '“ vorgewählt'); });
        linkList.replaceChildren(...[...seen].map(([v, l]) => h('option', { value: v }, l)));
    }
    api('list').then((r) => { S.pages = r.pages; refreshLinks(); }).catch(() => refreshLinks());

    /* Auswahlliste; groups (optional) = { Überschrift: [Schlüssel, …] } → <optgroup> */
    /* Motiv-Auswahl der Hintergrund-Animation: Kategorien als Reiter, darunter die Motive als Kacheln.
       groups: { Überschrift: [Schlüssel] } – die Gruppe '' (z. B. „Wie in den Einstellungen“) steht als eigener Knopf oben. */
    function motifPicker(options, groups, value, onchange, gearFor) {   // gearFor(k): Funktion für das Zahnrad an der Kachel (z. B. Tastatur) oder null
        const cats = Object.entries(groups).filter(([label]) => label);
        const top = (groups[''] || []).filter((k) => k in options);
        let tab = (cats.find(([, keys]) => keys.includes(value)) || cats[0])[0];
        const box = h('div', { class: 'pb-motif' });
        const pick = (k) => { value = k; onchange(k); render(); };
        function render() {
            const keys = (cats.find(([l]) => l === tab) || cats[0])[1].filter((k) => k in options);
            // Aktuelle Auswahl immer sichtbar – ein Reiter („Länder“ …) ist nur eine Liste, erst ein Klick auf ein Motiv wählt es
            const curCat = (cats.find(([, ks]) => ks.includes(value)) || [''])[0];
            const browsing = curCat && curCat !== tab;
            box.replaceChildren(...[
                h('div', { class: 'pb-motif-cur' + (browsing ? ' is-browsing' : '') },
                    h('span', { class: 'pb-motif-cur-k' }, 'Gewählt'),
                    h('b', null, options[value] || value),
                    curCat ? h('span', { class: 'pb-motif-cur-cat' }, curCat) : null,
                    value === 'default' && options[PB.bg.globalModel] ? h('span', { class: 'pb-motif-cur-cat' }, '= ' + options[PB.bg.globalModel]) : null,
                    browsing ? h('span', { class: 'pb-motif-cur-hint' }, 'Zum Wechseln unten ein Motiv anklicken') : null),
                top.length ? h('div', { class: 'pb-motif-top' }, top.map((k) => h('button', { type: 'button', class: 'pb-motif-item' + (value === k ? ' is-active' : ''), 'aria-pressed': value === k ? 'true' : 'false', onclick: () => pick(k) }, options[k]))) : null,
                h('div', { class: 'pb-motif-tabs', role: 'tablist' }, cats.map(([l, ks]) => h('button', { type: 'button', role: 'tab', 'aria-selected': l === tab ? 'true' : 'false',
                    class: (l === tab ? 'is-active' : '') + (ks.includes(value) ? ' has-value' : ''), onclick: () => { tab = l; render(); } }, l))),
                h('div', { class: 'pb-motif-grid' + (keys.length > 8 ? ' is-dense' : '') }, keys.map((k) => {
                    const tile = h('button', { type: 'button', class: 'pb-motif-item' + (value === k ? ' is-active' : ''), 'aria-pressed': value === k ? 'true' : 'false', onclick: () => pick(k) }, options[k]);
                    const gear = gearFor && gearFor(k);
                    return gear ? h('div', { class: 'pb-motif-cell' + (value === k ? ' is-active' : '') }, tile,
                        h('button', { type: 'button', class: 'pb-motif-gear', title: options[k] + ' einstellen', 'aria-label': options[k] + ' einstellen', onclick: () => gear(k) }, icon('settings'))) : tile;
                }))].filter(Boolean));
        }
        render();
        return box;
    }

    /* Dialog „Motiv wählen“ (Verwaltung → Design und Pagebuilder → Seite): Suche, Kategorien links (Anzahl, Punkt = enthält die Auswahl),
       „Alle“ mit „Zuletzt verwendet“, Kacheln mit Vorschau (Länder als Flagge). Klick markiert, unten steht was gewählt ist und was
       sich einstellen lässt; „Übernehmen“ bzw. „Übernehmen & einstellen“, Doppelklick/Enter übernimmt sofort, Pfeiltasten im Raster.
       opts: value · withDefault (Pagebuilder: „Wie in den Einstellungen“) · settingsOf(k) → Text oder '' · onPick(v, mitEinstellungen) */
    const MOTIF_SVG = {
        drone: 'M5 2.5a2.5 2.5 0 110 5 2.5 2.5 0 010-5z M19 2.5a2.5 2.5 0 110 5 2.5 2.5 0 010-5z M5 16.5a2.5 2.5 0 110 5 2.5 2.5 0 010-5z M19 16.5a2.5 2.5 0 110 5 2.5 2.5 0 010-5z M7 7l3 3 M17 7l-3 3 M7 17l3-3 M17 17l-3-3 M10 10h4v4h-4z',
        lens: 'M12 4a8 8 0 110 16 8 8 0 010-16z M12 8a4 4 0 110 8 4 4 0 010-8z M12 4v4 M20 12h-4 M12 20v-4 M4 12h4',
        keyboard: 'M4 6h16a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2V8a2 2 0 012-2z M6 10h.01 M10 10h.01 M14 10h.01 M18 10h.01 M7 14h10',
        dots: 'M5 12h.01 M12 12h.01 M19 12h.01',
    };
    function motifSvg(name) {
        if (!MOTIF_SVG[name]) return icon(name);
        const w = document.createElement('span');
        w.innerHTML = '<svg class="ico" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' + MOTIF_SVG[name].split(' M').map((d, i) => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="' + (i ? 'M' + d : d) + '"/>').join('') + '</svg>';
        return w.firstChild;
    }
    const MOTIF_CAT_ICON = { Technik: 'camera', Objekte: 'box', 'Länder': 'globe', Weitere: 'dots' };
    const MOTIF_OWN_ICON = { drone: 'drone', lens: 'lens', keyboard: 'keyboard', image: 'image', none: 'close', camera: 'camera' };
    const MOTIF_FLAGS = {   // vereinfachte Flaggen als Vorschau der Länder-Motive
        de: 'linear-gradient(#000 33%,#d00 33% 66%,#ffce00 66%)', at: 'linear-gradient(#ed2939 33%,#fff 33% 66%,#ed2939 66%)',
        ch: 'linear-gradient(#fff,#fff) center/14% 56% no-repeat,linear-gradient(#fff,#fff) center/50% 18% no-repeat,#d52b1e', nl: 'linear-gradient(#ae1c28 33%,#fff 33% 66%,#21468b 66%)',
        be: 'linear-gradient(90deg,#000 33%,#fae042 33% 66%,#ed2939 66%)', lu: 'linear-gradient(#ed2939 33%,#fff 33% 66%,#00a1de 66%)',
        fr: 'linear-gradient(90deg,#0055a4 33%,#fff 33% 66%,#ef4135 66%)', it: 'linear-gradient(90deg,#009246 33%,#fff 33% 66%,#ce2b37 66%)',
        es: 'linear-gradient(#aa151b 25%,#f1bf00 25% 75%,#aa151b 75%)', pt: 'linear-gradient(90deg,#006600 40%,#ff0000 40%)',
        gb: 'linear-gradient(#c8102e,#c8102e) center/100% 20% no-repeat,linear-gradient(#c8102e,#c8102e) center/14% 100% no-repeat,linear-gradient(#fff,#fff) center/100% 34% no-repeat,linear-gradient(#fff,#fff) center/24% 100% no-repeat,#012169',
        ie: 'linear-gradient(90deg,#169b62 33%,#fff 33% 66%,#ff883e 66%)',
        dk: 'linear-gradient(#fff,#fff) 32% 0/12% 100% no-repeat,linear-gradient(#fff,#fff) 0 50%/100% 18% no-repeat,#c8102e', pl: 'linear-gradient(#fff 50%,#dc143c 50%)',
        cz: 'linear-gradient(to right bottom,#11457e 50%,transparent 50%) 0 0/50% 50% no-repeat,linear-gradient(to right top,#11457e 50%,transparent 50%) 0 100%/50% 50% no-repeat,linear-gradient(#fff 50%,#d7141a 50%)',
        no: 'linear-gradient(#002868,#002868) 32% 0/8% 100% no-repeat,linear-gradient(#002868,#002868) 0 50%/100% 12% no-repeat,linear-gradient(#fff,#fff) 31% 0/16% 100% no-repeat,linear-gradient(#fff,#fff) 0 50%/100% 26% no-repeat,#ba0c2f',
        se: 'linear-gradient(#fecc00,#fecc00) 34% 0/14% 100% no-repeat,linear-gradient(#fecc00,#fecc00) 0 50%/100% 20% no-repeat,#006aa7',
        fi: 'linear-gradient(#002f6c,#002f6c) 32% 0/14% 100% no-repeat,linear-gradient(#002f6c,#002f6c) 0 50%/100% 20% no-repeat,#fff',
        us: 'linear-gradient(#3c3b6e,#3c3b6e) 0 0/42% 54% no-repeat,repeating-linear-gradient(#b22234 0 7.7%,#fff 7.7% 15.4%)', jp: 'radial-gradient(circle,#bc002d 0 26%,#fff 27%)',
    };
    const motifCatOf = (k) => String(k).startsWith('img:') ? 'Weitere' : (Object.entries(PB.bg.groups).find(([l, ks]) => l && ks.includes(k)) || [''])[0];
    const motifIconOf = (k) => MOTIF_OWN_ICON[k] || MOTIF_CAT_ICON[motifCatOf(k)] || 'camera';
    /* Gespeicherte eigene Bilder (PB.bg.images, API bg_images): erscheinen als Motive unter „Weitere“ (Schlüssel img:<id>) */
    const bgImages = () => (PB.bg.images || []);
    const bgImageOf = (k) => String(k).startsWith('img:') ? bgImages().find((i) => i.id === k.slice(4)) || null : null;
    const bgImageByPath = (path) => (path ? bgImages().find((i) => i.image === path) || null : null);
    function motifDialog(opts) {
        const models = PB.bg.models;
        // aktuell: gespeichertes Bild erkennen (Motiv „Eigenes Bild“ mit genau diesem Bild)
        const curRec = (opts.value === 'image' || (!opts.value && !opts.withDefault && PB.bg.globalModel === 'image')) ? bgImageByPath(opts.image) : null;
        const current = curRec ? 'img:' + curRec.id : opts.value || (opts.withDefault ? 'default' : PB.bg.globalModel);
        let groups = [], all = [];
        const buildGroups = () => {
            groups = Object.entries(PB.bg.groups).filter(([l]) => l).map(([l, ks]) => [l, ks.filter((k) => k in models).concat(l === 'Weitere' ? bgImages().map((i) => 'img:' + i.id) : [])]).filter(([, ks]) => ks.length);
            all = groups.flatMap(([, ks]) => ks);
        };
        buildGroups();
        const nameOf = (k) => { const r = bgImageOf(k); return r ? r.label : models[k] || k; };
        const setOf = (k) => (opts.settingsOf && opts.settingsOf(bgImageOf(k) ? 'image' : k)) || '';
        const glob = PB.bg.globalModel;
        let sel = current, cat = 'all', q = '';
        let recent = [];
        try { recent = (JSON.parse(localStorage.getItem('pb-recent-motifs') || '[]') || []).filter((k) => all.includes(k)).slice(0, 4); } catch (e) { /* egal */ }
        const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

        const thumb = (k) => {
            const r = bgImageOf(k);
            if (r) return h('span', { class: 'pb-mp-thumb is-img' }, thumbImg(r.image));
            return MOTIF_FLAGS[k] ? h('span', { class: 'pb-mp-thumb is-flag' }, h('i', { style: 'background:' + MOTIF_FLAGS[k] })) : h('span', { class: 'pb-mp-thumb' }, motifSvg(motifIconOf(k)));
        };
        const tile = (k) => {
            const r = bgImageOf(k);
            const t = h('button', { type: 'button', class: 'pb-mp-tile' + (k === sel ? ' is-sel' : ''), 'data-k': k, 'aria-pressed': k === sel ? 'true' : 'false',
                title: 'Klick: auswählen · Doppelklick: übernehmen', onclick: () => select(k), ondblclick: () => { select(k); commit(); } },
                thumb(k), h('span', { class: 'pb-mp-name' }, nameOf(k)),
                h('span', { class: 'pb-mp-tags' }, k === current ? h('span', { class: 'pb-mp-tag is-now' }, 'Aktuell') : null,
                    r ? h('span', { class: 'pb-mp-tag' }, motifModeLabel(r)) : null,
                    !r && setOf(k) ? h('span', { class: 'pb-mp-tag', title: 'Einstellbar: ' + setOf(k) }, icon('settings'), 'einstellbar') : null,
                    q ? h('span', { class: 'pb-mp-tag' }, motifCatOf(k)) : null),
                h('span', { class: 'pb-mp-check' }, icon('check')));
            if (!r) return t;
            // gespeichertes Bild: Löschen-Knopf an der Kachel (entfernt nur den Eintrag, nicht die Bilddatei)
            return h('div', { class: 'pb-mp-cell' }, t, h('button', { type: 'button', class: 'pb-mp-del', title: '„' + r.label + '“ aus den Motiven löschen', 'aria-label': '„' + r.label + '“ löschen', onclick: () => removeImage(r) }, icon('trash')));
        };
        async function removeImage(r) {
            const used = r.id === (current || '').slice(4);
            if (!(await confirmBox('„' + r.label + '“ aus den gespeicherten Motiven löschen? Die Bilddatei bleibt in der Mediathek' + (used ? ', und wo das Bild schon verwendet wird, bleibt es erhalten.' : '.'), 'Löschen', true))) return;
            try {
                const res = await api('bg_image_delete', { body: { id: r.id } });
                PB.bg.images = res.images;
                if (sel === 'img:' + r.id) sel = current === sel ? 'image' : current;
                recent = recent.filter((k) => k !== 'img:' + r.id);
                buildGroups(); draw();
                toast('„' + r.label + '“ gelöscht');
                if (opts.onImagesChanged) opts.onImagesChanged();
            } catch (e) { toast(e.message, 'err'); }
        }

        const cats = h('nav', { class: 'pb-mp-cats', 'aria-label': 'Kategorien' });
        const main = h('div', { class: 'pb-mp-main' });
        const foot = h('div', { class: 'pb-mp-foot' });
        const input = h('input', { type: 'search', placeholder: 'Motiv suchen … (z. B. Kamera, Spa, Japan)', 'aria-label': 'Motiv suchen', autocomplete: 'off' });
        const go = (c) => { cat = c; q = ''; input.value = ''; draw(); main.scrollTop = 0; };

        function drawCats() {
            const curCat = sel === 'default' ? '' : motifCatOf(sel);
            cats.replaceChildren(...[
                opts.withDefault ? h('button', { type: 'button', class: 'pb-mp-std' + (sel === 'default' ? ' is-sel' : ''), onclick: () => select('default'), ondblclick: () => { select('default'); commit(); } },
                    icon('link'), h('span', null, h('b', null, 'Wie in den Einstellungen'), h('small', null, '= ' + (models[glob] || glob)))) : null,
                h('button', { type: 'button', class: 'pb-mp-cat' + (cat === 'all' && !q ? ' is-active' : ''), onclick: () => go('all') }, icon('grid'), h('span', null, 'Alle'), h('small', null, String(all.length))),
                h('div', { class: 'pb-mp-sep' }),
                groups.map(([g, ks]) => h('button', { type: 'button', class: 'pb-mp-cat' + (cat === g && !q ? ' is-active' : ''), onclick: () => go(g) },
                    motifSvg(MOTIF_CAT_ICON[g] || 'dots'), h('span', null, g), g === curCat ? h('i', { class: 'pb-mp-dot', title: 'Enthält die Auswahl' }) : null, h('small', null, String(ks.length)))),
                // eigene 3D-Modelle (Gestaltung → 3D-Modelle): Objekte aus .glb-Dateien
                canModels() ? h('button', { type: 'button', class: 'pb-mp-cat pb-mp-upload', title: 'Eigene .glb-Datei in eine Punktwolke umwandeln – erscheint danach hier als Motiv', onclick: () => {
                    m.close();
                    if (IS_PB) location.href = PB.verwaltung + '?bereich=modelle'; else showModels();
                } }, icon('upload'), h('span', null, 'Eigenes 3D-Modell hochladen …')) : null].flat());
        }
        function drawMain() {
            const sec = (title, keys, g, extra) => h('section', { class: 'pb-mp-sec', 'data-g': g || null }, h('div', { class: 'pb-mp-sec-h' }, title, h('small', null, String(keys.length))),
                h('div', { class: 'pb-mp-grid' }, keys.map(tile)), extra || null);
            if (q) {
                const hits = all.filter((k) => q.split(/\s+/).every((w) => norm(nameOf(k) + ' ' + motifCatOf(k) + ' ' + k + (bgImageOf(k) ? ' eigenes bild gespeichert' : '')).includes(w)));
                main.replaceChildren(hits.length ? sec('Treffer', hits) : h('p', { class: 'pb-mp-empty' }, 'Kein Motiv gefunden.'));
                return;
            }
            const tip = !bgImages().length ? h('p', { class: 'pb-mp-note' }, icon('image'), 'Tipp: Ein hochgeladenes eigenes Bild lässt sich mit „Als Motiv speichern“ hier unter „Weitere“ ablegen und auf anderen Seiten wiederverwenden.') : null;
            main.replaceChildren(...[
                cat === 'all' && recent.length ? sec('Zuletzt verwendet', recent) : null,
                groups.filter(([g]) => cat === 'all' || cat === g).map(([g, ks]) => sec(g, ks, g, g === 'Weitere' ? tip : null))].flat());
        }
        function drawFoot() {
            const r = bgImageOf(sel), eff = sel === 'default' ? glob : r ? 'image' : sel, s = sel === 'default' ? '' : setOf(sel), changedSel = sel !== current;
            foot.replaceChildren(
                h('span', { class: 'pb-mp-fico' + (r ? ' is-img' : '') }, r ? thumbImg(r.image) : MOTIF_FLAGS[eff] ? h('i', { style: 'background:' + MOTIF_FLAGS[eff] }) : motifSvg(motifIconOf(eff))),
                h('span', { class: 'pb-mp-ftxt' },
                    h('b', null, sel === 'default' ? 'Wie in den Einstellungen (' + (models[glob] || glob) + ')' : nameOf(sel)),
                    h('small', null, [changedSel ? 'Neu gewählt' : 'Aktuelles Motiv', sel !== 'default' ? (r ? 'Eigenes Bild · ' + (motifModeLabel(r)) : motifCatOf(sel)) : null, s ? 'einstellbar: ' + s : null].filter(Boolean).join(' · '))),
                h('span', { class: 'pb-mp-acts' },
                    btn('Abbrechen', null, () => m.close()),
                    s ? btn('Übernehmen & einstellen', 'settings', () => commit(true)) : null,
                    h('button', { type: 'button', class: 'btn btn-primary', disabled: !changedSel && !s, onclick: () => commit() }, icon('check'), h('span', null, 'Übernehmen'))));
        }
        const draw = () => { drawCats(); drawMain(); drawFoot(); };
        function select(k) {
            sel = k;
            main.querySelectorAll('.pb-mp-tile').forEach((t) => { const on = t.dataset.k === k; t.classList.toggle('is-sel', on); t.setAttribute('aria-pressed', on ? 'true' : 'false'); });
            drawCats(); drawFoot();
        }
        function commit(withSettings) {
            if (sel !== 'default') { try { localStorage.setItem('pb-recent-motifs', JSON.stringify([sel].concat(recent.filter((k) => k !== sel)).slice(0, 4))); } catch (e) { /* egal */ } }
            m.close();
            const r = bgImageOf(sel);
            if (sel !== current || withSettings) opts.onPick(r ? 'image' : sel, !!withSettings, r);
        }
        input.addEventListener('input', () => { q = norm(input.value.trim()); drawCats(); drawMain(); main.scrollTop = 0; });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { const t = main.querySelector('.pb-mp-tile'); if (t) { e.preventDefault(); select(t.dataset.k); if (q) commit(); } }
            else if (e.key === 'ArrowDown') { const t = main.querySelector('.pb-mp-tile.is-sel') || main.querySelector('.pb-mp-tile'); if (t) { e.preventDefault(); t.focus(); } }
            else if (e.key === 'Escape' && q) { e.preventDefault(); e.stopPropagation(); go(cat); input.focus(); }
        });
        main.addEventListener('keydown', (e) => {   // Pfeiltasten im Raster, Enter übernimmt
            const tiles = [...main.querySelectorAll('.pb-mp-tile')], i = tiles.indexOf(document.activeElement);
            if (i < 0) return;
            const grid = document.activeElement.closest('.pb-mp-grid');
            const cols = Math.max(1, Math.round(grid.clientWidth / (tiles[i].offsetWidth + 8)));
            const d = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: cols, ArrowUp: -cols }[e.key];
            if (d) { e.preventDefault(); const t = tiles[Math.max(0, Math.min(tiles.length - 1, i + d))]; t.focus(); select(t.dataset.k); }
            else if (e.key === 'Enter') { e.preventDefault(); commit(); }
        });
        const head = h('label', { class: 'pb-mp-search' }, icon('search'), input);
        const m = modal('Motiv wählen', h('div', { class: 'pb-mp' }, head, h('div', { class: 'pb-mp-body' }, cats, main), foot), [], { cls: 'pb-modal-wide pb-modal-mp' });
        draw();
        setTimeout(() => { input.focus(); const t = main.querySelector('.pb-mp-sec[data-g] .pb-mp-tile.is-sel'); if (t) t.scrollIntoView({ block: 'center' }); }, 40);
        return m;
    }
    /* Eigenes Bild als Motiv speichern (unter „Motiv wählen → Weitere“): obj = Seite bzw. Design-Daten (bgImage, bgImageMode).
       Schon gespeichert → Hinweis mit Name; weicht die Darstellung ab, kann sie aktualisiert werden. after() baut die Ansicht neu. */
    function bgImageSaveRow(obj, after) {
        if (!obj.bgImage) return null;
        const rec = bgImageByPath(obj.bgImage), mode = ['photo', 'plain'].includes(obj.bgImageMode) ? obj.bgImageMode : 'shape';
        const color = mode === 'plain' || imgColorOn(obj);
        const differs = rec && (rec.mode !== mode || (mode !== 'plain' && (rec.color !== false) !== color));
        const save = async (label) => {
            try {
                const r = await api('bg_image_save', { body: { image: obj.bgImage, mode, color, label } });
                PB.bg.images = r.images;
                toast(rec ? 'Motiv „' + label + '“ aktualisiert' : '„' + label + '“ gespeichert – zu finden unter „Motiv wählen → Weitere“');
                after();
            } catch (e) { toast(e.message, 'err'); }
        };
        const ask = async () => {
            const base = rec ? rec.label : String(obj.bgImage).split('/').pop().replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 40).trim();
            const label = await askText(rec ? 'Motiv umbenennen' : 'Als Motiv speichern', 'Name des Motivs', base.charAt(0).toUpperCase() + base.slice(1), 'Speichern');
            if (label) save(label);
        };
        if (!rec) return h('div', { class: 'pb-imgsave' }, h('span', { class: 'hint' }, 'Bild auf anderen Seiten wiederverwenden?'), btn('Als Motiv speichern', 'save', ask, 'btn-ghost pb-sm'));
        return h('div', { class: 'pb-imgsave is-saved' }, icon('check', 'ico pb-imgsave-ico'),
            h('span', { class: 'hint' }, 'Gespeichert als „' + rec.label + '“' + (differs ? ' (Darstellung: ' + motifModeLabel(rec) + ')' : '')),
            differs ? btn('Aktualisieren', 'save', () => save(rec.label), 'btn-ghost pb-sm') : btn('Umbenennen', 'pencil', ask, 'btn-ghost pb-sm'));
    }

    function selectEl(options, groups, value, onchange) {
        const opt = (v) => h('option', { value: v, selected: (value ?? '') === v }, options[v]);
        const kids = groups && !Array.isArray(groups)
            ? Object.entries(groups).map(([label, keys]) => label ? h('optgroup', { label }, keys.filter((k) => k in options).map(opt)) : keys.filter((k) => k in options).map(opt))
            : Object.keys(options).map(opt);
        return h('select', { class: 'select', onchange: (e) => onchange(e.target.value) }, kids);
    }

    /* ------------------------------------------------------------------ SVG-Logo-Editor (Einstellungen → Allgemein)
       Farben eines SVG-Logos tauschen (z. B. Rot → Orange) oder den Code anpassen und als Firmenlogo übernehmen: die SVG wird
       im Browser in ein PNG (längere Seite 2048 px) umgerechnet, hochgeladen und als brandLogo gesetzt (Fassungen entstehen
       beim Speichern, inc/brand.php). Die Quelle bleibt in brandLogoSvg (bereinigt: svg_clean in inc/settings.php), damit sie
       später wieder bearbeitet werden kann. Angezeigt wird sie nur als <img> – Skripte in der Datei laufen dort nie. */
    const SVG_SKIP = /^(none|transparent|currentcolor|inherit|initial|unset|context-fill|context-stroke)$/i;
    // Farbangaben: #hex, rgb()/rgba()/hsl()/hsla() sowie Farbnamen in Farb-Attributen bzw. -Eigenschaften (fill="red", stop-color:white)
    const SVG_COLOR_RE = /(#[0-9a-f]{6}\b|#[0-9a-f]{3}\b|(?:rgba?|hsla?)\([^)]*\))|(\b(?:fill|stroke|stop-color|flood-color|lighting-color|color)\s*(?:=\s*["']\s*|:\s*))([a-z]+)\b/gi;
    let svgCtx = null;
    function svgNormColor(c) {   // → '#rrggbb' (deckend) oder null (keine Farbe / halbtransparent – bleibt unberührt)
        if (!c || SVG_SKIP.test(c)) return null;
        svgCtx = svgCtx || document.createElement('canvas').getContext('2d');
        svgCtx.fillStyle = '#010203'; svgCtx.fillStyle = c;
        const v = String(svgCtx.fillStyle);
        if (v === '#010203' && !/^#010203$/i.test(c)) return null;   // unbekannter Name
        return /^#[0-9a-f]{6}$/i.test(v) ? v.toLowerCase() : null;
    }
    function svgColors(src) {   // [{ c: '#rrggbb', n: Anzahl }], häufigste zuerst
        const m = new Map();
        src.replace(SVG_COLOR_RE, (all, tok, pre, name) => { const c = svgNormColor(tok || name); if (c) m.set(c, (m.get(c) || 0) + 1); return all; });
        return [...m].map(([c, n]) => ({ c, n })).sort((a, b) => b.n - a.n);
    }
    function svgReplaceColor(src, from, to) {
        return src.replace(SVG_COLOR_RE, (all, tok, pre, name) => (svgNormColor(tok || name) !== from ? all : tok ? to : pre + to));
    }
    function svgParse(src) {   // → { doc, root } oder null (kein gültiges SVG)
        try {
            const doc = new DOMParser().parseFromString(src, 'image/svg+xml');
            const root = doc.documentElement;
            if (!root || root.localName !== 'svg' || doc.getElementsByTagName('parsererror').length) return null;
            return { doc, root };
        } catch (e) { return null; }
    }
    function svgSize(root) {   // Seitenverhältnis aus viewBox bzw. width/height
        const vb = (root.getAttribute('viewBox') || '').trim().split(/[\s,]+/).map(Number);
        if (vb.length === 4 && vb[2] > 0 && vb[3] > 0) return [vb[2], vb[3]];
        const w = parseFloat(root.getAttribute('width')), hh = parseFloat(root.getAttribute('height'));
        return w > 0 && hh > 0 ? [w, hh] : [1000, 1000];
    }
    /** SVG-Quelle als Bild laden; size: längere Seite in px (fürs PNG), sonst Originalgröße */
    function svgImage(src, size) {
        return new Promise((resolve, reject) => {
            const p = svgParse(src);
            if (!p) { reject(new Error('Das ist keine gültige SVG-Datei.')); return; }
            const [w, hh] = svgSize(p.root);
            if (size) {
                const s = size / Math.max(w, hh);
                p.root.setAttribute('width', String(Math.round(w * s))); p.root.setAttribute('height', String(Math.round(hh * s)));
                if (!p.root.getAttribute('viewBox')) p.root.setAttribute('viewBox', '0 0 ' + w + ' ' + hh);
            }
            const url = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(p.doc)], { type: 'image/svg+xml' }));
            const img = new Image();
            img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Die SVG-Datei lässt sich nicht darstellen.')); };
            img.src = url;
        });
    }
    const svgUrl = (src) => URL.createObjectURL(new Blob([src], { type: 'image/svg+xml' }));
    function pickSvgFile() {
        return new Promise((resolve) => {
            const inp = h('input', { type: 'file', accept: '.svg,image/svg+xml', hidden: true });
            inp.addEventListener('change', async () => {
                const f = inp.files && inp.files[0]; inp.remove();
                if (!f) { resolve(null); return; }
                if (f.size > 200 * 1024) { toast('Die SVG-Datei ist größer als 200 KB.', 'err'); resolve(null); return; }
                const t = await f.text();
                if (!svgParse(t)) { toast('„' + f.name + '“ ist keine gültige SVG-Datei.', 'err'); resolve(null); return; }
                resolve({ src: t, name: f.name });
            });
            document.body.append(inp); inp.click();
        });
    }
    /** Feld in den Einstellungen: gespeichertes SVG (klein) + Editor öffnen / Datei laden */
    function svgField(obj, key) {
        const src = obj[key] || '';
        const load = async () => { const r = await pickSvgFile(); if (r) svgEditor(obj, key, r.src, r.name); };
        return h('div', null,
            src ? h('div', { class: 'pb-svgfield-prev' }, h('img', { src: svgUrl(src), alt: 'Gespeichertes SVG-Logo' })) : null,
            h('div', { class: 'pb-svgfield-btns' },
                src ? btn('Im Editor öffnen', 'image', () => svgEditor(obj, key, src, 'logo.svg'), 'btn-primary') : null,
                btn(src ? 'Andere SVG-Datei laden' : 'SVG-Datei laden', 'upload', load)),
            h('p', { class: 'hint' }, src
                ? 'Diese SVG-Datei ist die Vorlage des aktuellen Firmenlogos. Im Editor lassen sich die Farben ändern; „Als Firmenlogo übernehmen“ ersetzt danach das Logo darüber.'
                : 'Lade die SVG-Datei eines Logos (z. B. logo.svg). Im Editor lassen sich alle Farben einzeln tauschen; „Als Firmenlogo übernehmen“ macht daraus das Firmenlogo darüber.'));
    }
    function svgEditor(obj, key, src0, name) {
        let src = src0, url = '', cTimer = 0;
        const img = h('img', { alt: 'Vorschau des Logos' });
        const stage = h('div', { class: 'pb-svged-stage is-dark' }, img);
        const info = h('span', { class: 'hint' });
        const err = h('p', { class: 'hint pb-err' });
        const colorsEl = h('div', { class: 'pb-svged-colors' });
        const code = h('textarea', { class: 'textarea mono pb-svged-code', spellcheck: 'false', rows: '10' });
        const showImg = () => {
            const p = svgParse(src);
            err.textContent = p ? '' : 'Der Code ist kein gültiges SVG – Vorschau und Übernehmen sind gesperrt, bis er wieder stimmt.';
            take.disabled = !p;
            if (!p) return;
            if (url) URL.revokeObjectURL(url);
            url = svgUrl(src); img.src = url;
            const [w, hh] = svgSize(p.root);
            info.textContent = 'Format ' + Math.round(w) + ' × ' + Math.round(hh) + ' · ' + (new Blob([src]).size / 1024).toFixed(1).replace('.', ',') + ' KB · als PNG mit ' + (w >= hh ? '2048 px Breite' : '2048 px Höhe');
        };
        const drawColors = () => {
            const cs = svgColors(src);
            colorsEl.replaceChildren(...(cs.length ? cs.map(({ c, n }) => {
                let cur = c;
                const pick = h('input', { type: 'color', value: c, title: 'Farbe wählen', 'aria-label': 'Farbe ' + c });
                const hex = h('input', { class: 'input mono', type: 'text', value: c, maxlength: '7', spellcheck: 'false', 'aria-label': 'Farbwert' });
                const apply = (v) => {
                    v = String(v).trim().toLowerCase().replace(/^([0-9a-f]{6})$/, '#$1');
                    if (!/^#[0-9a-f]{6}$/.test(v) || v === cur) return;
                    src = svgReplaceColor(src, cur, v); cur = v; pick.value = v; hex.value = v; code.value = src; showImg();
                };
                pick.addEventListener('input', () => apply(pick.value));   // live beim Ziehen
                pick.addEventListener('change', drawColors);              // danach Liste neu (gleiche Farben fassen sich zusammen)
                hex.addEventListener('change', () => { apply(hex.value); drawColors(); });
                return h('div', { class: 'pb-svged-color' }, pick, hex, h('small', { class: 'hint' }, n + ' ×'));
            }) : [h('p', { class: 'hint' }, 'Keine festen Farben gefunden.')]));
        };
        const all = () => { code.value = src; showImg(); drawColors(); };
        code.addEventListener('input', () => { src = code.value; clearTimeout(cTimer); cTimer = setTimeout(() => { showImg(); drawColors(); }, 300); });
        const seg = h('div', { class: 'pb-seg', role: 'group', 'aria-label': 'Hintergrund der Vorschau' });
        [['dark', 'Dunkel'], ['light', 'Hell'], ['grid', 'Kariert']].forEach(([k, l], i) => seg.append(h('button', { type: 'button', class: i ? '' : 'is-active', onclick: (e) => {
            seg.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b === e.currentTarget));
            stage.className = 'pb-svged-stage is-' + k;
        } }, l)));
        const download = () => {
            const a = h('a', { href: svgUrl(src), download: String(name || 'logo.svg').replace(/\.svg$/i, '') + '-bearbeitet.svg' });
            document.body.append(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
        };
        const take = btn('Als Firmenlogo übernehmen', 'check', async () => {
            take.disabled = true;
            try {
                const pic = await svgImage(src, 2048);
                const c = document.createElement('canvas');
                c.width = pic.naturalWidth || pic.width; c.height = pic.naturalHeight || pic.height;
                c.getContext('2d').drawImage(pic, 0, 0, c.width, c.height);
                const blob = await new Promise((res) => c.toBlob(res, 'image/png'));
                if (!blob) throw new Error('Das PNG konnte nicht erzeugt werden.');
                const base = String(name || 'logo').replace(/\.svg$/i, '').replace(/[^A-Za-z0-9_-]+/g, '-').slice(0, 30) || 'logo';
                const r = await upload(new File([blob], base + '.png', { type: 'image/png' }), m.box, true);
                if (!r) return;
                obj.brandLogo = r.path; obj[key] = src;
                m.close(); changed(true);
                toast('Logo übernommen – zum Aktivieren oben „Speichern“ klicken.');
            } catch (e) { toast(e.message, 'err'); }
            finally { take.disabled = false; }
        }, 'btn-primary');
        const m = modal('Logo anpassen (SVG)', h('div', { class: 'pb-svged' },
            h('div', { class: 'pb-svged-view' }, h('div', { class: 'pb-svged-bar' }, seg, info), stage),
            h('div', { class: 'pb-svged-side' },
                h('h3', { class: 'h4' }, 'Farben'),
                h('p', { class: 'hint' }, 'Jede Farbe der Datei einzeln ändern – z. B. das Rot (#e10600) in Orange. Die Zahl zeigt, wie oft sie vorkommt.'),
                colorsEl,
                h('details', { class: 'pb-svged-more' }, h('summary', null, 'Code bearbeiten (für Profis)'), code),
                err)), [
            btn('Zurücksetzen', 'undo', () => { src = src0; all(); }),
            btn('SVG herunterladen', 'download', download),
            take,
        ], { cls: 'pb-svged-modal' });
        all();
    }

    function field(f, obj, onSummary, key) {
        const set = (v, structural) => { obj[f.key] = v; if (onSummary) onSummary(); changed(structural); };
        const wrap = (input, extraCls) => h('div', { class: 'field pb-field ' + (extraCls || '') }, h('label', { class: 'label' }, f.label), input);

        switch (f.type) {
            case 'blocks': {   // Gruppe („Nebeneinander“): Bausteine darin mit Breite, Reihenfolge, Hinzufügen
                const g = S.page && S.page.blocks.find((x) => x.data === obj);
                if (!g) return null;
                return wrap(h('div', null, grpKidsEl(g, false),
                    h('p', { class: 'hint' }, 'Klick auf einen Baustein öffnet seine Einstellungen. In der Bausteinliste links kannst du Bausteine auch in die Gruppe hinein- oder herausziehen.')), 'pb-gfield');
            }
            case 'text':
                if (f.picker === 'post') return wrap(postPicker(obj[f.key] || '', (v) => set(v, true)));
                return wrap(h('input', { class: 'input', type: 'text', value: obj[f.key] || '', maxlength: '300', disabled: f.disabled ? true : null, oninput: (e) => set(e.target.value) }));

            case 'note':   // reiner Hinweis (z. B. „bereits per Datei bestätigt“), wird nicht gespeichert
                return h('p', { class: 'hint pb-field-note' }, f.label);

            case 'textarea': {
                if (f.plain) return wrap(h('textarea', { class: 'textarea pb-ta-sm', maxlength: '320', value: obj[f.key] || '', oninput: (e) => set(e.target.value) }),
                    'pb-plain');
                const ta = h('textarea', { class: 'textarea pb-ta', value: obj[f.key] || '', oninput: (e) => { autosize(e.target); set(e.target.value); } });
                setTimeout(() => autosize(ta), 0);
                const wrapSel = (pre, post, ph) => {
                    const s = ta.selectionStart, en = ta.selectionEnd, sel = ta.value.slice(s, en) || ph;
                    ta.setRangeText(pre + sel + post, s, en, 'end');
                    ta.focus(); ta.dispatchEvent(new Event('input'));
                };
                const tools = h('div', { class: 'pb-md-tools' },
                    h('button', { type: 'button', title: 'Fett', onclick: () => wrapSel('**', '**', 'fett') }, h('b', null, 'B')),
                    h('button', { type: 'button', title: 'Kursiv', onclick: () => wrapSel('*', '*', 'kursiv') }, h('i', null, 'I')),
                    h('button', { type: 'button', title: 'Unterstrichen', onclick: () => wrapSel('__', '__', 'unterstrichen') }, h('u', null, 'U')),
                    h('button', { type: 'button', title: 'Link (Seite, Webadresse, E-Mail, Telefon)', onclick: async () => {
                        const s = ta.selectionStart, en = ta.selectionEnd;
                        const r = await linkDialog(ta.value.slice(s, en));
                        if (!r) return;
                        ta.setRangeText('[' + r.text + '](' + r.url + ')', s, en, 'end');
                        ta.focus(); ta.dispatchEvent(new Event('input'));
                    } }, icon('link')),
                    h('button', { type: 'button', title: 'Liste', onclick: () => {
                        const s = ta.value.lastIndexOf('\n', ta.selectionStart - 1) + 1, en = ta.selectionEnd;
                        const lines = ta.value.slice(s, en).split('\n').map((l) => (l.startsWith('- ') ? l : '- ' + l)).join('\n');
                        ta.setRangeText(lines, s, en, 'end'); ta.focus(); ta.dispatchEvent(new Event('input'));
                    } }, '• Liste'),
                    h('button', { type: 'button', title: 'Zwischenüberschrift', onclick: () => {
                        const s = ta.value.lastIndexOf('\n', ta.selectionStart - 1) + 1;
                        ta.setRangeText('### ', s, s, 'end'); ta.focus(); ta.dispatchEvent(new Event('input'));
                    } }, 'H'),
                    h('span', { class: 'hint' }, 'Leerzeile = neuer Absatz'));
                return wrap(h('div', { class: 'pb-md' }, tools, ta));
            }

            case 'heading':
                return h('h3', { class: 'kicker pb-field-heading' }, f.label);

            case 'code':
                // adminOnly (Baustein „Eigenes HTML“): Code läuft ungefiltert auf der Website → schreiben nur Administratoren
                if (f.adminOnly && !can('admin')) return h('div', { class: 'field pb-field' }, h('label', { class: 'label' }, f.label),
                    h('textarea', { class: 'textarea mono pb-code', spellcheck: 'false', readonly: true, value: obj[f.key] || '' }),
                    h('span', { class: 'hint' }, 'Nur Administratoren dürfen diesen Code schreiben oder ändern – er läuft ungefiltert auf der Website. Den Baustein verschieben, kopieren oder löschen geht trotzdem.'));
                return wrap(h('textarea', { class: 'textarea mono pb-code', spellcheck: 'false', value: obj[f.key] || '', oninput: (e) => set(e.target.value) }));

            case 'color': {
                const val = obj[f.key] || f.default;
                const pick = h('input', { type: 'color', class: 'pb-color', value: val });
                const hex = h('input', { class: 'input mono pb-hex', type: 'text', value: val, maxlength: '7' });
                const swatches = h('div', { class: 'pb-swatches' }, Object.entries(f.options || {}).map(([c, l]) =>
                    h('button', { type: 'button', class: 'pb-swatch' + (c === val ? ' is-active' : ''), 'data-c': c, title: l, 'aria-label': l, style: 'background:' + c, onclick: () => apply(c) })));
                const apply = (c) => {
                    if (!/^#[0-9a-f]{6}$/i.test(c)) return;
                    c = c.toLowerCase();
                    pick.value = c;
                    if (document.activeElement !== hex) hex.value = c;
                    swatches.querySelectorAll('.pb-swatch').forEach((s) => s.classList.toggle('is-active', s.dataset.c === c));
                    set(c);
                };
                pick.addEventListener('input', () => apply(pick.value));
                hex.addEventListener('input', () => apply(hex.value.startsWith('#') ? hex.value : '#' + hex.value));
                return wrap(h('div', { class: 'pb-color-field' }, h('div', { class: 'pb-color-row' }, pick, hex), swatches));
            }

            case 'number':   // z. B. Schriftgröße in px – leer = automatisch
                return wrap(h('div', { class: 'pb-num' },
                    h('input', { class: 'input', type: 'number', min: String(f.min ?? ''), max: String(f.max ?? ''), step: '0.5', placeholder: 'auto', value: obj[f.key] ?? '',
                        oninput: (e) => { const v = e.target.value; if (v === '') delete obj[f.key]; else obj[f.key] = Number(v); if (onSummary) onSummary(); changed(false); } }),
                    f.unit === '' ? null : h('span', { class: 'pb-num-unit' }, 'px')));

            case 'date':
                return wrap(h('input', { class: 'input', type: 'date', value: obj[f.key] || '', onchange: (e) => set(e.target.value), oninput: (e) => set(e.target.value) }));

            case 'slug':
                return wrap(h('div', { class: 'pb-prefix' }, h('span', null, decodeURI(PB.site) + (S.view === 'collection' && S.col && COLS[S.col.c] && COLS[S.col.c].base ? COLS[S.col.c].base + '/' : '')),   // z. B. …/blog/
                    h('input', { class: 'input mono', type: 'text', value: obj[f.key] || '', maxlength: '60', 'data-key': f.key,
                    placeholder: 'wird aus dem Titel erzeugt', oninput: (e) => { const v = e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); e.target.value = v; set(v); } })));

            case 'url':
                return wrap(h('input', { class: 'input mono', type: 'text', list: 'pb-links', value: obj[f.key] || '', placeholder: 'Seite wählen oder https://…', oninput: (e) => set(e.target.value.trim()) }));

            case 'select':
                return wrap(f.groups && f.key === 'bgModel' ? motifPicker(f.options, f.groups, obj[f.key], (v) => set(v, !!f.rerender))
                    : selectEl(f.options, f.groups, obj[f.key], (v) => set(v, !!f.rerender)));

            case 'checkbox':
                return h('label', { class: 'pb-switch pb-field' }, h('input', { type: 'checkbox', checked: !!obj[f.key], onchange: (e) => set(e.target.checked) }), h('span', { class: 'pb-switch-ui' }), h('span', null, f.label));

            case 'icon':
                return wrap(iconPick(obj[f.key] || 'doc', (k) => set(k)));

            case 'svg':   // SVG-Logo-Editor (Einstellungen → Allgemein → Firmenlogo)
                return wrap(svgField(obj, f.key), 'pb-svgfield');

            case 'image':
                return wrap(imageField(obj[f.key] || '', (v) => set(v, !!f.rerender), f.size), 'pb-image-wrap');

            case 'audio': {   // Hintergrundmusik (Einstellungen → Musik): hochladen nach uploads/audio/, Vorhören, Entfernen
                const cur = obj[f.key] || '';
                const box = h('div', { class: 'pb-audio' });
                const file = h('input', { type: 'file', accept: '.mp3,.m4a,.aac,.ogg,.oga,.opus,.wav,audio/*', hidden: true });
                const prog = h('div', { class: 'pb-audio-prog', hidden: true }, h('i'));
                const paint = (path) => box.replaceChildren(
                    path ? h('div', { class: 'pb-audio-cur' }, icon('music'), h('span', { class: 'mono', title: path }, path.replace(/^uploads\/audio\//, ''))) : h('p', { class: 'hint' }, 'Noch keine Musikdatei.'),
                    path ? h('audio', { controls: true, preload: 'none', src: PB.site + path }) : null,
                    prog,
                    h('div', { class: 'btn-row' }, btn(path ? 'Andere Datei' : 'Musik hochladen', 'upload', () => file.click(), 'btn-ghost pb-sm'),
                        path ? btn('Entfernen', 'trash', () => { set('', true); }, 'btn-ghost pb-sm') : null),
                    file);
                file.addEventListener('change', async () => {
                    const fl = file.files[0]; file.value = '';
                    if (!fl) return;
                    if (fl.size > 20 * 1024 * 1024) { toast('Die Datei ist größer als 20 MB – bitte als MP3 mit 128–192 kbit/s speichern.', 'err'); return; }
                    const fd = new FormData(); fd.append('file', fl);
                    prog.hidden = false;
                    try {
                        const r = await apiUpload('audio_upload', fd, (a, b) => { prog.firstChild.style.width = Math.round(a / b * 100) + '%'; });
                        toast('Musik hochgeladen – zum Übernehmen „Speichern“ drücken');
                        set(r.path, true);
                    } catch (e) { toast(e.message, 'err'); prog.hidden = true; }
                });
                paint(cur);
                return wrap(box);
            }

            case 'blockref': {   // Ziel eines Navigations-Eintrags: ein Baustein dieser Seite (gespeichert wird seine id)
                const blocks = (S.page && S.page.blocks) || [];
                const cur = obj[f.key] || '';
                const opts = { '': '– Baustein wählen –' };
                blocks.forEach((b, i) => {
                    if (b.type === 'jumpnav' || !BLOCKS[b.type]) return;
                    const t = (b.data && (b.data.title || b.data.cardTitle || b.data.kicker)) || '';
                    opts[b.id] = (i + 1) + '. ' + blockLabel(b) + (t && t !== blockLabel(b) ? ' – ' + String(t).slice(0, 40) : '') + (b.hidden ? ' (ausgeblendet)' : '');
                });
                if (cur && !blocks.some((b) => b.id === cur)) opts[cur] = '⚠ Baustein nicht mehr auf der Seite';
                return wrap(h('div', null, selectEl(opts, null, cur, (v) => set(v, false)),
                    h('span', { class: 'hint pb-hint-sm' }, 'Klick in der Navigation springt zu diesem Baustein. Ausgeblendete Ziele erscheinen nicht.')));
            }

            case 'list':
                return listFieldUI(f, obj, key);
        }
        return h('div');
    }
    /* Blogbeitrag wählen (Baustein „Blogbeitrag“): Suche + Liste mit Titelbild statt Adresse von Hand tippen.
       '' = Beitrag dieser Seite (blog/<adresse>). Unbekannte Adresse (gelöscht/umbenannt) wird als Warnung gezeigt. */
    function postPicker(value, onChange) {
        const posts = PB.posts || [];
        const q = h('input', { class: 'input', type: 'search', placeholder: posts.length ? 'Beitrag suchen …' : 'Noch keine Blogbeiträge vorhanden' });
        const list = h('div', { class: 'pb-postpick-list', role: 'listbox', 'aria-label': 'Blogbeiträge' });
        const fmt = (d) => (d ? d.split('-').reverse().join('.') : '');
        const opt = (slug, title, sub, cover) => h('button', { type: 'button', role: 'option', class: 'pb-postpick-opt' + (slug === value ? ' is-sel' : ''), 'aria-selected': slug === value ? 'true' : 'false',
            onclick: () => { value = slug; onChange(slug); draw(); } },
            cover ? thumbImg(cover, { class: 'pb-postpick-img' }) : h('span', { class: 'pb-postpick-img is-empty' }, icon('blog')),
            h('span', { class: 'pb-postpick-tx' }, h('b', null, title), h('small', null, sub)));
        function draw() {
            const s = q.value.trim().toLowerCase();
            const hits = posts.filter((p) => !s || (p.title + ' ' + p.slug).toLowerCase().includes(s));
            const kids = [];
            if (!s) kids.push(opt('', 'Beitrag dieser Seite', 'für Seiten unter blog/<adresse> – automatisch der passende Beitrag', ''));
            if (value && !posts.some((p) => p.slug === value)) kids.push(h('p', { class: 'hint pb-postpick-warn' }, '⚠ Beitrag „' + value + '“ gibt es nicht mehr – bitte neu wählen.'));
            hits.slice(0, 40).forEach((p) => kids.push(opt(p.slug, p.title || p.slug, [fmt(p.date), p.slug, p.draft ? 'Entwurf/geplant' : ''].filter(Boolean).join(' · '), p.cover)));
            if (s && !hits.length) kids.push(h('p', { class: 'hint' }, 'Kein Beitrag gefunden.'));
            list.replaceChildren(...kids);
        }
        q.addEventListener('input', draw);
        draw();
        return h('div', { class: 'pb-postpick' }, posts.length > 6 ? q : null, list);
    }
    // Textfeld an den Inhalt anpassen. Beim kurzen Zurücksetzen auf „auto“ schrumpft das Feld – die Seitenleiste würde dabei
    // nach oben springen und der Browser den Cursor danach an den unteren Rand scrollen. Darum Scroll-Stand aller
    // scrollbaren Eltern (und des Fensters) merken und danach wiederherstellen.
    function autosize(ta) {
        const keep = [];
        for (let el = ta.parentElement; el; el = el.parentElement) if (el.scrollHeight > el.clientHeight) keep.push([el, el.scrollTop]);
        const winY = window.scrollY;
        ta.style.height = 'auto';
        ta.style.height = Math.min(ta.scrollHeight + 2, 420) + 'px';
        keep.forEach(([el, top]) => { if (el.scrollTop !== top) el.scrollTop = top; });
        if (window.scrollY !== winY) window.scrollTo(window.scrollX, winY);
    }

    /* ---------- Bildfeld ---------- */
    /* size (optional) = empfohlene Größe [Breite, Höhe] in px: Hinweis neben den Knöpfen; nach dem Laden des Bildes
       zusätzlich dessen echte Größe – zu klein oder anderes Seitenverhältnis wird markiert. */
    function imageField(value, onChange, size) {
        const thumb = h('div', { class: 'pb-thumb' });
        const sizeBadge = size ? h('span', { class: 'pb-img-size', title: 'Empfohlene Bildgröße' }) : null;
        const showSize = (img) => {
            if (!sizeBadge) return;
            const [w, hh] = size;
            const base = 'Ideal: ' + w + ' × ' + hh + ' px';
            if (!img || !img.naturalWidth) { sizeBadge.className = 'pb-img-size'; sizeBadge.textContent = base; return; }
            const nw = img.naturalWidth, nh = img.naturalHeight;
            const small = nw < w || nh < hh, ratio = Math.abs(nw / nh - w / hh) > 0.08;
            sizeBadge.className = 'pb-img-size' + (small || ratio ? ' is-warn' : ' is-ok');
            sizeBadge.textContent = base + ' · dein Bild: ' + nw + ' × ' + nh + ' px' + (small ? ' (zu klein)' : ratio ? ' (wird zugeschnitten)' : ' ✓');
        };
        const url = h('input', { class: 'input mono pb-img-url', type: 'text', value, placeholder: '… oder Bild-Adresse https://…' });
        const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', hidden: true });
        const del = iconBtn('trash', 'Bild entfernen', () => apply(''), 'is-danger');
        const apply = (v) => { value = v; url.value = v; paint(); onChange(v); };
        function paint() {
            const img = value ? thumbImg(value, { loading: 'eager' }) : null;
            if (img && sizeBadge) {
                // echte Größe vom Original lesen – ein Bild außerhalb der Seite wird nur angefragt, nicht dekodiert/gezeichnet
                const probe = new Image();
                probe.addEventListener('load', () => showSize(probe)); probe.addEventListener('error', () => showSize(null));
                probe.src = srcOf(value);
            }
            thumb.replaceChildren(img || icon('image'));
            thumb.classList.toggle('is-empty', !value);
            del.hidden = !value;
            showSize(null);
        }
        url.addEventListener('change', () => apply(url.value.trim()));
        file.addEventListener('change', async () => { if (file.files[0]) { const r = await upload(file.files[0], thumb); if (r) apply(r.path); } file.value = ''; });
        const box = h('div', { class: 'pb-image-field' }, thumb,
            h('div', { class: 'pb-image-actions' },
                h('div', { class: 'pb-image-btns' },
                    btn('Hochladen', 'upload', () => file.click(), 'btn-silver pb-sm'),
                    btn('Mediathek', 'grid', () => mediaLibrary(apply), 'btn-ghost pb-sm'),
                    del, sizeBadge),
                url, file));
        dropZone(box, async (files) => { const r = await upload(files[0], thumb); if (r) apply(r.path); });
        paint();
        return box;
    }
    function dropZone(el, onFiles) {
        el.addEventListener('dragover', (e) => { if (e.dataTransfer.types.includes('Files')) { e.preventDefault(); el.classList.add('is-drop'); } });
        el.addEventListener('dragleave', () => el.classList.remove('is-drop'));
        el.addEventListener('drop', (e) => {
            if (!e.dataTransfer.files.length) return;
            e.preventDefault(); e.stopPropagation(); el.classList.remove('is-drop');
            onFiles(Array.from(e.dataTransfer.files));
        });
    }
    async function upload(f, busyEl, quiet, onProg) {   // quiet: keine Meldung bei Doppelten (die Mediathek fasst sie selbst zusammen) · onProg(gesendet, gesamt)
        if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) { toast('„' + f.name + '“ ist kein unterstütztes Bild (JPG, PNG, WebP, GIF).', 'err'); return null; }
        if (f.size > PB.maxUpload) { toast('„' + f.name + '“ ist größer als ' + Math.round(PB.maxUpload / 1048576) + ' MB.', 'err'); return null; }
        const fd = new FormData(); fd.append('file', f);
        if (busyEl) busyEl.classList.add('is-busy');
        try {
            const r = onProg ? await apiUpload('upload', fd, onProg) : await api('upload', { form: fd });
            if (r && r.duplicate && !quiet) toast('„' + f.name + '“ ist schon in der Mediathek – das vorhandene Bild wird verwendet.');
            if (r && r.missing && r.missing.length) {
                try { await makeVariants(f, r.path, r.missing); } catch (e) { console.warn('Bildfassungen für ' + r.path + ' nicht erstellt:', e); }
            }
            return r;
        }
        catch (e) { toast(e.message, 'err'); return null; }
        finally { if (busyEl) busyEl.classList.remove('is-busy'); }
    }

    /* Verkleinerte Fassungen (PB_IMG_SIZES: 640/1280/2048 px) im Browser erzeugen – der Server braucht dafür keine Bildbibliothek.
       Die Website zeigt dann z. B. im Portfolio-Raster ein 640-px-Bild statt eines 24-Megapixel-Originals. */
    async function makeVariants(blob, path, widths) {
        if (!window.createImageBitmap || !widths || !widths.length) return 0;
        const bmp = await createImageBitmap(blob);   // berücksichtigt die EXIF-Drehung
        const alpha = /\.(png|webp)$/i.test(path);
        let src = bmp, done = 0;
        try {
            for (const w of widths.slice().sort((a, b) => b - a)) {   // groß → klein: jede Stufe aus der vorigen (sauberer und schneller)
                const tw = Math.min(w, src.width), th = Math.max(1, Math.round(src.height * tw / src.width));
                const c = document.createElement('canvas');
                c.width = tw; c.height = th;
                const g = c.getContext('2d');
                g.imageSmoothingEnabled = true; g.imageSmoothingQuality = 'high';
                g.drawImage(src, 0, 0, tw, th);
                let out = await new Promise((res) => c.toBlob(res, 'image/webp', .82));
                if (!out || out.type !== 'image/webp') {
                    if (alpha) { src = c; continue; }   // ohne WebP keine Transparenz – dann lieber das Original
                    out = await new Promise((res) => c.toBlob(res, 'image/jpeg', .85));
                }
                if (out) {
                    const fd = new FormData();
                    fd.append('path', path); fd.append('width', String(w)); fd.append('file', out, 'v.' + (out.type === 'image/webp' ? 'webp' : 'jpg'));
                    await api('upload_variant', { form: fd });
                    done++;
                }
                src = c;
            }
        } finally { if (bmp.close) bmp.close(); }
        return done;
    }
    let variantsBusy = false;
    async function backfillVariants() {
        if (variantsBusy || !window.createImageBitmap) return;
        variantsBusy = true;
        try {
            const todo = ((await api('media')).files || []).filter((f) => f.missing && f.missing.length);
            if (!todo.length) return;
            toast('Optimiere ' + todo.length + (todo.length === 1 ? ' Bild' : ' Bilder') + ' für die Website (kleinere Fassungen) …');
            let n = 0;
            for (const f of todo) {
                try {
                    const b = await (await fetch(f.url, { credentials: 'same-origin' })).blob();
                    if (await makeVariants(b, f.path, f.missing)) n++;
                } catch (e) { console.warn('Bildfassungen für ' + f.path + ' nicht erstellt:', e); }
            }
            if (n) {
                toast(n + (n === 1 ? ' Bild' : ' Bilder') + ' optimiert – die Website lädt jetzt kleinere Fassungen.');
                if (frames && S.view === 'edit') schedulePreview();
            }
        } catch (e) { /* still: nächster Versuch beim nächsten Öffnen */ } finally { variantsBusy = false; }
    }

    /* Bild aus der Mediathek wählen. opts.multi: mehrere ankreuzen (Reihenfolge = Klick-Reihenfolge, höchstens opts.max) und
       mit „… übernehmen“ als Liste an onPick geben (Galerie & Co.); sonst übernimmt ein Klick sofort ein Bild. Ordner-Chips filtern. */
    let MLIB_FOLDER = '';   // zuletzt gewählter Ordner (bleibt beim nächsten Öffnen)
    async function mediaLibrary(onPick, opts) {
        const multi = !!(opts && opts.multi), max = (opts && opts.max) || 200;
        const picked = [];   // gewählte Pfade in Klick-Reihenfolge
        const grid = h('div', { class: 'pb-media' }, h('div', { class: 'pb-loading' }, 'Lade Bilder …'));
        const chips = h('div', { class: 'chips pb-mlib-folders' });
        const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', multiple: true, hidden: true });
        let files = [], folders = [];
        const take = btn('Übernehmen', 'check', () => { if (!picked.length) return; m.close(); onPick(picked.slice()); }, 'btn-primary');
        const syncTake = () => {
            if (!multi) return;
            take.disabled = !picked.length;
            take.lastChild.textContent = picked.length ? picked.length + (picked.length === 1 ? ' Bild übernehmen' : ' Bilder übernehmen') : 'Bilder anklicken';
            grid.querySelectorAll('.pb-media-item').forEach((el) => {
                const i = picked.indexOf(el.dataset.path);
                el.classList.toggle('is-picked', i >= 0);
                const no = el.querySelector('.pb-media-no'); if (no) no.textContent = i >= 0 ? String(i + 1) : '';
            });
        };
        const paint = () => {
            const counts = {}; files.forEach((f) => { if (f.folder) counts[f.folder] = (counts[f.folder] || 0) + 1; });
            const names = [...new Set([...folders, ...Object.keys(counts)])].sort((a, b) => a.localeCompare(b, 'de'));
            if (MLIB_FOLDER && !names.includes(MLIB_FOLDER)) MLIB_FOLDER = '';
            const chip = (k, label, n) => h('button', { type: 'button', class: 'chip' + (MLIB_FOLDER === k ? ' is-active' : ''), onclick: () => { MLIB_FOLDER = k; paint(); } },
                k ? icon('folder') : null, label, h('small', null, String(n)));
            chips.replaceChildren(...(names.length ? [chip('', 'Alle', files.length), ...names.map((n) => chip(n, n, counts[n] || 0))] : []));
            chips.hidden = !names.length;
            const shown = files.filter((f) => !MLIB_FOLDER || f.folder === MLIB_FOLDER);
            grid.replaceChildren(...(shown.length ? shown.map((f) => h('div', { class: 'pb-media-item', 'data-path': f.path },
                h('button', { type: 'button', class: 'pb-media-pick', title: f.path, onclick: () => {
                    if (!multi) { onPick(f.path); m.close(); return; }
                    const i = picked.indexOf(f.path);
                    if (i >= 0) picked.splice(i, 1);
                    else if (picked.length >= max) { toast('Höchstens ' + max + ' Bilder – die Liste ist sonst voll.', 'err'); return; }
                    else picked.push(f.path);
                    syncTake();
                } }, thumbImg(f.path), multi ? h('span', { class: 'pb-media-no', 'aria-hidden': 'true' }) : null),
                can('pages.delete') && iconBtn('trash', 'Bild endgültig löschen', async () => {   // Löschen aus der Bildbibliothek: Pagebuilder-Recht „Löschen“
                    if (!(await confirmBox('Dieses Bild endgültig vom Server löschen? Das lässt sich nicht rückgängig machen.', 'Endgültig löschen', true))) return;
                    try { await api('media_delete', { body: { path: f.path } }); toast('Bild gelöscht'); const i = picked.indexOf(f.path); if (i >= 0) picked.splice(i, 1); load(); } catch (e) { toast(e.message, 'err'); }
                }, 'is-danger pb-media-del')))
                : [h('div', { class: 'pb-empty' }, icon('image'), h('span', null, files.length ? 'Keine Bilder in diesem Ordner' : 'Noch keine Bilder hochgeladen'))]));
            syncTake();
        };
        const load = async () => {
            try { const r = await api('media'); files = r.files || []; folders = r.folders || []; } catch (e) { toast(e.message, 'err'); files = []; }
            paint();
        };
        // Hochladen im Dialog: im Mehrfach-Modus sind die neuen Bilder gleich angekreuzt
        const uploadMany = async (list) => {
            for (const f of list) { const r = await upload(f, grid); if (r && multi && !picked.includes(r.path) && picked.length < max) picked.push(r.path); }
            load();
        };
        file.addEventListener('change', () => { uploadMany(Array.from(file.files)); file.value = ''; });
        const body = h('div', null, h('p', { class: 'hint', style: 'margin-bottom:12px' }, multi
            ? 'Klicke die Bilder an, die du hinzufügen möchtest – die Zahl zeigt die Reihenfolge. Noch einmal klicken hebt die Auswahl auf. Neue Bilder kannst du auch hierher ziehen.'
            : 'Klicke auf ein Bild, um es zu verwenden. Neue Bilder kannst du auch einfach hierher ziehen.'), chips, grid, file);
        dropZone(body, uploadMany);
        const m = modal(multi ? 'Bilder aus der Mediathek' : 'Mediathek', body,
            [btn('Bilder hochladen', 'upload', () => file.click(), multi ? 'btn-ghost' : 'btn-primary'), multi ? take : null].filter(Boolean), { cls: 'pb-modal-wide' });
        load();
    }

    /* ---------- Punkte per Klick setzen ----------
       placer 'xy' (Bild mit Hotspots): Klick ins Bild = neuer Punkt (x/y in %), Punkt ziehen = verschieben */
    function placerUI(f, obj, items, key) {
        const full = items.length >= (f.max || 50);
        const stage = h('div', { class: 'pb-placer-stage' });
        const box = h('div', { class: 'pb-placer' }, stage,
            h('p', { class: 'hint pb-placer-hint' }, (full ? 'Höchstzahl erreicht – ' : 'Klick ins Bild setzt einen neuen Punkt, ') + 'Punkte lassen sich mit der Maus verschieben.'));
        const clamp = (v) => Math.max(0, Math.min(100, Math.round(v)));
        let posOf, valueAt;   // Punkt → [links %, oben %] im Bühnen-Rechteck · Klick-Position → Werte für den Eintrag
        const paint = () => {
            stage.querySelectorAll('.pb-placer-dot').forEach((d) => d.remove());
            items.forEach((it, n) => {
                const [l, t] = posOf(it);
                const dot = h('button', { type: 'button', class: 'pb-placer-dot' + (S.openItems.has(key + ':' + n) ? ' is-open' : ''), style: 'left:' + l + '%;top:' + t + '%',
                    title: (it.title || it.name || 'Punkt') + ' – ziehen zum Verschieben', 'aria-label': 'Punkt ' + (n + 1) + ' verschieben' }, String(n + 1));
                dot.addEventListener('pointerdown', (e) => {
                    e.preventDefault(); e.stopPropagation();
                    dot.setPointerCapture(e.pointerId);
                    let moved = false;
                    const move = (ev) => { moved = true; Object.assign(it, valueAt(ev)); const [l2, t2] = posOf(it); dot.style.left = l2 + '%'; dot.style.top = t2 + '%'; };
                    const up = () => {
                        dot.removeEventListener('pointermove', move); dot.removeEventListener('pointerup', up); dot.removeEventListener('pointercancel', up);
                        if (!moved) { if (S.openItems.has(key + ':' + n)) S.openItems.delete(key + ':' + n); else S.openItems.add(key + ':' + n); }
                        changed(true);
                    };
                    dot.addEventListener('pointermove', move); dot.addEventListener('pointerup', up); dot.addEventListener('pointercancel', up);
                });
                stage.append(dot);
            });
        };
        const ready = () => {
            stage.addEventListener('click', (e) => {
                if (full || e.target.closest('.pb-placer-dot')) return;
                items.push(newItem(f, valueAt(e)));
                S.openItems.add(key + ':' + (items.length - 1));
                changed(true);
            });
            paint();
        };
        if (f.placer !== 'xy') return null;
        if (!obj.image) return h('p', { class: 'hint pb-placer-hint' }, 'Wähle oben ein Bild – dann kannst du die Punkte direkt ins Bild klicken.');
        stage.append(thumbImg(obj.image, { class: 'pb-placer-img', draggable: 'false' }));
        posOf = (it) => [clamp(+it.x || 0), clamp(+it.y || 0)];
        valueAt = (e) => { const r = stage.getBoundingClientRect(); return { x: clamp((e.clientX - r.left) / r.width * 100), y: clamp((e.clientY - r.top) / r.height * 100) }; };
        ready();
        return box;
    }

    /* ---------- Listen (Galerie-Bilder, Karten, Kacheln) ---------- */
    function listFieldUI(f, obj, key) {
        const items = obj[f.key] = obj[f.key] || [];
        const box = h('div', { class: 'pb-list-field' });
        const itemSummary = (it, n) => {
            // Navigation: Ziel-Baustein beim Namen nennen
            const tb = it.target && S.page ? S.page.blocks.find((x) => x.id === it.target) : null;
            const tgt = tb ? ((tb.data && (tb.data.title || tb.data.kicker)) || blockLabel(tb)) : '';
            const s = it.title || it.name || it.label || tgt || it.text || it.alt || (it.image ? decodeURIComponent(it.image.split('/').pop()).replace(/\+/g, ' ') : '') || '';
            return (f.item || 'Eintrag') + ' ' + (n + 1) + (s ? ' · ' + (s.length > 32 ? s.slice(0, 30) + '…' : s) : '');
        };
        const hasImage = f.fields[0].type === 'image';
        // maxBy [Feld, Faktor]: Höchstzahl hängt von einem anderen Feld ab (Raster 2 × 2 → 4 Felder, Reihe 1 × 3 → 3 …)
        const maxN = f.maxBy ? Math.max(1, Math.min(f.max || 50, (parseInt(obj[f.maxBy[0]], 10) || 1) * f.maxBy[1])) : (f.max || 50);
        if (f.placer) { const pl = placerUI(f, obj, items, key); if (pl) box.append(pl); }   // Punkte per Klick setzen (Hotspots)
        items.forEach((it, n) => {
            const k = key + ':' + n;
            const open = S.openItems.has(k);
            const sum = h('span', { class: 'pb-item-title' }, itemSummary(it, n));
            const thumb = hasImage && it.image ? thumbImg(it.image, { class: 'pb-item-thumb' }) : null;
            // showIf auch in Listen-Einträgen (z. B. Abzeichen nur bei „hervorheben“, Alternativtext nur bei Bild-Feldern):
            // ändert sich ein Feld, von dem andere abhängen, wird nur dieser Eintrag neu aufgebaut
            const deps = new Set(f.fields.filter((sf) => sf.showIf).map((sf) => sf.showIf[0]));
            const buildBody = () => {
                const body = h('div', { class: 'pb-item-body' });
                const fill = () => body.replaceChildren(...f.fields.filter((sf) => showIfOk(sf, it)).map((sf) =>
                    field(sf, it, () => { sum.textContent = itemSummary(it, n); if (deps.has(sf.key)) fill(); }, k + ':' + sf.key)));
                fill();
                return body;
            };
            // Auf-/Zuklappen nur an diesem Eintrag – früher wurde die ganze Seitenleiste neu gebaut: sie blitzte auf und sprang
            const head = h('div', { class: 'pb-item-head', 'aria-expanded': open ? 'true' : 'false', onclick: (e) => {
                if (e.target.closest('.pb-ibtn')) return;
                const nowOpen = !card.classList.contains('is-open');
                if (nowOpen) S.openItems.add(k); else S.openItems.delete(k);
                card.classList.toggle('is-open', nowOpen);
                head.setAttribute('aria-expanded', nowOpen ? 'true' : 'false');
                let body = card.querySelector(':scope > .pb-item-body');
                if (nowOpen && !body) card.append(body = buildBody());
                if (body) body.hidden = !nowOpen;
            } }, thumb, sum,
                h('span', { class: 'pb-block-actions' },
                    iconBtn('up', 'Nach oben', () => { if (n > 0) { items.splice(n - 1, 0, items.splice(n, 1)[0]); changed(true); } }),
                    iconBtn('down', 'Nach unten', () => { if (n < items.length - 1) { items.splice(n + 1, 0, items.splice(n, 1)[0]); changed(true); } }),
                    iconBtn('trash', 'Entfernen', () => { items.splice(n, 1); S.openItems.delete(k); changed(true); }, 'is-danger')),
                h('span', { class: 'pb-chevron' }, icon('down')));
            // passt nicht mehr ins Raster (z. B. von 2 × 3 auf 2 × 2 verkleinert): markieren – wird nicht angezeigt
            if (n >= maxN) head.insertBefore(h('span', { class: 'pb-item-over', title: 'Passt nicht ins gewählte Raster und wird auf der Website nicht angezeigt – löschen oder mehr Felder je Reihe wählen' }, 'nicht sichtbar'), head.querySelector('.pb-block-actions'));
            const card = h('div', { class: 'pb-item' + (open ? ' is-open' : '') + (n >= maxN ? ' is-over' : '') }, head);
            if (open) card.append(buildBody());
            box.append(card);
        });
        const full = items.length >= maxN;
        const actions = h('div', { class: 'pb-list-actions' },
            btn((f.item || 'Eintrag') + ' hinzufügen', 'plus', () => { items.push(newItem(f)); S.openItems.add(key + ':' + (items.length - 1)); changed(true); }, 'btn-ghost pb-sm'));
        if (hasImage) {
            const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', multiple: true, hidden: true });
            const addFiles = async (list) => {
                for (const fl of list) {
                    if (items.length >= maxN) break;
                    const r = await upload(fl, box);
                    if (r) items.push(newItem(f, { [f.fields[0].key]: r.path }));
                }
                changed(true);
            };
            file.addEventListener('change', () => { addFiles(Array.from(file.files)); file.value = ''; });
            // mehrere vorhandene Bilder auf einmal aus der Mediathek (je Bild ein neuer Eintrag, in Klick-Reihenfolge)
            const fromLib = () => mediaLibrary((paths) => {
                const room = maxN - items.length;
                paths.slice(0, room).forEach((p) => items.push(newItem(f, { [f.fields[0].key]: p })));
                if (paths.length > room) toast('Nur ' + room + ' von ' + paths.length + ' Bildern passen noch hinein.', 'err');
                else toast(paths.length + (paths.length === 1 ? ' Bild' : ' Bilder') + ' hinzugefügt');
                changed(true);
            }, { multi: true, max: maxN - items.length });
            actions.append(btn('Mehrere hochladen', 'upload', () => file.click(), 'btn-silver pb-sm'), btn('Aus Mediathek', 'grid', fromLib, 'btn-ghost pb-sm'), file);
            dropZone(box, addFiles);
        }
        if (full) actions.querySelectorAll('button').forEach((b) => { b.disabled = true; });
        box.append(actions);
        if (full && f.maxBy) box.append(h('p', { class: 'hint pb-list-full' }, 'Das Raster ist voll (' + maxN + ' ' + (maxN === 1 ? 'Feld' : 'Felder') + '). Für mehr Felder oben „' + (f.maxBy[1] === 2 ? 'Felder je Reihe' : 'Felder nebeneinander') + '“ erhöhen.'));
        return h('div', { class: 'field pb-field' }, h('span', { class: 'label' }, f.label + ' (' + items.length + ')'), box,
            hasImage ? h('span', { class: 'hint' }, 'Tipp: Bilder einfach in diesen Bereich ziehen.') : null);
    }

    /* ================================================================== VORSCHAU */
    let previewSeq = 0;
    // Animation in der Vorschau: an (Standard) oder aus, um Rechenleistung zu sparen – wird im Browser gemerkt
    let previewAnim = true;
    try { previewAnim = localStorage.getItem('pb-preview-anim') !== '0'; } catch (e) { /* egal */ }
    const schedulePreview = debounce(() => refreshPreview(), 500);
    // Leeren der alten Vorschau (verzögert) – muss bei jeder neuen Vorschau abgebrochen werden: sonst leert der Zeitgeber
    // genau das Fenster, in das die neue Vorschau gerade lädt, und dieses leere Fenster kommt nach vorn („weißer Bildschirm“)
    let blankTimer = 0;
    async function refreshPreview() {
        if (!frames) return;
        clearTimeout(blankTimer);
        const seq = ++previewSeq;
        try {
            const r = await fetch(PB.preview, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': PB.csrf }, body: JSON.stringify(S.page) });
            if (r.status === 401) { toast('Sitzung abgelaufen – bitte neu anmelden.', 'err'); return; }
        } catch (e) { return; }
        if (seq !== previewSeq) return;
        const cur = frames[front], back = frames[1 - front];
        let y = 0;
        try { y = cur.contentWindow.scrollY; } catch (e) { /* egal */ }
        clearTimeout(blankTimer);   // auch nach dem Absenden: ein inzwischen gestarteter Zeitgeber darf „back“ nicht mehr leeren
        back.onload = () => {
            if (seq !== previewSeq) return;
            // Sicherheitsnetz: nie ein leeres Fenster (about:blank) nach vorn holen – dann einfach neu laden
            try { if (back.contentWindow.location.href === 'about:blank') { back.src = PB.preview + '?t=' + Date.now() + (previewAnim ? '&anim=1' : ''); return; } } catch (e) { /* egal */ }
            // sofort an die alte Stelle – die Website scrollt sonst „weich“ (scroll-behavior: smooth) sichtbar vom Seitenanfang dorthin;
            // nach dem ersten Bildaufbau noch einmal, falls die Seite inzwischen höher geworden ist (Bilder, Canvas)
            const toY = () => { try { back.contentWindow.scrollTo({ top: y, left: 0, behavior: 'instant' }); } catch (e) { /* egal */ } };
            toY();
            try { back.contentWindow.requestAnimationFrame(toY); } catch (e) { /* egal */ }
            back.classList.add('is-front'); back.removeAttribute('tabindex');
            cur.classList.remove('is-front'); cur.setAttribute('tabindex', '-1');
            front = 1 - front;
            pvAttach();   // Werkzeugleiste, „+“ und Texte-Bearbeiten im neuen Vorschau-Dokument
            highlight(false);
            // die alte Vorschau leeren, damit nicht zwei Animationen gleichzeitig rechnen
            blankTimer = setTimeout(() => { if (!cur.classList.contains('is-front') && seq === previewSeq) cur.src = 'about:blank'; }, 400);
        };
        back.src = PB.preview + '?t=' + Date.now() + (previewAnim ? '&anim=1' : '');
    }
    function highlight(scroll) {
        if (!frames) return;
        try { frames[front].contentWindow.postMessage({ pbHighlight: S.selected, scroll: !!scroll }, location.origin); } catch (e) { /* egal */ }
        pvPlace();
        if (scroll) setTimeout(pvPlace, 450);   // nach dem weichen Scrollen der Vorschau
    }
    window.addEventListener('message', (e) => {
        if (e.origin !== location.origin || !e.data || S.view !== 'edit') return;
        if (typeof e.data.pbSelect === 'number') pvSelect(e.data.pbSelect);
    });
    /* Klick in der Vorschau: Baustein nur auswählen (Werkzeugleiste erscheint) – das Einstellungs-Fenster öffnet das Zahnrad.
       Ist das Fenster schon offen, wechselt es zum angeklickten Baustein. */
    function pvSelect(i, noOpen) {
        const b = S.page && S.page.blocks[i]; if (!b) return;
        if (S.selected !== i) S.child = null;   // anderer Baustein → nicht mehr im Baustein einer Gruppe
        // Einstellungen als Spalte rechts (breites Fenster): Klick öffnet sie gleich mit – sie verdecken die Vorschau nicht.
        // Beim Text-Bearbeiten (noOpen) nur auswählen, sonst verschiebt die neue Spalte den Text unter dem Mauszeiger.
        if (BWIN || (!noOpen && innerWidth > 1000 && app.querySelector('.pb-main.pb-edit'))) {
            S.selected = i; S.open = new Set([b.id]);
            renderSide();
            const c = side && side.querySelector('.pb-block[data-i="' + i + '"]');
            if (c) c.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            highlight(false);
            return;
        }
        S.selected = i;
        if (side) {
            side.querySelectorAll('.pb-block.is-selected').forEach((x) => x.classList.remove('is-selected'));
            const c = side.querySelector('.pb-block[data-i="' + i + '"]');
            if (c) { c.classList.add('is-selected'); c.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        }
        highlight(false);
    }

    /* ================================================================== DIREKT IN DER VORSCHAU BEARBEITEN
       Die Vorschau hat dieselbe Herkunft → der Editor greift direkt auf ihr Dokument zu (pvAttach nach jedem Laden).
       · Werkzeugleiste am gewählten Baustein (Ebene .pb-pv-ui über dem iframe): Griff = Ziehen (pbDrag, wie aus der Liste),
         Hoch/Runter, Duplizieren, Ausblenden, Einstellungen, Löschen
       · „+“ an der Kante zwischen zwei Bausteinen → palette(Stelle)
       · Texte direkt tippen: Textknoten, die genau einem Text-/Textfeld des Bausteins entsprechen (auch Listen-Einträge),
         werden beim ersten Überfahren in <span class="pb-ed" data-path> gehüllt. Klick = bearbeiten, Enter/Klick daneben =
         fertig, Esc = zurück. Getippt wird ohne Neuladen der Vorschau; mehrzeilige Felder (Markdown) zeichnen danach neu. */
    const pvDoc = () => { try { return frames && frames[front] && frames[front].contentDocument; } catch (e) { return null; } };
    const pvTop = (doc) => doc ? [...doc.querySelectorAll('[data-pb]')].filter((el) => !el.parentElement.closest('[data-pb]')) : [];
    const pvBlockEl = (doc, i) => pvTop(doc).find((el) => +el.getAttribute('data-pb') === i) || null;
    let pvEditing = null, pvInsT = 0;
    function pvUi() {
        const box = stage && stage.isConnected ? stage.querySelector('.pb-frame-box') : null;
        if (!box) return null;
        let ui = box.querySelector(':scope > .pb-pv-ui');
        if (!ui) {
            const insBtn = h('button', { type: 'button', class: 'pb-pv-insbtn', title: 'Hier einen Baustein einfügen' }, icon('plus'), h('span', null, 'Baustein einfügen'));
            const ins = h('div', { class: 'pb-pv-ins', hidden: true }, insBtn);
            insBtn.addEventListener('click', () => { ins.hidden = true; palette(+ins.dataset.at); });
            ins.addEventListener('mouseenter', () => clearTimeout(pvInsT));
            ins.addEventListener('mouseleave', () => pvInsHide(250));
            ui = h('div', { class: 'pb-pv-ui' }, h('div', { class: 'pb-pv-bar', hidden: true, role: 'toolbar', 'aria-label': 'Gewählter Baustein' }), ins);
            box.append(ui);
        }
        return ui;
    }
    function pvInsHide(ms) {
        clearTimeout(pvInsT);
        pvInsT = setTimeout(() => { const ui = pvUi(); if (ui) ui.querySelector('.pb-pv-ins').hidden = true; }, ms || 0);
    }
    // Aktionen am Baustein i – gleiche Wirkung wie die Knöpfe in der Liste / im Baustein-Fenster
    async function blockOp(i, op) {
        const bl = S.page.blocks, b = bl[i]; if (!b) return;
        if (op === 'up') return move(i, i - 1);
        if (op === 'down') return move(i, i + 1);
        if (op === 'hide') { b.hidden = !b.hidden; changed(true); return; }
        if (op === 'dup') { const c = clone(b); c.id = uid(); bl.splice(i + 1, 0, c); S.open = new Set([c.id]); S.selected = i + 1; changed(true); highlight(true); return; }
        if (op === 'edit') { S.selected = i; S.open = new Set([b.id]); renderSide(); highlight(false); return; }
        if (op === 'del') {
            if (!(await confirmBox('Baustein „' + blockLabel(b) + (summary(b) ? ' – ' + summary(b) : '') + '“ löschen?', 'Löschen', true))) return;
            const k = bl.indexOf(b); if (k < 0) return;
            bl.splice(k, 1); S.selected = -1; S.open = new Set(); changed(true);
        }
    }
    // Werkzeugleiste an den gewählten Baustein setzen (über seiner Oberkante, rechts; bleibt beim Scrollen oben im Bild)
    function pvPlace() {
        const ui = pvUi(); if (!ui) return;
        const bar = ui.querySelector('.pb-pv-bar'), doc = pvDoc();
        const i = S.selected, b = S.view === 'edit' && S.page ? S.page.blocks[i] : null;
        const el = b && !b.hidden ? pvBlockEl(doc, i) : null;
        if (!el || pbDrag.cur) { bar.hidden = true; return; }
        const key = b.id + ':' + i + ':' + S.page.blocks.length + ':' + blockLabel(b);
        if (bar.dataset.key !== key) {
            bar.dataset.key = key;
            const grip = h('button', { type: 'button', class: 'pb-pv-grip', title: 'Ziehen zum Verschieben (auf den Papierkorb = löschen)', 'aria-label': 'Verschieben' }, icon('drag'));
            grip.addEventListener('pointerdown', (e) => {
                if (S.tab !== 'blocks') { S.tab = 'blocks'; renderSide(); }
                const src = side && side.querySelector('.pb-block[data-id="' + b.id + '"]');
                if (src) pbDragPress(e, { kind: 'move', id: b.id, type: b.type, src });
            });
            const n = S.page.blocks.length;
            bar.replaceChildren(grip,
                h('span', { class: 'pb-pv-name' }, icon(BLOCKS[b.type].icon), h('span', null, blockLabel(b))),
                i > 0 ? iconBtn('up', 'Nach oben', () => blockOp(i, 'up')) : null,
                i < n - 1 ? iconBtn('down', 'Nach unten', () => blockOp(i, 'down')) : null,
                iconBtn('duplicate', 'Duplizieren', () => blockOp(i, 'dup')),
                iconBtn('eye', 'Ausblenden', () => blockOp(i, 'hide')),
                iconBtn('settings', 'Einstellungen', () => blockOp(i, 'edit')),
                iconBtn('trash', 'Löschen', () => blockOp(i, 'del'), 'is-danger'));
        }
        const fr = frames[front], H = fr.clientHeight, W = fr.clientWidth, r = el.getBoundingClientRect();
        if (r.bottom < 24 || r.top > H - 24) { bar.hidden = true; return; }
        bar.hidden = false;
        const bh = bar.offsetHeight, bw = bar.offsetWidth;
        // fest stehendes Menü der Website oben in der Vorschau nicht überdecken: Leiste erst darunter
        const lim = pvHeadBottom(doc) + 6;
        const top = r.top - bh - 6 >= lim ? r.top - bh - 6 : Math.max(lim, Math.min(r.bottom - bh - 6, r.top + 6));
        bar.style.top = Math.round(Math.min(top, H - bh - 6)) + 'px';
        bar.style.left = Math.round(Math.max(6, Math.min(W - bw - 6, r.right - bw - 8))) + 'px';
    }
    // Unterkante eines oben fest stehenden Menüs der Website (position fixed/sticky, beginnt ganz oben) – 0 ohne
    function pvHeadBottom(doc) {
        if (!doc || !doc.body) return 0;
        let b = 0;
        doc.querySelectorAll('body > header, body > nav, header, .site-nav, .nav, [class*="topbar"]').forEach((el) => {
            const cs = doc.defaultView.getComputedStyle(el);
            if (cs.position !== 'fixed' && cs.position !== 'sticky') return;
            const r = el.getBoundingClientRect();
            if (r.top <= 24 && r.height > 0 && r.height < 200 && r.width > doc.documentElement.clientWidth * .4) b = Math.max(b, r.bottom);
        });
        return b;
    }
    // „+“ nahe der Kante zwischen zwei Bausteinen (bzw. über dem ersten / unter dem letzten)
    // Letzte Mausposition in der Vorschau: beim Scrollen (dabei kommt kein mousemove) wird das „+“ neu berechnet,
    // sonst bliebe es an alter Stelle stehen und rutschte mitten in einen anderen Baustein
    let pvLast = null, pvSettleUntil = 0, pvSettleRun = false;
    /* Nach Scrollen/Mausbewegung noch kurz Bild für Bild nachführen: Bausteine mit Einblend-Animation (Design → Einblenden)
       gleiten nach dem Scrollen weiter an ihren Platz – „+“ und Werkzeugleiste würden sonst an alter Stelle stehen bleiben */
    function pvSettle() {
        pvSettleUntil = performance.now() + 1200;
        if (pvSettleRun) return;
        pvSettleRun = true;
        const tick = () => {
            pvPlace(); if (pvLast) pvRehover();
            if (performance.now() < pvSettleUntil && frames && stage && stage.isConnected) requestAnimationFrame(tick); else pvSettleRun = false;
        };
        requestAnimationFrame(tick);
    }
    function pvRehover() {
        const doc = pvDoc();
        if (!pvLast || !doc || pvLast.doc !== doc) { pvInsHide(); return; }
        const t = doc.elementFromPoint(pvLast.x, pvLast.y);
        if (!t) { pvInsHide(); return; }
        pvHover({ target: t, clientX: pvLast.x, clientY: pvLast.y }, true);
    }
    function pvHover(e, follow) {   // follow: Nachführen beim Scrollen/Gleiten (keine echte Mausbewegung)
        if (pbDrag.cur || pvEditing || S.view !== 'edit') { pvInsHide(); return; }
        const doc = e.target.ownerDocument || e.target, ui = pvUi(); if (!ui) return;
        pvLast = { doc, x: e.clientX, y: e.clientY };
        const blk = e.target.closest && e.target.closest('[data-pb]');
        if (blk && !blk.__pvm) pvMark(blk);
        // Reihenfolge wie auf der Seite (DOM), nicht nach Höhe sortiert – Bausteine können sich überlappen
        // (knappe Abstände, Einblend-Animationen mit Verschiebung, negative Ränder)
        const els = pvTop(doc).map((el) => ({ i: +el.getAttribute('data-pb'), r: el.getBoundingClientRect() })).filter((o) => o.r.height > 0);
        if (!els.length) { pvInsHide(); return; }
        // nie mitten in einem Baustein (mehr als 8 px von seinen Kanten entfernt)
        const inside = (y) => els.some((o) => y > o.r.top + 8 && y < o.r.bottom - 8);
        let best = null;
        for (let k = 0; k <= els.length; k++) {
            const prev = els[k - 1], next = els[k];
            // Lücke → Mitte der Lücke · Überlappung → Anfang des nächsten bzw. Ende des vorigen Bausteins
            const cands = !prev ? [next.r.top] : !next ? [prev.r.bottom]
                : next.r.top >= prev.r.bottom ? [(prev.r.bottom + next.r.top) / 2] : [next.r.top, prev.r.bottom];
            const y = cands.find((c) => !inside(c));
            if (y == null) continue;
            const at = next ? next.i : prev.i + 1, dist = Math.abs(e.clientY - y);
            if (dist <= 18 && (!best || dist < best.dist)) best = { y, at, dist };
        }
        const ins = ui.querySelector('.pb-pv-ins');
        // keine Kante mehr unter der Maus: beim Nachführen sofort weg (sonst stünde das „+“ kurz im Baustein),
        // bei echter Mausbewegung mit kurzer Verzögerung (Weg zum Knopf)
        if (!best) { if (follow) { clearTimeout(pvInsT); ins.hidden = true; } else if (!ins.hidden) pvInsHide(200); return; }
        clearTimeout(pvInsT);
        const H = frames[front].clientHeight;
        ins.dataset.at = best.at;
        ins.style.top = Math.round(Math.max(14, Math.min(H - 14, best.y))) + 'px';
        ins.hidden = false;
    }
    // Text-/Textfelder eines Bausteins: [{ path, v, multi }] (auch Felder in Listen-Einträgen, z. B. items.2.title)
    function pvFields(b) {
        const out = [], skip = /^(id|anchor|alt|css|cls|class|name)$/;
        const take = (f, val, path) => { if ((f.type === 'text' || f.type === 'textarea') && !skip.test(f.key) && typeof val === 'string' && val.trim()) out.push({ path, v: val.trim().replace(/\s+/g, ' '), multi: f.type === 'textarea' }); };
        (BLOCKS[b.type].fields || []).forEach((f) => {
            if (f.type === 'list' && Array.isArray(b.data[f.key])) b.data[f.key].forEach((it, n) => (f.fields || []).forEach((sf) => take(sf, it && it[sf.key], f.key + '.' + n + '.' + sf.key)));
            // Gruppe: Texte der Bausteine darin (Pfad blocks.<n>.data.<Feld>) – direkt in der Vorschau tippen
            else if (f.type === 'blocks' && b.data.mode === 'blocks' && Array.isArray(b.data[f.key])) b.data[f.key].forEach((c, n) => c && BLOCKS[c.type] && BLOCKS[c.type].fields.forEach((sf) => {
                if (sf.type === 'list' && Array.isArray(c.data[sf.key])) c.data[sf.key].forEach((it, m) => (sf.fields || []).forEach((ssf) => take(ssf, it && it[ssf.key], f.key + '.' + n + '.data.' + sf.key + '.' + m + '.' + ssf.key)));
                else take(sf, c.data && c.data[sf.key], f.key + '.' + n + '.data.' + sf.key);
            }));
            else take(f, b.data[f.key], f.key);
        });
        return out;
    }
    function pvMark(blk) {
        blk.__pvm = true;
        const b = S.page.blocks[+blk.getAttribute('data-pb')]; if (!b) return;
        const want = new Map();
        pvFields(b).forEach((x) => { if (!want.has(x.v)) want.set(x.v, []); want.get(x.v).push(x); });
        if (!want.size) return;
        const doc = blk.ownerDocument, tw = doc.createTreeWalker(blk, NodeFilter.SHOW_TEXT, { acceptNode: (n) =>
            n.parentElement.closest('script,style,textarea,select,option,svg,.pb-ed') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT });
        const hits = [];
        let n;
        while ((n = tw.nextNode())) {
            const list = want.get(n.nodeValue.trim().replace(/\s+/g, ' '));
            if (list && list.length) hits.push([n, list.shift()]);
        }
        hits.forEach(([node, x]) => {
            const sp = doc.createElement('span');
            sp.className = 'pb-ed'; sp.dataset.path = x.path; if (x.multi) sp.dataset.multi = '1';
            sp.title = 'Klicken zum Bearbeiten';
            node.replaceWith(sp); sp.append(node);
        });
        // Mehrzeilige Felder mit Absätzen/Formatierung (Markdown → mehrere Elemente): das innerste Element, dessen Text dem
        // Feld ohne Markdown-Zeichen entspricht, wird als Ganzes bearbeitbar (beim Bearbeiten erscheint der Rohtext)
        const flat = (s) => s.replace(/\s+/g, '');
        const stripMd = (s) => s.replace(/\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/(\*\*|__|~~|`|\*|_)/g, '')
            .replace(/^\s*(#{1,6}\s+|[-*+]\s+|\d+\.\s+|>\s?)/gm, '');
        [...want.values()].flat().filter((x) => x.multi).forEach((x) => {
            const raw = pvGet(b.data, x.path); if (typeof raw !== 'string') return;
            const goal = flat(stripMd(raw)); if (!goal) return;
            let found = null;
            blk.querySelectorAll('*').forEach((el) => { if (!el.closest('.pb-ed,script,style,svg') && flat(el.textContent) === goal) found = el; });
            if (!found || found === blk) return;
            found.classList.add('pb-ed'); found.dataset.path = x.path; found.dataset.multi = '1'; found.dataset.md = '1';
            found.title = 'Klicken zum Bearbeiten';
        });
    }
    const pvGet = (d, path) => path.split('.').reduce((o, k) => (o == null ? o : o[k]), d);
    function pvSet(d, path, v) { const ks = path.split('.'), last = ks.pop(); const o = ks.reduce((x, k) => x[k], d); o[last] = v; }
    function pvClick(e) {
        const ed = e.target.closest && e.target.closest('.pb-ed');
        if (!ed || S.view !== 'edit') return;
        e.preventDefault(); e.stopPropagation();   // nicht auswählen/Link folgen (Vorschau-Brücke hört erst danach)
        if (ed === pvEditing) return;
        const blk = ed.closest('[data-pb]'), i = +blk.getAttribute('data-pb');
        if (i !== S.selected) pvSelect(i, true);
        pvEditStart(ed, i, e.clientX, e.clientY);
    }
    function pvEditStart(ed, i, x, y) {
        const b = S.page.blocks[i], path = ed.dataset.path, multi = !!ed.dataset.multi, doc = ed.ownerDocument;
        if (!b || typeof pvGet(b.data, path) !== 'string') return;
        const before = pvGet(b.data, path), beforeText = ed.textContent, md = !!ed.dataset.md, beforeHtml = md ? ed.innerHTML : '';
        pvEditing = ed; pvInsHide();
        if (md) { ed.textContent = before; ed.classList.add('is-md'); }   // Rohtext mit Markdown statt der formatierten Absätze
        ed.contentEditable = 'plaintext-only';
        const plain = ed.contentEditable === 'plaintext-only';
        if (!plain) ed.contentEditable = 'true';
        ed.spellcheck = true;
        ed.classList.add('is-editing');
        ed.focus();
        // Schreibmarke an die Klickstelle (Rohtext: ans Ende)
        if (md) { try { const s = doc.getSelection(), rg = doc.createRange(); rg.selectNodeContents(ed); rg.collapse(false); s.removeAllRanges(); s.addRange(rg); } catch (err) { /* egal */ } }
        else try {
            const r = doc.caretRangeFromPoint ? doc.caretRangeFromPoint(x, y) : null;
            const p = !r && doc.caretPositionFromPoint ? doc.caretPositionFromPoint(x, y) : null;
            const rg = r || (p ? Object.assign(doc.createRange(), {}) : null);
            if (p) { rg.setStart(p.offsetNode, p.offset); rg.collapse(true); }
            if (rg && ed.contains(rg.startContainer)) { const s = doc.getSelection(); s.removeAllRanges(); s.addRange(rg); }
        } catch (err) { /* Schreibmarke bleibt am Anfang */ }
        const read = () => { let v = ed.innerText.replace(/ /g, ' '); if (!multi) v = v.replace(/\s*\n\s*/g, ' '); return v; };
        const onInput = () => {
            pvSet(b.data, path, read());
            S.dirty = true; updateTop(); pushHistorySoon(); syncListName(b);
        };
        const onKey = (e) => {
            e.stopPropagation();
            if (e.key === 'Enter' && !multi) { e.preventDefault(); ed.blur(); }
            else if (e.key === 'Escape') { e.preventDefault(); if (!md) ed.textContent = beforeText; pvSet(b.data, path, before); ed.dataset.esc = '1'; ed.blur(); }
        };
        const onPaste = (e) => {   // ohne „plaintext-only“: nur reinen Text einfügen
            if (plain) return;
            e.preventDefault();
            doc.execCommand('insertText', false, (e.clipboardData || doc.defaultView.clipboardData).getData('text/plain'));
        };
        const onBlur = () => {
            ed.removeEventListener('input', onInput); ed.removeEventListener('keydown', onKey); ed.removeEventListener('paste', onPaste); ed.removeEventListener('blur', onBlur);
            ed.contentEditable = 'false'; ed.removeAttribute('contenteditable'); ed.classList.remove('is-editing');
            pvEditing = null;
            const esc = ed.dataset.esc === '1'; delete ed.dataset.esc;
            const v = esc ? before : multi ? read().replace(/\n{3,}/g, '\n\n').trim() : read().trim();
            pvSet(b.data, path, v);
            if (md) { ed.classList.remove('is-md'); if (v === before) ed.innerHTML = beforeHtml; }   // unverändert: formatierte Fassung zurück
            if (v === before) return;
            S.dirty = true; updateTop(); pushHistory(); syncListName(b);
            if (BWIN && BWIN.id === b.id) syncBlockWin();   // Felder im Baustein-Fenster zeigen den neuen Text
            if (multi || !v) schedulePreview();               // Absätze/Formatierung neu zeichnen bzw. leeres Feld ausblenden
        };
        ed.addEventListener('input', onInput); ed.addEventListener('keydown', onKey); ed.addEventListener('paste', onPaste); ed.addEventListener('blur', onBlur);
    }
    const PV_CSS = '.pb-ed{border-radius:3px;cursor:text;transition:outline-color .12s}'
        + '.pb-ed:hover{outline:1px dashed color-mix(in srgb,currentColor 55%,transparent);outline-offset:3px}'
        + '.pb-ed.is-editing{outline:2px solid var(--sp-accent,#2f6bff);outline-offset:3px;cursor:text;caret-color:var(--sp-accent,#2f6bff)}'
        + '.pb-ed.is-md{white-space:pre-wrap;font-family:ui-monospace,Consolas,monospace;font-size:.92em;display:block}'
        + 'html.pb-dd-active .pb-ed{outline:0!important}';
    function pvAttach() {
        const fr = frames && frames[front], doc = pvDoc();
        if (!doc || !doc.body) return;
        if (!doc.__pv) {
            doc.__pv = true;
            const st = doc.createElement('style'); st.textContent = PV_CSS; doc.head.append(st);
            const win = fr.contentWindow;
            win.addEventListener('scroll', pvSettle, { passive: true });
            win.addEventListener('resize', () => requestAnimationFrame(pvPlace));
            win.addEventListener('click', pvClick, true);   // Fenster-Ebene: läuft vor dem Klick-Auswählen der Vorschau-Brücke
            win.addEventListener('dblclick', (e) => {        // Doppelklick (nicht auf einem Text) = Einstellungen öffnen
                const blk = e.target.closest && !e.target.closest('.pb-ed') && e.target.closest('[data-pb]');
                if (blk && S.view === 'edit') { e.preventDefault(); blockOp(+blk.getAttribute('data-pb'), 'edit'); }
            });
            doc.addEventListener('mousemove', (e) => { pvHover(e); pvSettle(); }, { passive: true });
            doc.documentElement.addEventListener('mouseleave', () => { pvLast = null; pvInsHide(250); });
        }
        pvEditing = null;
        pvPlace();
    }
    window.addEventListener('resize', () => requestAnimationFrame(pvPlace));

    /* ================================================================== WEBSITE-INHALTE
       Blog, Pressefotos, Equipment und die Startseiten-Bereiche – aus PB.collections
       (inc/collections.php). Links die Liste, rechts das Formular des gewählten Eintrags. */
    const COLS = PB.collections;
    const MY_COLS = Object.keys(COLS).filter((k) => can('content', k));   // Inhaltsarten, die dieser Zugang bearbeiten darf
    // Jede Inhaltsart steht einzeln in der Seitenleiste (navTargets); zuletzt geöffnete merken
    let lastCol = null;
    try { lastCol = localStorage.getItem('pb-col'); } catch (e) { /* egal */ }

    /* ================================================================== ANFRAGEN (Kontaktformular → sp_messages)
       Liste mit Filter (Neu / Offen / Erledigt / Alle); Klick klappt die Nachricht auf und markiert sie als gelesen.
       „Antworten“ öffnet das E-Mail-Programm mit Betreff, „Erledigt“ hakt ab, Löschen behält eine Sicherung. */
    let msgFilter = 'open';
    /* ================================================================== MEDIATHEK (alle hochgeladenen Bilder, uploads/)
       Raster mit Vorschau, Maßen, Größe, Datum und wo das Bild verwendet wird; Suche, Filter (verwendet / unbenutzt / doppelt),
       Hochladen (auch per Ziehen), Adresse kopieren, Löschen (nur unbenutzte, Recht „Pagebuilder → Löschen“). API media_library. */
    let mediaQ = '', mediaFilter = 'all', mediaFolder = '', mediaTag = '';
    const mediaSel = new Set();
    /* Ordner & Schlagwörter eines oder mehrerer Bilder bearbeiten (API media_meta) */
    function mediaMetaDialog(list, files, done, known) {   // known: alle Ordner (auch leere, vom Server)
        const one = list.length === 1 ? list[0] : null;
        const folders = [...new Set([...(known || []), ...files.map((f) => f.folder)].filter(Boolean))].sort((a, b) => a.localeCompare(b, 'de'));
        const tags = [...new Set(files.flatMap((f) => f.tags))].sort((a, b) => a.localeCompare(b, 'de'));
        const dlF = h('datalist', { id: 'pb-mfolders' }, folders.map((f) => h('option', { value: f })));
        const dlT = h('datalist', { id: 'pb-mtags' }, tags.map((t) => h('option', { value: t })));
        const folder = h('input', { class: 'input', type: 'text', maxlength: '60', list: 'pb-mfolders', value: one ? one.folder : '', placeholder: one ? 'kein Ordner' : 'unverändert lassen' });
        const tagIn = h('input', { class: 'input', type: 'text', list: 'pb-mtags', value: one ? one.tags.join(', ') : '', placeholder: one ? 'z. B. Motorsport, Porsche, 2026' : 'Schlagwörter hinzufügen (mit Komma getrennt)' });
        const rmIn = one ? null : h('input', { class: 'input', type: 'text', list: 'pb-mtags', placeholder: 'Schlagwörter entfernen (mit Komma getrennt)' });
        const split = (s) => s.split(',').map((x) => x.trim()).filter(Boolean);
        const save = async () => {
            const body = { paths: list.map((f) => f.path) };
            if (one || folder.value.trim() !== '') body.folder = folder.value.trim();
            if (one) body.tags = split(tagIn.value); else { body.add = split(tagIn.value); body.remove = split(rmIn.value); }
            try { const r = await api('media_meta', { body }); m.close(); toast(one ? 'Gespeichert' : list.length + ' Bilder geändert'); done(r.files, r.folders); } catch (e) { toast(e.message, 'err'); }
        };
        const m = modal(one ? 'Ordner & Schlagwörter: ' + one.name : list.length + ' Bilder ordnen', h('div', { class: 'pb-form' }, dlF, dlT,
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Ordner'), folder, h('span', { class: 'hint' }, 'Nur zum Ordnen in der Mediathek – die Bildadresse auf der Website ändert sich nicht. Neuer Name = neuer Ordner.')),
            h('div', { class: 'field' }, h('label', { class: 'label' }, one ? 'Schlagwörter' : 'Schlagwörter hinzufügen'), tagIn),
            rmIn ? h('div', { class: 'field' }, h('label', { class: 'label' }, 'Schlagwörter entfernen'), rmIn) : null),
            [btn('Abbrechen', null, () => m.close()), btn('Speichern', 'check', save, 'btn-primary')]);
    }
    async function showMedia() {
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'media', dirty: false, page: null });
        history.replaceState(null, '', '?bereich=mediathek');
        frames = null;
        app.replaceChildren(topbar(), h('div', { class: 'pb-loading' }, 'Mediathek wird geladen …'));
        let files = [], folders = [], canDel = false;
        const load = async () => { try { const r = await api('media_library'); files = r.files; folders = r.folders || []; canDel = r.canDelete; } catch (e) { toast(e.message, 'err'); files = []; } };
        const realFolder = () => (mediaFolder && mediaFolder !== '\u0000' ? mediaFolder : '');
        await load();
        const fmtB = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');
        const day = (t) => new Date(t * 1000).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
        const grid = h('div', { class: 'pb-mlib' });
        const head = h('div', { class: 'pb-tools' });
        const fileIn = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', multiple: true, hidden: true });
        // Fortschritt über alle Dateien: „Bild 2 von 5 · 40 % · 12,4 MB/s · 02:30 min verbleibend“
        const prog = h('div', { class: 'pb-mprog', hidden: true, role: 'status', 'aria-live': 'polite' });
        const uploadMany = async (list) => {
            let added = 0, dup = 0;
            const imgs = list.filter((f) => /^image\/(jpeg|png|webp|gif)$/.test(f.type) && f.size <= PB.maxUpload);
            const total = imgs.reduce((s, f) => s + f.size, 0) || 1;
            const meter = transferMeter();
            let doneBytes = 0;
            const bar = h('i'), txt = h('span'), stat = h('small');
            prog.replaceChildren(h('div', { class: 'pb-mprog-t' }, icon('upload'), txt, stat), h('div', { class: 'pb-mprog-bar' }, bar));
            prog.hidden = !imgs.length;
            const show = (n, sent) => {
                const all = Math.min(total, doneBytes + sent), m = meter(all, total);
                bar.style.width = (100 * all / total).toFixed(1) + '%';
                txt.textContent = (imgs.length > 1 ? 'Bild ' + n + ' von ' + imgs.length + ' · ' : 'Wird hochgeladen · ') + Math.floor(100 * all / total) + ' %';
                stat.textContent = (m.rate ? fmtRate(m.rate) + ' · ' : '') + fmtLeft(m.left);
            };
            let n = 0;
            const target = realFolder(), got = [];   // geöffneter Ordner: neue Bilder landen darin
            for (const f of list) {
                const isImg = imgs.includes(f);
                if (isImg) { n++; show(n, 0); }
                const r = await upload(f, grid, true, isImg ? (sent) => show(n, sent) : null);
                if (isImg) doneBytes += f.size;
                if (r) { if (r.duplicate) dup++; else added++; got.push(r); }
            }
            prog.hidden = true;
            if (added || dup) toast((added ? added + (added === 1 ? ' Bild hinzugefügt' : ' Bilder hinzugefügt') : '') + (added && dup ? ' · ' : '') + (dup ? dup + ' schon vorhanden' : '')
                + (target && got.length ? ' · Ordner „' + target + '“' : ''));
            await load();
            if (target && got.length) {
                // neue Bilder in den Ordner; schon vorhandene nur, wenn sie noch in keinem Ordner liegen
                const paths = got.filter((r) => !r.duplicate || !(files.find((x) => x.path === r.path) || {}).folder).map((r) => r.path);
                if (paths.length) { try { const r = await api('media_meta', { body: { paths, folder: target } }); files = r.files; folders = r.folders || folders; } catch (e) { toast(e.message, 'err'); } }
            }
            render();
        };
        fileIn.addEventListener('change', () => { uploadMany(Array.from(fileIn.files)); fileIn.value = ''; });
        const inFolder = (f) => !mediaFolder || (mediaFolder === '\u0000' ? !f.folder : f.folder === mediaFolder);
        const isUsed = (f) => f.used.length > 0 && !f.used.every((u) => u.startsWith('Papierkorb: '));   // nur im Papierkorb = unbenutzt
        const match = (f) => (mediaFilter === 'all' || (mediaFilter === 'used' ? isUsed(f) : mediaFilter === 'unused' ? !isUsed(f) : f.dupes.length))
            && inFolder(f) && (!mediaTag || f.tags.some((t) => t.toLowerCase() === mediaTag))
            && (!mediaQ || mediaQ.toLowerCase().split(/\s+/).every((w) => (f.name + ' ' + f.used.join(' ') + ' ' + f.folder + ' ' + f.tags.join(' ')).toLowerCase().includes(w)));
        const folderBar = h('div', { class: 'pb-mfolders' });
        const bulk = h('div', { class: 'pb-mbulk', hidden: true });
        const setFiles = (nf, nfo) => { files = nf; if (nfo) folders = nfo; render(); };
        const trashOnly = (f) => f.used.length > 0 && f.used.every((u) => u.startsWith('Papierkorb: '));   // nur noch in Gelöschtem
        // Bilder per Ziehen in einen Ordner: gezogen wird die Auswahl (wenn das Bild dazugehört), sonst nur dieses Bild
        const DRAG_T = 'application/x-sp-media';
        const moveTo = async (paths, folder) => {
            if (!paths.length) return;
            try {
                const r = await api('media_meta', { body: { paths, folder } });
                setFiles(r.files, r.folders);
                toast(paths.length + (paths.length === 1 ? ' Bild' : ' Bilder') + (folder ? ' in „' + folder + '“' : ' aus dem Ordner genommen'));
            } catch (e) { toast(e.message, 'err'); }
        };
        const dropTarget = (el, folder) => {
            el.addEventListener('dragover', (e) => { if (e.dataTransfer.types.includes(DRAG_T)) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; el.classList.add('is-drop'); } });
            el.addEventListener('dragleave', () => el.classList.remove('is-drop'));
            el.addEventListener('drop', (e) => {
                if (!e.dataTransfer.types.includes(DRAG_T)) return;
                e.preventDefault(); e.stopPropagation(); el.classList.remove('is-drop');
                let paths = []; try { paths = JSON.parse(e.dataTransfer.getData(DRAG_T)); } catch (err) { /* egal */ }
                moveTo(paths.filter((p) => (files.find((f) => f.path === p) || {}).folder !== folder), folder);
            });
            return el;
        };
        const newFolder = async () => {
            const name = await askText('Neuer Ordner', 'Name des Ordners', '', 'Anlegen');
            if (!name) return;
            try {
                const r = await api('media_meta', { body: { createFolder: name } });
                mediaFolder = r.folder;
                // ausgewählte Bilder gleich hineinlegen
                if (mediaSel.size) { const r2 = await api('media_meta', { body: { paths: [...mediaSel], folder: r.folder } }); setFiles(r2.files, r2.folders); toast('Ordner angelegt · ' + mediaSel.size + ' Bilder hineingelegt'); mediaSel.clear(); render(); }
                else { setFiles(r.files, r.folders); toast('Ordner „' + r.folder + '“ angelegt – Bilder hierher ziehen oder hochladen'); }
            } catch (e) { toast(e.message, 'err'); }
        };
        function renderFolders() {
            const fc = {};
            folders.forEach((n) => { fc[n] = 0; });
            files.forEach((f) => { if (f.folder) fc[f.folder] = (fc[f.folder] || 0) + 1; });
            const names = Object.keys(fc).sort((a, b) => a.localeCompare(b, 'de'));
            const none = files.filter((f) => !f.folder).length;
            const chip = (key, label, n, extra) => {
                const b = h('button', { type: 'button', class: 'chip' + (mediaFolder === key ? ' is-active' : ''), onclick: () => { mediaFolder = mediaFolder === key && key ? '' : key; render(); },
                    title: key === '' ? 'Alle Bilder zeigen' : 'Ordner öffnen · Bilder hierher ziehen = verschieben' },
                    key && key !== '\u0000' ? icon('folder') : null, label, h('small', null, String(n)), extra || null);
                return key === '' ? b : dropTarget(b, key === '\u0000' ? '' : key);
            };
            const tagCount = {};
            files.filter(inFolder).forEach((f) => f.tags.forEach((t) => { const k = t.toLowerCase(); tagCount[k] = tagCount[k] || [t, 0]; tagCount[k][1]++; }));
            const tagList = Object.entries(tagCount).sort((a, b) => b[1][1] - a[1][1]).slice(0, 30);
            folderBar.replaceChildren(
                h('div', { class: 'chips' }, chip('', 'Alle Ordner', files.length), names.length ? chip('\u0000', 'Ohne Ordner', none) : null, names.map((n) => chip(n, n, fc[n])),
                    h('button', { type: 'button', class: 'chip pb-mfolder-new', title: mediaSel.size ? 'Neuen Ordner anlegen und die ' + mediaSel.size + ' ausgewählten Bilder hineinlegen' : 'Neuen Ordner anlegen', onclick: newFolder }, icon('plus'), 'Neuer Ordner'),
                    mediaFolder && mediaFolder !== '\u0000' ? h('span', { class: 'pb-mfolder-act' },
                        iconBtn('pencil', 'Ordner umbenennen', async () => {
                            const to = await askText('Ordner umbenennen', 'Neuer Name', mediaFolder, 'Umbenennen');
                            if (!to || to === mediaFolder) return;
                            try { const r = await api('media_meta', { body: { renameFolder: { from: mediaFolder, to } } }); mediaFolder = to; setFiles(r.files, r.folders); toast('Ordner umbenannt'); } catch (e) { toast(e.message, 'err'); }
                        }),
                        iconBtn('close', 'Ordner auflösen (Bilder bleiben erhalten)', async () => {
                            if (!(await confirmBox('Ordner „' + mediaFolder + '“ auflösen? Die Bilder bleiben erhalten und sind danach „ohne Ordner“.', 'Auflösen'))) return;
                            try { const r = await api('media_meta', { body: { renameFolder: { from: mediaFolder, to: '' } } }); mediaFolder = ''; setFiles(r.files, r.folders); toast('Ordner aufgelöst'); } catch (e) { toast(e.message, 'err'); }
                        })) : null),
                tagList.length ? h('div', { class: 'chips pb-mtags' }, h('span', { class: 'hint' }, 'Schlagwörter:'), tagList.map(([k, [t, n]]) =>
                    h('button', { type: 'button', class: 'chip chip-tag' + (mediaTag === k ? ' is-active' : ''), onclick: () => { mediaTag = mediaTag === k ? '' : k; render(); } }, '#' + t, h('small', null, String(n))))) : null);
        }
        function renderBulk() {
            [...mediaSel].forEach((p) => { if (!files.some((f) => f.path === p)) mediaSel.delete(p); });
            bulk.hidden = !mediaSel.size;
            if (!mediaSel.size) return;
            const sel = files.filter((f) => mediaSel.has(f.path));
            // löschbar: unbenutzt oder nur noch im Papierkorb verwendet (verwendete Bilder bleiben – der Server prüft noch einmal)
            const delOk = sel.filter((f) => !f.used.length || trashOnly(f));
            bulk.replaceChildren(h('b', null, sel.length + ' ausgewählt'),
                btn('Ordner & Schlagwörter', 'folder', () => mediaMetaDialog(sel, files, setFiles, folders), 'btn-primary pb-sm'),
                canDel ? btn(delOk.length ? 'Löschen (' + delOk.length + ')' : 'Löschen', 'trash', async () => {
                    if (!delOk.length) { toast('Die ausgewählten Bilder werden alle noch verwendet – erst dort entfernen.', 'err'); return; }
                    const used = sel.length - delOk.length, inTrash = delOk.filter(trashOnly).length;
                    if (!(await confirmBox(delOk.length + (delOk.length === 1 ? ' Bild' : ' Bilder') + ' endgültig löschen (samt verkleinerten Fassungen)?'
                        + (inTrash ? ' ' + inTrash + ' davon ' + (inTrash === 1 ? 'steckt' : 'stecken') + ' nur noch in gelöschten Seiten/Einträgen (Papierkorb) – dort fehlen sie danach.' : '')
                        + (used ? ' ' + used + ' verwendete ' + (used === 1 ? 'Bild bleibt' : 'Bilder bleiben') + ' erhalten.' : '')
                        + ' Das lässt sich nicht rückgängig machen.', 'Endgültig löschen', true))) return;
                    try {
                        const r = await api('media_delete', { body: { paths: delOk.map((f) => f.path), trash: true } });
                        (r.deleted || []).forEach((p) => mediaSel.delete(p));
                        toast((r.deleted || []).length + ' gelöscht' + ((r.skipped || []).length ? ' · ' + r.skipped.length + ' übersprungen (noch verwendet)' : ''));
                    } catch (e) { toast(e.message, 'err'); }
                    await load(); render();
                }, 'btn-ghost pb-sm is-danger') : null,
                btn('Alle sichtbaren auswählen', 'check', () => { files.filter(match).forEach((f) => mediaSel.add(f.path)); render(); }, 'btn-ghost pb-sm'),
                btn('Auswahl aufheben', 'close', () => { mediaSel.clear(); render(); }, 'btn-ghost pb-sm'));
        }
        function render() {
            const cnt = { all: files.length, used: files.filter(isUsed).length, unused: files.filter((f) => !isUsed(f)).length, dupes: files.filter((f) => f.dupes.length).length };
            const total = files.reduce((s, f) => s + f.bytes + f.variantBytes, 0);
            head.replaceChildren(
                h('input', { class: 'input pb-psearch', type: 'search', placeholder: 'Bilder durchsuchen (Name, Ordner, Schlagwort, Seite …)', value: mediaQ, 'aria-label': 'Bilder durchsuchen', oninput: (e) => { mediaQ = e.target.value; render(); } }),
                h('div', { class: 'pb-filter', role: 'group', 'aria-label': 'Filter' }, [['all', 'Alle'], ['used', 'Verwendet'], ['unused', 'Unbenutzt'], ['dupes', 'Doppelt']]
                    .filter(([k]) => k !== 'dupes' || cnt.dupes).map(([k, l]) => h('button', { type: 'button', class: mediaFilter === k ? 'is-active' : '', onclick: () => { mediaFilter = k; render(); } }, l, h('span', { class: 'pb-fcount' }, String(cnt[k]))))),
                h('span', { class: 'hint', style: 'margin-left:auto' }, files.length + ' Bilder · ' + fmtB(total)));
            renderFolders();
            renderBulk();
            const shown = files.filter(match);
            if (!files.length) { grid.replaceChildren(h('div', { class: 'pb-empty' }, icon('image'), h('span', null, 'Noch keine Bilder – oben „Hochladen“ oder Bilder hierher ziehen.'))); return; }
            if (!shown.length) {
                const emptyFolder = realFolder() && !files.some((f) => f.folder === mediaFolder);
                grid.replaceChildren(h('p', { class: 'pb-cmd-empty' }, emptyFolder ? 'Der Ordner „' + mediaFolder + '“ ist noch leer – „Hochladen“ legt neue Bilder hier ab, vorhandene Bilder auf den Ordner oben ziehen.' : 'Keine Bilder für diese Auswahl.'));
                return;
            }
            grid.replaceChildren(...shown.map((f) => h('div', { class: 'pb-mcard' + (f.dupes.length ? ' is-dupe' : '') + (mediaSel.has(f.path) ? ' is-sel' : ''), draggable: 'true',
                title: 'Auf einen Ordner oben ziehen = verschieben',
                ondragstart: (e) => {
                    const paths = mediaSel.has(f.path) ? [...mediaSel] : [f.path];
                    e.dataTransfer.setData(DRAG_T, JSON.stringify(paths));
                    e.dataTransfer.effectAllowed = 'move';
                    folderBar.classList.add('is-dragging');
                },
                ondragend: () => folderBar.classList.remove('is-dragging') },
                h('label', { class: 'pb-msel', title: 'Auswählen (für Ordner/Schlagwörter)' }, h('input', { type: 'checkbox', checked: mediaSel.has(f.path), onchange: (e) => { if (e.target.checked) mediaSel.add(f.path); else mediaSel.delete(f.path); render(); } })),
                h('a', { class: 'pb-mthumb', href: f.url, target: '_blank', rel: 'noopener', title: 'Original öffnen' }, thumbImg(f.path)),
                h('div', { class: 'pb-mmeta' },
                    h('b', { class: 'mono', title: f.name }, f.name),
                    h('small', null, (f.w ? f.w + ' × ' + f.h + ' px · ' : '') + fmtB(f.bytes) + ' · ' + day(f.time)),
                    f.folder || f.tags.length ? h('small', { class: 'pb-mtagline' }, f.folder ? h('span', { class: 'pb-mfolder' }, icon('folder'), f.folder) : null, f.tags.map((t) => h('span', { class: 'pb-mtag' }, '#' + t))) : null,
                    h('small', { class: 'pb-mused' + (f.used.length && !trashOnly(f) ? '' : ' is-off') }, trashOnly(f) ? 'Nur noch im Papierkorb: ' + f.used.map((u) => u.replace(/^Papierkorb: /, '')).join(', ')
                        : f.used.length ? 'Verwendet: ' + f.used.join(', ') : f.recent ? 'Neu – noch nicht verwendet' : 'Nicht verwendet'),
                    f.dupes.length ? h('small', { class: 'pb-mdupe' }, 'Doppelt: gleich wie ' + f.dupes.join(', ')) : null),
                h('div', { class: 'pb-mact' },
                    iconBtn('folder', 'Ordner & Schlagwörter', () => mediaMetaDialog([f], files, setFiles, folders)),
                    iconBtn('link', 'Adresse kopieren', async () => { try { await navigator.clipboard.writeText(f.url); toast('Adresse kopiert'); } catch (e) { prompt('Adresse:', f.url); } }),
                    canDel && (!f.used.length || trashOnly(f)) ? iconBtn('trash', 'Bild löschen', async () => {
                        if (!(await confirmBox('„' + f.name + '“ endgültig löschen (samt verkleinerten Fassungen)?'
                            + (f.used.length ? ' Es steckt nur noch in gelöschten Seiten/Einträgen (Papierkorb) – dort fehlt es danach.' : '') + ' Das lässt sich nicht rückgängig machen.', 'Endgültig löschen', true))) return;
                        try { await api('media_delete', { body: { path: f.path, trash: true } }); toast('Bild gelöscht'); await load(); render(); } catch (e) { toast(e.message, 'err'); }
                    }, 'is-danger') : null))));
        }
        const body = h('section', { class: 'pb-card pb-card-flush' }, head, prog, folderBar, bulk, grid);
        dropZone(body, uploadMany);
        app.replaceChildren(topbar(), h('main', { class: 'pb-list pb-view' },
            viewHead('Website', 'Mediathek', [btn('Hochladen', 'upload', () => fileIn.click(), 'btn-primary pb-sm'), fileIn],
                'Alle hochgeladenen Bilder der Website – auch eigene Hintergrundbilder. Ein Bild, das schon da ist, wird beim Hochladen erkannt und nicht doppelt gespeichert.'),
            body));
        render();
    }

    async function showMessages(openId) {   // openId: diese Anfrage gleich aufklappen (aus der Suche)
        if (typeof openId !== 'number') openId = 0;
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'messages', dirty: false, page: null });
        history.replaceState(null, '', '?bereich=anfragen');
        frames = null;
        app.replaceChildren(topbar(), h('div', { class: 'pb-loading' }, 'Anfragen werden geladen …'));
        let msgs;
        try { msgs = (await api('messages')).messages; } catch (e) { toast(e.message, 'err'); msgs = []; }
        const open = new Set(), sel = new Set();   // aufgeklappt · ausgewählt (Mehrfachaktionen)
        let msgQ = '';
        if (openId) { open.add(openId); msgFilter = 'all'; }
        const list = h('div', { class: 'pb-plist' });
        // Mehrere auf einmal: erledigt / gelesen / löschen
        const bulk = async (st) => {
            const ids = [...sel];
            if (!ids.length) return;
            if (st === 'delete') {
                if (!(await confirmBox(ids.length + (ids.length === 1 ? ' Anfrage' : ' Anfragen') + ' löschen? Eine Sicherung bleibt in der Datenbank.', 'Löschen', true))) return;
                try { await api('message_delete', { body: { ids } }); msgs = msgs.filter((x) => !sel.has(x.id)); toast(ids.length + ' gelöscht'); } catch (e) { toast(e.message, 'err'); }
            } else {
                try { await api('message_status', { body: { ids, status: st } }); msgs.forEach((x) => { if (sel.has(x.id)) x.status = st; }); toast(ids.length + (st === 'done' ? ' als erledigt markiert' : ' als gelesen markiert')); } catch (e) { toast(e.message, 'err'); }
            }
            sel.clear();
            S.navCounts = Object.assign({}, S.navCounts || {}, { messages: msgs.filter((x) => x.status === 'new').length });
            render();
        };
        const setStatus = async (m, st) => {
            try { await api('message_status', { body: { id: m.id, status: st } }); m.status = st; } catch (e) { toast(e.message, 'err'); }
            S.navCounts = Object.assign({}, S.navCounts || {}, { messages: msgs.filter((x) => x.status === 'new').length });
            render();
        };
        const when = (s) => { const d = new Date(s.replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleDateString('de-DE') + ', ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }); };
        const filters = [['new', 'Neu'], ['open', 'Offen'], ['done', 'Erledigt'], ['all', 'Alle']];
        const match = (m) => msgFilter === 'all' || (msgFilter === 'open' ? m.status !== 'done' : m.status === msgFilter);
        const head = h('div', { class: 'pb-tools' });
        function render() {
            head.replaceChildren(h('div', { class: 'pb-filter', role: 'group', 'aria-label': 'Status' }, filters.map(([k, l]) =>
                h('button', { type: 'button', class: msgFilter === k ? 'is-active' : '', onclick: () => { msgFilter = k; render(); } },
                    l, h('span', { class: 'pb-fcount' }, String(msgs.filter((m) => k === 'all' || (k === 'open' ? m.status !== 'done' : m.status === k)).length))))),
                h('input', { class: 'input pb-msg-search', type: 'search', placeholder: 'Suchen: Name, E-Mail, Text …', value: msgQ, 'aria-label': 'Anfragen durchsuchen',
                    oninput: (e) => { msgQ = e.target.value; const pos = e.target.selectionStart; render(); const i = head.querySelector('.pb-msg-search'); if (i) { i.focus(); i.setSelectionRange(pos, pos); } } }),
                sel.size ? h('div', { class: 'pb-msg-bulk' }, h('b', null, sel.size + ' ausgewählt'),
                    can('messages.manage') ? btn('Erledigt', 'check', () => bulk('done'), 'btn-ghost pb-sm') : null,
                    can('messages.manage') ? btn('Gelesen', 'eye', () => bulk('read'), 'btn-ghost pb-sm') : null,
                    can('messages.delete') ? btn('Löschen', 'trash', () => bulk('delete'), 'btn-ghost pb-sm') : null,
                    btn('Auswahl aufheben', null, () => { sel.clear(); render(); }, 'btn-ghost pb-sm'))
                    : h('span', { class: 'hint', style: 'margin-left:auto' }, 'Neue Nachrichten kommen weiterhin auch per E-Mail.'));
            const q = msgQ.trim().toLowerCase();
            const shown = msgs.filter(match).filter((m) => !q || [m.name, m.email, m.phone, m.category, m.subject, m.message].join(' ').toLowerCase().includes(q));
            list.replaceChildren(...(shown.length ? shown.map((m) => {
                const isOpen = open.has(m.id);
                const subj = 'Re: ' + (m.subject || m.category || 'Deine Anfrage');
                return h('div', { class: 'pb-msg' + (isOpen ? ' is-open' : '') + (m.status === 'new' ? ' is-new' : '') + (sel.has(m.id) ? ' is-sel' : '') },
                    h('div', { class: 'pb-prow', tabindex: '0', onclick: (e) => {
                        if (e.target.closest('.pb-ibtn, a, .pb-msg-check')) return;
                        if (isOpen) open.delete(m.id); else { open.add(m.id); if (m.status === 'new' && can('messages.manage')) { setStatus(m, 'read'); return; } }
                        render();
                    } },
                        can('messages.manage') || can('messages.delete') ? h('label', { class: 'pb-msg-check', title: 'Auswählen' }, h('input', { type: 'checkbox', checked: sel.has(m.id), 'aria-label': 'Anfrage von ' + m.name + ' auswählen',
                            onchange: (e) => { if (e.target.checked) sel.add(m.id); else sel.delete(m.id); render(); } })) : h('span', { class: 'pb-row-ico' }, icon('mail')),
                        h('span', { class: 'pb-row-txt' }, h('b', null, m.name + (m.category ? ' · ' + m.category : '')),
                            h('small', null, m.email + ' · ' + when(m.created_at) + (m.mailed ? '' : ' · E-Mail nicht versendet'))),
                        h('span', { class: 'pb-pill is-' + (m.status === 'done' ? 'ok' : m.status === 'new' ? 'plan' : 'draft') }, m.status === 'done' ? 'Erledigt' : m.status === 'new' ? 'Neu' : 'Gelesen'),
                        h('span', { class: 'pb-prow-actions' },
                            !can('messages.manage') ? null : iconBtn(m.status === 'done' ? 'undo' : 'check', m.status === 'done' ? 'Wieder öffnen' : 'Als erledigt markieren', () => setStatus(m, m.status === 'done' ? 'read' : 'done')),
                            !can('messages.delete') ? null : iconBtn('trash', 'Löschen', async () => {
                                if (!(await confirmBox('Anfrage von „' + m.name + '“ löschen? Eine Sicherung bleibt in der Datenbank.', 'Löschen', true))) return;
                                try { await api('message_delete', { body: { id: m.id } }); msgs = msgs.filter((x) => x !== m); toast('Gelöscht'); render(); } catch (e) { toast(e.message, 'err'); }
                            }, 'is-danger'))),
                    isOpen ? h('div', { class: 'pb-msg-body' },
                        m.subject ? h('p', { class: 'hint' }, m.subject + (m.page ? ' · gesendet von ' + m.page : '')) : null,
                        h('div', { class: 'pb-msg-text' }, m.message),
                        h('div', { class: 'btn-row' },
                            h('a', { class: 'btn btn-primary pb-sm', href: 'mailto:' + encodeURIComponent(m.email) + '?subject=' + encodeURIComponent(subj) }, icon('mail'), h('span', null, 'Antworten')),
                            m.status !== 'done' && can('messages.manage') ? btn('Als erledigt markieren', 'check', () => setStatus(m, 'done'), 'btn-ghost pb-sm') : null,
                            m.status !== 'new' && can('messages.manage') ? btn('Als neu markieren', 'undo', () => setStatus(m, 'new'), 'btn-ghost pb-sm') : null)) : null);
            }) : [h('p', { class: 'pb-cmd-empty' }, msgs.length ? 'Keine Anfragen in dieser Ansicht.' : 'Noch keine Anfragen – Nachrichten aus dem Kontaktformular erscheinen hier.')]));
            const nav = app.querySelector('.pb-snav-link.is-active .pb-snav-count');
            const n = msgs.filter((x) => x.status === 'new').length;
            if (nav) nav.textContent = String(n);
        }
        app.replaceChildren(topbar(), h('main', { class: 'pb-list pb-view' },
            viewHead('Start', 'Anfragen', null, 'Nachrichten aus dem Kontaktformular der Website.'),
            h('section', { class: 'pb-card pb-card-flush' }, head, list)));
        render();
    }

    /* ================================================================== ÜBERSICHT (Startseite der Verwaltung) */
    async function showOverview() {
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'overview', dirty: false, page: null });
        history.replaceState(null, '', location.pathname);
        frames = null;
        app.replaceChildren(topbar(), h('div', { class: 'pb-loading' }, 'Übersicht wird geladen …'));
        let o;
        try { o = await api('overview'); } catch (e) { toast(e.message, 'err'); return; }
        const c = o.counts;
        S.navCounts = Object.assign({}, c, can('pages') ? { pages: o.pages.total } : {}, { messages: (o.hints || {}).newMessages || 0 });
        const hour = new Date().getHours();
        const hello = (hour < 11 ? 'Guten Morgen' : hour < 18 ? 'Hallo' : 'Guten Abend') + (PB.user ? ', ' + PB.user : '');
        // Schnellaktionen: die häufigsten Aufgaben mit einem Klick
        const qa = (ico, title, sub, onclick, href) => h(href ? 'a' : 'button', Object.assign({ class: 'pb-qa', type: href ? null : 'button', onclick }, href ? { href } : {}),
            h('span', { class: 'pb-qa-ico' }, icon(ico)), h('b', null, title), h('small', null, sub));
        const quick = [
            MY_COLS.includes('posts') && can('content.create', 'posts') ? qa('blog', 'Neuer Blogbeitrag', 'Bericht mit Bildern schreiben', async () => { await openCollection('posts'); newEntry(); }) : null,
            can('pages.create') ? qa('plus', 'Neue Seite', 'Aus Bausteinen im Pagebuilder', () => newPageDialog()) : null,
        ].filter(Boolean);
        const ago = (iso) => {
            const t = new Date(iso).getTime(); if (isNaN(t)) return '';
            const d = (Date.now() - t) / 1000;
            return d < 60 ? 'gerade eben' : d < 3600 ? 'vor ' + Math.max(1, Math.floor(d / 60)) + ' Min.' : d < 86400 ? 'vor ' + Math.floor(d / 3600) + ' Std.'
                : d < 172800 ? 'gestern' : d < 604800 ? 'vor ' + Math.floor(d / 86400) + ' Tagen' : 'am ' + new Date(t).toLocaleDateString('de-DE');
        };
        const pill = (live, status) => h('span', { class: 'pb-pill ' + (live ? 'is-ok' : status === 'published' ? 'is-plan' : 'is-draft') }, live ? 'Online' : status === 'published' ? 'Geplant' : 'Entwurf');
        // Arbeitsliste „Zu erledigen“: was gerade Aufmerksamkeit braucht – jede Zeile mit passender Aktion.
        // [Art (bad|warn|acc|ok), Symbol, Titel, Untertitel, Knopf, Aktion]; „ok“-Zeilen sind nur Info (zählen nicht als offen)
        const todo = [], hb = o.hints || {}, td = o.todo || {};
        const names = (list, max) => list.slice(0, max || 3).map((x) => x.title).join(', ') + (list.length > (max || 3) ? ' …' : '');
        const pageLink = (slug, einst) => () => { location.href = PB.pagebuilder + '?seite=' + encodeURIComponent(slug) + (einst ? '&einst=' + einst : ''); };
        if (hb.newMessages) todo.push(['acc', 'mail', hb.newMessages + (hb.newMessages === 1 ? ' neue Anfrage' : ' neue Anfragen'), 'Über das Kontaktformular', 'Ansehen', () => showMessages()]);
        // E-Mail-Versand (fehlgeschlagene Zustellungen)
        const cu = o.cust || {};
        if (cu.mailFailed) todo.push(['bad', 'mail', cu.mailFailed + (cu.mailFailed === 1 ? ' E-Mail konnte' : ' E-Mails konnten') + ' nicht zugestellt werden', 'Letzte 30 Tage – ansehen und erneut senden', 'E-Mail-Versand', () => openSettings('mail')]);
        if (o.seo.noindex && can('settings')) todo.push(['bad', 'shield', 'Website ist vor Suchmaschinen verborgen', '„Ganze Website verbergen“ ist eingeschaltet', 'SEO öffnen', () => openSettings('seo')]);
        if (hb.lastBackup === 0) todo.push(['bad', 'save', 'Es gibt noch kein Backup', 'Eine Sicherung schützt vor Datenverlust', 'Jetzt sichern', () => openSettings('backup')]);
        else if (hb.lastBackup) {
            const old = Date.now() / 1000 - hb.lastBackup > 14 * 86400;
            todo.push([old ? 'bad' : 'ok', 'save', 'Letztes Backup ' + ago(new Date(hb.lastBackup * 1000).toISOString()), old ? 'Älter als 14 Tage – Zeit für ein neues' : 'Alles gesichert', old ? 'Jetzt sichern' : 'Backups', () => openSettings('backup')]);
        }
        if ((td.expired || []).length) todo.push(['warn', 'clock', td.expired.length === 1 ? 'Seite „' + td.expired[0].title + '“ ist abgelaufen' : td.expired.length + ' Seiten sind abgelaufen',
            (td.expired.length > 1 ? names(td.expired) + ' · ' : '') + 'Ablaufdatum erreicht – für Besucher offline', 'Öffnen', pageLink(td.expired[0].slug, 'visibility')]);
        if ((td.drafts || []).length) todo.push(['warn', 'doc', td.drafts.length === 1 ? 'Seite „' + td.drafts[0].title + '“ ist ein Entwurf' : o.pages.drafts + ' Seiten sind Entwürfe',
            (td.drafts.length > 1 ? names(td.drafts) + ' · ' : '') + 'Auf der Website nicht sichtbar', td.drafts.length === 1 ? 'Öffnen' : 'Seiten', td.drafts.length === 1 ? pageLink(td.drafts[0].slug) : () => showList()]);
        if ((td.noDesc || []).length) todo.push(['warn', 'search', td.noDesc.length + (td.noDesc.length === 1 ? ' Seite' : ' Seiten') + ' ohne Google-Beschreibung', names(td.noDesc, 4),
            'Ergänzen', pageLink(td.noDesc[0].slug, 'seo')]);
        if (hb.plannedPosts) todo.push(['ok', 'calendar', hb.plannedPosts + (hb.plannedPosts === 1 ? ' Blogbeitrag ist' : ' Blogbeiträge sind') + ' geplant', 'Erscheinen automatisch am Veröffentlichungstag', 'Blog', () => openCollection('posts')]);
        const open = todo.filter((x) => x[0] !== 'ok').length;
        S.navCounts.todo = open || null;
        S.navCounts.backupWarn = hb.lastBackup === 0 || (hb.lastBackup && Date.now() / 1000 - hb.lastBackup > 14 * 86400);
        const stats = [can('pages') ? [o.pages.published, 'Seiten online', () => showList()] : null]
            .concat(MY_COLS.map((k) => [c[k] || 0, COLS[k].label, () => openCollection(k)])).filter(Boolean);
        app.replaceChildren(topbar(), h('main', { class: 'pb-list pb-view' },
            viewHead(hello, 'Übersicht', [h('a', { class: 'btn btn-ghost pb-sm', href: PB.site, target: '_blank', rel: 'noopener' }, icon('globe'), h('span', null, 'Website ansehen'))]),
            !can('pages') && !MY_COLS.length ? h('div', { class: 'notice' }, icon('shield'), h('div', null, h('h3', { class: 'h3' }, 'Eingeschränkter Zugang'),
                h('p', null, 'Dein Zugang darf ' + (can('settings') || can('messages') ? 'nur ' + [can('settings') ? 'die Einstellungen' : '', can('messages') ? 'die Anfragen' : ''].filter(Boolean).join(', ').replace(/, ([^,]*)$/, ' und $1') + ' nutzen.' : 'nur das eigene Konto ändern.') + ' Weitere Rechte vergibt ein Administrator.'))) : null,
            // Arbeitsliste zuerst: was zu tun ist, mit direkter Aktion je Zeile
            h('section', { class: 'pb-card pb-todo-card' },
                h('div', { class: 'pb-card-head' }, h('h2', null, 'Zu erledigen'), open ? h('span', { class: 'pb-chip is-acc' }, open + ' offen') : h('span', { class: 'pb-chip is-ok' }, 'Alles erledigt')),
                todo.length ? h('div', { class: 'pb-todo' }, todo.map(([kind, ico, title, sub, label, fn]) => h('div', { class: 'pb-todo-row is-' + kind },
                    h('span', { class: 'pb-todo-ico' }, icon(kind === 'ok' ? 'check' : ico)),
                    h('span', { class: 'pb-todo-txt' }, h('b', null, title), sub ? h('small', null, sub) : null),
                    label ? btn(label, null, fn, kind === 'ok' ? 'btn-ghost pb-sm' : kind === 'acc' || kind === 'bad' ? 'btn-primary pb-sm' : 'pb-sm') : null)))
                : h('p', { class: 'muted' }, 'Nichts zu tun – alles im grünen Bereich.')),
            quick.length ? h('div', { class: 'pb-quick' }, quick) : null,
            h('div', { class: 'pb-ov' },
                can('pages') ? h('section', { class: 'pb-card' },
                    h('div', { class: 'pb-card-head' }, h('h2', null, 'Zuletzt bearbeitet'), h('button', { type: 'button', class: 'pb-link', onclick: () => showList() }, 'Alle Seiten')),
                    o.recent.length ? h('div', { class: 'pb-rows' }, o.recent.map((p) =>
                        h('button', { type: 'button', class: 'pb-row', onclick: () => openPage(p.slug) },
                            h('span', { class: 'pb-row-ico' }, icon(p.slug.startsWith('blog/') ? 'blog' : 'doc')),
                            h('span', { class: 'pb-row-txt' }, h('b', null, p.title), h('small', null, '/' + pageRoute(p.slug) + ' · ' + ago(p.updated))),
                            pill(p.live, p.status))))
                    : h('p', { class: 'muted' }, 'Noch keine Seiten – lege im Pagebuilder deine erste an.')) : null,
                h('div', { class: 'pb-ov-side' },
                    stats.length ? h('section', { class: 'pb-card' },
                        h('div', { class: 'pb-card-head' }, h('h2', null, 'Auf einen Blick')),
                        h('div', { class: 'pb-stats' }, stats.map(([v, l, fn]) => h('button', { type: 'button', class: 'pb-stat', onclick: fn }, h('b', null, String(v)), h('small', null, l))))) : null,
                    null))));
        // Zähler in der Seitenleiste (offene Aufgaben, Backup-Warnung) erst jetzt bekannt
        refreshNav();
    }

    /* ================================================================== EINSTELLUNGEN
       SEO, Seiten-SEO, Design (Akzentfarbe), robots.txt, Sitemap, Konto */
    const SCHEMA = PB.settingsSchema;
    let setSide, setMain, setEls = {};

    async function openSettings(group) {
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'settings', dirty: false, page: null, openItems: new Set() });
        if (!setAllowed(group || 'general')) group = firstSetGroup();   // ohne Recht: erste erlaubte Gruppe bzw. eigenes Konto
        S.set = { group: group || 'general', data: null, robots: '', sitemap: [] };
        history.replaceState(null, '', '?einstellungen=' + S.set.group);
        DSEC = ''; DSEC_DIR = '';   // Design beginnt mit der Übersicht
        setSide = h('aside', { class: 'pb-side panel pb-col-side' });
        setMain = h('section', { class: 'pb-stage panel pb-col-main' }, h('div', { class: 'pb-loading' }, 'Lade Einstellungen …'));
        frames = null;
        // Design ist ein eigener Bereich (Seitenleiste „Design“) – ohne die Liste der Einstellungen links
        app.replaceChildren(topbar(), h('div', { class: 'pb-main pb-col' + (S.set.group === 'design' ? ' is-design' : '') }, setSide, setMain));
        renderSetSide();
        if (!can('settings')) { S.set.data = {}; renderSettingsForm(); return; }   // nur Konto/Backup – Einstellungen nicht laden
        try {
            const r = await api('settings');
            Object.assign(S.set, { data: r.settings, robots: r.robots, sitemap: r.sitemap, googleFile: r.googleFile || '' });
        } catch (e) { toast(e.message, 'err'); return; }
        renderSettingsForm();
    }

    /* Welche Einstellungs-Gruppe darf dieser Zugang öffnen? Konto: jeder · Backup: nur Administratoren · Rest: Recht „Einstellungen“ */
    const ADMIN_GROUPS = ['backup', 'mail', 'audit', 'live', 'privacy', 'security', 'api', 'webhooks'];   // wie SETTINGS_ADMIN_GROUPS in inc/settings.php
    function setAllowed(k) {
        if (k === 'konto') return true;
        if (ADMIN_GROUPS.includes(k)) return can('admin');
        return ((PB.permAreas.settings || {}).sub || {})[k] ? can('settings.' + k) : can('settings');   // Einzelrecht je Gruppe
    }
    function firstSetGroup() { return Object.keys(SCHEMA).find((k) => !ADMIN_GROUPS.includes(k) && setAllowed(k)) || 'konto'; }
    // Einstellungen nach Aufgabe geordnet (Design hat einen eigenen Bereich in der Seitenleiste); unbekannte Gruppen landen unter „Weitere“
    const SET_TASKS = [
        ['Website', ['general', 'audio']],
        ['SEO & Teilen', ['seo', 'robots', 'sitemap']],
        ['Bilder', ['media']],
        ['Kontakt & E-Mail', ['contact', 'mail']],
        ['Datenschutz & Sicherheit', ['privacy', 'security']],
        ['Schnittstellen', ['api', 'webhooks']],
        // Backup, Protokoll und Konto stehen eigens in der Seitenleiste (System) – hier nicht doppelt
    ];
    let setQuery = '';
    // Suche über alle Einstellungen: Felder (Beschriftung) der erlaubten Gruppen → Treffer springt zum Feld
    function setSearchHits(q) {
        const n = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const words = n(q).split(/\s+/).filter(Boolean);
        if (!words.length) return [];
        const out = [];
        Object.entries(SCHEMA).forEach(([k, g]) => {
            if (k === 'design' || !setAllowed(k)) return;
            if (words.every((w) => n(g.label + ' ' + (g.desc || '')).includes(w))) out.push({ k, key: '', label: g.label, where: 'Bereich', ico: g.icon || 'settings' });
            g.fields.forEach((f) => {
                if (f.type === 'heading' || !f.label) return;
                if (words.every((w) => n(f.label).includes(w))) out.push({ k, key: f.key, label: String(f.label).split(' – ')[0].split(' (')[0], where: g.label, ico: g.icon || 'settings' });
            });
        });
        if (words.every((w) => n('Konto Benutzer Benutzername Passwort Sicherheitsschlüssel Zugänge Rechte').includes(w))) out.push({ k: 'konto', key: '', label: KONTO_LABEL(), where: 'Bereich', ico: 'user' });
        if (words.every((w) => n('Darstellung der Verwaltung Tab-Animation Animation beim Öffnen eines Bereichs Tabs Zielerfassung Bauplan Glitch Pixel').includes(w))) out.push({ k: 'konto', key: '', label: 'Tab-Animation (Darstellung der Verwaltung)', where: KONTO_LABEL(), ico: 'user' });
        return out.slice(0, 40);
    }
    async function goSetting(k, key) {
        if (S.set.group !== k) {
            if (k === 'konto' && S.dirty && !(await confirmBox('Ungespeicherte Einstellungen verwerfen?', 'Verwerfen', true))) return;
            if (k === 'konto') S.dirty = false;
            S.set.group = k; history.replaceState(null, '', '?einstellungen=' + k);
        }
        setQuery = '';
        // Ziel steckt unter „Erweitert“ (eigenes 'adv' oder unter einer 'adv'-Überschrift) → dort aufklappen
        if (key && SCHEMA[k]) { let inAdv = false; for (const f of SCHEMA[k].fields) { if (f.type === 'heading') inAdv = !!f.adv; if (f.key === key) { if (f.adv || inAdv) SET_ADV.add(k); break; } } }
        renderSetSide(); renderSettingsForm();
        if (key) setTimeout(() => {
            const el = setMain.querySelector('[data-fkey="' + key + '"]');
            if (!el) { toast('Diese Einstellung ist gerade ausgeblendet (hängt von einer anderen ab).'); return; }
            el.scrollIntoView({ block: 'center', behavior: 'smooth' });
            el.classList.remove('pb-flash'); void el.offsetWidth; el.classList.add('pb-flash');
        }, 60);
    }
    function renderSetSide() {
        // Bildlauf der Liste merken – beim Neuaufbau (Klick auf einen Bereich) bleibt die Liste auf derselben Höhe
        const oldBody = setSide && setSide.querySelector('.pb-side-body'), keepTop = oldBody ? oldBody.scrollTop : 0;
        const meta = Object.fromEntries(Object.entries(SCHEMA).map(([k, g]) => [k, [g.label, g.icon, g.desc]]));
        meta.konto = [KONTO_LABEL(), 'user', PERM.admin ? 'Benutzername, Passwort, Zugänge und Rechte.' : 'Benutzername, Passwort, Sicherheitsschlüssel.'];
        const known = new Set(SET_TASKS.flatMap((t) => t[1]).concat(['design', 'backup', 'audit', 'live', 'konto']));   // eigene Einträge in der Seitenleiste
        const tasks = SET_TASKS.concat([['Weitere', Object.keys(SCHEMA).filter((k) => !known.has(k))]])
            .map(([t, ks]) => [t, ks.filter((k) => meta[k] && setAllowed(k))]).filter(([, ks]) => ks.length);
        const input = h('input', { class: 'input', type: 'search', placeholder: 'Einstellung suchen …', value: setQuery, 'aria-label': 'Einstellungen durchsuchen',
            oninput: (e) => { setQuery = e.target.value; drawList(); },
            onkeydown: (e) => { if (e.key === 'Enter') { const hit = setSearchHits(setQuery)[0]; if (hit) goSetting(hit.k, hit.key); } else if (e.key === 'Escape') { setQuery = ''; e.target.value = ''; drawList(); } } });
        const list = h('div', { class: 'pb-set-list' });
        const entry = (k) => h('div', { class: 'pb-entry' + (S.set.group === k ? ' is-active' : ''), onclick: () => { if (S.set.group !== k) goSetting(k); } },
            h('span', { class: 'pb-entry-ico' }, icon(meta[k][1] || 'settings')), h('span', { class: 'pb-block-title' }, h('b', null, meta[k][0]), h('small', null, meta[k][2])));
        function drawList() {
            if (setQuery.trim()) {
                const hits = setSearchHits(setQuery);
                list.replaceChildren(h('div', { class: 'pb-set-task' }, hits.length + (hits.length === 1 ? ' Treffer' : ' Treffer')),
                    hits.length ? h('div', { class: 'pb-entries' }, hits.map((x) => h('div', { class: 'pb-entry', onclick: () => goSetting(x.k, x.key) },
                        h('span', { class: 'pb-entry-ico' }, icon(x.ico)), h('span', { class: 'pb-block-title' }, h('b', null, x.label), h('small', null, x.where)))))
                        : h('p', { class: 'hint' }, 'Nichts gefunden. Design-Einstellungen findest du unter „Design“ in der Seitenleiste.'));
            } else {
                list.replaceChildren(...tasks.map(([t, ks]) => [h('div', { class: 'pb-set-task' }, t), h('div', { class: 'pb-entries' }, ks.map(entry))]).flat());
            }
        }
        drawList();
        const sideBody = h('div', { class: 'pb-side-body' },
            h('div', { class: 'pb-col-head' }, h('div', null, h('h2', { class: 'h3' }, 'Einstellungen'), h('p', { class: 'hint' }, 'Nach Aufgaben geordnet – oder suchen.'))),
            h('label', { class: 'pb-set-search' }, icon('search'), input), list);
        setSide.replaceChildren(sideBody);
        if (keepTop) sideBody.scrollTop = keepTop;
        if (setQuery) setTimeout(() => { input.focus(); input.setSelectionRange(input.value.length, input.value.length); }, 0);
    }

    function setDirtyUI() { if (setEls.dirty) setEls.dirty.hidden = !S.dirty; if (setEls.save) setEls.save.classList.toggle('is-dirty', S.dirty); }

    // Einstellungen in Stufen: aufgeklappte „Erweitert“-Bereiche (je Gruppe) und Filter „Nur Geändertes“ – für die Sitzung
    const SET_ADV = new Set();
    let SET_ONLY_CHG = false;
    function renderSettingsForm() {
        if (!setMain || !S.set.data) return;
        const k = S.set.group;
        setEls = {};
        if (k === 'konto') { setMain.replaceChildren(accountForm()); return; }
        const g = SCHEMA[k];
        const scroll = setMain.querySelector('.pb-side-body') ? setMain.querySelector('.pb-side-body').scrollTop : 0;
        const body = h('div', { class: 'pb-side-body pb-form pb-col-form' });
        if (k === 'seo' || k === 'general') body.append(serpPreview());
        const dependsOn = new Set(g.fields.filter((f) => f.showIf).map((f) => f.showIf[0]));
        if (k === 'design') body.append(...designForm());
        else {
            // Stufen: wichtige Felder zuerst, seltene ('adv' in inc/settings.php; Felder unter einer „adv“-Überschrift erben es)
            // hinter „Erweitert“. Geändert-Markierung: Punkt + „Zurücksetzen“ an jedem Feld, das vom Standard abweicht;
            // „Nur Geändertes“ blendet den Rest aus (dann ist auch „Erweitert“ offen).
            let inAdv = false;
            const main = [], adv = [];
            const isChg = (f) => JSON.stringify(S.set.data[f.key] ?? null) !== JSON.stringify(f.default ?? null);
            let nChg = 0;
            g.fields.forEach((f) => {
                if (f.type === 'heading') inAdv = !!f.adv;
                if (!showIfOk(f, S.set.data)) return;   // nur zeigen, wenn passend (z. B. Bild nur bei „Eigene Form“)
                const el = field(dependsOn.has(f.key) ? Object.assign({ rerender: true }, f) : f, S.set.data, null, 'set:' + f.key);
                if (!el || !el.setAttribute) return;
                el.setAttribute('data-fkey', f.key);   // Ziel für die Einstellungs-Suche
                const fieldLike = !['heading', 'note'].includes(f.type) && !f.disabled && 'default' in f;
                if (fieldLike && isChg(f)) {
                    nChg++;
                    el.classList.add('pb-chg');
                    el.append(h('button', { type: 'button', class: 'pb-chg-reset', title: 'Auf Standard zurücksetzen', onclick: () => { S.set.data[f.key] = clone(f.default); changed(true); } }, icon('undo'), h('span', null, 'Standard')));
                } else if (fieldLike) el.classList.add('pb-unchg');
                else el.classList.add('pb-unchg', 'is-deco');
                ((f.adv || inAdv) ? adv : main).push(el);
            });
            body.append(...main);
            if (adv.length) {
                const open = SET_ADV.has(k) || SET_ONLY_CHG;
                const n = adv.filter((x) => !x.classList.contains('is-deco')).length;
                const advBody = h('div', { class: 'pb-set-adv', hidden: !open }, adv);
                body.append(h('button', { type: 'button', class: 'pb-set-advbtn', 'aria-expanded': open ? 'true' : 'false', onclick: (e) => {
                    const now = advBody.hidden; advBody.hidden = !now; e.currentTarget.setAttribute('aria-expanded', now ? 'true' : 'false');
                    if (now) SET_ADV.add(k); else SET_ADV.delete(k);
                    e.currentTarget.querySelector('span').textContent = now ? 'Weniger anzeigen' : 'Erweitert (' + n + ')';
                } }, icon('down'), h('span', null, open ? 'Weniger anzeigen' : 'Erweitert (' + n + ')')), advBody);
            }
            body.classList.toggle('pb-only-chg', SET_ONLY_CHG);
            setEls.chg = nChg;
            if (SET_ONLY_CHG && !nChg) body.append(h('p', { class: 'hint pb-chg-none' }, 'Hier ist alles auf Standard.'));
        }
        if (k === 'backup') body.prepend(backupPanel());
        if (k === 'media') body.append(mediaPanel());
        if (k === 'mail') body.append(mailPanel());
        if (k === 'audit') body.append(auditPanel());
        if (k === 'live') body.append(livePanel());
        if (k === 'api') body.append(apiPanel());
        if (k === 'webhooks') body.append(webhookPanel());
        if (k === 'robots') body.append(codePreview('So sieht die robots.txt aktuell aus (nach dem Speichern)', S.set.robots, 'robots.txt'));
        if (k === 'sitemap') body.append(h('div', { class: 'field' },
            h('span', { class: 'label' }, 'Enthaltene Adressen (' + S.set.sitemap.length + ')'),
            h('div', { class: 'pb-env mono pb-sitemap' }, S.set.sitemap.length ? S.set.sitemap.map((e) => h('div', null, e.loc, e.lastmod ? h('i', { class: 'pb-muted' }, '  ' + e.lastmod) : null, e.images.length ? h('i', { class: 'pb-muted' }, '  · ' + e.images.length + ' Bilder') : null)) : 'Keine – die Website ist vor Suchmaschinen verborgen.'),
            h('a', { class: 'btn btn-ghost pb-sm', href: PB.site + 'sitemap.xml', target: '_blank', rel: 'noopener', style: 'align-self:flex-start' }, icon('link'), h('span', null, 'sitemap.xml öffnen'))), googleVerifyPanel());
        setMain.replaceChildren(
            h('div', { class: 'pb-stage-bar pb-col-bar' },
                h('div', { class: 'pb-top-title' }, h('b', null, g.label), h('span', null, g.desc)),
                setEls.dirty = h('span', { class: 'pb-dirty', title: 'Ungespeicherte Änderungen', hidden: !S.dirty }),
                // Filter „Nur Geändertes“ (Zahl = Felder, die vom Standard abweichen)
                k !== 'design' && g.fields.length ? h('label', { class: 'pb-chg-filter', title: 'Nur Einstellungen zeigen, die vom Standard abweichen' },
                    h('input', { type: 'checkbox', checked: SET_ONLY_CHG, onchange: (e) => { SET_ONLY_CHG = e.target.checked; renderSettingsForm(); } }),
                    h('span', null, 'Nur Geändertes'), h('i', { class: 'pb-chg-n' }, String(setEls.chg || 0))) : null,
                h('a', { class: 'pb-ibtn', href: PB.site, target: '_blank', rel: 'noopener', title: 'Website ansehen' }, icon('eye')),
                g.fields.length ? setEls.save = btn('Speichern', 'save', saveSettings, 'btn-primary pb-sm', 'Speichern (Strg+S)') : null),
            k === 'design' ? h('div', { class: 'pb-set-split' }, body, bgPreviewPane()) : body);
        body.scrollTop = scroll;
        setDirtyUI();
    }

    /* Gestaltung → Design: statt einer langen Feldliste Bereiche (Website-Look · Hintergrund · Sonderseiten) mit Karten,
       Kacheln und Schalterzeilen mit kurzer Erklärung. */
    let DESIGN_TAB = 'look';   // ergibt sich aus dem gewählten Bereich (DSEC) – steuert die Vorschau rechts
    // Geöffnete Karten nur für die laufende Sitzung merken (Neuaufbau nach Änderungen) – beim Öffnen der Verwaltung sind alle zu
    const DFOLD = new Set();
    try { localStorage.removeItem('pb-dfold'); } catch (e) { /* egal */ }   // früher gespeicherte offene Karten verwerfen
    // Intro des Motivs: nur noch „Zusammenfliegen“ oder „Kein Intro“ – ältere Werte gelten als Zusammenfliegen
    const INTROS = { fly: 'Zusammenfliegen', none: 'Kein Intro' };
    const introOf = (v) => (v === 'none' ? 'none' : 'fly');
    function designForm() {
        const d = S.set.data;
        const FD = Object.fromEntries(SCHEMA.design.fields.map((f) => [f.key, f]));
        const def = (k) => (FD[k] || {}).default;
        // Kurzfassung der aktuellen Werte für die zugeklappten Karten
        const SUM = {
            'Akzentfarbe': (d.accent || '#2f6bff').toUpperCase(),
            'Hintergrund-Muster': patName(d.bgPattern || 'rings'),
            'Effekte für Inhalte': [d.readBoost !== false ? 'Lesbarkeit' : '', (d.headFx || 'words') !== 'none' ? FX_HEAD[d.headFx || 'words'] : '', d.imgTilt !== false ? '3D-Bilder' : ''].filter(Boolean).join(' · ') || 'Alle aus',
            'Motiv': PB.bg.models[d.bgModel || 'camera'] || d.bgModel,
            'Größe der Animation': (PB.bg.sizes || {})[d.bgSize || 'normal'] || '100 %',
            'Größe des Bildes': (PB.bg.sizes || {})[d.bgImgSize || 'normal'] || '100 %',
            'Farbe der Animation': (d.bgColor || 'accent') === 'custom' ? (d.bgColorHex || '#2f6bff').toUpperCase() : 'Akzentfarbe',
            'Verhalten': d.bgAuto === false ? 'Alle Punkte' : 'Leistung automatisch',
            'Intro beim ersten Aufruf': INTROS[introOf(d.bgIntro)],
        };
        const set = (k, v, re) => { d[k] = v; changed(re !== false); };
        // Karten einklappbar (Standard: zu). Rechts im Kopf steht der aktuelle Wert (SUM), damit man ihn auch zugeklappt sieht.
        // Auf- und Zuklappen ohne Neuaufbau – sonst würde die Vorschau rechts jedes Mal neu laden. Geöffnete bleiben nur bis zum Neuladen offen.
        const card = (title, sub, ...kids) => {
            if (!title) return h('section', { class: 'pb-dcard' }, kids);
            // Detailansicht eines Bereichs: Karte immer offen (kein Auf-/Zuklappen), Titel als Kopf
            if (DSEC) return h('section', { class: 'pb-dcard pb-dcard-static', 'data-title': title },
                h('div', { class: 'pb-dcard-head' }, h('h3', { class: 'kicker' }, title), sub ? h('span', { class: 'hint' }, sub) : null), kids);
            const open = DFOLD.has(title);
            const body = h('div', { class: 'pb-dfold-body', hidden: !open }, kids);
            const sum = SUM[title];
            const sec = h('section', { class: 'pb-dcard pb-dfold' + (open ? ' is-open' : '') });
            const head = h('button', { type: 'button', class: 'pb-dfold-head', 'aria-expanded': open ? 'true' : 'false', onclick: () => {
                const now = !sec.classList.contains('is-open');
                sec.classList.toggle('is-open', now); body.hidden = !now; head.setAttribute('aria-expanded', now ? 'true' : 'false');
                if (now) DFOLD.add(title); else DFOLD.delete(title);
                if (title === 'Hintergrund-Muster') bgPreviewBare();   // Vorschau: Muster ohne Text-Kacheln zeigen
            } },
                h('span', { class: 'pb-dfold-titles' }, h('h3', { class: 'kicker' }, title), sub ? h('span', { class: 'hint' }, sub) : null),
                sum ? h('span', { class: 'pb-dfold-sum' }, sum) : null,
                icon('down', 'pb-dfold-ico'));
            sec.append(head, body);
            return sec;
        };
        // Schalterzeile: Titel + kurze Erklärung links, Schalter rechts
        const sw = (k, label, hint) => h('label', { class: 'pb-switch pb-opt' },
            h('input', { type: 'checkbox', checked: !!d[k], onchange: (e) => { d[k] = e.target.checked; changed(false); } }), h('span', { class: 'pb-switch-ui' }),
            h('span', { class: 'pb-opt-txt' }, h('b', null, label), hint ? h('small', null, hint) : null));
        // Segment-Schalter für wenige Werte
        const seg = (k, opts) => h('div', { class: 'pb-seg pb-seg-wide pb-dseg' }, Object.entries(opts).map(([v, l]) =>
            h('button', { type: 'button', class: String(d[k] ?? def(k)) === v ? 'is-active' : '', onclick: () => set(k, v) }, l)));
        const row = (label, ctrl, hint) => h('div', { class: 'pb-drow' }, h('div', { class: 'pb-drow-l' }, h('b', null, label), hint ? h('small', null, hint) : null), ctrl);
        // Kacheln: nur Symbol + Name – die Erklärung erscheint beim Darüberfahren (übersichtlicher)
        const tip2 = (name, desc) => (desc ? name + ' – ' + desc : null);
        // Textfeld bzw. Feldzeile – fehlt das Feld im Schema (Server), entfällt die Zeile
        const inp = (k, max, ph) => FD[k] ? h('input', { class: 'input', type: 'text', maxlength: String(max), value: d[k] ?? def(k) ?? '', placeholder: ph || '', oninput: (e) => { d[k] = e.target.value; changed(false); } }) : null;
        const fld = (label, ctrl, hint) => ctrl ? h('div', { class: 'pb-dsub' }, h('div', { class: 'pb-drow-l' }, h('b', null, label), hint ? h('small', null, hint) : null), ctrl) : null;

        const model = d.bgModel || 'camera';
        // Bereich gewählt → passender Reiter (Vorschau: Muster-Website bei Look/Effekte, nur Animation bei Motiv/Intro); Übersicht → Muster-Website
        if (DSEC && !DSECS[DSEC]) DSEC = '';
        DESIGN_TAB = DSEC ? DSECS[DSEC][2] : 'look';
        // ---- Dialog am Zahnrad (gilt für alle Seiten): nur die Tastatur hat eigene Einstellungen
        const kbBody = () => [
            row('Text der Tastatur', h('input', { class: 'input', type: 'text', maxlength: '40', value: d.kbText || SITE_NAME, oninput: (e) => { d.kbText = e.target.value; changed(false); } }),
                'Wird nacheinander getippt (Buchstaben, Zahlen, Leerzeichen) – ein Klick auf die Tastatur tippt ihn erneut.'),
        ];
        const gearOf = (k) => k === 'keyboard' ? () => dockDialog((PB.bg.models[k] || 'Tastatur') + ' einstellen', kbBody) : null;

        // ---- Website-Look: Fußbereich, Nach-oben-Knopf, 404-Seite, Wartungsmodus
        const lookCards = () => [
            // Inhalt der Fußleiste: Logo, Name, Untertitel, Instagram, Copyright (Ausgabe: site_footer_html in inc/layout.php)
            card('Fußbereich', 'Unterer Abschluss jeder Seite',
                FD.footerLogo ? field(Object.assign({}, FD.footerLogo, { label: 'Logo (leer = Logo der Website)' }), d, null, 'set:footerLogo') : null,
                fld('Name neben dem Logo', inp('footerName', 40, SITE_NAME)),
                fld('Zeile darunter', inp('footerSub', 60, (PB.siteFx && PB.siteFx.tagline) || 'Untertitel der Website'), 'Leer = Untertitel aus Einstellungen → Allgemein.'),
                fld('Text in der Fußleiste (optional)', inp('footerText', 80, '')),
                fld('Copyright (nach der Jahreszahl)', inp('footerCopy', 80, '© ' + SITE_NAME)),
                FD.footerInsta ? h('label', { class: 'pb-switch pb-opt' },
                    h('input', { type: 'checkbox', checked: d.footerInsta !== false, onchange: (e) => { d.footerInsta = e.target.checked; changed(false); } }), h('span', { class: 'pb-switch-ui' }),
                    h('span', { class: 'pb-opt-txt' }, h('b', null, 'Instagram-Knopf'), h('small', null, 'Rechts in der Fußleiste.'))) : null),
            card('Nach-oben-Knopf', 'Unten rechts, mit Fortschrittsring',
                sw('toTopAll', '„Nach oben“-Knopf auf allen Seiten', 'Erscheint nach etwas Scrollen; der Ring zeigt, wie weit die Seite gelesen ist. Ohne diesen Schalter nur auf Seiten, die ihn im Pagebuilder einschalten.')),
            card('404-Seite', 'Wenn eine Adresse nicht existiert',
                fld('Überschrift', inp('err404Title', 120, 'Diesen Moment gibt es nicht'), 'Leer = Standard.'),
                fld('Text', inp('err404Text', 300, 'Die Seite wurde verschoben oder existiert nicht mehr.'), 'Leer = Standard.'),
                h('div', { class: 'pb-drow' }, h('div', { class: 'pb-drow-l' }, h('small', null, 'Nach dem Speichern ansehen.')),
                    h('a', { class: 'btn btn-ghost pb-sm', href: PB.site + 'diese-seite-gibt-es-nicht', target: '_blank', rel: 'noopener' }, icon('eye'), h('span', null, '404-Seite öffnen')))),
            card('Wartungsmodus', 'Besucher sehen nur die Wartungsseite – du siehst die Website weiter',
                h('label', { class: 'pb-switch pb-opt' },
                    h('input', { type: 'checkbox', checked: !!d.maint, onchange: async (e) => {
                        if (e.target.checked && !(await confirmBox('Wartungsmodus einschalten? Nach dem Speichern sehen Besucher nur noch die Wartungsseite (Status 503 – Suchmaschinen warten ab).', 'Einschalten'))) { e.target.checked = false; return; }
                        d.maint = e.target.checked; changed(true);
                    } }), h('span', { class: 'pb-switch-ui' }),
                    h('span', { class: 'pb-opt-txt' }, h('b', null, 'Wartungsmodus'), h('small', null, d.maint ? 'An – wirkt nach dem Speichern. Angemeldete Bearbeiter sehen die Website mit einem gelben Hinweis unten.' : 'Aus – die Website ist normal erreichbar.'))),
                fld('Überschrift', inp('maintTitle', 80, 'Wartung')),
                fld('Text', inp('maintText', 300, 'Wir arbeiten gerade an der Website. Gleich sind wir wieder für dich da.')),
                fld('Voraussichtlich zurück', inp('maintUntil', 80, 'z. B. heute um 14:00 Uhr'), 'Leer = ohne Zeitangabe.'),
                FD.maintBand ? sw('maintBand', 'Warnstreifen und Fortschrittsbalken', 'Gelb-schwarzer Streifen oben, laufender Balken unter dem Text.') : null,
                h('p', { class: 'hint pb-hint-sm' }, 'Prüfen: Website in einem privaten Fenster öffnen (dort bist du nicht angemeldet).')),
        ];

        let content;
        if (DESIGN_TAB === 'motif') {
            const group = (Object.entries(PB.bg.groups).find(([l, ks]) => l && ks.includes(model)) || [''])[0];
            const gear = gearOf(model);
            // Motiv wählen: gemeinsamer Dialog; „Übernehmen & einstellen“ öffnet den Dialog am Zahnrad (Tastatur)
            const open = () => motifDialog({
                value: model, image: d.bgImage,
                onImagesChanged: () => renderSettingsForm(),
                settingsOf: (k) => (k === 'keyboard' ? 'Text' : ''),
                onPick: (v, withSettings, img) => {
                    if (img) { d.bgModel = 'image'; d.bgImage = img.image; d.bgImageMode = img.mode || 'shape'; d.bgImageColor = img.color !== false; changed(true); return; }   // gespeichertes eigenes Bild
                    if (d.bgModel !== v) { d.bgModel = v; changed(true); }
                    if (withSettings && gearOf(v)) gearOf(v)();
                },
            });
            const sub = model === 'keyboard' ? 'Tippt „' + (d.kbText || SITE_NAME) + '“' : group || 'Motiv';
            content = [
                card('Motiv', 'Gilt für alle Seiten – je Seite im Pagebuilder änderbar',
                    h('div', { class: 'pb-motif-row' },
                        h('span', { class: 'pb-motif-ico' }, icon(group === 'Länder' ? 'globe' : model === 'none' ? 'close' : 'camera')),
                        h('span', { class: 'pb-motif-txt' }, h('b', null, PB.bg.models[model] || model), h('small', { class: gear ? 'is-wrap' : null }, sub)),
                        gear ? iconBtn('settings', (PB.bg.models[model] || 'Motiv') + ' einstellen', gear) : null,
                        btn('Ändern', 'pencil', open, 'btn-ghost pb-sm')),
                    model === 'image' && FD.bgImage ? field(Object.assign({}, FD.bgImage, { rerender: true, label: 'Bild – für die Silhouette eine dunkle Form auf hellem oder transparentem Grund, für das Punktbild ein beliebiges Foto oder Logo' }), d, null, 'set:bgImage') : null,
                    model === 'image' ? bgImageSaveRow(d, () => renderSettingsForm()) : null,
                    model === 'image' ? imgModeRow(d.bgImageMode, (v) => set('bgImageMode', v)) : null,
                    model === 'image' && d.bgImageMode !== 'plain' ? imgColorRow(imgColorOn(d), (v) => set('bgImageColor', v)) : null,
                    model === 'image' && d.bgImageMode !== 'plain' ? detailRow(d.bgDetail || '200', (v) => set('bgDetail', v)) : null),
                card('Farbe der Animation', 'Akzente, Scan-Linie, Raster und Fadenkreuz – je Seite im Pagebuilder änderbar',
                    row('Farbe', seg('bgColor', { accent: 'Akzentfarbe', custom: 'Eigene Farbe' }),
                        (d.bgColor || 'accent') === 'custom' ? 'Gilt nur für die Animation – die Website behält ihre Akzentfarbe.' : 'Folgt automatisch der Akzentfarbe der Website (Bereich „Akzentfarbe“).'),
                    (d.bgColor || 'accent') === 'custom' ? h('div', { class: 'pb-color-row pb-light-colors' },
                        h('input', { type: 'color', class: 'pb-color-input', value: d.bgColorHex || def('bgColorHex') || '#2f6bff', oninput: (e) => { d.bgColorHex = e.target.value; changed(false); } }),
                        Object.entries((FD.bgColorHex || {}).options || {}).map(([hex, name]) => h('button', { type: 'button', class: 'pb-swatch' + (d.bgColorHex === hex ? ' is-active' : ''), title: name, style: 'background:' + hex,
                            onclick: () => set('bgColorHex', hex) }))) : null),
                card('Größe der Animation', 'Gilt für alle Seiten – je Seite im Pagebuilder änderbar',
                    row(d.bgModel === 'image' ? 'Größe (gesamt)' : 'Größe', seg('bgSize', { s50: '50 %', s75: '75 %', normal: '100 %', s125: '125 %', s150: '150 %' }),
                        d.bgModel === 'image' ? 'Bild und Hintergrund zusammen.' : 'Wie groß das Motiv dargestellt wird.'),
                    d.bgModel === 'image' ? row('Größe des Bildes', seg('bgImgSize', { s50: '50 %', s75: '75 %', normal: '100 %', s125: '125 %', s150: '150 %' }),
                        'Nur das Bild – der Hintergrund bleibt gleich groß (passt das Verhältnis an, wenn das Bild viel Rand hat).') : null),
                card('Verhalten', null,
                    sw('bgAuto', 'Leistung automatisch anpassen', 'Auf langsamen Geräten werden weniger Punkte gezeichnet.'),
                    h('p', { class: 'hint pb-hint-sm' }, 'Das Folgen der Maus ist ohne eigene Wahl aus – jede Seite schaltet es im Pagebuilder unter „Hintergrund-Animation → Effekte“ ein.')),
            ];
        } else if (DESIGN_TAB === 'intro') {
            const intro = introOf(d.bgIntro);
            content = [
                (d.bgModel || 'camera') === 'image' && (d.bgImageMode === 'plain' || +(d.bgDetail || 200) >= DETAIL_STILL) ? h('div', { class: 'notice' }, icon('image'), h('div', null, h('b', null, 'Eigenes Bild: ohne Intro'),
                    h('p', null, d.bgImageMode === 'plain' ? 'Beim „Normalen Bild“ erscheint das Motiv sofort – das Intro gilt nur für die übrigen Motive.'
                        : 'Der Detailgrad steht auf ' + (d.bgDetail || 200) + ' % (Standbild) – das Intro läuft dann nicht. Unter ' + DETAIL_STILL + ' % (Bereich „Motiv“) wird es wieder genutzt.'))) : null,
                card('Intro beim ersten Aufruf', 'Einmal je Besuch, wenn eine Seite zum ersten Mal geöffnet wird',
                    h('div', { class: 'pb-otiles is-compact' }, [['fly', 'Zusammenfliegen', 'Punkte fliegen ins Motiv', 'layers'], ['none', 'Kein Intro', 'Sofort sichtbar', 'close']].map(([v, name, desc, ico]) =>
                        h('button', { type: 'button', class: 'pb-otile' + (intro === v ? ' is-active' : ''), 'aria-pressed': intro === v ? 'true' : 'false', title: tip2(name, desc), 'aria-label': tip2(name, desc), onclick: () => set('bgIntro', v) },
                            h('span', { class: 'pb-otile-ico' }, icon(ico)), h('b', null, name))))),
            ];
        } else {
            content = [
                card('Akzentfarbe', 'Website, Verwaltung und Punkt-Animation', FD.accent ? field(Object.assign({}, FD.accent, { label: '' }), d, null, 'set:accent') : null,
                    h('p', { class: 'hint pb-hint-sm' }, 'Die Schriftfarbe auf der Akzentfarbe wird automatisch lesbar gewählt.')),
                card('Hell / Dunkel', 'Für neue Besucher – je Seite im Pagebuilder erzwingbar',
                    row('Für neue Besucher', seg('theme', { system: 'Wie Gerät', dark: 'Dunkel', light: 'Hell' }), 'Besucher können jederzeit selbst umschalten; ihre Wahl wird gemerkt.')),
                // Hintergrund-Muster: gemeinsamer Editor bgLayers() – gleich wie im Pagebuilder je Seite
                card('Hintergrund-Muster', 'Was hinter den Inhalten liegt – gilt für alle Seiten, je Seite im Pagebuilder änderbar',
                    bgLayers({ F: FD, get: (k) => d[k] ?? def(k), setMany: (o) => { Object.assign(d, o); changed(true); },
                        pattern: () => d.bgPattern || 'rings', setPattern: (v) => { d.bgPattern = v; },
                        motif: { name: PB.bg.models[d.bgModel || 'camera'] || d.bgModel, sub: 'Punkt-Animation vor dem Muster · Farbe, Größe und Intro im Bereich „Motiv“',
                            go: () => { DSEC = 'motif'; DSEC_DIR = 'fwd'; renderSettingsForm(); } } }),
                    h('p', { class: 'hint pb-hint-sm' }, 'Bei „Bewegung reduzieren“ im Gerät und in der Pagebuilder-Vorschau steht alles still.')),
                // Effekte für Inhalte: Lesbarkeit, Überschriften, Bilder
                card('Effekte für Inhalte', 'Texte und Bilder auf allen Seiten – je Seite im Pagebuilder änderbar',
                    sw('motion', 'Einblend-Animationen', 'Inhalte gleiten beim ersten Besuch sanft ins Bild.'),
                    sw('readBoost', 'Lesbarkeit hinter Texten', 'Kacheln werden deckender; Überschriften und Texte auf freien Flächen (z. B. im Hero über der Animation) bekommen einen weichen, unscharfen Hof.'),
                    row('Überschriften-Effekt', seg('headFx', { none: 'Aus', words: 'Wort für Wort', type: 'Schreibmaschine', swirl: 'Wirbel' }),
                        { none: 'Überschriften erscheinen normal.', words: 'Wörter gleiten nacheinander ein.', type: 'Buchstaben werden getippt, mit blinkendem Strich.', swirl: 'Buchstaben wirbeln von allen Seiten an ihren Platz.' }[d.headFx || 'words'] + ' Seitentitel und Kachel-Überschriften, beim ersten Aufruf einer Seite.'),
                    sw('imgTilt', '3D-Neigung der Bilder', 'Bilder kippen beim Überfahren mit der Maus leicht zur Seite, mit Schatten. Nur am Computer.'),
                    h('p', { class: 'hint pb-hint-sm' }, 'Einblend-Effekte je Baustein (Hochgleiten, Seitlich, Zoomen, Blende auf) stellst du im Pagebuilder am Baustein unter „Design → Einblenden“ ein.')),
                ...lookCards(),
            ];
        }
        // Übersicht: Gruppen (Website-Look · Hintergrund · Sonderseiten), jede Zeile mit Kurzfassung → Klick öffnet den Bereich mit Zurück-Pfeil
        const dsum = {
            accent: [h('i', { class: 'pb-dswatch', style: 'background:' + (d.accent || '#2f6bff') }), (d.accent || '#2f6bff').toUpperCase()],
            theme: { system: 'Wie Gerät', dark: 'Dunkel', light: 'Hell' }[d.theme || 'system'] + ' für neue Besucher',
            motif: SUM['Motiv'],
            animlook: 'Farbe: ' + SUM['Farbe der Animation'] + ' · Größe ' + SUM['Größe der Animation'] + ' · ' + SUM['Verhalten'],
            intro: SUM['Intro beim ersten Aufruf'],
            pattern: SUM['Hintergrund-Muster'],
            content: [d.motion ? 'Einblenden' : '', SUM['Effekte für Inhalte'] === 'Alle aus' ? '' : SUM['Effekte für Inhalte'], d.toTopAll ? 'Nach oben' : ''].filter(Boolean).join(' · ') || 'Alle aus',
            frame: 'Logo, Name, Copyright' + (d.footerInsta !== false ? ', Instagram' : ''),
            err404: d.err404Title ? d.err404Title : 'Standard',
            maint: d.maint ? 'An – Besucher sehen die Wartungsseite' : 'Website ist normal erreichbar',
        };
        const dstate = { maint: !!d.maint };
        const goSec = (k) => { DSEC = k; DSEC_DIR = k ? 'fwd' : 'back'; renderSettingsForm(); const sb = setMain.querySelector('.pb-side-body'); if (sb) sb.scrollTop = 0; };
        const dir = DSEC_DIR; DSEC_DIR = '';
        if (!DSEC) {
            return [h('div', { class: 'pb-dov' + (dir ? ' is-in-' + dir : '') },
                h('p', { class: 'hint pb-dov-intro' }, 'Wie die Website aussieht und sich bewegt – gilt für alle Seiten. Vieles davon lässt sich im Pagebuilder je Seite ändern.'),
                DGROUPS.map(([gk, gl, gsub, keys]) => h('div', { class: 'pb-pgrp' },
                    h('div', { class: 'pb-pgrp-t' }, gl, h('i', { class: 'pb-tri-tip', title: gsub, 'aria-label': gsub, tabindex: '0' }, 'i')),
                    h('div', { class: 'pb-plist' }, keys.map((k) => h('button', { type: 'button', class: 'pb-prow', 'data-dsec': k, onclick: () => goSec(k) },
                        h('span', { class: 'pb-prow-ico' }, icon(DSECS[k][1])),
                        h('span', { class: 'pb-prow-txt' }, h('b', null, DSECS[k][0]), h('small', null, dsum[k])),
                        k in dstate ? h('span', { class: 'pb-chip' + (dstate[k] ? ' is-acc' : '') }, dstate[k] ? 'An' : 'Aus') : null,
                        icon('arrow', 'ico pb-prow-chev')))))))];
        }
        const want = DSECS[DSEC][3];
        const shown = content.filter(Boolean).filter((el) => !el.dataset || !el.dataset.title || want.includes(el.dataset.title));
        const grp = DGROUPS.find((g) => g[3].includes(DSEC));
        return [h('div', { class: 'pb-dsec-view' + (dir ? ' is-in-' + dir : '') },
            h('div', { class: 'pb-pset-head pb-dview-head' }, iconBtn('back', 'Zurück zur Übersicht', () => goSec('')), h('b', null, DSECS[DSEC][0]), grp ? h('span', { class: 'pb-chip' }, grp[1]) : null),
            ...shown)];
    }
    // Bereiche von Gestaltung → Design: [Titel, Symbol, Reiter (Vorschau), Karten]
    let DSEC = '', DSEC_DIR = '';
    const DSECS = {
        accent: ['Akzentfarbe', 'star', 'look', ['Akzentfarbe']],
        theme: ['Hell / Dunkel', 'sun', 'look', ['Hell / Dunkel']],
        frame: ['Fußbereich', 'layers', 'look', ['Fußbereich']],
        content: ['Inhalte & Bewegung', 'text', 'look', ['Effekte für Inhalte', 'Nach-oben-Knopf']],
        motif: ['Motiv', 'camera', 'motif', ['Motiv']],
        pattern: ['Hintergrund-Muster', 'grid', 'look', ['Hintergrund-Muster']],
        animlook: ['Farbe, Größe & Leistung', 'layers', 'motif', ['Farbe der Animation', 'Größe der Animation', 'Verhalten']],
        intro: ['Intro des Motivs', 'bolt', 'intro', ['Intro beim ersten Aufruf']],
        err404: ['404-Seite', 'search', 'look', ['404-Seite']],
        maint: ['Wartungsmodus', 'settings', 'look', ['Wartungsmodus']],
    };
    const DGROUPS = [
        ['look', 'Website-Look', 'Akzentfarbe, Hell/Dunkel, Fußbereich sowie Effekte für Texte und Bilder', ['accent', 'theme', 'frame', 'content']],
        ['bg', 'Hintergrund', 'Alles hinter den Inhalten – von hinten nach vorn: Muster (Grundfläche) → Motiv aus Punkten', ['pattern', 'motif', 'animlook', 'intro']],
        ['pages', 'Sonderseiten', '404-Seite und Wartungsmodus', ['err404', 'maint']],
    ];
    // Design-Feld → Bereich (für die Suche: „Muster“, „Fußbereich“ … springen direkt in den passenden Bereich)
    const dsecOf = (k) => {
        if (/^accent/.test(k)) return 'accent';
        if (k === 'theme') return 'theme';
        if (/^footer/.test(k)) return 'frame';
        if (/^(motion|readBoost|headFx|imgTilt|toTopAll)$/.test(k)) return 'content';
        if (/^bgPattern/.test(k)) return 'pattern';
        if (/^(bgColor|bgSize|bgImgSize|bgAuto)/.test(k)) return 'animlook';
        if (k === 'bgIntro') return 'intro';
        if (/^err404/.test(k)) return 'err404';
        if (/^maint/.test(k)) return 'maint';
        return 'motif';   // Motiv, eigenes Bild, Tastatur
    };

    /* Vorschau der Hintergrund-Animation (Gestaltung → Design): zeigt Motiv, Intro und Muster mit den aktuellen,
       auch noch nicht gespeicherten Werten. „Nochmal abspielen“ startet das Intro neu. */
    let bgFrame = null;
    // Vorschau-Motiv: 'default' = das oben eingestellte; sonst ein anderes Motiv zum Ausprobieren, ohne das Motiv der Website zu ändern (wird nicht gespeichert)
    let bgPrevModel = 'default';
    // Hintergrund-Muster: [Wert, Name, Beschreibung, Symbol] (Werte wie bgPattern in inc/settings.php / BG_PATTERNS in inc/layout.php)
    const BG_PATTERNS = [
        ['rings', 'Kreise', 'HUD-Ringe mit drehendem Bogen', 'lens'],
        ['dots', 'Nur Punktraster', 'Ruhig, ohne Kreise', 'grid'],
        ['iso', 'Isometrisch', '30°-Gitter, Lichtband läuft durch', 'layers'],
        ['squares', 'Quadrate', 'Rahmen mit Eckmarken und Segmenten', 'box'],
        ['diamonds', 'Rauten', 'Wie Quadrate, um 45° gedreht', 'split'],
        ['net', 'Konstellation', 'Punkte verbinden sich, Maus zieht Linien', 'share'],
        ['hex', 'Waben', 'Sechsecke leuchten zufällig auf', 'shield'],
        ['bokeh', 'Bokeh', 'Weiche, unscharfe Lichtkreise treiben nach oben', 'eye'],
        ['contour', 'Höhenlinien', 'Topografische Linien verschieben sich langsam', 'pin'],
        ['aurora', 'Polarlicht', 'Wogende Lichtvorhänge in der Akzentfarbe', 'sun'],
    ];
    const patName = (k) => (BG_PATTERNS.find((x) => x[0] === k) || [k, k])[1];
    /* =====================================================================
       Editor „Hintergrund-Muster“ – gleich aufgebaut in Gestaltung → Design und im Pagebuilder (Seite):
       Muster als Kacheln, darunter Stärke und Maus-Reaktion, dazu die Kurzfassung des Motivs.
       api: get(k) · setMany({k: v}) · pattern() · setPattern(v) · F (Felder) · readOnly · motif {name, sub, go} · std {own, clear} (nur Seite)
       ===================================================================== */
    function bgLayers(api) {
        const F = api.F, cur = api.pattern(), ro = !!api.readOnly;
        // „Std“ (nur Pagebuilder, api.std): Wert folgt Gestaltung → Design. std.own(k) = auf der Seite gesetzt, std.clear(keys) = zurück auf Std.
        // Geerbte Werte bekommen .is-std (nur hellere Schrift, kein Rahmen).
        const std = !ro && api.std ? api.std : null;
        const isOwn = (k) => !std || std.own(k);
        const stdBtn = (keys, title) => h('button', { type: 'button', class: 'is-stdbtn' + (keys.some((k) => std.own(k)) ? '' : ' is-active'),
            title: 'Std – wie Gestaltung → Design' + (title ? ': ' + title : ''), onclick: () => std.clear(keys) }, 'Std');
        const segOf = (k, opts) => {
            const val = String(api.get(k) ?? (F[k] || {}).default), own = isOwn(k), hit = opts.find(([v]) => String(v) === val);
            return h('div', { class: 'pb-seg pb-seg-wide pb-dseg' }, std ? stdBtn([k], hit ? hit[1] : val) : null, opts.map(([v, l]) =>
                h('button', { type: 'button', class: String(v) === val ? (own ? 'is-active' : 'is-std') : '', onclick: () => api.setMany({ [k]: v }) }, l)));
        };
        const line = (label, ctrl, hint) => h('div', { class: 'pb-bgl-row' }, h('div', { class: 'pb-bgl-l' }, h('b', null, label), hint ? h('small', null, hint) : null), ctrl);
        const m = api.motif || {};
        return h('div', { class: 'pb-bgl' + (ro ? ' is-ro' : '') },
            h('div', { class: 'pb-otiles is-compact' }, BG_PATTERNS.map(([v, name, desc, ico]) =>
                h('button', { type: 'button', class: 'pb-otile' + (cur === v ? ' is-active' : ''), 'aria-pressed': cur === v ? 'true' : 'false', title: name + ' – ' + desc, 'aria-label': name + ' – ' + desc,
                    onclick: () => { api.setPattern(v); api.setMany({}); } }, h('span', { class: 'pb-otile-ico' }, icon(ico)), h('b', null, name)))),
            !['rings', 'dots'].includes(cur) ? line('Stärke', segOf('bgPatternStr', [['0.6', 'Dezent'], ['1', 'Normal'], ['1.5', 'Kräftig']])) : null,
            line('Reagiert auf die Maus', segOf('bgPatternMouse', [[true, 'An'], [false, 'Aus']]), 'Nur am Computer.'),
            api.motif ? h('div', { class: 'pb-bgl-motifrow' }, h('span', { class: 'pb-motif-txt' }, h('b', null, m.name || ''), m.sub ? h('small', null, m.sub) : null),
                m.go ? btn('Ändern', 'pencil', m.go, 'btn-ghost pb-sm') : null) : null);   // Motiv ist unabhängig von „Wie die Website“ änderbar
    }
    function bgPreviewUrl() {
        const d = S.set.data || {};
        const on = (k) => (d[k] === false ? '0' : '1');
        const q = new URLSearchParams({ bg: bgPrevModel !== 'default' ? bgPrevModel : d.bgModel || 'camera', intro: introOf(d.bgIntro), accent: d.accent || '',
            bgColor: (d.bgColor || 'accent') === 'custom' ? d.bgColorHex || '#2f6bff' : '', size: d.bgSize || 'normal', imgSize: d.bgImgSize || 'normal', kbText: d.kbText || SITE_NAME,
            bgImage: d.bgImage || '', bgImageMode: d.bgImageMode || 'shape', imgColor: imgColorOn(d) ? '1' : '0', detail: d.bgDetail || '200',
            auto: on('bgAuto'), pattern: d.bgPattern || 'rings', patternStr: String(d.bgPatternStr || '1'), mouse: on('bgPatternMouse'), t: Date.now() });
        // Bereiche „Website-Look“: Muster-Website statt nur der Animation (Akzent, Hell/Dunkel, Einblenden live)
        if (DESIGN_TAB === 'look') { q.set('view', 'look'); q.set('theme', d.theme || 'system'); q.set('motion', on('motion'));
            if (DSEC === 'pattern') q.set('bare', '1');   // Bereich „Hintergrund-Muster“: Muster ohne Text-Kacheln
            // Fußbereich und „Nach oben“ (auch ungespeichert) – Prüfung in look_opts()
            q.set('lk', JSON.stringify(Object.fromEntries(['footerText', 'footerCopy', 'footerLogo', 'footerName', 'footerSub', 'footerInsta', 'toTopAll']
                .map((k) => [k, d[k] ?? ((SCHEMA.design.fields.find((f) => f.key === k) || {}).default ?? '')]))));
            q.set('read', on('readBoost')); q.set('headFx', d.headFx || 'words'); q.set('tilt', on('imgTilt')); }
        return PB.bgPreview + '?' + q.toString();
    }
    function bgPreviewPane() {
        bgFrame = h('iframe', { class: 'pb-bgprev-frame', title: 'Vorschau der Hintergrund-Animation', src: bgPreviewUrl(), loading: 'lazy' });
        const intro = INTROS[introOf((S.set.data || {}).bgIntro)];
        const models = Object.assign({}, PB.bg.models, { default: 'Motiv wie links eingestellt' });
        const pick = selectEl(models, PB.bg.groups, bgPrevModel, (v) => { bgPrevModel = v; if (bgFrame) bgFrame.src = bgPreviewUrl(); });
        pick.classList.add('pb-bgprev-pick');
        pick.title = 'Nur für die Vorschau – ein anderes Motiv ausprobieren, ohne das Motiv der Website zu ändern';
        const look = DESIGN_TAB === 'look';
        return h('aside', { class: 'pb-bgprev' },
            h('div', { class: 'pb-bgprev-bar' },
                h('div', null, h('span', { class: 'kicker' }, look ? 'Vorschau · Darstellung' : 'Vorschau'),
                    h('span', { class: 'hint' }, look ? ' Muster-Website mit Akzentfarbe, Hell/Dunkel und Einblenden – zum Ausprobieren über die Buttons fahren'
                        : ' Intro: ' + intro + ' · noch nicht gespeicherte Werte werden schon gezeigt')),
                btn('Nochmal abspielen', 'redo', () => { if (bgFrame) bgFrame.src = bgPreviewUrl(); }, 'btn-ghost pb-sm', look ? 'Vorschau neu laden (Einblend-Animation erneut zeigen)' : 'Intro und Animation neu starten')),
            look ? null : h('label', { class: 'pb-bgprev-sel' }, h('span', { class: 'hint' }, 'Vorschau mit Motiv'), pick),
            bgFrame);
    }
    // Text-Kacheln der Muster-Website ein-/ausblenden, ohne die Vorschau neu zu laden (Karte „Hintergrund-Muster“ auf/zu)
    function bgPreviewBare() {
        try { const doc = bgFrame && bgFrame.isConnected && bgFrame.contentDocument; if (doc) doc.documentElement.classList.toggle('pv-bare', DSEC === 'pattern'); } catch (e) { /* egal */ }
    }
    const scheduleBgPreview = debounce(() => { if (bgFrame && bgFrame.isConnected) bgFrame.src = bgPreviewUrl(); }, 450);

    /* Backup: jetzt sichern, Liste mit Herunterladen / Wiederherstellen / Löschen, eigenes Backup hochladen */
    function backupPanel() {
        const fmtB = (b) => { const u = ['B', 'KB', 'MB', 'GB', 'TB']; let i = 0; while (b >= 1024 && i < 4) { b /= 1024; i++; } return b.toLocaleString('de-DE', { maximumFractionDigits: i ? 1 : 0 }) + ' ' + u[i]; };
        const kinds = { manuell: 'Manuell', automatisch: 'Automatisch', vorwiederherstellung: 'Vor Wiederherstellung', hochgeladen: 'Hochgeladen', unbekannt: 'Backup' };
        const list = h('div', { class: 'pb-bk-list' }, h('div', { class: 'pb-loading' }, 'Backups werden geladen …'));
        const status = h('span', { class: 'hint' });
        const render = (r) => {
            // Problem mit dem automatischen Backup (zu wenig Platz, Abbruch, Fehler) – kommt nur mit der Liste („backups“)
            const warn = r.autoProblem ? h('div', { class: 'notice err' }, icon('shield'), h('div', null, h('b', null, 'Automatisches Backup: '), h('span', null, r.autoProblem))) : null;
            list.replaceChildren(...(warn ? [warn] : []), ...(r.backups.length ? r.backups.map((b) => h('div', { class: 'pb-bk-row' },
                h('span', { class: 'pb-bk-ico' }, icon('save')),
                h('div', { class: 'pb-bk-info' }, h('b', null, fmtDate(b.time)), h('span', { class: 'hint' }, kinds[b.kind] + ' · ' + fmtB(b.size))),
                h('a', { class: 'pb-ibtn', href: PB.api + '?action=backup_download&name=' + encodeURIComponent(b.name), title: 'Herunterladen', 'aria-label': 'Herunterladen' }, icon('upload', 'ico pb-rot180')),
                iconBtn('undo', 'Wiederherstellen', () => restore(b)),
                iconBtn('trash', 'Löschen', async () => {
                    if (!(await confirmBox('Backup vom ' + fmtDate(b.time) + ' endgültig löschen?', 'Löschen', true))) return;
                    try { render(await api('backup_delete', { body: { name: b.name } })); toast('Backup gelöscht'); } catch (e) { toast(e.message, 'err'); }
                }, 'is-danger'))) : [h('p', { class: 'hint' }, 'Noch keine Backups vorhanden.')]));
        };
        const load = async () => { try { render(await api('backups')); } catch (e) { list.replaceChildren(h('p', { class: 'hint' }, e.message)); } };
        const create = btn('Backup jetzt erstellen', 'save', async () => {
            create.disabled = true; status.textContent = 'Backup wird erstellt … (kann bei vielen Bildern etwas dauern)';
            try { const r = await api('backup_create', { body: {} }); render(r); toast('Backup erstellt (' + fmtB(r.backup.size) + ')'); status.textContent = ''; }
            catch (e) { toast(e.message, 'err'); status.textContent = ''; }
            create.disabled = false;
        }, 'btn-primary');
        const upInput = h('input', { type: 'file', accept: '.zip,application/zip', hidden: true, onchange: async (e) => {
            const f = e.target.files[0]; e.target.value = '';
            if (!f) return;
            const fd = new FormData(); fd.append('file', f); fd.append('csrf', PB.csrf);
            status.textContent = 'Wird hochgeladen …';
            try { render(await api('backup_upload', { form: fd })); toast('Backup hochgeladen – jetzt in der Liste'); } catch (err) { toast(err.message, 'err'); }
            status.textContent = '';
        } });
        async function restore(b) {
            const inp = h('input', { class: 'input mono', type: 'text', placeholder: 'WIEDERHERSTELLEN', autocomplete: 'off' });
            const go = btn('Wiederherstellen', 'undo', async () => {
                go.disabled = true;
                try {
                    const r = await api('backup_restore', { body: { name: b.name, confirm: inp.value.trim() } });
                    m.close();
                    toast('Wiederhergestellt – ' + r.result.files + ' Dateien. Die Seite wird neu geladen …');
                    setTimeout(() => location.reload(), 1800);
                } catch (e) { toast(e.message, 'err'); go.disabled = false; }
            }, 'btn-danger');
            const m = modal('Backup wiederherstellen', h('div', { class: 'pb-form' },
                h('div', { class: 'notice err' }, icon('shield'), h('div', null, h('p', null, 'Die komplette Datenbank (Seiten, Inhalte, Einstellungen, Zugänge) wird durch den Stand vom ',
                    h('b', null, fmtDate(b.time)), ' ersetzt. Bilder und Dateien aus dem Backup werden zurückgeschrieben; neuere Dateien bleiben erhalten.'))),
                h('p', { class: 'hint' }, 'Vorher wird automatisch ein Backup des aktuellen Stands angelegt („Vor Wiederherstellung“) – damit lässt sich alles rückgängig machen. Danach musst du dich ggf. neu anmelden.'),
                h('div', { class: 'field' }, h('label', { class: 'label' }, 'Zur Bestätigung WIEDERHERSTELLEN eintippen'), inp)),
                [btn('Abbrechen', null, () => m.close()), go]);
        }
        load();
        return h('div', { class: 'pb-bk' },
            h('div', { class: 'pb-bk-actions' }, create,
                btn('Backup hochladen', 'upload', () => upInput.click(), 'btn-ghost'), upInput, status),
            h('span', { class: 'label' }, 'Vorhandene Backups'), list,
            h('p', { class: 'hint' }, 'Gesichert werden alle Tabellen der Datenbank, hochgeladene Bilder (uploads/) und eigene Schriften (fonts/). Backups liegen geschützt in storage/backups/. Tipp: ab und zu eins herunterladen und extern aufbewahren.'),
            h('h3', { class: 'kicker pb-field-heading' }, 'Automatische Backups'));
    }

    /* Einstellungen → Bilder & Speicher: ungenutzte Bilder aus uploads/ finden und löschen (inc/media.php) */
    function mediaPanel() {
        const fmtB = (b) => { const u = ['B', 'KB', 'MB', 'GB']; let i = 0; while (b >= 1024 && i < 3) { b /= 1024; i++; } return b.toLocaleString('de-DE', { maximumFractionDigits: i ? 1 : 0 }) + ' ' + u[i]; };
        const sel = new Set();
        let data = null;
        const stats = h('div', { class: 'pb-mc-stats' }, h('div', { class: 'pb-loading' }, 'Bilder werden geprüft …'));
        const grid = h('div', { class: 'pb-mc-grid' });
        const bar = h('div', { class: 'pb-mc-bar' });
        const stat = (num, label, cls) => h('div', { class: 'pb-mc-stat ' + (cls || '') }, h('b', null, num), h('span', null, label));
        const paintBar = () => {
            if (!data) return;
            bar.hidden = !data.unused.length && !data.orphans;   // nichts zu tun → keine Leiste mit Löschen-Knopf
            if (bar.hidden) return;
            const bytes = data.unused.filter((f) => sel.has(f.path)).reduce((s, f) => s + f.bytes, 0);
            const all = data.unused.length > 0 && sel.size === data.unused.length;
            bar.replaceChildren(
                data.unused.length ? h('label', { class: 'pb-switch' }, h('input', { type: 'checkbox', checked: all, onchange: (e) => {
                    sel.clear(); if (e.target.checked) data.unused.forEach((f) => sel.add(f.path)); paintGrid(); paintBar();
                } }), h('span', { class: 'pb-switch-ui' }), h('span', null, 'Alle auswählen')) : null,
                h('span', { class: 'hint' }, sel.size ? sel.size + (sel.size === 1 ? ' Bild' : ' Bilder') + ' ausgewählt · ' + fmtB(bytes) : (data.unused.length ? 'Klicke Bilder an, die weg können.' : '')),
                btn(sel.size ? sel.size + ' löschen' : 'Löschen', 'trash', remove, 'btn-danger pb-sm'),
                data.orphans ? h('span', { class: 'hint' }, '+ ' + data.orphans + ' verwaiste Bildfassungen (' + fmtB(data.orphanBytes) + ') werden dabei mit entfernt') : null);
            bar.querySelector('.btn-danger').disabled = !sel.size && !data.orphans;
            if (!sel.size && data.orphans) bar.querySelector('.btn-danger span').textContent = 'Nur Fassungen aufräumen';
        };
        const paintGrid = () => {
            grid.replaceChildren(...(data.unused.length ? data.unused.map((f) => {
                const on = sel.has(f.path);
                return h('button', { type: 'button', class: 'pb-mc-item' + (on ? ' is-on' : ''), 'aria-pressed': on ? 'true' : 'false', title: f.name,
                    onclick: () => { if (sel.has(f.path)) sel.delete(f.path); else sel.add(f.path); paintGrid(); paintBar(); } },
                    h('span', { class: 'pb-mc-thumb' }, thumbImg(f.path), h('span', { class: 'pb-mc-check' }, icon('check'))),
                    h('span', { class: 'pb-mc-meta' }, h('b', null, fmtB(f.bytes)), h('small', null, (f.w ? f.w + ' × ' + f.h + ' px · ' : '') + fmtDate(new Date(f.time * 1000).toISOString()))));
            }) : [h('div', { class: 'pb-empty' }, icon('check'), h('span', null, data.recent
                ? 'Keine ungenutzten Bilder. ' + data.recent + (data.recent === 1 ? ' neues Bild ist' : ' neue Bilder sind') + ' noch 24 Stunden geschützt und erscheint danach hier, falls es nicht verwendet wird.'
                : 'Alles aufgeräumt – jedes hochgeladene Bild wird verwendet.'))]));
        };
        const render = (r) => {
            data = r;
            [...sel].forEach((p) => { if (!r.unused.some((f) => f.path === p)) sel.delete(p); });
            const unusedBytes = r.unused.reduce((s, f) => s + f.bytes, 0);
            stats.replaceChildren(
                stat(r.total, 'Bilder insgesamt · ' + fmtB(r.totalBytes)),
                stat(r.used, 'verwendet · ' + fmtB(r.usedBytes), 'is-ok'),
                stat(r.unused.length, 'nicht verwendet · ' + fmtB(unusedBytes), r.unused.length ? 'is-warn' : ''),
                r.recent ? stat(r.recent, 'neu (< 24 h) – geschützt') : null);
            paintGrid(); paintBar();
        };
        async function load() {
            try { render(await api('media_unused')); } catch (e) { stats.replaceChildren(h('p', { class: 'field-error', style: 'display:block' }, e.message)); }
        }
        async function remove() {
            if (!data || (!sel.size && !data.orphans)) return;
            const list = data.unused.filter((f) => sel.has(f.path));
            const bytes = list.reduce((s, f) => s + f.bytes, 0);
            const msg = list.length
                ? list.length + (list.length === 1 ? ' Bild' : ' Bilder') + ' (' + fmtB(bytes) + ') endgültig vom Server löschen? Das lässt sich nur über ein Backup rückgängig machen.'
                : data.orphans + ' verwaiste Bildfassungen löschen?';
            if (!(await confirmBox(msg, 'Endgültig löschen', true))) return;
            try {
                const r = await api('media_cleanup', { body: { paths: list.map((f) => f.path) } });
                sel.clear(); render(r);
                const x = r.result;
                toast((x.deleted ? x.deleted + (x.deleted === 1 ? ' Bild' : ' Bilder') + ' gelöscht' : 'Aufgeräumt') + ' – ' + fmtB(x.freed) + ' frei'
                    + (x.skipped.length ? ' (' + x.skipped.length + ' übersprungen: wird inzwischen verwendet)' : ''));
            } catch (e) { toast(e.message, 'err'); }
        }
        load();
        return h('div', null, guardLog(), h('div', { class: 'pb-form-head' }, 'Ungenutzte Bilder'), h('div', { class: 'pb-mc' },
            h('p', { class: 'hint' }, 'Hier erscheinen hochgeladene Bilder, die auf keiner Seite, in keinem Blogbeitrag, keinem Inhalt, keiner Einstellung und keiner Vorlage mehr vorkommen – auch Seiten im Papierkorb zählen als „verwendet“. Bilder der letzten 24 Stunden werden nie angeboten (könnten in einem ungespeicherten Entwurf stecken).'),
            stats,
            h('div', { class: 'notice' }, icon('shield'), h('div', null, h('p', null, 'Gelöschte Bilder lassen sich nur über ein Backup zurückholen. ',
                can('admin') ? h('a', { href: '?einstellungen=backup', onclick: (e) => { e.preventDefault(); S.set.group = 'backup'; history.replaceState(null, '', '?einstellungen=backup'); renderSetSide(); renderSettingsForm(); } }, 'Vorher ein Backup anlegen') : null))),
            bar, grid,
            h('div', { class: 'pb-mc-foot' }, btn('Neu prüfen', 'redo', () => { stats.replaceChildren(h('div', { class: 'pb-loading' }, 'Bilder werden geprüft …')); load(); }, 'btn-ghost pb-sm'))));
    }

    /* Bildschutz: abgewiesene Bildabrufe (storage/img-guard.log) – zeigt, wer welche Bilder nicht bekommen hat (z. B. Lens, Download-Seiten) */
    function guardLog() {
        const sum = h('p', { class: 'hint' }, 'Wird geladen …');
        const uaName = (ua) => {
            const m = [[/Google-?Lens|GoogleImageProxy|Google-Apps-Script|Googlebot|Google/i, 'Google'], [/bingbot|BingPreview|msnbot/i, 'Bing'], [/curl|wget|python|go-http|java\/|okhttp|axios|node-fetch|libwww|scrapy|httpclient/i, 'Skript'],
                [/HeadlessChrome|puppeteer|playwright/i, 'Automatischer Browser'], [/Firefox\//, 'Firefox'], [/Edg\//, 'Edge'], [/OPR\//, 'Opera'], [/Chrome\//, 'Chrome'], [/Safari\//, 'Safari']].find(([re]) => re.test(ua || ''));
            return m ? m[1] : (ua ? 'Unbekannt' : 'ohne Kennung');
        };
        let data = null;
        const paintSum = () => {
            if (!data.total) { sum.textContent = 'Bisher wurde kein Bildabruf abgewiesen.'; return; }
            sum.replaceChildren(data.total + (data.total === 1 ? ' abgewiesener Abruf' : ' abgewiesene Abrufe') + ' gespeichert · zuletzt ' + fmtDate(new Date(data.rows[0].t * 1000).toISOString()) + '. ');
        };
        const open = () => {
            let filter = '';
            const list = h('div', { class: 'pb-log' });
            const chips = h('div', { class: 'pb-log-filter' });
            const paint = () => {
                chips.replaceChildren(...[['', 'Alle (' + data.total + ')'], ...Object.entries(data.reasons).map(([w, n]) => [w, w + ' (' + n + ')'])].map(([w, label]) =>
                    h('button', { type: 'button', class: filter === w ? 'is-active' : '', onclick: () => { filter = w; paint(); } }, label)));
                const rows = data.rows.filter((r) => !filter || r.why === filter);
                list.replaceChildren(h('div', { class: 'pb-log-row is-head' }, h('span'), h('span', null, 'Zeit · Grund'), h('span', null, 'Abruf von'), h('span', null, 'Bild')),
                    ...(rows.length ? rows.map((r) => h('div', { class: 'pb-log-row is-fail' }, h('span', { class: 'pb-log-ico' }, '×'),
                        h('div', { class: 'pb-log-cell', title: r.why }, h('b', null, fmtDate(new Date(r.t * 1000).toISOString())), h('span', null, r.why)),
                        h('div', { class: 'pb-log-cell', title: r.ua || '' }, h('b', null, uaName(r.ua) + (r.ref ? ' · über ' + r.ref : '')), h('span', null, (r.ip ? r.ip + ' · ' : '') + (r.ua || '–'))),
                        h('div', { class: 'pb-log-cell' }, h('b', null, (r.img || '').replace(/^uploads\/(_sizes\/)?/, '')), h('span', null, [r.dest && 'Art: ' + r.dest, r.site && 'Herkunft: ' + r.site].filter(Boolean).join(' · ') || 'ohne Browser-Kopfzeilen'))))
                    : [h('div', { class: 'pb-empty' }, icon('check'), h('span', null, 'Keine Einträge.'))]));
            };
            paint();
            const m = modal('Abgewiesene Bildabrufe', h('div', { class: 'pb-guard-log' },
                h('p', { class: 'hint' }, 'Die neuesten ' + data.rows.length + ' Abrufe von geschützten Bildern, die nicht ausgeliefert wurden. IP-Adressen sind gekürzt (letzter Block 0). „Abruf von“ zeigt, als was sich der Abrufer ausgibt – darüber erkennst du z. B. Google Lens oder Download-Seiten.'),
                chips, list), [
                btn('Protokoll leeren', 'trash', async () => {
                    if (!(await confirmBox('Alle ' + data.total + ' Einträge löschen?', 'Leeren', true))) return;
                    try { data = await api('img_guard_log_clear', { body: {} }); paintSum(); m.close(); toast('Protokoll geleert'); } catch (e) { toast(e.message, 'err'); }
                }, 'btn-danger'),
                btn('Schließen', null, () => m.close()),
            ], { cls: 'pb-modal-wide' });
        };
        const load = async () => {
            try { data = await api('img_guard_log'); paintSum(); } catch (e) { sum.textContent = e.message; }
        };
        load();
        return h('div', { class: 'pb-guard' },
            h('div', { class: 'pb-form-head' }, 'Abgewiesene Bildabrufe'),
            h('p', { class: 'hint' }, 'Bei eingeschaltetem „Bilder nur auf der Website ausliefern“ wird jeder abgewiesene Abruf eines Bildes gespeichert (höchstens rund 1000 Einträge).'),
            sum,
            h('div', { class: 'pb-mc-foot' }, btn('Anzeigen', 'eye', async () => { await load(); if (data) open(); }, 'btn-ghost pb-sm'), btn('Neu laden', 'redo', load, 'btn-ghost pb-sm')));
    }

    function codePreview(label, text, file) {
        return h('div', { class: 'field' }, h('span', { class: 'label' }, label), h('pre', { class: 'pb-env mono pb-pre' }, text),
            h('a', { class: 'btn btn-ghost pb-sm', href: PB.site + file, target: '_blank', rel: 'noopener', style: 'align-self:flex-start' }, icon('link'), h('span', null, file + ' öffnen')));
    }

    /* Vorschau, wie die Startseite bei Google erscheint */
    function serpPreview() {
        const d = S.set.data;
        const title = (d.seo_home_title || (d.siteName + ' | ' + d.tagline));
        const desc = d.seo_home_desc || d.description;
        return h('div', { class: 'pb-serp' },
            h('span', { class: 'label' }, 'So erscheint die Startseite bei Google'),
            h('div', { class: 'pb-serp-box' },
                h('div', { class: 'pb-serp-url' }, (d.siteUrl || '').replace(/^https?:\/\//, '')),
                h('div', { class: 'pb-serp-title' }, title.length > 62 ? title.slice(0, 60) + ' …' : title),
                h('div', { class: 'pb-serp-desc' }, desc.length > 160 ? desc.slice(0, 157) + ' …' : desc)),
            d.noindex ? h('p', { class: 'field-error', style: 'display:block' }, 'Achtung: Die ganze Website ist vor Suchmaschinen verborgen.') : null);
    }

    async function saveSettings() {
        if (!S.set || !S.set.data || S.set.saving) return;
        S.set.saving = true; if (setEls.save) setEls.save.disabled = true;
        try {
            const r = await api('settings_save', { body: { settings: S.set.data } });
            Object.assign(S.set, { data: r.settings, robots: r.robots, sitemap: r.sitemap, googleFile: r.googleFile || '' });
            if (window.PB) PB.bgm = !!(r.settings.bgmOn && r.settings.bgmFile);   // Baustein „Musik (Waveform)“ anbieten
            S.dirty = false;
            if (r.settings.accent) applyAccent(r.settings.accent);
            toast('Einstellungen gespeichert – gelten sofort auf der Website');
            renderSettingsForm();
        } catch (e) { toast(e.message, 'err'); }
        finally { S.set.saving = false; if (setEls.save) setEls.save.disabled = false; }
    }

    /* Akzentfarbe im Panel sofort übernehmen (Vorschau beim Auswählen) */
    function applyAccent(hex) {
        const m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex || '');
        if (!m) return;
        const rgb = [m[1], m[2], m[3]].map((x) => parseInt(x, 16));
        const lum = (c) => { const l = c.map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2]; };
        const L = lum(rgb);
        document.documentElement.style.setProperty('--sp-accent-rgb', rgb.join(' '));
        document.documentElement.style.setProperty('--sp-on-accent', (L + 0.05) / 0.0573 >= 1.05 / (L + 0.05) ? '#131417' : '#ffffff');
    }

    /* Konto: eigener Zugang, weitere Zugänge, letzte Anmeldungen – alles aus der Datenbank (sp_users, sp_logins) */
    /* ---------- Rechte eines Zugangs: Kurzfassung + Auswahl (Anlegen und Bearbeiten) ---------- */
    function permSummary(p) {
        if (!p || p.admin) return 'Administrator – alle Rechte';
        const deny = p.deny || [];
        const parts = Object.keys(PB.permAreas || {}).filter((k) => p[k]).map((k) => {
            const subs = Object.keys(PB.permAreas[k].sub || {});
            const off = subs.filter((s) => deny.includes(k + '.' + s)).length;
            return PB.permAreas[k].label + (!subs.length || !off ? '' : off === subs.length ? ' (nur ansehen)' : ' (' + (subs.length - off) + '/' + subs.length + ')');
        });
        const cols = (p.content || []).filter((k) => COLS[k]);
        if (cols.length) parts.push(cols.length === Object.keys(COLS).length ? 'alle Inhalte' : cols.map((k) => COLS[k].label).join(', '));
        return parts.length ? parts.join(' · ') : 'Keine Rechte – nur eigenes Konto';
    }
    /* Rechte-Auswahl: Bereich an/aus, darunter (aufklappbar) die Einzelrechte des Bereichs. Gespeichert wird nur,
       was abgeschaltet ist (deny) – neue Einzelrechte gelten so für bestehende Zugänge automatisch als erlaubt. */
    const PERM_PRESETS = {
        view:   { label: 'Nur ansehen', desc: 'Alle Bereiche lesen, nichts ändern' },
        editor: { label: 'Redaktion', desc: 'Seiten und Inhalte bearbeiten, nicht löschen oder veröffentlichen' },
    };
    function permEditor(init) {
        const areas = Object.keys(PB.permAreas || {});
        const st = { admin: !init || !!init.admin, content: [], deny: [] };
        areas.forEach((k) => { st[k] = false; });
        if (init && !init.admin) {
            areas.forEach((k) => { st[k] = !!init[k]; });
            st.content = [...(init.content || [])];
            st.deny = [...(init.deny || [])];
        }
        const open = new Set();
        const box = h('div', { class: 'pb-perm' });
        const allCols = Object.keys(COLS);
        const allSubs = (k) => Object.keys((k === 'content' ? PB.permContent : PB.permAreas[k].sub) || {}).map((s) => k + '.' + s);
        const preset = (name) => {
            st.admin = false; st.deny = []; st.content = [];
            areas.forEach((k) => { st[k] = false; });
            if (name === 'view') {   // Bereiche mit Leseansicht; Pagebuilder/Einstellungen/Inhalte bedeuten immer Bearbeiten
                ['messages'].filter((k) => areas.includes(k)).forEach((k) => { st[k] = true; st.deny.push(...allSubs(k)); });
            } else if (name === 'editor') {
                st.pages = true; st.content = [...allCols];
                st.deny = ['pages.publish', 'pages.delete', 'pages.nav', 'pages.templates', 'content.delete'];
            }
            render();
        };
        const subRow = (key, def) => {
            const on = !st.deny.includes(key);
            return h('label', { class: 'pb-perm-sub' + (on ? ' is-on' : '') },
                h('input', { type: 'checkbox', checked: on, onchange: (e) => {
                    st.deny = e.target.checked ? st.deny.filter((x) => x !== key) : [...new Set([...st.deny, key])]; render();
                } }),
                h('span', null, h('b', null, def.label), h('small', null, def.desc)));
        };
        const subBox = (k, defs) => {
            const keys = Object.keys(defs || {});
            if (!keys.length) return null;
            const onCount = keys.filter((s) => !st.deny.includes(k + '.' + s)).length;
            const isOpen = open.has(k);
            const allOn = onCount === keys.length;
            return h('div', { class: 'pb-perm-subs' + (isOpen ? ' is-open' : '') },
                h('div', { class: 'pb-perm-subhead' },
                    h('button', { type: 'button', class: 'pb-linkbtn', 'aria-expanded': isOpen ? 'true' : 'false', onclick: () => { if (isOpen) open.delete(k); else open.add(k); render(); } },
                        icon(isOpen ? 'up' : 'down'), (onCount === keys.length ? 'Alle Einzelrechte' : onCount ? onCount + ' von ' + keys.length + ' Einzelrechten' : (k === 'settings' ? 'Keine Bereiche' : 'Nur ansehen'))),
                    isOpen ? h('button', { type: 'button', class: 'pb-linkbtn', onclick: () => {
                        const ks = keys.map((s) => k + '.' + s);
                        st.deny = allOn ? [...new Set([...st.deny, ...ks])] : st.deny.filter((x) => !ks.includes(x)); render();
                    } }, allOn ? 'Keine' : 'Alle') : null),
                isOpen ? h('div', { class: 'pb-perm-sublist' }, keys.map((s) => subRow(k + '.' + s, defs[s]))) : null);
        };
        function render() {
            const role = h('div', { class: 'pb-seg pb-seg-wide' },
                h('button', { type: 'button', class: st.admin ? 'is-active' : '', onclick: () => { st.admin = true; render(); } }, 'Administrator'),
                h('button', { type: 'button', class: st.admin ? '' : 'is-active', onclick: () => { st.admin = false; render(); } }, 'Eingeschränkt'));
            if (st.admin) {
                box.replaceChildren(role, h('p', { class: 'hint pb-perm-hint' }, 'Darf alles: Pagebuilder, alle Inhalte, Einstellungen, Anfragen, Backups, eigene Inhaltsarten sowie Zugänge und Rechte verwalten.'));
                return;
            }
            const presets = h('div', { class: 'pb-perm-presets' }, h('span', { class: 'hint' }, 'Vorlage:'),
                Object.entries(PERM_PRESETS).map(([k, p]) => h('button', { type: 'button', class: 'pb-perm-preset', title: p.desc, onclick: () => preset(k) }, p.label)));
            const areaRow = (k) => h('div', { class: 'pb-perm-area' + (st[k] ? ' is-on' : '') },
                h('label', { class: 'pb-switch pb-opt' },
                    h('input', { type: 'checkbox', checked: st[k], onchange: (e) => { st[k] = e.target.checked; if (st[k]) open.add(k); render(); } }), h('span', { class: 'pb-switch-ui' }),
                    h('span', { class: 'pb-opt-txt' }, h('b', null, PB.permAreas[k].label), h('small', null, PB.permAreas[k].desc))),
                st[k] ? subBox(k, PB.permAreas[k].sub) : null);
            const chip = (k) => h('label', { class: 'pb-perm-chip' + (st.content.includes(k) ? ' is-on' : '') },
                h('input', { type: 'checkbox', checked: st.content.includes(k), onchange: (e) => {
                    st.content = e.target.checked ? [...new Set([...st.content, k])] : st.content.filter((x) => x !== k); render();
                } }), icon(COLS[k].icon), COLS[k].label);
            const allOn = allCols.every((k) => st.content.includes(k));
            box.replaceChildren(role, presets,
                h('div', { class: 'pb-perm-areas' }, areas.map(areaRow)),
                h('div', { class: 'pb-perm-head' }, h('b', null, 'Inhalte bearbeiten'),
                    h('button', { type: 'button', class: 'pb-linkbtn', onclick: () => { st.content = allOn ? [] : [...allCols]; render(); } }, allOn ? 'Keine' : 'Alle')),
                h('div', { class: 'pb-perm-chips' }, allCols.map(chip)),
                st.content.length ? subBox('content', PB.permContent) : null,
                h('p', { class: 'hint pb-perm-hint' }, 'Ohne Einzelrechte bleibt ein Bereich zum Ansehen. Bilder in die Mediathek hochladen darf, wer Pagebuilder, Einstellungen oder Inhalte bearbeiten darf. Backups, eigene Inhaltsarten und Zugänge verwalten bleibt Administratoren vorbehalten. Das eigene Passwort kann jeder ändern.'));
        }
        render();
        return { el: box, get: () => {
            if (st.admin) return { admin: true };
            const out = { content: st.content, deny: st.deny };
            areas.forEach((k) => { out[k] = st[k]; });
            return out;
        } };
    }
    function permDialog(u, done) {
        const ed = permEditor(u.perms);
        const m = modal('Rechte von „' + u.username + '“', h('div', { class: 'pb-form' }, ed.el), [
            btn('Abbrechen', null, () => m.close(), 'btn-ghost'),
            btn('Rechte speichern', 'check', async () => {
                try { await api('user_update', { body: { id: u.id, perms: ed.get() } }); toast('Rechte von „' + u.username + '“ gespeichert'); m.close(); done(); }
                catch (e) { toast(e.message, 'err'); }
            }, 'btn-primary')]);
    }

    /* ------------------------------------------------------------------ Betrieb (Schema 14) */
    // relative Zeit („vor 5 Min.“) und grobes Gerät aus dem Browser-Kennzeichen – für Sitzungen, Protokoll, Mails
    const relTime = (t) => {
        const s = (Date.now() - new Date(String(t).replace(' ', 'T')).getTime()) / 1000;
        if (isNaN(s)) return '';
        if (s < 60) return 'gerade eben';
        if (s < 3600) return 'vor ' + Math.round(s / 60) + ' Min.';
        if (s < 86400) return 'vor ' + Math.round(s / 3600) + ' Std.';
        return 'vor ' + Math.round(s / 86400) + ' Tag' + (s < 172800 ? '' : 'en');
    };
    const uaDevice = (ua) => {
        if (!ua) return 'Unbekanntes Gerät';
        const br = /Edg\//.test(ua) ? 'Edge' : /OPR\//.test(ua) ? 'Opera' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : /PowerShell|curl|python|bot/i.test(ua) ? 'Skript/Bot' : 'Browser';
        const os = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Windows/.test(ua) ? 'Windows' : /Mac OS X/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '';
        return br + (os ? ' · ' + os : '');
    };
    const ipLabel = (ip) => (ip === '::1' || ip === '127.0.0.1') ? 'Dieser Rechner (lokal)' : (ip || '–');
    const whenFull = (t) => (t ? fmtDate(String(t).replace(' ', 'T')) + ' Uhr' : '–');

    /* Konto → Sitzungen: angemeldete Geräte, einzeln oder alle anderen abmelden (Administratoren: alle Zugänge) */
    function sessionsBox() {
        const box = h('div', { class: 'pb-sess' }, h('div', { class: 'pb-loading' }, 'Sitzungen werden geladen …'));
        let all = false;
        async function load() {
            let r;
            try { r = await api('sessions', { query: all ? '&all=1' : '' }); } catch (e) { box.replaceChildren(h('p', { class: 'hint' }, e.message)); return; }
            const others = r.sessions.filter((s) => !s.current && (!all || s.userId === r.sessions.find((x) => x.current)?.userId));
            box.replaceChildren(
                h('div', { class: 'pb-sess-tools' },
                    h('span', { class: 'hint' }, r.sessions.length + (r.sessions.length === 1 ? ' aktive Sitzung' : ' aktive Sitzungen') + (all ? ' (alle Zugänge)' : '')),
                    r.admin ? h('label', { class: 'pb-switch' }, h('input', { type: 'checkbox', checked: all, onchange: (e) => { all = e.target.checked; load(); } }), h('span', { class: 'pb-switch-ui' }), h('span', null, 'Alle Zugänge zeigen')) : null,
                    others.length ? btn('Alle anderen abmelden', 'logout', async () => {
                        if (!(await confirmBox('Alle anderen Geräte dieses Zugangs abmelden? Du bleibst hier angemeldet.', 'Abmelden', true))) return;
                        try { const x = await api('sessions_revoke', { body: {} }); toast(x.ended + ' Sitzung' + (x.ended === 1 ? '' : 'en') + ' beendet'); load(); } catch (e) { toast(e.message, 'err'); }
                    }, 'btn-ghost pb-sm') : null),
                h('div', { class: 'pb-sess-list' }, r.sessions.map((s) => h('div', { class: 'pb-sess-row' + (s.current ? ' is-current' : '') },
                    h('span', { class: 'pb-bk-ico' }, icon(/iOS|Android/.test(uaDevice(s.agent)) ? 'phone' : 'grid')),
                    h('div', { class: 'pb-bk-info' },
                        h('b', null, uaDevice(s.agent), all ? ' · ' + s.user : '', s.current ? h('span', { class: 'pb-role is-admin' }, 'Dieses Gerät') : null),
                        h('span', { class: 'hint' }, ipLabel(s.ip) + ' · aktiv ' + relTime(s.seen) + ' · angemeldet ' + whenFull(s.created))),
                    s.current ? null : iconBtn('logout', 'Diese Sitzung beenden (Gerät wird abgemeldet)', async () => {
                        try { await api('session_revoke', { body: { id: s.id } }); toast('Sitzung beendet'); load(); } catch (e) { toast(e.message, 'err'); }
                    }, 'is-danger')))),
                h('p', { class: 'hint' }, 'Eine Sitzung endet nach 4 Stunden ohne Aktivität automatisch. Nach einer Passwortänderung werden alle anderen Geräte abgemeldet.'));
        }
        load();
        return box;
    }

    /* Einstellungen → E-Mail-Versand: Warteschlange (inc/mailer.php) – ansehen, erneut senden, löschen */
    function mailPanel() {
        const wrap = h('div', { class: 'pb-mailq' }, h('div', { class: 'pb-loading' }, 'E-Mails werden geladen …'));
        let filter = '';
        const ST = { sent: ['Versendet', 'ok'], failed: ['Neuer Versuch geplant', 'plan'], sending: ['Wird gesendet', 'plan'], dead: ['Aufgegeben', 'err'], pending: ['Wartet', 'draft'] };
        async function load() {
            let r;
            try { r = await api('mail_queue', { query: filter ? '&status=' + filter : '' }); } catch (e) { wrap.replaceChildren(h('p', { class: 'hint' }, e.message)); return; }
            const c = r.counts;
            wrap.replaceChildren(
                !r.smtp ? h('div', { class: 'notice' }, icon('mail'), h('div', null, h('p', null, 'Kein SMTP-Zugang in der .env (MAIL_HOST) – Mails gehen über die mail()-Funktion des Servers.'))) : null,
                h('div', { class: 'pb-log-sum' },
                    h('div', { class: 'pb-log-stat' }, h('b', null, String(c.sent)), h('span', null, 'Versendet')),
                    h('div', { class: 'pb-log-stat' + (c.failed ? ' is-warn' : '') }, h('b', null, String(c.failed)), h('span', null, 'Neuer Versuch geplant')),
                    h('div', { class: 'pb-log-stat' + (c.dead ? ' is-warn' : '') }, h('b', null, String(c.dead)), h('span', null, 'Aufgegeben'))),
                h('div', { class: 'pb-tools' },
                    h('div', { class: 'pb-filter', role: 'group', 'aria-label': 'Status' }, [['', 'Alle'], ['sent', 'Versendet'], ['failed', 'Geplant'], ['dead', 'Aufgegeben']].map(([k, l]) =>
                        h('button', { type: 'button', class: filter === k ? 'is-active' : '', onclick: () => { filter = k; load(); } }, l))),
                    c.failed + c.dead ? btn('Fehlgeschlagene jetzt senden', 'mail', async () => {
                        try { const x = await api('mail_retry', { body: { all: true } }); toast(x.sent + ' von ' + x.tried + ' versendet', x.sent === x.tried ? 'ok' : 'err'); load(); } catch (e) { toast(e.message, 'err'); }
                    }, 'btn-ghost pb-sm') : null),
                r.mails.length ? h('div', { class: 'pb-plist' }, r.mails.map((m) => h('div', { class: 'pb-prow' },
                    h('span', { class: 'pb-row-ico' }, icon('mail')),
                    h('span', { class: 'pb-row-txt' }, h('b', null, m.subject || '(ohne Betreff)'),
                        h('small', null, 'An ' + m.to + ' · ' + whenFull(m.created) + (m.attempts > 1 ? ' · ' + m.attempts + ' Versuche' : '') + (m.error && m.status !== 'sent' ? ' · Fehler: ' + m.error : '') + (m.next && m.status === 'failed' ? ' · nächster Versuch ' + whenFull(m.next) : ''))),
                    h('span', { class: 'pb-pill is-' + (ST[m.status] || ST.pending)[1] }, (ST[m.status] || ST.pending)[0]),
                    h('span', { class: 'pb-prow-actions' },
                        iconBtn('eye', 'Inhalt ansehen', async () => {
                            try {
                                const v = await api('mail_view', { query: '&id=' + m.id });
                                modal(v.subject || 'E-Mail', h('div', { class: 'pb-form' }, h('p', { class: 'hint' }, 'An: ' + v.to + (v.html ? ' · mit HTML-Fassung' : '')), h('div', { class: 'pb-msg-text' }, v.text)), [btn('Schließen', null, () => document.querySelector('.pb-backdrop').remove())]);
                            } catch (e) { toast(e.message, 'err'); }
                        }),
                        m.status !== 'sent' ? iconBtn('undo', 'Jetzt erneut senden', async () => {
                            try { const x = await api('mail_retry', { body: { id: m.id } }); toast(x.sent ? 'Versendet' : 'Wieder fehlgeschlagen', x.sent ? 'ok' : 'err'); load(); } catch (e) { toast(e.message, 'err'); }
                        }) : null,
                        iconBtn('trash', 'Aus der Liste löschen', async () => {
                            if (!(await confirmBox('Diese E-Mail aus der Warteschlange löschen?' + (m.status !== 'sent' ? ' Sie wird dann nicht mehr versendet.' : ''), 'Löschen', true))) return;
                            try { await api('mail_delete', { body: { id: m.id } }); load(); } catch (e) { toast(e.message, 'err'); }
                        }, 'is-danger'))))) : h('p', { class: 'pb-cmd-empty' }, 'Keine E-Mails in dieser Ansicht.'),
                h('p', { class: 'hint' }, 'Jede E-Mail der Website (Kontaktformular, Bestätigungen, Benachrichtigungen) landet hier. Klappt der Versand nicht, wird es automatisch erneut versucht – nach 5, 15, 45 Minuten, 2 und 6 Stunden. Aufbewahrung: Einstellungen → Datenschutz.'));
        }
        load();
        return wrap;
    }

    /* ---------- Schnittstellen: API (inc/publicapi.php) und Webhooks (inc/webhooks.php) – nur Administratoren ---------- */
    const integSwitch = (checked, title, sub, onchange) => h('label', { class: 'pb-switch pb-opt' },
        h('input', { type: 'checkbox', checked: !!checked, onchange }), h('span', { class: 'pb-switch-ui' }),
        h('span', { class: 'pb-opt-txt' }, h('b', null, title), sub ? h('small', null, sub) : null));
    const integChecks = (opts, sel) => {   // Häkchen-Liste → { set, el }
        const set = new Set(sel || []);
        return { set, el: h('div', { class: 'pb-integ-checks' }, Object.entries(opts).map(([k, l]) => h('label', { class: 'pb-integ-check' },
            h('input', { type: 'checkbox', checked: set.has(k), onchange: (e) => { if (e.target.checked) set.add(k); else set.delete(k); } }), h('span', null, l)))) };
    };
    // Webhook-Ereignisse gruppiert (Blog · Seiten · Anfragen) mit kurzer Beschriftung und Erklärung
    const WH_GROUPS = [
        ['Blog', { 'post.published': ['Online gegangen', 'Wenn ein Beitrag online geht – auch ein geplanter zu seinem Zeitpunkt.'],
            'post.draft': ['Als Entwurf gespeichert', 'Einmal, wenn ein Beitrag zum Entwurf wird (neu angelegt oder von „Online“ zurückgestellt) – nicht bei jedem Speichern.'],
            'post.scheduled': ['Geplant', 'Wenn ein Beitrag online geschaltet wird, aber ein Datum in der Zukunft hat (erneut nur bei neuem Datum).'],
            'post.updated': ['Online-Beitrag geändert', 'Wenn ein schon veröffentlichter Beitrag erneut gespeichert wird – höchstens alle 15 Minuten je Beitrag.'] }],
        ['Seiten', { 'page.published': ['Seite online gegangen', 'Wenn eine Seite (ohne Passwort) online geht – auch geplante zum Zeitpunkt.'] }],
        ['Anfragen', { 'contact.received': ['Neue Kontaktanfrage', 'Über das Kontaktformular.'], 'booking.received': ['Neue Terminanfrage', 'Über den Baustein „Termin-Anfrage“.'] }],
    ];
    const integEventChecks = (all, sel) => {
        const set = new Set(sel || []);
        const known = new Set(WH_GROUPS.flatMap(([, ev]) => Object.keys(ev)));
        const groups = WH_GROUPS.concat([['Weitere', Object.fromEntries(Object.keys(all).filter((k) => !known.has(k)).map((k) => [k, [all[k], '']]))]])
            .filter(([, ev]) => Object.keys(ev).some((k) => k in all));
        return { set, el: h('div', { class: 'pb-integ-groups' }, groups.map(([title, ev]) => h('div', { class: 'pb-integ-group' },
            h('span', { class: 'pb-integ-gtitle' }, title),
            h('div', { class: 'pb-integ-checks' }, Object.entries(ev).filter(([k]) => k in all).map(([k, [label, tip]]) => h('label', { class: 'pb-integ-check', title: tip || null },
                h('input', { type: 'checkbox', checked: set.has(k), onchange: (e) => { if (e.target.checked) set.add(k); else set.delete(k); } }),
                h('span', null, label), tip ? h('i', { class: 'pb-tri-tip', 'aria-hidden': 'true' }, 'i') : null)))))) };
    };
    const copyBtn = (text, label) => btn(label || 'Kopieren', 'copy', async () => { try { await navigator.clipboard.writeText(text); toast('Kopiert'); } catch (e) { prompt('Zum Kopieren:', text); } }, 'btn-ghost pb-sm');
    const closeTop = () => { const b = document.querySelectorAll('.pb-backdrop'); if (b.length) b[b.length - 1].remove(); };

    /* Einstellungen → API: an/aus, Schlüssel anlegen (nur einmal sichtbar), Rechte je Schlüssel, sperren, löschen */
    function apiPanel() {
        const wrap = h('div', { class: 'pb-integ' }, h('div', { class: 'pb-loading' }, 'API wird geladen …'));
        let A = null;
        async function call(action, body, msg) {
            try { const r = await api(action, { body }); if (r.api) A = r.api; draw(); if (msg) toast(msg); return r; } catch (e) { toast(e.message, 'err'); return null; }
        }
        function keyDialog(k) {   // k = null: neuer Schlüssel
            const name = h('input', { class: 'input', type: 'text', maxlength: '60', value: k ? k.name : '', placeholder: 'z. B. Homepage-Widget, Make, Discord-Bot' });
            const sc = integChecks(A.scopes, k ? k.scopes : ['posts', 'events']);
            const m = modal(k ? 'Schlüssel bearbeiten' : 'Neuer API-Schlüssel', h('div', { class: 'pb-form' },
                h('div', { class: 'field' }, h('label', { class: 'label' }, 'Name (wofür ist der Schlüssel?)'), name),
                h('div', { class: 'field' }, h('span', { class: 'label' }, 'Darf abrufen'), sc.el)), [
                btn('Abbrechen', null, () => m.close()),
                btn(k ? 'Speichern' : 'Schlüssel erzeugen', 'check', async () => {
                    if (k) { if (await call('api_key_update', { id: k.id, name: name.value, scopes: [...sc.set] }, 'Gespeichert')) m.close(); return; }
                    const r = await call('api_key_create', { name: name.value, scopes: [...sc.set] });
                    if (!r) return;
                    m.close();
                    const inp = h('input', { class: 'input mono', type: 'text', readonly: true, value: r.secretKey, onfocus: (e) => e.target.select() });
                    modal('Dein neuer API-Schlüssel', h('div', { class: 'pb-form' },
                        h('div', { class: 'notice' }, icon('lock'), h('div', null, h('p', null, h('b', null, 'Nur jetzt sichtbar. '), 'Kopiere den Schlüssel und bewahre ihn sicher auf – gespeichert wird nur eine Prüfsumme, er lässt sich später nicht mehr anzeigen.'))),
                        h('div', { class: 'pb-share-link' }, inp, copyBtn(r.secretKey)),
                        h('p', { class: 'hint' }, 'Mitschicken als Kopfzeile: Authorization: Bearer ' + r.secretKey.slice(0, 9) + '…')), [btn('Fertig', 'check', closeTop, 'btn-primary')]);
                }, 'btn-primary')]);
        }
        function draw() {
            const base = A.base, ex = 'curl -H "Authorization: Bearer DEIN_SCHLÜSSEL" ' + base + '/posts';
            wrap.replaceChildren(
                integSwitch(A.on, 'API eingeschaltet', 'Aus = jede Anfrage an /api/… bekommt „ausgeschaltet“. Die Schlüssel bleiben erhalten.', (e) => call('api_toggle', { on: e.target.checked }, e.target.checked ? 'API eingeschaltet' : 'API ausgeschaltet')),
                h('div', { class: 'pb-integ-box' },
                    h('span', { class: 'label' }, 'Adresse der API'), h('div', { class: 'pb-share-link' }, h('input', { class: 'input mono', readonly: true, value: base }), copyBtn(base)),
                    h('span', { class: 'label' }, 'Beispiel'), h('code', { class: 'pb-integ-code' }, ex),
                    h('p', { class: 'hint' }, 'Endpunkte: /posts · /posts/{adresse} · /events?upcoming=1 · /pages · /equipment · /press – Antworten als JSON, nur lesend, höchstens ' + A.rate + ' Abrufe pro Stunde und Schlüssel. Ausgegeben wird nur, was ohnehin öffentlich auf der Website steht.')),
                h('div', { class: 'pb-tools' }, h('b', null, 'API-Schlüssel (' + A.keys.length + ')'), btn('Neuer Schlüssel', 'plus', () => keyDialog(null), 'btn-primary pb-sm')),
                A.keys.length ? h('div', { class: 'pb-plist' }, A.keys.map((k) => h('div', { class: 'pb-prow' },
                    h('span', { class: 'pb-row-ico' }, icon('lock')),
                    h('span', { class: 'pb-row-txt' }, h('b', null, k.name),
                        h('small', null, k.prefix + '… · ' + (k.scopes.map((s) => A.scopes[s]).join(', ') || 'keine Bereiche') + ' · ' + (k.last ? 'zuletzt ' + whenFull(k.last.replace(' ', 'T') + ':00') : 'noch nie benutzt'))),
                    h('span', { class: 'pb-pill is-' + (k.active ? 'ok' : 'err') }, k.active ? 'Aktiv' : 'Gesperrt'),
                    h('span', { class: 'pb-prow-actions' },
                        iconBtn('pencil', 'Name und Rechte ändern', () => keyDialog(k)),
                        iconBtn(k.active ? 'lock' : 'check', k.active ? 'Sperren' : 'Wieder freigeben', () => call('api_key_update', { id: k.id, active: !k.active }, k.active ? 'Schlüssel gesperrt' : 'Schlüssel freigegeben')),
                        iconBtn('trash', 'Löschen', async () => {
                            if (await confirmBox('Schlüssel „' + k.name + '“ löschen? Programme, die ihn benutzen, bekommen danach keine Daten mehr. Das lässt sich nicht rückgängig machen.', 'Löschen', true)) call('api_key_delete', { id: k.id }, 'Schlüssel gelöscht');
                        }, 'is-danger'))))) : h('p', { class: 'pb-cmd-empty' }, 'Noch kein Schlüssel – ohne Schlüssel liefert die API nichts.'));
        }
        api('integrations').then((r) => { A = r.api; draw(); }, (e) => wrap.replaceChildren(h('p', { class: 'hint' }, e.message)));
        return wrap;
    }

    /* Einstellungen → Webhooks: Ereignisse an Discord (Nachricht) oder als JSON (mit Signatur) melden */
    function webhookPanel() {
        const wrap = h('div', { class: 'pb-integ' }, h('div', { class: 'pb-loading' }, 'Webhooks werden geladen …'));
        let W = null;
        const ST = { sent: ['Zugestellt', 'ok'], failed: ['Neuer Versuch geplant', 'plan'], pending: ['Wartet', 'draft'], sending: ['Wird gesendet', 'plan'], dead: ['Aufgegeben', 'err'] };
        async function call(action, body, msg) {
            try { const r = await api(action, { body }); Object.assign(W, r.webhooks ? { webhooks: r.webhooks } : {}, r.log ? { log: r.log } : {}); draw(); if (msg) toast(msg); return r; } catch (e) { toast(e.message, 'err'); return null; }
        }
        function hookDialog(w) {   // w = null: neuer Webhook
            let format = w ? w.format : 'discord';
            const name = h('input', { class: 'input', type: 'text', maxlength: '60', value: w ? w.name : '', placeholder: 'z. B. Discord #website' });
            // Klick ins Feld markiert alles → Einfügen ersetzt die alte Adresse statt sie zu verdoppeln
            const url = h('input', { class: 'input mono', type: 'url', value: w ? w.url : '', placeholder: 'https://discord.com/api/webhooks/…', onfocus: (e) => e.target.select() });
            const ev = integEventChecks(W.events, w ? w.events : ['post.published', 'contact.received', 'booking.received']);
            let details = w ? !!w.details : false, active = w ? !!w.active : true, newSecret = false;
            const fmtHint = h('p', { class: 'hint' });
            const secretBox = h('div');
            const seg = h('div', { class: 'pb-seg pb-seg-wide', role: 'group', 'aria-label': 'Format' });
            const setFmt = (f) => {
                format = f;
                seg.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b.dataset.f === f));
                url.placeholder = f === 'discord' ? 'https://discord.com/api/webhooks/…' : 'https://hook.eu1.make.com/…';
                fmtHint.textContent = f === 'discord' ? 'In Discord: Kanal → Einstellungen → Integrationen → Webhooks → „Neuer Webhook“ → „Webhook-URL kopieren“.'
                    : 'Für Make, Zapier, n8n, eigene Programme: JSON mit event, label, time, site und data. Jede Sendung trägt die Kopfzeile X-SP-Signature (HMAC-SHA256 des Inhalts mit dem Geheimnis unten).';
                secretBox.replaceChildren(f === 'json' && w ? h('div', { class: 'field' }, h('span', { class: 'label' }, 'Geheimnis für die Signatur'),
                    h('div', { class: 'pb-share-link' }, h('input', { class: 'input mono', readonly: true, value: w.secret }), copyBtn(w.secret)),
                    integSwitch(false, 'Neues Geheimnis erzeugen', 'Das alte gilt danach nicht mehr.', (e) => { newSecret = e.target.checked; })) : f === 'json' ? h('p', { class: 'hint' }, 'Das Geheimnis für die Signatur wird beim Speichern erzeugt und erscheint danach hier.') : null);
            };
            seg.append(h('button', { type: 'button', 'data-f': 'discord', onclick: () => setFmt('discord') }, 'Discord'), h('button', { type: 'button', 'data-f': 'json', onclick: () => setFmt('json') }, 'JSON (allgemein)'));
            setFmt(format);
            const m = modal(w ? 'Webhook bearbeiten' : 'Neuer Webhook', h('div', { class: 'pb-form' },
                h('div', { class: 'field' }, h('label', { class: 'label' }, 'Name'), name),
                h('div', { class: 'field' }, h('span', { class: 'label' }, 'Format'), seg, fmtHint),
                h('div', { class: 'field' }, h('label', { class: 'label' }, 'Webhook-Adresse'), url, h('span', { class: 'hint' }, 'Nur https://. Die Adresse ist geheim – wer sie kennt, kann in den Kanal schreiben.')),
                h('div', { class: 'field' }, h('span', { class: 'label' }, 'Melden bei'), ev.el),
                integSwitch(details, 'Personenbezogene Inhalte mitsenden', 'Name, E-Mail und Nachricht. Aus = nur Art des Ereignisses und Link in die Verwaltung (empfohlen – sonst landen personenbezogene Daten beim fremden Dienst).', (e) => { details = e.target.checked; }),
                integSwitch(active, 'Aktiv', 'Aus = pausiert, nichts wird gesendet.', (e) => { active = e.target.checked; }),
                secretBox), [
                btn('Abbrechen', null, () => m.close()),
                btn('Speichern', 'check', async () => {
                    const r = await call('webhook_save', { id: w ? w.id : '', name: name.value, hookUrl: url.value.replace(/\s+/g, ''), format, events: [...ev.set], details, active, newSecret }, 'Webhook gespeichert');
                    if (r) m.close();
                }, 'btn-primary')], { cls: 'pb-modal-wide' });
        }
        function draw() {
            const evShort = (list) => list.map((e) => W.events[e]).join(', ');
            wrap.replaceChildren(
                h('p', { class: 'hint' }, 'Meldet Ereignisse der Website automatisch weiter – z. B. jeden neuen Blogbeitrag in einen Discord-Kanal oder jede Anfrage an Make/Zapier. Gesendet wird im Hintergrund; klappt es nicht, wird es erneut versucht (nach 1, 5, 15, 60 Minuten und 6 Stunden).'),
                h('div', { class: 'pb-tools' }, h('b', null, 'Webhooks (' + W.webhooks.length + ')'), btn('Neuer Webhook', 'plus', () => hookDialog(null), 'btn-primary pb-sm')),
                W.webhooks.length ? h('div', { class: 'pb-plist' }, W.webhooks.map((w) => h('div', { class: 'pb-prow' },
                    h('span', { class: 'pb-row-ico' }, icon('bolt')),
                    h('span', { class: 'pb-row-txt' }, h('b', null, w.name),
                        h('small', null, (w.format === 'discord' ? 'Discord' : 'JSON') + ' · ' + evShort(w.events) + (w.details ? ' · mit personenbezogenen Inhalten' : '')),
                        h('small', null, w.stats.sent + ' zugestellt' + (w.stats.failed ? ' · ' + w.stats.failed + ' ausstehend' : '') + (w.stats.dead ? ' · ' + w.stats.dead + ' aufgegeben' : '') + (w.stats.last ? ' · zuletzt ' + whenFull(w.stats.last.replace(' ', 'T')) : ''))),
                    w.urlOk === false ? h('span', { class: 'pb-pill is-err', title: 'Die gespeicherte Adresse ist ungültig (z. B. doppelt eingefügt) – Bearbeiten, Feld leeren, Adresse einmal einfügen.' }, 'Adresse ungültig')
                        : h('span', { class: 'pb-pill is-' + (w.active ? 'ok' : 'draft') }, w.active ? 'Aktiv' : 'Pausiert'),
                    h('span', { class: 'pb-prow-actions' },
                        iconBtn('bolt', 'Testnachricht senden', async () => {
                            const r = await call('webhook_test', { id: w.id });
                            if (r && r.result) toast(r.result.status === 'sent' ? 'Testnachricht zugestellt' : 'Fehlgeschlagen: ' + (r.result.error || 'HTTP ' + r.result.code), r.result.status === 'sent' ? 'ok' : 'err');
                        }),
                        iconBtn('pencil', 'Bearbeiten', () => hookDialog(w)),
                        iconBtn('trash', 'Löschen', async () => {
                            if (await confirmBox('Webhook „' + w.name + '“ löschen? Es wird dann nichts mehr dorthin gemeldet.', 'Löschen', true)) call('webhook_delete', { id: w.id }, 'Webhook gelöscht');
                        }, 'is-danger'))))) : h('p', { class: 'pb-cmd-empty' }, 'Noch kein Webhook.'),
                W.log.length ? h('div', { class: 'pb-integ-log' }, h('b', null, 'Letzte Zustellungen'),
                    h('div', { class: 'pb-plist' }, W.log.map((l) => h('div', { class: 'pb-prow' },
                        h('span', { class: 'pb-row-txt' }, h('b', null, l.label + ' → ' + l.hook),
                            h('small', null, whenFull(l.created.replace(' ', 'T')) + (l.img ? ' · mit Bild' : ' · ohne Bild') + (l.attempts > 1 ? ' · ' + l.attempts + ' Versuche' : '') + (l.code ? ' · HTTP ' + l.code : '') + (l.error && l.status !== 'sent' ? ' · ' + l.error : '') + (l.next && l.status === 'failed' ? ' · nächster Versuch ' + whenFull(l.next.replace(' ', 'T')) : ''))),
                        h('span', { class: 'pb-pill is-' + (ST[l.status] || ST.pending)[1] }, (ST[l.status] || ST.pending)[0]),
                        ['failed', 'dead'].includes(l.status) ? h('span', { class: 'pb-prow-actions' }, iconBtn('redo', 'Erneut senden (mit der aktuellen Adresse des Webhooks)', async () => {
                            const r = await call('webhook_retry', { id: l.id });
                            if (r && r.result) toast(r.result.status === 'sent' ? 'Zugestellt' : 'Wieder fehlgeschlagen: ' + (r.result.error || 'HTTP ' + r.result.code), r.result.status === 'sent' ? 'ok' : 'err');
                        })) : null)))) : null);
        }
        api('integrations').then((r) => { W = { webhooks: r.webhooks, events: r.events, log: r.log }; draw(); }, (e) => wrap.replaceChildren(h('p', { class: 'hint' }, e.message)));
        return wrap;
    }

    /* Einstellungen → Änderungsprotokoll (inc/ops.php): wer hat wann was geändert – Filter nach Bereich, Benutzer, Suche */
    function auditPanel() {
        const wrap = h('div', { class: 'pb-audit' });
        const st = { area: '', user: 0, q: '', limit: 100 };
        const list = h('div', { class: 'pb-audit-list' }, h('div', { class: 'pb-loading' }, 'Protokoll wird geladen …'));
        const tools = h('div', { class: 'pb-tools' });
        let meta = null;
        const reload = debounce(() => load(), 300);
        async function load() {
            let r;
            try { r = await api('audit', { query: '&limit=' + st.limit + '&area=' + encodeURIComponent(st.area) + '&user=' + st.user + '&q=' + encodeURIComponent(st.q) }); } catch (e) { list.replaceChildren(h('p', { class: 'hint' }, e.message)); return; }
            if (!meta) {
                meta = r;
                tools.replaceChildren(
                    h('input', { class: 'input pb-psearch', type: 'search', placeholder: 'Suchen (Seite, Datei, Benutzer …)', 'aria-label': 'Protokoll durchsuchen', oninput: (e) => { st.q = e.target.value; reload(); } }),
                    h('select', { class: 'select pb-sm', 'aria-label': 'Bereich', onchange: (e) => { st.area = e.target.value; load(); } }, h('option', { value: '' }, 'Alle Bereiche'), Object.entries(r.areas).map(([k, l]) => h('option', { value: k }, l))),
                    h('select', { class: 'select pb-sm', 'aria-label': 'Benutzer', onchange: (e) => { st.user = +e.target.value; load(); } }, h('option', { value: '0' }, 'Alle Benutzer'), r.users.map((u) => h('option', { value: String(u.id) }, u.name))));
            }
            let lastDay = '';
            const rows = [];
            r.entries.forEach((e) => {
                const day = new Date(e.time.replace(' ', 'T')).toLocaleDateString('de-DE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
                if (day !== lastDay) { rows.push(h('div', { class: 'pb-audit-day' }, day)); lastDay = day; }
                const det = e.detail ? Object.entries(e.detail).map(([k, v]) => k + ': ' + (typeof v === 'boolean' ? (v ? 'ja' : 'nein') : v)).join(' · ') : '';
                rows.push(h('div', { class: 'pb-audit-row is-' + e.area },
                    h('span', { class: 'pb-audit-time mono' }, e.time.slice(11, 16)),
                    h('div', { class: 'pb-audit-main' },
                        h('b', null, e.label, e.target ? h('span', { class: 'pb-audit-target' }, ' · ' + e.target) : null),
                        h('small', null, e.user + ' · ' + e.areaLabel + (e.ip ? ' · ' + ipLabel(e.ip) : '') + (det ? ' · ' + det : '')))));
            });
            list.replaceChildren(...(rows.length ? rows : [h('p', { class: 'pb-cmd-empty' }, st.q || st.area || st.user ? 'Keine Einträge für diese Auswahl.' : 'Noch keine Einträge – Änderungen erscheinen hier ab sofort.')]),
                r.entries.length >= st.limit && st.limit < 500 ? btn('Ältere anzeigen', 'down', () => { st.limit = Math.min(500, st.limit + 100); load(); }, 'btn-ghost pb-sm pb-log-more') : null);
        }
        load();
        wrap.append(tools, list, h('p', { class: 'hint' }, 'Protokolliert werden alle erfolgreichen Änderungen in Verwaltung und Pagebuilder sowie An- und Abmeldungen. Passwörter und Texte werden nie gespeichert. Aufbewahrung: Einstellungen → Datenschutz.'));
        return wrap;
    }

    /* System → Live-Zugriffe (inc/live.php): Konsole mit allen Zugriffen in Echtzeit – fragt alle 2 Sekunden nach neuen Einträgen */
    function livePanel() {
        const MAX = 600;                         // so viele Zeilen bleiben in der Ansicht
        const st = { rows: [], last: 0, loaded: false, paused: false, kinds: new Set(), bots: false, own: false, scans: false, q: '', open: new Set(), on: true, timer: 0, busy: false, fails: 0 };
        const wrap = h('div', { class: 'pb-lz' });
        const stats = h('div', { class: 'pb-mc-stats pb-lz-stats' });
        const chips = h('div', { class: 'pb-log-filter' });
        const list = h('div', { class: 'pb-lz-list mono', role: 'log', 'aria-live': 'off' }, h('div', { class: 'pb-loading' }, 'Zugriffe werden geladen …'));
        const dot = h('span', { class: 'pb-lz-dot' });
        const stateTxt = h('span', null, 'Verbinde …');
        let kinds = {};
        const KIND_CLS = { page: 'page', error: 'err', scan: 'scan', img: 'img', auth: 'auth', cust: 'cust' };
        // Scanner-Abrufe (inc/live.php → LIVE_SCANS) sind Fehler mit „Scan · …“ – eigene Art in Ansicht und Filter
        const isScan = (r) => r.kind === 'error' && (r.info || '').startsWith('Scan · ');
        const kindOf = (r) => (isScan(r) ? 'scan' : r.kind);
        const uaLabel = (ua) => {
            if (!ua) return 'ohne Kennung';
            const bot = [[/Googlebot|Google-InspectionTool|Storebot-Google|GoogleOther/i, 'Googlebot'], [/bingbot|BingPreview|msnbot/i, 'Bingbot'], [/Applebot/i, 'Applebot'], [/YandexBot|YandexImages/i, 'Yandex'],
                [/facebookexternalhit|meta-externalagent|Facebot/i, 'Facebook'], [/WhatsApp/i, 'WhatsApp'], [/Discordbot/i, 'Discord'], [/TelegramBot/i, 'Telegram'], [/Twitterbot/i, 'X/Twitter'], [/LinkedInBot/i, 'LinkedIn'],
                [/Pinterest/i, 'Pinterest'], [/AhrefsBot/i, 'Ahrefs'], [/SemrushBot/i, 'Semrush'], [/GPTBot|ChatGPT|OAI-SearchBot/i, 'OpenAI'], [/ClaudeBot|Claude-/i, 'Claude'], [/PerplexityBot/i, 'Perplexity'],
                [/curl|wget|python|go-http|java\/|okhttp|axios|node-fetch|libwww|scrapy|httpclient/i, 'Skript'], [/HeadlessChrome|puppeteer|playwright/i, 'Automatischer Browser'], [/bot|crawl|spider|slurp/i, 'Bot']].find(([re]) => re.test(ua));
            if (bot) return bot[1];
            const br = [[/Edg\//, 'Edge'], [/OPR\/|Opera/, 'Opera'], [/SamsungBrowser/, 'Samsung'], [/Firefox\/|FxiOS/, 'Firefox'], [/Chrome\/|CriOS/, 'Chrome'], [/Safari\//, 'Safari']].find(([re]) => re.test(ua));
            const os = [[/iPhone/, 'iPhone'], [/iPad/, 'iPad'], [/Android/, 'Android'], [/Windows/, 'Windows'], [/Mac OS X|Macintosh/, 'Mac'], [/Linux/, 'Linux']].find(([re]) => re.test(ua));
            return (br ? br[1] : 'Browser') + (os ? ' · ' + os[1] : '');
        };
        const time = (t) => new Date(t * 1000).toLocaleTimeString('de-DE');
        const visible = (r) => (!st.kinds.size || st.kinds.has(kindOf(r))) && !(st.bots && r.bot) && !(st.own && r.info === 'angemeldeter Bearbeiter') && !(st.scans && isScan(r))
            && (!st.q || [r.path, r.host, r.info, r.ref, r.ua, r.ip, r.vid, String(r.status)].join(' ').toLowerCase().includes(st.q));
        const rowEl = (r, fresh) => {
            const open = st.open.has(r.id);
            const bad = r.status >= 400;
            const el = h('div', { class: 'pb-lz-row is-' + (KIND_CLS[kindOf(r)] || 'page') + (bad ? ' is-bad' : '') + (r.bot ? ' is-bot' : '') + (fresh ? ' is-new' : '') + (open ? ' is-open' : ''),
                onclick: () => { if (st.open.has(r.id)) st.open.delete(r.id); else st.open.add(r.id); el.replaceWith(rowEl(r, false)); } },
                h('span', { class: 'pb-lz-t' }, time(r.t)),
                h('span', { class: 'pb-lz-k' }, (kinds[kindOf(r)] || r.kind).split(' ')[0]),
                h('span', { class: 'pb-lz-s' }, String(r.status)),
                h('span', { class: 'pb-lz-p', title: r.path }, (r.method !== 'GET' ? r.method + ' ' : '') + (r.host ? r.host : '') + r.path,
                    r.info ? h('em', null, ' ' + r.info) : null),
                h('span', { class: 'pb-lz-w', title: r.ua }, uaLabel(r.ua) + (r.ref && r.ref !== 'intern' ? ' · von ' + r.ref : '')),
                h('span', { class: 'pb-lz-v', title: 'Besucherkennung (wechselt täglich) · IP gekürzt' }, '#' + r.vid.slice(0, 4)),
                h('span', { class: 'pb-lz-ms' }, r.ms != null && r.kind === 'page' ? r.ms + ' ms' : ''));
            if (open) el.append(h('div', { class: 'pb-lz-more' },
                h('div', null, h('b', null, 'Adresse '), (r.host || '') + r.path), r.info ? h('div', null, h('b', null, 'Info '), r.info) : null,
                h('div', null, h('b', null, 'Herkunft '), r.ref === 'intern' ? 'Klick auf der eigenen Website' : (r.ref || 'direkt / unbekannt')),
                h('div', null, h('b', null, 'Kennung '), r.ua || '–'),
                h('div', null, h('b', null, 'IP (gekürzt) '), r.ip || '–', h('b', null, '   Besucher '), '#' + r.vid, h('b', null, '   Zeit '), new Date(r.t * 1000).toLocaleString('de-DE')),
                h('div', { class: 'pb-lz-acts' }, btn('Nur dieser Besucher', 'user', (e) => { e.stopPropagation(); search.value = r.vid; st.q = r.vid; paint(); }, 'btn-ghost pb-sm'))));
            return el;
        };
        const paint = (freshIds) => {
            const rows = st.rows.filter(visible);
            list.replaceChildren(...(rows.length ? rows.map((r) => rowEl(r, freshIds && freshIds.has(r.id)))
                : [h('div', { class: 'pb-lz-empty' }, st.rows.length ? 'Keine Zugriffe für diese Auswahl.' : (st.on ? 'Noch keine Zugriffe – öffne die Website in einem anderen Fenster, dann erscheinen sie hier sofort.' : 'Die Aufzeichnung ist ausgeschaltet.'))]));
        };
        const paintChips = () => chips.replaceChildren(...[['', 'Alle'], ...Object.entries(kinds)].map(([k, l]) =>
            h('button', { type: 'button', class: (k ? st.kinds.has(k) : !st.kinds.size) ? 'is-active' : '', onclick: () => { if (!k) st.kinds.clear(); else if (st.kinds.has(k)) st.kinds.delete(k); else st.kinds.add(k); paintChips(); paint(); } }, l)));
        const stat = (num, label, cls) => h('div', { class: 'pb-mc-stat ' + (cls || '') }, h('b', null, String(num || 0)), h('span', null, label));
        const paintStats = (s) => stats.replaceChildren(
            stat(s.active, 'gerade aktiv (5 Min.)', s.active ? 'is-ok' : ''), stat(s.pages1h, 'Seitenaufrufe (1 Std.)'), stat(s.visitors24, 'Besucher (24 Std.)'),
            stat(s.pages24, 'Seitenaufrufe (24 Std.)'), stat(s.errors24, 'Fehler ohne Scans (24 Std.)', s.errors24 ? 'is-warn' : ''),
            stat(s.scans24, 'Scans (24 Std.) · ' + (s.scanIps24 || 0) + ' Absender'), stat(s.img24, 'gesperrte Bilder (24 Std.)'),
            stat(s.authfail24, 'fehlgeschl. Anmeldungen', s.authfail24 ? 'is-warn' : ''), stat(s.bots24, 'Bot-Abrufe (24 Std.)'));
        const setState = () => {
            const live = st.on && !st.paused && st.fails < 3;
            dot.className = 'pb-lz-dot' + (live ? ' is-live' : '') + (st.fails >= 3 ? ' is-err' : '');
            stateTxt.textContent = !st.on ? 'Aufzeichnung aus' : st.fails >= 3 ? 'Keine Verbindung – neuer Versuch …' : st.paused ? 'Pausiert' : 'Live';
            pauseBtn.querySelector('span').textContent = st.paused ? 'Weiter' : 'Pause';
        };
        async function poll() {
            clearTimeout(st.timer);
            if (!wrap.isConnected && st.loaded) return;   // Bereich verlassen → aufhören
            if (!st.paused && !st.busy && document.visibilityState === 'visible') {
                st.busy = true;
                try {
                    const first = !st.loaded;
                    const r = await api('live', { query: '&after=' + st.last + (first ? '&limit=300' : '') });
                    st.fails = 0; st.loaded = true;
                    kinds = Object.assign({}, r.kinds); st.on = r.on;
                    // „Scan“ als eigene Art direkt hinter „Fehler“ (nur in der Ansicht – gespeichert wird es als Fehler)
                    kinds = Object.fromEntries(Object.entries(kinds).flatMap(([k, l]) => (k === 'error' ? [[k, l], ['scan', 'Scan']] : [[k, l]])));
                    if (!chips.childNodes.length) paintChips();
                    paintStats(r.stats);
                    if (r.rows.length || first) {
                        const fresh = new Set(first ? [] : r.rows.map((x) => x.id));
                        st.rows = r.rows.concat(st.rows).slice(0, MAX);
                        if (r.rows.length) st.last = Math.max(st.last, r.rows[0].id);   // neueste zuerst
                        const sel = window.getSelection && String(window.getSelection());
                        if (!sel) paint(fresh);          // beim Markieren von Text nicht neu zeichnen
                    }
                } catch (e) { st.fails++; if (st.fails === 3) toast(e.message, 'err'); }
                st.busy = false;
                setState();
            }
            clearTimeout(st.timer);   // nie zwei Abfrage-Schleifen (Sichtbarkeits-Wechsel ruft poll() zusätzlich auf)
            st.timer = setTimeout(poll, st.fails ? 5000 : 2000);
        }
        const pauseBtn = btn('Pause', 'clock', () => { st.paused = !st.paused; setState(); if (!st.paused) poll(); }, 'btn-ghost pb-sm');
        const search = h('input', { class: 'input pb-psearch', type: 'search', placeholder: 'Filtern (Adresse, Besucher #, Kennung, Status …)', 'aria-label': 'Zugriffe filtern',
            oninput: (e) => { st.q = e.target.value.trim().toLowerCase().replace(/^#/, ''); paint(); } });
        const sw = (label, key) => h('label', { class: 'pb-switch' }, h('input', { type: 'checkbox', onchange: (e) => { st[key] = e.target.checked; paint(); } }), h('span', { class: 'pb-switch-ui' }), h('span', null, label));
        const recSw = h('input', { type: 'checkbox', checked: true, onchange: async (e) => {
            try { const r = await api('live_toggle', { body: { on: e.target.checked } }); st.on = r.on; toast(r.on ? 'Aufzeichnung eingeschaltet' : 'Aufzeichnung ausgeschaltet – es wird nichts mehr gespeichert'); setState(); paint(); }
            catch (err) { e.target.checked = !e.target.checked; toast(err.message, 'err'); }
        } });
        const onVis = () => { if (!wrap.isConnected) { document.removeEventListener('visibilitychange', onVis); return; } if (document.visibilityState === 'visible') poll(); };
        document.addEventListener('visibilitychange', onVis);
        wrap.append(
            h('div', { class: 'pb-lz-head' }, h('div', { class: 'pb-lz-state' }, dot, stateTxt), pauseBtn,
                h('label', { class: 'pb-switch pb-lz-rec' }, recSw, h('span', { class: 'pb-switch-ui' }), h('span', null, 'Aufzeichnen')),
                btn('Leeren', 'trash', async () => {
                    if (!(await confirmBox('Alle Live-Zugriffe der letzten 24 Stunden löschen?', 'Leeren', true))) return;
                    try { const r = await api('live_clear', { body: {} }); st.rows = []; paintStats(r.stats); paint(); toast('Geleert'); } catch (e) { toast(e.message, 'err'); }
                }, 'btn-ghost pb-sm')),
            stats,
            h('div', { class: 'pb-tools pb-lz-tools' }, search, sw('Bots ausblenden', 'bots'), sw('Scans ausblenden', 'scans'), sw('Eigene Aufrufe ausblenden', 'own')),
            chips, list,
            h('p', { class: 'hint' }, 'Zeile anklicken für Details. Gespeichert werden Adresse (ohne Abfrageteil), Status, Herkunfts-Domain, Browser-Kennung, IP gekürzt (letzter Block 0) und eine täglich wechselnde Besucherkennung – höchstens 24 Stunden. Verwaltung, Bilder und Dateien der Website selbst erscheinen nicht, nur gesperrte Bilder und echte Downloads. Bitte in der Datenschutzerklärung erwähnen.'));
        poll();
        // Zustand des Schalters „Aufzeichnen“ nach der ersten Antwort
        const sync = setInterval(() => { if (st.loaded || !wrap.isConnected) { recSw.checked = st.on; setState(); clearInterval(sync); } }, 300);
        return wrap;
    }

    function accountForm() {
        const MIN = PB.minPassword || 10;
        const body = h('div', { class: 'pb-side-body pb-form pb-col-form' }, h('div', { class: 'pb-loading' }, 'Lade Konto …'));
        const wrap = h('div', { style: 'display:contents' },
            h('div', { class: 'pb-stage-bar pb-col-bar' }, h('div', { class: 'pb-top-title' }, h('b', null, KONTO_LABEL()), h('span', null, can('admin') ? 'Zugänge zur Verwaltung und ihre Rechte' : 'Benutzername, Passwort und Sicherheitsschlüssel'))),
            body);
        const pw = (ac) => h('input', { class: 'input', type: 'password', autocomplete: ac });
        const fld = (label, input, hint) => h('div', { class: 'field' }, h('label', { class: 'label' }, label), input, hint ? h('span', { class: 'hint' }, hint) : null);
        const when = (t) => t ? fmtDate(t.replace(' ', 'T')) + ' Uhr' : 'noch nie';
        // relative Zeit („vor 5 Min.“) für das Protokoll
        const ago = (t) => {
            const s = (Date.now() - new Date(t.replace(' ', 'T')).getTime()) / 1000;
            if (isNaN(s)) return '';
            if (s < 60) return 'gerade eben';
            if (s < 3600) return 'vor ' + Math.round(s / 60) + ' Min.';
            if (s < 86400) return 'vor ' + Math.round(s / 3600) + ' Std.';
            return 'vor ' + Math.round(s / 86400) + ' Tag' + (s < 172800 ? '' : 'en');
        };
        // Gerät aus dem Browser-Kennzeichen grob ableiten (z. B. „Chrome · Windows“)
        const device = (ua) => {
            if (!ua) return 'Unbekanntes Gerät';
            const br = /Edg\//.test(ua) ? 'Edge' : /OPR\//.test(ua) ? 'Opera' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : /PowerShell|curl|python|bot/i.test(ua) ? 'Skript/Bot' : 'Browser';
            const os = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Windows/.test(ua) ? 'Windows' : /Mac OS X/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '';
            return br + (os ? ' · ' + os : '');
        };
        const where = (ip) => (ip === '::1' || ip === '127.0.0.1') ? 'Dieser Rechner (lokal)' : ip;
        // Tab-Animation (nur dieser Browser): Klick wählt und spielt sie gleich zur Probe ab
        const tabFxField = () => {
            const cur = tabFxGet();
            const el = h('div', { class: 'field' }, h('span', { class: 'label' }, 'Animation beim Öffnen eines Bereichs'),
                h('div', { class: 'pb-seg pb-seg-wide', style: 'flex-wrap:wrap' }, Object.entries(TABFX).map(([v, l]) => h('button', { type: 'button', class: v === cur ? 'is-active' : '', 'aria-pressed': v === cur ? 'true' : 'false',
                    onclick: () => { tabFxSet(v); el.replaceWith(tabFxField()); if (v !== 'off') tabFx.play(v); } }, l))),
                h('span', { class: 'hint' }, TABFX_DESC[cur] + (TABFX_REDUCE ? ' Hinweis: In deinem System ist „Animationen reduzieren“ an – dann läuft keine Animation.' : '') + ' Gilt nur in diesem Browser.'),
                // Tempo (nur sinnvoll, wenn eine Animation gewählt ist)
                cur !== 'off' ? h('div', { style: 'display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:8px' }, h('span', { class: 'label', style: 'margin:0' }, 'Tempo'),
                    h('div', { class: 'pb-seg' }, Object.entries(TABFX_SPEEDS).map(([v, [l]]) => h('button', { type: 'button', class: v === tabFxSpeed() ? 'is-active' : '', 'aria-pressed': v === tabFxSpeed() ? 'true' : 'false',
                        onclick: () => { try { localStorage.setItem('pb-tabfx-speed', v); } catch (e) { /* egal */ } el.replaceWith(tabFxField()); tabFx.play(cur); } }, l)))) : null);
            return el;
        };
        // Eigene Akzentfarbe nur für die Verwaltung (Website bleibt unverändert) – sofort sichtbar, nur dieser Browser
        const ACC_PRESETS = { '#3aa0ff': 'Blau', '#22c1a4': 'Türkis', '#5fbf4f': 'Grün', '#ffd200': 'Gelb', '#c06bff': 'Violett', '#ff3d6e': 'Rot' };
        const adminAccentField = () => {
            const cur = adminAccent();
            const put = (v) => { try { if (v) localStorage.setItem('pb-admin-accent', v); else localStorage.removeItem('pb-admin-accent'); } catch (e) { /* egal */ } if (window.SPAdminAccent) SPAdminAccent(v); el.replaceWith(adminAccentField()); };
            const el = h('div', { class: 'field' }, h('span', { class: 'label' }, 'Akzentfarbe der Verwaltung'),
                h('div', { class: 'pb-seg', style: 'align-self:flex-start' },
                    h('button', { type: 'button', class: cur ? '' : 'is-active', onclick: () => put('') }, 'Wie Website'),
                    h('button', { type: 'button', class: cur ? 'is-active' : '', onclick: () => { if (!cur) put('#3aa0ff'); } }, 'Eigene')),
                cur ? h('div', { class: 'pb-color-row pb-light-colors', style: 'margin-top:8px;justify-content:flex-start' },
                    h('input', { type: 'color', class: 'pb-color-input', value: cur, onchange: (e) => put(e.target.value) }),
                    Object.entries(ACC_PRESETS).map(([hex, n]) => h('button', { type: 'button', class: 'pb-swatch' + (cur === hex ? ' is-active' : ''), title: n, style: 'background:' + hex, onclick: () => put(hex) }))) : null,
                h('span', { class: 'hint' }, cur ? 'Nur Verwaltung und Pagebuilder in diesem Browser – die Website behält ihre Akzentfarbe.' : 'Verwaltung nutzt die Akzentfarbe der Website. „Eigene“ färbt nur die Verwaltung um (nur dieser Browser).'));
            return el;
        };
        const log = { filter: 'all', limit: 15 };
        const logBox = h('div', { class: 'pb-log-wrap', style: 'display:flex;flex-direction:column;gap:10px' });
        async function renderLog() {
            let r;
            try { r = await api('account', { query: '&limit=' + log.limit + (log.filter === 'fail' ? '&filter=fail' : '') }); } catch (e) { logBox.replaceChildren(h('p', { class: 'field-error', style: 'display:block' }, e.message)); return; }
            const st = r.stats;
            const rows = r.logins.map((l) => h('div', { class: 'pb-log-row ' + (l.ok ? 'is-ok' : 'is-fail') },
                h('span', { class: 'pb-log-ico', title: l.ok ? 'Erfolgreich' : 'Fehlgeschlagen' }, l.ok ? '✓' : '✕'),
                h('div', { class: 'pb-log-cell' }, h('b', null, l.username || '–'), h('span', null, l.ok ? 'Angemeldet' : 'Falsches Passwort / unbekannt')),
                h('div', { class: 'pb-log-cell', title: when(l.time) }, h('b', null, ago(l.time)), h('span', null, when(l.time))),
                h('div', { class: 'pb-log-cell', title: l.agent || '' }, h('b', null, device(l.agent)), h('span', null, where(l.ip)))));
            logBox.replaceChildren(
                h('div', { class: 'pb-log-sum' },
                    h('div', { class: 'pb-log-stat' }, h('b', null, String(st.ok)), h('span', null, 'Erfolgreiche Anmeldungen')),
                    h('div', { class: 'pb-log-stat' + (st.fail ? ' is-warn' : '') }, h('b', null, String(st.fail)), h('span', null, 'Fehlversuche')),
                    h('div', { class: 'pb-log-stat' + (st.fail24 >= 5 ? ' is-warn' : '') }, h('b', null, String(st.fail24)), h('span', null, 'Fehlversuche in 24 Std.'))),
                h('div', { class: 'pb-log-filter' }, [['all', 'Alle'], ['fail', 'Nur Fehlversuche']].map(([k, l]) =>
                    h('button', { type: 'button', class: log.filter === k ? 'is-active' : '', onclick: () => { log.filter = k; log.limit = 15; renderLog(); } }, l))),
                rows.length ? h('div', { class: 'pb-log' },
                    h('div', { class: 'pb-log-row is-head' }, h('span'), h('span', null, 'Benutzer'), h('span', null, 'Zeitpunkt'), h('span', null, 'Gerät / Adresse')), rows)
                    : h('p', { class: 'muted' }, log.filter === 'fail' ? 'Keine Fehlversuche – alles ruhig.' : 'Noch keine Anmeldungen.'),
                r.logins.length >= log.limit && log.limit < 200 ? btn('Ältere anzeigen', 'down', () => { log.limit = Math.min(200, log.limit + 30); renderLog(); }, 'btn-ghost pb-sm pb-log-more') : null);
        }

        async function load() {
            let r;
            try { r = await api('account'); } catch (e) { body.replaceChildren(h('p', { class: 'field-error', style: 'display:block' }, e.message)); return; }
            // eigener Zugang: kompakte Zeile; Benutzername bzw. Passwort ändern jeweils in einem eigenen Dialog
            const meDialog = (mode) => {   // mode: 'name' | 'password'
                const name = h('input', { class: 'input', type: 'text', value: r.me.username, autocomplete: 'username', maxlength: '40', autocapitalize: 'none', spellcheck: 'false' });
                const cur = pw('current-password'), nw = pw('new-password'), nw2 = pw('new-password');
                const save = async () => {
                    if (mode === 'password') {
                        if (nw.value.length < MIN) { toast('Das neue Passwort muss mindestens ' + MIN + ' Zeichen lang sein.', 'err'); nw.focus(); return; }
                        if (nw.value !== nw2.value) { toast('Die neuen Passwörter stimmen nicht überein.', 'err'); nw2.focus(); return; }
                    }
                    if (!cur.value) { toast('Bitte zur Bestätigung dein aktuelles Passwort eingeben.', 'err'); cur.focus(); return; }
                    try {
                        const res = await api('password', { body: { current: cur.value, new: mode === 'password' ? nw.value : '', username: mode === 'name' ? name.value : r.me.username } });
                        PB.user = res.username;
                        toast(mode === 'password' ? 'Passwort geändert' : 'Benutzername geändert');
                        m.close(); load();
                    } catch (e) { toast(e.message, 'err'); ({ current: cur, username: name }[e.field] || nw).focus(); }
                };
                const form = h('form', { class: 'pb-form', onsubmit: (e) => { e.preventDefault(); save(); } },
                    mode === 'name' ? fld('Neuer Benutzername', name, 'Damit meldest du dich an. 3–40 Zeichen.')
                        : [h('input', { type: 'text', value: r.me.username, autocomplete: 'username', hidden: true, readonly: true }),   // für Passwort-Manager
                            fld('Neues Passwort', nw, 'Mindestens ' + MIN + ' Zeichen.'), fld('Neues Passwort wiederholen', nw2)],
                    fld('Aktuelles Passwort (zur Bestätigung)', cur),
                    h('button', { type: 'submit', hidden: true }));   // Enter speichert
                const m = modal(mode === 'name' ? 'Benutzername ändern' : 'Passwort ändern', form, [
                    btn('Abbrechen', null, () => m.close(), 'btn-ghost'),
                    btn('Speichern', 'check', save, 'btn-primary')]);
                setTimeout(() => (mode === 'name' ? name : nw).focus(), 40);
            };
            // weitere Zugänge
            const nName = h('input', { class: 'input', type: 'text', autocomplete: 'off', maxlength: '40', autocapitalize: 'none', spellcheck: 'false' });
            const nPw = pw('new-password');
            const nPerm = permEditor({ admin: false, pages: false, settings: false, content: [] });   // neue Zugänge starten eingeschränkt
            const addUser = async () => {
                try {
                    await api('user_create', { body: { username: nName.value, password: nPw.value, perms: nPerm.get() } });
                    toast('Nutzer „' + nName.value.trim().toLowerCase() + '“ angelegt'); load();
                } catch (e) { toast(e.message, 'err'); (e.field === 'password' ? nPw : nName).focus(); }
            };
            const delUser = async (u) => {
                if (!(await confirmBox('Zugang „' + u.username + '“ löschen? Wer damit angemeldet ist, wird sofort abgemeldet.', 'Löschen', true))) return;
                try { await api('user_delete', { body: { id: u.id } }); toast('Zugang gelöscht'); load(); } catch (e) { toast(e.message, 'err'); }
            };
            // Sicherheitsschlüssel (YubiKey) – zweiter Faktor
            const wa = async (a, body) => {
                const res = await fetch(PB.webauthn + '?a=' + a, { method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': PB.csrf }, body: body ? JSON.stringify(body) : undefined });
                const j = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(j.error || 'Fehler ' + res.status);
                return j;
            };
            let keyInfo = { keys: [], counts: {}, secure: true };
            try { keyInfo = await wa('keys'); } catch (e) { /* ohne Schlüssel-Liste weiter */ }
            // Sicherheitsschlüssel (2FA): kompakte Zeile; Liste, Hinzufügen und Entfernen im Dialog „Verwalten“ bzw. „Einrichten“
            const keysDialog = () => {
                const keyName = h('input', { class: 'input', type: 'text', maxlength: '60', placeholder: 'z. B. YubiKey 5C (Schlüsselbund)' });
                const done = (msg) => { toast(msg); m.close(); load(); };
                const addKey = async () => {
                    try {
                        toast('Bitte den Schlüssel einstecken und antippen …');
                        await SPWA.register(PB.webauthn, PB.csrf, keyName.value.trim() || 'Sicherheitsschlüssel');
                        done('Schlüssel eingerichtet – ab jetzt bei der Anmeldung nötig');
                    } catch (e) { toast(e.message, 'err'); }
                };
                const list = keyInfo.keys.length ? h('div', { class: 'pb-keys' }, keyInfo.keys.map((k) => h('div', { class: 'pb-key-row' },
                    h('span', { class: 'pb-bk-ico' }, icon('shield')),
                    h('div', { class: 'pb-bk-info' }, h('b', null, k.name), h('span', { class: 'hint' }, 'Eingerichtet ' + when(k.created) + ' · zuletzt benutzt: ' + when(k.used))),
                    iconBtn('trash', 'Schlüssel entfernen', async () => {
                        const last = keyInfo.keys.length === 1;
                        if (!(await confirmBox('Schlüssel „' + k.name + '“ entfernen?' + (last ? ' Danach reicht für deinen Zugang wieder das Passwort.' : ''), 'Entfernen', true))) return;
                        try { await wa('key_delete', { id: k.id }); done('Schlüssel entfernt'); } catch (e) { toast(e.message, 'err'); }
                    }, 'is-danger')))) : null;
                const m = modal('Sicherheitsschlüssel (2FA)', h('div', { class: 'pb-form' },
                    h('p', { class: 'hint', style: 'margin:0' }, 'Mit einem Sicherheitsschlüssel (YubiKey, Google Titan, SoloKey … – per USB oder NFC) brauchst du bei der Anmeldung zusätzlich zum Passwort den Schlüssel. Ein gestohlenes Passwort allein reicht dann nicht mehr. Tipp: richte zwei Schlüssel ein (einen als Ersatz).'),
                    !keyInfo.secure ? h('div', { class: 'notice err' }, icon('shield'), h('div', null, h('p', null, 'Sicherheitsschlüssel funktionieren nur über HTTPS (oder lokal über localhost).'))) : null,
                    list,
                    h('div', { class: 'field' }, h('span', { class: 'label' }, keyInfo.keys.length ? 'Weiteren Schlüssel hinzufügen' : 'Schlüssel hinzufügen'),
                        h('div', { class: 'pb-publish-at' }, keyName, btn('Hinzufügen', 'plus', addKey, 'btn-primary')))),
                    [btn('Schließen', null, () => m.close(), 'btn-ghost')]);
            };
            const nKeys = keyInfo.keys.length;
            body.replaceChildren(
                h('h3', { class: 'pb-form-head' }, 'Mein Zugang'),
                h('div', { class: 'pb-me' },
                    h('span', { class: 'pb-me-ava' }, (r.me.username || '?').slice(0, 2).toUpperCase()),
                    h('div', { class: 'pb-me-txt' },
                        h('b', null, r.me.username, h('span', { class: 'pb-role' + (r.me.perms && r.me.perms.admin ? ' is-admin' : '') }, r.me.perms && r.me.perms.admin ? 'Admin' : 'Eingeschränkt')),
                        h('small', null, (keyInfo.keys.length ? 'Passwort + ' + keyInfo.keys.length + ' Sicherheitsschlüssel' : 'Anmeldung mit Passwort'))),
                    h('div', { class: 'pb-me-actions' },
                        btn('Benutzername', 'pencil', () => meDialog('name'), 'btn-ghost pb-sm', 'Benutzernamen ändern'),
                        btn('Passwort ändern', 'shield', () => meDialog('password'), 'btn-ghost pb-sm'))),

                h('h3', { class: 'pb-form-head' }, 'Zwei-Faktor-Anmeldung'),
                h('div', { class: 'pb-me' },
                    h('span', { class: 'pb-me-ava pb-2fa-ico' + (nKeys ? ' is-on' : '') }, icon('shield')),
                    h('div', { class: 'pb-me-txt' },
                        h('b', null, 'Sicherheitsschlüssel', h('span', { class: 'pb-role' + (nKeys ? ' is-admin' : '') }, nKeys ? 'Aktiv' : 'Aus')),
                        h('small', null, nKeys ? nKeys + ' Schlüssel eingerichtet: ' + keyInfo.keys.map((k) => k.name).join(', ')
                            : 'Nicht eingerichtet – die Anmeldung braucht nur das Passwort.')),
                    h('div', { class: 'pb-me-actions' },
                        btn(nKeys ? 'Verwalten' : 'Einrichten', nKeys ? 'settings' : 'plus', keysDialog, nKeys ? 'btn-ghost pb-sm' : 'btn-primary pb-sm', 'Sicherheitsschlüssel (YubiKey) hinzufügen oder entfernen'))),

                h('h3', { class: 'pb-form-head' }, 'Darstellung der Verwaltung'),
                adminAccentField(),
                tabFxField(),

                h('h3', { class: 'pb-form-head' }, 'Angemeldete Geräte (Sitzungen)'),
                sessionsBox(),

                // Nicht-Administratoren: nur sehen, was der eigene Zugang darf
                !r.admin ? h('div', { class: 'pb-contents' }, h('h3', { class: 'pb-form-head' }, 'Meine Rechte'),
                    h('div', { class: 'pb-perm-mine' }, icon('shield'), h('div', null, h('b', null, permSummary(r.me.perms)), h('span', { class: 'hint' }, 'Weitere Rechte vergibt ein Administrator.')))) : null,
                r.admin ? h('div', { class: 'pb-contents' }, h('h3', { class: 'pb-form-head' }, 'Alle Zugänge & Rechte'),
                h('div', { class: 'pb-entries' }, r.users.map((u) => h('div', { class: 'pb-entry' + (u.id === r.me.id ? ' is-active' : '') },
                    h('span', { class: 'pb-entry-ico' }, icon(keyInfo.counts[u.id] ? 'shield' : 'user')),
                    h('span', { class: 'pb-block-title' }, h('b', null, u.username + (u.id === r.me.id ? ' (du)' : ''), h('span', { class: 'pb-role' + (u.perms.admin ? ' is-admin' : '') }, u.perms.admin ? 'Admin' : 'Eingeschränkt')),
                        h('small', null, permSummary(u.perms) + ' · Letzte Anmeldung: ' + when(u.lastLogin) + (keyInfo.counts[u.id] ? ' · ' + keyInfo.counts[u.id] + ' Schlüssel' : ''))),
                    u.id !== r.me.id ? h('span', { class: 'pb-block-actions' },
                        btn('Rechte', 'settings', () => permDialog(u, load), 'btn-ghost pb-sm', 'Rechte von „' + u.username + '“ ändern'),
                        keyInfo.counts[u.id] ? iconBtn('shield', 'Schlüssel dieses Zugangs entfernen (z. B. verloren) – danach reicht das Passwort', async () => {
                            if (!(await confirmBox('Alle Sicherheitsschlüssel von „' + u.username + '“ entfernen? Danach kann sich der Zugang wieder nur mit Passwort anmelden.', 'Entfernen', true))) return;
                            try { await wa('key_delete', { user: u.id }); toast('Schlüssel entfernt'); load(); } catch (e) { toast(e.message, 'err'); }
                        }) : null,
                        iconBtn('trash', 'Zugang löschen', () => delUser(u), 'is-danger')) : null))),
                h('details', { class: 'pb-details' }, h('summary', null, icon('plus'), ' Weiteren Nutzer anlegen'),
                    fld('Benutzername', nName), fld('Passwort', nPw, 'Mindestens ' + MIN + ' Zeichen. Teile es der Person sicher mit.'),
                    h('div', { class: 'field' }, h('span', { class: 'label' }, 'Was darf dieser Nutzer?'), nPerm.el),
                    btn('Nutzer anlegen', 'plus', addUser, 'btn-ghost'))) : null,

                // Anmelde-Protokoll: standardmäßig eingeklappt; die Liste wird erst beim ersten Aufklappen geladen.
                // Zugeklappt zeigt der Kopf die wichtigsten Zahlen (Fehlversuche in 24 Std. rot, wenn auffällig).
                h('details', { class: 'pb-details pb-log-fold', ontoggle: (e) => { if (e.target.open && !logBox.dataset.loaded) { logBox.dataset.loaded = '1'; renderLog(); } } },
                    h('summary', null, icon('shield'), h('span', { class: 'pb-log-fold-title' }, 'Anmeldungen (Verlauf)'),
                        h('span', { class: 'pb-log-fold-sum' + (r.stats.fail24 >= 5 ? ' is-warn' : '') },
                            r.stats.ok + ' erfolgreich · ' + r.stats.fail24 + ' Fehlversuch' + (r.stats.fail24 === 1 ? '' : 'e') + ' in 24 Std.'),
                        icon('down', 'pb-log-fold-ico')),
                    h('p', { class: 'hint' }, 'Jeder Anmeldeversuch der letzten 30 Tage. Nach 5 Fehlversuchen von derselben Adresse ist die Anmeldung dort 10 Minuten gesperrt.'),
                    logBox));
        }
        load();
        return wrap;
    }

    let colSide, colMain;
    async function openCollection(c, id) {
        if (!MY_COLS.includes(c)) { if (MY_COLS.length) { c = MY_COLS[0]; id = 0; } else return showOverview(); }   // ohne Recht für diese Inhaltsart
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'collection', dirty: false, page: null, openItems: new Set() });
        S.col = { c, rows: [], cur: null, saving: false };
        lastCol = c;
        try { localStorage.setItem('pb-col', c); } catch (e) { /* egal */ }
        history.replaceState(null, '', '?bereich=' + c + (id ? '&id=' + id : ''));
        colSide = h('aside', { class: 'pb-side panel pb-col-side' });
        colMain = h('section', { class: 'pb-stage panel pb-col-main' });
        frames = null;
        app.replaceChildren(topbar(), h('div', { class: 'pb-main pb-col' }, colSide, colMain));
        renderEntryForm();
        await loadRows();
        if (id) openEntry(id, true);
    }

    async function loadRows() {
        try { const er = await api('entries', { query: '&c=' + S.col.c }); S.col.rows = er.entries; S.col.taxonomy = er.taxonomy || null; }
        catch (e) { toast(e.message, 'err'); S.col.rows = []; }
        renderColList();
    }

    // Inhalts-Listen: gleiche Werkzeugleiste wie die Seiten (Suche + Filter Sichtbar/Ausgeblendet); je Inhaltsart gemerkt
    const COL_LIST = {};
    function renderColList() {
        const c = S.col.c, def = COLS[c];
        const st = COL_LIST[c] = COL_LIST[c] || { q: '', f: 'all' };
        const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const filtered = !!st.q.trim() || st.f !== 'all';
        const manual = def.order === 'position' && !filtered;   // Reihenfolge ändern nur in der ungefilterten Liste
        const list = h('div', { class: 'pb-entries' });
        let lastGroup = null;
        const counts = { all: S.col.rows.length, on: S.col.rows.filter((r) => r.visible).length, off: S.col.rows.filter((r) => !r.visible).length };
        S.col.rows.forEach((r, i) => {
            if (st.f === 'on' && !r.visible) return;
            if (st.f === 'off' && r.visible) return;
            if (st.q.trim() && !st.q.trim().split(/\s+/).every((w) => norm((r.title || '') + ' ' + (r.sub || '') + ' ' + (r.group || '')).includes(norm(w)))) return;
            if (def.groupKey && r.group !== lastGroup) { lastGroup = r.group; list.append(h('div', { class: 'kicker pb-entry-group' }, r.group)); }
            const active = S.col.cur && S.col.cur.id === r.id;
            const picked = st.sel && st.sel.has(r.id);
            list.append(h('div', { class: 'pb-entry' + (active && !st.sel ? ' is-active' : '') + (r.visible ? '' : ' is-hidden') + (picked ? ' is-picked' : ''),
                onclick: (e) => { if (e.target.closest('.pb-ibtn')) return; if (st.sel) { if (picked) st.sel.delete(r.id); else st.sel.add(r.id); renderColList(); } else openEntry(r.id); } },
                st.sel ? h('span', { class: 'pb-entry-check' + (picked ? ' is-on' : '') }, picked ? icon('check') : null)
                    : r.thumb ? thumbImg(r.thumb, { class: 'pb-item-thumb' }) : h('span', { class: 'pb-entry-ico' }, icon(def.icon)),
                h('span', { class: 'pb-block-title' }, h('b', null, r.title || 'Ohne Titel'), h('small', null, (r.visible ? '' : 'Ausgeblendet · ') + (r.sub || ''))),
                manual && !st.sel ? h('span', { class: 'pb-block-actions' },
                    iconBtn('up', 'Nach oben', () => moveRow(i, i - 1)),
                    iconBtn('down', 'Nach unten', () => moveRow(i, i + 1))) : null));
        });
        if (!S.col.rows.length) list.append(h('div', { class: 'pb-empty' }, icon(def.icon), h('span', null, 'Noch keine Einträge')));
        else if (!list.children.length) list.append(h('p', { class: 'hint', style: 'padding:10px 4px' }, 'Kein Eintrag gefunden.'));
        const tools = S.col.rows.length > 1 ? listTools({ placeholder: def.label + ' durchsuchen …', query: st.q, cur: st.f,
            chips: [['all', 'Alle', counts.all], ['on', 'Sichtbar', counts.on], ['off', 'Ausgeblendet', counts.off]],
            onChip: (k) => { st.f = k; renderColList(); }, onSearch: (v) => { st.q = v; const pos = v.length; renderColList(); const inp = colSide.querySelector('.pb-psearch'); if (inp) { inp.focus(); inp.setSelectionRange(pos, pos); } } }) : null;
        if (tools) tools.classList.add('pb-tools-side');
        // Mehrfachauswahl: mehrere Einträge auf einmal sichtbar/ausgeblendet schalten oder löschen
        const bulkDo = async (doIt) => {
            const ids = [...st.sel];
            if (!ids.length) return;
            if (doIt === 'delete' && !(await confirmBox(ids.length + (ids.length === 1 ? ' Eintrag' : ' Einträge') + ' löschen? Sie verschwinden von der Website (eine Sicherung bleibt in der Datenbank).', 'Löschen', true))) return;
            try {
                const x = await api('entry_bulk', { body: { c, ids, do: doIt } });
                toast(x.n + (x.n === 1 ? ' Eintrag ' : ' Einträge ') + ({ show: 'sichtbar', hide: 'ausgeblendet', delete: 'gelöscht' })[doIt]);
                st.sel = null;
                if (doIt === 'delete' && S.col.cur && ids.includes(S.col.cur.id)) { S.col.cur = null; S.dirty = false; renderEntryForm(); }
                await loadRows();
            } catch (e) { toast(e.message, 'err'); }
        };
        const selBar = S.col.rows.length > 1 ? (st.sel
            ? h('div', { class: 'pb-entry-bulk' }, h('b', null, st.sel.size + ' ausgewählt'),
                btn('Sichtbar', 'eye', () => bulkDo('show'), 'btn-ghost pb-sm'), btn('Ausblenden', 'lock', () => bulkDo('hide'), 'btn-ghost pb-sm'),
                can('content.delete', c) ? btn('Löschen', 'trash', () => bulkDo('delete'), 'btn-ghost pb-sm') : null,
                btn('Fertig', null, () => { st.sel = null; renderColList(); }, 'btn-ghost pb-sm'))
            : h('div', { class: 'pb-entry-bulk is-idle' }, h('button', { type: 'button', class: 'pb-linkbtn', onclick: () => { st.sel = new Set(); renderColList(); } }, icon('check'), 'Mehrere auswählen'))) : null;
        colSide.replaceChildren(...[   // Inhaltsarten wechseln: über die Seitenleiste (navTargets)
            h('div', { class: 'pb-side-body' },
                h('div', { class: 'pb-col-head' },
                    h('div', null, h('h2', { class: 'h3' }, def.label), h('p', { class: 'hint' }, def.desc),
                        def.custom ? h('div', { class: 'pb-col-custom' },
                            h('a', { class: 'pb-ibtn', href: PB.site + def.base, target: '_blank', rel: 'noopener', title: 'Übersicht auf der Website ansehen', 'aria-label': 'Übersicht ansehen' }, icon('eye')),
                            can('admin') ? iconBtn('pencil', 'Inhaltsart bearbeiten (Name, Adresse, Symbol)', () => collectionDialog(c)) : null,
                            can('admin') ? iconBtn('trash', 'Inhaltsart löschen', () => deleteCollection(c), 'is-danger') : null)
                        : can('admin') ? h('div', { class: 'pb-col-custom' }, iconBtn('trash', 'Bereich „' + def.label + '“ entfernen (Einträge bleiben gespeichert, Wiederherstellen jederzeit)', () => deleteCollection(c), 'is-danger')) : null),
                    can('content.create', c) ? btn('Neu', 'plus', newEntry, 'btn-primary pb-sm') : null),
                tools, selBar, list)].filter(Boolean));
    }

    /* ---------- Eigene Inhaltsarten anlegen / bearbeiten / löschen ---------- */
    function collectionDialog(key) {
        const cur = key ? COLS[key] : null;
        const v = { label: cur ? cur.label : '', item: cur ? cur.item : '', base: cur ? cur.base : '', icon: cur ? cur.icon : 'blog', desc: cur && cur.desc.indexOf('Eigene Inhaltsart –') !== 0 ? cur.desc : '' };
        let baseTouched = !!cur;
        const slug = (s) => s.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
        const err = h('p', { class: 'pb-field-error', hidden: true });
        const base = h('input', { class: 'input mono', type: 'text', maxlength: '60', value: v.base, placeholder: 'reisen', oninput: (e) => { baseTouched = true; v.base = e.target.value; preview(); } });
        const prev = h('span', { class: 'hint mono' });
        const preview = () => { const host = (() => { try { return new URL(PB.site, location.href).host; } catch (e) { return location.host; } })();
            prev.textContent = host + '/' + (slug(v.base) || '…') + '  ·  ' + host + '/' + (slug(v.base) || '…') + '/<adresse>'; };
        const label = h('input', { class: 'input', type: 'text', maxlength: '40', value: v.label, placeholder: 'z. B. Reisen, Projekte, Shootings', oninput: (e) => {
            v.label = e.target.value;
            if (!baseTouched) { v.base = slug(v.label); base.value = v.base; }
            preview();
        } });
        const item = h('input', { class: 'input', type: 'text', maxlength: '30', value: v.item, placeholder: 'z. B. Reise, Projekt (Standard: Eintrag)', oninput: (e) => { v.item = e.target.value; } });
        const desc = h('textarea', { class: 'textarea pb-ta-sm', maxlength: '200', value: v.desc, placeholder: 'Steht oben auf der Übersichtsseite (optional)', oninput: (e) => { v.desc = e.target.value; } });
        const icons = h('div', { class: 'pb-icon-pick' }, (PB.customIcons || ['blog']).map((ic) => h('button', { type: 'button', class: ic === v.icon ? 'is-active' : '', title: ic, 'aria-label': 'Symbol ' + ic,
            onclick: (e) => { v.icon = ic; icons.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b === e.currentTarget)); } }, icon(ic))));
        preview();
        const body = h('div', { class: 'pb-form' },
            !cur ? h('p', { class: 'muted' }, 'Eine eigene Inhaltsart funktioniert wie der Blog: Einträge mit Titel, Datum, Titelbild, Text und Bildern – mit eigener Übersichtsseite und eigener Seite je Eintrag.') : null,
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Name (Mehrzahl, erscheint oben als Reiter)'), label),
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Ein einzelner Eintrag heißt'), item),
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Adresse auf der Website'), base, prev,
                cur ? h('span', { class: 'hint' }, 'Achtung: Wird die Adresse geändert, funktionieren alte Links auf diese Inhalte nicht mehr.') : null),
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Symbol'), icons),
            h('div', { class: 'field' }, h('label', { class: 'label' }, 'Beschreibung'), desc),
            err,
            // entfernte feste Bereiche (Blog, Pressefotos …) – Einträge sind noch gespeichert
            !cur && (PB.removedCollections || []).length ? h('div', { class: 'field pb-col-restore' }, h('span', { class: 'label' }, 'Entfernte Bereiche wiederherstellen'),
                h('span', { class: 'hint' }, 'Mit allen gespeicherten Einträgen – so, wie sie vor dem Entfernen waren.'),
                PB.removedCollections.map((rc) => h('div', { class: 'pb-col-restore-row' }, icon(rc.icon), h('b', null, rc.label),
                    btn('Wiederherstellen', 'undo', async () => {
                        try { await api('collection_restore', { body: { key: rc.key } }); toast('„' + rc.label + '“ ist wieder da'); m.close(); S.dirty = false;
                            setTimeout(() => { location.href = location.pathname + '?bereich=' + rc.key; }, 350);
                        } catch (e) { err.textContent = e.message; err.hidden = false; }
                    }, 'btn-ghost pb-sm')))) : null);
        const m = modal(cur ? 'Inhaltsart bearbeiten' : 'Neue Inhaltsart', body, [
            btn('Abbrechen', null, () => m.close()),
            btn(cur ? 'Speichern' : 'Anlegen', cur ? 'save' : 'plus', async () => {
                err.hidden = true;
                try {
                    const r = await api('collection_save', { body: { key: key || '', label: v.label, item: v.item, base: slug(v.base || v.label), icon: v.icon, desc: v.desc } });
                    toast(cur ? 'Inhaltsart gespeichert' : '„' + v.label + '“ angelegt');
                    m.close();
                    S.dirty = false;
                    setTimeout(() => { location.href = location.pathname + '?bereich=' + r.key; }, 350);   // neu laden, damit der Reiter überall erscheint
                } catch (e) { err.textContent = e.message; err.hidden = false; }
            }, 'btn-primary'),
        ], { cls: 'pb-col-dialog' });
    }

    async function deleteCollection(key) {
        const def = COLS[key];
        const n = S.col && S.col.c === key ? S.col.rows.length : 0;
        const text = def.custom
            ? 'Inhaltsart „' + def.label + '“' + (n ? ' samt ' + n + (n === 1 ? ' Eintrag' : ' Einträgen') : '') + ' löschen? Die Übersicht unter /' + def.base + ' und alle Einträge verschwinden von der Website.'
            : 'Bereich „' + def.label + '“ entfernen? Er verschwindet aus der Verwaltung und von der Website (Listen, Bausteine, Sitemap). '
              + (n ? 'Die ' + n + (n === 1 ? ' Eintrag bleibt' : ' Einträge bleiben') + ' gespeichert' : 'Er') + ' und lässt sich unter „+ Neu“ jederzeit wiederherstellen. Seiten, die den Bereich zeigen (z. B. /blog), bitte im Pagebuilder anpassen.';
        if (!(await confirmBox(text, def.custom ? 'Löschen' : 'Entfernen', true))) return;
        try {
            await api('collection_delete', { body: { key } });
            toast(def.custom ? 'Inhaltsart gelöscht' : 'Bereich „' + def.label + '“ entfernt');
            S.dirty = false;
            const next = MY_COLS.find((k) => k !== key) || '';
            try { localStorage.setItem('pb-col', next); } catch (e) { /* egal */ }
            setTimeout(() => { location.href = location.pathname + (next ? '?bereich=' + next : ''); }, 350);
        } catch (e) { toast(e.message, 'err'); }
    }

    async function moveRow(from, to) {
        const rows = S.col.rows;
        if (to < 0 || to >= rows.length) return;
        rows.splice(to, 0, rows.splice(from, 1)[0]);
        renderColList();
        try { await api('entry_reorder', { body: { c: S.col.c, ids: rows.map((r) => r.id) } }); }
        catch (e) { toast(e.message, 'err'); loadRows(); }
    }

    async function openEntry(id, force) {
        if (!force && S.dirty && !(await confirmBox('Ungespeicherte Änderungen verwerfen?', 'Verwerfen', true))) return;
        try {
            const r = await api('entry', { query: '&c=' + S.col.c + '&id=' + id });
            S.col.cur = r.entry; S.dirty = false; S.openItems = new Set();
            history.replaceState(null, '', '?bereich=' + S.col.c + '&id=' + id);
            renderColList(); renderEntryForm();
        } catch (e) { toast(e.message, 'err'); }
    }

    async function newEntry() {
        if (S.dirty && !(await confirmBox('Ungespeicherte Änderungen verwerfen?', 'Verwerfen', true))) return;
        const def = COLS[S.col.c];
        const data = defaults(def.fields);
        if (def.dateKey) data[def.dateKey] = new Date().toISOString().slice(0, 10);
        S.col.cur = { id: null, visible: true, data };
        S.dirty = true; S.openItems = new Set();
        renderColList(); renderEntryForm();
        const first = colMain.querySelector('input.input');
        if (first) { first.focus(); first.select(); }
    }

    let colEls = {};
    function colDirtyUI() { if (colEls.dirty) colEls.dirty.hidden = !S.dirty; if (colEls.save) colEls.save.classList.toggle('is-dirty', S.dirty); }

    function renderEntryForm() {
        if (!colMain) return;
        const cur = S.col && S.col.cur, def = COLS[S.col.c];
        colEls = {};
        if (!cur) {
            colMain.replaceChildren(h('div', { class: 'pb-col-empty' },
                icon(def.icon, 'gear-icon'), h('h2', { class: 'h3' }, def.label),
                h('p', { class: 'muted' }, 'Wähle links einen Eintrag aus' + (can('content.create', S.col.c) ? ' oder lege einen neuen an.' : '.')),
                can('content.create', S.col.c) ? btn(def.item + ' anlegen', 'plus', newEntry, 'btn-primary') : null));
            return;
        }
        const scroll = colMain.querySelector('.pb-side-body') ? colMain.querySelector('.pb-side-body').scrollTop : 0;
        const viewPath = def.slugKey ? (cur.id ? (def.base ? def.base + '/' : '') + cur.data[def.slugKey] : '') : def.view;
        const body = h('div', { class: 'pb-side-body pb-form pb-col-form' });
        if (def.postPages) body.append(postPageBox(cur));
        def.fields.forEach((f) => {
            const el = field(f, cur.data, null, 'e' + (cur.id || 'neu') + ':' + f.key);
            body.append(el);
            // Blog: vorhandene Kategorien bzw. Schlagwörter zum Anklicken (hängt sie an die Liste an)
            const tax = S.col.taxonomy && S.col.taxonomy[f.key];
            if (S.col.c === 'posts' && tax && Object.keys(tax).length) {
                const inp = el.querySelector('input');
                const has = () => (inp ? inp.value : '').split(',').map((x) => x.trim().toLowerCase()).filter(Boolean);
                const chips = h('div', { class: 'chips pb-taxchips' }, h('small', { class: 'hint' }, 'Vorhanden:'), Object.entries(tax).slice(0, 30).map(([t, n]) =>
                    h('button', { type: 'button', class: 'chip' + (has().includes(t.toLowerCase()) ? ' is-active' : ''), title: n + (n === 1 ? ' Beitrag' : ' Beiträge'), onclick: (e) => {
                        if (!inp || has().includes(t.toLowerCase())) return;
                        inp.value = (inp.value.trim() ? inp.value.trim().replace(/,\s*$/, '') + ', ' : '') + t;
                        inp.dispatchEvent(new Event('input', { bubbles: true }));
                        e.currentTarget.classList.add('is-active');
                    } }, (f.key === 'keywords' ? '#' : '') + t)));
                body.append(chips);
            }
        });
        colMain.replaceChildren(
            h('div', { class: 'pb-stage-bar pb-col-bar' },
                h('div', { class: 'pb-top-title' }, h('b', null, (cur.id ? '' : 'Neu: ') + (cur.data[def.titleKey] || def.item)), h('span', null, def.label)),
                colEls.dirty = h('span', { class: 'pb-dirty', title: 'Ungespeicherte Änderungen', hidden: !S.dirty }),
                h('label', { class: 'pb-switch' }, h('input', { type: 'checkbox', checked: !!cur.visible, onchange: (e) => { cur.visible = e.target.checked; changed(false); } }), h('span', { class: 'pb-switch-ui' }), h('span', null, 'Sichtbar')),
                viewPath !== null && viewPath !== undefined && cur.id ? h('a', { class: 'pb-ibtn', href: PB.site + viewPath, target: '_blank', rel: 'noopener', title: 'Auf der Website ansehen' }, icon('eye')) : null,
                cur.id && can('content.delete', S.col.c) ? iconBtn('trash', 'Löschen', deleteEntry, 'is-danger') : null,
                colEls.save = btn('Speichern', 'save', saveEntry, 'btn-primary pb-sm', 'Speichern (Strg+S)')),
            body);
        body.scrollTop = scroll;
        colDirtyUI();
    }

    /* Teilen-Vorschau (API og_preview): Karte wie bei WhatsApp/Facebook – gestaltetes Bild, Titel, Beschreibung, Adresse */
    async function ogPreviewDialog(type, slug) {
        if (S.dirty) toast('Hinweis: Die Vorschau zeigt den zuletzt gespeicherten Stand.');
        let r;
        try { r = await api('og_preview', { query: '&type=' + type + '&slug=' + encodeURIComponent(slug) }); } catch (e) { toast(e.message, 'err'); return; }
        const m = modal('Teilen-Vorschau', h('div', { class: 'pb-form' },
            h('div', { class: 'pb-ogcard' },
                r.image ? h('img', { src: r.image + (r.image.includes('?') ? '&' : '?') + 't=' + Date.now(), alt: '' }) : h('div', { class: 'pb-ogcard-empty' }, icon('image'), 'Kein Vorschaubild'),
                h('div', { class: 'pb-ogcard-txt' }, h('small', null, r.host.toUpperCase()), h('b', null, r.title), h('span', null, r.description))),
            h('p', { class: 'hint' }, r.auto ? 'Das Bild wird automatisch gestaltet (Einstellungen → SEO → „Teilen-Vorschau automatisch gestalten“): Titelbild, Kategorie, Titel und Name der Website. Beschreibung = Kurztext bzw. SEO-Beschreibung.'
                : 'Automatische Gestaltung ist aus – es wird das Titelbild bzw. das Vorschaubild aus Einstellungen → SEO verwendet.'),
            h('p', { class: 'hint' }, 'Tipp: WhatsApp & Co. merken sich die Vorschau eine Weile. Nach Änderungen hilft bei Facebook der „Sharing Debugger“.')),
            [r.image ? h('a', { class: 'btn btn-ghost', href: r.image, target: '_blank', rel: 'noopener' }, icon('eye'), h('span', null, 'Bild öffnen')) : null, btn('Schließen', null, () => m.close())]);
    }

    /* Vorschau-Link anzeigen (API preview_link): Link kopieren, öffnen. Der Link zeigt auch Entwürfe und ausgeblendete Beiträge. */
    async function previewLinkDialog(route) {
        if (S.dirty) toast('Hinweis: Der Link zeigt den zuletzt gespeicherten Stand.');
        let r;
        try { r = await api('preview_link', { body: { route } }); } catch (e) { toast(e.message, 'err'); return; }
        const input = h('input', { class: 'input', type: 'text', readonly: true, value: r.url, onfocus: (e) => e.target.select() });
        const copy = async () => {
            try { await navigator.clipboard.writeText(r.url); toast('Link kopiert'); } catch (e) { input.select(); document.execCommand('copy'); toast('Link kopiert'); }
        };
        const m = modal('Vorschau-Link', h('div', { class: 'pb-form' },
            h('p', { class: 'hint' }, 'Wer diesen Link hat, sieht die Seite im aktuell gespeicherten Stand – auch als Entwurf, ohne Anmeldung. Gültig bis ' + r.expires + '. Suchmaschinen nehmen ihn nicht auf.'),
            h('div', { class: 'pb-share-link' }, input, btn('Kopieren', 'copy', copy, 'btn-primary pb-sm'))),
            [h('a', { class: 'btn btn-ghost', href: r.url, target: '_blank', rel: 'noopener' }, icon('eye'), h('span', null, 'Öffnen')), btn('Schließen', null, () => m.close())]);
        setTimeout(() => input.select(), 30);
    }

    /* Blogbeitrag als Seite aus Bausteinen: Pagebuilder-Seite blog/<adresse>. Titel, Titelbild, Datum usw. bleiben hier im
       Beitrag; die Seite legt fest, was zwischen Kopf, Bildern und „Teilen“ steht (Baustein „Blogbeitrag“ + beliebige andere). */
    function postPageBox(cur) {
        const box = h('div', { class: 'pb-postpage' });
        const intro = (txt) => h('div', { class: 'pb-postpage-txt' }, h('b', null, 'Gestaltung mit Bausteinen'), h('small', null, txt));
        if (!cur.id) {
            box.append(icon('layers'), intro('Nach dem ersten Speichern kannst du den Beitrag im Pagebuilder mit Bausteinen gestalten (Text, Zitat, Video, Vorher/Nachher …).'));
            return box;
        }
        const pbOk = can('pages');
        box.append(icon('layers'), intro('Wird geladen …'));
        api('post_page', { query: '&c=posts&id=' + cur.id }).then((r) => {
            const open = () => { location.href = PB.pagebuilder + '?seite=' + encodeURIComponent(r.slug); };
            const txt = r.exists
                ? (r.live ? 'Unter /' + r.slug + ' erscheint deine Seite aus ' + r.blocks + ' Bausteinen. Titel, Titelbild und Datum kommen weiter aus diesem Beitrag.'
                    : 'Die Seite /' + r.slug + ' ist noch ein Entwurf – bis du sie im Pagebuilder auf „Online“ stellst, zeigt die Website den Standard-Aufbau.')
                : 'Standard-Aufbau (Kopf, Bilder, Teilen). Im Pagebuilder kannst du den Beitrag frei mit Bausteinen gestalten – Bilder und Teilen werden übernommen.';
            box.replaceChildren(icon('layers'), intro(txt), !pbOk ? null : btn(r.exists ? 'Im Pagebuilder öffnen' : 'Im Pagebuilder gestalten', r.exists ? 'pencil' : 'plus', async () => {
                if (S.dirty) { toast('Bitte zuerst speichern.', 'err'); return; }
                if (!r.exists) {
                    try { r = Object.assign(r, await api('post_page', { body: { c: 'posts', id: cur.id } })); } catch (e) { toast(e.message, 'err'); return; }
                }
                open();
            }, r.exists ? 'btn-ghost pb-sm' : 'btn-primary pb-sm'));
        }).catch(() => box.replaceChildren(icon('layers'), intro('Status der Bausteine-Seite konnte nicht geladen werden.')));
        // Werkzeuge: Vorschau-Link, Teilen-Vorschau
        const tools = h('div', { class: 'pb-postpage-tools' },
            cur.id ? btn('Vorschau-Link', 'link', () => previewLinkDialog('blog/' + cur.data.slug), 'btn-ghost pb-sm', 'Geheimer Link: Beitrag schon vor der Veröffentlichung zeigen (14 Tage gültig)') : null,
            cur.id ? btn('Teilen-Vorschau', 'share', () => ogPreviewDialog('post', cur.data.slug), 'btn-ghost pb-sm', 'So erscheint der Beitrag bei WhatsApp, Facebook & Co.') : null);
        return h('div', null, box, tools.children.length ? tools : null);
    }

    async function saveEntry() {
        const col = S.col;
        if (!col || !col.cur || col.saving) return;
        col.saving = true;
        if (colEls.save) colEls.save.disabled = true;
        try {
            const r = await api('entry_save', { body: { c: col.c, id: col.cur.id, data: col.cur.data, visible: col.cur.visible } });
            col.cur = r.entry; S.dirty = false;
            history.replaceState(null, '', '?bereich=' + col.c + '&id=' + r.entry.id);
            toast('Gespeichert – ist jetzt auf der Website');
            renderEntryForm(); loadRows();
        } catch (e) {
            toast(e.message, 'err');
            if (e.field) { const f = colMain.querySelector('[data-key="' + e.field + '"]'); if (f) f.focus(); }
        } finally { col.saving = false; if (colEls.save) colEls.save.disabled = false; }
    }

    async function deleteEntry() {
        const col = S.col, def = COLS[col.c];
        if (!(await confirmBox('„' + (col.cur.data[def.titleKey] || def.item) + '“ von der Website entfernen? Eine Sicherung bleibt in der Datenbank.', 'Löschen', true))) return;
        try {
            await api('entry_delete', { body: { c: col.c, id: col.cur.id } });
            toast('Gelöscht'); col.cur = null; S.dirty = false;
            history.replaceState(null, '', '?bereich=' + col.c);
            renderEntryForm(); loadRows();
        } catch (e) { toast(e.message, 'err'); }
    }

    /* ================================================================== 3D-MODELLE (Gestaltung → 3D-Modelle)
       Eigene Objekte für die Hintergrund-Animation: Die .glb-Datei wird im Browser in eine Punktwolke umgewandelt
       (verwaltung/assets/glb2points.js, Rechnung im Web Worker) – zum Server geht nur die Punktwolke (API model_save).
       Liste: API models · Löschen: API model_delete. Danach PB.bg (models/groups) aktualisieren → Motiv-Auswahl stimmt sofort. */
    const MODEL_POINTS = 20000;
    let GLB_LIB = null;
    function loadGlbLib() {
        if (window.SPGlb) return Promise.resolve(window.SPGlb);
        if (GLB_LIB) return GLB_LIB;
        GLB_LIB = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = PB.glbJs || (PB.verwaltung + 'assets/glb2points.js');
            s.async = true;
            s.onload = () => (window.SPGlb ? resolve(window.SPGlb) : reject(new Error('Der 3D-Umwandler ist nicht verfügbar.')));
            s.onerror = () => { GLB_LIB = null; s.remove(); reject(new Error('Der 3D-Umwandler (glb2points.js) konnte nicht geladen werden.')); };
            document.head.append(s);
        });
        return GLB_LIB;
    }
    // Antwort von model_save/model_delete: Motiv-Listen übernehmen (Motiv-Auswahl, Design, Pagebuilder)
    function applyBgLists(bg) {
        if (!bg || !PB.bg) return;
        ['models', 'groups'].forEach((k) => { if (bg[k] !== undefined) PB.bg[k] = bg[k]; });
    }
    const fmtBytes = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round((b || 0) / 1024)) + ' KB');
    const fmtNum = (n) => Number(n || 0).toLocaleString('de-DE');
    // Base64 (Punktwolke) → typisiertes Feld
    function b64Typed(s, Type) {
        const bin = atob(s || ''), u = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
        return new Type(u.buffer, 0, Math.floor(u.byteLength / Type.BYTES_PER_ELEMENT));
    }
    /* Kleine Vorschau: Punktwolke dreht sich langsam um die Hochachse (Canvas 2D, höchstens 12.000 Punkte) */
    function pointPreview(data) {
        const cv = h('canvas', { class: 'pb-glb-cv', width: '560', height: '360', 'aria-label': 'Vorschau der Punktwolke' });
        const p = b64Typed(data.p, Int16Array), t = b64Typed(data.t, Uint8Array);
        const n = Math.min(data.n, Math.floor(p.length / 3)), step = Math.max(1, Math.ceil(n / 12000));
        const css = getComputedStyle(document.documentElement);
        const acc = (css.getPropertyValue('--sp-accent') || '#2f6bff').trim() || '#2f6bff';
        const ink = (css.getPropertyValue('--sp-ink') || '#888').trim() || '#888';
        let a = 0.6, raf = 0, drag = null;
        const draw = () => {
            if (!cv.isConnected) { if (raf) cancelAnimationFrame(raf); raf = 0; return; }
            const g = cv.getContext('2d'), W = cv.width, H = cv.height, s = Math.min(W, H) / 2300;
            g.clearRect(0, 0, W, H);
            const ca = Math.cos(a), sa = Math.sin(a);
            for (let i = 0; i < n; i += step) {
                const x = p[i * 3], y = p[i * 3 + 1], z = p[i * 3 + 2];
                const xr = x * ca - z * sa, zr = x * sa + z * ca;
                const k = 1 / (1 + zr / 5200);   // leichte Perspektive
                const ty = t[i];
                g.globalAlpha = Math.max(0.15, Math.min(0.95, 0.55 - zr / 2600));
                g.fillStyle = ty === 2 || ty === 4 ? acc : ink;
                g.fillRect(W / 2 + xr * s * k, H / 2 - y * s * k, ty === 1 ? 1 : 1.6, ty === 1 ? 1 : 1.6);
            }
            g.globalAlpha = 1;
            if (!drag) a += 0.008;
            raf = requestAnimationFrame(draw);
        };
        // Ziehen dreht von Hand
        cv.addEventListener('pointerdown', (e) => { drag = { x: e.clientX, a }; cv.setPointerCapture(e.pointerId); });
        cv.addEventListener('pointermove', (e) => { if (drag) a = drag.a + (e.clientX - drag.x) / 120; });
        const end = () => { drag = null; };
        cv.addEventListener('pointerup', end); cv.addEventListener('pointercancel', end);
        requestAnimationFrame(draw);
        return cv;
    }

    async function showModels() {
        if (!canModels()) return showOverview();
        if (S.dirty && !(await confirmBox('Es gibt ungespeicherte Änderungen. Trotzdem wechseln?', 'Verwerfen', true))) return;
        Object.assign(S, { view: 'models', dirty: false, page: null });
        history.replaceState(null, '', '?bereich=modelle');
        frames = null;
        app.replaceChildren(topbar(), h('div', { class: 'pb-loading' }, '3D-Modelle werden geladen …'));
        let models = [];
        try { models = (await api('models')).models || []; } catch (e) { toast(e.message, 'err'); }
        if (S.view !== 'models') return;
        const mayEdit = canModels(), mayDel = canModels();

        /* ---------- Liste der gespeicherten Modelle ---------- */
        const listBox = h('div', { class: 'pb-rows pb-glb-list' }), countChip = h('span', { class: 'pb-chip' });
        const day = (v) => {
            if (!v) return '';
            const d = typeof v === 'number' ? new Date(v < 1e12 ? v * 1000 : v) : new Date(String(v).replace(' ', 'T'));
            return isNaN(d) ? '' : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
        };
        function paintList() {
            countChip.textContent = String(models.length);
            listBox.replaceChildren(...(models.length ? models.map((m) => {
                return h('div', { class: 'pb-row pb-glb-row' },
                    h('span', { class: 'pb-row-ico' }, icon('box')),
                    h('span', { class: 'pb-row-txt' }, h('b', null, m.name || m.key),
                        h('small', null, [fmtNum(m.points) + ' Punkte', m.size ? fmtBytes(m.size) : '', day(m.created)].filter(Boolean).join(' · ')),
                        m.credit ? h('small', { class: 'pb-glb-credit' }, icon('info'), h('span', null, m.credit)) : h('small', { class: 'pb-glb-credit is-missing' }, 'Kein Bildnachweis eingetragen')),
                    mayDel ? iconBtn('trash', '„' + (m.name || m.key) + '“ löschen', async () => {
                        if (!(await confirmBox('3D-Modell „' + (m.name || m.key) + '“ löschen? Seiten, die es als Motiv zeigen, fallen auf das Standard-Motiv zurück.', 'Löschen', true))) return;
                        try {
                            const r = await api('model_delete', { body: { key: m.key } });
                            models = r.models || models.filter((x) => x.key !== m.key);
                            applyBgLists(r.bg);
                            paintList(); toast('„' + (m.name || m.key) + '“ gelöscht');
                        } catch (e) { toast(e.message, 'err'); }
                    }, 'is-danger') : null);
            }) : [h('p', { class: 'hint' }, 'Noch keine eigenen 3D-Modelle. ' + (mayEdit ? 'Lade oben eine .glb-Datei hoch.' : ''))]));
        }
        paintList();

        /* ---------- Modell hinzufügen ---------- */
        const F = { file: null, info: null, name: '', credit: '', points: MODEL_POINTS, edges: '', data: null, busy: false };
        const fileIn = h('input', { type: 'file', accept: '.glb,model/gltf-binary', hidden: true });
        const dropTxt = h('span', { class: 'pb-glb-drop-txt' });
        const drop = h('div', { class: 'pb-glb-drop', tabindex: '0', role: 'button', 'aria-label': '.glb-Datei auswählen',
            onclick: () => { if (!F.busy) fileIn.click(); }, onkeydown: (e) => { if ((e.key === 'Enter' || e.key === ' ') && !F.busy) { e.preventDefault(); fileIn.click(); } } },
        icon('upload'), dropTxt, fileIn);
        const paintDrop = () => dropTxt.replaceChildren(F.file
            ? h('span', null, h('b', null, F.file.name), h('small', null, fmtBytes(F.file.size) + (F.info ? ' · ' + fmtNum(F.info.triangles) + ' Dreiecke' : '') + ' – andere Datei wählen oder hierher ziehen'))
            : h('span', null, h('b', null, '.glb-Datei hierher ziehen oder auswählen'), h('small', null, '3D-Modell im Format glTF Binary – wird nur in deinem Browser gelesen, nicht hochgeladen.')));
        paintDrop();
        ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { if (F.busy || !e.dataTransfer || !Array.from(e.dataTransfer.types || []).includes('Files')) return; e.preventDefault(); drop.classList.add('is-drop'); }));
        drop.addEventListener('dragleave', () => drop.classList.remove('is-drop'));
        drop.addEventListener('drop', (e) => { drop.classList.remove('is-drop'); if (F.busy || !e.dataTransfer || !e.dataTransfer.files.length) return; e.preventDefault(); pickFile(e.dataTransfer.files[0]); });
        fileIn.addEventListener('change', () => { if (fileIn.files[0]) pickFile(fileIn.files[0]); fileIn.value = ''; });

        const nameIn = h('input', { class: 'input', type: 'text', maxlength: '60', placeholder: 'z. B. Meine Kamera', oninput: (e) => { F.name = e.target.value; } });
        const creditIn = h('input', { class: 'input', type: 'text', maxlength: '300', placeholder: 'z. B. Eigenes Modell · oder: „Kamera“ von Max Muster (CC BY 4.0), sketchfab.com/…',
            oninput: (e) => { F.credit = e.target.value; creditIn.classList.remove('is-invalid'); } });
        const ptsVal = h('b', { class: 'pb-glb-val' });
        const ptsIn = h('input', { class: 'pb-range', type: 'range', min: '5000', max: '40000', step: '1000', 'aria-label': 'Punktzahl',
            oninput: (e) => { F.points = +e.target.value; ptsVal.textContent = fmtNum(F.points) + ' Punkte'; stale(); } });
        const edgeVal = h('b', { class: 'pb-glb-val' });
        const edgeIn = h('input', { class: 'pb-range', type: 'range', min: '0', max: '60', step: '5', 'aria-label': 'Kanten betonen',
            oninput: (e) => { F.edges = +e.target.value / 100; edgeVal.textContent = e.target.value + ' %'; stale(); } });
        const prog = h('div', { class: 'pb-mprog pb-glb-prog', hidden: true, role: 'status', 'aria-live': 'polite' });
        const progBar = h('i'), progTxt = h('span'), progStat = h('small');
        prog.append(h('div', { class: 'pb-mprog-t' }, icon('layers'), progTxt, progStat), h('div', { class: 'pb-mprog-bar' }, progBar));
        const result = h('div', { class: 'pb-glb-result' });
        const convBtn = btn('Umwandeln', 'layers', () => convert(), 'btn-primary');
        const err = h('div', { class: 'pb-glb-err', hidden: true });
        const showErr = (msg) => { err.hidden = !msg; err.replaceChildren(msg ? h('div', { class: 'notice err' }, icon('shield'), h('div', null, h('p', null, msg))) : ''); };
        const edgeDefault = () => 0.45;

        function paintAll() {
            ptsIn.value = String(F.points); ptsVal.textContent = fmtNum(F.points) + ' Punkte';
            if (F.edges === '') { edgeIn.value = String(Math.round(edgeDefault() * 100)); edgeVal.textContent = edgeIn.value + ' %'; }
            convBtn.disabled = !F.file || F.busy;
            [nameIn, creditIn, ptsIn, edgeIn].forEach((x) => { x.disabled = F.busy; });
        }
        // Einstellung geändert → vorhandenes Ergebnis passt nicht mehr
        function stale() {
            if (!F.data) return;
            F.data = null;
            result.replaceChildren(h('p', { class: 'hint' }, 'Einstellungen geändert – bitte neu umwandeln.'));
        }
        async function pickFile(file) {
            showErr('');
            if (!/\.glb$/i.test(file.name)) { showErr('Bitte eine .glb-Datei wählen (glTF Binary). .gltf mit separaten Dateien, .fbx oder .obj lassen sich z. B. in Blender als .glb exportieren.'); return; }
            F.file = file; F.info = null; F.data = null;
            result.replaceChildren();
            paintDrop(); paintAll();
            let lib;
            try { lib = await loadGlbLib(); } catch (e) { showErr(e.message); return; }
            try {
                F.info = lib.inspect(await file.arrayBuffer());
            } catch (e) { F.file = null; paintDrop(); paintAll(); showErr(e.message); return; }
            if (F.info.compressed) {
                showErr('Dieses Modell ist komprimiert (' + F.info.compressed.join(', ') + ') und kann im Browser nicht gelesen werden. Bitte ohne Kompression exportieren – in Blender beim glTF-Export „Komprimierung“ (Draco) ausschalten.');
                F.file = null; F.info = null; paintDrop(); paintAll(); return;
            }
            // Name aus dem Dateinamen
            if (!F.name.trim()) {
                F.name = file.name.replace(/\.glb$/i, '').replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 60);
                nameIn.value = F.name;
            }
            paintDrop(); paintAll();
            if (file.size > 150 * 1048576) toast('Große Datei (' + fmtBytes(file.size) + ') – die Umwandlung kann eine Weile dauern und braucht viel Arbeitsspeicher.');
        }
        async function convert() {
            if (!F.file || F.busy) return;
            showErr('');
            F.busy = true; F.data = null; paintAll();
            result.replaceChildren();
            prog.hidden = false; progBar.style.width = '0%'; progTxt.textContent = 'Umwandler wird geladen …'; progStat.textContent = '';
            const t0 = performance.now();
            try {
                const lib = await loadGlbLib();
                const buf = await F.file.arrayBuffer();   // je Umwandlung frisch lesen: der Puffer wird an den Worker übergeben
                let info = null;
                const data = await lib.convert(buf, {
                    points: F.points, name: F.name.trim(), credit: F.credit.trim(),
                    edges: F.edges === '' ? edgeDefault() : F.edges, fixNormals: true,
                }, (f, text, inf) => {
                    progBar.style.width = Math.round(Math.max(0, Math.min(1, f)) * 100) + '%';
                    progTxt.textContent = text || 'Wird umgewandelt …';
                    const s = (performance.now() - t0) / 1000;
                    progStat.textContent = s >= 2 ? Math.round(s) + ' s' : '';
                    if (inf) info = inf;
                });
                F.data = data;
                showResult(info);
            } catch (e) {
                showErr(e.message || 'Umwandlung fehlgeschlagen.');
            } finally {
                F.busy = false; prog.hidden = true; paintAll();
            }
        }
        function showResult(info) {
            const d = F.data;
            const kb = JSON.stringify(d).length;
            const facts = [fmtNum(d.n) + ' Punkte', fmtBytes(kb),
                info ? fmtNum(info.triangles) + ' Dreiecke gelesen' : ''].filter(Boolean);
            const save = btn('Speichern', 'save', async () => {
                const name = F.name.trim(), credit = F.credit.trim();
                if (!name) { toast('Bitte einen Namen eingeben.', 'err'); nameIn.focus(); return; }
                if (!credit) { toast('Bitte den Bildnachweis bzw. die Lizenz eintragen.', 'err'); creditIn.classList.add('is-invalid'); creditIn.focus(); return; }
                // Name und Nachweis dürfen sich nach dem Umwandeln noch ändern – stehen auch in der Punktwolke (m)
                const data = Object.assign({}, F.data, { m: Object.assign({}, F.data.m || {}, { name, credit }) });
                save.disabled = true; save.querySelector('span').textContent = 'Wird gespeichert …';
                try {
                    const r = await api('model_save', { body: { name, kind: 'object', credit, data } });
                    models = r.models || models;
                    applyBgLists(r.bg);
                    paintList();
                    toast('„' + name + '“ gespeichert – jetzt unter „Motiv wählen → Objekte“');
                    // Formular leeren
                    Object.assign(F, { file: null, info: null, name: '', credit: '', data: null, edges: '', points: MODEL_POINTS });
                    nameIn.value = ''; creditIn.value = '';
                    result.replaceChildren(); paintDrop(); paintAll();
                } catch (e) { toast(e.message, 'err'); save.disabled = false; save.querySelector('span').textContent = 'Speichern'; }
            }, 'btn-primary');
            result.replaceChildren(
                h('div', { class: 'pb-glb-prev' }, pointPreview(d), h('small', { class: 'hint' }, 'Vorschau – ziehen zum Drehen')),
                h('div', { class: 'pb-glb-facts' }, h('b', null, 'Umgewandelt'), h('span', { class: 'hint' }, facts.join(' · ')),
                    h('div', { class: 'btn-row' }, save, btn('Verwerfen', null, () => { F.data = null; result.replaceChildren(); }, 'btn-ghost'))));
        }
        paintAll();

        const fld = (label, input, hint) => h('div', { class: 'field' }, h('label', { class: 'label' }, label), input, hint ? h('span', { class: 'hint' }, hint) : null);
        const addCard = mayEdit ? h('section', { class: 'pb-card pb-glb-add' },
            h('div', { class: 'pb-card-head' }, h('h2', null, 'Modell hinzufügen')),
            h('div', { class: 'pb-form' },
                drop, err,
                fld('Name', nameIn),
                fld('Bildnachweis / Lizenz (Pflichtfeld)', creditIn, 'Nur eigene Modelle oder solche mit passender Lizenz, z. B. CC BY – Namensnennung hier eintragen.'),
                h('div', { class: 'field' }, h('span', { class: 'label pb-glb-lab' }, 'Punktzahl', ptsVal), ptsIn,
                    h('span', { class: 'hint' }, 'Mehr Punkte = feinere Form, aber größere Datei und mehr Rechenarbeit für Besucher. Üblich sind etwa 20.000.')),
                h('div', { class: 'field' }, h('span', { class: 'label pb-glb-lab' }, 'Kanten betonen', edgeVal), edgeIn,
                    h('span', { class: 'hint' }, 'Anteil der Punkte auf Knicken und Fugen – lässt die Form wie gezeichnet wirken.')),
                h('div', { class: 'btn-row' }, convBtn),
                prog, result)) : null;

        app.replaceChildren(topbar(), h('main', { class: 'pb-list pb-view pb-glb' },
            viewHead('Gestaltung', '3D-Modelle', null, 'Eigene Objekte für die Hintergrund-Animation. Die .glb-Datei wird nur in deinem Browser in eine Punktwolke umgewandelt – zum Server geht allein die Punktwolke.'),
            addCard,
            h('section', { class: 'pb-card' }, h('div', { class: 'pb-card-head' }, h('h2', null, 'Gespeicherte Modelle'), countChip), listBox)));
        // Umwandler schon im Hintergrund laden – die erste Umwandlung startet dann ohne Wartezeit
        if (mayEdit) loadGlbLib().catch(() => { /* Fehler zeigt erst die Umwandlung */ });
    }

    /* ================================================================== START */
    const qs = new URLSearchParams(location.search);
    const startSlug = qs.get('seite'), startCol = qs.get('bereich'), startSet = qs.get('einstellungen');
    if (IS_PB) {
        // Pagebuilder: nur Seitenliste und Editor
        // &einst=seo (z. B. aus der Arbeitsliste der Übersicht): gleich den Bereich in „Seite“ öffnen
        if (startSlug) openPage(startSlug).then(() => {
            if (S.view !== 'edit') { showList(); return; }
            const es = qs.get('einst');
            if (es && PSET[es]) { S.tab = 'page'; S.pset = es; renderSide(); }
        });
        else showList();
    } else if (startSet !== null) {
        // &feld=<Schlüssel> springt zu einer Einstellung, &dsec=<Bereich> öffnet einen Design-Bereich (Suche aus dem Pagebuilder)
        openSettings(SCHEMA[startSet] || startSet === 'konto' ? startSet : 'general').then(() => {
            const fk = qs.get('feld'), ds = qs.get('dsec');
            if (fk && S.set) goSetting(S.set.group, fk);
            else if (ds && S.set && S.set.group === 'design' && DSECS[ds]) { DSEC = ds; renderSettingsForm(); }
        });
    }
    else if (startCol === 'seiten' && can('pages')) showList();
    else if (startCol === 'anfragen' && can('messages')) showMessages();
    else if (startCol === 'mediathek' && can('editor')) showMedia();
    else if (startCol === 'modelle' && canModels()) showModels();
    else if (startCol && MY_COLS.includes(startCol)) openCollection(startCol, +qs.get('id') || 0);
    else if (startSlug && can('pages')) openPage(startSlug);
    else showOverview();
    // ältere Uploads ohne verkleinerte Fassungen im Hintergrund nachholen (große Fotos bremsen sonst die Website beim Scrollen)
    if (can('pages') || can('settings') || PERM.content.length) setTimeout(backfillVariants, 2500);
})();
