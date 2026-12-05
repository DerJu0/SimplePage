<?php
/* =====================================================================
   SimplePage – Dateien ausliefern (Download mit Range-Unterstützung, ZIP-Stream ohne ZipArchive)
   ===================================================================== */
declare(strict_types=1);

/** Größe für Menschen: 12,4 MB */
function fs_size(?int $b): string
{
    if ($b === null) {
        return '';
    }
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $v = (float) $b;
    while ($v >= 1024 && $i < 4) {
        $v /= 1024;
        $i++;
    }
    return number_format($v, $i === 0 ? 0 : 1, ',', '.') . ' ' . $u[$i];
}

/* ---------------------------------------------------------------------
   Ausliefern
   --------------------------------------------------------------------- */

/** Datei senden (Download oder – für Bilder/PDF/Video – im Browser anzeigen), mit Range-Unterstützung für Videos */
function fs_send(string $abs, string $name, bool $inline = false): void
{
    if (function_exists('sess_release')) sess_release();   // Übertragung kann lange dauern (Video, große Datei) – Sitzung nicht blockieren
    if (!is_file($abs)) {
        http_response_code(404);
        exit;
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $size = (int) filesize($abs);
    $mime = (function_exists('mime_content_type') ? @mime_content_type($abs) : '') ?: 'application/octet-stream';
    $safeInline = $inline && preg_match('~^(image/(jpeg|png|gif|webp|avif)|video/|audio/|application/pdf)~', $mime);   // kein SVG/HTML inline (Skripte)
    header('Content-Type: ' . ($safeInline ? $mime : 'application/octet-stream'));
    header('Content-Disposition: ' . ($safeInline ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^\x20-\x7e]|"/', '_', $name) . "\"; filename*=UTF-8''" . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=3600');
    $start = 0;
    $end = $size - 1;
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && $size > 0) {
        $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $end = $m[1] !== '' && $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
        if ($start > $end) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    header('Content-Length: ' . ($end - $start + 1));
    if (!$safeInline && $start === 0) {   // Live-Zugriffe: echte Downloads (keine Vorschauen, keine Folge-Teilstücke)
        require_once __DIR__ . '/live.php';
        live_log('cust', 200, 'Download: ' . $name . ' (' . fs_live_size($size) . ')');
    }
    @set_time_limit(0);
    $fh = fopen($abs, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh) && !connection_aborted()) {
        $chunk = fread($fh, (int) min(1024 * 1024, $left));
        echo $chunk;
        flush();
        $left -= strlen($chunk);
    }
    fclose($fh);
    exit;
}

/** Dateigröße kurz für die Live-Zugriffe (z. B. „12,4 MB“) */
function fs_live_size(int $b): string
{
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $v = (float) $b;
    while ($v >= 1024 && $i < 3) {
        $v /= 1024;
        $i++;
    }
    return number_format($v, $i ? 1 : 0, ',', '.') . ' ' . $u[$i];
}

/** Ordner als ZIP streamen (ohne Komprimierung, ohne ZipArchive; Dateien je < 4 GB, gesamt < 4 GB) */
function fs_send_zip(array $files, string $zipName): void
{
    if (function_exists('sess_release')) sess_release();   // ZIP-Übertragung dauert – Sitzung nicht blockieren
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    @set_time_limit(0);
    require_once __DIR__ . '/live.php';
    live_log('cust', 200, 'ZIP-Download: ' . $zipName . ' (' . count($files) . ' Dateien)');
    header('Content-Type: application/zip');
    header("Content-Disposition: attachment; filename=\"" . preg_replace('/[^\x20-\x7e]|"/', '_', $zipName) . "\"; filename*=UTF-8''" . rawurlencode($zipName));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    // erwartete Größe (ohne Komprimierung genau berechenbar) – nur für die Restzeit-Anzeige (fs-transfer.js), kein Content-Length,
    // damit eine unterwegs verschwundene Datei den Download nicht kaputt macht
    $est = 22;
    foreach ($files as $inner => $abs) {
        if (is_file($abs)) $est += 76 + 2 * strlen((string) $inner) + (int) filesize($abs);
    }
    header('X-SP-Size: ' . $est);
    $central = '';
    $offset = 0;
    $n = 0;
    $dos = function (int $t): array {
        $d = getdate($t);
        return [(($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2)) & 0xffff,
                ((max(0, $d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday']) & 0xffff];
    };
    foreach ($files as $inner => $abs) {
        if (!is_file($abs) || connection_aborted()) {
            continue;
        }
        $size = (int) filesize($abs);
        $crc = hexdec(hash_file('crc32b', $abs));
        [$time, $date] = $dos((int) filemtime($abs));
        $nameBytes = (string) $inner;   // UTF-8 (Bit 11 gesetzt)
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $time, $date, $crc, $size, $size, strlen($nameBytes), 0) . $nameBytes;
        echo $local;
        $fh = fopen($abs, 'rb');
        while (!feof($fh) && !connection_aborted()) {
            echo fread($fh, 1024 * 1024);
            flush();
        }
        fclose($fh);
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $time, $date, $crc, $size, $size, strlen($nameBytes), 0, 0, 0, 0, 0, $offset) . $nameBytes;
        $offset += strlen($local) + $size;
        $n++;
    }
    echo $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), $offset, 0);
    exit;
}
