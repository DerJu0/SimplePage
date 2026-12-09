<?php
/* =====================================================================
   SimplePage – Teilen-Vorschau (Open-Graph-Bild 1200 × 630), automatisch für jede Seite und jeden Beitrag
   Aufbau: dunkler Grund mit Punkt-Raster, links Kennung „NAME │ KATEGORIE“,
   großer Titel, Akzentlinie, Beschreibung; rechts Ringe mit Akzentbögen und das Bild der Seite:
     – freigestelltes Bild (PNG mit Transparenz, z. B. Figur) groß, unten angeschnitten
     – normales Foto rund im Ring
     – ohne Bild das Logo auf einer Plakette
   Unten Logo, Name, Slogan und Adresse der Seite; Eck-Marken und Akzentbalken. Farben aus der Akzentfarbe.
   Einstellungen → SEO → „Teilen-Vorschau automatisch gestalten“. Gespeichert in uploads/_og/ (öffentlich, damit die Dienste
   das Bild abrufen können); Name aus dem Inhalt – ändert sich Titel, Text, Bild oder Akzentfarbe, entsteht eine neue Karte.
   Schriften (freie OFL-Lizenz, inc/fonts/): Barlow Condensed (Titel), Barlow (Text), JetBrains Mono (Kennung, Adresse).
   ===================================================================== */
declare(strict_types=1);

const OG_DIR = ROOT . '/uploads/_og';
const OG_FONT = __DIR__ . '/fonts/DejaVuSans-Bold.ttf';        // Rückfall, falls eine der Schriften unten fehlt
const OG_FONT_REG = __DIR__ . '/fonts/DejaVuSans.ttf';
const OG_F_TITLE = __DIR__ . '/fonts/BarlowCondensed-SemiBold.ttf';
const OG_F_TEXT = __DIR__ . '/fonts/Barlow-Regular.ttf';
const OG_F_BOLD = __DIR__ . '/fonts/Barlow-SemiBold.ttf';
const OG_F_MONO = __DIR__ . '/fonts/JetBrainsMono.ttf';
const OG_W = 1200;
const OG_H = 630;
const OG_VERSION = '2';

/** Lokale Datei zu einer Bildadresse (/Ordner/uploads/x.jpg, uploads/x.jpg, images/…) oder null (fremde Adresse) */
function og_local(string $src): ?string
{
    if ($src === '' || preg_match('~^https?://~i', $src)) {
        return null;
    }
    $base = function_exists('url') ? url('') : '/';
    $rel = rawurldecode(ltrim(str_starts_with($src, $base) ? substr($src, strlen($base)) : $src, '/'));
    $rel = (string) preg_replace('~\?.*$~', '', $rel);
    if (str_contains($rel, '..')) {
        return null;
    }
    // hochgeladene Fotos: verkleinerte Fassung reicht (schneller als das 24-MP-Original); PNG bleibt PNG (Transparenz)
    if (preg_match('~^uploads/([^/]+\.(?:jpe?g|png|webp))$~i', $rel, $m)) {
        foreach (['1280', '1600', '1920'] as $w) {
            foreach (preg_match('/\.png$/i', $m[1]) ? ['png', 'webp'] : ['webp', 'jpg'] as $x) {
                if (is_file(ROOT . "/uploads/_sizes/{$m[1]}.$w.$x")) {
                    return ROOT . "/uploads/_sizes/{$m[1]}.$w.$x";
                }
            }
        }
    }
    return is_file(ROOT . '/' . $rel) && preg_match('/\.(jpe?g|png|webp|gif)$/i', $rel) ? ROOT . '/' . $rel : null;
}

/** Schrift mit Rückfall auf DejaVu */
function og_font(string $f, bool $bold = true): string
{
    return is_file($f) ? $f : ($bold || !is_file(OG_FONT_REG) ? OG_FONT : OG_FONT_REG);
}

/** Bild laden (JPEG, PNG, WebP, GIF) */
function og_load(string $src)
{
    $info = @getimagesize($src);
    if (!$info) {
        return false;
    }
    return match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
        IMAGETYPE_PNG  => @imagecreatefrompng($src),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        IMAGETYPE_GIF  => @imagecreatefromgif($src),
        default        => false,
    };
}

/** Freigestellt? (Ecken und Ränder überwiegend durchsichtig) */
function og_is_cutout($img): bool
{
    if (imageistruecolor($img) === false) {
        imagepalettetotruecolor($img);
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $n = 0;
    $t = 0;
    for ($i = 0; $i <= 10; $i++) {
        foreach ([[(int) ($w * $i / 10), 1], [(int) ($w * $i / 10), 1], [1, (int) ($h * $i / 10)], [$w - 2, (int) ($h * $i / 10)]] as [$x, $y]) {
            $a = (imagecolorat($img, min($w - 1, max(0, $x)), min($h - 1, max(0, $y))) >> 24) & 0x7F;
            $n++;
            if ($a > 100) {
                $t++;
            }
        }
    }
    return $t / max(1, $n) > .6;
}

/**
 * Karte erzeugen bzw. aus dem Zwischenspeicher – gibt den Pfad relativ zum Website-Ordner zurück (uploads/_og/….jpg)
 * oder '' (GD bzw. Schrift fehlt).
 * $title Titel · $kicker Kategorie (z. B. „Blog · Technik“; leer = „Seite“) · $image Bildadresse ('' = Logo)
 * $desc Beschreibung (leer = keine) · $path Adresse der Seite ohne Domain (für die Zeile unten, '' = Startseite)
 */
function og_card(string $title, string $kicker = '', string $image = '', string $desc = '', string $path = ''): string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext') || !is_file(OG_FONT)) {
        return '';
    }
    $site = site_name();
    $title = trim((string) preg_replace('/\s+/u', ' ', $title)) ?: $site;
    // Kategorie: leer, gleich dem Titel oder dem Slogan (normale Seiten, Startseite) → „Seite“ bzw. „Startseite“
    $same = fn(string $a, string $b): bool => mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    $kicker = trim($kicker) !== '' && !$same($kicker, $title) && !$same($kicker, (string) cfg('tagline')) ? trim($kicker) : ($path === '' ? 'Startseite' : 'Seite');
    $desc = trim((string) preg_replace('/\s+/u', ' ', strip_tags($desc)));
    $host = (string) (parse_url(site_url(), PHP_URL_HOST) ?: '');
    $addr = $host . ($path !== '' ? '/' . ltrim($path, '/') : '');
    if (mb_strlen($addr) > 46) {
        $addr = mb_substr($addr, 0, 45) . '…';
    }
    $src = og_local($image);
    $key = sha1(implode('|', [OG_VERSION, $title, $kicker, $desc, $addr, $src ? $src . '@' . filemtime($src) : '', cfg('accent'), $site, cfg('tagline'), (string) @filemtime(ROOT . '/' . brand_logo())]));
    $rel = 'uploads/_og/' . substr($key, 0, 24) . '.jpg';
    if (is_file(ROOT . '/' . $rel)) {
        return $rel;
    }
    if (function_exists('ini_set')) @ini_set('memory_limit', '512M');   // auf manchen Webhostings gesperrt
    $W = OG_W;
    $H = OG_H;
    $FT = og_font(OG_F_TITLE);
    $FX = og_font(OG_F_TEXT, false);
    $FB = og_font(OG_F_BOLD);
    $FM = og_font(OG_F_MONO, false);
    $acc = function_exists('hex_rgb') ? hex_rgb((string) cfg('accent')) : [255, 122, 0];

    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    $c = fn(array $rgb, float $a = 1) => imagecolorallocatealpha($im, (int) $rgb[0], (int) $rgb[1], (int) $rgb[2], (int) round(127 * (1 - max(0, min(1, $a)))));

    // Grund: dunkler Verlauf + Punkt-Raster
    for ($y = 0; $y < $H; $y++) {
        $k = $y / $H;
        imageline($im, 0, $y, $W, $y, $c([17 - 7 * $k, 18 - 7 * $k, 23 - 8 * $k]));
    }
    $dot = $c([255, 255, 255], .07);
    for ($y = 18; $y < $H; $y += 26) {
        for ($x = 18; $x < $W; $x += 26) {
            imagefilledellipse($im, $x, $y, 2, 2, $dot);
        }
    }
    // rechts: Schein in Akzentfarbe, Ringe, Akzentbögen, Markierungen
    $gx = 905;
    $gy = 300;
    for ($r = 300; $r > 0; $r -= 6) {
        imagefilledellipse($im, $gx, $gy, $r * 2, $r * 2, $c($acc, .006 + .018 * (1 - $r / 300) ** 2));
    }
    foreach ([150, 225, 300, 380, 470, 570] as $i => $r) {
        imageellipse($im, $gx, $gy, $r * 2, $r * 2, $c([255, 255, 255], .09 - $i * .01));
    }
    imagesetthickness($im, 3);
    imagearc($im, $gx, $gy, 450, 450, 200, 320, $c($acc, .9));
    imagearc($im, $gx, $gy, 600, 600, 20, 70, $c($acc, .55));
    imagesetthickness($im, 1);
    foreach ([0, 90, 180, 270] as $deg) {
        $a = deg2rad($deg);
        imageline($im, (int) ($gx + cos($a) * 290), (int) ($gy + sin($a) * 290), (int) ($gx + cos($a) * 310), (int) ($gy + sin($a) * 310), $c($acc, .8));
    }

    // Bild der Seite
    $img = $src ? og_load($src) : false;
    if ($img && og_is_cutout($img)) {
        // freigestellt (Figur): groß, mittig im Ring, unten angeschnitten
        imagealphablending($img, true);
        $fw = imagesx($img);
        $fh = imagesy($img);
        $th = 600;
        $tw = (int) round($fw * $th / $fh);
        if ($tw > 620) {
            $tw = 620;
            $th = (int) round($fh * $tw / $fw);
        }
        imagecopyresampled($im, $img, $gx - (int) ($tw / 2), $H - $th + 40, 0, 0, $tw, $th, $fw, $fh);
    } elseif ($img) {
        // Foto: quadratisch zugeschnitten (Mitte, etwas nach oben), rund im Ring
        $d = 420;
        $w = imagesx($img);
        $h = imagesy($img);
        $s = min($w, $h);
        $t = imagecreatetruecolor($d, $d);
        imagealphablending($t, false);
        imagesavealpha($t, true);
        imagecopyresampled($t, $img, 0, 0, (int) (($w - $s) / 2), (int) max(0, ($h - $s) * .35), $d, $d, $s, $s);
        $clear = imagecolorallocatealpha($t, 0, 0, 0, 127);
        $r2 = ($d / 2) ** 2;
        for ($y = 0; $y < $d; $y++) {
            for ($x = 0; $x < $d; $x++) {
                if (($x - $d / 2 + .5) ** 2 + ($y - $d / 2 + .5) ** 2 > $r2) {
                    imagesetpixel($t, $x, $y, $clear);
                }
            }
        }
        imagecopy($im, $t, (int) ($gx - $d / 2), (int) ($gy - $d / 2), 0, 0, $d, $d);
        imagedestroy($t);
        imagesetthickness($im, 3);
        imageellipse($im, $gx, $gy, $d + 2, $d + 2, $c($acc, .95));
        imagesetthickness($im, 1);
    } else {
        // ohne Bild: Logo auf dunkler Plakette
        imagefilledellipse($im, $gx, $gy, 270, 270, $c([5, 5, 6], .92));
        imagesetthickness($im, 2);
        imageellipse($im, $gx, $gy, 270, 270, $c($acc, .9));
        imagesetthickness($im, 1);
        if (($lg = @imagecreatefrompng(ROOT . '/' . brand_logo('og')))) {   // Firmenlogo (Einstellungen → Allgemein)
            imagecopyresampled($im, $lg, $gx - 100, $gy - 100, 0, 0, 200, 200, imagesx($lg), imagesy($lg));
            imagedestroy($lg);
        }
    }
    if ($img) {
        imagedestroy($img);
    }
    // links abdunkeln, damit der Text immer lesbar bleibt
    for ($x = 0; $x < 760; $x++) {
        imageline($im, $x, 0, $x, $H, $c([12, 13, 17], $x < 520 ? .82 : .82 * (1 - ($x - 520) / 240)));
    }

    // Text
    $white = $c([244, 245, 248]);
    $txt = function (float $size, int $x, int $y, $col, string $font, string $s, bool $bold = false) use ($im): void {
        imagettftext($im, $size, 0, $x, $y, $col, $font, $s);
        if ($bold) {
            imagettftext($im, $size, 0, $x + 1, $y, $col, $font, $s);
        }
    };
    $width = fn(float $size, string $font, string $s): int => (int) abs(imagettfbbox($size, 0, $font, $s)[2] - imagettfbbox($size, 0, $font, $s)[0]);
    $txt(17, 72, 112, $c($acc), $FM, mb_strtoupper($site) . '  │  ' . mb_strtoupper(mb_substr($kicker, 0, 34)));

    // Titel: so groß wie möglich (Großbuchstaben, schmale Schrift) – groß bis 2 Zeilen, lange Titel kleiner bis 3 Zeilen
    $T = mb_strtoupper($title);
    $maxW = 610;
    $lines = [];
    $fit = false;
    for ($fs = 108; $fs >= 46; $fs -= 4) {
        $lines = og_wrap($T, $fs, $maxW, $FT);
        if (count($lines) <= ($fs > 64 ? 2 : 3)) {
            $fit = true;
            break;
        }
    }
    if ($fit && count($lines) === 2 && $desc !== '' && $fs > 88) {   // Platz für 2 Zeilen Beschreibung lassen
        $fs = 88;
        $lines = og_wrap($T, $fs, $maxW, $FT);
    }
    if (!$fit) {
        $fs = 46;
        $lines = array_slice($lines, 0, 3);
        $lines[2] = og_cut($lines[2], $fs, $maxW, $FT, true);
    }
    $y = 132;
    foreach ($lines as $l) {
        $y += (int) round($fs * .98);
        $txt($fs, 68, $y, $white, $FT, $l, true);
        $y += (int) round($fs * .14);   // Platz für Umlaut-Punkte (Ä, Ö, Ü) der nächsten Zeile
    }
    imagefilledrectangle($im, 72, $y + 24, 72 + 120, $y + 30, $c($acc));

    // Beschreibung: höchstens 2 Zeilen, so viele wie über dem Fuß Platz haben (letzte Grundlinie bei höchstens 482 px)
    if ($desc !== '') {
        $dl = og_wrap($desc, 25, 580, $FX);
        $max = max(0, min(2, (int) floor((482 - ($y + 78)) / 40) + 1));
        if (count($dl) > $max && $max > 0) {
            $dl = array_slice($dl, 0, $max);
            $dl[$max - 1] = og_cut($dl[$max - 1], 25, 580, $FX, true);
        }
        foreach (array_slice($dl, 0, $max) as $i => $l) {
            $txt(25, 72, $y + 78 + $i * 40, $c([190, 194, 204]), $FX, $l);
        }
    }

    // Fuß: Logo, Name + Slogan, Adresse
    imagefilledrectangle($im, 72, $H - 118, 132, $H - 58, $c([5, 5, 6]));
    imagerectangle($im, 72, $H - 118, 132, $H - 58, $c($acc, .9));
    if (($lg = @imagecreatefrompng(ROOT . '/' . brand_logo()))) {   // ins 60er-Quadrat eingepasst (max. 46 px), mittig
        $ls = min(46 / imagesx($lg), 46 / imagesy($lg));
        $lw = (int) max(1, round(imagesx($lg) * $ls));
        $lh = (int) max(1, round(imagesy($lg) * $ls));
        imagecopyresampled($im, $lg, 102 - intdiv($lw, 2), $H - 88 - intdiv($lh, 2), 0, 0, $lw, $lh, imagesx($lg), imagesy($lg));
        imagedestroy($lg);
    }
    $txt(20, 150, $H - 92, $white, $FB, mb_strtoupper($site));
    $tag = trim((string) cfg('tagline'));
    if ($tag !== '') {
        $txt(16, 150, $H - 66, $c([150, 154, 165]), $FX, $tag);
    }
    $ax = max(360, 150 + ($tag !== '' ? $width(16, $FX, $tag) : 0) + 28);
    $txt(15, $ax, $H - 66, $c($acc), $FM, $addr);

    // Eck-Marken, Kennung oben rechts, Akzentbalken unten
    imagesetthickness($im, 3);
    $k = $c($acc);
    foreach ([[24, 24, 1, 1], [$W - 24, 24, -1, 1], [24, $H - 24, 1, -1], [$W - 24, $H - 24, -1, -1]] as [$x, $yy, $dx, $dy]) {
        imageline($im, $x, $yy, $x + 34 * $dx, $yy, $k);
        imageline($im, $x, $yy, $x, $yy + 34 * $dy, $k);
    }
    imagesetthickness($im, 1);
    $code = site_initials() . ' // ' . mb_strtoupper($path === '' ? 'START' : mb_substr(basename($path), 0, 22));
    $txt(12, $W - 66 - $width(12, $FM, $code), 52, $c([255, 255, 255], .45), $FM, $code);
    imagefilledrectangle($im, 0, $H - 6, $W, $H, $c($acc));

    if (!is_dir(OG_DIR)) {
        @mkdir(OG_DIR, 0775, true);
    }
    $tmp = ROOT . '/' . $rel . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = imagejpeg($im, $tmp, 88);
    imagedestroy($im);
    if (!$ok || !@rename($tmp, ROOT . '/' . $rel)) {
        @unlink($tmp);
        return '';
    }
    return $rel;
}

/**
 * Öffentliche Kopie eines geschützten Bildes für Teilen-Vorschauen (Bildschutz, inc/imgguard.php): Facebook, WhatsApp,
 * Discord & Co. holen og:image ohne Cookie – statt einer Ausnahme per Kennung (fälschbar) bekommen sie diese Kopie.
 * $rel: uploads/x.jpg → uploads/_og/p-….jpg (höchstens 1200 px breit, JPEG) oder '' (GD fehlt, Bild nicht lesbar)
 */
function og_copy(string $rel): string
{
    $src = og_local($rel);
    if (!$src || !function_exists('imagecreatetruecolor')) {
        return '';
    }
    $out = 'uploads/_og/p-' . substr(sha1(OG_VERSION . '|' . $src . '@' . filemtime($src)), 0, 24) . '.jpg';
    if (is_file(ROOT . '/' . $out)) {
        return $out;
    }
    if (function_exists('ini_set')) @ini_set('memory_limit', '512M');   // auf manchen Webhostings gesperrt
    $img = og_load($src);
    if (!$img) {
        return '';
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $tw = min(OG_W, $w);
    $th = max(1, (int) round($h * $tw / $w));
    $t = imagecreatetruecolor($tw, $th);
    imagefill($t, 0, 0, imagecolorallocate($t, 255, 255, 255));   // PNG mit Transparenz: weißer Grund statt Schwarz
    imagecopyresampled($t, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
    imagedestroy($img);
    if (!is_dir(OG_DIR)) {
        @mkdir(OG_DIR, 0775, true);
    }
    $tmp = ROOT . '/' . $out . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = imagejpeg($t, $tmp, 85);
    imagedestroy($t);
    if (!$ok || !@rename($tmp, ROOT . '/' . $out)) {
        @unlink($tmp);
        return '';
    }
    return $out;
}

/** Text in Zeilen umbrechen, die höchstens $maxW Pixel breit sind */
function og_wrap(string $text, float $fs, int $maxW, string $font = OG_FONT): array
{
    $words = explode(' ', $text);
    $lines = [];
    $cur = '';
    foreach ($words as $w) {
        $try = $cur === '' ? $w : $cur . ' ' . $w;
        $b = imagettfbbox($fs, 0, $font, $try);
        if (abs($b[2] - $b[0]) <= $maxW || $cur === '') {
            $cur = $try;
        } else {
            $lines[] = $cur;
            $cur = $w;
        }
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    return $lines;
}

/** Zeile auf $maxW kürzen (mit „…“); $force: „…“ auch anhängen, wenn sie schon passt (es folgt gekürzter Text) */
function og_cut(string $s, float $fs, int $maxW, string $font, bool $force = false): string
{
    $s = rtrim($s, ' …');
    $b = imagettfbbox($fs, 0, $font, $s . ($force ? ' …' : ''));
    if (abs($b[2] - $b[0]) <= $maxW) {
        return $s . ($force ? ' …' : '');
    }
    // am Wortende kürzen; nur ein einzelnes zu langes Wort wird zeichenweise gekürzt
    while (str_contains($s, ' ')) {
        $s = rtrim(mb_substr($s, 0, (int) mb_strrpos($s, ' ')), ' ,;:–-');
        $b = imagettfbbox($fs, 0, $font, $s . ' …');
        if (abs($b[2] - $b[0]) <= $maxW) {
            return $s . ' …';
        }
    }
    while (mb_strlen($s) > 1) {
        $s = mb_substr($s, 0, -1);
        $b = imagettfbbox($fs, 0, $font, $s . '…');
        if (abs($b[2] - $b[0]) <= $maxW) {
            break;
        }
    }
    return $s . '…';
}

/** Alte Karten aufräumen (älter als 180 Tage – werden bei Bedarf neu erzeugt) */
function og_prune(): int
{
    $n = 0;
    foreach (glob(OG_DIR . '/*.jpg') ?: [] as $f) {
        if (filemtime($f) < time() - 180 * 86400 && @unlink($f)) {
            $n++;
        }
    }
    return $n;
}
