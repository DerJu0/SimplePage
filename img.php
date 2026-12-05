<?php
/* =====================================================================
   SimplePage – Auslieferung hochgeladener Bilder (uploads/…) mit Bildschutz
   Aufruf über die Regel in uploads/.htaccess: /uploads/<datei>?k=… → img.php?f=<datei>&k=…
   Prüfung siehe inc/imgguard.php (Besucherausweis, Bildschlüssel, Sec-Fetch-Kopfzeilen, Ausnahmen).
   ===================================================================== */
declare(strict_types=1);

define('SP_NO_SESSION', true);   // keine Sitzung starten: viele Bilder gleichzeitig würden sonst auf die Sitzungs-Sperre warten
require __DIR__ . '/inc/config.php';
require __DIR__ . '/inc/imgguard.php';

$f = (string) ($_GET['f'] ?? '');
if (!preg_match('~^(?:_sizes/)?[A-Za-z0-9._-]+\.(jpe?g|png|webp|gif)$~i', $f, $m) || str_contains($f, '..') || !is_file($file = ROOT . '/uploads/' . $f)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Bild nicht gefunden.');
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Vary: Cookie, Sec-Fetch-Dest, Sec-Fetch-Site');
$why = img_guard_check('uploads/' . $f);
if ($why !== '') {
    img_guard_log('uploads/' . $f, $why);   // Einstellungen → Bilder & Speicher → „Abgewiesene Bildabrufe“
    require_once __DIR__ . '/inc/live.php';
    live_log('img', 403, $why);              // Live-Zugriffe
    http_response_code(403);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    exit('Dieses Bild ist nur auf ' . SITE_NAME . ' sichtbar.');
}

$type = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower($m[1])];
$mt = (int) filemtime($file);
$size = (int) filesize($file);
$etag = '"' . dechex($mt) . '-' . dechex($size) . '"';
// privat: nur der Browser des Besuchers speichert zwischen (keine Proxys/CDNs, die es an andere weitergeben)
header('Cache-Control: private, max-age=86400');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
header('Content-Security-Policy: default-src \'none\'; img-src \'self\'; style-src \'unsafe-inline\'');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Type: ' . $type);
header('Content-Length: ' . $size);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}
readfile($file);
