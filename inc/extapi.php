<?php
/* =====================================================================
   SimplePage – Fremde API abrufen (Baustein „API-Daten“, inc/blocks.php)
   Der Server holt das JSON (nicht der Browser des Besuchers): eine Anmelde-Kopfzeile bleibt geheim, CORS spielt keine Rolle.
   Schutz: nur http/https auf Port 80/443, keine Adressen im internen Netz (alle aufgelösten IPs werden geprüft und für den
   Abruf festgenagelt – kein Umleiten per DNS), keine Weiterleitungen, höchstens 2 MB, 6 Sekunden.
   Zwischenspeicher: storage/apicache/ (per .htaccess gesperrt). Schlägt ein Abruf fehl, bleibt der letzte gute Stand.
   ===================================================================== */
declare(strict_types=1);

const EXT_MAX_BYTES = 2 * 1024 * 1024;
const EXT_CACHE_DIR = ROOT . '/storage/apicache';

/** Darf die Adresse abgerufen werden? Gibt [ok, Fehlertext, Host, Port, IP] zurück */
function ext_target(string $url): array
{
    $p = parse_url($url);
    $scheme = strtolower((string) ($p['scheme'] ?? ''));
    $host = strtolower(trim((string) ($p['host'] ?? ''), '[]'));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($p['user']) || isset($p['pass'])) {
        return [false, 'Bitte eine vollständige Adresse mit https:// angeben.', '', 0, ''];
    }
    $port = (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80));
    // lokale Testumgebung: localhost erlaubt (z. B. die eigene API unter /api/v1), sonst nie ins interne Netz
    $localSite = (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($localSite && in_array($host, ['localhost', '127.0.0.1'], true)) {
        return [true, '', $host, $port, '127.0.0.1'];
    }
    if (!in_array($port, [80, 443], true)) return [false, 'Nur die üblichen Ports 80 und 443 sind erlaubt.', '', 0, ''];
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    if (!filter_var($host, FILTER_VALIDATE_IP) && function_exists('dns_get_record')) {
        foreach ((array) @dns_get_record($host, DNS_AAAA) as $r) if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
    }
    if (!$ips) return [false, 'Die Adresse ist nicht erreichbar (Name unbekannt).', '', 0, ''];
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [false, 'Adressen im internen Netz sind nicht erlaubt.', '', 0, ''];
        }
    }
    return [true, '', $host, $port, $ips[0]];
}

/**
 * JSON holen (mit Zwischenspeicher). $auth: eine Kopfzeile „Name: Wert“ (optional).
 * Gibt [Daten|null, Fehlertext, Stand (Unix-Zeit)] zurück – bei Fehler mit dem letzten guten Stand, falls vorhanden.
 */
function ext_get(string $url, string $auth = '', int $cacheMin = 15): array
{
    $url = trim($url);
    $file = EXT_CACHE_DIR . '/' . sha1($url . '|' . $auth) . '.json';
    $old = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (is_array($old) && ($old['t'] ?? 0) > time() - max(1, $cacheMin) * 60) {
        return [$old['data'], '', (int) $old['t']];
    }
    [$data, $err] = ext_fetch($url, $auth);
    if ($err === '') {
        if (!is_dir(EXT_CACHE_DIR)) @mkdir(EXT_CACHE_DIR, 0775, true);
        @file_put_contents($file, json_encode(['t' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return [$data, '', time()];
    }
    if (is_array($old)) {   // Fehler: letzten Stand weiter zeigen, in 2 Minuten erneut versuchen (nicht bei jedem Aufruf)
        @touch($file, time() - max(1, $cacheMin) * 60 + 120);
        return [$old['data'], $err, (int) $old['t']];
    }
    return [null, $err, 0];
}

/** Ein Abruf ohne Zwischenspeicher – [Daten|null, Fehlertext] */
function ext_fetch(string $url, string $auth = ''): array
{
    [$ok, $why, $host, $port, $ip] = ext_target($url);
    if (!$ok) return [null, $why];
    if (!function_exists('curl_init')) return [null, 'Auf dem Server fehlt cURL.'];
    $head = ['Accept: application/json', 'User-Agent: SimplePage-Website/1.0'];
    if ($auth !== '' && preg_match('/^([A-Za-z0-9-]{1,60}):\s*([^\r\n]{1,1000})$/', trim($auth), $m)) {
        $head[] = $m[1] . ': ' . $m[2];
    }
    $buf = '';
    $tooBig = false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $head, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_ENCODING => '',
        CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],   // geprüfte IP festnageln
        CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, &$tooBig) {
            $buf .= $chunk;
            if (strlen($buf) > EXT_MAX_BYTES) { $tooBig = true; return 0; }   // abbrechen
            return strlen($chunk);
        },
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($tooBig) return [null, 'Die Antwort ist größer als 2 MB.'];
    if ($code === 0) return [null, 'Keine Verbindung' . ($cerr !== '' ? ' (' . mb_substr($cerr, 0, 120) . ')' : '') . '.'];
    if ($code >= 300 && $code < 400) return [null, 'Die Adresse leitet weiter (HTTP ' . $code . ') – bitte die endgültige Adresse eintragen.'];
    if ($code >= 400) return [null, 'Die API antwortet mit HTTP ' . $code . ($code === 401 || $code === 403 ? ' – Anmeldung fehlt oder ist falsch.' : '.')];
    $data = json_decode($buf, true);
    if ($data === null && trim($buf) !== 'null') return [null, 'Die Antwort ist kein gültiges JSON.'];
    return [$data, ''];
}

/** Wert über einen Pfad holen: „data.items“, „results.0.name“ – leer = alles */
function ext_path($data, string $path)
{
    $path = trim($path);
    if ($path === '') return $data;
    foreach (explode('.', $path) as $k) {
        if (is_array($data) && array_key_exists($k, $data)) $data = $data[$k];
        elseif (is_array($data) && ctype_digit($k) && array_key_exists((int) $k, $data)) $data = $data[(int) $k];
        else return null;
    }
    return $data;
}

/** Feldnamen eines Eintrags als Pfade (z. B. title, author.name, stats.points) – Hilfe beim Eintragen in der Vorschau */
function ext_keys(array $r, string $pre = '', int $depth = 0): array
{
    $out = [];
    foreach ($r as $k => $v) {
        $p = $pre . $k;
        if (is_array($v) && $v && $depth < 2 && array_keys($v) !== range(0, count($v) - 1)) $out = array_merge($out, ext_keys($v, $p . '.', $depth + 1));
        else $out[] = $p;
    }
    return $out;
}

/** Wert als Text (Listen/Objekte kurz zusammengefasst, Wahrheitswerte als Ja/Nein) */
function ext_text($v): string
{
    if ($v === null) return '';
    if (is_bool($v)) return $v ? 'Ja' : 'Nein';
    if (is_array($v)) return array_keys($v) === range(0, count($v) - 1) && !array_filter($v, 'is_array') ? implode(', ', array_map('strval', $v)) : '';   // einfache Liste
    return trim((string) $v);
}
