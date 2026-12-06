<?php
/* =====================================================================
   SimplePage – Fehlerseiten (Ordner error/)
   Eine Vorlage für alle Codes: 400, 401, 403, 404, 405, 408, 410, 429, 500, 502, 503, 504.
   - funktioniert ohne Datenbank (wichtig für 500/503) – Akzentfarbe, Hell/Dunkel und Navigation
     kommen nur dazu, wenn die Website-Funktionen schon geladen sind (Aufruf über den Router)
   - wird genutzt vom Router (index.php: 404, 500 bei Absturz), von .htaccess (gesperrte Ordner → 403)
     und von Apache selbst (ErrorDocument – Block wird automatisch mit dem richtigen Pfad geschrieben)
   - error/<code>.php ruft nur sp_error_page(<code>) auf
   ===================================================================== */
declare(strict_types=1);

const SP_ERRORS = [
    400 => ['Ungültige Anfrage',             'Diese Anfrage konnten wir nicht verstehen.',                        'Prüfe die Adresse oder versuche es noch einmal.'],
    401 => ['Anmeldung erforderlich',        'Für diesen Bereich musst du angemeldet sein.',                      'Melde dich an und versuche es dann erneut.'],
    403 => ['Kein Zutritt',                  'Dieser Bereich ist nicht öffentlich.',                              'Falls du hier etwas erwartet hast, schreib uns.'],
    404 => ['Diesen Moment gibt es nicht',   'Die Seite wurde verschoben oder existiert nicht mehr.',             'Vielleicht findest du über die Startseite, was du suchst.'],
    405 => ['Aktion nicht erlaubt',          'Diese Art von Anfrage ist hier nicht möglich.',                     'Geh zurück und versuche es über die Seite selbst.'],
    408 => ['Zeit abgelaufen',               'Die Anfrage hat zu lange gedauert.',                                'Lade die Seite einfach neu.'],
    410 => ['Diese Seite gibt es nicht mehr', 'Der Inhalt wurde dauerhaft entfernt.',                             'Auf der Startseite findest du alles Aktuelle.'],
    429 => ['Kurz durchatmen',               'Es kamen zu viele Anfragen in kurzer Zeit.',                        'Warte einen Moment und versuche es dann erneut.'],
    500 => ['Da ist etwas schiefgelaufen',   'Auf unserer Seite ist ein Fehler aufgetreten – nicht bei dir.',     'Wir kümmern uns darum. Versuche es gleich noch einmal.'],
    502 => ['Verbindung gestört',            'Ein Dienst im Hintergrund hat nicht richtig geantwortet.',          'Versuche es in ein paar Augenblicken erneut.'],
    503 => ['Gleich wieder da',              'Die Website wird gerade gewartet oder ist kurz ausgelastet.',       'Schau in ein paar Minuten wieder vorbei.'],
    504 => ['Zeit abgelaufen',               'Ein Dienst im Hintergrund hat zu lange gebraucht.',                 'Lade die Seite in einem Moment neu.'],
];

/** „Bald wieder da“: Startseite steht im Pagebuilder auf Entwurf (bzw. ist geplant) → Status 503 (vorübergehend, Google wartet) */
function sp_soon_page(): void
{
    sp_error_page(503, null, true);
}

/** Wartungsmodus (Einstellungen → Design → Wartungsmodus): Besucher sehen nur diese Seite (503), Texte frei */
function sp_maint_page(): void
{
    sp_error_page(503, null, false, true);
}

/** Fehlerseite ausgeben und beenden. $ref: Kennung für den Fehlerbericht (bei 500); $soon: Wartungs-Variante „Bald wieder da“; $maint: Wartungsmodus */
function sp_error_page(int $code, ?string $ref = null, bool $soon = false, bool $maint = false): void
{
    if (!isset(SP_ERRORS[$code])) {
        $code = $code >= 500 ? 500 : 404;
    }
    // Live-Zugriffe (inc/live.php): Apache-Fehlerseiten ohne Router und Abstürze zeichnen selbst auf
    // (bei einem Absturz läuft der Shutdown des Routers evtl. nicht mehr weiter)
    if (empty($GLOBALS['SP_LIVE_DONE']) && (!defined('SP_ROUTER') || $code >= 500)) {
        try {
            if (!defined('ROOT')) {
                defined('SP_NO_SESSION') || define('SP_NO_SESSION', true);
                require_once __DIR__ . '/../inc/config.php';
            }
            require_once ROOT . '/inc/live.php';
            $GLOBALS['SP_LIVE_DONE'] = true;
            live_log('error', $code, $maint ? 'Wartungsmodus' : ($soon ? 'Startseite im Entwurf' : ($ref ? 'Fehlerkennung ' . $ref : '')));
        } catch (Throwable $e) {
            error_log('SimplePage Live-Zugriffe (Fehlerseite): ' . $e->getMessage());
        }
    }
    [$title, $text, $hint] = SP_ERRORS[$code];
    if ($soon) {
        [$title, $text, $hint] = ['Wir sind bald wieder für Sie da', 'Unsere Website wird gerade überarbeitet.', 'Schauen Sie bald wieder vorbei – bis dahin erreichen Sie uns auf Instagram oder per E-Mail.'];
    }
    // 404: eigene Texte und Animation aus Einstellungen → Design (nur, wenn die Website-Funktionen schon geladen sind)
    if ($code === 404 && function_exists('cfg')) {
        try {
            if (trim((string) cfg('err404Title')) !== '') $title = trim((string) cfg('err404Title'));
            if (trim((string) cfg('err404Text')) !== '') { $text = trim((string) cfg('err404Text')); $hint = ''; }
        } catch (Throwable $e) { /* Standard */ }
    }
    // Wartungsmodus: Texte aus den Einstellungen
    $mt = ['title' => 'Wartung', 'text' => 'Wir arbeiten gerade an der Website. Gleich sind wir wieder für dich da.', 'until' => '', 'band' => true];
    if ($maint && function_exists('cfg')) {
        try {
            $mt = ['title' => trim((string) cfg('maintTitle')) ?: $mt['title'], 'text' => trim((string) cfg('maintText')) ?: $mt['text'], 'until' => trim((string) cfg('maintUntil')), 'band' => (bool) cfg('maintBand')];
        } catch (Throwable $e) { /* Standard */ }
    }

    // Basis-Pfad: beim direkten Aufruf (error/404.php über Apache) liegt das Skript eine Ebene tiefer
    if (!defined('BASE')) {
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        define('BASE', basename($dir) === 'error' ? rtrim(dirname($dir), '/') : $dir);
    }
    $root = dirname(__DIR__);
    $u = function (string $p): string {   // wie url() – auch ohne geladene Website-Funktionen
        $p = ltrim($p, '/');
        return (BASE === '' ? '' : implode('/', array_map('rawurlencode', explode('/', BASE)))) . '/' . $p;
    };
    $a = function (string $p) use ($u, $root): string {
        return $u($p) . (is_file($root . '/' . $p) ? '?v=' . filemtime($root . '/' . $p) : '');
    };
    $h = fn(?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // Halb fertige Ausgabe (z. B. Absturz mitten in der Seite) verwerfen
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        if ($code === 503) header('Retry-After: ' . ($soon ? '3600' : '600'));
        if ($code === 429) header('Retry-After: 60');
    }

    // Akzentfarbe/Standard-Darstellung nur, wenn die Einstellungen ohnehin geladen sind (kein Datenbank-Zugriff erzwingen)
    $accent = '';
    $theme = 'system';
    $mail = '';
    $insta = '';
    $site = defined('SITE_NAME') ? SITE_NAME : 'SimplePage';
    $tagline = '';
    if (($code < 500 || $soon || $maint) && function_exists('accent_css') && function_exists('cfg')) {
        try {
            $accent = accent_css();
            $theme = (string) (cfg('theme') ?: 'system');
            $mail = (string) (cfg('mailTo') ?: $mail);
            $insta = (string) (cfg('instagram') ?: $insta);
            $site = function_exists('site_name') ? site_name() : $site;
            $tagline = (string) cfg('tagline');
        } catch (Throwable $e) {
            $accent = '';
        }
    }
    $path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (BASE !== '' && str_starts_with($path, BASE)) {
        $path = substr($path, strlen(BASE)) ?: '/';   // Adresse ohne Projektordner anzeigen
    }
    $digits = str_split((string) $code);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $maint ? $h($mt['title']) : ($soon ? '' : $code . ' – ') . $h($title) ?> | <?= $h($site) ?></title>
    <meta name="theme-color" content="#e6e7ea" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0d0e10" media="(prefers-color-scheme: dark)">
    <?php if (is_file($root . '/images/favicon.ico')): ?><link rel="icon" type="image/x-icon" sizes="any" href="<?= $h($a('images/favicon.ico')) ?>"><?php endif; ?>
    <?php if (is_file($root . '/images/apple-touch-icon.png')): ?><link rel="apple-touch-icon" sizes="180x180" href="<?= $h($a('images/apple-touch-icon.png')) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= $h($a('assets/css/site.css')) ?>">
    <style><?= $accent ?>
        .sp-err-wrap { min-height: 100vh; display: flex; flex-direction: column; gap: 14px; padding: 14px; max-width: 1180px; margin: 0 auto; box-sizing: border-box; }
        .sp-err-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 14px; }
        .sp-err-brand { display: inline-flex; align-items: center; gap: 10px; text-decoration: none; color: var(--sp-ink); }
        .sp-err-logo img { width: 30px; height: 30px; object-fit: contain; }   /* echtes Logo (images/logo-96.png) */
        .sp-err-logo { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 11px; background: #050506; color: var(--sp-on-accent, #131417);
            font-family: var(--sp-font-wide); font-weight: 700; font-size: 15px; letter-spacing: .04em; box-shadow: 0 0 0 4px var(--sp-black, #17181b); }
        .sp-err-brand b { font-family: var(--sp-font-wide); font-size: 14px; letter-spacing: .16em; }
        /* Text links, Ausrufezeichen aus Punkten rechts daneben sichtbar (Handy: Zeichen oben, Text darunter) */
        .sp-bg { --cx: 75% !important; --cy: 52% !important; }
        .sp-err-main { flex: 1; display: flex; flex-direction: row; align-items: center; justify-content: flex-start; }
        .sp-err-main .notfound { width: 50%; min-width: 440px; max-width: 600px; margin: 0; box-sizing: border-box; }
        @media (max-width: 900px) {
            .sp-bg { --cx: 50% !important; --cy: 30% !important; }
            .sp-err-main { align-items: flex-end; justify-content: center; padding-top: 42vh; }
            .sp-err-main .notfound { width: 100%; min-width: 0; max-width: none; }
        }
        .sp-err-path { font-family: var(--sp-font-mono); font-size: 12px; color: var(--sp-mute); word-break: break-all; padding: 6px 12px; border: 1px dashed var(--sp-line); border-radius: 10px; }
        .sp-err-foot { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; padding: 4px 6px 10px; font-family: var(--sp-font-mono); font-size: 11px; letter-spacing: .12em; text-transform: uppercase; color: var(--sp-mute); }
        /* 404 „Glitch“: Ziffern und Überschrift flackern in Abständen mit Farbversatz */
        .fx-glitch .code, .fx-glitch #err-title { animation: sp-err-glitch 3.2s steps(1) infinite; }
        .fx-glitch #err-title { animation-delay: .35s; }
        @keyframes sp-err-glitch {
            0%, 72%, 100% { clip-path: none; transform: none; text-shadow: none; }
            74% { clip-path: inset(12% 0 64% 0); transform: translateX(-10px); text-shadow: -3px 0 #ff2a5f, 3px 0 #22e1ff; }
            77% { clip-path: inset(58% 0 10% 0); transform: translateX(8px); }
            80% { clip-path: inset(30% 0 42% 0); transform: translateX(-4px); }
            83% { clip-path: none; transform: translateX(2px); text-shadow: -1px 0 #ff2a5f, 1px 0 #22e1ff; }
            86% { transform: none; text-shadow: none; }
        }
        .fx-glitch .sp-err-sig { display: block; margin: -4px 0 8px; font: 700 11px/1 var(--sp-font-mono); letter-spacing: .3em; color: var(--sp-accent-ink); }
        /* 404 „Zielerfassung“: Fadenkreuz sucht über die Seite, findet nichts */
        .fx-target .sp-err-wrap { position: relative; z-index: 2; }
        .sp-err-seek { position: fixed; z-index: 1; width: 84px; height: 84px; margin: -42px 0 0 -42px; border: 1.5px solid rgb(var(--sp-accent-rgb)); border-radius: 50%; pointer-events: none; animation: sp-seek 7s ease-in-out infinite; }
        .sp-err-seek::before, .sp-err-seek::after { content: ""; position: absolute; background: rgb(var(--sp-accent-rgb)); }
        .sp-err-seek::before { left: 50%; top: -16px; bottom: -16px; width: 1px; } .sp-err-seek::after { top: 50%; left: -16px; right: -16px; height: 1px; }
        .sp-err-seek b { position: absolute; left: 96px; top: 18px; font: 700 10px/1.4 var(--sp-font-mono); letter-spacing: .14em; color: var(--sp-accent-ink); white-space: nowrap; }
        @keyframes sp-seek { 0% { left: 18%; top: 22%; } 25% { left: 78%; top: 18%; } 50% { left: 66%; top: 70%; } 75% { left: 24%; top: 66%; } 100% { left: 18%; top: 22%; } }
        /* Wartungsmodus */
        .sp-maint .notfound { text-align: center; position: relative; overflow: hidden; padding-top: 58px; }
        .sp-maint-band { position: absolute; left: -10%; right: -10%; top: 16px; height: 22px; transform: rotate(-1.5deg); background: repeating-linear-gradient(135deg, var(--sp-accent) 0 16px, #111 16px 32px); }
        .sp-maint-until { display: inline-block; margin-top: 4px; font: 700 11px/1.4 var(--sp-font-mono); letter-spacing: .16em; text-transform: uppercase; color: var(--sp-mute); }
        .sp-maint-bar { width: min(260px, 70%); height: 6px; margin: 16px auto 0; border-radius: 3px; background: var(--sp-panel-3); overflow: hidden; }
        .sp-maint-bar i { display: block; height: 100%; width: 40%; background: var(--sp-accent); animation: sp-work 2.4s ease-in-out infinite alternate; }
        @keyframes sp-work { from { width: 18%; } to { width: 86%; } }
        @media (prefers-reduced-motion: reduce) { .fx-glitch .code, .fx-glitch #err-title, .sp-err-seek, .sp-maint-bar i { animation: none; } }
    </style>
    <script>
    (function(){var d=document.documentElement,t=null,def=<?= json_encode($theme) ?>;d.classList.add('js');try{t=localStorage.getItem('theme')}catch(e){}
    if(t==='dark'||(!t&&(def==='dark'||(def==='system'&&matchMedia('(prefers-color-scheme: dark)').matches))))d.classList.add('dark');})();
    </script>
    <script defer src="<?= $h($a('assets/js/animation.js')) ?>"></script>
</head>
<body class="ae<?= $maint ? ' sp-maint' : '' ?>" data-site-label="<?= $h(mb_strtoupper($site)) ?>" data-site-initials="<?= $h(function_exists('site_initials') ? site_initials() : 'SP') ?>" data-bg="<?= $soon || $maint ? 'camera' : 'alert' ?>" data-bg-intro="fly" data-bg-follow="1">
<div class="sp-err-wrap">
    <header class="panel sp-err-top">
        <a class="sp-err-brand" href="<?= $h($u('')) ?>" aria-label="<?= $h($site) ?> – Startseite"><span class="sp-err-logo"><img src="<?= $h($a(function_exists('brand_logo') ? brand_logo() : 'images/logo-96.png')) ?>" alt="" width="96" height="42"></span><b><?= $h($site) ?></b></a>
        <span class="tag"><?= $maint ? 'WARTUNG' : ($soon ? 'BALD ZURÜCK' : 'FEHLER ' . $code) ?></span>
    </header>
    <main class="sp-err-main">
        <?php if ($maint): ?>
        <section class="panel notfound" aria-labelledby="err-title">
            <?php if ($mt['band']): ?><span class="sp-maint-band" aria-hidden="true"></span><?php endif; ?>
            <span class="tag">Wartungsmodus</span>
            <h1 class="display" id="err-title" style="text-align:center"><?= $h($mt['title']) ?></h1>
            <p class="muted"><?= $h($mt['text']) ?></p>
            <?php if ($mt['until'] !== ''): ?><span class="sp-maint-until">Voraussichtlich zurück: <?= $h($mt['until']) ?></span><?php endif; ?>
            <?php if ($mt['band']): ?><div class="sp-maint-bar" aria-hidden="true"><i></i></div><?php endif; ?>
            <div class="btn-row" style="justify-content:center;margin-top:16px">
                <?php if ($insta !== ''): ?><a class="btn btn-primary" href="<?= $h($insta) ?>" target="_blank" rel="noopener"><span>Instagram</span></a><?php endif; ?>
                <?php if ($mail !== ''): ?><a class="btn btn-silver" href="mailto:<?= $h($mail) ?>"><span><?= $h($mail) ?></span></a><?php endif; ?>
            </div>
        </section>
    </main>
    <footer class="sp-err-foot"><span><?= date('Y') ?> © <?= $h($site) ?></span><span><?= $h($tagline) ?></span></footer>
</div>
</body>
</html>
<?php
            exit;
        endif; ?>
        <section class="panel notfound" aria-labelledby="err-title">
            <span class="tag"><?= $soon ? 'Wartung' : 'Fehler ' . $code ?></span>
            <?php if ($soon): ?>
            <h1 class="display" id="err-title" style="text-align:center">Bald wieder <em>für Sie da</em></h1>
            <p class="muted"><?= $h($text) ?><br><?= $h($hint) ?></p>
            <div class="btn-row" style="justify-content:center">
                <?php if ($insta !== ''): ?><a class="btn btn-primary" href="<?= $h($insta) ?>" target="_blank" rel="noopener"><span>Instagram</span></a><?php endif; ?>
                <?php if ($mail !== ''): ?><a class="btn btn-silver" href="mailto:<?= $h($mail) ?>"><span><?= $h($mail) ?></span></a><?php endif; ?>
            </div>
        </section>
    </main>
    <footer class="sp-err-foot"><span><?= date('Y') ?> © <?= $h($site) ?></span><span><?= $h($tagline) ?></span></footer>
</div>
</body>
</html>
<?php
            exit;
            endif; ?>
            <div class="code" aria-hidden="true"><?= $h($digits[0]) ?><span><?= $h($digits[1] ?? '') ?></span><?= $h($digits[2] ?? '') ?></div>
            <h1 class="h2" id="err-title"><?= $h($title) ?></h1>
            <p class="muted"><?= $h($text) ?><?= $hint !== '' ? '<br>' . $h($hint) : '' ?></p>
            <?php if (in_array($code, [404, 410], true) && $path !== '/'): ?><span class="sp-err-path"><?= $h($path) ?></span><?php endif; ?>
            <?php if ($ref): ?><span class="sp-err-path">Fehler-Kennung: <?= $h($ref) ?></span><?php endif; ?>
            <div class="btn-row" style="justify-content:center">
                <a class="btn btn-primary" href="<?= $h($u('')) ?>"><span>Zur Startseite</span></a>
                <?php if ($code === 401): ?><a class="btn btn-silver" href="<?= $h($u('verwaltung/')) ?>"><span>Zur Anmeldung</span></a><?php endif; ?>
                <?php if (in_array($code, [408, 429, 500, 502, 503, 504], true) && $method === 'GET'): ?><a class="btn btn-silver" href="" onclick="location.reload();return false"><span>Neu laden</span></a><?php endif; ?>
                <a class="btn btn-ghost" href="javascript:history.back()"><span>Zurück</span></a>
                <?php if (in_array($code, [403, 404, 410, 500], true)): ?><a class="btn btn-ghost" href="<?= $h($u('kontakt')) ?>"><span>Kontakt</span></a><?php endif; ?>
            </div>
        </section>
    </main>
    <footer class="sp-err-foot"><span><?= date('Y') ?> © <?= $h($site) ?></span><span><?= $h($tagline) ?></span></footer>
</div>
</body>
</html>
<?php
    exit;
}

// Direkter Aufruf dieser Vorlage → wie „nicht gefunden“ behandeln
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    sp_error_page(404);
}
