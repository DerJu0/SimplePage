<?php
/* =====================================================================
   SimplePage – Grundeinstellungen
   ===================================================================== */
declare(strict_types=1);

// Eingaben absichern: Adress-Parameter und Cookies sind hier immer Einzelwerte. Eine Liste (?t[]=x – nur bei manipulierten
// Anfragen) würde an vielen Stellen „Array to string“ melden oder bei typisierten Funktionen abbrechen → leer.
foreach ($_GET as $__k => $__v) { if (is_array($__v)) $_GET[$__k] = ''; }
foreach ($_COOKIE as $__k => $__v) { if (is_array($__v)) $_COOKIE[$__k] = ''; }
unset($__k, $__v);

// Basis-Pfad (funktioniert in Unterordnern wie /SimplePage/ und im Root)
// (Verwaltung, Pagebuilder und Einrichtung liegen eine Ebene tiefer und setzen BASE vorher selbst)
if (!defined('BASE')) {
    define('BASE', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'));
}
// Echter Pfad ohne „/..“: dirname(ROOT) muss den Ordner ÜBER der Website liefern (.env bzw. sp-keys außerhalb des
// Webordners). Mit „…/inc/..“ gab dirname() nur „…/inc“ zurück – die .env landete in inc/ und wurde nie gefunden.
define('ROOT', dirname(__DIR__));

/** .env einlesen (KEY=VALUE, # Kommentare, Anführungszeichen erlaubt). Gesucht wird zuerst eine Ebene ÜBER dem
 *  Webordner (empfohlen für den Live-Server), dann im Projektordner. Umgebungsvariablen des Servers haben Vorrang. */
function env(string $key, ?string $default = null): ?string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        foreach (env_files() as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (preg_match('/^\s*(?:export\s+)?([A-Z0-9_]+)\s*=\s*(.*?)\s*$/i', $line, $m) && !str_starts_with(ltrim($line), '#')) {
                    $v = $m[2];
                    if (preg_match('/^(["\'])(.*)\1$/', $v, $q)) {
                        $v = $q[2];
                    } else {
                        $v = preg_replace('/\s+#.*$/', '', $v);   // Kommentar am Zeilenende
                    }
                    $vars[$m[1]] ??= $v;
                }
            }
            break;   // erste gefundene .env gewinnt
        }
    }
    $v = getenv($key);
    return $v !== false ? $v : ($vars[$key] ?? $default);
}

/** Vorhandene .env-Dateien (erste gewinnt) */
function env_files(): array
{
    return array_values(array_filter([ROOT . '/../.env', ROOT . '/.env'], 'is_readable'));
}

/** Ist SimplePage eingerichtet? (.env mit Datenbank-Namen vorhanden oder als Server-Variable gesetzt) */
function sp_installed(): bool
{
    return (string) env('DB_NAME', '') !== '';
}

/** Adresse dieser Installation aus der aktuellen Anfrage (Rückfall, solange in den Einstellungen keine Adresse steht) */
function sp_request_origin(): string
{
    $host = preg_replace('/[^a-z0-9.:\[\]-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    return (req_https() ? 'https://' : 'http://') . $host . (BASE === '' ? '' : implode('/', array_map('rawurlencode', explode('/', BASE))));
}

// Name und Adresse der Website: in Verwaltung → Einstellungen änderbar; das hier sind nur die Vorgaben.
define('SITE_NAME', (string) env('SITE_NAME', 'SimplePage'));
define('SITE_URL',  rtrim((string) env('SITE_URL', ''), '/') ?: sp_request_origin());   // für Canonical/OG-Tags, Sitemap, robots.txt
define('MAIL_FROM', (string) env('MAIL_FROM', '') ?: 'no-reply@' . (preg_replace('/^www\./', '', (string) parse_url(SITE_URL, PHP_URL_HOST)) ?: 'localhost'));   // Absender (muss zur Domain passen)
// Slogan, Empfänger des Kontaktformulars und Social-Media-Links stehen in Verwaltung → Einstellungen (cfg)

// Zeitzone: Countdown, Termine („läuft gerade“), geplante Seiten rechnen mit deutscher Zeit – auch auf Servern, deren
// php.ini nichts oder UTC einstellt (sonst liegen Termine 1–2 Stunden daneben). Eine bewusst gesetzte andere Zone bleibt.
if (in_array((string) ini_get('date.timezone'), ['', 'UTC'], true)) {
    date_default_timezone_set('Europe/Berlin');
}

// Sicherheit: PHP-Meldungen (mit Dateipfaden, SQL-Details …) nie an Besucher von außen ausgeben – nur ins Fehlerprotokoll.
// Lokal (localhost / Kommandozeile) bleiben sie zum Entwickeln sichtbar, je nach PHP-Einstellung.
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

/** Läuft die Anfrage über https? (auch hinter einem Proxy, der TLS beendet: X-Forwarded-Proto / X-Forwarded-SSL) */
function req_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}
/** Lokale Entwicklung (XAMPP): localhost, 127.0.0.1, ::1, *.localhost/*.test/*.local – dort kein https-Zwang */
function req_local_host(): bool
{
    $h = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    return $h === '' || in_array($h, ['localhost', '127.0.0.1', '[::1]'], true) || (bool) preg_match('/\.(localhost|test|local)$/', $h);
}
// HTTPS erzwingen – Absicherung, falls die Weiterleitung in der .htaccess fehlt (z. B. ohne mod_rewrite): GET/HEAD dauerhaft
// auf https umleiten, andere Anfragen (Formulare) ablehnen, damit nichts im Klartext verarbeitet wird. Auf https zusätzlich HSTS.
if (PHP_SAPI !== 'cli' && !req_local_host() && env('FORCE_HTTPS', '1') !== '0') {   // FORCE_HTTPS=0 in der .env schaltet das ab (nur ohne SSL-Zertifikat sinnvoll)
    if (!req_https()) {
        $to = 'https://' . preg_replace('/^www\./i', '', (string) $_SERVER['HTTP_HOST']) . ($_SERVER['REQUEST_URI'] ?? '/');
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) && preg_match('~^https://[a-z0-9.-]+(:\d+)?/~i', $to)) {
            header('Location: ' . $to, true, 301);
        } else {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Bitte die Seite über https:// aufrufen.';
        }
        exit;
    }
    header('Strict-Transport-Security: max-age=31536000');
}

if (session_status() === PHP_SESSION_NONE && !defined('SP_NO_SESSION')) {   // img.php: keine Sitzung (siehe dort)
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => req_https(),   // außerhalb von localhost immer https (siehe oben) → Cookie nur verschlüsselt
    ]);
    session_start();
}

/** Sitzung freigeben (ab hier nur noch lesen): PHP sperrt die Sitzungsdatei, solange eine Anfrage läuft – lange Anfragen
 *  (Downloads, Videos, ZIPs, Vorschauen) ließen sonst alle anderen Seiten desselben Browsers warten („lädt sich tot“).
 *  $_SESSION bleibt lesbar; spätere Änderungen werden nicht mehr gespeichert. */
function sess_release(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

/** Subdomains: admin.<domain> → Verwaltung, drive.<domain> → Fileserver, kunde<XY>.<domain> → Kundenbereich (Weiterleitung in der .htaccess).
 *  Gibt die Hauptdomain zurück, wenn gerade über eine Subdomain (außer www) aufgerufen wird – sonst ''. */
function tool_host_main(): string
{
    $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return preg_match('/^(?!www\.)[a-z0-9-]+\.([a-z0-9-]+\.[a-z]{2,})(:\d+)?$/', $h, $m) ? $m[1] . ($m[2] ?? '') : '';
}

/** Name der Kunden-Subdomain, über die gerade aufgerufen wird (kunde1001), sonst '' */
function customer_host_label(): string
{
    $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return preg_match('/^(?!(?:www|admin|drive)\.)([a-z0-9-]+)\.[a-z0-9-]+\.[a-z]{2,}(:\d+)?$/', $h, $m) ? $m[1] : '';
}

/** Link zur Website – auf einer Werkzeug-Subdomain mit Hauptdomain davor (dort liegt die Website), sonst wie url() */
function main_url(string $path = ''): string
{
    $main = tool_host_main();
    return $main === '' ? url($path) : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $main . url($path);
}

/** Interner Link, z. B. url('equipment') */
function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $base = BASE === '' ? '' : implode('/', array_map('rawurlencode', explode('/', BASE)));
    // Bildschutz (inc/imgguard.php): beim Seitenaufbau bekommen hochgeladene Bilder einen Schlüssel, der an den Besucher gebunden ist
    if (!empty($GLOBALS['SP_IMG_RND']) && str_starts_with($path, 'uploads/') && ($k = img_key($path)) !== '') {
        return $base . '/' . $path . '?k=' . $k;
    }
    return $base . '/' . $path;
}

/** Statische Datei mit Cache-Busting */
function asset(string $path): string
{
    $file = dirname(__DIR__) . '/' . $path;
    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Firmenlogo (Verwaltung → Einstellungen → Allgemein → Firmenlogo, erzeugt von brand_build() in inc/brand.php):
 *  eigene Fassung aus uploads/_og/brand/ (öffentlich, ohne Datenbank lesbar – auch für Fehlerseiten), sonst das Standard-Logo.
 *  $v: sm (Kopf, Fuß, Anmeldung, Fehlerseiten … – max. 192 px), lg (groß – max. 640 px),
 *      og (Plakette der Teilen-Vorschau, 400 × 400), tile (Logo für Google, 512 × 512 auf dunkler Fläche). Pfad relativ zum Website-Ordner. */
const BRAND_DIR = 'uploads/_og/brand';
const BRAND_DEFAULT = [
    'sm'   => ['images/logo-96.png'],
    'lg'   => ['images/logo-tile-512.png', 'images/logo-96.png'],
    'og'   => ['images/logo-tile-512.png', 'images/logo-96.png'],
    'tile' => ['images/logo-tile-512.png', 'images/logo-96.png'],
];
function brand_logo(string $v = 'sm'): string
{
    $v = isset(BRAND_DEFAULT[$v]) ? $v : 'sm';
    if (is_file(ROOT . '/' . BRAND_DIR . '/logo-' . $v . '.png')) {
        return BRAND_DIR . '/logo-' . $v . '.png';
    }
    foreach (BRAND_DEFAULT[$v] as $c) {
        if (is_file(ROOT . '/' . $c)) {
            return $c;
        }
    }
    return 'images/logo-96.png';
}

/** Bild-Adresse: volle URL (aus der Datenbank), hochgeladenes Bild (uploads/…) oder Dateiname in uploads/ */
function img(string $file): string
{
    if (preg_match('~^https?://~i', $file)) {
        return $file;
    }
    if (str_starts_with($file, 'uploads/')) {
        return url($file);
    }
    return url('uploads/' . ltrim($file, '/'));
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Datum 2026-08-01 → 01.08.2026 */
function de_date(string $iso): string
{
    $t = strtotime($iso);
    return $t ? date('d.m.Y', $t) : $iso;
}

/** Datum 2026-08-07 → 7. August 2026 */
function de_date_long(string $iso): string
{
    static $m = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $t = strtotime($iso);
    return $t ? date('j', $t) . '. ' . $m[(int) date('n', $t)] . ' ' . date('Y', $t) : $iso;
}
