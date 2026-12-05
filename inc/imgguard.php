<?php
/* =====================================================================
   SimplePage – Bildschutz für hochgeladene Bilder (uploads/)
   Einstellungen → Bilder & Speicher → „Bilder nur auf der Website ausliefern“ (protectDirect).

   Ablauf:
   - Jede Bildanfrage an uploads/ (außer uploads/_og/ – Teilen-Vorschauen) geht über img.php (Regel in uploads/.htaccess).
   - Beim Aufbau einer Seite bekommt der Besucher einen Besucherausweis (Cookie „spp“, signiert, 12 Std.) und jede
     Bildadresse einen Schlüssel (?k=…), der an diesen Ausweis gebunden ist und nach höchstens 4 Std. abläuft (url() in inc/config.php).
   - img.php liefert ein Bild nur aus, wenn
       · der Browser es als Bild auf der Seite lädt (Sec-Fetch-Dest: image, nicht von fremden Seiten), UND
       · ein gültiger Besucherausweis mitkommt, UND
       · der Schlüssel passt (ohne Schlüssel – z. B. aus Skripten – nur mit Sec-Fetch-Dest: image).
     Ausnahmen: angemeldete Bearbeiter, Suchmaschinen (Kennung + DNS-Prüfung, siehe IMG_BOTS – bekommen auch feste
     Bildadressen ohne Schlüssel), Bilder aus den Einstellungen (Logo, Standard-Vorschaubild …) und abgeschalteter Schutz.
   - Abgewiesene Abrufe landen gekürzt in storage/img-guard.log (Grund, Kennung, gekürzte IP) – Anzeige in der Verwaltung.
   - Download-Seiten wie Extract.pics sammeln die Adressen und laden sie getrennt herunter: ohne Ausweis bzw. als
     „Dokument“ / Skript-Abruf → 403. Vollständiger Schutz ist nicht möglich (was angezeigt wird, kann abfotografiert werden).
   Schalter + öffentliche Bilder stehen in storage/img-guard.json (ohne Datenbank lesbar – img.php soll schnell bleiben);
   neu geschrieben beim Speichern der Einstellungen bzw. beim nächsten Seitenaufbau, wenn die Datei fehlt.
   ===================================================================== */
declare(strict_types=1);

const IMG_GUARD_FILE = ROOT . '/storage/img-guard.json';
const IMG_PASS_COOKIE = 'spp';
const IMG_PASS_TTL = 12 * 3600;     // Besucherausweis gilt 12 Std. (wird bei jedem Seitenaufbau nach 30 Min. erneuert)
const IMG_KEY_SLOT = 3600;          // Schlüssel wechselt stündlich …
const IMG_KEY_SLOTS = 4;            // … und gilt höchstens 4 Std. (offene Seite lädt später noch Bilder nach)
// Suchmaschinen (Bildersuche): Kennung → Rechnernamen, auf die ihre Adresse per Rückwärts-DNS zeigen muss (mit Gegenprobe).
// Nur die Kennung zu prüfen reicht nicht – die kann jedes Skript mitschicken. Link-Vorschauen (Facebook, WhatsApp, Discord …)
// brauchen keine Ausnahme: ihr Vorschaubild (og:image) ist eine öffentliche Kopie in uploads/_og/ (og_copy() in inc/ogimage.php).
const IMG_BOTS = [
    '~Googlebot|Google-InspectionTool|Storebot-Google|GoogleOther|AdsBot-Google|Mediapartners-Google~i' => ['.googlebot.com', '.google.com'],
    '~bingbot|BingPreview|msnbot|adidxbot~i'          => ['.search.msn.com'],
    '~Applebot~i'                                     => ['.applebot.apple.com'],
    '~YandexBot|YandexImages|YandexMobileBot~i'       => ['.yandex.ru', '.yandex.net', '.yandex.com'],
    '~Baiduspider~i'                                  => ['.baidu.com', '.baidu.jp'],
    '~Pinterestbot|Pinterest/~i'                      => ['.pinterest.com'],
];
const IMG_BOT_CACHE = ROOT . '/storage/img-bots.json';   // Ergebnis der DNS-Prüfung je Adresse (bestätigt 7 Tage, abgelehnt 1 Tag)
const IMG_LOG = ROOT . '/storage/img-guard.log';          // abgewiesene Bildabrufe (Einstellungen → Bilder & Speicher)
const IMG_LOG_MAX = 512 * 1024;                           // größer → nur die neuesten 1000 Einträge behalten

/** Geheimer Schlüssel für Ausweis und Bildschlüssel (aus dem Verschlüsselungsschlüssel abgeleitet) – null: Schutz aus */
function img_guard_secret(): ?string
{
    static $s = false;
    if ($s === false) {
        if (!function_exists('enc_key')) {
            require_once ROOT . '/inc/db.php';   // env() + inc/crypto.php (verbindet sich erst bei db())
        }
        $k = enc_key();
        $s = $k ? hash_hmac('sha256', 'sp-img-guard-v1', $k, true) : null;
    }
    return $s;
}

/** Schalter und öffentliche Bilder: ['on' => bool, 'pub' => ['uploads/…' …]] – fehlt die Datei: Schutz an, keine Ausnahmen */
function img_guard_cfg(): array
{
    static $c = null;
    if ($c === null) {
        $j = is_file(IMG_GUARD_FILE) ? json_decode((string) @file_get_contents(IMG_GUARD_FILE), true) : null;
        $c = is_array($j) ? ['on' => !empty($j['on']), 'pub' => array_values(array_filter((array) ($j['pub'] ?? []), 'is_string')), 'file' => true]
                          : ['on' => true, 'pub' => [], 'file' => false];
    }
    return $c;
}

/** storage/img-guard.json aus den Einstellungen schreiben (nach dem Speichern / wenn sie fehlt) */
function img_guard_write(?array $site = null): void
{
    if (!function_exists('settings')) {
        return;
    }
    $site ??= settings();
    // Bilder aus den Einstellungen bleiben öffentlich (Logo, Standard-Vorschaubild, Favicon … – E-Mail-Programme, Vorschau-Dienste)
    preg_match_all('~uploads/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif)~i', (string) json_encode($site, JSON_UNESCAPED_SLASHES), $m);
    $data = ['on' => (bool) ($site['protectDirect'] ?? true), 'pub' => array_values(array_unique($m[0]))];
    $json = json_encode($data, JSON_UNESCAPED_SLASHES);
    if (!is_file(IMG_GUARD_FILE) || @file_get_contents(IMG_GUARD_FILE) !== $json) {
        @file_put_contents(IMG_GUARD_FILE, $json, LOCK_EX);
    }
}

function img_b64(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/** Ausweis aus dem Cookie prüfen → Zufallsteil (bindet die Bildschlüssel) oder null */
function img_pass_read(): ?string
{
    $v = (string) ($_COOKIE[IMG_PASS_COOKIE] ?? '');
    if (!preg_match('/^(\d{9,11})\.([A-Za-z0-9_-]{16})\.([A-Za-z0-9_-]{22})$/', $v, $m) || !($sec = img_guard_secret())) {
        return null;
    }
    $age = time() - (int) $m[1];
    if ($age < -300 || $age > IMG_PASS_TTL) {
        return null;
    }
    return hash_equals(img_b64(substr(hash_hmac('sha256', 'p|' . $m[1] . '|' . $m[2], $sec, true), 0, 16)), $m[3]) ? $m[2] : null;
}

/** Beim Seitenaufbau (page_start): Ausweis ausstellen/erneuern und Schlüssel für Bildadressen einschalten */
function img_pass_issue(): void
{
    if (array_key_exists('SP_IMG_RND', $GLOBALS)) {
        return;   // schon erledigt (index.php und page_start rufen es auf)
    }
    $GLOBALS['SP_IMG_RND'] = null;
    if (!is_file(IMG_GUARD_FILE)) {
        img_guard_write();
    }
    if (!img_guard_cfg()['on'] || !($sec = img_guard_secret())) {
        return;
    }
    if (img_bot()) {
        return;   // geprüfte Suchmaschine: feste Bildadressen ohne Schlüssel (sonst wäre jedes Bild bei jedem Besuch eine neue Adresse)
    }
    $rnd = img_pass_read();
    $v = (string) ($_COOKIE[IMG_PASS_COOKIE] ?? '');
    $fresh = $rnd !== null && time() - (int) strtok($v, '.') < 1800;
    if (!$fresh) {
        $rnd ??= img_b64(random_bytes(12));   // Zufallsteil bleibt beim Erneuern gleich → schon geladene Schlüssel gelten weiter
        $t = (string) time();
        $v = $t . '.' . $rnd . '.' . img_b64(substr(hash_hmac('sha256', 'p|' . $t . '|' . $rnd, $sec, true), 0, 16));
        if (!headers_sent()) {
            setcookie(IMG_PASS_COOKIE, $v, ['expires' => time() + IMG_PASS_TTL, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => req_https()]);
        }
        $_COOKIE[IMG_PASS_COOKIE] = $v;
    }
    $GLOBALS['SP_IMG_RND'] = $rnd;
}

/** Signatur eines Bildschlüssels (Pfad relativ zum Website-Ordner, z. B. uploads/_sizes/x.jpg.1280.webp) */
function img_key_sig(string $path, string $rnd, int $slot): string
{
    return img_b64(substr(hash_hmac('sha256', 'k|' . $path . '|' . $rnd . '|' . $slot, (string) img_guard_secret(), true), 0, 12));
}

/** Schlüssel für eine Bildadresse ('' = keiner nötig) – wird von url() angehängt */
function img_key(string $path): string
{
    $rnd = $GLOBALS['SP_IMG_RND'] ?? null;
    if (!$rnd || !preg_match('~^uploads/(?!_og/)[A-Za-z0-9._/-]+\.(?:jpe?g|png|webp|gif)$~i', $path)) {
        return '';
    }
    $slot = intdiv(time(), IMG_KEY_SLOT);
    return base_convert((string) $slot, 10, 36) . '.' . img_key_sig($path, $rnd, $slot);
}

/** Darf diese Anfrage das Bild bekommen? $path relativ zum Website-Ordner. Gibt '' (ja) oder den Grund zurück. */
function img_guard_check(string $path): string
{
    $cfg = img_guard_cfg();
    // öffentliche Bilder samt ihren Größen (uploads/_sizes/<datei>.<breite>.<endung>)
    $orig = preg_match('~^uploads/_sizes/(.+)\.\d+\.[a-z]+$~i', $path, $sm) ? 'uploads/' . $sm[1] : $path;
    if (!$cfg['on'] || !img_guard_secret() || in_array($path, $cfg['pub'], true) || in_array($orig, $cfg['pub'], true)) {
        return '';
    }
    $dest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
    $site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    // Suchmaschinen: Kennung + DNS-Prüfung der Adresse
    if (img_bot()) {
        return '';
    }
    $own = $site === '' || in_array($site, ['same-origin', 'same-site'], true);
    // Bild im Browser geladen, von der eigenen Seite, mit gültigem Ausweis (+ passender Schlüssel, falls vorhanden)
    if ($own && ($dest === 'image' || $dest === '')) {
        $rnd = img_pass_read();
        $k = (string) ($_GET['k'] ?? '');
        if ($rnd !== null) {
            if ($k === '') {
                if ($dest === 'image') return '';   // Adresse aus Skript/CSS ohne Schlüssel – nur als Bild
            } elseif (preg_match('/^([0-9a-z]{1,8})\.([A-Za-z0-9_-]{16})$/', $k, $m)) {
                $slot = (int) base_convert($m[1], 36, 10);
                $now = intdiv(time(), IMG_KEY_SLOT);
                if ($slot <= $now && $slot > $now - IMG_KEY_SLOTS && hash_equals(img_key_sig($path, $rnd, $slot), $m[2])) {
                    return '';
                }
                $why = 'Schlüssel abgelaufen oder ungültig';
            }
        }
    }
    // angemeldete Bearbeiter (Verwaltung, Mediathek, Herunterladen) – Sitzung nur hier lesen (sonst warten Bilder auf Sitzungs-Sperren)
    if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => req_https()]);
        @session_start(['read_and_close' => true]);
    }
    $id = $_SESSION['pb_auth'] ?? null;
    if (is_int($id) && $id > 0 && time() - (int) ($_SESSION['pb_seen'] ?? 0) <= 4 * 3600) {
        return '';
    }
    if (img_bot_hosts() !== null) return 'gibt sich als Suchmaschine aus, Adresse passt nicht';
    if (!$own) return 'fremde Seite';
    if ($dest !== '' && $dest !== 'image') return 'kein Bildabruf (' . $dest . ')';
    return $why ?? 'kein Besucherausweis';
}

/** Rechnernamen der Suchmaschine, als die sich die Anfrage ausgibt (Kennung), oder null */
function img_bot_hosts(): ?array
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    foreach ($ua === '' ? [] : IMG_BOTS as $re => $hosts) {
        if (preg_match($re, $ua)) {
            return $hosts;
        }
    }
    return null;
}

/** Echte Suchmaschine? Kennung passt UND die Adresse gehört per Rückwärts-DNS + Gegenprobe zu ihr */
function img_bot(): bool
{
    static $r = null;
    if ($r === null) {
        $hosts = img_bot_hosts();
        $r = $hosts !== null && img_bot_dns((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $hosts);
    }
    return $r;
}

/** Gehört $ip zu einem der Rechnernamen? (Rückwärts-DNS, dann muss der Name wieder auf $ip zeigen) – zwischengespeichert */
function img_bot_dns(string $ip, array $hosts): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    $key = $ip . '|' . $hosts[0];
    $cache = is_file(IMG_BOT_CACHE) ? json_decode((string) @file_get_contents(IMG_BOT_CACHE), true) : null;
    if (is_array($cache) && isset($cache[$key][1]) && $cache[$key][1] > time()) {
        return (bool) $cache[$key][0];
    }
    $ok = false;
    $name = @gethostbyaddr($ip);
    if (is_string($name) && $name !== $ip) {
        $name = strtolower(rtrim($name, '.'));
        foreach ($hosts as $h) {
            if (str_ends_with($name, $h)) {
                // Gegenprobe: den Rückwärts-Eintrag kann jeder Netzbetreiber frei setzen, den Vorwärts-Eintrag nur der Eigentümer des Namens
                $ips = str_contains($ip, ':') ? array_column(@dns_get_record($name, DNS_AAAA) ?: [], 'ipv6') : (@gethostbynamel($name) ?: []);
                $bin = inet_pton($ip);
                foreach ($ips as $x) {
                    if (@inet_pton((string) $x) === $bin) {
                        $ok = true;
                        break;
                    }
                }
                break;
            }
        }
    }
    // merken (Datei mit Sperre, damit gleichzeitige Abrufe sich nicht überschreiben); alte Einträge fliegen raus
    if ($fh = @fopen(IMG_BOT_CACHE, 'c+')) {
        if (flock($fh, LOCK_EX)) {
            $all = json_decode((string) stream_get_contents($fh), true);
            $all = array_filter(is_array($all) ? $all : [], fn($v) => is_array($v) && ($v[1] ?? 0) > time());
            $all[$key] = [$ok ? 1 : 0, time() + ($ok ? 7 : 1) * 86400];
            if (count($all) > 5000) {
                $all = array_slice($all, -5000, null, true);
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($all, JSON_UNESCAPED_SLASHES));
            flock($fh, LOCK_UN);
        }
        fclose($fh);
    }
    return $ok;
}

/** Abgewiesenen Abruf protokollieren (IP gekürzt: IPv4 auf /24, IPv6 auf /48) */
function img_guard_log(string $path, string $why): void
{
    $ip = '';
    if (($bin = @inet_pton((string) ($_SERVER['REMOTE_ADDR'] ?? ''))) !== false) {
        $ip = (string) inet_ntop(strlen($bin) === 4 ? substr($bin, 0, 3) . "\0" : substr($bin, 0, 6) . str_repeat("\0", 10));
    }
    $line = json_encode([
        't'    => time(),
        'why'  => $why,
        'img'  => $path,
        'ua'   => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240),
        'ip'   => $ip,
        'dest' => substr((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''), 0, 20),
        'site' => substr((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''), 0, 20),
        'ref'  => substr((string) (parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST) ?: ''), 0, 100),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    if (is_file(IMG_LOG) && filesize(IMG_LOG) > IMG_LOG_MAX) {
        $keep = array_slice(file(IMG_LOG) ?: [], -1000);
        @file_put_contents(IMG_LOG, implode('', $keep), LOCK_EX);
    }
    @file_put_contents(IMG_LOG, $line, FILE_APPEND | LOCK_EX);
}

/** Die neuesten $n abgewiesenen Abrufe (neueste zuerst) + Anzahl je Grund */
function img_guard_log_read(int $n = 300): array
{
    $rows = [];
    $why = [];
    foreach (array_reverse(is_file(IMG_LOG) ? (file(IMG_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : []) as $l) {
        $r = json_decode($l, true);
        if (!is_array($r)) {
            continue;
        }
        $w = (string) ($r['why'] ?? '');
        $why[$w] = ($why[$w] ?? 0) + 1;
        if (count($rows) < $n) {
            $rows[] = $r;
        }
    }
    arsort($why);
    return ['rows' => $rows, 'reasons' => $why, 'total' => array_sum($why)];
}
