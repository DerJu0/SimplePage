<?php
/* =====================================================================
   SimplePage – Live-Zugriffe (Verwaltung → System → Live-Zugriffe)
   Jeder Seitenaufruf, jede Fehlerseite (404/403/500 …), jedes abgewiesene Bild (Bildschutz) sowie Anmeldungen,
   Unterschriften und Downloads landen in sp_live. Die Verwaltung fragt alle 2 Sekunden nach neuen Einträgen.
   Datenschutz: IP gekürzt (IPv4 /24, IPv6 /48), Adressen ohne Abfrageteil (?t=…, ?k=… enthalten Schlüssel),
   Herkunft nur als Domain, Besucherkennung = Tages-Hash (wechselt täglich, nicht zurückrechenbar),
   Aufbewahrung 24 Stunden. Aufzeichnung abschaltbar (Datei storage/live-off – ohne Datenbank prüfbar).
   live_log() wirft nie: ein Fehler hier darf keine Seite kaputt machen.
   ===================================================================== */
declare(strict_types=1);

const LIVE_KEEP = 86400;                              // 24 Stunden
const LIVE_OFF_FILE = ROOT . '/storage/live-off';
const LIVE_KINDS = ['page' => 'Seite', 'error' => 'Fehler', 'img' => 'Bild gesperrt', 'auth' => 'Anmeldung', 'cust' => 'Kunden & Downloads'];
// Bots, Crawler, Skripte (nur zur Anzeige – „Bots ausblenden“)
const LIVE_BOT_RE = '~bot\b|bot/|crawl|spider|slurp|facebookexternalhit|meta-externalagent|preview|embedly|whatsapp|telegram|discord|curl|wget|python|go-http|java/|okhttp|axios|node-fetch|libwww|scrapy|httpclient|headless|phantom|lighthouse|pingdom|uptime|monitor|feed|fetcher~i';

// Typische Adressen automatischer Scanner (suchen fremde Software, Zugangsdaten, Sicherungen, Lücken) → Etikett „Scan · …“.
// Nur bei Fehlerstatus (≥ 400): eine echte Seite mit ähnlichem Namen bleibt ein normaler Aufruf.
const LIVE_SCANS = [
    'WordPress'          => '~^/(?:[^/]+/)?(?:wp-login\.php|wp-admin|wp-content|wp-includes|wp-json|wp-config|xmlrpc\.php|wordpress|wp/)~i',
    'Zugangsdaten'       => '~/(?:\.env|\.git|\.svn|\.hg|\.aws|\.ssh|\.htpasswd|\.npmrc|\.docker|\.vscode|\.idea|\.DS_Store|web\.config|config(?:uration)?\.(?:php|json|ya?ml|ini|js|bak)|settings\.(?:php|py|json)|secrets?\.|credentials|id_rsa|docker-compose|composer\.(?:json|lock)|package(?:-lock)?\.json|phpinfo|info\.php)~i',
    'Datenbank-Werkzeug' => '~/(?:phpmyadmin|pma|myadmin|adminer|mysql|sqladmin|dbadmin|db/|database)~i',
    'Sicherung'          => '~(?:/backups?(?:/|\.|$)|\.(?:bak|old|orig|save|swp|sql|tar|tgz|gz|zip|rar|7z)$)~i',
    'Lücke/Schadcode'    => '~(?:/cgi-bin|/vendor/phpunit|/_ignition|/telescope|/actuator|/solr|/owa/|/autodiscover|/ecp/|/remote/login|/geoserver|/boaform|/HNAP1|/server-status|/shell|/cmd|/eval|/upl\.php|/alfa|/wso|/c99|/r57|\.(?:asp|aspx|jsp|cgi|pl)$)~i',
    'andere Software'    => '~^/(?:administrator|joomla|drupal|magento|typo3|user/login|admin(?:istrator)?\.php|login\.php|owa|cpanel|plesk|webmail|jenkins|grafana|kibana)(?:/|$)~i',
    'PHP-Datei'          => '~\.php\d?$~i',   // fremde PHP-Datei (die eigenen gibt es – ein 404 darauf ist fast immer ein Scan)
];

/** Scanner-Adresse? → Etikett (z. B. „WordPress“) oder null */
function live_scan(string $path, int $status): ?string
{
    if ($status < 400) {
        return null;
    }
    foreach (LIVE_SCANS as $label => $re) {
        if (preg_match($re, $path)) {
            return $label;
        }
    }
    return null;
}

function live_on(): bool
{
    return !is_file(LIVE_OFF_FILE);
}

function live_set(bool $on): void
{
    $on ? @unlink(LIVE_OFF_FILE) : @file_put_contents(LIVE_OFF_FILE, date('c'));
}

/** IP gekürzt: IPv4 auf /24, IPv6 auf /48 */
function live_ip(): string
{
    $bin = @inet_pton((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($bin === false) {
        return '';
    }
    return (string) inet_ntop(strlen($bin) === 4 ? substr($bin, 0, 3) . "\0" : substr($bin, 0, 6) . str_repeat("\0", 10));
}

/**
 * Zugriff aufzeichnen.
 * $kind page | error | img | auth | cust · $status HTTP-Status (bzw. 200 ok / 401 fehlgeschlagen bei Anmeldungen)
 * $info Kurztext (z. B. „Weiterleitung → /blog“, „Verwaltung: angemeldet (Name)“) · $path Adresse (Standard: aufgerufene Adresse)
 */
function live_log(string $kind, int $status = 200, string $info = '', ?string $path = null): void
{
    static $hostMain = null;
    if (PHP_SAPI === 'cli' || !live_on() || !isset(LIVE_KINDS[$kind])) {
        return;
    }
    try {
        if (!function_exists('db')) {
            require_once ROOT . '/inc/db.php';
        }
        $pdo = db();
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $path = rawurldecode((string) (parse_url($path ?? (string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
        // Website liegt in einem Unterordner (lokal z. B. /SimplePage PHP Website) → Ordner abschneiden
        static $base = null;
        if ($base === null) {
            $root = str_replace('\\', '/', (string) realpath(ROOT));
            $doc = str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));
            $base = $doc !== '' && str_starts_with(strtolower($root), strtolower($doc)) ? rtrim(substr($root, strlen($doc)), '/') : '';
        }
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        if ($kind === 'error' && ($scan = live_scan($path, $status)) !== null) {
            $info = 'Scan · ' . $scan . ($info !== '' ? ' · ' . $info : '');
        }
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        $hostMain ??= strtolower((string) parse_url(defined('SITE_URL') ? SITE_URL : '', PHP_URL_HOST));
        // Herkunft: fremde Domain oder „intern“ (Klick auf der eigenen Website)
        $refHost = strtolower((string) (parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST) ?: ''));
        $ref = $refHost === '' ? '' : ($refHost === $host || $refHost === $hostMain || str_ends_with($refHost, '.' . $hostMain) ? 'intern' : $refHost);
        // Besucherkennung: wechselt täglich, aus voller IP + Browser + geheimem Schlüssel (nicht zurückrechenbar)
        $salt = function_exists('enc_key') ? (string) enc_key() : '';
        $vid = substr(hash('sha256', date('Y-m-d') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $ua . '|' . $salt), 0, 8);
        $ms = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (int) min(65535, round((microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000)) : null;
        $pdo->prepare('INSERT INTO sp_live (t, kind, status, method, host, path, ref, ua, ip, vid, bot, info, ms) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            time(), $kind, max(0, min(999, $status)), substr((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 7),
            mb_substr($host === $hostMain || $host === 'www.' . $hostMain || $host === 'localhost' || $host === '127.0.0.1' ? '' : $host, 0, 100),
            mb_substr($path, 0, 300), mb_substr($ref, 0, 120), mb_substr($ua, 0, 300), live_ip(), $vid,
            ($ua === '' || preg_match(LIVE_BOT_RE, $ua)) ? 1 : 0, mb_substr($info, 0, 200), $ms,
        ]);
        if (random_int(1, 40) === 1) {   // alte Einträge gelegentlich löschen (ops_maintenance räumt zusätzlich alle 6 Std. auf)
            $pdo->prepare('DELETE FROM sp_live WHERE t < ?')->execute([time() - LIVE_KEEP]);
        }
    } catch (Throwable $e) {
        error_log('SimplePage Live-Zugriffe: ' . $e->getMessage());
    }
}

/** Seitenaufruf über den Router (index.php, Shutdown): Status und ggf. Weiterleitungsziel aus der fertigen Antwort */
function live_log_request(string $info = ''): void
{
    if (!empty($GLOBALS['SP_LIVE_DONE']) || !empty($_SERVER['HTTP_X_SP_CAP']) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        return;   // Bot-Schutz-Rechenaufgabe (Hintergrundabfrage), keine echte Seite
    }
    $code = (int) http_response_code() ?: 200;
    if ($code >= 300 && $code < 400) {
        foreach (headers_list() as $hd) {
            if (stripos($hd, 'Location:') === 0) {
                $to = trim(substr($hd, 9));
                $info = trim('Weiterleitung → ' . mb_substr(rawurldecode((string) (parse_url($to, PHP_URL_PATH) ?: $to)), 0, 120) . ' ' . $info);
                break;
            }
        }
    }
    live_log($code >= 400 ? 'error' : 'page', $code, $info);
}

/** Einträge nach $after (id) – neueste zuerst; ohne $after die letzten $limit. Dazu Zähler für die Kopfzeile. */
function live_read(int $after = 0, int $limit = 200): array
{
    $pdo = db();
    $limit = max(1, min(500, $limit));
    $st = $pdo->prepare('SELECT id, t, kind, status, method, host, path, ref, ua, ip, vid, bot, info, ms FROM sp_live WHERE id > ? AND t >= ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$after, time() - LIVE_KEEP]);
    $rows = array_map(function (array $r): array {
        foreach (['id', 't', 'status', 'bot'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['ms'] = $r['ms'] === null ? null : (int) $r['ms'];
        return $r;
    }, $st->fetchAll());
    $now = time();
    $c = $pdo->prepare("SELECT COUNT(DISTINCT CASE WHEN t >= ? AND bot = 0 THEN vid END) AS active,
        SUM(kind = 'page' AND bot = 0 AND t >= ?) AS pages1h, COUNT(DISTINCT CASE WHEN bot = 0 AND kind = 'page' THEN vid END) AS visitors24,
        SUM(kind = 'page' AND bot = 0) AS pages24, SUM(bot = 1) AS bots24, SUM(kind = 'error' AND info NOT LIKE 'Scan · %') AS errors24,
        SUM(kind = 'error' AND info LIKE 'Scan · %') AS scans24, COUNT(DISTINCT CASE WHEN kind = 'error' AND info LIKE 'Scan · %' THEN ip END) AS scanIps24, SUM(kind = 'img') AS img24, SUM(kind = 'auth' AND status >= 400) AS authfail24
        FROM sp_live WHERE t >= ?");
    $c->execute([$now - 300, $now - 3600, $now - LIVE_KEEP]);
    $stats = array_map('intval', $c->fetch() ?: []);
    return ['rows' => $rows, 'stats' => $stats, 'on' => live_on(), 'kinds' => LIVE_KINDS, 'now' => $now];
}
