<?php
/* =====================================================================
   SimplePage – Ausgehende Webhooks (Einstellungen → Schnittstellen → Webhooks, nur Administratoren)
   Ereignisse der Website werden an eingetragene Adressen gemeldet – als Discord-Nachricht (Embed) oder als
   allgemeines JSON (für Make, Zapier, n8n …) mit HMAC-Signatur.

   Ablauf: wh_emit() legt je passendem Webhook einen Eintrag in sp_webhook_queue an (Inhalt verschlüsselt) und
   verschickt nach der Antwort (Shutdown). Fehlgeschlagene Sendungen versucht ops_maintenance() erneut
   (nach 1, 5, 15, 60 Minuten, 6 Stunden – danach „aufgegeben“).
   „Blogbeitrag veröffentlicht“ und „Seite veröffentlicht“ erkennt wh_scan() durch Vergleich mit dem zuletzt gesehenen
   Stand – das greift auch bei geplanten Veröffentlichungen (spätestens wenige Minuten nach dem Zeitpunkt).

   Datenschutz: Name, E-Mail und Nachrichten gehen nur mit, wenn beim Webhook „Personenbezogene Inhalte
   mitsenden“ an ist. Gespeichert wird alles in sp_settings (Zeile „webhooks“, verschlüsselt) – nicht in den allgemeinen
   Einstellungen, die auch Nicht-Administratoren lesen dürfen.
   ===================================================================== */
declare(strict_types=1);

const WH_EVENTS = [
    'post.published'   => 'Blogbeitrag veröffentlicht',
    'page.published'   => 'Seite veröffentlicht',
    'contact.received' => 'Neue Kontaktanfrage',
    'booking.received' => 'Neue Terminanfrage',
];
const WH_RETRY = [1, 5, 15, 60, 360];   // Minuten bis zum nächsten Versuch; danach „aufgegeben“
const WH_MAX = 20;                      // höchstens so viele Webhooks

/* ---------- Speicher ---------- */

/** Alle Webhooks + zuletzt gesehener Stand (Beiträge/Seiten) */
function wh_cfg(): array
{
    if (isset($GLOBALS['WH_CFG'])) return $GLOBALS['WH_CFG'];   // Zwischenspeicher je Anfrage (wh_cfg_write aktualisiert ihn)
    $c = ['hooks' => [], 'seen' => null];
    if (function_exists('db_ok') && db_ok()) {
        try {
            $v = json_decode((string) setting_get('webhooks'), true);
            if (is_array($v)) $c = array_merge($c, $v);
        } catch (Throwable $e) {
            error_log('SimplePage Webhooks lesen: ' . $e->getMessage());
        }
    }
    return $GLOBALS['WH_CFG'] = $c;
}

function wh_cfg_write(array $c): void
{
    setting_set('webhooks', (string) json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $GLOBALS['WH_CFG'] = $c;
}

/** Darf diese Adresse Ziel sein? https überall; http nur auf einer lokalen Testumgebung an localhost */
function wh_url_ok(string $u): bool
{
    if (!filter_var($u, FILTER_VALIDATE_URL) || strlen($u) > 600) return false;
    $p = parse_url($u);
    $scheme = strtolower((string) ($p['scheme'] ?? ''));
    if ($scheme === 'https') return true;
    $localSite = (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $scheme === 'http' && $localSite && in_array(strtolower((string) ($p['host'] ?? '')), ['localhost', '127.0.0.1'], true);
}

function wh_is_discord(string $u): bool
{
    return (bool) preg_match('~^https://(?:\w+\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+~i', $u);
}

/** Webhook speichern (neu: $in ohne id) – gibt [ok, Fehlertext|Webhook] zurück */
function wh_save(array $in): array
{
    $c = wh_cfg();
    $id = preg_match('/^[a-f0-9]{8}$/', (string) ($in['id'] ?? '')) ? (string) $in['id'] : '';
    $name = mb_substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 60);
    $url = trim((string) ($in['url'] ?? ''));
    $format = ($in['format'] ?? '') === 'json' ? 'json' : 'discord';
    $events = array_values(array_intersect(array_keys(WH_EVENTS), is_array($in['events'] ?? null) ? $in['events'] : []));
    if ($name === '') return [false, 'Bitte gib dem Webhook einen Namen.'];
    if (!wh_url_ok($url)) return [false, 'Die Adresse muss mit https:// beginnen.'];
    if ($format === 'discord' && !wh_is_discord($url)) return [false, 'Für das Format „Discord“ bitte die Webhook-Adresse aus Discord einfügen (https://discord.com/api/webhooks/…). Für andere Dienste das Format „JSON“ wählen.'];
    if (!$events) return [false, 'Bitte mindestens ein Ereignis auswählen.'];
    $row = ['name' => $name, 'url' => $url, 'format' => $format, 'events' => $events, 'details' => !empty($in['details']), 'active' => !array_key_exists('active', $in) || !empty($in['active'])];
    $found = false;
    foreach ($c['hooks'] as &$h) {
        if ($h['id'] === $id) {
            $h = array_merge($h, $row);
            if (!empty($in['newSecret'])) $h['secret'] = bin2hex(random_bytes(24));
            $row = $h;
            $found = true;
        }
    }
    unset($h);
    if (!$found) {
        if (count($c['hooks']) >= WH_MAX) return [false, 'Höchstens ' . WH_MAX . ' Webhooks möglich.'];
        $row = ['id' => bin2hex(random_bytes(4)), 'secret' => bin2hex(random_bytes(24)), 'created' => date('Y-m-d H:i')] + $row;
        $c['hooks'][] = $row;
    }
    // Stand der Beiträge/Seiten jetzt festhalten: ein neuer Webhook meldet nur, was ab jetzt veröffentlicht wird
    $c['seen'] = wh_snapshot();
    wh_cfg_write($c);
    return [true, $row];
}

function wh_delete(string $id): void
{
    $c = wh_cfg();
    $c['hooks'] = array_values(array_filter($c['hooks'], fn($h) => $h['id'] !== $id));
    wh_cfg_write($c);
    try { wh_init(); db()->prepare("DELETE FROM sp_webhook_queue WHERE hook_id = ?")->execute([$id]); } catch (Throwable $e) { /* egal */ }
}

/** Für die Verwaltung: Webhooks mit Zählern der letzten 30 Tage und letzter Zustellung */
function wh_admin_list(): array
{
    wh_init();
    $stat = [];
    foreach (db()->query("SELECT hook_id, status, COUNT(*) n, MAX(created_at) last FROM sp_webhook_queue GROUP BY hook_id, status") as $r) {
        $stat[$r['hook_id']][$r['status']] = (int) $r['n'];
        $stat[$r['hook_id']]['last'] = max((string) ($stat[$r['hook_id']]['last'] ?? ''), (string) $r['last']);
    }
    return array_map(fn($h) => $h + ['stats' => ['sent' => $stat[$h['id']]['sent'] ?? 0, 'failed' => ($stat[$h['id']]['failed'] ?? 0) + ($stat[$h['id']]['pending'] ?? 0),
        'dead' => $stat[$h['id']]['dead'] ?? 0, 'last' => $stat[$h['id']]['last'] ?? '']], wh_cfg()['hooks']);
}

/** Letzte Zustellungen (für die Verwaltung) */
function wh_log(int $limit = 50): array
{
    wh_init();
    $names = array_column(wh_cfg()['hooks'], 'name', 'id');
    $st = db()->prepare('SELECT id, hook_id, event, status, attempts, code, error, created_at, sent_at, next_at FROM sp_webhook_queue ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
    $st->execute();
    return array_map(fn($r) => ['id' => (int) $r['id'], 'hook' => $names[$r['hook_id']] ?? '(gelöscht)', 'event' => $r['event'], 'label' => WH_EVENTS[$r['event']] ?? ($r['event'] === 'test' ? 'Testnachricht' : $r['event']),
        'status' => $r['status'], 'attempts' => (int) $r['attempts'], 'code' => (int) $r['code'], 'error' => (string) $r['error'],
        'created' => $r['created_at'], 'sent' => $r['sent_at'], 'next' => $r['next_at']], $st->fetchAll());
}

/* ---------- Warteschlange ---------- */

function wh_init(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS sp_webhook_queue (
        id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        hook_id    VARCHAR(16)  NOT NULL,
        event      VARCHAR(40)  NOT NULL,
        body       MEDIUMTEXT   NOT NULL,
        status     VARCHAR(10)  NOT NULL DEFAULT 'pending',
        attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
        code       SMALLINT     NOT NULL DEFAULT 0,
        error      VARCHAR(255) NOT NULL DEFAULT '',
        next_at    DATETIME     NULL,
        created_at DATETIME     NOT NULL,
        sent_at    DATETIME     NULL,
        KEY st (status, next_at),
        KEY hook (hook_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * Ereignis melden. $d: title, text, url, image (öffentliche Adresse), fields [Beschriftung => Wert],
 * private [Beschriftung => Wert] (nur bei „Personenbezogene Inhalte mitsenden“).
 * $only: nur an diesen Webhook (Testnachricht, auch wenn er das Ereignis nicht abonniert hat).
 */
function wh_emit(string $event, array $d, string $only = ''): int
{
    if (!function_exists('db_ok') || !db_ok()) return 0;
    $n = 0;
    try {
        foreach (wh_cfg()['hooks'] as $h) {
            if ($only !== '' ? $h['id'] !== $only : (empty($h['active']) || !in_array($event, $h['events'], true))) continue;
            wh_init();
            db()->prepare("INSERT INTO sp_webhook_queue (hook_id, event, body, status, next_at, created_at) VALUES (?, ?, ?, 'pending', NOW(), NOW())")
                ->execute([$h['id'], $event, enc(wh_body($h, $event, $d))]);
            $n++;
        }
    } catch (Throwable $e) {
        error_log('SimplePage Webhook anlegen: ' . $e->getMessage());
        return $n;
    }
    if ($n && empty($GLOBALS['WH_SHUTDOWN'])) {   // nach der Antwort verschicken
        $GLOBALS['WH_SHUTDOWN'] = true;
        register_shutdown_function(function () {
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            try { wh_run(10); } catch (Throwable $e) { error_log('SimplePage Webhooks senden: ' . $e->getMessage()); }
        });
    }
    return $n;
}

/** Inhalt im Format des Webhooks (Discord-Embed oder JSON) */
function wh_body(array $h, string $event, array $d): string
{
    $label = WH_EVENTS[$event] ?? ($event === 'test' ? 'Testnachricht' : $event);
    $site = (string) (function_exists('cfg') ? (cfg('siteName') ?: 'SimplePage') : 'SimplePage');
    $fields = array_filter((array) ($d['fields'] ?? []), fn($v) => trim((string) $v) !== '');
    if (!empty($h['details'])) $fields += array_filter((array) ($d['private'] ?? []), fn($v) => trim((string) $v) !== '');
    $title = (string) ($d['title'] ?? $label);
    $text = (string) ($d['text'] ?? '');
    $url = (string) ($d['url'] ?? '');
    $img = (string) ($d['image'] ?? '');
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if ($h['format'] === 'discord') {
        $acc = function_exists('cfg') && preg_match('/^#([0-9a-f]{6})$/i', (string) cfg('accent'), $m) ? hexdec($m[1]) : 0x2f6bff;
        $embed = ['title' => mb_substr($title, 0, 250), 'color' => $acc, 'timestamp' => gmdate('c'),
            'footer' => ['text' => mb_substr($site . ' · ' . $label, 0, 200)]];
        if ($text !== '') $embed['description'] = mb_substr($text, 0, 3900);
        if (preg_match('~^https?://~', $url)) $embed['url'] = $url;
        if (preg_match('~^https://~', $img)) $embed['image'] = ['url' => $img];
        $logo = wh_logo();   // Firmenlogo klein oben rechts – auch bei Meldungen ohne eigenes Bild (Anfrage, Upload …)
        if (preg_match('~^https://~', $logo)) {
            $embed['thumbnail'] = ['url' => $logo];
            $embed['footer']['icon_url'] = $logo;
        }
        $ef = [];
        foreach (array_slice($fields, 0, 20, true) as $k => $v) {
            $v = (string) $v;
            $ef[] = ['name' => mb_substr((string) $k, 0, 250), 'value' => mb_substr($v, 0, 1000), 'inline' => mb_strlen($v) <= 40];
        }
        if ($ef) $embed['fields'] = $ef;
        return (string) json_encode(['username' => mb_substr($site, 0, 80), 'embeds' => [$embed], 'allowed_mentions' => ['parse' => []]], $flags);
    }
    return (string) json_encode(['event' => $event, 'label' => $label, 'time' => date('c'),
        'site' => ['name' => $site, 'url' => function_exists('site_url') ? site_url() : '', 'logo' => wh_logo()],
        'data' => array_filter(['title' => $title, 'text' => $text, 'url' => $url, 'image' => $img, 'fields' => $fields ?: null], fn($v) => $v !== '' && $v !== null)], $flags);
}

/** Fällige Einträge verschicken (höchstens $max) */
function wh_run(int $max = 10): void
{
    if (!function_exists('db_ok') || !db_ok() || !wh_cfg()['hooks']) return;
    wh_init();
    $hooks = array_column(wh_cfg()['hooks'], null, 'id');
    $rows = db()->query("SELECT id, hook_id, event, body, attempts FROM sp_webhook_queue WHERE status IN ('pending','failed') AND (next_at IS NULL OR next_at <= NOW()) ORDER BY id LIMIT " . max(1, $max))->fetchAll();
    foreach ($rows as $r) {
        $h = $hooks[$r['hook_id']] ?? null;
        if (!$h) {
            db()->prepare("UPDATE sp_webhook_queue SET status = 'dead', error = 'Webhook gelöscht' WHERE id = ?")->execute([$r['id']]);
            continue;
        }
        // „belegen“, damit ein paralleler Aufruf denselben Eintrag nicht doppelt schickt
        $lock = db()->prepare("UPDATE sp_webhook_queue SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status IN ('pending','failed')");
        $lock->execute([$r['id']]);
        if (!$lock->rowCount()) continue;
        [$code, $err] = wh_send($h, (string) $r['event'], (int) $r['id'], ed($r['body']));
        $tries = (int) $r['attempts'] + 1;
        if ($code >= 200 && $code < 300) {
            db()->prepare("UPDATE sp_webhook_queue SET status = 'sent', code = ?, error = '', sent_at = NOW(), next_at = NULL WHERE id = ?")->execute([$code, $r['id']]);
        } else {
            $dead = $tries > count(WH_RETRY) || in_array($code, [400, 401, 403, 404, 410], true);   // Adresse falsch/gelöscht: nicht weiter versuchen
            db()->prepare("UPDATE sp_webhook_queue SET status = ?, code = ?, error = ?, next_at = " . ($dead ? 'NULL' : 'NOW() + INTERVAL ' . WH_RETRY[min($tries - 1, count(WH_RETRY) - 1)] . ' MINUTE') . " WHERE id = ?")
                ->execute([$dead ? 'dead' : 'failed', $code, mb_substr($err, 0, 250), $r['id']]);
        }
    }
    // hängengebliebene „sending“ (Abbruch mitten im Versand) nach 10 Minuten wieder freigeben; alte Einträge nach 30 Tagen löschen
    db()->exec("UPDATE sp_webhook_queue SET status = 'failed', next_at = NOW() WHERE status = 'sending' AND created_at < NOW() - INTERVAL 10 MINUTE");
    if (random_int(1, 50) === 1) db()->exec("DELETE FROM sp_webhook_queue WHERE created_at < NOW() - INTERVAL 30 DAY");
}

/** HTTP-POST an den Webhook – gibt [Statuscode, Fehlertext] zurück (Code 0 = keine Verbindung) */
function wh_send(array $h, string $event, int $delivery, string $body): array
{
    if (!wh_url_ok((string) $h['url'])) return [0, 'Adresse nicht erlaubt'];
    $head = ['Content-Type: application/json', 'User-Agent: SimplePage-Webhook/1.0'];
    if ($h['format'] === 'json') {
        $head[] = 'X-SP-Event: ' . $event;
        $head[] = 'X-SP-Delivery: ' . $delivery;
        $head[] = 'X-SP-Signature: sha256=' . hash_hmac('sha256', $body, (string) $h['secret']);
    }
    if (function_exists('curl_init')) {
        $ch = curl_init((string) $h['url']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $head, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = $res === false ? curl_error($ch) : ($code >= 300 ? mb_substr(trim(strip_tags((string) $res)), 0, 200) : '');
        curl_close($ch);
        return [$code, $err ?: ($code >= 300 ? 'HTTP ' . $code : '')];
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $head), 'content' => $body, 'timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0]]);
    $res = @file_get_contents((string) $h['url'], false, $ctx);
    $code = preg_match('~^HTTP/\S+\s+(\d{3})~', (string) ($http_response_header[0] ?? ''), $m) ? (int) $m[1] : 0;
    return [$code, $res === false ? 'Keine Verbindung' : ($code >= 300 ? 'HTTP ' . $code : '')];
}

/* ---------- Beiträge und Seiten: Veröffentlichung erkennen ---------- */

/** Aktuell öffentliche Blogbeiträge und Seiten (Adressen) */
function wh_snapshot(): array
{
    $posts = [];
    try {
        if (function_exists('entries')) {
            foreach (entries('posts') as $e) {
                $s = (string) ($e['data']['slug'] ?? '');
                if ($s !== '' && (($e['data']['published'] ?? '') === '' || $e['data']['published'] <= date('Y-m-d'))) $posts[] = $s;
            }
        }
    } catch (Throwable $e) { /* ohne Inhalte */ }
    $pages = [];
    try {
        if (function_exists('pb_published')) {
            foreach (pb_published(true) as $p) {
                if ((string) ($p['passHash'] ?? '') === '' && !str_starts_with((string) $p['slug'], 'blog/')) $pages[] = (string) $p['slug'];
            }
        }
    } catch (Throwable $e) { /* ohne Seiten */ }
    return ['posts' => $posts, 'pages' => $pages];
}

/** Neu veröffentlichte Beiträge/Seiten melden (nur, wenn ein aktiver Webhook diese Ereignisse abonniert hat) */
function wh_scan(): void
{
    if (!function_exists('db_ok') || !db_ok()) return;
    $c = wh_cfg();
    $want = [];
    foreach ($c['hooks'] as $h) if (!empty($h['active'])) $want = array_merge($want, $h['events']);
    if (!array_intersect(['post.published', 'page.published'], $want)) return;
    $now = wh_snapshot();
    $seen = is_array($c['seen'] ?? null) ? $c['seen'] : null;
    if ($seen === null) {   // erster Lauf: nur merken, nichts melden
        $c['seen'] = $now;
        wh_cfg_write($c);
        return;
    }
    $newPosts = array_values(array_diff($now['posts'], (array) ($seen['posts'] ?? [])));
    $newPages = array_values(array_diff($now['pages'], (array) ($seen['pages'] ?? [])));
    if (!$newPosts && !$newPages && $now == $seen) return;
    // gemerkter Stand: zurückgezogene Beiträge fallen heraus und melden sich beim erneuten Veröffentlichen wieder
    $c['seen'] = $now;
    wh_cfg_write($c);
    foreach (array_slice($newPosts, 0, 5) as $slug) {
        if ($p = (function_exists('post_get') ? post_get($slug, true) : null)) wh_emit('post.published', wh_post_data($slug, $p));
    }
    foreach (array_slice($newPages, 0, 5) as $slug) {
        if ($p = (function_exists('pb_load') ? pb_load($slug) : null)) {
            $route = $slug === (defined('HOME_SLUG') ? HOME_SLUG : 'startseite') ? '' : (function_exists('pb_route') ? pb_route($slug) : $slug);
            $title = (string) ($p['seoTitle'] ?: $p['title'] ?: $slug);
            wh_emit('page.published', ['title' => $title, 'text' => (string) ($p['description'] ?? ''), 'url' => wh_abs($route),
                // eigenes Vorschaubild der Seite (Seite → SEO) als Bild selbst, sonst die Vorschaukarte
                'image' => (($p['ogImage'] ?? '') !== '' ? wh_public_img((string) $p['ogImage']) : '') ?: wh_preview_img($title, (string) ($p['menuLabel'] ?? ''), '', (string) ($p['description'] ?? ''), $route),
                'fields' => ['Adresse' => '/' . $route]]);
        }
    }
}

/** Inhalt eines Blogbeitrags für die Meldung */
function wh_post_data(string $slug, array $p): array
{
    // Bild: das Titelbild selbst (sonst das erste Bild des Beitrags) als öffentliche Kopie – nur ohne Bild die Vorschaukarte.
    // (Früher immer die Karte: dort steckte das Titelbild nur als Ausschnitt drin – erwartet wird das Foto.)
    $photo = (string) (($p['cover'] ?? '') !== '' ? $p['cover'] : (((array) ($p['images'] ?? []))[0] ?? ''));
    $image = $photo !== '' ? wh_public_img($photo) : '';
    if ($image === '') $image = wh_preview_img((string) $p['title'], 'Blog' . (!empty($p['tags'][0]) ? ' · ' . $p['tags'][0] : ''), '', (string) ($p['excerpt'] ?? ''), 'blog/' . $slug);
    return ['title' => (string) $p['title'], 'text' => (string) ($p['excerpt'] ?? ''), 'url' => wh_abs('blog/' . $slug),
        'image' => $image,
        'fields' => ['Datum' => ($p['published'] ?? '') !== '' ? date('d.m.Y', strtotime((string) $p['published'])) : '',
                     'Schlagwörter' => implode(', ', (array) ($p['tags'] ?? []))]];
}

/** Öffentliche Adresse der Live-Website (Einstellungen → Allgemein) */
function wh_abs(string $path): string
{
    return rtrim(function_exists('site_url') ? site_url() : '', '/') . '/' . ltrim($path, '/');
}

/** Bildadresse, die Discord & Co. ohne Besucherausweis laden können (bei Bildschutz: öffentliche Kopie in uploads/_og/) */
function wh_public_img(string $f): string
{
    if (preg_match('~^https?://~i', $f)) return $f;
    if (!str_starts_with($f, 'uploads/')) return function_exists('img') ? img($f) : '';   // altes CDN: Dateiname → volle Adresse
    try {
        require_once __DIR__ . '/ogimage.php';
        $copy = og_copy($f);
        if ($copy !== '') $f = $copy;
    } catch (Throwable $e) { /* Original nehmen */ }
    return wh_abs($f);
}

/**
 * Bild für Beitrag/Seite/Test – dasselbe wie beim Teilen (inc/layout.php): mit „Teilen-Vorschau automatisch gestalten“
 * (Einstellungen → SEO) die 1200×630-Karte, sonst das eigene Bild, sonst das Vorschaubild aus Einstellungen → SEO.
 * $photo: Bild des Inhalts (Titelbild, Vorschaubild der Seite) · $path: Adresse ohne Domain ('' = Startseite)
 */
function wh_preview_img(string $title, string $kicker, string $photo, string $desc, string $path): string
{
    $photoUrl = $photo !== '' ? (str_starts_with($photo, 'uploads/') ? url($photo) : (preg_match('~^https?://~', $photo) ? $photo : (function_exists('img') ? img($photo) : ''))) : '';
    if (function_exists('cfg') && cfg('ogAuto')) {
        try {
            require_once __DIR__ . '/ogimage.php';
            $card = og_card($title, $kicker, $photoUrl, $desc, $path);
            if ($card !== '') return wh_abs($card);
        } catch (Throwable $e) {
            error_log('SimplePage Webhook-Bild: ' . $e->getMessage());
        }
    }
    if ($photo !== '') return wh_public_img($photo);
    $og = function_exists('cfg') ? (string) cfg('ogImage') : '';
    return $og !== '' ? wh_public_img($og) : '';
}

/** Firmenlogo als öffentliche Adresse (kleines Vorschaubild in Discord-Nachrichten) */
function wh_logo(): string
{
    return function_exists('brand_logo') ? wh_abs(brand_logo('tile')) : '';
}

/** Link in die Verwaltung (z. B. zu den Anfragen) */
function wh_admin_link(string $q): string
{
    $base = function_exists('main_url') && preg_match('~^https?://~', main_url('')) ? main_url('') : wh_abs('');
    return rtrim($base, '/') . '/' . ltrim($q, '/');
}
