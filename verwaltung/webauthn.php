<?php
/* =====================================================================
   SimplePage Verwaltung – Sicherheitsschlüssel (WebAuthn) – JSON
   Vor der Anmeldung (nur mit offenem 2. Schritt aus verwaltung/index.php):
     POST a=login_options  → Optionen für navigator.credentials.get()
     POST a=login_verify   → prüft die Antwort, meldet an
   Angemeldet (Konto):
     GET  a=keys           → eigene Schlüssel (+ Anzahl je Benutzer)
     POST a=reg_options    → Optionen für navigator.credentials.create()
     POST a=reg_verify     → Schlüssel speichern (name, credential)
     POST a=key_delete     → Schlüssel entfernen (eigene oder – bei verlorenem Schlüssel – die eines anderen Zugangs)
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/../inc/webauthn.php';

if (!db_ok()) {
    pb_json(['error' => 'Keine Datenbank-Verbindung.'], 503);
}
$a = (string) ($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post && !pb_csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) {
    pb_json(['error' => 'Sitzung abgelaufen – bitte die Seite neu laden.'], 403);
}
$in = $post ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : [];

/* ---------- 2. Schritt der Anmeldung ---------- */
if ($a === 'login_options' || $a === 'login_verify') {
    $pend = $_SESSION['pb_2fa'] ?? null;
    if (!$pend || time() - $pend['at'] > 300) {
        unset($_SESSION['pb_2fa']);
        pb_json(['error' => 'Die Anmeldung ist abgelaufen – bitte Benutzername und Passwort erneut eingeben.', 'restart' => true], 401);
    }
    $user = pb_user((int) $pend['uid']);
    $keys = $user ? wa_keys((int) $user['id']) : [];
    if (!$user || !$keys) {
        unset($_SESSION['pb_2fa']);
        pb_json(['error' => 'Für diesen Zugang ist kein Schlüssel mehr eingerichtet – bitte neu anmelden.', 'restart' => true], 401);
    }
    if ($a === 'login_options') {
        pb_json(['options' => wa_login_options($keys)]);
    }
    if (pb_login_blocked($user['username'])) {
        pb_json(['error' => 'Zu viele Fehlversuche. Bitte warte 10 Minuten.'], 429);
    }
    try {
        $r = wa_login_verify(is_array($in['credential'] ?? null) ? $in['credential'] : [], $keys);
    } catch (Throwable $e) {
        pb_log_login((int) $user['id'], $user['username'], false);
        pb_json(['error' => $e->getMessage()], 400);
    }
    db()->prepare('UPDATE sp_webauthn SET sign_count = ?, last_used_at = NOW() WHERE id = ?')->execute([$r['count'], (int) $r['key']['id']]);
    $next = (string) ($pend['next'] ?? './');
    unset($_SESSION['pb_2fa']);
    pb_log_login((int) $user['id'], $user['username'], true);
    pb_login($user);
    pb_json(['ok' => true, 'next' => $next]);
}

/* ---------- Konto: Schlüssel verwalten (nur angemeldet) ---------- */
if (!pb_authed()) {
    pb_json(['error' => 'Bitte neu anmelden.'], 401);
}
$me = pb_me();
$list = fn() => array_map(fn($k) => ['id' => (int) $k['id'], 'name' => ed($k['name']), 'created' => $k['created_at'], 'used' => $k['last_used_at']], wa_keys((int) $me['id']));

switch ($a) {
    case 'keys':
        $counts = [];
        foreach (db()->query('SELECT user_id, COUNT(*) n FROM sp_webauthn GROUP BY user_id') as $r) {
            $counts[(int) $r['user_id']] = (int) $r['n'];
        }
        pb_json(['keys' => $list(), 'counts' => $counts, 'secure' => wa_origin() === 'http://localhost' || str_starts_with(wa_origin(), 'https://') || str_starts_with(wa_origin(), 'http://127.0.0.1')]);

    case 'reg_options':
        pb_json(['options' => wa_register_options($me, wa_keys((int) $me['id']))]);

    case 'reg_verify':
        $name = mb_substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 60) ?: 'Sicherheitsschlüssel';
        try {
            $r = wa_register_verify(is_array($in['credential'] ?? null) ? $in['credential'] : []);
        } catch (Throwable $e) {
            pb_json(['error' => $e->getMessage()], 400);
        }
        if ($r['uid'] !== (int) $me['id']) {
            pb_json(['error' => 'Sitzung passt nicht – bitte erneut versuchen.'], 400);
        }
        try {
            db()->prepare('INSERT INTO sp_webauthn (user_id, name, cred_id, public_key, sign_count, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
                ->execute([(int) $me['id'], enc($name), $r['credId'], $r['pem'], $r['count']]);
        } catch (PDOException $e) {
            pb_json(['error' => 'Dieser Schlüssel ist schon eingerichtet.'], 409);
        }
        pb_json(['ok' => true, 'keys' => $list()]);

    case 'key_delete':
        $id = (int) ($in['id'] ?? 0);
        $uid = (int) ($in['user'] ?? $me['id']);
        if ($uid !== (int) $me['id'] && !pb_can('admin')) {   // Schlüssel anderer Zugänge entfernen nur als Administrator
            pb_json(['error' => 'Schlüssel anderer Zugänge kann nur ein Administrator entfernen.'], 403);
        }
        if ($id) {
            db()->prepare('DELETE FROM sp_webauthn WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        } else {   // ohne id: alle Schlüssel dieses Zugangs entfernen (z. B. Schlüssel verloren)
            db()->prepare('DELETE FROM sp_webauthn WHERE user_id = ?')->execute([$uid]);
        }
        pb_json(['ok' => true, 'keys' => $list()]);
}
pb_json(['error' => 'Unbekannte Aktion.'], 400);
