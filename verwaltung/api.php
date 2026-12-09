<?php
/* =====================================================================
   SimplePage Verwaltung – Schnittstelle für Verwaltung und Pagebuilder (JSON)
   Alle Aktionen nur angemeldet; ändernde Aktionen nur per POST mit CSRF-Token.
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

if (!db_ok()) {
    pb_json(['error' => 'Die Verwaltung ist gerade nicht erreichbar. Bitte später erneut versuchen.'], 503);   // keine Details nach außen
}
if (!pb_authed()) {
    pb_json(['error' => 'Bitte melde dich erneut an.', 'auth' => false], 401);
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
// Lesende Aktionen schreiben nichts in die Sitzung → gleich freigeben, damit parallele Anfragen nicht warten
// (z. B. Mediathek, Übersicht, Backup-Download, Vorschaubilder)
if ($method === 'GET') {
    sess_release();
}

if ($method === 'POST' && !pb_csrf_ok($_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? null))) {
    pb_json(['error' => 'Sicherheits-Token abgelaufen. Bitte lade die Seite neu.'], 403);
}
// Nach Änderungen an Seiten, Inhalten oder Einstellungen: robots.txt + sitemap.xml als Dateien aktualisieren
if ($method === 'POST' && in_array($action, ['save', 'delete', 'entry_save', 'entry_delete', 'entry_reorder', 'settings_save'], true)) {
    register_shutdown_function('seo_files_write');
}
// Webhooks: neu veröffentlichte Blogbeiträge/Seiten gleich nach dem Speichern melden (inc/webhooks.php)
if ($method === 'POST' && in_array($action, ['save', 'entry_save', 'entry_bulk', 'post_page'], true)) {
    register_shutdown_function(function () {
        try { require_once ROOT . '/inc/webhooks.php'; if (wh_cfg()['hooks']) wh_scan(); } catch (Throwable $e) { error_log('SimplePage Webhook-Scan: ' . $e->getMessage()); }
    });
}
$body = [];
if ($method === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
}
if ($method === 'POST') {   // Änderungsprotokoll: wird bei erfolgreicher Antwort geschrieben (pb_json → audit_flush)
    audit_request('verwaltung', $action, $body ?: array_merge($_POST, isset($_FILES['file']['name']) ? ['name' => (string) $_FILES['file']['name']] : []));
}

/* Rechte: jede Aktion braucht ein bestimmtes Recht (siehe pb_can in inc/bootstrap.php).
   Nicht aufgeführte Aktionen sind nur für Administratoren – neue Aktionen sind damit nie versehentlich offen. */
$NEED = [
    'GET list' => 'any', 'GET overview' => 'any', 'GET account' => 'any', 'POST password' => 'any', 'POST logout' => 'any',
    'GET media' => 'editor', 'GET media_library' => 'editor', 'POST upload' => 'editor', 'POST upload_variant' => 'editor', 'POST audio_upload' => 'settings.audio',
    'GET media_unused' => 'settings.media', 'POST media_cleanup' => 'settings.media',
    'GET img_guard_log' => 'settings.media', 'POST img_guard_log_clear' => 'settings.media',
    'GET load' => 'pages', 'POST save' => 'pages', 'GET versions' => 'pages', 'GET version' => 'pages', 'POST delete' => 'pages.delete', 'GET page_media' => 'pages.delete', 'POST slug' => 'pages', 'GET nav' => 'pages', 'POST nav_save' => 'pages.nav',
    'GET bg_images' => 'editor', 'POST bg_image_save' => 'editor', 'POST bg_image_delete' => 'editor',   // zusätzlich: Pagebuilder oder Design (in der Aktion)
    'GET templates' => 'pages', 'POST template_save' => 'pages.templates', 'POST template_delete' => 'pages.templates', 'POST media_delete' => 'pages.delete',
    'GET settings' => 'settings', 'POST settings_save' => 'settings',   // welche Gruppen: settings.<gruppe>, geprüft in settings_save
    'GET entries' => 'content', 'GET entry' => 'content', 'POST entry_save' => 'content', 'POST entry_delete' => 'content.delete', 'POST entry_reorder' => 'content', 'POST entry_bulk' => 'content',
    'GET post_page' => 'content', 'POST post_page' => 'pages', 'POST preview_link' => 'editor',
    'GET messages' => 'messages', 'POST message_status' => 'messages.manage', 'POST message_delete' => 'messages.delete',
    // Schema 14: Sitzungen (jeder für sich), Suche (je Bereich geprüft), Mediathek-Ordner, Teilen-Vorschau, Angebote/Verträge
    'GET sessions' => 'any', 'POST session_revoke' => 'any', 'POST sessions_revoke' => 'any', 'GET search' => 'any',
    'POST media_meta' => 'editor', 'GET og_preview' => 'editor',
    // eigene 3D-Modelle (Hintergrund-Animation)
    'POST google_verify_upload' => 'settings.sitemap', 'POST google_verify_delete' => 'settings.sitemap',   // Google-Bestätigungsdatei (Einstellungen → Sitemap)
    'GET models' => 'editor', 'POST model_save' => 'settings.design', 'POST model_delete' => 'settings.design',
    // GET audit, mail_queue, mail_view, privacy_* und POST mail_*, privacy_delete: nur Administratoren (nicht aufgeführt)
];
$need = $NEED["$method $action"] ?? 'admin';
// Inhaltsart für die Rechteprüfung: dieselbe, mit der die Aktion arbeitet (POST: aus dem Body). Widersprechen sich Adresse und Body,
// wird abgelehnt – sonst ließe sich mit ?c=<erlaubt> und {"c":"<fremd>"} das Recht je Inhaltsart umgehen.
$collGet  = isset($_GET['c']) ? (string) $_GET['c'] : null;
$collBody = is_array($body ?? null) && isset($body['c']) ? (string) $body['c'] : null;
if ($collGet !== null && $collBody !== null && $collGet !== $collBody) {
    pb_json(['error' => 'Ungültige Anfrage (Bereich passt nicht zusammen).'], 400);
}
$coll = $collBody ?? $collGet ?? '';
if ($need !== 'any' && !pb_can($need, $coll)) {
    pb_json(['error' => 'Dafür fehlt deinem Zugang die Berechtigung. Ein Administrator kann sie unter Verwaltung → Benutzer & Rechte freischalten.', 'perm' => $need], 403);
}

switch ("$method $action") {

    /* ---------- Seiten ---------- */
    case 'GET list':
        pb_json(['pages' => array_map('pb_public_page', pb_list())]);

    case 'GET load':
        $page = pb_load((string) ($_GET['slug'] ?? ''));
        $page ? pb_json(['page' => pb_public_page($page)]) : pb_json(['error' => 'Seite nicht gefunden.'], 404);

    case 'POST save':
        $in       = $body['page'] ?? [];
        $original = (string) ($body['original'] ?? '');
        $isNew    = $original === '';
        $slug     = pb_slugify((string) ($in['slug'] ?? ''), true);   // Unterordner wie leistungen/fotografie erlaubt
        if ($slug === '') {
            $slug = pb_slugify((string) ($in['title'] ?? ''));
        }
        if (!pb_valid_slug($slug)) {
            pb_json(['error' => 'Die Adresse „' . $slug . '“ ist ungültig oder schon von der Website belegt.', 'field' => 'slug'], 422);
        }
        if (($isNew || $slug !== $original) && pb_load($slug)) {
            pb_json(['error' => 'Unter der Adresse „/' . $slug . '“ gibt es schon eine Seite.', 'field' => 'slug'], 422);
        }
        if (!$isNew && !pb_load($original)) {
            pb_json(['error' => 'Die ursprüngliche Seite existiert nicht mehr.'], 404);
        }
        $in['slug'] = $slug;
        if ($isNew && !pb_can('pages.create')) {
            pb_json(['error' => 'Neue Seiten anlegen darf dein Zugang nicht.', 'perm' => 'pages.create'], 403);
        }
        if (!$isNew) {
            $in['created'] = pb_load($original)['created'] ?? null;
        }
        if (!pb_can('pages.publish')) {   // ohne „Veröffentlichen“: Status bleibt, neue Seiten sind Entwurf
            $in['status'] = $isNew ? 'draft' : (pb_load($original)['status'] ?? 'draft');
        }
        // Passwortschutz: der Browser kennt nur den Platzhalter „*“ (pb_public_page) – den echten Hash hier aus der Datenbank nehmen
        $in['passHash'] = ($in['passHash'] ?? '') === '*' && !$isNew ? (pb_load($original)['passHash'] ?? '') : '';
        if (trim((string) ($in['passNew'] ?? '')) !== '' && mb_strlen(trim((string) $in['passNew'])) < 6) {   // kurze Seiten-Passwörter wären schnell erraten
            pb_json(['error' => 'Das Passwort der Seite braucht mindestens 6 Zeichen.', 'field' => 'passNew'], 422);
        }
        if (!pb_can('admin')) {   // eigenes CSS je Seite: nur Admins – sonst bleibt der bisherige Wert
            $in['pageCss'] = $isNew ? '' : (pb_load($original)['pageCss'] ?? '');
        }
        // Fußzeile umsortiert (Liste im Pagebuilder): '@self' = diese Seite; ihre Position wird hier gesetzt, die übrigen nach dem Speichern
        $footerOrder = null;
        if (is_array($body['footerOrder'] ?? null) && !empty($in['footer'])) {
            $footerOrder = array_slice(array_values(array_unique(array_filter(array_map(fn($s) => $s === '@self' ? $slug : pb_slugify((string) $s, true), $body['footerOrder']), fn($s) => $s !== ''))), 0, 60);
            $pos = array_search($slug, $footerOrder, true);
            if ($pos !== false) $in['menuOrder'] = pb_footer_order_value((int) $pos, count($footerOrder));
        }
        $page = pb_clean_page($in);
        if (!pb_can('admin') && pb_html_foreign($page['blocks'])) {   // Baustein „Eigenes HTML“: neuer/geänderter Code nur durch Admins
            pb_json(['error' => 'Den Code im Baustein „Eigenes HTML“ dürfen nur Administratoren schreiben oder ändern. Bitte die Änderung am HTML-Code rückgängig machen oder einen Administrator bitten.'], 403);
        }
        try {
            if (!pb_save($page, $isNew ? '' : $original)) {
                pb_json(['error' => 'Speichern fehlgeschlagen – die Seite wurde inzwischen verändert oder gelöscht.'], 409);
            }
        } catch (PDOException $e) {
            error_log('SimplePage Pagebuilder save: ' . $e->getMessage());
            pb_json(['error' => $e->getCode() === '23000' ? 'Diese Adresse ist schon vergeben.' : 'Speichern in der Datenbank fehlgeschlagen.', 'field' => $e->getCode() === '23000' ? 'slug' : null], 500);
        }
        // Stand für „Versionen“ ablegen (Notiz vom Browser: Gespeichert / Veröffentlicht / Version wiederhergestellt)
        pb_version_add($page, in_array($body['note'] ?? '', ['Gespeichert', 'Veröffentlicht', 'Version wiederhergestellt'], true) ? $body['note'] : 'Gespeichert');
        if (!$isNew && $slug !== $original) {
            nav_rename($original, $slug);   // Menü-Eintrag zeigt weiter auf die umbenannte Seite
            redirect_add($original, $slug); // alte Adresse leitet dauerhaft (301) auf die neue um
        }
        $footerOrders = $footerOrder !== null ? pb_footer_reorder($footerOrder, $slug) : null;
        pb_json(['ok' => true, 'page' => pb_public_page($page), 'url' => url($slug), 'footerOrders' => $footerOrders]);

    /* ---------- Eigene 3D-Modelle (inc/models.php): Punktwolke wird im Browser aus der .glb erzeugt ---------- */
    case 'GET models':
        pb_json(['models' => array_values(model_list())]);

    case 'POST model_save':
    case 'POST model_delete':
        try {
            if ($action === 'model_save') {
                $m = model_save((string) ($body['name'] ?? ''), (string) ($body['kind'] ?? ''), (string) ($body['credit'] ?? ''), is_array($body['data'] ?? null) ? $body['data'] : []);
                $GLOBALS['SP_AUDIT']['in'] = ['key' => $m['key'], 'name' => $m['name'], 'kind' => $m['kind'], 'points' => $m['points']];   // Protokoll ohne Punktdaten
            } elseif (!model_delete((string) ($body['key'] ?? ''))) {
                pb_json(['error' => 'Modell nicht gefunden.'], 404);
            }
        } catch (InvalidArgumentException $e) {
            pb_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('SimplePage 3D-Modell: ' . $e->getMessage());
            pb_json(['error' => 'Speichern fehlgeschlagen: ' . $e->getMessage()], 500);
        }
        $list = (function () { return array_values(model_list()); })();
        pb_json(['ok' => true, 'model' => isset($m) ? (model_get($m['key']) ?? $m) : null, 'models' => $list,
            'bg' => ['models' => bg_models(true), 'groups' => bg_groups(true), 'objects' => array_keys(model_names('object'))]]);


    /* ---------- Versionen einer Seite (Pagebuilder → „Versionen“) ---------- */
    case 'GET versions':
        pb_json(['versions' => pb_versions((string) ($_GET['slug'] ?? ''))]);

    case 'GET version':
        $v = pb_version_get((string) ($_GET['slug'] ?? ''), (int) ($_GET['id'] ?? 0));
        $v ? pb_json(['page' => pb_public_page($v)]) : pb_json(['error' => 'Version nicht gefunden.'], 404);

    /* ---------- Hauptmenü (obere Leiste) ---------- */
    case 'GET nav':
        pb_json(['items' => nav_items(), 'custom' => nav_saved() !== null, 'max' => NAV_MAX, 'subMax' => NAV_SUB_MAX,
            'pages' => array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'status' => $p['status'], 'route' => pb_route($p['slug'])], pb_list())]);

    case 'POST nav_save':
        try {
            $items = nav_save(is_array($body['items'] ?? null) ? $body['items'] : []);
        } catch (Throwable $e) {
            error_log('SimplePage nav_save: ' . $e->getMessage());
            pb_json(['error' => 'Speichern in der Datenbank fehlgeschlagen.'], 500);
        }
        pb_json(['ok' => true, 'items' => $items]);


    // Bilder, die nur diese Seite verwendet (für den Lösch-Dialog: „… Bilder mitlöschen“)
    case 'GET page_media':
        require_once ROOT . '/inc/media.php';
        $slug = (string) ($_GET['slug'] ?? '');
        $pid = pb_page_id($slug);
        $pg = $pid ? pb_load($slug) : null;
        pb_json(['files' => $pg ? array_map(fn($f) => 'uploads/' . $f, media_page_only($pid, json_encode($pg, JSON_UNESCAPED_SLASHES))) : []]);

    case 'POST delete':
        // nicht endgültig: bleibt mit Löschdatum in der Datenbank (Tabelle sp_pages, deleted_at)
        $slug = (string) ($body['slug'] ?? '');
        $pid = pb_page_id($slug);
        $pg = $pid ? pb_load($slug) : null;
        // optional: Bilder mitlöschen, die nur diese Seite verwendet (vor dem Löschen ermitteln – danach zählt die Seite nicht mehr mit)
        $only = [];
        if (!empty($body['media']) && $pg) {
            require_once ROOT . '/inc/media.php';
            $only = media_page_only($pid, json_encode($pg, JSON_UNESCAPED_SLASHES));
        }
        if (!pb_delete($slug)) {
            pb_json(['error' => 'Seite nicht gefunden.'], 404);
        }
        $gone = 0;
        foreach ($only as $f) {
            $gone += media_unlink($f) ? 1 : 0;
        }
        pb_json(['ok' => true, 'mediaDeleted' => $gone]);

    case 'POST slug':   // Vorschlag für eine Adresse aus dem Titel
        $base = pb_slugify((string) ($body['title'] ?? '')) ?: 'seite';
        $slug = $base;
        for ($n = 2; !pb_valid_slug($slug) || pb_load($slug); $n++) {
            $slug = $base . '-' . $n;
        }
        pb_json(['slug' => $slug]);

    /* ---------- Bilder ---------- */
    case 'GET media_library':   // Bereich „Mediathek“: alle Uploads mit Maßen, Verwendung und Doppelten
        require_once ROOT . '/inc/media.php';
        pb_json(['files' => media_list(), 'folders' => media_folders(), 'canDelete' => pb_can('pages.delete')]);

    case 'GET media':   // Bildauswahl im Editor (schnell, ohne Verwendungssuche) – mit Ordner aus der Mediathek zum Filtern
        require_once ROOT . '/inc/media.php';
        $meta = media_meta();
        $files = [];
        foreach (glob(PB_UPLOAD_DIR . '/*.{jpg,jpeg,png,webp,gif,JPG,JPEG,PNG,WEBP,GIF}', GLOB_BRACE) ?: [] as $f) {
            $files[] = ['path' => 'uploads/' . basename($f), 'url' => url('uploads/' . basename($f)), 'size' => filesize($f), 'time' => filemtime($f),
                'missing' => pb_variants_missing('uploads/' . basename($f)), 'folder' => (string) ($meta[basename($f)]['f'] ?? '')];
        }
        usort($files, fn($a, $b) => $b['time'] <=> $a['time']);
        pb_json(['files' => $files, 'folders' => media_folders()]);

    // Bilder aufräumen (Einstellungen → Bilder & Speicher): ungenutzte Bilder finden bzw. löschen – siehe inc/media.php
    case 'GET media_unused':
        require_once ROOT . '/inc/media.php';
        pb_json(media_scan());

    case 'POST media_cleanup':
        require_once ROOT . '/inc/media.php';
        $r = media_cleanup(is_array($body['paths'] ?? null) ? $body['paths'] : []);
        pb_json(['result' => $r] + media_scan());

    // Bildschutz: abgewiesene Bildabrufe (storage/img-guard.log, inc/imgguard.php)
    case 'GET img_guard_log':
        require_once ROOT . '/inc/imgguard.php';
        pb_json(img_guard_log_read());

    case 'POST img_guard_log_clear':
        require_once ROOT . '/inc/imgguard.php';
        @unlink(IMG_LOG);
        pb_json(img_guard_log_read());

    // Verkleinerte Fassung eines hochgeladenen Bildes (im Browser erzeugt) – siehe PB_IMG_SIZES in inc/blocks.php
    case 'POST upload_variant':
        $orig = (string) ($_POST['path'] ?? '');
        $w = (int) ($_POST['width'] ?? 0);
        $f = $_FILES['file'] ?? null;
        if (!preg_match('~^uploads/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp))$~i', $orig, $m) || !is_file(PB_UPLOAD_DIR . '/' . $m[1]) || !in_array($w, PB_IMG_SIZES, true)) {
            pb_json(['error' => 'Ungültiges Bild.'], 400);
        }
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) {
            pb_json(['error' => 'Fassung konnte nicht hochgeladen werden.'], 400);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $dim = @getimagesize($f['tmp_name']);
        $ext = ['image/webp' => 'webp', 'image/jpeg' => 'jpg'][$mime] ?? null;
        if (!$ext || !$dim || $dim[0] > $w + 2 || $dim[0] < 16) {
            pb_json(['error' => 'Ungültige Fassung.'], 400);
        }
        $dir = PB_UPLOAD_DIR . '/_sizes';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach (['webp', 'jpg'] as $x) {
            @unlink($dir . '/' . $m[1] . '.' . $w . '.' . $x);
        }
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $m[1] . '.' . $w . '.' . $ext)) {
            pb_json(['error' => 'Die Fassung konnte nicht gespeichert werden.'], 500);
        }
        pb_json(['ok' => true]);

    case 'POST upload':
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $max = ini_get('upload_max_filesize');
            pb_json(['error' => 'Upload fehlgeschlagen' . (($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? " (Datei größer als $max)" : '') . '.'], 400);
        }
        if ($f['size'] > PB_MAX_UPLOAD) {
            pb_json(['error' => 'Die Datei ist größer als ' . round(PB_MAX_UPLOAD / 1048576) . ' MB.'], 400);
        }
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!isset($types[$mime]) || !@getimagesize($f['tmp_name'])) {
            pb_json(['error' => 'Nur Bilder im Format JPG, PNG, WebP oder GIF.'], 400);
        }
        if (!is_dir(PB_UPLOAD_DIR)) {
            mkdir(PB_UPLOAD_DIR, 0775, true);
        }
        // Doppelte erkennen: gleiches Bild (gleicher Inhalt, egal welcher Dateiname) liegt schon in der Mediathek → vorhandenes nehmen
        require_once ROOT . '/inc/media.php';
        if (empty($_POST['force']) && ($dup = media_find_duplicate($f['tmp_name']))) {
            pb_json(['ok' => true, 'path' => 'uploads/' . $dup, 'url' => url('uploads/' . $dup), 'missing' => pb_variants_missing('uploads/' . $dup), 'duplicate' => true]);
        }
        $name = pb_slugify(pathinfo((string) $f['name'], PATHINFO_FILENAME)) ?: 'bild';
        $file = substr($name, 0, 40) . '-' . bin2hex(random_bytes(3)) . '.' . $types[$mime];
        if (!move_uploaded_file($f['tmp_name'], PB_UPLOAD_DIR . '/' . $file)) {
            pb_json(['error' => 'Die Datei konnte nicht gespeichert werden.'], 500);
        }
        pb_json(['ok' => true, 'path' => 'uploads/' . $file, 'url' => url('uploads/' . $file), 'missing' => pb_variants_missing('uploads/' . $file)]);

    // Hintergrundmusik (Einstellungen → Musik): Datei nach uploads/audio/ – gespeichert wird sie erst mit „Speichern“ (bgmFile)
    case 'POST audio_upload':
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $max = ini_get('upload_max_filesize');
            pb_json(['error' => 'Upload fehlgeschlagen' . (in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? " (Datei größer als die Server-Grenze von $max)" : '') . '.'], 400);
        }
        if ($f['size'] > BGM_MAX) {
            pb_json(['error' => 'Die Musikdatei ist größer als ' . round(BGM_MAX / 1048576) . ' MB. Tipp: als MP3 mit 128–192 kbit/s speichern.'], 400);
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        // Endung und erkannter Inhalt müssen beide nach Audio aussehen (keine Skripte o. Ä. mit falscher Endung)
        $okMime = preg_match('~^(audio/|video/mp4$|video/ogg$|application/ogg$|application/octet-stream$)~', $mime);
        $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 12);
        $okHead = str_starts_with($head, 'ID3') || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)   // MP3/AAC
            || substr($head, 4, 4) === 'ftyp' || str_starts_with($head, 'OggS') || (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE');
        if (!in_array($ext, BGM_EXT, true) || !$okMime || !$okHead) {
            pb_json(['error' => 'Nur Musikdateien im Format MP3, M4A/AAC, OGG/Opus oder WAV.'], 400);
        }
        if (!is_dir(BGM_DIR)) {
            mkdir(BGM_DIR, 0775, true);
        }
        $name = pb_slugify(pathinfo((string) $f['name'], PATHINFO_FILENAME)) ?: 'musik';
        $file = substr($name, 0, 50) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], BGM_DIR . '/' . $file)) {
            pb_json(['error' => 'Die Datei konnte nicht gespeichert werden.'], 500);
        }
        pb_json(['ok' => true, 'path' => 'uploads/audio/' . $file, 'url' => url('uploads/audio/' . $file), 'size' => (int) $f['size'], 'name' => (string) $f['name']]);

    // Ein Bild (path) oder mehrere (paths, Mediathek → Auswahl → Löschen). Verwendete Bilder bleiben; mit trash=true dürfen
    // Bilder weg, die nur noch in gelöschten Seiten/Einträgen (Papierkorb) stecken.
    case 'POST media_delete':
        require_once ROOT . '/inc/media.php';
        $paths = is_array($body['paths'] ?? null) ? array_slice($body['paths'], 0, 500) : [(string) ($body['path'] ?? '')];
        $r = media_delete_files(array_map('strval', $paths), !empty($body['trash']));
        if (count($paths) === 1 && !$r['deleted']) {   // einzelnes Bild: Grund als Fehler melden (wie bisher)
            pb_json(['error' => $r['skipped'][0]['why'] ?? 'Bild nicht gefunden.'], ($r['skipped'][0]['code'] ?? 404));
        }
        pb_json(['ok' => true] + $r);

    /* Mediathek: Ordner und Schlagwörter (nur zum Ordnen, inc/media.php). Ordner anlegen mit createFolder,
       umbenennen/auflösen mit renameFolder. */
    case 'POST media_meta':
        require_once ROOT . '/inc/media.php';
        if (isset($body['createFolder'])) {
            try {
                $made = media_folder_create((string) $body['createFolder']);
            } catch (InvalidArgumentException $e) {
                pb_json(['error' => $e->getMessage()], 422);
            }
            pb_json(['ok' => true, 'folder' => $made, 'files' => media_list(), 'folders' => media_folders()]);
        }
        if (is_array($body['renameFolder'] ?? null)) {
            media_folder_rename((string) ($body['renameFolder']['from'] ?? ''), (string) ($body['renameFolder']['to'] ?? ''));
        } else {
            media_meta_set(array_slice(is_array($body['paths'] ?? null) ? $body['paths'] : [], 0, 500),
                array_key_exists('folder', $body) ? (string) $body['folder'] : null,
                is_array($body['tags'] ?? null) ? $body['tags'] : null,
                is_array($body['add'] ?? null) ? $body['add'] : [], is_array($body['remove'] ?? null) ? $body['remove'] : []);
        }
        pb_json(['ok' => true, 'files' => media_list(), 'folders' => media_folders()]);

    /* ---------- Website-Inhalte (Blog, Pressefotos, Equipment, Startseite) ---------- */
    case 'GET entries':
        $c = (string) ($_GET['c'] ?? '');
        if (!isset(COLLECTIONS[$c])) {
            pb_json(['error' => 'Unbekannter Bereich.'], 404);
        }
        $def = COLLECTIONS[$c];
        $rows = [];
        foreach (entries($c, false) as $e) {
            $d = $e['data'];
            $thumb = $d['cover'] ?? $d['image'] ?? $d['logo'] ?? ($d['images'][0]['image'] ?? '');
            $sub = (string) ($d[$def['subKey']] ?? '');
            if (($def['dateKey'] ?? '') === $def['subKey'] && $sub !== '') {
                $sub = ($c === 'posts' && $d['published'] > date('Y-m-d') ? 'Geplant ab ' : '') . de_date($sub);   // geplanter Blogbeitrag
            }
            $rows[] = ['id' => $e['id'], 'visible' => $e['visible'], 'title' => (string) ($d[$def['titleKey']] ?? ''), 'sub' => $sub,
                'group' => isset($def['groupKey']) ? $d[$def['groupKey']] : null, 'thumb' => is_string($thumb) ? $thumb : '',
                'view' => isset($def['slugKey']) ? ($d[$def['slugKey']] ?? '') : null];
        }
        // Blog: vorhandene Kategorien und Schlagwörter als Vorschläge im Formular
        pb_json(['entries' => $rows, 'taxonomy' => $c === 'posts' ? post_taxonomy() : null]);

    /* Teilen-Vorschau (inc/ogimage.php): so erscheint ein Beitrag bzw. eine Seite bei WhatsApp, Facebook & Co. */
    case 'GET og_preview':
        require_once ROOT . '/inc/ogimage.php';
        $type = (string) ($_GET['type'] ?? '');
        $slug = (string) ($_GET['slug'] ?? '');
        if ($type === 'post' && ($p = post_get($slug, true))) {
            $t = $p['title'];
            $desc = $p['excerpt'] ?: (string) cfg('description');
            $kick = ($p['tags'][0] ?? '') !== '' ? 'Blog · ' . $p['tags'][0] : 'Blog';
            $photo = $p['cover'] !== '' ? img($p['cover']) : (cfg('ogImage') !== '' ? img(cfg('ogImage')) : '');
            $route = 'blog/' . $slug;
        } elseif ($type === 'page' && ($pg = pb_load($slug))) {
            $t = (string) (($pg['seoTitle'] ?? '') ?: $pg['title']);
            $desc = (string) (($pg['description'] ?? '') ?: cfg('description'));
            $kick = '';   // og_card: „Seite“ bzw. „Startseite“ (wie auf der Website)
            $photo = cfg('ogImage') !== '' ? img(cfg('ogImage')) : '';
            $route = pb_route($slug);
        } else {
            pb_json(['error' => 'Nicht gefunden – bitte zuerst speichern.'], 404);
        }
        $card = cfg('ogAuto') ? og_card($t, $kick, $photo, $desc, $route) : '';
        $img = $card !== '' ? url($card) : ($photo !== '' ? $photo : '');
        pb_json(['image' => $img, 'auto' => (bool) cfg('ogAuto'), 'title' => $t . ' | ' . cfg('siteName'), 'description' => $desc,
            'host' => (string) parse_url(site_url(), PHP_URL_HOST), 'url' => site_url() . '/' . $route]);

    case 'GET entry':
        $c = (string) ($_GET['c'] ?? '');
        $e = isset(COLLECTIONS[$c]) ? entry($c, (int) ($_GET['id'] ?? 0)) : null;
        $e ? pb_json(['entry' => $e]) : pb_json(['error' => 'Eintrag nicht gefunden.'], 404);

    case 'POST entry_save':
        $c = (string) ($body['c'] ?? '');
        if (!isset(COLLECTIONS[$c])) {
            pb_json(['error' => 'Unbekannter Bereich.'], 404);
        }
        $id   = (int) ($body['id'] ?? 0) ?: null;
        if (!$id && !pb_can('content.create', $c)) {
            pb_json(['error' => 'Neue Einträge anlegen darf dein Zugang nicht.', 'perm' => 'content.create'], 403);
        }
        $data = entry_clean($c, is_array($body['data'] ?? null) ? $body['data'] : []);
        if ($id && !entry($c, $id)) {
            pb_json(['error' => 'Der Eintrag existiert nicht mehr.'], 404);
        }
        if ($c === 'posts') {
            if ($data['slug'] === '') {
                $data['slug'] = pb_slugify($data['title']);
            }
            $own = $id ? (entry($c, $id)['data']['slug'] ?? '') : '';
            $reserved = array_diff(pb_reserved(), [$own]);
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['slug']) || in_array($data['slug'], $reserved, true) || pb_load($data['slug']) || post_slug_taken($data['slug'], $id)) {
                pb_json(['error' => 'Die Adresse „/' . $data['slug'] . '“ ist schon vergeben oder ungültig.', 'field' => 'slug'], 422);
            }
            if ($data['published'] === '') {
                $data['published'] = date('Y-m-d');
            }
        }
        if ($c === 'press' && $data['date'] === '') {
            $data['date'] = date('Y-m-d');
        }
        if (!empty(COLLECTIONS[$c]['custom'])) {   // eigene Inhaltsart: Adresse innerhalb der Inhaltsart eindeutig
            if ($data['slug'] === '') {
                $data['slug'] = pb_slugify($data['title']);
            }
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['slug']) || custom_slug_taken($c, $data['slug'], $id)) {
                pb_json(['error' => 'Die Adresse „/' . COLLECTIONS[$c]['base'] . '/' . $data['slug'] . '“ ist schon vergeben oder ungültig.', 'field' => 'slug'], 422);
            }
            if ($data['date'] === '') {
                $data['date'] = date('Y-m-d');
            }
        }
        $whOld = $c === 'posts' && $id ? entry($c, $id) : null;   // Stand vor dem Speichern (Webhooks: Entwurf/geplant/geändert)
        try {
            $id = entry_save($c, $id, $data, !empty($body['visible']));
            if ($c === 'posts') {   // Webhooks nach der Antwort (inc/webhooks.php: wh_post_saved)
                $whArgs = [$id, $whOld, $data, !empty($body['visible'])];
                register_shutdown_function(function () use ($whArgs) {
                    try { require_once ROOT . '/inc/webhooks.php'; wh_post_saved(...$whArgs); } catch (Throwable $e) { error_log('SimplePage Webhook Blog: ' . $e->getMessage()); }
                });
            }
            // Adresse eines Beitrags geändert → seine Seite aus Bausteinen (blog/<adresse>) zieht mit
            if ($c === 'posts' && ($own ?? '') !== '' && $own !== $data['slug']) {
                if (($pg = pb_load('blog/' . $own)) && !pb_load('blog/' . $data['slug'])) {
                    $pg['slug'] = 'blog/' . $data['slug'];
                    pb_save($pg, 'blog/' . $own);
                }
                redirect_add('blog/' . $own, 'blog/' . $data['slug']);   // geteilte Links auf die alte Adresse funktionieren weiter
            }
        } catch (PDOException $e) {
            error_log('SimplePage entry_save: ' . $e->getMessage());
            pb_json(['error' => 'Speichern in der Datenbank fehlgeschlagen.'], 500);
        }
        pb_json(['ok' => true, 'entry' => entry($c, $id)]);

    case 'POST entry_delete':
        $c = (string) ($body['c'] ?? '');
        $old = $c === 'posts' ? entry('posts', (int) ($body['id'] ?? 0)) : null;
        if (!isset(COLLECTIONS[$c]) || !entry_delete($c, (int) ($body['id'] ?? 0))) {
            pb_json(['error' => 'Eintrag nicht gefunden.'], 404);
        }
        if ($old && ($old['data']['slug'] ?? '') !== '') {
            pb_delete('blog/' . $old['data']['slug']);   // zugehörige Beitragsseite mit in den Papierkorb (bleibt in der Datenbank)
        }
        pb_json(['ok' => true]);

    case 'POST entry_bulk':   // mehrere Einträge: sichtbar | verborgen | löschen (Papierkorb)
        $c = (string) ($body['c'] ?? '');
        $do = (string) ($body['do'] ?? '');
        $ids = array_slice(array_values(array_filter(array_map('intval', is_array($body['ids'] ?? null) ? $body['ids'] : []))), 0, 500);
        if (!isset(COLLECTIONS[$c]) || !$ids || !in_array($do, ['show', 'hide', 'delete'], true)) {
            pb_json(['error' => 'Ungültige Anfrage.'], 400);
        }
        if ($do === 'delete') {
            if (!pb_can('content.delete', $c)) pb_json(['error' => 'Löschen darf dein Zugang nicht.', 'perm' => 'content.delete'], 403);
            $n = 0;
            foreach ($ids as $eid) {
                $old = $c === 'posts' ? entry('posts', $eid) : null;
                if (entry_delete($c, $eid)) {
                    $n++;
                    if ($old && ($old['data']['slug'] ?? '') !== '') pb_delete('blog/' . $old['data']['slug']);
                }
            }
            pb_json(['ok' => true, 'n' => $n]);
        }
        $st = db()->prepare('UPDATE sp_entries SET visible = ?, updated_at = NOW() WHERE id = ? AND collection = ? AND deleted_at IS NULL');
        foreach ($ids as $eid) $st->execute([$do === 'show' ? 1 : 0, $eid, $c]);
        pb_json(['ok' => true, 'n' => count($ids)]);

    case 'POST entry_reorder':
        $c = (string) ($body['c'] ?? '');
        if (!isset(COLLECTIONS[$c]) || !is_array($body['ids'] ?? null)) {
            pb_json(['error' => 'Ungültige Anfrage.'], 400);
        }
        entry_reorder($c, array_map('intval', $body['ids']));
        pb_json(['ok' => true]);

    /* ---------- Kontaktanfragen (gespeichert in inc/contact.php → sp_messages) ---------- */
    case 'GET messages':
        $rows = db()->query('SELECT id, category, name, email, phone, subject, message, page, status, mailed, created_at FROM sp_messages WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 500')->fetchAll();
        foreach ($rows as &$r) {
            $r = dec_fields($r, ['category', 'name', 'email', 'phone', 'subject', 'message', 'page']);
            $r['id'] = (int) $r['id'];
            $r['mailed'] = (bool) $r['mailed'];
        }
        unset($r);
        pb_json(['messages' => $rows]);

    case 'POST message_status':
        $st = (string) ($body['status'] ?? '');
        if (!in_array($st, ['new', 'read', 'done'], true)) {
            pb_json(['error' => 'Ungültiger Status.'], 400);
        }
        // eine (id) oder mehrere Anfragen (ids) auf einmal
        $ids = array_slice(array_values(array_filter(array_map('intval', is_array($body['ids'] ?? null) ? $body['ids'] : [(int) ($body['id'] ?? 0)]))), 0, 500);
        $upd = db()->prepare('UPDATE sp_messages SET status = ?, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL');
        foreach ($ids as $mid) $upd->execute([$st, $mid]);
        pb_json(['ok' => true, 'n' => count($ids)]);

    case 'POST message_delete':   // bleibt mit Löschdatum in der Datenbank
        $ids = array_slice(array_values(array_filter(array_map('intval', is_array($body['ids'] ?? null) ? $body['ids'] : [(int) ($body['id'] ?? 0)]))), 0, 500);
        $del = db()->prepare('UPDATE sp_messages SET deleted_at = NOW() WHERE id = ?');
        foreach ($ids as $mid) $del->execute([$mid]);
        pb_json(['ok' => true, 'n' => count($ids)]);

    /* ---------- Vorschau-Link (Entwurf ohne Anmeldung ansehen, 14 Tage gültig) ---------- */
    case 'POST preview_link':
        $route = (string) ($body['route'] ?? '');
        if (str_starts_with($route, 'blog/') && !pb_load($route)) {   // Blogbeitrag ohne eigene Seite
            if (!pb_can('content', 'posts') || !post_get(substr($route, 5), true)) {
                pb_json(['error' => 'Beitrag nicht gefunden.'], 404);
            }
        } elseif (!pb_can('pages') || !pb_load($route === '' ? HOME_SLUG : $route)) {
            pb_json(['error' => 'Seite nicht gefunden – bitte zuerst speichern.'], 404);
        }
        pb_json(['ok' => true] + preview_link($route));

    /* ---------- Blogbeitrag als Seite aus Bausteinen (Pagebuilder-Seite blog/<adresse>) ---------- */
    case 'GET post_page':   // gibt es zu diesem Beitrag schon eine Seite?
        $e = entry('posts', (int) ($_GET['id'] ?? 0));
        $slug = $e ? 'blog/' . ($e['data']['slug'] ?? '') : '';
        $pg = $e ? pb_load($slug) : null;
        pb_json(['slug' => $slug, 'exists' => (bool) $pg, 'live' => $pg ? pb_live($pg) : false, 'blocks' => $pg ? count($pg['blocks']) : 0]);

    case 'POST post_page':  // Seite anlegen – vorbelegt mit den Teilen des Beitrags, dazwischen Platz für eigene Bausteine
        if (!pb_can('content', 'posts')) {
            pb_json(['error' => 'Für den Blog fehlt deinem Zugang die Berechtigung.', 'perm' => 'content'], 403);
        }
        $e = entry('posts', (int) ($body['id'] ?? 0));
        if (!$e || ($e['data']['slug'] ?? '') === '') {
            pb_json(['error' => 'Beitrag nicht gefunden – bitte zuerst speichern.'], 404);
        }
        $d = $e['data'];
        $slug = 'blog/' . $d['slug'];
        if (pb_load($slug)) {
            pb_json(['ok' => true, 'slug' => $slug, 'created' => false]);
        }
        if (!pb_can('pages.create')) {
            pb_json(['error' => 'Neue Seiten anlegen darf dein Zugang nicht.', 'perm' => 'pages.create'], 403);
        }
        $post = fn(array $parts) => ['type' => 'post', 'data' => array_merge(['post' => '', 'meta' => false, 'gallery' => false, 'share' => false, 'more' => false], $parts)];
        $page = pb_clean_page([
            'slug' => $slug, 'title' => 'Blog: ' . $d['title'], 'status' => 'draft', 'noindex' => false,
            'blocks' => [
                $post(['meta' => true]),
                ['type' => 'text', 'data' => ['kicker' => 'Bericht', 'title' => $d['title'],
                    'body' => trim((string) $d['excerpt']) !== '' ? $d['excerpt'] : 'Hier steht dein Text. Füge darunter weitere Bausteine ein – z. B. Zitat, Video, Vorher/Nachher oder Text & Bild.', 'anchor' => '']],
                $post(['gallery' => true]),
                $post(['share' => true, 'more' => true]),
            ],
        ]);
        try {
            pb_save($page);
        } catch (PDOException $ex) {
            error_log('SimplePage post_page: ' . $ex->getMessage());
            pb_json(['error' => 'Die Seite konnte nicht angelegt werden.'], 500);
        }
        pb_json(['ok' => true, 'slug' => $slug, 'created' => true]);

    /* ---------- Backup (inc/backup.php) ---------- */
    case 'GET backups':
        require_once ROOT . '/inc/backup.php';
        $fsBytes = 0;   // kein Fileserver in SimplePage
        bk_init();
        cfg('backupAuto') ? backup_prune(max(1, (int) cfg('backupKeep'))) : bk_clean_parts();   // Aufräumen auch beim Öffnen der Backup-Seite
        pb_json(['backups' => backup_list(), 'fileserverSize' => $fsBytes, 'free' => @disk_free_space(ROOT) ?: null, 'autoProblem' => cfg('backupAuto') ? backup_auto_problem() : '']);

    case 'POST backup_create':
        require_once ROOT . '/inc/backup.php';
        try {
            $r = backup_create(!empty($body['files']), 'manuell');
        } catch (Throwable $e) {
            error_log('SimplePage Backup: ' . $e->getMessage());
            pb_json(['error' => 'Backup fehlgeschlagen: ' . $e->getMessage()], 500);
        }
        pb_json(['ok' => true, 'backup' => $r, 'backups' => backup_list()]);

    case 'POST backup_delete':
        require_once ROOT . '/inc/backup.php';
        $f = backup_file((string) ($body['name'] ?? ''));
        $f ? @unlink($f) : pb_json(['error' => 'Backup nicht gefunden.'], 404);
        pb_json(['ok' => true, 'backups' => backup_list()]);

    case 'GET backup_download':
        require_once ROOT . '/inc/backup.php';
        require_once ROOT . '/inc/send.php';
        $f = backup_file((string) ($_GET['name'] ?? ''));
        $f ? fs_send($f, basename($f), false) : pb_json(['error' => 'Backup nicht gefunden.'], 404);

    case 'POST backup_upload':   // eigenes Backup (ZIP) hochladen – erscheint danach in der Liste
        require_once ROOT . '/inc/backup.php';
        bk_init();
        $up = $_FILES['file'] ?? null;
        if (!$up || $up['error'] !== UPLOAD_ERR_OK) {
            pb_json(['error' => $up && in_array($up['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Die Datei ist zu groß für den Upload (max. ' . ini_get('upload_max_filesize') . '). Größere Backups per FTP nach storage/backups/ kopieren.' : 'Hochladen fehlgeschlagen.'], 400);
        }
        try {
            $idx = bk_zip_index($up['tmp_name']);
        } catch (Throwable $e) {
            pb_json(['error' => 'Das ist keine gültige ZIP-Datei.'], 400);
        }
        if (!isset($idx['datenbank.sql'])) {
            pb_json(['error' => 'Das ist kein SimplePage-Backup (datenbank.sql fehlt).'], 400);
        }
        move_uploaded_file($up['tmp_name'], BK_DIR . '/sp-backup-' . date('Y-m-d-His') . '-hochgeladen.zip');
        pb_json(['ok' => true, 'backups' => backup_list()]);

    case 'POST backup_restore':
        require_once ROOT . '/inc/backup.php';
        $f = backup_file((string) ($body['name'] ?? ''));
        if (!$f) {
            pb_json(['error' => 'Backup nicht gefunden.'], 404);
        }
        if (($body['confirm'] ?? '') !== 'WIEDERHERSTELLEN') {
            pb_json(['error' => 'Bitte zur Bestätigung WIEDERHERSTELLEN eintippen.'], 422);
        }
        try {
            $r = backup_restore($f);
        } catch (Throwable $e) {
            error_log('SimplePage Wiederherstellung: ' . $e->getMessage());
            pb_json(['error' => 'Wiederherstellung fehlgeschlagen: ' . $e->getMessage()], 500);
        }
        register_shutdown_function('seo_files_write');
        pb_json(['ok' => true, 'result' => $r]);

    /* ---------- Gespeicherte eigene Bilder der Hintergrund-Animation (sp_settings 'bg_images') ---------- */
    case 'GET bg_images':
        pb_json(['images' => bg_images()]);

    case 'POST bg_image_save':
    case 'POST bg_image_delete':
        if (!pb_can('pages') && !pb_can('settings.design')) {
            pb_json(['error' => 'Dafür fehlt deinem Zugang die Berechtigung (Pagebuilder oder Design).', 'perm' => 'pages'], 403);
        }
        $list = bg_images();
        if ($action === 'bg_image_delete') {
            $id = (string) ($body['id'] ?? '');
            $list = array_values(array_filter($list, fn($i) => $i['id'] !== $id));   // nur der Eintrag – die Bilddatei bleibt (evtl. auf Seiten genutzt)
            bg_images_store($list);
            pb_json(['ok' => true, 'images' => $list]);
        }
        $image = pb_clean_image((string) ($body['image'] ?? ''));
        $label = mb_substr(trim(strip_tags((string) ($body['label'] ?? ''))), 0, 40);
        $mode  = isset(BG_IMAGE_MODES[$body['mode'] ?? '']) ? (string) $body['mode'] : 'shape';
        $color = ($body['color'] ?? true) !== false;   // Farben des Bildes (false = einfarbige Punkte)
        if ($image === '') {
            pb_json(['error' => 'Bitte zuerst ein Bild hochladen oder aus der Mediathek wählen.'], 422);
        }
        if ($label === '') {
            pb_json(['error' => 'Bitte einen Namen für das Motiv eingeben.', 'field' => 'label'], 422);
        }
        foreach ($list as $k => $i) {   // gleiches Bild noch einmal: Name und Darstellung aktualisieren statt doppelt speichern
            if ($i['image'] === $image) {
                $list[$k] = array_merge($i, ['label' => $label, 'mode' => $mode, 'color' => $color]);
                bg_images_store($list);
                pb_json(['ok' => true, 'images' => $list, 'id' => $i['id']]);
            }
        }
        if (count($list) >= BG_IMAGES_MAX) {
            pb_json(['error' => 'Höchstens ' . BG_IMAGES_MAX . ' gespeicherte Bilder – bitte vorher eins löschen.'], 422);
        }
        $id = bin2hex(random_bytes(5));
        $list[] = ['id' => $id, 'label' => $label, 'image' => $image, 'mode' => $mode, 'color' => $color, 'created' => date('c'), 'by' => pb_me()['username'] ?? ''];
        bg_images_store($list);
        pb_json(['ok' => true, 'images' => $list, 'id' => $id]);

    /* ---------- Eigene Seiten-Vorlagen (sp_settings 'page_templates') ---------- */
    case 'GET templates':
        pb_json(['templates' => page_templates()]);

    case 'POST template_save':
        $label = mb_substr(trim(strip_tags((string) ($body['label'] ?? ''))), 0, 60);
        if ($label === '' || !is_array($body['page'] ?? null)) {
            pb_json(['error' => 'Bitte einen Namen für die Vorlage eingeben.'], 422);
        }
        $clean = pb_clean_page($body['page']);
        if (!pb_can('admin') && pb_html_foreign($clean['blocks'])) {   // wie beim Speichern einer Seite
            pb_json(['error' => 'Den Code im Baustein „Eigenes HTML“ dürfen nur Administratoren schreiben oder ändern.'], 403);
        }
        // nur Aufbau und Gestaltung übernehmen – Titel, Adresse, SEO, Menü und Status gehören zur einzelnen Seite
        $settings = array_diff_key($clean, array_flip(['slug', 'title', 'seoTitle', 'description', 'noindex', 'status', 'menu', 'menuLabel', 'menuIcon', 'menuOrder',
            'footer', 'captcha', 'headTitle', 'headText', 'system', 'blocks', 'publishAt', 'passHash', 'expireAt', 'expireTo', 'ogImage']   // Passwort nie in Vorlagen
            + (pb_can('admin') ? [] : [99 => 'pageCss'])));   // eigenes CSS nur von Admins
        $list = page_templates();
        if (count($list) >= 40) {
            pb_json(['error' => 'Höchstens 40 eigene Vorlagen – bitte vorher eine löschen.'], 422);
        }
        $list[] = ['id' => bin2hex(random_bytes(5)), 'label' => $label, 'desc' => mb_substr(trim(strip_tags((string) ($body['desc'] ?? ''))), 0, 120),
                   'page' => $settings, 'blocks' => $clean['blocks'], 'created' => date('c'), 'by' => pb_me()['username'] ?? ''];
        setting_set('page_templates', json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        pb_json(['ok' => true, 'templates' => $list]);

    case 'POST template_delete':
        $id = (string) ($body['id'] ?? '');
        $list = array_values(array_filter(page_templates(), fn($t) => $t['id'] !== $id));
        setting_set('page_templates', json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        pb_json(['ok' => true, 'templates' => $list]);

    /* ---------- Eigene Inhaltsarten anlegen / ändern / löschen ---------- */
    case 'POST collection_save':
        $list = custom_collections(true);
        $key = (string) ($body['key'] ?? '');
        $isNew = $key === '';
        if (!$isNew && !isset($list[$key])) {
            pb_json(['error' => 'Diese Inhaltsart gibt es nicht (mehr).'], 404);
        }
        $label = mb_substr(trim(strip_tags((string) ($body['label'] ?? ''))), 0, 40);
        $item  = mb_substr(trim(strip_tags((string) ($body['item'] ?? ''))), 0, 30) ?: 'Eintrag';
        $icon  = in_array($body['icon'] ?? '', CUSTOM_ICONS, true) ? $body['icon'] : 'blog';
        $desc  = mb_substr(trim(strip_tags((string) ($body['desc'] ?? ''))), 0, 200);
        $base  = pb_slugify((string) (($body['base'] ?? '') !== '' ? $body['base'] : $label));
        if ($label === '') {
            pb_json(['error' => 'Bitte einen Namen eingeben (z. B. „Reisen“).', 'field' => 'label'], 422);
        }
        foreach (array_merge(array_keys(COLLECTIONS), []) as $other) {
            if ($other !== $key && mb_strtolower(COLLECTIONS[$other]['label']) === mb_strtolower($label)) {
                pb_json(['error' => 'Es gibt schon einen Bereich „' . $label . '“.', 'field' => 'label'], 422);
            }
        }
        $own = $isNew ? '' : $list[$key]['base'];
        $reserved = array_diff(pb_reserved(), [$own]);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $base) || in_array($base, $reserved, true) || ($base !== $own && pb_load($base))) {
            pb_json(['error' => 'Die Adresse „/' . $base . '“ ist schon vergeben (Seite, Blogbeitrag oder Systemordner) oder ungültig.', 'field' => 'base'], 422);
        }
        if ($isNew) {
            do {
                $key = 'c_' . bin2hex(random_bytes(4));
            } while (isset($list[$key]));
            if (count($list) >= 30) {
                pb_json(['error' => 'Höchstens 30 eigene Inhaltsarten.'], 422);
            }
        }
        $list[$key] = ['key' => $key, 'label' => $label, 'item' => $item, 'icon' => $icon, 'base' => $base, 'desc' => $desc];
        custom_collections_save($list);
        register_shutdown_function('seo_files_write');   // Sitemap enthält die neuen Adressen
        pb_json(['ok' => true, 'key' => $key, 'collection' => custom_collection_def($list[$key]), 'created' => $isNew]);

    case 'POST collection_delete':
        $list = custom_collections(true);
        $key = (string) ($body['key'] ?? '');
        if (!isset($list[$key])) {
            // feste Inhaltsart (Blog, Pressefotos …): nur entfernen – Einträge bleiben gespeichert, Wiederherstellen jederzeit
            if (in_array($key, BUILTIN_COLLECTIONS, true) && isset(COLLECTIONS[$key])) {
                removed_collections_save(array_merge(removed_collections(true), [$key]));
                register_shutdown_function('seo_files_write');
                pb_json(['ok' => true, 'removed' => $key]);
            }
            pb_json(['error' => 'Diese Inhaltsart gibt es nicht (mehr).'], 404);
        }
        // Einträge wie beim einzelnen Löschen nur als gelöscht markieren (Adresse wird frei)
        db()->prepare("UPDATE sp_entries SET deleted_at = NOW(), slug = IF(slug IS NULL, NULL, CONCAT(LEFT(slug, 60), '~', UNIX_TIMESTAMP())) WHERE collection = ? AND deleted_at IS NULL")->execute([$key]);
        unset($list[$key]);
        custom_collections_save($list);
        register_shutdown_function('seo_files_write');
        pb_json(['ok' => true]);

    case 'POST collection_restore':
        $key = (string) ($body['key'] ?? '');
        if (!in_array($key, removed_collections(true), true)) {
            pb_json(['error' => 'Dieser Bereich ist nicht entfernt.'], 404);
        }
        removed_collections_save(array_diff(removed_collections(), [$key]));
        register_shutdown_function('seo_files_write');
        pb_json(['ok' => true, 'key' => $key]);

    /* ---------- Übersicht der Verwaltung ---------- */
    case 'GET overview':
        $counts = [];
        foreach (array_keys(COLLECTIONS) as $c) {
            if (pb_can('content', $c)) {   // nur Bereiche, die der Zugang bearbeiten darf
                $counts[$c] = count(entries($c, false));
            }
        }
        $pages = pb_can('pages') ? pb_list() : [];
        // Hinweise für die Übersicht: Entwürfe, geplante Blogbeiträge, Alter des letzten Backups (nur Administratoren)
        $planned = isset($counts['posts']) ? count(array_filter(entries('posts', false), fn($e) => $e['visible'] && ($e['data']['published'] ?? '') > date('Y-m-d'))) : 0;
        $lastBackup = null;
        if (pb_can('admin') && is_file(ROOT . '/inc/backup.php')) {
            require_once ROOT . '/inc/backup.php';
            try {
                $bl = backup_list();
                // backup_list() liefert 'time' als ISO-Datum → in Unix-Sekunden umrechnen
                $lastBackup = $bl ? (int) max(array_map(fn($b) => (int) strtotime((string) $b['time']), $bl)) : 0;
            } catch (Throwable $e) {
                $lastBackup = null;
            }
        }
        // Kundenaufgaben: neue Kommentare, abgeschickte Auswahl (14 Tage), Angebote entschieden (7 Tage), ablaufende Zugänge (7 Tage),
        // überfällige Rechnungen, nicht zustellbare E-Mails – jeweils nur mit passendem Recht
        $cust = [];
        $q = function (string $sql) { try { return db()->query($sql)->fetch(PDO::FETCH_NUM) ?: [0, 0]; } catch (Throwable $e) { return [0, 0]; } };
        if (pb_can('admin')) {
            $cust['mailFailed'] = (int) $q("SELECT COUNT(*) FROM sp_mail_queue WHERE status IN ('failed', 'dead') AND created_at > NOW() - INTERVAL 30 DAY")[0];
        }
        pb_json([
            'counts' => $counts,
            'cust'   => $cust,
            'pages'  => ['total' => count($pages), 'published' => count(array_filter($pages, fn($p) => $p['status'] === 'published')),
                         'drafts' => count(array_filter($pages, fn($p) => $p['status'] !== 'published'))],
            'recent' => array_slice(array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'status' => $p['status'], 'live' => pb_live($p), 'updated' => $p['updated']], $pages), 0, 6),
            'seo'    => ['noindex' => (bool) cfg('noindex'), 'sitemap' => count(sitemap_entries()), 'accent' => cfg('accent')],
            // Arbeitsliste: Entwürfe, abgelaufene Seiten, Seiten ohne Google-Beschreibung (online, indexiert, ohne Passwort; nicht Beitragsseiten)
            'todo'   => pb_can('pages') ? [
                'drafts'  => array_slice(array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title']], array_values(array_filter($pages, fn($p) => $p['status'] !== 'published'))), 0, 6),
                'expired' => array_slice(array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title']], array_values(array_filter($pages, fn($p) => $p['status'] === 'published' && pb_expired($p)))), 0, 6),
                'noDesc'  => array_slice(array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title']], array_values(array_filter($pages, fn($p) => pb_live($p) && empty($p['noindex'])
                    && trim((string) ($p['description'] ?? '')) === '' && ($p['passHash'] ?? '') === '' && !str_starts_with($p['slug'], 'blog/')))), 0, 12),
            ] : null,
            'hints'  => ['plannedPosts' => $planned, 'lastBackup' => $lastBackup,
                         'newMessages' => pb_can('messages') ? (int) db()->query("SELECT COUNT(*) FROM sp_messages WHERE status = 'new' AND deleted_at IS NULL")->fetchColumn() : null],
        ]);

    /* ---------- Einstellungen (SEO, Design, robots.txt, Sitemap) ---------- */
    case 'GET settings':
        pb_json(['settings' => settings(true), 'robots' => robots_txt(), 'sitemap' => sitemap_entries(), 'googleFile' => google_verify_file()]);

    case 'POST settings_save':
        try {
            // nur die Gruppen, die der Zugang ändern darf (Einzelrechte settings.<gruppe>); andere Werte bleiben unverändert
            $s = settings_save(is_array($body['settings'] ?? null) ? $body['settings'] : [],
                array_values(array_filter(array_keys(settings_schema()), fn($g) => in_array($g, SETTINGS_ADMIN_GROUPS, true) ? pb_can('admin') : pb_can('settings.' . $g))));
        } catch (Throwable $e) {
            error_log('SimplePage settings_save: ' . $e->getMessage());
            pb_json(['error' => 'Speichern in der Datenbank fehlgeschlagen.'], 500);
        }
        pb_json(['ok' => true, 'settings' => $s, 'robots' => robots_txt(), 'sitemap' => sitemap_entries(), 'googleFile' => google_verify_file()]);

    /* ---------- Google Search Console: Bestätigungsdatei (googleXXXX.html) im Hauptordner ---------- */
    case 'POST google_verify_upload':
    case 'POST google_verify_delete':
        try {
            if ($action === 'google_verify_upload') {
                $up = $_FILES['file'] ?? null;
                if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) {
                    pb_json(['error' => 'Hochladen fehlgeschlagen.'], 400);
                }
                if ((int) $up['size'] > 1024) {
                    pb_json(['error' => 'Die Datei ist zu groß für eine Google-Bestätigungsdatei.'], 422);
                }
                $GLOBALS['SP_AUDIT']['in'] = ['name' => google_verify_save(basename((string) $up['name']), (string) file_get_contents($up['tmp_name']))];
            } elseif (!google_verify_delete()) {
                pb_json(['error' => 'Es ist keine Bestätigungsdatei vorhanden.'], 404);
            }
        } catch (InvalidArgumentException $e) {
            pb_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('SimplePage Google-Bestätigung: ' . $e->getMessage());
            pb_json(['error' => $e->getMessage()], 500);
        }
        pb_json(['ok' => true, 'googleFile' => google_verify_file(true)]);

    /* ---------- Konto & Benutzer (Tabellen sp_users, sp_logins) ---------- */
    case 'GET account':
        $me = pb_me();
        $admin = pb_can('admin');
        $limit  = max(10, min(200, (int) ($_GET['limit'] ?? 15)));
        $onlyFail = ($_GET['filter'] ?? '') === 'fail';
        // Nicht-Administratoren sehen nur die eigenen Anmeldungen und keine anderen Zugänge
        // Name/IP stehen als Such-Hash in der Tabelle (lesbar verschlüsselt in username_enc/ip_enc)
        $mine = 'username = ' . db()->quote(bidx($me['username']));
        $where = array_filter([$onlyFail ? 'success = 0' : '', $admin ? '' : $mine]);
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $logins = db()->query('SELECT username, username_enc, ip, ip_enc, success, user_agent, created_at FROM sp_logins' . $w . ' ORDER BY id DESC LIMIT ' . $limit)->fetchAll();
        $stats  = db()->query('SELECT SUM(success = 1) AS ok, SUM(success = 0) AS fail,
            SUM(success = 0 AND created_at > NOW() - INTERVAL 1 DAY) AS fail24, COUNT(*) AS total FROM sp_logins'
            . ($admin ? '' : ' WHERE ' . $mine))->fetch();
        $plainOr = fn($enc, $raw) => ($p = ed($enc)) !== '' ? $p : (bidx_is((string) $raw) || str_starts_with((string) $raw, 'kunde:h:') ? '–' : (string) $raw);
        pb_json(['me' => ['id' => (int) $me['id'], 'username' => $me['username'], 'perms' => pb_perms()], 'admin' => $admin,
            'users'  => $admin ? array_map(fn($u) => ['id' => (int) $u['id'], 'username' => $u['username'], 'created' => $u['created_at'], 'lastLogin' => $u['last_login_at'],
                'perms' => pb_perms_of($u['perms'])], pb_users()) : [],
            'collections' => array_map(fn($c) => $c['label'], COLLECTIONS),
            'logins' => array_map(fn($l) => ['username' => $plainOr($l['username_enc'], $l['username']), 'ip' => $plainOr($l['ip_enc'], $l['ip']), 'ok' => (bool) $l['success'],
                'agent' => ed($l['user_agent']), 'time' => $l['created_at']], $logins),
            'stats'  => ['ok' => (int) $stats['ok'], 'fail' => (int) $stats['fail'], 'fail24' => (int) $stats['fail24'], 'total' => (int) $stats['total']],
            'blocked' => pb_login_blocked(), 'limit' => $limit]);

    case 'POST password':   // eigenes Passwort und/oder eigenen Benutzernamen ändern
        $me = pb_me();
        if (pb_login_blocked($me['username'])) {
            pb_json(['error' => 'Zu viele Fehlversuche. Bitte warte 10 Minuten.'], 429);
        }
        if (!pb_verify($me['username'], (string) ($body['current'] ?? ''))) {
            pb_log_login((int) $me['id'], $me['username'], false);
            pb_json(['error' => 'Das aktuelle Passwort ist falsch.', 'field' => 'current'], 422);
        }
        $name = pb_clean_username((string) ($body['username'] ?? $me['username']));
        $new  = (string) ($body['new'] ?? '');
        if (!pb_valid_username($name)) {
            pb_json(['error' => 'Der Benutzername braucht 3–40 Zeichen (Buchstaben, Ziffern, . _ - @).', 'field' => 'username'], 422);
        }
        if (pb_username_taken($name, (int) $me['id'])) {
            pb_json(['error' => 'Diesen Benutzernamen gibt es schon.', 'field' => 'username'], 422);
        }
        if ($new !== '' && mb_strlen($new) < PB_MIN_PASSWORD) {
            pb_json(['error' => 'Das neue Passwort muss mindestens ' . PB_MIN_PASSWORD . ' Zeichen lang sein.', 'field' => 'new'], 422);
        }
        try {
            if ($name !== $me['username']) {
                pb_user_rename((int) $me['id'], $name);
            }
            if ($new !== '') {
                pb_user_set_password((int) $me['id'], $new);
                sess_revoke_user((int) $me['id'], true);   // neues Passwort → alle anderen Geräte abmelden
            }
        } catch (Throwable $e) {
            error_log('SimplePage Konto: ' . $e->getMessage());
            pb_json(['error' => 'Die Änderung konnte nicht gespeichert werden.'], 500);
        }
        session_regenerate_id(true);
        pb_json(['ok' => true, 'username' => $name]);

    case 'POST user_create':   // weiteren Zugang anlegen
        $name = pb_clean_username((string) ($body['username'] ?? ''));
        $pw   = (string) ($body['password'] ?? '');
        if (!pb_valid_username($name)) {
            pb_json(['error' => 'Der Benutzername braucht 3–40 Zeichen (Buchstaben, Ziffern, . _ - @).', 'field' => 'username'], 422);
        }
        if (pb_username_taken($name)) {
            pb_json(['error' => 'Diesen Benutzernamen gibt es schon.', 'field' => 'username'], 422);
        }
        if (mb_strlen($pw) < PB_MIN_PASSWORD) {
            pb_json(['error' => 'Das Passwort muss mindestens ' . PB_MIN_PASSWORD . ' Zeichen lang sein.', 'field' => 'password'], 422);
        }
        pb_user_create($name, $pw, pb_perms_clean($body['perms'] ?? ['admin' => true]));
        pb_json(['ok' => true]);

    case 'POST user_update':   // Rechte eines anderen Zugangs ändern (nur Administratoren)
        $id = (int) ($body['id'] ?? 0);
        $u = pb_user($id);
        if (!$u) {
            pb_json(['error' => 'Benutzer nicht gefunden.'], 404);
        }
        if ($id === (int) pb_me()['id']) {
            pb_json(['error' => 'Deine eigenen Rechte kannst du nicht ändern – so sperrst du dich nicht versehentlich aus.'], 422);
        }
        $perms = pb_perms_clean($body['perms'] ?? null);
        if ($perms !== null && pb_perms_of($u['perms'])['admin'] && pb_admin_count() <= 1) {
            pb_json(['error' => 'Es muss mindestens ein Administrator bleiben.'], 422);
        }
        db()->prepare('UPDATE sp_users SET perms = ?, updated_at = NOW() WHERE id = ?')->execute([ee($perms), $id]);
        pb_json(['ok' => true, 'perms' => pb_perms_of($perms)]);

    case 'POST user_delete':
        $id = (int) ($body['id'] ?? 0);
        if ($id === (int) pb_me()['id']) {
            pb_json(['error' => 'Den eigenen Zugang kannst du nicht löschen.'], 422);
        }
        if (!pb_user($id)) {
            pb_json(['error' => 'Benutzer nicht gefunden.'], 404);
        }
        if (pb_perms_of(pb_user($id)['perms'])['admin'] && pb_admin_count() <= 1) {
            pb_json(['error' => 'Es muss mindestens ein Administrator bleiben.'], 422);
        }
        sess_revoke_user($id, false);
        db()->prepare('DELETE FROM sp_users WHERE id = ?')->execute([$id]);
        pb_json(['ok' => true]);

    /* ---------- Sitzung ---------- */
    case 'POST logout':
        pb_logout();
        pb_json(['ok' => true]);

    /* ---------- Globale Suche (Strg+K): Inhalte aller Bereiche, je nach Recht. Inhalte sind verschlüsselt → in PHP durchsuchen ---------- */
    case 'GET search':
        $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        if (mb_strlen($q) < 2) {
            pb_json(['results' => []]);
        }
        $words = array_filter(preg_split('/\s+/', $q));
        $hit = function (string $s) use ($words): bool {
            $s = mb_strtolower($s);
            foreach ($words as $w) {
                if (!str_contains($s, $w)) return false;
            }
            return true;
        };
        $out = [];
        $add = function (string $kind, string $label, string $hint, array $go) use (&$out) {
            if (count($out) < 80) $out[] = ['kind' => $kind, 'label' => mb_substr($label, 0, 120), 'hint' => mb_substr($hint, 0, 160), 'go' => $go];
        };
        // nur lesbare Texte aus Bausteinen/Einträgen (keine Schlüssel, Adressen, Pfade, Farben)
        $texts = function ($v) use (&$texts): string {
            if (is_string($v)) {
                return preg_match('~^(https?://|uploads/|#[0-9a-f]{3,8}$|[a-z0-9_-]{1,24}$)~i', $v) ? '' : $v;
            }
            return is_array($v) ? implode(' · ', array_filter(array_map($texts, $v), fn($x) => $x !== '')) : '';
        };
        $snip = function (string $text) use ($words): string {   // kurzer Textausschnitt um den ersten Treffer
            $t = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
            $i = mb_stripos($t, (string) reset($words));
            return $i === false ? '' : ($i > 30 ? '… ' : '') . mb_substr($t, max(0, $i - 30), 90) . ' …';
        };
        if (pb_can('pages')) {   // Seiteninhalte (Titel durchsucht schon die Oberfläche)
            foreach (pb_list() as $meta) {
                $pg = pb_load($meta['slug']);
                $txt = $texts(array_map(fn($b) => $b['data'] ?? [], $pg['blocks'] ?? [])) . ' · ' . ($pg['description'] ?? '');
                if (!$hit($meta['title'] . ' ' . $meta['slug']) && $hit($txt)) {
                    $add('page', $meta['title'], 'Seiteninhalt · ' . $snip(str_replace(['**', '\\n'], ['', ' '], $txt)), ['slug' => $meta['slug']]);
                }
            }
        }
        foreach (COLLECTIONS as $ck => $def) {   // Blog & Inhalte
            if (!pb_can('content', $ck)) continue;
            foreach (entries($ck, false) as $e) {
                $d = $e['data'];
                $txt = $texts($d);
                if ($hit($txt . ' ' . ($d['slug'] ?? ''))) {
                    $add('entry', (string) ($d[$def['titleKey']] ?? '') ?: $def['item'], $def['label'] . ' · ' . $snip($txt), ['c' => $ck, 'id' => (int) $e['id']]);
                }
            }
        }
        if (pb_can('messages')) {   // Anfragen
            foreach (db()->query('SELECT id, category, name, email, phone, subject, message, created_at FROM sp_messages WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 1000')->fetchAll() as $r) {
                $m = dec_fields($r, ['category', 'name', 'email', 'phone', 'subject', 'message']);
                if ($hit(implode(' ', [$m['name'], $m['email'], $m['phone'], $m['subject'], $m['message'], $m['category']]))) {
                    $add('message', $m['name'] . ($m['category'] ? ' · ' . $m['category'] : ''), 'Anfrage vom ' . de_date(substr((string) $r['created_at'], 0, 10)) . ' · ' . ($snip($m['message']) ?: $m['email']), ['id' => (int) $r['id']]);
                }
            }
        }
        if (pb_can('editor')) {   // Mediathek (Name, Ordner, Schlagwörter)
            require_once ROOT . '/inc/media.php';
            $meta = media_meta();
            foreach (glob(PB_UPLOAD_DIR . '/*.{jpg,jpeg,png,webp,gif,JPG,JPEG,PNG,WEBP,GIF}', GLOB_BRACE) ?: [] as $f) {
                $n = basename($f);
                $mt = $meta[$n] ?? [];
                if ($hit($n . ' ' . ($mt['f'] ?? '') . ' ' . implode(' ', $mt['t'] ?? []))) {
                    $add('media', $n, 'Mediathek' . (($mt['f'] ?? '') !== '' ? ' · Ordner ' . $mt['f'] : '') . (!empty($mt['t']) ? ' · #' . implode(' #', $mt['t']) : ''), ['q' => $n]);
                }
            }
        }
        if (pb_can('admin')) {
            foreach (pb_users() as $u) {
                if ($hit($u['username'])) $add('user', $u['username'], 'Zugang zur Verwaltung', []);
            }
        }
        pb_json(['results' => $out]);

    /* ---------- Sitzungen (Konto): angemeldete Geräte ansehen und abmelden (inc/ops.php) ---------- */
    case 'GET sessions':
        $all = pb_can('admin') && !empty($_GET['all']);
        pb_json(['sessions' => sess_list($all ? null : (int) pb_me()['id']), 'admin' => pb_can('admin')]);

    case 'POST session_revoke':   // eine Sitzung beenden (eigene; Administratoren: jede)
        if (!sess_revoke((int) ($body['id'] ?? 0), pb_can('admin') ? null : (int) pb_me()['id'])) {
            pb_json(['error' => 'Sitzung nicht gefunden oder schon beendet.'], 404);
        }
        pb_json(['ok' => true]);

    case 'POST sessions_revoke':   // alle anderen eigenen Sitzungen bzw. (Administratoren) alle Sitzungen eines Zugangs
        $uid = (int) ($body['user'] ?? 0);
        $mine = (int) pb_me()['id'];
        if ($uid && $uid !== $mine && !pb_can('admin')) {
            pb_json(['error' => 'Nur Administratoren können andere Zugänge abmelden.'], 403);
        }
        pb_json(['ok' => true, 'ended' => sess_revoke_user($uid ?: $mine, !$uid || $uid === $mine)]);

    /* ---------- Änderungsprotokoll (nur Administratoren) ---------- */
    case 'GET audit':
        pb_json(['entries' => audit_list((int) ($_GET['limit'] ?? 100), (int) ($_GET['offset'] ?? 0), (string) ($_GET['area'] ?? ''), (int) ($_GET['user'] ?? 0), (string) ($_GET['q'] ?? '')),
            'areas' => AUDIT_AREAS, 'users' => array_map(fn($u) => ['id' => (int) $u['id'], 'name' => $u['username']], pb_users())]);

    /* ---------- E-Mail-Warteschlange (nur Administratoren, inc/mailer.php) ---------- */
    case 'GET mail_queue':
        require_once ROOT . '/inc/mailer.php';
        $cnt = db()->query("SELECT status, COUNT(*) FROM sp_mail_queue GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
        pb_json(['mails' => mail_queue_list((string) ($_GET['status'] ?? ''), (int) ($_GET['limit'] ?? 100)),
            'counts' => ['sent' => (int) ($cnt['sent'] ?? 0), 'failed' => (int) ($cnt['failed'] ?? 0) + (int) ($cnt['sending'] ?? 0), 'dead' => (int) ($cnt['dead'] ?? 0), 'pending' => (int) ($cnt['pending'] ?? 0)],
            'smtp' => trim((string) env('MAIL_HOST', '')) !== '']);

    /* ---------- Live-Zugriffe (inc/live.php) – nur Administratoren (nicht in $NEED) ---------- */
    case 'GET live':   // ?after=<id>: nur neuere Einträge (Abfrage alle 2 Sekunden)
        require_once ROOT . '/inc/live.php';
        sess_release();   // häufige Abfrage – Sitzung nicht sperren
        pb_json(live_read((int) ($_GET['after'] ?? 0), (int) ($_GET['limit'] ?? 200)));

    case 'POST live_toggle':
        require_once ROOT . '/inc/live.php';
        live_set(!empty($body['on']));
        pb_json(['on' => live_on()]);

    case 'POST live_clear':
        require_once ROOT . '/inc/live.php';
        db()->exec('DELETE FROM sp_live');
        pb_json(live_read());

    case 'GET mail_view':   // Inhalt einer Mail (Text) ansehen
        $st = db()->prepare('SELECT to_enc, subject_enc, body_enc FROM sp_mail_queue WHERE id = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $r = $st->fetch();
        if (!$r) pb_json(['error' => 'Mail nicht gefunden.'], 404);
        $b = decj($r['body_enc']) ?: [];
        pb_json(['to' => ed($r['to_enc']), 'subject' => ed($r['subject_enc']), 'text' => (string) ($b['text'] ?? ''), 'html' => !empty($b['opt']['html'])]);

    case 'POST mail_retry':   // eine Mail bzw. alle fehlgeschlagenen jetzt erneut senden
        require_once ROOT . '/inc/mailer.php';
        $ids = !empty($body['all']) ? db()->query("SELECT id FROM sp_mail_queue WHERE status IN ('failed','dead') ORDER BY id LIMIT 50")->fetchAll(PDO::FETCH_COLUMN) : [(int) ($body['id'] ?? 0)];
        $ok = 0;
        foreach ($ids as $qid) {
            $ok += mail_queue_send((int) $qid) ? 1 : 0;
        }
        pb_json(['ok' => true, 'sent' => $ok, 'tried' => count($ids)]);

    case 'POST mail_delete':
        db()->prepare('DELETE FROM sp_mail_queue WHERE id = ?')->execute([(int) ($body['id'] ?? 0)]);
        pb_json(['ok' => true]);

    /* ---------- API und Webhooks (nur Administratoren, nicht in $NEED; inc/publicapi.php, inc/webhooks.php) ---------- */
    case 'GET integrations':
        require_once ROOT . '/inc/publicapi.php';
        require_once ROOT . '/inc/webhooks.php';
        pb_json(['api' => api_admin(), 'webhooks' => wh_admin_list(), 'events' => WH_EVENTS, 'log' => wh_log(30)]);

    case 'POST api_toggle':
        require_once ROOT . '/inc/publicapi.php';
        $c = api_cfg();
        $c['on'] = !empty($body['on']);
        api_cfg_write($c);
        pb_json(['ok' => true, 'api' => api_admin()]);

    case 'POST api_key_create':
        require_once ROOT . '/inc/publicapi.php';
        try {
            [$plain, $row] = api_key_create((string) ($body['name'] ?? ''), (array) ($body['scopes'] ?? []));
        } catch (RuntimeException $e) {
            pb_json(['error' => $e->getMessage()], 400);
        }
        pb_json(['ok' => true, 'secretKey' => $plain, 'row' => $row, 'api' => api_admin()]);   // Schlüssel nur in dieser Antwort

    case 'POST api_key_update':
        require_once ROOT . '/inc/publicapi.php';
        api_key_update((string) ($body['id'] ?? ''), array_intersect_key($body, array_flip(['name', 'scopes', 'active'])));
        pb_json(['ok' => true, 'api' => api_admin()]);

    case 'POST api_key_delete':
        require_once ROOT . '/inc/publicapi.php';
        api_key_delete((string) ($body['id'] ?? ''));
        pb_json(['ok' => true, 'api' => api_admin()]);

    case 'POST webhook_save':   // Adresse kommt als „hookUrl“ (wird nicht ins Änderungsprotokoll geschrieben)
        require_once ROOT . '/inc/webhooks.php';
        [$ok, $res] = wh_save(['url' => (string) ($body['hookUrl'] ?? '')] + array_intersect_key($body, array_flip(['id', 'name', 'format', 'events', 'details', 'active', 'newSecret'])));
        if (!$ok) pb_json(['error' => $res], 400);
        pb_json(['ok' => true, 'webhooks' => wh_admin_list()]);

    case 'POST webhook_delete':
        require_once ROOT . '/inc/webhooks.php';
        wh_delete((string) ($body['id'] ?? ''));
        pb_json(['ok' => true, 'webhooks' => wh_admin_list(), 'log' => wh_log(30)]);   // Zustellungen des Webhooks sind mit weg

    case 'POST webhook_retry':   // fehlgeschlagene Zustellung erneut senden (z. B. nach dem Korrigieren der Adresse)
        require_once ROOT . '/inc/webhooks.php';
        $res = wh_retry((int) ($body['id'] ?? 0));
        if (!$res) pb_json(['error' => 'Diese Zustellung lässt sich nicht erneut senden.'], 404);
        pb_json(['ok' => true, 'result' => $res, 'webhooks' => wh_admin_list(), 'log' => wh_log(30)]);

    case 'POST webhook_test':   // Testnachricht sofort senden und das Ergebnis zeigen
        require_once ROOT . '/inc/webhooks.php';
        $hid = (string) ($body['id'] ?? '');
        $site = (string) (cfg('siteName') ?: 'SimplePage');
        if (!wh_emit('test', ['title' => 'Testnachricht von ' . $site, 'text' => 'Wenn du das liest, ist der Webhook richtig eingerichtet.', 'url' => wh_abs(''),
            'image' => wh_preview_img($site, 'Startseite', '', (string) cfg('description'), ''),   // Bild wie beim Teilen der Startseite
            'fields' => ['Gesendet' => date('d.m.Y H:i')], 'private' => ['Beispiel (nur mit personenbezogenen Inhalten)' => 'Max Mustermann']], $hid)) {
            pb_json(['error' => 'Webhook nicht gefunden.'], 404);
        }
        wh_run(5);
        $last = wh_log(1)[0] ?? null;
        pb_json(['ok' => true, 'result' => $last, 'webhooks' => wh_admin_list(), 'log' => wh_log(30)]);
}

pb_json(['error' => 'Unbekannte Aktion.'], 400);
