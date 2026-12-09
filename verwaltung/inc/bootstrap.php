<?php
/* =====================================================================
   SimplePage Verwaltung – gemeinsamer Start für /verwaltung/ und /pagebuilder/
   (Anmeldung, Schutz, Website-Teile, Grundgerüst der Oberfläche)
   ===================================================================== */
declare(strict_types=1);

// Basis-Pfad der Website = Ordner über /verwaltung bzw. /pagebuilder
if (!defined('BASE')) {
    define('BASE', rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/'));
}

require_once __DIR__ . '/../../inc/config.php';
require_once __DIR__ . '/../../inc/data.php';
require_once __DIR__ . '/../../inc/layout.php';
require_once __DIR__ . '/../../inc/sections.php';
require_once __DIR__ . '/../../inc/contact.php';
require_once __DIR__ . '/../../inc/blocks.php';
require_once __DIR__ . '/../../inc/pages.php';
require_once __DIR__ . '/../../inc/collections.php';
require_once __DIR__ . '/../../inc/settings.php';
require_once __DIR__ . '/../../inc/ops.php';   // Sitzungen, Änderungsprotokoll, Aufbewahrung

// Noch nicht eingerichtet → Einrichtungsassistent (install/), außer der Assistent lädt diese Datei selbst
if (!sp_installed() && !defined('SP_INSTALLER')) {
    header('Location: ' . url('install/'), true, 302);
    exit;
}

const PB_UPLOAD_DIR  = ROOT . '/uploads';
const PB_MAX_UPLOAD  = 45 * 1024 * 1024;   // 30 MB (Bilder-Upload Mediathek/Pagebuilder; PHP: upload_max_filesize/post_max_size ≥ 30M nötig)
const PB_SESSION_TTL = 4 * 3600;           // nach 4 Std. Inaktivität abmelden

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

/* ---------------------------------------------------------------------
   Anmeldung – alles in der Datenbank:
   sp_users  (Benutzername, Passwort-Hash, letzte Anmeldung)
   sp_logins (jeder Anmeldeversuch: Bremse gegen Passwort-Raten + Protokoll)
   --------------------------------------------------------------------- */
const PB_MIN_PASSWORD = 10;

function pb_has_users(): bool
{
    return (int) db()->query('SELECT COUNT(*) FROM sp_users')->fetchColumn() > 0;
}

function pb_is_local(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

/** Benutzername: 3–40 Zeichen, Buchstaben, Ziffern, . _ - @ */
function pb_clean_username(string $u): string
{
    return mb_strtolower(trim($u));
}

function pb_valid_username(string $u): bool
{
    return (bool) preg_match('/^[\p{L}0-9._@-]{3,40}$/u', $u);
}

function pb_user(int $id): ?array
{
    $st = db()->prepare('SELECT id, username, name_enc, perms, created_at, last_login_at, last_login_ip FROM sp_users WHERE id = ?');
    $st->execute([$id]);
    return pb_user_row($st->fetch() ?: null);
}

function pb_users(): array
{
    // Namen liegen verschlüsselt vor → in PHP sortieren
    $rows = array_map('pb_user_row', db()->query('SELECT id, username, name_enc, perms, created_at, last_login_at FROM sp_users')->fetchAll());
    usort($rows, fn($a, $b) => strnatcasecmp($a['username'], $b['username']));
    return $rows;
}

/** Benutzer-Zeile entschlüsseln (Schema 13): username ist der Such-Hash, lesbar in name_enc; perms und IP verschlüsselt.
 *  Nicht lesbare Rechte (falscher Schlüssel) ergeben KEINE Rechte – niemals Administrator. */
function pb_user_row(?array $u): ?array
{
    if (!$u) {
        return null;
    }
    $u['username'] = user_display_name($u);
    unset($u['name_enc']);
    if (isset($u['perms']) && $u['perms'] !== '') {
        $p = dec((string) $u['perms']);
        $u['perms'] = $p === null || $p === '' ? '{}' : $p;
    }
    if (isset($u['last_login_ip'])) {
        $u['last_login_ip'] = ed($u['last_login_ip']);
    }
    return $u;
}

/** Neuen Benutzer anlegen; gibt die ID zurück. $perms: JSON der Rechte, null = Administrator */
function pb_user_create(string $username, string $pw, ?string $perms = null): int
{
    db()->prepare('INSERT INTO sp_users (username, name_enc, password_hash, perms, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())')
        ->execute([bidx($username), enc($username), password_hash($pw, PASSWORD_DEFAULT), ee($perms)]);
    return (int) db()->lastInsertId();
}

/* ---------------------------------------------------------------------
   Rechte – was ein Zugang darf (Spalte sp_users.perms, Migration v7)
   NULL = Administrator: alles, auch Benutzer verwalten, Backups und Inhaltsarten anlegen.
   Sonst JSON: pages (Pagebuilder: Seiten, Navigation, Vorlagen), settings (Einstellungen:
   Allgemein, SEO, Design, robots.txt, Sitemap), fileserver, content = Liste der Inhaltsarten (posts, press …).
   Das eigene Konto (Passwort, Sicherheitsschlüssel) darf jeder ändern.
   Feine Rechte: je Bereich Einzelrechte (dritter Eintrag). Gespeichert wird nur, was ABGESCHALTET ist
   ('deny' => ['fileserver.delete', …]) – ältere Zugänge und neue Einzelrechte gelten so automatisch als erlaubt.
   Ohne Einzelrechte bleibt der Bereich zum Ansehen (z. B. Rechnungen lesen, Dateien herunterladen).
   --------------------------------------------------------------------- */
const PB_PERM_AREAS = [
    'pages'      => ['Pagebuilder', 'Seiten bearbeiten', [
        'create'    => ['Neue Seiten', 'Seiten anlegen und duplizieren'],
        'publish'   => ['Veröffentlichen', 'Seiten online stellen oder offline nehmen – sonst bleibt der Status, neue Seiten sind Entwurf'],
        'delete'    => ['Löschen', 'Seiten und Bilder aus der Bildbibliothek löschen'],
        'nav'       => ['Navigation', 'Hauptmenü der Website bearbeiten'],
        'templates' => ['Vorlagen', 'Seiten-Vorlagen speichern und löschen'],
    ]],
    'settings'   => ['Einstellungen', 'Einstellungen der Website – welche Bereiche, siehe unten', [
        'general' => ['Allgemein', 'Name, Slogan, Adresse der Website, Instagram'],
        'contact' => ['Kontakt', 'Empfänger des Kontaktformulars, Bestätigung an den Absender, Hinweise bei Kundenaktionen'],
        'seo'     => ['SEO', 'Titel, Beschreibung, Vorschaubild, Sichtbarkeit für Suchmaschinen'],
        'design'  => ['Design', 'Akzentfarbe, Hintergrund-Animation, Ladeanimation'],
        'robots'  => ['robots.txt', 'Regeln für Suchmaschinen-Crawler'],
        'sitemap' => ['Sitemap', 'Seiten in der sitemap.xml'],
        'media'   => ['Bilder & Speicher', 'Bilderschutz, Kameradaten, ungenutzte Bilder finden und löschen'],
    ]],
    'messages'   => ['Anfragen', 'Nachrichten aus dem Kontaktformular lesen', [
        'manage' => ['Bearbeiten', 'Als gelesen oder erledigt markieren'],
        'delete' => ['Löschen', 'Anfragen löschen'],
    ]],
];
/** Einzelrechte für Inhalte (gelten für alle freigegebenen Inhaltsarten) */
const PB_PERM_CONTENT = [
    'create'  => ['Neue Einträge', 'Einträge anlegen'],
    'delete'  => ['Löschen', 'Einträge löschen'],
];

/** alle gültigen Einzelrechte als 'bereich.recht' */
function pb_perm_keys(): array
{
    $keys = [];
    foreach (PB_PERM_AREAS as $k => $a) {
        foreach (array_keys($a[2] ?? []) as $s) {
            $keys[] = $k . '.' . $s;
        }
    }
    foreach (array_keys(PB_PERM_CONTENT) as $s) {
        $keys[] = 'content.' . $s;
    }
    return $keys;
}

/** Rechte aus der Datenbank-Spalte lesen (immer vollständige Struktur) */
function pb_perms_of(?string $json): array
{
    if ($json === null || $json === '') {
        // alle Bereiche aus PB_PERM_AREAS (neue Bereiche gelten so automatisch auch für Administratoren)
        return ['admin' => true] + array_fill_keys(array_keys(PB_PERM_AREAS), true) + ['content' => array_keys(COLLECTIONS), 'deny' => []];
    }
    $p = json_decode($json, true);
    $p = is_array($p) ? $p : [];
    $out = ['admin' => false];
    foreach (array_keys(PB_PERM_AREAS) as $k) {
        $out[$k] = !empty($p[$k]);
    }
    $out['content'] = array_values(array_intersect(is_array($p['content'] ?? null) ? $p['content'] : [], array_keys(COLLECTIONS)));
    $out['deny'] = array_values(array_intersect(is_array($p['deny'] ?? null) ? $p['deny'] : [], pb_perm_keys()));
    return $out;
}

/** Eingabe aus dem Formular prüfen → JSON für die Datenbank (null = Administrator) */
function pb_perms_clean($in): ?string
{
    if (!is_array($in) || !empty($in['admin'])) {
        return null;
    }
    $out = [];
    foreach (array_keys(PB_PERM_AREAS) as $k) {
        $out[$k] = !empty($in[$k]);
    }
    $out['content'] = array_values(array_intersect(array_map('strval', is_array($in['content'] ?? null) ? $in['content'] : []), array_keys(COLLECTIONS)));
    $out['deny'] = array_values(array_intersect(array_map('strval', is_array($in['deny'] ?? null) ? $in['deny'] : []), pb_perm_keys()));
    return json_encode($out);
}

/** Rechte des angemeldeten Benutzers */
function pb_perms(): array
{
    $me = pb_me();
    return $me ? pb_perms_of($me['perms'] ?? null) : pb_perms_of('{}');
}


/** Link-Ziele „Kontakt mit Kategorie“ für Button-Felder: [['slug' => Seite mit Kontaktformular, 'cat' => Kategorie], …] */
function pb_contact_targets(): array
{
    if (!db_ok()) return [];
    $out = [];
    try {
        foreach (db()->query('SELECT content FROM sp_pages WHERE deleted_at IS NULL') as $row) {
            $p = decj((string) $row['content']);
            if (!is_array($p) || !isset($p['slug'])) continue;
            $walk = function ($v) use (&$walk, &$out, $p) {
                if (!is_array($v)) return;
                if (($v['type'] ?? null) === 'contact' && is_array($v['data'] ?? null)) {
                    foreach (contact_categories($v['data']) as $c) $out[$p['slug'] . '|' . $c['name']] = ['slug' => (string) $p['slug'], 'cat' => (string) $c['name']];
                    return;
                }
                foreach ($v as $c) if (is_array($c)) $walk($c);
            };
            $walk($p['blocks'] ?? []);
        }
    } catch (Throwable $e) { /* ohne Datenbank keine Vorschläge */ }
    return array_values($out);
}

/** Blogbeiträge für die Auswahl im Baustein „Blogbeitrag“ (auch Entwürfe – markiert) */
function pb_post_choices(): array
{
    if (!db_ok() || !function_exists('entries')) return [];
    $out = [];
    try {
        foreach (entries('posts', false) as $e) {
            $d = $e['data'];
            if (($d['slug'] ?? '') === '') continue;
            $imgs = array_values(array_filter(array_column($d['images'] ?? [], 'image')));
            $out[] = ['slug' => (string) $d['slug'], 'title' => (string) ($d['title'] ?? $d['slug']), 'date' => (string) ($d['published'] ?? ''),
                'cover' => (string) (($d['cover'] ?? '') ?: ($imgs[0] ?? '')), 'draft' => !$e['visible'] || (($d['published'] ?? '') !== '' && $d['published'] > date('Y-m-d'))];
        }
    } catch (Throwable $e) { /* egal */ }
    return $out;
}

/** Darf der angemeldete Benutzer …? $what: admin | pages | settings | fileserver | … | content (mit $collection)
 *  | editor (irgendetwas bearbeiten) | Einzelrecht 'bereich.recht' (z. B. fileserver.delete, content.delete mit $collection) */
function pb_can(string $what, string $collection = ''): bool
{
    $p = pb_perms();
    if ($p['admin']) {
        return true;
    }
    if (str_contains($what, '.')) {
        if (in_array($what, $p['deny'], true)) {
            return false;
        }
        $area = strstr($what, '.', true);
        return $area === 'content' ? $collection !== '' && in_array($collection, $p['content'], true) : !empty($p[$area]);
    }
    return match ($what) {
        'content' => $collection !== '' && in_array($collection, $p['content'], true),
        'editor'  => $p['pages'] || $p['settings'] || $p['content'] !== [],
        'admin'   => false,
        default   => !empty($p[$what]),
    };
}

/** Anzahl der Administratoren (es muss immer mindestens einer bleiben) */
function pb_admin_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM sp_users WHERE perms IS NULL OR perms = ''")->fetchColumn();
}

/** Für Seiten außerhalb der API (Pagebuilder, Fileserver …): ohne Recht freundliche Meldung statt Inhalt */
function pb_deny_page(string $area): void
{
    http_response_code(403);
    panel_head('Kein Zugriff');
    echo '<body class="sp pb-app"><main class="pb-shell" style="display:grid;place-items:center;min-height:100vh;padding:20px">'
        . '<section class="panel" style="max-width:460px;padding:28px 30px;display:flex;flex-direction:column;gap:12px">'
        . '<span class="kicker">Kein Zugriff</span><h1 class="h2" style="margin:0">' . e($area) . '</h1>'
        . '<p style="margin:0;color:var(--sp-ink-3)">Für diesen Bereich hat dein Zugang keine Berechtigung. Ein Administrator kann sie unter Verwaltung → Benutzer & Rechte freischalten.</p>'
        . '<a class="btn btn-primary" style="align-self:flex-start" href="' . e(url('verwaltung/')) . '">Zur Verwaltung</a></section></main></body></html>';
    exit;
}

function pb_user_set_password(int $id, string $pw): void
{
    db()->prepare('UPDATE sp_users SET password_hash = ?, updated_at = NOW() WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
}

function pb_user_rename(int $id, string $username): void
{
    db()->prepare('UPDATE sp_users SET username = ?, name_enc = ?, updated_at = NOW() WHERE id = ?')->execute([bidx($username), enc($username), $id]);
}

/** Suche über den Such-Hash; ältere, noch unverschlüsselte Zeilen werden ebenfalls gefunden */
function pb_username_taken(string $username, int $except = 0): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM sp_users WHERE username IN (?, ?) AND id <> ?');
    $st->execute([bidx($username), pb_clean_username($username), $except]);
    return (int) $st->fetchColumn() > 0;
}

/** Passwort eines Benutzers prüfen. Gibt den Benutzer zurück oder null. */
function pb_verify(string $username, string $pw): ?array
{
    $st = db()->prepare('SELECT id, username, name_enc, password_hash FROM sp_users WHERE username IN (?, ?) LIMIT 1');
    $st->execute([bidx($username), pb_clean_username($username)]);
    $u = pb_user_row($st->fetch() ?: null);
    // auch bei unbekanntem Namen gleich lange rechnen (verrät nicht, welche Namen es gibt)
    $ok = $u ? password_verify($pw, $u['password_hash']) : (password_hash($pw, PASSWORD_DEFAULT) && false);
    if (!$u || !$ok) {
        return null;
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        pb_user_set_password((int) $u['id'], $pw);
    }
    unset($u['password_hash']);
    return $u;
}

function pb_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Anmeldeversuch protokollieren (alte Einträge nach 30 Tagen löschen) */
function pb_log_login(?int $userId, string $username, bool $success): void
{
    $pdo = db();
    // Name und IP als Such-Hash (für die Bremse) und verschlüsselt (für das Protokoll in der Verwaltung)
    $name = mb_substr(pb_clean_username($username), 0, 60);
    $pdo->prepare('INSERT INTO sp_logins (user_id, username, username_enc, ip, ip_enc, success, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$userId, bidx($name), enc($name), bidx(pb_client_ip()), enc(pb_client_ip()), (int) $success, enc(mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200))]);
    $pdo->exec('DELETE FROM sp_logins WHERE created_at < NOW() - INTERVAL 30 DAY');
    // Live-Zugriffe: Name nur bei Erfolg (bei Fehlversuchen steht dort manchmal versehentlich das Passwort)
    require_once ROOT . '/inc/live.php';
    live_log('auth', $success ? 200 : 401, $success ? 'Verwaltung: angemeldet (' . $name . ')' : 'Verwaltung: Anmeldung fehlgeschlagen');
}

/** Bremse: max. 5 Fehlversuche je IP bzw. 10 je Benutzername in 10 Minuten */
function pb_login_blocked(string $username = ''): bool
{
    $st = db()->prepare('SELECT
        SUM(ip = ?) AS by_ip, SUM(username = ?) AS by_user
        FROM sp_logins WHERE success = 0 AND created_at > NOW() - INTERVAL 10 MINUTE');
    $st->execute([bidx(pb_client_ip()), bidx(pb_clean_username($username))]);
    $r = $st->fetch();
    return (int) $r['by_ip'] >= 5 || ($username !== '' && (int) $r['by_user'] >= 10);
}

function pb_login(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['pb_auth'] = (int) $user['id'];
    $_SESSION['pb_seen'] = time();
    db()->prepare('UPDATE sp_users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?')->execute([enc(pb_client_ip()), (int) $user['id']]);
    sess_start((int) $user['id']);   // eigene Sitzung (Konto → Sitzungen)
    $u = pb_user((int) $user['id']);
    audit('konto', 'login', (string) ($u['username'] ?? ''), [], $u);
}

/** $revoked: die Sitzung wurde von woanders beendet (dann kein Protokolleintrag „Abgemeldet“) */
function pb_logout(bool $revoked = false): void
{
    if (!$revoked && !empty($_SESSION['pb_auth']) && function_exists('audit')) {
        audit('konto', 'logout');
    }
    sess_end();
    unset($_SESSION['pb_auth'], $_SESSION['pb_seen']);
    session_regenerate_id(true);
}

/** Angemeldeter Benutzer (gelöschte Benutzer verlieren sofort den Zugang) */
function pb_me(): ?array
{
    static $me = false;
    if ($me === false) {
        $me = !empty($_SESSION['pb_auth']) && is_int($_SESSION['pb_auth']) ? pb_user($_SESSION['pb_auth']) : null;
    }
    return $me;
}

function pb_authed(): bool
{
    if (empty($_SESSION['pb_auth'])) {
        return false;
    }
    if (time() - (int) ($_SESSION['pb_seen'] ?? 0) > PB_SESSION_TTL || !db_ok() || !pb_me()) {
        pb_logout(true);
        return false;
    }
    if (!sess_check((int) $_SESSION['pb_auth'])) {   // im Konto (bzw. von einem Administrator) beendet
        pb_logout(true);
        return false;
    }
    $_SESSION['pb_seen'] = time();
    return true;
}

function pb_csrf_ok($token): bool   // ohne Typangabe: eine Liste (manipulierte Anfrage) ergibt „falsch“ statt TypeError/500
{
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function pb_json($data, int $code = 200): void
{
    if (function_exists('audit_flush')) {
        audit_flush($data, $code);   // vorgemerkte Änderung ins Protokoll (nur bei Erfolg)
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------------------------------------------------------------------
   Grundgerüst der Oberfläche (Verwaltung und Pagebuilder teilen sich
   Stylesheet und Skript in /verwaltung/assets/)
   --------------------------------------------------------------------- */
function panel_head(string $title, string $extraHead = ''): void   // $extraHead: z. B. zusätzliches Stylesheet (Fileserver)
{
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> | <?= e((string) (cfg('siteName') ?: 'SimplePage')) ?></title>
    <?= favicon_tag() ?>
    <link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>">
    <link rel="stylesheet" href="<?= asset('verwaltung/assets/panel.css') ?>">
    <style><?= accent_css() ?></style>
    <script>
    (function(){var d=document.documentElement,t=null;d.classList.add('js');try{t=localStorage.getItem('theme')}catch(e){}
    if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))d.classList.add('dark');
    /* Eigene Akzentfarbe nur für die Verwaltung (Konto → Darstellung der Verwaltung, nur dieser Browser): vor dem ersten Zeichnen setzen */
    window.SPAdminAccent=function(hex){var s=d.style,k=['--sp-accent-rgb','--sp-on-accent','--sp-accent-ink','--sp-accent-ink-dark'];
    if(!/^#[0-9a-f]{6}$/i.test(hex||'')){k.forEach(function(p){s.removeProperty(p)});d.classList.remove('pb-own-accent');return;}
    var c=[1,3,5].map(function(i){return parseInt(hex.substr(i,2),16)}),L=(c[0]*299+c[1]*587+c[2]*114)/1000,
    mix=function(t,f){return 'rgb('+c.map(function(v){return Math.round(v+(t-v)*f)}).join(' ')+')'};
    s.setProperty('--sp-accent-rgb',c.join(' '));s.setProperty('--sp-on-accent',L>150?'#131417':'#ffffff');
    s.setProperty('--sp-accent-ink',d.classList.contains('dark')?mix(255,.25):mix(0,L>150?.45:.15));s.setProperty('--sp-accent-ink-dark',mix(255,.25));d.classList.add('pb-own-accent');};
    try{SPAdminAccent(localStorage.getItem('pb-admin-accent')||'')}catch(e){}})();
    </script>
    <?= $extraHead ?>
</head>
    <?php
}

/** $mode: 'verwaltung' (Übersicht, Inhalte, Einstellungen) oder 'pagebuilder' (Seiten bauen) */
function panel_shell(string $mode): void
{
    $csrf = csrf_token();
    panel_head($mode === 'pagebuilder' ? 'Pagebuilder' : 'Verwaltung');
    ?>
<body class="sp pb-app" data-site-label="<?= e(mb_strtoupper(site_name())) ?>" data-site-initials="<?= e(site_initials()) ?>">
    <div id="app" class="pb-shell" aria-live="polite">
        <div class="pb-loading"><?= $mode === 'pagebuilder' ? 'Pagebuilder' : 'Verwaltung' ?> wird geladen …</div>
    </div>
    <form id="logoutForm" method="post" action="<?= e(url('verwaltung/')) ?>" hidden><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="logout" value="1"></form>
    <script>
    window.PB = <?= json_encode([
        'mode'        => $mode,
        'csrf'        => $csrf,
        'api'         => url('verwaltung/api.php'),
        'preview'     => url('pagebuilder/preview.php'),
        'bgPreview'   => url('verwaltung/bgpreview.php'),
        'verwaltung'  => url('verwaltung/'),
        'pagebuilder' => url('pagebuilder/'),
        'webauthn'    => url('verwaltung/webauthn.php'),
        'glbJs'       => asset('verwaltung/assets/glb2points.js'),   // Umwandlung .glb → Punktwolke im Browser (3D-Modelle)
        'site'        => main_url(''),   // über admin./drive.<domain> geöffnet: „Website ansehen“ & Co. zeigen auf die Hauptdomain
        'logo'        => asset(brand_logo()),
        'blocks'      => BLOCKS,
        'design'      => block_design(),
        'collections' => COLLECTIONS,
        'removedCollections' => array_map(fn($k) => ['key' => $k, 'label' => COLLECTIONS_ALL[$k]['label'], 'icon' => COLLECTIONS_ALL[$k]['icon']], removed_collections()),
        'customIcons' => CUSTOM_ICONS,
        'settingsSchema' => settings_schema(),
        'siteUrl'     => site_url(),
        'siteName'    => site_name(),
        'siteFx'      => ['read' => (bool) cfg('readBoost'), 'head' => (string) (cfg('headFx') ?: 'words'), 'tilt' => (bool) cfg('imgTilt'), 'motion' => (bool) cfg('motion'),
                          'theme' => (string) cfg('theme'), 'accent' => (string) cfg('accent'), 'pattern' => (string) cfg('bgPattern'),
                          // Muster-Einstellungen aus dem Design – „Standard“ bei eigenen Muster-Einstellungen einer Seite (pb_pat_opts_clean)
                          'patOpts' => (object) array_filter(settings(), fn($k) => (bool) preg_match(PB_PAT_OPT_RE, (string) $k), ARRAY_FILTER_USE_KEY)],   // Effekte für Inhalte aus Design – „Standard“ bei Seiten
        // Musik eingestellt und an? Baustein „Musik (Waveform)“ wird nur dann zum Hinzufügen angeboten
        'bgm'         => (bool) cfg('bgmOn') && bgm_file_ok((string) cfg('bgmFile')),
        'siteDetail'  => (string) cfg('bgDetail'),   // Detailgrad aus Design – „Standard“ bei Seiten zeigt ihn an
        'icons'       => ICONS,
        'maxUpload'   => PB_MAX_UPLOAD,
        'contactTargets' => pb_can('pages') ? pb_contact_targets() : [],   // Button-Ziel „Kontakt mit Kategorie“
        'posts'       => pb_can('pages') ? pb_post_choices() : [],       // Auswahl im Baustein „Blogbeitrag“
        'user'        => pb_me()['username'] ?? '',
        'perms'       => pb_perms(),                                  // Oberfläche blendet Bereiche ohne Recht aus (Prüfung passiert auf dem Server)
        'permAreas'   => array_map(fn($a) => ['label' => $a[0], 'desc' => $a[1], 'sub' => array_map(fn($s) => ['label' => $s[0], 'desc' => $s[1]], $a[2] ?? [])], PB_PERM_AREAS),
        'permContent' => array_map(fn($s) => ['label' => $s[0], 'desc' => $s[1]], PB_PERM_CONTENT),
        'minPassword' => PB_MIN_PASSWORD,
        'bg'          => ['models' => bg_models(true), 'groups' => bg_groups(true), 'objects' => array_keys(model_names('object')), 'globalModel' => (string) cfg('bgModel'), 'globalColor' => bg_color(), 'colorPresets' => ACCENT_PRESETS,
                          'images' => bg_images(),   // gespeicherte eigene Bilder (Motiv-Dialog → Weitere)
                          'sizes' => BG_SIZES, 'globalSize' => isset(BG_SIZES[(string) cfg('bgSize')]) ? (string) cfg('bgSize') : 'normal', 'globalImgSize' => isset(BG_SIZES[(string) cfg('bgImgSize')]) ? (string) cfg('bgImgSize') : 'normal', 'animOff' => ANIM_OFF],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="<?= asset('verwaltung/assets/webauthn.js') ?>"></script>
    <script src="<?= asset('verwaltung/assets/panel.js') ?>"></script>
</body>
</html>
    <?php
}
