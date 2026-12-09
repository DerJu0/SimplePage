<?php
/* =====================================================================
   SimplePage – Router
   Alle Seiten kommen aus dem Pagebuilder (Tabelle sp_pages). Die Startseite
   heißt dort „startseite“ und erscheint unter /. Blogbeiträge liegen unter /blog/<slug>.
   Ist SimplePage noch nicht eingerichtet, geht es zum Einrichtungsassistenten (install/).
   ===================================================================== */
declare(strict_types=1);

/* Fehlerseiten (error/): Absturz → saubere 500-Seite statt weißer Seite oder PHP-Meldung.
   Ausgabe wird gepuffert, damit eine halb fertige Seite verworfen werden kann; Details nur ins Fehlerprotokoll. */
require __DIR__ . '/error/_render.php';
ob_start();
$SP_FAIL = function (string $msg): void {
    $ref = strtoupper(bin2hex(random_bytes(4)));
    error_log('SimplePage Fehler ' . $ref . ': ' . $msg);
    sp_error_page(500, $ref);
};
set_exception_handler(fn(Throwable $e) => $SP_FAIL(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()));
register_shutdown_function(function () use ($SP_FAIL) {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        $SP_FAIL($err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
    }
});

require __DIR__ . '/inc/config.php';
define('SP_ROUTER', true);   // Fehlerseiten zeichnen den Zugriff dann nicht selbst auf (passiert hier im Shutdown)

// Noch nicht eingerichtet (keine .env bzw. keine Datenbank-Angaben): zum Einrichtungsassistenten
if (!sp_installed()) {
    header('Location: ' . url('install/'), true, 302);
    exit;
}

// Live-Zugriffe (Verwaltung → Live-Zugriffe, inc/live.php): jede Antwort des Routers mit Status – auch 404, 500, Weiterleitungen
register_shutdown_function(function () {
    require_once __DIR__ . '/inc/live.php';
    live_log_request(!empty($GLOBALS['authed']) ? 'angemeldeter Bearbeiter' : '');
});

// Nach jeder Seite (Antwort ist schon raus): ggf. automatisches Backup, Mail-Warteschlange, Aufbewahrungsfristen – je mit eigener Drossel
register_shutdown_function(function () {
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    try {
        if (function_exists('cfg') && function_exists('db_ok') && db_ok() && cfg('backupAuto')) {   // wöchentliches Backup (Opt-in)
            require_once __DIR__ . '/inc/backup.php';
            backup_maintenance();
        }
        if (function_exists('db_ok') && db_ok()) {
            require_once __DIR__ . '/inc/ops.php';
            ops_maintenance();
        }
    } catch (Throwable $e) {
        error_log('SimplePage Wartung: ' . $e->getMessage());
    }
});
require __DIR__ . '/inc/data.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/sections.php';
require __DIR__ . '/inc/contact.php';
require __DIR__ . '/inc/blocks.php';
require __DIR__ . '/inc/pages.php';
// Signal-Check (Bot-Schutz): Anfragen des Captcha-Bausteins beantworten (POST mit Kopfzeile X-SP-Cap) – vor allem anderen
if (!empty($_SERVER['HTTP_X_SP_CAP'])) {
    require_once __DIR__ . '/inc/captcha.php';
    captcha_handle_request();
}
require __DIR__ . '/inc/collections.php';
require __DIR__ . '/inc/settings.php';

// Pfad relativ zum Projektordner ermitteln
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (BASE !== '' && str_starts_with($path, BASE)) {
    $path = substr($path, strlen(BASE));
}
$path = trim($path, '/');
if ($path === 'index.php') {
    $path = '';
}
$ROUTE = strtolower($path);

// Verwaltung: kurze Adressen
if (in_array($ROUTE, ['login', 'anmelden', 'admin', 'panel'], true)) {
    header('Location: ' . url('verwaltung/'), true, 302);
    exit;
}

// robots.txt und sitemap.xml werden aus den Einstellungen in der Verwaltung erzeugt
if ($ROUTE === 'robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo robots_txt();
    exit;
}
if ($ROUTE === 'sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo sitemap_xml();
    seo_files_write();   // Dateikopie im Webordner auf Stand halten (z. B. nach Datenbank-Änderungen ohne Verwaltung)
    exit;
}

// Eigene API (/api/v1/…, Einstellungen → Schnittstellen → API): JSON, eigener Schlüssel statt Anmeldung – vor Bildschutz und
// Wartungsseite (ohne Datenbank antwortet sie selbst mit 503 als JSON)
if ($ROUTE === 'api' || str_starts_with($ROUTE, 'api/')) {
    require __DIR__ . '/inc/publicapi.php';
    api_handle($ROUTE);
}

// Datenbank nicht erreichbar: Wartungsseite (503) statt leerer Seite
if (!db_ok()) {
    sp_error_page(503);
}

// Bildschutz: Besucherausweis (Cookie) ausstellen, Bildadressen bekommen ab hier einen Schlüssel (inc/imgguard.php).
// Erst nach robots.txt/sitemap.xml – dort sollen die Bildadressen ohne wechselnden Schlüssel stehen.
require_once __DIR__ . '/inc/imgguard.php';
img_pass_issue();

$authed = pb_viewer('pages');   // Entwürfe/geplante/geschützte Seiten nur für gültige Sitzungen mit Seiten-Recht

// Blogbeiträge liegen unter /blog/<adresse>; die Kurzadresse /<adresse> leitet dauerhaft dorthin um
if (isset($POSTS[$ROUTE]) && !pb_load($ROUTE)) {
    header('Location: ' . post_url($ROUTE), true, 301);
    exit;
}
$POST_ROUTE = str_starts_with($ROUTE, 'blog/') ? substr($ROUTE, 5) : '';   // Adresse des Beitrags oder ''
// Vorschau-Link (…?vorschau=TOKEN): Entwurf / geplante Seite / ausgeblendeten Beitrag ohne Anmeldung zeigen – nie für Suchmaschinen
$PREVIEW_OK = !$authed && preview_token_ok($ROUTE);
if ($PREVIEW_OK) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store');
    if ($POST_ROUTE !== '' && !isset($POSTS[$POST_ROUTE]) && ($pp = post_get($POST_ROUTE, true))) {
        $POSTS[$POST_ROUTE] = $pp;   // ausgeblendeter/geplanter Beitrag – nur für diesen Aufruf
    }
}
$isPost = fn() => $POST_ROUTE !== '' && isset($POSTS[$POST_ROUTE]);

// Wartungsmodus (Einstellungen → Design → Wartungsmodus): Besucher sehen nur die Wartungsseite (503);
// angemeldete Bearbeiter und Vorschau-Links sehen die Website (mit Hinweis unten, inc/layout.php)
if (cfg('maint') && !$authed && !$PREVIEW_OK) {
    sp_maint_page();
}

if ($ROUTE === HOME_SLUG) {                    // /startseite → /
    header('Location: ' . url(''), true, 301);
    exit;
}
// eigene Inhaltsarten: /<base> (Übersicht) und /<base>/<adresse> (Eintrag)
$parts = explode('/', $ROUTE, 2);
foreach (custom_collections() as $CC) {
    if ($parts[0] === $CC['base'] && preg_match('~^[a-z0-9-]*$~', $parts[1] ?? '')) {
        $CC_SLUG = $parts[1] ?? '';
        require __DIR__ . '/pages/sammlung.php';
        exit;
    }
}
$pbPage = pb_load($ROUTE === '' ? HOME_SLUG : $ROUTE);
// Beitragsseite aus Bausteinen (/blog/<adresse>): nur, solange der Beitrag selbst veröffentlicht ist (Angemeldete sehen sie immer)
if ($pbPage && $POST_ROUTE !== '' && !$authed && !isset($POSTS[$POST_ROUTE]) && post_get($POST_ROUTE, true)) {
    $pbPage = null;
}
if ($pbPage && !$authed && !$PREVIEW_OK && pb_expired($pbPage) && ($pbPage['expireTo'] ?? '') !== '' && $pbPage['expireTo'] !== $pbPage['slug']) {
    header('Location: ' . url(pb_route($pbPage['expireTo'])), true, 302);   // Ablaufdatum erreicht → Weiterleitung (vorübergehend)
    exit;
}
if ($pbPage && (pb_live($pbPage) || $authed || $PREVIEW_OK)) {   // geplante Seiten erst ab ihrem Zeitpunkt (Angemeldete/Vorschau-Link vorher)
    pb_render_page($pbPage);                   // Entwürfe nur für angemeldete Bearbeiter sichtbar
} elseif ($ROUTE === '' && $pbPage) {
    sp_soon_page();                            // Startseite auf „Entwurf“ (oder geplant) → „Wir sind bald wieder für Sie da“ (503)
} elseif ($isPost()) {
    global $POST_SLUG;
    $POST_SLUG = $POST_ROUTE;
    require __DIR__ . '/pages/beitrag.php';
} elseif (($to = redirect_target($ROUTE)) !== null) {
    header('Location: ' . url(pb_route($to)), true, 301);   // Seite wurde umbenannt → neue Adresse
    exit;
} else {
    sp_error_page(404);                        // Fehlerseite aus error/
}
exit;
