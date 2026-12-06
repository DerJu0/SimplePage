<?php
/* =====================================================================
   SimplePage – Firmenlogo tauschen (Verwaltung → Einstellungen → Allgemein → Firmenlogo)
   Aus dem gewählten Bild (uploads/…, am besten PNG mit transparentem Hintergrund) werden beim Speichern
   die Fassungen in uploads/_og/brand/ erzeugt (öffentlich, siehe uploads/.htaccess):
     logo-sm.png   auf den Inhalt zugeschnitten, längere Seite max. 192 px  (Kopf, Fuß, Anmeldung, Fehlerseiten …)
     logo-lg.png   auf den Inhalt zugeschnitten, längere Seite max. 640 px  (Startseite)
     logo-og.png   400 × 400, mittig, transparent                           (Plakette der Teilen-Vorschau)
     logo-tile.png 512 × 512 auf #17181b                                     (Logo für Google, strukturierte Daten)
   Ausgelesen wird über brand_logo() in inc/config.php – ohne eigene Fassungen gilt das Standard-Logo aus images/.
   ===================================================================== */
declare(strict_types=1);

const BRAND_SIZES = ['sm' => 192, 'lg' => 640];

/** Fassungen erzeugen ($src: 'uploads/x.png') bzw. entfernen ($src: '' oder kein lokales Bild). false = Bild nicht lesbar / GD fehlt */
function brand_build(string $src): bool
{
    $dir = ROOT . '/' . BRAND_DIR;
    if (!preg_match('~^uploads/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif)$~i', $src) || !is_file(ROOT . '/' . $src)) {
        brand_clear();
        return $src === '';
    }
    $file = ROOT . '/' . $src;
    $sig  = $src . '@' . filemtime($file);
    $all  = array_merge(array_keys(BRAND_SIZES), ['og', 'tile']);
    $done = is_file($dir . '/source.txt') && @file_get_contents($dir . '/source.txt') === $sig;
    foreach ($all as $v) $done = $done && is_file($dir . '/logo-' . $v . '.png');
    if ($done) {
        return true;   // unverändert
    }
    if (!function_exists('imagecreatefromstring') || !($dim = @getimagesize($file))) {
        return false;
    }
    // sehr große Bilder (z. B. 9449 × 9449 px) über die größte Fassung laden – sonst reicht der Speicher nicht
    if ((int) $dim[0] * (int) $dim[1] > 36_000_000 && function_exists('pb_img_variants') && ($vs = pb_img_variants($src))) {
        $file = ROOT . '/' . end($vs);
    }
    @ini_set('memory_limit', '1024M');
    $im = @imagecreatefromstring((string) file_get_contents($file));
    if (!$im) {
        return false;
    }
    if (!imageistruecolor($im)) {
        imagepalettetotruecolor($im);
    }
    imagealphablending($im, false);
    imagesavealpha($im, true);
    $im = brand_trim($im);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = true;
    $w = imagesx($im);
    $h = imagesy($im);
    foreach (BRAND_SIZES as $v => $max) {
        $s = min(1, $max / max($w, $h));
        $ok = brand_png(brand_canvas($im, (int) max(1, round($w * $s)), (int) max(1, round($h * $s)), 1.0, null), $dir . '/logo-' . $v . '.png') && $ok;
    }
    $ok = brand_png(brand_canvas($im, 400, 400, .9, null), $dir . '/logo-og.png') && $ok;
    $ok = brand_png(brand_canvas($im, 512, 512, .7, [23, 24, 27]), $dir . '/logo-tile.png') && $ok;
    imagedestroy($im);
    @file_put_contents($dir . '/source.txt', $sig, LOCK_EX);
    return $ok;
}

/** Eigene Fassungen löschen (zurück zum Standard-Logo) */
function brand_clear(): void
{
    foreach (glob(ROOT . '/' . BRAND_DIR . '/*') ?: [] as $f) {
        if (is_file($f)) @unlink($f);
    }
}

/** Ränder abschneiden: durchsichtige Ränder (PNG/WebP); ohne Transparenz Ränder in der Farbe der linken oberen Ecke (z. B. Weiß bei JPG) */
function brand_trim($im)
{
    $w = imagesx($im);
    $h = imagesy($im);
    $corner = imagecolorat($im, 0, 0);
    $alphaBg = (($corner >> 24) & 127) > 100;
    $cr = ($corner >> 16) & 255; $cg = ($corner >> 8) & 255; $cb = $corner & 255;
    $empty = function (int $c) use ($alphaBg, $cr, $cg, $cb): bool {
        if ((($c >> 24) & 127) > 110) return true;   // (fast) durchsichtig
        if ($alphaBg) return false;
        return abs((($c >> 16) & 255) - $cr) + abs((($c >> 8) & 255) - $cg) + abs(($c & 255) - $cb) < 24;
    };
    // grob abtasten (schnell auch bei großen Bildern), dann auf den Pixel genau
    $step = max(1, (int) floor(max($w, $h) / 1200));
    [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
    for ($y = 0; $y < $h; $y += $step) {
        for ($x = 0; $x < $w; $x += $step) {
            if (!$empty(imagecolorat($im, $x, $y))) {
                if ($x < $x0) $x0 = $x;
                if ($x > $x1) $x1 = $x;
                if ($y < $y0) $y0 = $y;
                if ($y > $y1) $y1 = $y;
            }
        }
    }
    if ($x1 < 0) {
        return $im;   // leer oder einfarbig – unverändert
    }
    $x0 = max(0, $x0 - $step); $y0 = max(0, $y0 - $step);
    $x1 = min($w - 1, $x1 + $step); $y1 = min($h - 1, $y1 + $step);
    if ($x0 === 0 && $y0 === 0 && $x1 === $w - 1 && $y1 === $h - 1) {
        return $im;
    }
    $cw = $x1 - $x0 + 1;
    $ch = $y1 - $y0 + 1;
    $out = imagecreatetruecolor($cw, $ch);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopy($out, $im, 0, 0, $x0, $y0, $cw, $ch);
    imagedestroy($im);
    return $out;
}

/** Logo mittig auf eine Fläche $W × $H setzen (Anteil $fill der Fläche, $bg: [r,g,b] oder null = durchsichtig) */
function brand_canvas($im, int $W, int $H, float $fill, ?array $bg)
{
    $out = imagecreatetruecolor($W, $H);
    imagesavealpha($out, true);
    imagealphablending($out, false);
    imagefill($out, 0, 0, $bg ? imagecolorallocate($out, ...$bg) : imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagealphablending($out, $bg !== null);   // auf deckender Fläche überblenden, sonst Transparenz übernehmen
    $w = imagesx($im);
    $h = imagesy($im);
    $s = min($W * $fill / $w, $H * $fill / $h);
    $dw = (int) max(1, round($w * $s));
    $dh = (int) max(1, round($h * $s));
    imagecopyresampled($out, $im, (int) (($W - $dw) / 2), (int) (($H - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
    return $out;
}

function brand_png($im, string $path): bool
{
    $ok = imagepng($im, $path . '.tmp', 9) && @rename($path . '.tmp', $path);
    imagedestroy($im);
    return $ok;
}
