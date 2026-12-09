<?php
/* =====================================================================
   SimplePage – Eigene API der Website (nur lesen, JSON) unter /api/v1/…
   Einstellungen → Schnittstellen → API (nur Administratoren): API an/aus, Schlüssel anlegen, Rechte je Schlüssel, sperren, löschen.

   Anmeldung: Kopfzeile „Authorization: Bearer sp_…“ (oder „X-API-Key: sp_…“). Gespeichert wird nur der SHA-256-Hash
   des Schlüssels – der Schlüssel selbst erscheint genau einmal beim Anlegen. Höchstens 1000 Abrufe je Stunde und Schlüssel.
   Ausgegeben wird nur, was ohnehin öffentlich auf der Website steht (veröffentlichte Beiträge/Seiten, Termine …).

   GET /api/v1                 Übersicht (Endpunkte, die dieser Schlüssel darf)
   GET /api/v1/posts           Blogbeiträge  (?limit=20&offset=0&tag=Reisen)
   GET /api/v1/posts/<adresse> ein Beitrag mit Bildern und Ausrüstung
   GET /api/v1/events          Termine       (?upcoming=1&limit=50)
   GET /api/v1/pages           veröffentlichte Seiten ohne Passwort
   GET /api/v1/equipment       Ausrüstung
   GET /api/v1/press           Pressefotos
   ===================================================================== */
declare(strict_types=1);

const API_SCOPES = ['posts' => 'Blogbeiträge', 'events' => 'Termine', 'pages' => 'Seiten', 'equipment' => 'Ausrüstung', 'press' => 'Pressefotos'];
const API_RATE = 1000;      // Abrufe je Stunde und Schlüssel
const API_MAX_KEYS = 20;

/* ---------- Speicher (sp_settings, Zeile „api“, verschlüsselt) ---------- */

function api_cfg(): array
{
    $c = ['on' => false, 'keys' => []];
    if (function_exists('db_ok') && db_ok()) {
        try {
            $v = json_decode((string) setting_get('api'), true);
            if (is_array($v)) $c = array_merge($c, $v);
        } catch (Throwable $e) {
            error_log('SimplePage API lesen: ' . $e->getMessage());
        }
    }
    return $c;
}

function api_cfg_write(array $c): void
{
    setting_set('api', (string) json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Für die Verwaltung: Schlüssel ohne Hash */
function api_admin(): array
{
    $c = api_cfg();
    return ['on' => (bool) $c['on'], 'scopes' => API_SCOPES, 'rate' => API_RATE, 'base' => rtrim(site_url(), '/') . '/api/v1',
        'keys' => array_map(fn($k) => array_diff_key($k, ['hash' => 1]), $c['keys'])];
}

function api_clean_scopes($s): array
{
    return array_values(array_intersect(array_keys(API_SCOPES), is_array($s) ? $s : []));
}

/** Neuen Schlüssel anlegen – gibt [Schlüssel im Klartext (nur jetzt!), Eintrag] zurück */
function api_key_create(string $name, array $scopes): array
{
    $c = api_cfg();
    if (count($c['keys']) >= API_MAX_KEYS) throw new RuntimeException('Höchstens ' . API_MAX_KEYS . ' Schlüssel möglich.');
    $name = mb_substr(trim(strip_tags($name)), 0, 60);
    if ($name === '') throw new RuntimeException('Bitte gib dem Schlüssel einen Namen (z. B. wofür er ist).');
    $scopes = api_clean_scopes($scopes);
    if (!$scopes) throw new RuntimeException('Bitte mindestens einen Bereich freigeben.');
    $plain = 'sp_' . bin2hex(random_bytes(20));
    $row = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'prefix' => substr($plain, 0, 9), 'hash' => hash('sha256', $plain),
        'scopes' => $scopes, 'active' => true, 'created' => date('Y-m-d H:i'), 'last' => '', 'uses' => 0];
    $c['keys'][] = $row;
    api_cfg_write($c);
    return [$plain, array_diff_key($row, ['hash' => 1])];
}

function api_key_update(string $id, array $in): void
{
    $c = api_cfg();
    foreach ($c['keys'] as &$k) {
        if ($k['id'] !== $id) continue;
        if (isset($in['name']) && trim((string) $in['name']) !== '') $k['name'] = mb_substr(trim(strip_tags((string) $in['name'])), 0, 60);
        if (isset($in['scopes'])) $k['scopes'] = api_clean_scopes($in['scopes']);
        if (array_key_exists('active', $in)) $k['active'] = !empty($in['active']);
    }
    unset($k);
    api_cfg_write($c);
}

function api_key_delete(string $id): void
{
    $c = api_cfg();
    $c['keys'] = array_values(array_filter($c['keys'], fn($k) => $k['id'] !== $id));
    api_cfg_write($c);
}

/* ---------- Ausgabe ---------- */

function api_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: ' . ($code === 200 ? 'private, max-age=60' : 'no-store'));
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function api_err(int $code, string $msg): void
{
    api_out(['error' => $msg, 'status' => $code], $code);
}

/** Öffentliche Bildadresse: Titelbilder als öffentliche Kopie (auch bei Bildschutz), sonst die Adresse auf der Website */
function api_img(string $f, bool $public = false): string
{
    if ($f === '') return '';
    if (preg_match('~^https?://~i', $f)) return $f;
    if (!str_starts_with($f, 'uploads/')) return img($f);   // altes CDN
    if ($public) {
        require_once __DIR__ . '/webhooks.php';
        return wh_public_img($f);
    }
    return rtrim(site_url(), '/') . '/' . $f;
}

function api_post_short(string $slug, array $p): array
{
    return ['slug' => $slug, 'title' => (string) $p['title'], 'subtitle' => (string) ($p['subtitle'] ?? ''), 'excerpt' => (string) ($p['excerpt'] ?? ''),
        'date' => (string) ($p['published'] ?? ''), 'shot' => (string) ($p['shot'] ?? ''), 'author' => (string) ($p['author'] ?? ''),
        'tags' => array_values((array) ($p['tags'] ?? [])), 'url' => rtrim(site_url(), '/') . '/blog/' . rawurlencode($slug),
        'cover' => api_img((string) ($p['cover'] ?? ''), true)];
}

/** Anfrage unter /api/… beantworten ($route ohne führenden Schrägstrich, klein geschrieben) – endet immer mit exit */
function api_handle(string $route): void
{
    // CORS: Abruf auch aus dem Browser anderer Seiten (der Schlüssel ist trotzdem nötig)
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Authorization, X-API-Key');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    if (!db_ok()) api_err(503, 'Die API ist gerade nicht erreichbar.');
    $c = api_cfg();
    if (!$c['on']) api_err(404, 'Die API ist ausgeschaltet.');
    if ($method !== 'GET') api_err(405, 'Nur GET-Abrufe sind erlaubt.');

    // Schlüssel prüfen
    // Apache reicht „Authorization“ je nach Betriebsart nicht als HTTP_AUTHORIZATION durch → zusätzlich aus getallheaders()
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($auth === '' && function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $hk => $hv) if (strcasecmp((string) $hk, 'Authorization') === 0) $auth = (string) $hv;
    }
    $plain = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
    $key = null;
    if (preg_match('/^sp_[a-f0-9]{40}$/', $plain)) {
        $h = hash('sha256', $plain);
        foreach ($c['keys'] as $i => $k) {
            if (hash_equals((string) $k['hash'], $h)) { $key = $k; $ki = $i; break; }
        }
    }
    if (!$key) {
        throttle_hit('api_fail', 'alle');   // falsche Schlüssel bremsen (Raten)
        if (throttle_blocked('api_fail', 'alle', 30, 0, 10)) api_err(429, 'Zu viele ungültige Versuche. Bitte später erneut versuchen.');
        api_err(401, 'API-Schlüssel fehlt oder ist ungültig. Kopfzeile: Authorization: Bearer <Schlüssel>');
    }
    if (empty($key['active'])) api_err(403, 'Dieser API-Schlüssel ist gesperrt.');
    if (throttle_blocked('api', $key['id'], 0, API_RATE, 60)) api_err(429, 'Limit erreicht: höchstens ' . API_RATE . ' Abrufe pro Stunde.');
    throttle_hit('api', $key['id']);
    // zuletzt benutzt (höchstens einmal pro Minute schreiben)
    if (($key['last'] ?? '') < date('Y-m-d H:i', time() - 60)) {
        $c['keys'][$ki]['last'] = date('Y-m-d H:i');
        $c['keys'][$ki]['uses'] = (int) ($key['uses'] ?? 0) + 1;
        try { api_cfg_write($c); } catch (Throwable $e) { /* egal */ }
    }

    $parts = explode('/', trim(substr($route, strlen('api/')), '/'));
    if (($parts[0] ?? '') !== 'v1') api_err(404, 'Unbekannte Version – bitte /api/v1 verwenden.');
    $what = $parts[1] ?? '';
    $arg = rawurldecode($parts[2] ?? '');
    $can = fn(string $s) => in_array($s, (array) $key['scopes'], true);
    $need = function (string $s) use ($can) {
        if (!$can($s)) api_err(403, 'Dieser Schlüssel darf „' . (API_SCOPES[$s] ?? $s) . '“ nicht abrufen.');
    };
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    switch ($what) {
        case '':
            $base = rtrim(site_url(), '/') . '/api/v1';
            api_out(['name' => (string) cfg('siteName'), 'version' => 1, 'key' => $key['name'],
                'endpoints' => array_values(array_filter([
                    $can('posts') ? $base . '/posts' : null, $can('posts') ? $base . '/posts/{adresse}' : null, $can('events') ? $base . '/events' : null,
                    $can('pages') ? $base . '/pages' : null, $can('equipment') ? $base . '/equipment' : null, $can('press') ? $base . '/press' : null])),
                'limit' => API_RATE . ' Abrufe pro Stunde']);

        case 'posts':
            $need('posts');
            $posts = $GLOBALS['POSTS'] ?? [];
            if ($arg !== '') {
                $p = $posts[$arg] ?? null;
                if (!$p) api_err(404, 'Beitrag nicht gefunden.');
                api_out(api_post_short($arg, $p) + [
                    'images' => array_map(fn($f) => api_img((string) $f), array_values((array) ($p['images'] ?? []))),
                    'gear' => array_values((array) ($p['gear'] ?? [])), 'credit' => (string) ($p['credit'] ?? '')]);
            }
            $tag = mb_strtolower(trim((string) ($_GET['tag'] ?? '')));
            $all = [];
            foreach ($posts as $slug => $p) {
                if ($tag !== '' && !in_array($tag, array_map('mb_strtolower', (array) ($p['tags'] ?? [])), true)) continue;
                $all[] = [$slug, $p];
            }
            usort($all, fn($a, $b) => strcmp((string) ($b[1]['published'] ?? ''), (string) ($a[1]['published'] ?? '')));
            api_out(['total' => count($all), 'limit' => $limit, 'offset' => $offset,
                'items' => array_map(fn($x) => api_post_short($x[0], $x[1]), array_slice($all, $offset, $limit))]);

        case 'events':
            $need('events');
            $ev = function_exists('pb_all_events') ? pb_all_events() : [];
            if (!empty($_GET['upcoming'])) $ev = array_filter($ev, fn($e) => max((string) $e['date'], (string) ($e['end'] ?? '')) >= date('Y-m-d'));
            usort($ev, fn($a, $b) => strcmp((string) $a['date'], (string) $b['date']));
            $lim = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
            api_out(['total' => count($ev), 'items' => array_map(fn($e) => [
                'title' => (string) $e['title'], 'date' => (string) $e['date'], 'end' => (string) ($e['end'] ?? ''), 'time' => (string) ($e['time'] ?? ''),
                'place' => (string) ($e['place'] ?? ''), 'text' => (string) ($e['text'] ?? ''),
                'url' => ($e['url'] ?? '') !== '' ? (preg_match('~^https?://~', (string) $e['url']) ? (string) $e['url'] : rtrim(site_url(), '/') . '/' . ltrim((string) $e['url'], '/')) : ''],
                array_slice(array_values($ev), 0, $lim))]);

        case 'pages':
            $need('pages');
            $out = [];
            foreach (function_exists('pb_published') ? pb_published() : [] as $p) {
                if ((string) ($p['passHash'] ?? '') !== '' || str_starts_with((string) $p['slug'], 'blog/')) continue;
                $route = $p['slug'] === HOME_SLUG ? '' : pb_route((string) $p['slug']);
                $out[] = ['slug' => (string) $p['slug'], 'title' => (string) $p['title'], 'menu' => (string) ($p['menuLabel'] ?? ''),
                    'description' => (string) ($p['description'] ?? ''), 'url' => rtrim(site_url(), '/') . '/' . $route];
            }
            api_out(['total' => count($out), 'items' => $out]);

        case 'equipment':
            $need('equipment');
            $out = [];
            foreach ((array) ($GLOBALS['EQUIPMENT'] ?? []) as $cat => $g) {
                $items = array_map(fn($i) => ['brand' => (string) ($i[0] ?? ''), 'model' => (string) ($i[1] ?? ''), 'url' => (string) ($i[2] ?? '')], (array) ($g['items'] ?? []));
                if ($items) $out[] = ['category' => (string) $cat, 'items' => $items];
            }
            api_out(['items' => $out]);

        case 'press':
            $need('press');
            api_out(['items' => array_map(fn($p) => ['id' => (string) $p['id'], 'title' => (string) $p['title'], 'place' => (string) $p['place'], 'date' => (string) $p['date'],
                'links' => array_map(fn($l) => ['label' => (string) $l[0], 'url' => (string) $l[1]], (array) $p['links']),
                'images' => array_map(fn($f) => api_img((string) $f), (array) $p['images'])], array_values((array) ($GLOBALS['PRESS'] ?? [])))]);
    }
    api_err(404, 'Unbekannter Endpunkt. Übersicht: /api/v1');
}
