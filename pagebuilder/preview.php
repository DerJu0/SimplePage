<?php
/* =====================================================================
   SimplePage Pagebuilder – Live-Vorschau
   POST (JSON): aktuellen Entwurf in der Sitzung ablegen
   GET:         Entwurf als echte Website-Seite anzeigen (im iframe des Editors)
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/../verwaltung/inc/bootstrap.php';

if (!pb_authed()) {
    http_response_code(401);
    exit('Bitte in der Verwaltung anmelden.');
}
if (!pb_can('pages')) {   // Vorschau gehört zum Pagebuilder
    http_response_code(403);
    exit('Für den Pagebuilder hat dein Zugang keine Berechtigung.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!pb_csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) {
        pb_json(['error' => 'Sicherheits-Token abgelaufen.'], 403);
    }
    $in = json_decode((string) file_get_contents('php://input'), true);
    $page = pb_clean_page(is_array($in) ? $in : []);
    $page['slug'] = pb_slugify((string) ($in['slug'] ?? ''), true) ?: 'vorschau';   // mit Unterordner (z. B. blog/<adresse> → Beitrag erkennen)
    $_SESSION['pb_draft'] = $page;
    pb_json(['ok' => true]);
}

$page = $_SESSION['pb_draft'] ?? null;
sess_release();   // Aufbau der Vorschau dauert – Editor und andere Seiten sollen nicht warten
if (!$page) {
    $page = pb_clean_page(['title' => 'Vorschau']);
    $page['slug'] = 'vorschau';
}
$PB_PREVIEW = true;
$PB_PREVIEW_ANIM = ($_GET['anim'] ?? '') === '1';   // Hintergrund-Animation in der Vorschau bewegen (Schalter im Pagebuilder)
$ROUTE = $page['slug'];

/* Absturz beim Aufbau der Vorschau: statt einer weißen Seite eine Meldung mit Fehlerstelle (nur angemeldete Bearbeiter sehen
   die Vorschau) – und ins Fehlerprotokoll. Die halb fertige Ausgabe wird verworfen. */
$pvFail = function (string $msg, string $file, int $line): void {
    $ref = strtoupper(bin2hex(random_bytes(4)));
    error_log('SimplePage Vorschau-Fehler ' . $ref . ': ' . $msg . ' in ' . $file . ':' . $line);
    while (ob_get_level() > 0) @ob_end_clean();
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    $rel = str_replace('\\', '/', (string) preg_replace('~^' . preg_quote(str_replace('\\', '/', dirname(__DIR__)), '~') . '/?~i', '', str_replace('\\', '/', $file)));
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Vorschau-Fehler</title></head>'
        . '<body style="margin:0;font:15px/1.5 system-ui,sans-serif;background:#0d0e10;color:#e9eaec;display:grid;place-items:center;min-height:100vh;padding:24px;box-sizing:border-box">'
        . '<div style="max-width:640px;border:1px solid #2f6bff;border-radius:16px;padding:22px 24px;background:#17181b">'
        . '<b style="color:#ff9a3d;font-size:17px">Die Vorschau konnte nicht aufgebaut werden</b>'
        . '<p style="margin:10px 0">Ein Baustein hat einen Fehler ausgelöst. Deine Eingaben sind noch da – nichts ist gespeichert oder verloren. '
        . 'Rückgängig (Strg + Z) oder die letzte Änderung anpassen bringt die Vorschau zurück.</p>'
        . '<pre style="white-space:pre-wrap;word-break:break-word;background:#0b0c0e;border-radius:10px;padding:12px;font-size:12.5px;color:#ffb4b4;margin:0">'
        . htmlspecialchars($msg . "\n" . $rel . ':' . $line, ENT_QUOTES, 'UTF-8') . '</pre>'
        . '<p style="margin:10px 0 0;font-size:12.5px;color:#9aa0a8">Fehlerkennung ' . $ref . ' (steht auch im Fehlerprotokoll des Servers)</p></div></body></html>';
    exit;
};
set_exception_handler(fn(Throwable $e) => $pvFail(get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine()));
register_shutdown_function(function () use ($pvFail) {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) $pvFail($err['message'], $err['file'], (int) $err['line']);
});
ob_start();
pb_render_page($page);
ob_end_flush();
