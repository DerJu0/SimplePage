<?php /* Wird nur in der Pagebuilder-Vorschau eingebunden: Klick auf einen Baustein wählt ihn im Editor aus, Links führen nicht weg. */ ?>
<script>
(function () {
    document.addEventListener('click', function (e) {
        var block = e.target.closest('[data-pb]');
        var link = e.target.closest('a[href]');
        if (link) e.preventDefault();
        // Link auf ein Pop-up dieser Seite (#Name) → in der Vorschau trotzdem öffnen
        var pop = link && link.hash && document.getElementById(decodeURIComponent(link.hash.slice(1)));
        if (pop && pop.tagName === 'DIALOG' && window.SPPop) { window.SPPop(pop.id); return; }
        if (block && !e.target.closest('[data-gallery]')) {
            e.preventDefault();
            parent.postMessage({ pbSelect: +block.getAttribute('data-pb') }, location.origin);
        }
    }, true);
    window.addEventListener('message', function (e) {
        if (e.origin !== location.origin || !e.data) return;
        if ('pbHighlight' in e.data) {
            document.querySelectorAll('.pb-selected').forEach(function (n) { n.classList.remove('pb-selected'); });
            var t = document.querySelector('[data-pb="' + e.data.pbHighlight + '"]');
            if (t) { t.classList.add('pb-selected'); if (e.data.scroll) t.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        }
    });
    document.querySelectorAll('form').forEach(function (f) { f.addEventListener('submit', function (e) { e.preventDefault(); }); });
    parent.postMessage({ pbReady: true }, location.origin);
})();
</script>
