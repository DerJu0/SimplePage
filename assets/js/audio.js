/* =====================================================================
   SimplePage – Hintergrundmusik (Einstellungen → Musik, Element aus bgm_tag() in inc/settings.php)
   - Kein Schalter für Besucher: an/aus und die Datei bestimmt nur die Verwaltung.
   - Startet automatisch, sobald der Browser es erlaubt. Chrome, Safari und Firefox verbieten Ton ohne Zutun –
     dann beginnt die Musik beim ersten Klick, Tippen oder Tastendruck irgendwo auf der Seite.
   - Stelle im Titel in sessionStorage → beim Seitenwechsel geht es an derselben Stelle weiter.
   - Sanftes Einblenden, Endlosschleife, Pause solange der Tab im Hintergrund ist.
   ===================================================================== */
(function () {
    'use strict';
    var cfg = document.querySelector('[data-bgm]');
    if (!cfg || cfg.dataset.ready) return;
    cfg.dataset.ready = '1';
    // „Auch auf Handys“ aus → auf Touch-Geräten nichts laden
    if (cfg.dataset.mobile === '0' && window.matchMedia && matchMedia('(hover: none) and (pointer: coarse)').matches) return;
    var POS = 'sp-bgm-pos';
    var vol = Math.min(1, Math.max(0.05, parseFloat(cfg.dataset.vol) || 0.35));
    var fade = 0, playing = false, hiddenPause = false;
    var read = function () { try { return parseFloat(sessionStorage.getItem(POS)); } catch (e) { return NaN; } };
    var save = function () { try { if (playing && !audio.paused) sessionStorage.setItem(POS, String(audio.currentTime)); } catch (e) { /* privat */ } };

    var audio = new Audio();
    audio.src = cfg.dataset.src;
    audio.loop = true;
    audio.preload = 'auto';
    audio.volume = 0;
    var pos = read();
    if (pos > 0) audio.addEventListener('loadedmetadata', function () { if (pos < audio.duration) audio.currentTime = pos; }, { once: true });

    function ramp(to) {
        cancelAnimationFrame(fade);
        var from = audio.volume, t0 = performance.now(), dur = 1200;
        (function step(now) {
            var k = Math.min(1, (now - t0) / dur);
            audio.volume = Math.max(0, Math.min(1, from + (to - from) * k));
            if (k < 1) fade = requestAnimationFrame(step);
        })(t0);
    }
    var EVENTS = ['pointerdown', 'pointerup', 'click', 'touchend', 'keydown'];
    function unarm() { EVENTS.forEach(function (t) { document.removeEventListener(t, onGesture, true); }); }
    function arm() { EVENTS.forEach(function (t) { document.addEventListener(t, onGesture, true); }); }
    function onGesture() { start(); }
    function start() {
        if (playing || document.hidden) return;
        var p = audio.play();
        if (p && p.then) {
            p.then(function () { playing = true; cfg.dataset.state = 'playing'; unarm(); ramp(vol); },
                function () { cfg.dataset.state = 'waiting'; arm(); });   // blockiert → beim nächsten Klick/Tippen
        } else { playing = true; cfg.dataset.state = 'playing'; unarm(); ramp(vol); }
    }

    /* Für den Baustein „Musik“ (Waveform, assets/js/blocks.js): Player, Zustand und – für „Live“ – ein Analyser.
       Der Analyser hängt die Musik in einen AudioContext. Das geschieht erst, wenn sie schon spielt (Browser hat Ton erlaubt)
       und der Context wirklich läuft – sonst würde die Musik stumm. Einmal verbunden bleibt es so (geht nur einmal je Element). */
    var an = null, anCtx = null, anTry = false, anWait = 0;
    function analyser() {
        if (an || anTry || !playing || Date.now() < anWait) return an;
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) { anTry = true; return null; }
        anTry = true;
        var ctx;
        try { ctx = new AC(); } catch (e) { return null; }
        ctx.resume().then(function () {
            if (ctx.state !== 'running') { ctx.close(); anTry = false; anWait = Date.now() + 5000; return; }   // später noch einmal
            try {
                var src = ctx.createMediaElementSource(audio), a = ctx.createAnalyser();
                a.fftSize = 256; a.smoothingTimeConstant = 0.82;
                src.connect(a); a.connect(ctx.destination);
                an = a; anCtx = ctx;
            } catch (e) { ctx.close(); }
        }, function () { ctx.close(); anTry = false; anWait = Date.now() + 5000; });
        return null;
    }
    window.SP_BGM = { audio: audio, state: function () { return cfg.dataset.state || 'waiting'; }, analyser: analyser };
    try { document.dispatchEvent(new CustomEvent('sp:bgm')); } catch (e) { /* alter Browser */ }

    setInterval(save, 2000);
    window.addEventListener('pagehide', save);
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (playing && !audio.paused) { save(); hiddenPause = true; audio.pause(); cfg.dataset.state = 'paused'; }
        } else if (hiddenPause) {
            hiddenPause = false;
            if (anCtx && anCtx.state !== 'running') anCtx.resume();   // Safari unterbricht den Context im Hintergrund
            audio.play().then(function () { cfg.dataset.state = 'playing'; }, function () { playing = false; cfg.dataset.state = 'waiting'; arm(); });
        } else if (!playing) start();
    });
    start();
})();
