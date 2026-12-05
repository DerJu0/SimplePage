<?php
/* =====================================================================
   SimplePage – Seiten aus dem Pagebuilder (Datenbank, Tabelle sp_pages)
   ALLE Seiten der Website sind Pagebuilder-Seiten (frei bearbeit- und löschbar).
   Die Startseite hat die Adresse „startseite“ und wird unter / ausgeliefert.
   ===================================================================== */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bg_shapes.php';   // Länderumrisse (BG_SHAPES), erzeugt mit assets/js/shapes.js

const HOME_SLUG = 'startseite';

require_once __DIR__ . '/models.php';   // eigene 3D-Modelle (Objekte) – hochgeladen in der Verwaltung

/** Eingebaute Motive (aus Punkten gezeichnet, ohne fremde 3D-Daten). Eigene Objekte aus .glb-Dateien kommen aus model_list(). */
const BG_OBJECTS = ['camera' => 'Kamera', 'drone' => 'Drohne', 'lens' => 'Objektiv', 'keyboard' => 'Tastatur'];
const BG_FOLLOW  = ['default' => 'Wie in den Einstellungen', 'on' => 'Folgt der Maus', 'off' => 'Folgt der Maus nicht'];

/** Farbe der Punkt-Animation: Akzentfarbe der Website (Standard) oder eigene Farbe – global und je Seite */
const BG_COLORS = ['accent' => 'Akzentfarbe der Website', 'custom' => 'Eigene Farbe'];

/** Wirksame Farbe der Animation: '' = Akzentfarbe der Website, sonst '#rrggbb' (Seite, falls gesetzt, sonst Einstellung) */
function bg_color(array $p = []): string
{
    $own  = in_array($p['bgColor'] ?? 'default', ['accent', 'custom'], true);
    $mode = $own ? $p['bgColor'] : (string) cfg('bgColor');
    if ($mode !== 'custom') {
        return '';
    }
    $hex = strtolower((string) ($own ? ($p['bgColorHex'] ?? '') : cfg('bgColorHex')));
    return preg_match('/^#[0-9a-f]{6}$/', $hex) ? $hex : '';
}

/** Animations-Effekte: ohne eigene Wahl der Seite („Standard“) sind sie AUS – Schlüssel => Wert für „Aus“ */
const ANIM_OFF = ['bgFollow' => 'off'];

/** Größe der Animation (Einstellungen → Design, je Seite änderbar): Schlüssel => Name; Faktor = Zahl im Schlüssel / 100 */
const BG_SIZES = ['s50' => '50 % (klein)', 's75' => '75 %', 'normal' => '100 % (normal)', 's125' => '125 %', 's150' => '150 % (groß)'];

/** Wirksame Größe als Faktor: Seite (falls gesetzt) sonst Einstellung */
function bg_size(array $p = []): float
{
    $s = ($p['bgSize'] ?? 'default') !== 'default' ? (string) $p['bgSize'] : (string) cfg('bgSize');
    return isset(BG_SIZES[$s]) && $s !== 'normal' ? (int) substr($s, 1) / 100 : 1.0;
}

/** Größe des eigenen Bildes gegenüber dem Hintergrund – gleiche Stufen wie BG_SIZES; Seite (falls gesetzt) sonst Einstellung */
function bg_img_size(array $p = []): float
{
    $s = ($p['bgImgSize'] ?? 'default') !== 'default' ? (string) $p['bgImgSize'] : (string) cfg('bgImgSize');
    return isset(BG_SIZES[$s]) && $s !== 'normal' ? (int) substr($s, 1) / 100 : 1.0;
}

/** Motiv „Eigenes Bild“: als Silhouette (dunkle Form), als Punktbild (jeder Punkt trägt die Helligkeit des Fotos) oder als normales Bild */
const BG_IMAGE_MODES = ['shape' => 'Silhouette', 'photo' => 'Punktbild', 'plain' => 'Normales Bild'];
// Detailgrad eigener Bilder in % (200 = feines Punktbild). Ab 200 ist das Motiv ein Standbild (keine Animationen)
const BG_DETAILS = ['50' => '50 %', '75' => '75 %', '100' => '100 %', '125' => '125 %', '150' => '150 %', '200' => '200 %', '250' => '250 %', '300' => '300 %'];

/** Wert eines Animations-Effekts der Seite: eigene Wahl, sonst „Aus“ */
function anim_val(array $p, string $key): string
{
    $v = (string) ($p[$key] ?? 'default');
    return $v === 'default' || $v === '' ? ANIM_OFF[$key] : $v;
}

/** Alle Motive der Punkt-Animation: Schlüssel => Name (Technik, eigene Objekte, Länder, eigenes Bild, keine) */
function bg_models(bool $withDefault = false): array
{
    $out = $withDefault ? ['default' => 'Wie in den Einstellungen'] : [];
    $out += BG_OBJECTS;
    $out += model_names('object');
    foreach (BG_SHAPES as $k => [$name]) {
        $out[$k] = $name;
    }
    return $out + ['image' => 'Eigenes Bild (Form oder Punktbild)', 'none' => 'Keine Animation'];
}

/** Gruppen für die Auswahlliste im Panel: Überschrift => [Schlüssel, …] */
function bg_groups(bool $withDefault = false): array
{
    return array_filter([
        ''        => $withDefault ? ['default'] : [],
        'Technik' => array_keys(BG_OBJECTS),
        'Objekte' => array_keys(model_names('object')),
        'Länder'  => array_keys(BG_SHAPES),
        'Weitere' => ['image', 'none'],
    ]);
}

/** Gespeicherte eigene Bilder der Hintergrund-Animation (sp_settings 'bg_images'): [['id','label','image','mode'], …]
 *  Erscheinen im Dialog „Motiv wählen“ unter „Weitere“; Auswahl setzt Motiv „Eigenes Bild“ mit diesem Bild und dieser Darstellung. */
const BG_IMAGES_MAX = 60;
function bg_images(): array
{
    $list = json_decode((string) setting_get('bg_images'), true);
    return array_values(array_filter(is_array($list) ? $list : [], fn($i) => is_array($i) && isset($i['id'], $i['label'], $i['image'])
        && pb_clean_image((string) $i['image']) !== ''));
}
function bg_images_store(array $list): void
{
    setting_set('bg_images', json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Adressen, die nicht als Seite vergeben werden dürfen (Ordner, Systemadressen, Blogbeiträge) */
/** Eigene Seiten-Vorlagen (in der Verwaltung gespeichert): [['id','label','desc','page'=>Einstellungen,'blocks'=>[…]], …] */
function page_templates(): array
{
    $list = json_decode((string) setting_get('page_templates'), true);
    return array_values(array_filter(is_array($list) ? $list : [], fn($t) => is_array($t) && isset($t['id'], $t['label'], $t['blocks']) && is_array($t['blocks'])));
}

function pb_reserved(): array
{
    return array_merge(
        ['', 'home', 'index', 'index.php', 'pagebuilder', 'verwaltung', 'login', 'anmelden', 'panel', 'cockpit',
         'assets', 'uploads', 'inc', 'pages', 'storage', 'admin', 'sitemap.xml', 'robots.txt', 'install', 'error', 'fonts', 'images'],
        array_keys($GLOBALS['POSTS'] ?? []),
        function_exists('custom_collections') ? array_column(custom_collections(), 'base') : []   // Adressen eigener Inhaltsarten
    );
}

/** Titel → Adresse. Mit $keepSlash bleiben Unterordner erhalten (z. B. leistungen/fotografie). */
function pb_slugify(string $s, bool $keepSlash = false): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a', 'ø' => 'o']);
    if ($keepSlash) {
        $parts = array_filter(array_map(fn($p) => trim(preg_replace('/[^a-z0-9]+/', '-', $p), '-'), explode('/', $s)), fn($p) => $p !== '');
        return substr(implode('/', array_slice($parts, 0, 3)), 0, 60);
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim(substr($s, 0, 60), '-');
}

function pb_valid_slug(string $slug): bool
{
    return (bool) preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,2}$~', $slug) && strlen($slug) <= 60 && !in_array($slug, pb_reserved(), true);
}

/** Adresse der Seite auf der Website ('' für die Startseite) */
function pb_route(string $slug): string
{
    return $slug === HOME_SLUG ? '' : $slug;
}

/** Seiten verfügbar? (SimplePage: alle Seiten kommen aus der Datenbank) */
function pb_pages_live(): bool
{
    return db_ok();
}

/** Seite laden (null, wenn es sie nicht gibt oder die DB nicht erreichbar ist) */
function pb_load(string $slug): ?array
{
    if (!preg_match('~^[a-z0-9/-]{1,60}$~', $slug) || !db_ok()) {
        return null;
    }
    $st = db()->prepare('SELECT content FROM sp_pages WHERE slug = ? AND deleted_at IS NULL');
    $st->execute([$slug]);
    $p = decj((string) $st->fetchColumn());
    return is_array($p) ? pb_page_defaults($p) : null;
}

/** Fehlende (neuere) Felder mit Standardwerten auffüllen */
function pb_page_defaults(array $p): array
{
    // Grundfelder zuerst (fehlten sie, z. B. bei älteren Seiten oder einer Vorschau ohne diese Felder, gab es „Undefined array key“)
    return $p + ['title' => '', 'menuLabel' => '', 'menuIcon' => 'doc', 'description' => '', 'showHead' => false, 'headTitle' => '', 'headText' => '', 'blocks' => [],
        'seoTitle' => '', 'noindex' => false, 'footer' => false, 'menuOrder' => 50, 'captcha' => 'off','bgModel' => 'default', 'bgImage' => '', 'bgImageMode' => 'shape', 'bgImageColor' => 'on', 'fxRead' => 'default', 'fxHead' => 'default', 'fxTilt' => 'default', 'fxMotion' => 'default',
        'pTheme' => 'default', 'pAccent' => '', 'bgPattern' => 'default', 'bgPatOpts' => [], 'hideNav' => false, 'hideFoot' => false, 'pWidth' => 'default', 'toTop' => false, 'readProgress' => false, 'ogImage' => '', 'expireAt' => '', 'expireTo' => '', 'pageCss' => '', 'bgDetail' => 'default', 'bgColor' => 'default', 'bgColorHex' => '', 'bgFollow' => 'default', 'system' => '', 'bgSize' => 'default', 'bgImgSize' => 'default', 'publishAt' => '', 'passHash' => ''];
}

/** Alle Seiten (ohne Blöcke), zuletzt bearbeitete zuerst */
function pb_list(): array
{
    if (!db_ok()) {
        return [];
    }
    $out = [];
    foreach (db()->query('SELECT content FROM sp_pages WHERE deleted_at IS NULL ORDER BY updated_at DESC') as $row) {
        $p = decj($row['content']);
        if (is_array($p) && isset($p['slug'])) {
            $p = pb_page_defaults($p);
            $p['blockCount'] = count($p['blocks'] ?? []);
            unset($p['blocks']);
            $out[] = $p;
        }
    }
    return $out;
}

/** Seiten-Einstellungen + Blöcke prüfen und vereinheitlichen */
function pb_clean_page(array $in): array
{
    // Nur diese Felder dürfen Listen sein – alle anderen sind Einzelwerte (manipulierte Anfragen: Liste → leer, Kommazahl → Text)
    foreach ($in as $k => $v) {
        if (is_array($v) && !in_array($k, ['blocks', 'bgPatOpts'], true)) $in[$k] = '';
        elseif (is_float($v)) $in[$k] = (string) $v;
    }
    $blocks = [];
    foreach (array_slice(is_array($in['blocks'] ?? null) ? $in['blocks'] : [], 0, 80) as $b) {
        if ($c = pb_clean_block($b)) {
            $blocks[] = $c;
        }
    }
    $str = fn($k, $max = 200) => mb_substr(trim(strip_tags((string) ($in[$k] ?? ''))), 0, $max);
    return [
        'slug'        => (string) ($in['slug'] ?? ''),
        'title'       => $str('title', 120) ?: 'Neue Seite',
        'seoTitle'    => $str('seoTitle', 120),
        'description' => $str('description', 300),
        'noindex'     => !empty($in['noindex']),
        // Passwortschutz: neues Passwort → Hash; sonst bisherigen Hash behalten (Klartext wird nie gespeichert), leer = ohne Schutz
        'passHash'    => trim((string) ($in['passNew'] ?? '')) !== '' ? password_hash(mb_substr((string) $in['passNew'], 0, 200), PASSWORD_DEFAULT)
                       : (preg_match('/^\$(2y|argon2i|argon2id)\$/', (string) ($in['passHash'] ?? '')) ? (string) $in['passHash'] : ''),
        'status'      => ($in['status'] ?? '') === 'published' ? 'published' : 'draft',
        // geplante Veröffentlichung: „Online“ wirkt erst ab diesem Zeitpunkt (leer = sofort)
        'publishAt'   => ($pa = strtotime(str_replace('T', ' ', (string) ($in['publishAt'] ?? '')))) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', (string) ($in['publishAt'] ?? '')) ? date('Y-m-d H:i', $pa) : '',
        'menu'        => !empty($in['menu']),
        'menuLabel'   => $str('menuLabel', 30),
        'menuIcon'    => isset(ICONS[$in['menuIcon'] ?? '']) ? $in['menuIcon'] : 'doc',
        'menuOrder'   => max(0, min(99, (int) ($in['menuOrder'] ?? 50))),
        'footer'      => !empty($in['footer']),
        // Bot-Schutz „Signal-Check“ vor der Seite (inc/captcha.php): off | invisible | normal | strict
        'captcha'     => in_array($in['captcha'] ?? '', ['off', 'invisible', 'normal', 'strict'], true) ? $in['captcha'] : 'off',
        'showHead'    => !empty($in['showHead']),
        'headTitle'   => $str('headTitle', 120),
        'headText'    => $str('headText', 400),
        'bgModel'     => isset(bg_models(true)[$in['bgModel'] ?? '']) ? $in['bgModel'] : 'default',
        'bgImage'     => pb_clean_image((string) ($in['bgImage'] ?? '')),
        'bgImageMode' => isset(BG_IMAGE_MODES[$in['bgImageMode'] ?? '']) ? $in['bgImageMode'] : 'shape',
        'bgImageColor' => ($in['bgImageColor'] ?? 'on') === 'off' ? 'off' : 'on',   // Farben des eigenen Bildes (aus = einfarbige Punkte)
        // Effekte für Inhalte je Seite (Standard = Einstellungen → Design → Darstellung)
        'fxRead'      => in_array($in['fxRead'] ?? '', ['on', 'off'], true) ? $in['fxRead'] : 'default',
        'fxHead'      => in_array($in['fxHead'] ?? '', ['none', 'words', 'type', 'swirl'], true) ? $in['fxHead'] : 'default',
        'fxTilt'      => in_array($in['fxTilt'] ?? '', ['on', 'off'], true) ? $in['fxTilt'] : 'default',
        'fxMotion'    => in_array($in['fxMotion'] ?? '', ['on', 'off'], true) ? $in['fxMotion'] : 'default',   // Einblend-Animationen
        // Darstellung je Seite (Standard = Einstellungen → Design): Hell/Dunkel erzwingen, Akzentfarbe, Hintergrund-Muster
        'pTheme'      => in_array($in['pTheme'] ?? '', ['dark', 'light'], true) ? $in['pTheme'] : 'default',
        'pAccent'     => preg_match('/^#[0-9a-f]{6}$/i', (string) ($in['pAccent'] ?? '')) ? strtolower($in['pAccent']) : '',
        'bgPattern'   => in_array($in['bgPattern'] ?? '', PB_PATTERNS, true) ? $in['bgPattern'] : 'default',
        'bgPatOpts'   => pb_pat_opts_clean($in['bgPatOpts'] ?? []),   // eigene Muster-Einstellungen (Stärke, Farben, Embleme, Feldstation …)
        // Layout: Menüleiste/Fußzeile ausblenden (beides = Landingpage), Inhaltsbreite, „Nach oben“-Knopf, Lesefortschritt
        'hideNav'     => !empty($in['hideNav']),
        'hideFoot'    => !empty($in['hideFoot']),
        'pWidth'      => in_array($in['pWidth'] ?? '', ['narrow', 'wide'], true) ? $in['pWidth'] : 'default',
        'toTop'       => !empty($in['toTop']),
        'readProgress' => !empty($in['readProgress']),
        // Seitenübergang (aus oder eigener Stil) und Lade-Animation je Seite
        'ogImage'     => pb_clean_image((string) ($in['ogImage'] ?? '')),   // eigenes Teilen-Bild (leer = Standard)
        // Ablaufdatum: danach offline (Entwurf-Verhalten) bzw. Weiterleitung auf eine andere Seite
        'expireAt'    => ($ea = strtotime(str_replace('T', ' ', (string) ($in['expireAt'] ?? '')))) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', (string) ($in['expireAt'] ?? '')) ? date('Y-m-d H:i', $ea) : '',
        'expireTo'    => preg_match('~^[a-z0-9/-]{1,60}$~', (string) ($in['expireTo'] ?? '')) ? (string) $in['expireTo'] : '',
        // eigenes CSS (nur Admins – Prüfung in der API); „</“ entfernt, damit der <style>-Block nicht verlassen werden kann
        'pageCss'     => mb_substr(str_replace('<', '', (string) ($in['pageCss'] ?? '')), 0, 20000),   // jedes „<“ raus (nicht nur „</“ – das ließe sich verschachteln)
        'bgDetail'    => isset(BG_DETAILS[(string) ($in['bgDetail'] ?? '')]) ? (string) $in['bgDetail'] : 'default',
        'bgColor'     => isset(BG_COLORS[$in['bgColor'] ?? '']) ? $in['bgColor'] : 'default',
        'bgColorHex'  => preg_match('/^#[0-9a-f]{6}$/i', (string) ($in['bgColorHex'] ?? '')) ? strtolower($in['bgColorHex']) : '',
        'bgSize'        => isset(BG_SIZES[$in['bgSize'] ?? '']) ? $in['bgSize'] : 'default',
        'bgImgSize'     => isset(BG_SIZES[$in['bgImgSize'] ?? '']) ? $in['bgImgSize'] : 'default',   // Größe des eigenen Bildes gegenüber dem Hintergrund
        'bgFollow'   => isset(BG_FOLLOW[$in['bgFollow'] ?? '']) ? $in['bgFollow'] : 'default',
        'system'      => preg_replace('/[^a-z]/', '', (string) ($in['system'] ?? '')),   // Herkunft (z. B. „impressum“) für Hinweise
        'created'     => (string) ($in['created'] ?? date('c')),
        'updated'     => date('c'),
        'blocks'      => $blocks,
    ];
}

/**
 * Seite speichern. $original = bisherige Adresse ('' = neue Seite).
 * Wird die Adresse geändert, bleibt es derselbe Datensatz.
 */
function pb_save(array $page, string $original = ''): bool
{
    $json = encj($page);   // Titel und Inhalt verschlüsselt, Adresse (slug) und Status bleiben lesbar (Aufruf, Sitemap)
    $title = enc($page['title']);
    $created = date('Y-m-d H:i:s', strtotime($page['created']) ?: time());
    if ($original === '') {
        $st = db()->prepare('INSERT INTO sp_pages (slug, title, status, in_menu, content, created_at, updated_at) VALUES (?,?,?,?,?,?,NOW())');
        return $st->execute([$page['slug'], $title, $page['status'], (int) $page['menu'], $json, $created]);
    }
    $st = db()->prepare('UPDATE sp_pages SET slug = ?, title = ?, status = ?, in_menu = ?, content = ?, updated_at = NOW() WHERE slug = ? AND deleted_at IS NULL');
    return $st->execute([$page['slug'], $title, $page['status'], (int) $page['menu'], $json, $original]) && $st->rowCount() === 1;
}

/* ---------------------------------------------------------------- Versionen (Pagebuilder → „Versionen“)
   Jeder Speichern-Vorgang legt einen Stand an (Tabelle sp_page_versions, Inhalt verschlüsselt wie sp_pages), je Seite
   bleiben die letzten PB_VERSIONS_KEEP. Zuordnung über die Datensatz-Nummer der Seite – überlebt Adressänderungen.
   Die Tabelle entsteht beim ersten Gebrauch (keine Schema-Version nötig). */
const PB_VERSIONS_KEEP = 30;
function pb_versions_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS sp_page_versions (
        id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_id    INT UNSIGNED NOT NULL,
        user_enc   VARCHAR(400) NULL,
        note       VARCHAR(80)  NOT NULL DEFAULT '',
        content    LONGTEXT     NOT NULL,
        created_at DATETIME     NOT NULL,
        KEY idx_page (page_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}
function pb_page_id(string $slug): int
{
    $st = db()->prepare('SELECT id FROM sp_pages WHERE slug = ? AND deleted_at IS NULL');
    $st->execute([$slug]);
    return (int) $st->fetchColumn();
}
/** Stand nach dem Speichern ablegen; $note z. B. „Gespeichert“ / „Veröffentlicht“ */
function pb_version_add(array $page, string $note): void
{
    try {
        pb_versions_table();
        $id = pb_page_id($page['slug']);
        if (!$id) return;
        $me = function_exists('pb_me') ? pb_me() : null;
        db()->prepare('INSERT INTO sp_page_versions (page_id, user_enc, note, content, created_at) VALUES (?,?,?,?,NOW())')
            ->execute([$id, $me ? enc((string) $me['username']) : null, mb_substr($note, 0, 80), encj($page)]);
        // ältere Stände über der Höchstzahl entfernen
        $keep = db()->prepare('SELECT id FROM sp_page_versions WHERE page_id = ? ORDER BY id DESC LIMIT ' . PB_VERSIONS_KEEP);
        $keep->execute([$id]);
        $ids = $keep->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) >= PB_VERSIONS_KEEP) {
            db()->prepare('DELETE FROM sp_page_versions WHERE page_id = ? AND id < ?')->execute([$id, (int) min($ids)]);
        }
    } catch (Throwable $e) {
        error_log('SimplePage Seitenversion: ' . $e->getMessage());   // Speichern der Seite selbst bleibt gültig
    }
}
/** Liste der Stände einer Seite (neueste zuerst): id, Zeit, Benutzer, Notiz, Titel, Status, Anzahl Bausteine */
function pb_versions(string $slug): array
{
    pb_versions_table();
    $id = pb_page_id($slug);
    if (!$id) return [];
    $st = db()->prepare('SELECT id, user_enc, note, content, created_at FROM sp_page_versions WHERE page_id = ? ORDER BY id DESC LIMIT ' . PB_VERSIONS_KEEP);
    $st->execute([$id]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = decj($r['content']);
        $out[] = ['id' => (int) $r['id'], 'at' => $r['created_at'], 'user' => $r['user_enc'] ? (string) dec($r['user_enc']) : '', 'note' => $r['note'],
            'title' => (string) ($p['title'] ?? ''), 'status' => (string) ($p['status'] ?? ''), 'blocks' => is_array($p['blocks'] ?? null) ? count($p['blocks']) : 0];
    }
    return $out;
}
/** Einen Stand laden (nur, wenn er zu dieser Seite gehört) */
function pb_version_get(string $slug, int $vid): ?array
{
    pb_versions_table();
    $st = db()->prepare('SELECT v.content FROM sp_page_versions v JOIN sp_pages p ON p.id = v.page_id WHERE v.id = ? AND p.slug = ? AND p.deleted_at IS NULL');
    $st->execute([$vid, $slug]);
    $c = $st->fetchColumn();
    return $c ? pb_page_defaults((array) decj($c)) : null;
}

/** Seite löschen: bleibt in der Datenbank (deleted_at), die Adresse wird wieder frei */
function pb_delete(string $slug): bool
{
    $st = db()->prepare("UPDATE sp_pages SET deleted_at = NOW(), slug = CONCAT(LEFT(slug, 60), '~', UNIX_TIMESTAMP()) WHERE slug = ? AND deleted_at IS NULL");
    $st->execute([$slug]);
    return $st->rowCount() === 1;
}

/**
 * Darf der angemeldete Verwaltungs-Zugang auf der Website Nicht-Öffentliches sehen (Entwürfe, geplante/abgelaufene und
 * passwortgeschützte Seiten, versteckte Einträge)? Prüft wie pb_authed(): 4 Std. Leerlauf, beendete Sitzung, gelöschter
 * Benutzer – und das Recht. $perm: 'pages' (Seiten) | 'editor' (Seiten oder irgendeine Inhaltsart). Verlängert die Sitzung nicht.
 */
function pb_viewer(string $perm = 'pages'): bool
{
    static $cache = [];
    if (array_key_exists($perm, $cache)) {
        return $cache[$perm];
    }
    if (function_exists('pb_authed') && function_exists('pb_can')) {   // Verwaltung/Pagebuilder (Vorschau): vollständige Prüfung vorhanden
        return $cache[$perm] = pb_authed() && pb_can($perm);
    }
    $id = $_SESSION['pb_auth'] ?? null;
    if (!is_int($id) || $id < 1 || time() - (int) ($_SESSION['pb_seen'] ?? 0) > 4 * 3600 || !db_ok()) {
        return $cache[$perm] = false;
    }
    try {
        require_once ROOT . '/inc/ops.php';
        if (!sess_check($id)) {   // im Konto bzw. von einem Administrator beendet
            return $cache[$perm] = false;
        }
        $st = db()->prepare('SELECT perms FROM sp_users WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {   // Benutzer gelöscht
            return $cache[$perm] = false;
        }
        if ($row['perms'] === null || $row['perms'] === '') {   // Administrator
            return $cache[$perm] = true;
        }
        $p = json_decode((string) (dec((string) $row['perms']) ?? ''), true);   // nicht lesbar = keine Rechte
        if (!is_array($p)) {
            return $cache[$perm] = false;
        }
        return $cache[$perm] = $perm === 'editor' ? (!empty($p['pages']) || !empty($p['settings']) || !empty($p['content'])) : !empty($p[$perm]);
    } catch (Throwable $e) {
        error_log('SimplePage pb_viewer: ' . $e->getMessage());
        return $cache[$perm] = false;
    }
}

/* Baustein „Eigenes HTML“: der Code wird unverändert ausgegeben (auch <script>). Neu schreiben oder ändern dürfen ihn deshalb
   nur Administratoren – sonst könnte ein Zugang mit Pagebuilder-Recht Skripte einschleusen, die beim Öffnen durch einen Admin
   mit dessen Rechten laufen. Andere Zugänge dürfen vorhandenen Code (von Seiten/Vorlagen) behalten, verschieben und kopieren. */
function pb_html_codes(array $blocks): array
{
    $out = [];
    foreach ($blocks as $b) {
        if (is_array($b) && ($b['type'] ?? '') === 'html' && trim((string) ($b['data']['html'] ?? '')) !== '') {
            $out[] = (string) $b['data']['html'];
        }
    }
    return $out;
}
/** Bereits gespeicherter HTML-Code (alle Seiten, eigene Vorlagen, Standardtext des Bausteins) als Menge */
function pb_html_known(): array
{
    $set = [];
    $def = '';
    foreach (defined('BLOCKS') ? (BLOCKS['html']['fields'] ?? []) : [] as $f) {
        if ($f['key'] === 'html') {
            $def = (string) $f['default'];
        }
    }
    if ($def !== '') {
        $set[str_replace("\r", '', $def)] = true;
    }
    foreach (db()->query('SELECT content FROM sp_pages WHERE deleted_at IS NULL') as $r) {
        $p = decj((string) $r['content']);
        foreach (is_array($p) ? pb_html_codes($p['blocks'] ?? []) : [] as $h) {
            $set[$h] = true;
        }
    }
    foreach (page_templates() as $t) {
        foreach (pb_html_codes($t['blocks'] ?? []) as $h) {
            $set[$h] = true;
        }
    }
    return $set;
}
/** Enthalten die Bausteine HTML-Code, den nur ein Administrator speichern darf? (true = unbekannter Code) */
function pb_html_foreign(array $blocks): bool
{
    $codes = pb_html_codes($blocks);
    if (!$codes) {
        return false;
    }
    $known = pb_html_known();
    foreach ($codes as $h) {
        if (!isset($known[$h])) {
            return true;
        }
    }
    return false;
}

/** Ist die Seite öffentlich sichtbar? Status „Online“ und – falls geplant – Veröffentlichungszeitpunkt erreicht */
function pb_live(array $p): bool
{
    return ($p['status'] ?? '') === 'published' && (($p['publishAt'] ?? '') === '' || strtotime($p['publishAt']) <= time()) && !pb_expired($p);
}
/** Ablaufdatum erreicht? (danach wie offline bzw. Weiterleitung auf expireTo) */
function pb_expired(array $p): bool
{
    return ($p['expireAt'] ?? '') !== '' && strtotime($p['expireAt']) <= time();
}
/* Eigene Muster-Einstellungen einer Seite: dieselben Schlüssel wie in Gestaltung → Design (bgPatternStr, bgPatternMouse). Geprüft nach dem Feldtyp im Einstellungs-Schema; fehlender Schlüssel = Standard aus dem Design.
   Wirkt beim Aufbau der Seite über cfg()-Überlagerung (page_start in inc/layout.php). */
const PB_PAT_OPT_RE = '/^(bgPatternStr|bgPatternMouse)$/';
function pb_pat_opts_clean($in): array
{
    if (!is_array($in) || !function_exists('settings_schema')) return [];
    static $fields = null;
    if ($fields === null) {
        $fields = [];
        foreach (settings_schema()['design']['fields'] ?? [] as $f) {
            if (!empty($f['key']) && preg_match(PB_PAT_OPT_RE, $f['key'])) $fields[$f['key']] = $f;
        }
    }
    $out = [];
    foreach ($in as $k => $v) {
        $f = $fields[$k] ?? null;
        if (!$f || $v === null || $v === 'default') continue;
        switch ($f['type']) {
            case 'checkbox': $out[$k] = (bool) $v; break;
            case 'select':   if (isset($f['options'][(string) $v])) $out[$k] = (string) $v; break;
            case 'color':    if (preg_match('/^#[0-9a-f]{6}$/i', (string) $v)) $out[$k] = strtolower((string) $v); break;
            case 'text':     $out[$k] = mb_substr(trim(strip_tags((string) $v)), 0, 40); break;
        }
    }
    return $out;
}

// Werte je Seite (wie BG_PATTERNS in inc/layout.php – hier ohne Abhängigkeit, die API lädt layout.php nicht immer)
const PB_PATTERNS = ['none', 'rings', 'dots', 'iso', 'squares', 'diamonds', 'net', 'hex', 'bokeh', 'contour', 'aurora'];

/** Veröffentlichte Seiten (für Menü, Fußzeile, Sitemap), sortiert nach Menü-Reihenfolge – geplante erst ab ihrem Zeitpunkt */
function pb_published(bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $cache = array_values(array_filter(pb_list(), 'pb_live'));
        usort($cache, fn($a, $b) => [$a['menuOrder'], $a['created']] <=> [$b['menuOrder'], $b['created']]);
    }
    return $cache;
}

/* ---------------------------------------------------------------------
   Hauptmenü (obere Leiste) – im Pagebuilder unter „Navigation“ einstellbar.
   Gespeichert in sp_settings (name = 'nav') als Liste:
   [{type: 'page', slug, label, icon, sub} | {type: 'url', url, label, icon, blank, sub}]
   sub = true: Unterpunkt des Haupteintrags darüber (eine Ebene; der Haupteintrag bleibt selbst ein Link).
   Solange nichts gespeichert ist, gilt wie bisher „Im Hauptmenü anzeigen“ der Seiten.
   --------------------------------------------------------------------- */
const NAV_MAX = 10;       // Haupteinträge
const NAV_SUB_MAX = 12;   // Unterpunkte je Haupteintrag

/** Gespeicherte Einträge (roh, noch nicht aufgelöst); null = noch nie eingestellt */
function nav_saved(): ?array
{
    if (!db_ok()) {
        return null;
    }
    $v = json_decode((string) setting_get('nav'), true);
    return is_array($v) ? $v : null;
}

/** Einträge für den Editor (gespeichert oder aus den Seiten-Häkchen übernommen) */
function nav_items(): array
{
    $saved = nav_saved();
    if ($saved !== null) {
        return $saved;
    }
    $out = [];
    foreach (pb_published() as $p) {
        if ($p['menu']) {
            $out[] = ['type' => 'page', 'slug' => $p['slug'], 'label' => $p['menuLabel'] ?: '', 'icon' => $p['menuIcon'] ?? 'doc'];
        }
    }
    return $out;
}

function nav_clean(array $in): array
{
    $out  = [];
    $tops = 0; $subs = 0;
    foreach (array_slice($in, 0, NAV_MAX * (NAV_SUB_MAX + 1)) as $it) {
        if (!is_array($it)) {
            continue;
        }
        $label = mb_substr(trim(strip_tags((string) ($it['label'] ?? ''))), 0, 30);
        $icon  = isset(ICONS[$it['icon'] ?? '']) ? $it['icon'] : 'doc';
        if (($it['type'] ?? '') === 'url') {
            $url = pb_clean_url((string) ($it['url'] ?? ''));
            if ($url === '' || $label === '') {
                continue;   // eigener Link braucht Ziel und Namen
            }
            $row = ['type' => 'url', 'url' => $url, 'label' => $label, 'icon' => $icon, 'blank' => !empty($it['blank'])];
        } elseif (($it['type'] ?? '') === 'none') {
            if ($label === '') {
                continue;   // „Kein Link“ (nur Unterpunkte) braucht einen Namen
            }
            $row = ['type' => 'none', 'label' => $label, 'icon' => $icon];
        } else {
            $slug = (string) ($it['slug'] ?? '');
            if (!pb_valid_slug($slug) && $slug !== HOME_SLUG) {
                continue;
            }
            $row = ['type' => 'page', 'slug' => $slug, 'label' => $label, 'icon' => $icon];
        }
        // Unterpunkt nur, wenn es darüber einen Haupteintrag gibt (der erste Eintrag ist immer ein Haupteintrag)
        $sub = !empty($it['sub']) && $tops > 0 && $subs < NAV_SUB_MAX && $row['type'] !== 'none';   // „Kein Link“ ist immer Haupteintrag   // zu viele Unterpunkte → wird Haupteintrag statt zu verschwinden
        if ($sub) {
            $subs++;
        } elseif ($tops >= NAV_MAX) {
            continue;
        } else {
            $tops++;
            $subs = 0;
        }
        $out[] = $row + ['sub' => $sub];
    }
    return $out;
}

function nav_save(array $items): array
{
    $items = nav_clean($items);
    setting_set('nav', json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $items;
}

/** Seite für den Browser (Verwaltung/Pagebuilder): den Passwort-Hash nie mitschicken – nur „*“ = Passwort gesetzt */
function pb_public_page(array $p): array
{
    $p['passHash'] = ($p['passHash'] ?? '') !== '' ? '*' : '';
    return $p;
}

/* ---------------------------------------------------------------------
   Weiterleitungen: Ändert sich die Adresse einer Seite, leitet die alte Adresse dauerhaft (301) auf die neue.
   Gespeichert in sp_settings 'redirects' als {alt: neu}. Ketten werden aufgelöst (a→b, b→c ⇒ a→c, b→c);
   bekommt eine alte Adresse wieder eine echte Seite, gilt die Seite (der Router prüft Weiterleitungen erst vor dem 404).
   --------------------------------------------------------------------- */
function redirects(): array
{
    if (!db_ok()) {
        return [];
    }
    $v = json_decode((string) setting_get('redirects'), true);
    return is_array($v) ? $v : [];
}

function redirect_add(string $old, string $new): void
{
    if ($old === $new || $old === '' || $old === HOME_SLUG) {
        return;
    }
    $r = redirects();
    unset($r[$new]);                       // die neue Adresse ist wieder eine echte Seite
    foreach ($r as $k => $to) {
        if ($to === $old) {
            $r[$k] = $new;                 // Ketten auflösen
        }
    }
    $r[$old] = $new;
    setting_set('redirects', json_encode(array_slice($r, -300, null, true), JSON_UNESCAPED_SLASHES));
}

/** Ziel für eine alte Adresse (oder null) */
function redirect_target(string $route): ?string
{
    $to = redirects()[$route] ?? null;
    return is_string($to) && $to !== $route ? $to : null;
}

/* ---------------------------------------------------------------------
   Vorschau-Links: geheimer Link (…/adresse?vorschau=TOKEN), mit dem jemand einen Entwurf, eine geplante Seite oder einen
   ausgeblendeten Blogbeitrag ansehen kann, ohne sich anzumelden (z. B. zum Abstimmen mit Kunden). 14 Tage gültig,
   immer „noindex“. Gespeichert in sp_settings 'preview_tokens' als {token: {route, exp}}.
   --------------------------------------------------------------------- */
const PREVIEW_DAYS = 14;

function preview_tokens(): array
{
    if (!db_ok()) {
        return [];
    }
    $v = json_decode((string) setting_get('preview_tokens'), true);
    return array_filter(is_array($v) ? $v : [], fn($t) => is_array($t) && ($t['exp'] ?? 0) > time());   // abgelaufene fallen weg
}

/** Link erzeugen (gleiche Adresse → derselbe, noch gültige Link wird verlängert) */
function preview_link(string $route): array
{
    $all = preview_tokens();
    $tok = array_search($route, array_map(fn($t) => $t['route'], $all), true);
    if (!is_string($tok)) {
        $tok = bin2hex(random_bytes(12));
    }
    $all[$tok] = ['route' => $route, 'exp' => time() + PREVIEW_DAYS * 86400];
    setting_set('preview_tokens', json_encode($all, JSON_UNESCAPED_SLASHES));
    return ['url' => site_url() . '/' . $route . '?vorschau=' . $tok, 'expires' => date('d.m.Y', $all[$tok]['exp'])];
}

/** Gehört der Vorschau-Token aus der Adresse zu dieser Seite? */
function preview_token_ok(string $route): bool
{
    $tok = (string) ($_GET['vorschau'] ?? '');
    if (!preg_match('/^[a-f0-9]{24}$/', $tok)) {
        return false;
    }
    $t = preview_tokens()[$tok] ?? null;
    return $t !== null && hash_equals((string) $t['route'], $route);
}

/** Seite umbenannt → Menü-Eintrag mitziehen */
function nav_rename(string $old, string $new): void
{
    $saved = nav_saved();
    if ($saved === null || $old === $new) {
        return;
    }
    foreach ($saved as &$it) {
        if (($it['type'] ?? '') === 'page' && ($it['slug'] ?? '') === $old) {
            $it['slug'] = $new;
        }
    }
    unset($it);
    setting_set('nav', json_encode($saved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Für die Website: [['href', 'route' (für „aktiv“, sonst null), 'label', 'icon', 'blank', 'children' => [gleiche Form]], …]
 *  – nur veröffentlichte Seiten. Fällt ein Haupteintrag weg (z. B. Seite offline), rücken seine Unterpunkte nach oben. */
function nav_resolved(?array $items = null): array
{
    $pages = [];
    foreach (pb_published() as $p) {
        $pages[$p['slug']] = $p;
    }
    $out = [];
    $parent = null;   // Index des letzten sichtbaren Haupteintrags
    $lostParent = false;
    foreach ($items ?? nav_items() as $it) {
        $row = null;
        if (($it['type'] ?? '') === 'url') {
            $row = ['href' => pb_href($it['url']), 'route' => null, 'label' => $it['label'], 'icon' => $it['icon'], 'blank' => !empty($it['blank']) || pb_is_external($it['url'])];
        } elseif (($it['type'] ?? '') === 'none') {   // kein Link: nur Überschrift für die Unterpunkte (href null)
            $row = ['href' => null, 'route' => null, 'label' => $it['label'], 'icon' => $it['icon'], 'blank' => false];
        } elseif (isset($pages[$it['slug'] ?? ''])) {
            $p = $pages[$it['slug']];
            $route = pb_route($p['slug']);
            $row = ['href' => url($route), 'route' => $route, 'label' => ($it['label'] ?? '') ?: ($p['menuLabel'] ?: $p['title']), 'icon' => $it['icon'] ?? 'doc', 'blank' => false];
        }
        $sub = !empty($it['sub']);
        if (!$sub) {
            $lostParent = $row === null;
        }
        if ($row === null) {
            continue;
        }
        if ($sub && $row['href'] === null) {
            continue;   // Unterpunkt ohne Link ergibt keinen Sinn
        }
        if ($sub && !$lostParent && $parent !== null) {
            $out[$parent]['children'][] = $row;
            continue;
        }
        $out[] = $row + ['children' => []];
        if (!$sub) {
            $parent = array_key_last($out);
        }
    }
    // „Kein Link“ ohne (sichtbare) Unterpunkte wäre ein toter Eintrag → weglassen
    return array_values(array_filter($out, fn($n) => $n['href'] !== null || $n['children']));
}

/* Reihenfolge der Fußzeile (Pagebuilder → Seite → Fußzeile: Liste zum Verschieben statt Zahl).
   Gespeichert wird weiter menuOrder je Seite: 10, 20, 30 … (ab 10 Seiten 1, 2, 3 …). */
function pb_footer_order_value(int $i, int $n): int
{
    return min(99, $n <= 9 ? ($i + 1) * 10 : $i + 1);
}
/** menuOrder der übrigen Fußzeilen-Seiten nach der Liste setzen ($skip = gerade gespeicherte Seite); Rückgabe [slug => menuOrder] */
function pb_footer_reorder(array $slugs, string $skip = ''): array
{
    $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs), fn($s) => $s !== '')));
    $out = [];
    foreach ($slugs as $i => $slug) {
        $v = pb_footer_order_value($i, count($slugs));
        $out[$slug] = $v;
        if ($slug === $skip) continue;
        $p = pb_load($slug);
        if (!$p || empty($p['footer']) || (int) $p['menuOrder'] === $v) continue;
        $p['menuOrder'] = $v;
        pb_save($p, $slug);
    }
    return $out;
}

/** Fußzeile: [Adresse => Label] */
function pb_footer_pages(): array
{
    $out = [];
    foreach (pb_published() as $p) {
        if ($p['footer']) {
            $out[pb_route($p['slug'])] = $p['menuLabel'] ?: $p['title'];
        }
    }
    return $out;
}

/* ---------- Passwortgeschützte Seiten ----------
   Gespeichert wird nur der Hash (password_hash). Die Freischaltung gilt für die Sitzung des Browsers und erlischt,
   sobald das Passwort im Pagebuilder geändert wird (Schlüssel enthält einen Teil des Hashs). */
function pb_unlock_key(array $page): string
{
    return 'pg_unlock_' . md5($page['slug'] . '|' . $page['passHash']);
}

function pb_unlocked(array $page): bool
{
    return !empty($_SESSION[pb_unlock_key($page)]);
}

/** Adresse der gerade gezeigten Seite für Formulare – über eine eigene Subdomain (Seite liegt dort unter „/“) die Startadresse */
function pb_self_url(string $route): string
{
    return !empty($GLOBALS['SUB_PAGE']) ? url('') : url($route);
}


function pb_render_locked(array $page, string $route): void
{
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['page_pass'])) {
        // höchstens 5 Versuche je 10 Minuten und Sitzung, jeder Fehlversuch bremst zusätzlich
        $_SESSION['pg_tries'] = array_values(array_filter($_SESSION['pg_tries'] ?? [], fn($t) => $t > time() - 600));
        if (!hash_equals($_SESSION['csrf'] ?? '', is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '')) {
            $error = 'Die Sitzung ist abgelaufen – bitte noch einmal versuchen.';
        } elseif (count($_SESSION['pg_tries']) >= 5 || throttle_blocked('seite', $page['slug'], 8, 60, 15)) {
            // zusätzlich in der Datenbank: 8 Fehlversuche je IP bzw. 60 je Seite (alle IPs) in 15 Minuten – neue Sitzung hilft nicht
            $error = 'Zu viele Versuche. Bitte in ein paar Minuten erneut probieren.';
        } elseif (password_verify(is_string($_POST['page_pass']) ? $_POST['page_pass'] : '', $page['passHash'])) {
            session_regenerate_id(true);
            $_SESSION[pb_unlock_key($page)] = time();
            $_SESSION['pg_tries'] = [];
            header('Location: ' . pb_self_url($route), true, 303);
            exit;
        } else {
            throttle_hit('seite', $page['slug']);
            $_SESSION['pg_tries'][] = time();
            usleep(600000);
            $error = 'Das Passwort stimmt nicht.';
        }
    }
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    page_start([
        'title'     => $page['title'],
        'section'   => $route,
        'tag'       => $page['menuLabel'] ?: $page['title'],
        'noindex'   => true,
        'bg'        => $page['bgModel'],
        'bgImage'   => $page['bgImage'],
        'bgImageMode' => $page['bgImageMode'],
        'bgImageColor' => $page['bgImageColor'] ?? 'on',
        'bgDetail'  => $page['bgDetail'],
        'bgColor'   => bg_color($page),
        'bgFollow'  => $page['bgFollow'],
    ]); ?>
    <section class="panel pg-lock">
        <span class="pg-lock-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></span>
        <span class="tag">Geschützte Seite</span>
        <h1 class="h2"><?= e($page['title']) ?></h1>
        <p class="muted">Diese Seite ist mit einem Passwort geschützt.</p>
        <form method="post" class="pg-lock-form" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input class="input" type="password" name="page_pass" placeholder="Passwort" aria-label="Passwort" required autofocus>
            <button class="btn btn-primary" type="submit">Öffnen</button>
        </form>
        <?php if ($error !== ''): ?><p class="pg-lock-err" role="alert"><?= e($error) ?></p><?php endif; ?>
    </section>
    <?php page_end();
}

/** Komplette Seite ausgeben (Website und Vorschau) */
function pb_render_page(array $page): void
{
    $page = pb_page_defaults($page);
    $route = pb_route($page['slug']);

    // Bot-Schutz (Signal-Check): vor allem anderen eine kurze Prüfung – Angemeldete und die Vorschau sehen die Seite direkt
    if (($page['captcha'] ?? 'off') !== 'off' && empty($GLOBALS['PB_PREVIEW']) && !pb_viewer('pages')) {
        require_once __DIR__ . '/captcha.php';
        if (!captcha_page_gate($page, $route, pb_self_url($route))) {
            return;
        }
    }

    // Passwortschutz: ohne Freischaltung (oder Anmeldung in der Verwaltung) nur das Passwort-Formular, kein Inhalt
    if ($page['passHash'] !== '' && empty($GLOBALS['PB_PREVIEW']) && !pb_viewer('pages') && !pb_unlocked($page)) {
        pb_render_locked($page, $route);
        return;
    }


    // Kontaktformular: Absenden verarbeiten, bevor etwas ausgegeben wird (Weiterleitung nach Erfolg)
    $GLOBALS['PB_SELF'] = pb_self_url($route);
    foreach ($page['blocks'] as $b) {
        if ($b['type'] === 'contact' && empty($b['hidden'])) {
            if (empty($GLOBALS['PB_PREVIEW'])) {
                contact_handle(pb_self_url($route), $b['data']);
            }
            break;
        }
    }
    // Termin-Anfrage (je Baustein) und Presse-ZIP (?sppress=…) – ebenfalls vor der Ausgabe
    if (empty($GLOBALS['PB_PREVIEW'])) {
        foreach ($page['blocks'] as $b) {
            if ($b['type'] === 'booking' && empty($b['hidden'])) booking_handle(pb_self_url($route), $b);
        }
        if (isset($_GET['sppress'])) press_handle($page['blocks']);
    }

    $tag = $page['menuLabel'] ?: $page['title'];
    // Beitragsseite aus Bausteinen (blog/<adresse>): Titel, Untertitel, Kurztext und Titelbild kommen aus dem Blogbeitrag
    $post = null;
    $GLOBALS['PB_CUR_POST'] = '';
    if (str_starts_with($page['slug'], 'blog/') && function_exists('post_get')) {
        $ps = substr($page['slug'], 5);
        $post = post_get($ps, !empty($GLOBALS['PB_PREVIEW']) || pb_viewer('editor'));
        if ($post) {
            $GLOBALS['PB_CUR_POST'] = $ps;
        }
    }
    page_start($post ? [
        'title'       => $page['seoTitle'] ?: $post['title'],
        'description' => $page['description'] ?: ($post['excerpt'] ?: null),
        'section'     => 'blog',
        'tag'         => 'Blog',
        'ogType'      => 'article',
        'image'       => $page['ogImage'] !== '' ? img($page['ogImage']) : ($post['cover'] !== '' ? img($post['cover']) : null),   // eigenes Teilen-Bild vor Titelbild
        'ogKicker'    => ($post['tags'][0] ?? '') !== '' ? 'Blog · ' . $post['tags'][0] : 'Blog',
        'articleTags' => array_merge($post['tags'] ?? [], $post['keywords'] ?? []),
        'back'        => [url('blog'), 'Alle Beiträge'],
        'heading'     => [$page['showHead'] && $page['headTitle'] !== '' ? $page['headTitle'] : $post['title'],
                          $page['showHead'] && $page['headText'] !== '' ? e($page['headText']) : e($post['subtitle'])],
        'noindex'     => $page['noindex'],
    ] + pb_page_bg($page) : [
        'title'       => $route === '' ? ($page['seoTitle'] ?: '') : ($page['seoTitle'] ?: $page['title']),
        'description' => $page['description'] ?: null,
        'section'     => $route,
        'tag'         => $route === '' ? cfg('tagline') : $tag,
        'heading'     => $page['showHead'] ? [$page['headTitle'] ?: $page['title'], $page['headText'] !== '' ? e($page['headText']) : ''] : null,
        'noindex'     => !pb_live($page) || $page['noindex'],
        'image'       => $page['ogImage'] !== '' ? img($page['ogImage']) : null,   // eigenes Teilen-Bild (leer = Standard)
    ] + pb_page_bg($page));
    echo pb_render_blocks($page['blocks']);
    page_end();
}

/** Hintergrund-Animation einer Seite für page_start() */
function pb_page_bg(array $page): array
{
    return [
        'bg'          => $page['bgModel'],
        'bgImage'     => $page['bgImage'],
        'bgImageMode' => $page['bgImageMode'],
        'bgImageColor' => $page['bgImageColor'] ?? 'on',
        'fxRead'      => $page['fxRead'] ?? 'default',
        'fxHead'      => $page['fxHead'] ?? 'default',
        'fxTilt'      => $page['fxTilt'] ?? 'default',
        'fxMotion'    => $page['fxMotion'] ?? 'default',
        // Darstellung, Layout, eigenes CSS je Seite (page_start in inc/layout.php)
        'pTheme'      => $page['pTheme'] ?? 'default',
        'pAccent'     => $page['pAccent'] ?? '',
        'bgPattern'   => $page['bgPattern'] ?? 'default',
        'bgPatOpts'   => is_array($page['bgPatOpts'] ?? null) ? $page['bgPatOpts'] : [],
        'hideNav'     => !empty($page['hideNav']),
        'hideFoot'    => !empty($page['hideFoot']),
        'pWidth'      => $page['pWidth'] ?? 'default',
        'toTop'       => !empty($page['toTop']),
        'readProgress' => !empty($page['readProgress']),
        'pageCss'     => $page['pageCss'] ?? '',
        'bgDetail'    => $page['bgDetail'],
        'bgColor'     => bg_color($page),
        'bgSize'      => bg_size($page),
        'bgImgSize'   => bg_img_size($page),   // Größe des eigenen Bildes gegenüber dem Hintergrund (Faktor)
        'bgFollow'    => $page['bgFollow'],
    ];
}
