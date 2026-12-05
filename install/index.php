<?php
/* =====================================================================
   SimplePage – Einrichtungsassistent
   Läuft nur, solange SimplePage nicht eingerichtet ist (keine .env mit DB_NAME).
   Schritte: Voraussetzungen → Datenbank → Website → Administrator → (E-Mail) → Fertig.
   Am Ende: .env schreiben (mit eigenem Verschlüsselungsschlüssel), Tabellen anlegen,
   Administrator anlegen, Grundeinstellungen und Startseiten speichern.
   Danach sperrt sich der Assistent selbst (sp_installed()).
   ===================================================================== */
declare(strict_types=1);

define('BASE', rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/'));
require __DIR__ . '/../inc/config.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

const SP_MIN_PHP = '8.1.0';
$S = &$_SESSION['sp_install'];
$S = is_array($S) ? $S : ['step' => 'check'];
// Sitzung von einer früheren (inzwischen entfernten) Einrichtung: von vorn beginnen
if (!sp_installed() && in_array($S['step'] ?? '', ['done', 'locked', 'run'], true)) {
    $S = ['step' => 'check'];
}
$error = '';

/* ---------- Bereits eingerichtet? ---------- */
// Sonderfall: .env musste von Hand hochgeladen werden → Abschluss in derselben Sitzung (Kennwort aus der .env muss passen)
$resume = sp_installed() && ((!empty($S['token']) && hash_equals((string) $S['token'], (string) env('SP_INSTALL_TOKEN', ''))) || ($S['step'] ?? '') === 'done');
if (sp_installed() && !$resume) {
    install_page('Bereits eingerichtet', function () {
        echo '<h1 class="h2">SimplePage ist eingerichtet</h1>'
            . '<p class="muted">Der Einrichtungsassistent ist gesperrt, weil schon eine Konfiguration (.env) vorhanden ist.</p>'
            . '<a class="btn btn-primary" href="' . e(url('verwaltung/')) . '"><span>Zur Verwaltung</span></a>';
    });
    exit;
}

/* ---------- Hilfsfunktionen ---------- */
function install_csrf_ok(): bool
{
    return is_string($_POST['csrf'] ?? null) && hash_equals(csrf_token(), $_POST['csrf']);
}

/** Verbindung mit den eingegebenen Daten testen; legt die Datenbank auf Wunsch an. Gibt '' oder eine Fehlermeldung zurück. */
function install_db_test(array $db, bool $create): string
{
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']), $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        if ($create) {
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        $pdo->exec('USE `' . str_replace('`', '', $db['name']) . '`');
        $v = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $users = 0;
        try {
            $users = (int) $pdo->query('SELECT COUNT(*) FROM sp_users')->fetchColumn();
        } catch (Throwable $e) { /* Tabelle gibt es noch nicht – gut */ }
        if ($users > 0) {
            return 'In dieser Datenbank ist bereits eine SimplePage mit Zugängen eingerichtet. Bitte eine leere Datenbank wählen.';
        }
        return preg_match('/^(\d+)\./', $v, $m) && (int) $m[1] < 5 ? 'Die Datenbank ist zu alt (' . $v . ').' : '';
    } catch (Throwable $e) {
        $m = $e->getMessage();
        return str_contains($m, '1045') ? 'Benutzername oder Passwort der Datenbank stimmen nicht.'
            : (str_contains($m, '1049') ? 'Die Datenbank „' . $db['name'] . '“ gibt es nicht. Häkchen „Datenbank anlegen“ setzen oder im Hosting-Panel anlegen.'
            : (str_contains($m, '2002') ? 'Der Datenbank-Server ist nicht erreichbar (Host/Port prüfen).'
            : (str_contains($m, '1044') ? 'Der Datenbank-Benutzer darf diese Datenbank nicht verwenden bzw. anlegen.' : 'Verbindung fehlgeschlagen: ' . $m)));
    }
}

/** Wert für die .env (in Anführungszeichen, wenn nötig) */
function env_val(string $v): string
{
    if ($v === '' || preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $v)) {
        return $v;
    }
    return '"' . str_replace('"', '', $v) . '"';
}

function install_env(array $S): string
{
    $db = $S['db'];
    $mail = $S['mail'] ?? [];
    $lines = [
        '# SimplePage – Konfiguration (vom Einrichtungsassistenten erstellt am ' . date('d.m.Y H:i') . ')',
        '# Diese Datei NIE veröffentlichen (enthält Datenbank-Zugang und Schlüssel). Sicher aufbewahren!',
        '',
        '# Datenbank',
        'DB_HOST=' . env_val($db['host']),
        'DB_PORT=' . (int) $db['port'],
        'DB_NAME=' . env_val($db['name']),
        'DB_USER=' . env_val($db['user']),
        'DB_PASS=' . env_val($db['pass']),
        '',
        '# Website (Vorgaben – Name und Adresse lassen sich in der Verwaltung ändern)',
        'SITE_NAME=' . env_val($S['site']['name']),
        'SITE_URL=' . env_val($S['site']['url']),
        '',
        '# Schlüssel für die Verschlüsselung der Inhalte in der Datenbank – OHNE IHN SIND DIE DATEN VERLOREN',
        'ENC_KEY=' . $S['encKey'],
        '',
        '# E-Mail-Versand (SMTP) – leer = PHP mail()',
        'MAIL_HOST=' . env_val((string) ($mail['host'] ?? '')),
        'MAIL_PORT=' . env_val((string) ($mail['port'] ?? '587')),
        'MAIL_USER=' . env_val((string) ($mail['user'] ?? '')),
        'MAIL_PASS=' . env_val((string) ($mail['pass'] ?? '')),
        'MAIL_FROM=' . env_val((string) ($mail['from'] ?? '')),
        '',
        '# HTTPS erzwingen (außer auf localhost). Nur ohne SSL-Zertifikat auf 0 setzen.',
        'FORCE_HTTPS=' . ($S['site']['https'] ? '1' : '0'),
        '',
        '# nur für den Abschluss der Einrichtung – kann danach gelöscht werden',
        'SP_INSTALL_TOKEN=' . $S['token'],
        '',
    ];
    return implode("\n", $lines);
}

/** Startseiten (nur Bausteine, Inhalte frei änderbar) */
function install_pages(string $name, string $mail): array
{
    $b = fn(string $type, array $data) => ['type' => $type, 'data' => $data];
    return [
        ['slug' => 'startseite', 'title' => 'Startseite', 'status' => 'published', 'menu' => true, 'menuLabel' => 'Startseite', 'menuIcon' => 'home', 'menuOrder' => 1,
            'blocks' => [
                $b('hero', ['tag' => 'WILLKOMMEN', 'title' => 'Willkommen bei', 'accent' => $name,
                    'text' => 'Diese Seite wurde mit SimplePage erstellt. Ändere Texte, Bilder und Bausteine im Pagebuilder.',
                    'btn1_label' => 'Kontakt aufnehmen', 'btn1_url' => 'kontakt', 'btn2_label' => '', 'btn2_url' => '']),
                $b('features', ['kicker' => 'Was dich erwartet', 'title' => 'Das bieten wir', 'columns' => '3', 'items' => [
                    ['icon' => 'star', 'title' => 'Leistung eins', 'text' => 'Kurze Beschreibung – im Pagebuilder änderbar.'],
                    ['icon' => 'bolt', 'title' => 'Leistung zwei', 'text' => 'Kurze Beschreibung – im Pagebuilder änderbar.'],
                    ['icon' => 'layers', 'title' => 'Leistung drei', 'text' => 'Kurze Beschreibung – im Pagebuilder änderbar.'],
                ]]),
                $b('cta', ['kicker' => 'Interesse?', 'title' => 'Lass uns sprechen', 'text' => 'Schreib uns einfach eine Nachricht.', 'btn_label' => 'Kontakt aufnehmen', 'btn_url' => 'kontakt']),
            ]],
        ['slug' => 'kontakt', 'title' => 'Kontakt', 'status' => 'published', 'menu' => true, 'menuLabel' => 'Kontakt', 'menuIcon' => 'mail', 'menuOrder' => 9,
            'showHead' => true, 'headTitle' => 'Kontakt', 'headText' => 'Wir freuen uns auf deine Nachricht.',
            'blocks' => [$b('contact', ['title' => 'Nachricht senden', 'intro' => '', 'aside' => false])]],
        ['slug' => 'impressum', 'title' => 'Impressum', 'status' => 'published', 'menu' => false, 'footer' => true, 'menuLabel' => 'Impressum', 'menuOrder' => 90,
            'showHead' => true, 'headTitle' => 'Impressum', 'headText' => '',
            'blocks' => [$b('text', ['kicker' => '', 'title' => 'Angaben gemäß § 5 DDG',
                'body' => "**[Bitte ergänzen]** Name bzw. Firma\nStraße und Hausnummer\nPLZ und Ort\n\nE-Mail: " . ($mail !== '' ? $mail : '[Bitte ergänzen]') . "\n\nDiese Seite ist ein Platzhalter – bitte vor der Veröffentlichung vollständig ausfüllen.", 'anchor' => ''])]],
        ['slug' => 'datenschutz', 'title' => 'Datenschutz', 'status' => 'published', 'menu' => false, 'footer' => true, 'menuLabel' => 'Datenschutz', 'menuOrder' => 91,
            'showHead' => true, 'headTitle' => 'Datenschutzerklärung', 'headText' => '',
            'blocks' => [$b('text', ['kicker' => '', 'title' => 'Datenschutz',
                'body' => "**[Bitte ergänzen]** Hier gehört die Datenschutzerklärung deiner Website hin (verantwortliche Stelle, Server-Logfiles, Kontaktformular, Rechte der Betroffenen …).\n\nSimplePage setzt keine Tracking- oder Werbe-Cookies und lädt keine Schriften oder Skripte von Dritten. Externe Inhalte (YouTube, Karten, Instagram) laden erst nach einem Klick.", 'anchor' => ''])]],
    ];
}

/** Alles einrichten (letzter Schritt) – wirft bei Fehlern */
function install_finish(array &$S): void
{
    $db = $S['db'];
    foreach (['DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_NAME' => $db['name'], 'DB_USER' => $db['user'], 'DB_PASS' => $db['pass'], 'ENC_KEY' => $S['encKey'],
              'SITE_NAME' => $S['site']['name'], 'SITE_URL' => $S['site']['url']] as $k => $v) {
        putenv($k . '=' . $v);
    }
    define('SP_INSTALLER', true);
    require_once ROOT . '/verwaltung/inc/bootstrap.php';   // legt beim ersten db() die Tabellen an
    if (!db_ok()) {
        throw new RuntimeException('Datenbank nicht erreichbar: ' . db_error());
    }
    if (pb_has_users()) {
        throw new RuntimeException('In der Datenbank gibt es schon Zugänge – Einrichtung abgebrochen.');
    }
    $id = pb_user_create($S['admin']['user'], $S['admin']['pass']);   // null = Administrator
    settings_save([
        'siteName' => $S['site']['name'], 'siteUrl' => $S['site']['url'], 'mailTo' => $S['site']['mail'], 'accent' => $S['site']['accent'],
        'tagline' => $S['site']['tagline'],
    ] + settings(true));
    // feste Inhaltsarten, die nur für bestimmte Websites passen, zunächst ausblenden (Verwaltung → Inhalte → „+ Neu“ holt sie zurück)
    removed_collections_save(['press', 'equipment', 'activities', 'brands']);
    foreach (install_pages($S['site']['name'], $S['site']['mail']) as $raw) {
        if (!pb_load($raw['slug'])) {
            pb_save(pb_clean_page($raw), '');
        }
    }
    seo_files_write();
    unset($S['admin']['pass']);
    pb_log_login($id, $S['admin']['user'], true);
    pb_login(['id' => $id]);
}

/* ---------- Eingaben verarbeiten ---------- */
$checks = [
    ['PHP ' . SP_MIN_PHP . ' oder neuer (installiert: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, SP_MIN_PHP, '>='), true],
    ['PDO MySQL (pdo_mysql)', extension_loaded('pdo_mysql'), true],
    ['OpenSSL (Verschlüsselung)', extension_loaded('openssl'), true],
    ['mbstring', extension_loaded('mbstring'), true],
    ['GD (Bilder verkleinern, Teilen-Vorschau)', extension_loaded('gd'), false],
    ['Ordner uploads/ beschreibbar', is_writable(ROOT . '/uploads'), true],
    ['Ordner storage/ beschreibbar', is_writable(ROOT . '/storage'), true],
    ['Hauptordner beschreibbar (für .env – sonst Datei von Hand hochladen)', is_writable(ROOT), false],
    ['mod_rewrite (saubere Adressen)', function_exists('apache_get_modules') ? in_array('mod_rewrite', apache_get_modules(), true) : null, false],
];
$checksOk = !array_filter($checks, fn($c) => $c[2] && $c[1] === false);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $in = fn(string $k, string $d = '') => trim((string) ($_POST[$k] ?? $d));
    if (!install_csrf_ok()) {
        $error = 'Die Sitzung ist abgelaufen. Bitte erneut versuchen.';
    } elseif (isset($_POST['back'])) {
        $S['step'] = ['db' => 'check', 'site' => 'db', 'admin' => 'site', 'mail' => 'admin', 'done' => 'mail'][$S['step']] ?? 'check';
    } else switch ($S['step']) {
        case 'check':
            if ($checksOk) $S['step'] = 'db';
            break;
        case 'db':
            $db = ['host' => $in('db_host', 'localhost') ?: 'localhost', 'port' => (int) ($in('db_port', '3306') ?: 3306), 'name' => $in('db_name'), 'user' => $in('db_user'), 'pass' => (string) ($_POST['db_pass'] ?? '')];
            $S['db'] = $db;
            if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $db['name'])) {
                $error = 'Bitte einen gültigen Datenbank-Namen angeben (Buchstaben, Ziffern, _ und -).';
            } elseif (($error = install_db_test($db, !empty($_POST['db_create']))) === '') {
                $S['step'] = 'site';
            }
            break;
        case 'site':
            $url = rtrim($in('site_url'), '/');
            $S['site'] = ['name' => mb_substr(strip_tags($in('site_name')), 0, 60), 'tagline' => mb_substr(strip_tags($in('tagline')), 0, 80), 'url' => $url, 'mail' => $in('site_mail'),
                'accent' => preg_match('/^#[0-9a-f]{6}$/i', $in('accent')) ? strtolower($in('accent')) : '#2f6bff', 'https' => !empty($_POST['https'])];
            if ($S['site']['name'] === '') {
                $error = 'Bitte einen Namen für die Website angeben.';
            } elseif (!preg_match('~^https?://[^\s/]+~i', $url)) {
                $error = 'Bitte die Adresse der Website mit http:// bzw. https:// angeben.';
            } elseif ($S['site']['mail'] !== '' && !filter_var($S['site']['mail'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Die E-Mail-Adresse ist ungültig.';
            } else {
                $S['step'] = 'admin';
            }
            break;
        case 'admin':
            $u = mb_strtolower($in('admin_user'));
            $pw = (string) ($_POST['admin_pass'] ?? '');
            $S['admin'] = ['user' => $u];
            if (!preg_match('/^[\p{L}0-9._@-]{3,40}$/u', $u)) {
                $error = 'Der Benutzername braucht 3–40 Zeichen (Buchstaben, Ziffern, . _ - @).';
            } elseif (mb_strlen($pw) < 10) {
                $error = 'Das Passwort muss mindestens 10 Zeichen lang sein.';
            } elseif ($pw !== (string) ($_POST['admin_pass2'] ?? '')) {
                $error = 'Die beiden Passwörter stimmen nicht überein.';
            } else {
                $S['admin']['pass'] = $pw;
                $S['step'] = 'mail';
            }
            break;
        case 'mail':
            $S['mail'] = isset($_POST['skip']) ? [] : ['host' => $in('mail_host'), 'port' => $in('mail_port', '587') ?: '587', 'user' => $in('mail_user'), 'pass' => (string) ($_POST['mail_pass'] ?? ''), 'from' => $in('mail_from')];
            if (!empty($S['mail']['from']) && !filter_var($S['mail']['from'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Die Absender-Adresse ist ungültig.';
                break;
            }
            $S['encKey'] ??= bin2hex(random_bytes(32));
            $S['token'] ??= bin2hex(random_bytes(16));
            $S['env'] = install_env($S);
            // .env schreiben – lieber eine Ebene über dem Webordner (dort nie abrufbar), sonst im Projektordner
            $written = '';
            foreach ([dirname(ROOT) . '/.env' => is_writable(dirname(ROOT)) && !is_file(dirname(ROOT) . '/.env') && !empty($_POST['env_outside']), ROOT . '/.env' => true] as $file => $ok) {
                if ($ok && !is_file($file) && @file_put_contents($file, $S['env'], LOCK_EX) !== false) {
                    @chmod($file, 0600);
                    $written = $file;
                    break;
                }
            }
            $S['step'] = $written !== '' ? 'run' : 'manual';
            if ($written === '') break;
            // fall through: gleich einrichten
        case 'run':
        case 'manual':
            if ($S['step'] === 'manual' && !sp_installed()) {
                $error = 'Die Datei .env wurde noch nicht gefunden. Bitte hochladen und erneut auf „Einrichtung abschließen“ klicken.';
                break;
            }
            try {
                install_finish($S);
                $S = ['step' => 'done', 'admin' => $S['admin'], 'site' => $S['site'], 'envFile' => true];
                $_SESSION['sp_install'] = $S;
            } catch (Throwable $e) {
                error_log('SimplePage Einrichtung: ' . $e->getMessage());
                $error = 'Einrichtung fehlgeschlagen: ' . $e->getMessage();
                $S['step'] = sp_installed() ? 'manual' : 'mail';
            }
            break;
    }
    if ($error === '') {
        header('Location: ' . url('install/'), true, 303);
        exit;
    }
}

/* ---------- Ausgabe ---------- */
function install_page(string $title, callable $body, string $step = ''): void
{
    $steps = ['check' => 'Voraussetzungen', 'db' => 'Datenbank', 'site' => 'Website', 'admin' => 'Administrator', 'mail' => 'E-Mail', 'done' => 'Fertig'];
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> | SimplePage einrichten</title>
    <link rel="icon" href="<?= e(asset('assets/img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>">
    <link rel="stylesheet" href="<?= asset('verwaltung/assets/panel.css') ?>">
    <style>
        .sp-steps{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 6px;padding:0;list-style:none;font-size:12px}
        .sp-steps li{padding:4px 10px;border-radius:99px;background:rgb(127 127 127 / .12);opacity:.65}
        .sp-steps li.on{background:rgb(var(--sp-accent-rgb, 47 107 255));color:var(--sp-on-accent, #131417);opacity:1;font-weight:700}
        .sp-form{display:flex;flex-direction:column;gap:12px}
        .sp-form label{display:flex;flex-direction:column;gap:4px;font-size:13px}
        .sp-form label.chk{flex-direction:row;align-items:center;gap:8px}
        .sp-form input[type=text],.sp-form input[type=password],.sp-form input[type=email],.sp-form input[type=url],.sp-form input[type=number]{padding:10px 12px;border-radius:10px;border:1px solid rgb(127 127 127 / .35);background:transparent;color:inherit;font:inherit}
        .sp-row{display:grid;grid-template-columns:1fr 120px;gap:10px}
        .sp-checks{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px;font-size:14px}
        .sp-checks b{display:inline-block;width:22px}
        .sp-actions{display:flex;gap:10px;justify-content:space-between;flex-wrap:wrap;margin-top:6px}
        .sp-env{white-space:pre-wrap;word-break:break-all;font-size:12px;max-height:280px;overflow:auto;padding:12px;border-radius:10px;background:rgb(127 127 127 / .1)}
        .pb-login-card{max-width:560px;width:100%}
    </style>
    <script>(function(){var d=document.documentElement;d.classList.add('js');if(matchMedia('(prefers-color-scheme: dark)').matches)d.classList.add('dark')})();</script>
</head>
<body class="sp pb-login">
<main class="pb-login-card panel" style="display:flex;flex-direction:column;gap:14px">
    <span class="tag">SIMPLEPAGE  │  EINRICHTUNG</span>
    <?php if ($step !== ''): ?>
    <ol class="sp-steps"><?php foreach ($steps as $k => $l): ?><li class="<?= $k === $step ? 'on' : '' ?>"><?= e($l) ?></li><?php endforeach; ?></ol>
    <?php endif; ?>
    <?php $body(); ?>
</main>
</body>
</html>
    <?php
}

$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
$err = $error !== '' ? '<div class="notice err"><div><p>' . e($error) . '</p></div></div>' : '';
$back = '<button class="btn btn-ghost" type="submit" name="back" value="1" formnovalidate><span>Zurück</span></button>';
$v = fn(array $a, string $k, string $d = '') => e((string) ($a[$k] ?? $d));

switch ($S['step']) {
    case 'check':
        install_page('Voraussetzungen', function () use ($checks, $checksOk, $csrf, $err) {
            echo '<h1 class="h2">Willkommen bei SimplePage</h1><p class="muted">Der Assistent richtet Datenbank, Administrator-Zugang und Grundeinstellungen ein. Das dauert etwa zwei Minuten.</p>' . $err;
            echo '<ul class="sp-checks">';
            foreach ($checks as [$label, $ok, $need]) {
                echo '<li><b>' . ($ok === true ? '✓' : ($ok === null ? '?' : ($need ? '✗' : '!'))) . '</b>' . e($label) . ($ok === false && !$need ? ' <span class="muted">(optional)</span>' : '') . ($ok === null ? ' <span class="muted">(nicht prüfbar)</span>' : '') . '</li>';
            }
            echo '</ul>';
            echo $checksOk ? '<form method="post" class="sp-actions">' . $csrf . '<span></span><button class="btn btn-primary" type="submit"><span>Weiter</span></button></form>'
                : '<div class="notice err"><div><p>Bitte zuerst die mit ✗ markierten Punkte beheben (z. B. Schreibrechte 755/775 für uploads/ und storage/) und die Seite neu laden.</p></div></div>';
        }, 'check');
        break;
    case 'db':
        install_page('Datenbank', function () use ($S, $csrf, $err, $back, $v) {
            $db = $S['db'] ?? [];
            echo '<h1 class="h2">Datenbank</h1><p class="muted">MySQL oder MariaDB. Die Zugangsdaten findest du im Panel deines Hosters (lokal mit XAMPP meist Benutzer „root“ ohne Passwort).</p>' . $err;
            echo '<form method="post" class="sp-form">' . $csrf
                . '<div class="sp-row"><label>Server (Host)<input type="text" name="db_host" value="' . $v($db, 'host', 'localhost') . '" required></label><label>Port<input type="number" name="db_port" value="' . $v($db, 'port', '3306') . '"></label></div>'
                . '<label>Name der Datenbank<input type="text" name="db_name" value="' . $v($db, 'name', 'simplepage') . '" required></label>'
                . '<label>Benutzer<input type="text" name="db_user" value="' . $v($db, 'user') . '" autocomplete="off" required></label>'
                . '<label>Passwort<input type="password" name="db_pass" value="" autocomplete="new-password"></label>'
                . '<label class="chk"><input type="checkbox" name="db_create" value="1"' . (empty($db) || !empty($_POST['db_create']) ? ' checked' : '') . '> Datenbank anlegen, falls sie noch nicht existiert</label>'
                . '<div class="sp-actions">' . $back . '<button class="btn btn-primary" type="submit"><span>Verbindung testen &amp; weiter</span></button></div></form>';
        }, 'db');
        break;
    case 'site':
        install_page('Website', function () use ($S, $csrf, $err, $back, $v) {
            $s = $S['site'] ?? [];
            $https = !isset($s['https']) ? (req_https() || !req_local_host()) : $s['https'];
            echo '<h1 class="h2">Deine Website</h1><p class="muted">Alles lässt sich später in der Verwaltung unter „Einstellungen“ ändern.</p>' . $err;
            echo '<form method="post" class="sp-form">' . $csrf
                . '<label>Name der Website<input type="text" name="site_name" value="' . $v($s, 'name') . '" maxlength="60" required></label>'
                . '<label>Slogan (optional)<input type="text" name="tagline" value="' . $v($s, 'tagline') . '" maxlength="80"></label>'
                . '<label>Adresse der Website<input type="url" name="site_url" value="' . $v($s, 'url', sp_request_origin()) . '" required></label>'
                . '<label>E-Mail für das Kontaktformular<input type="email" name="site_mail" value="' . $v($s, 'mail') . '"></label>'
                . '<label>Akzentfarbe<input type="color" name="accent" value="' . $v($s, 'accent', '#2f6bff') . '"></label>'
                . '<label class="chk"><input type="checkbox" name="https" value="1"' . ($https ? ' checked' : '') . '> HTTPS erzwingen (empfohlen – nur abschalten, wenn der Server kein SSL-Zertifikat hat)</label>'
                . '<div class="sp-actions">' . $back . '<button class="btn btn-primary" type="submit"><span>Weiter</span></button></div></form>';
        }, 'site');
        break;
    case 'admin':
        install_page('Administrator', function () use ($S, $csrf, $err, $back, $v) {
            echo '<h1 class="h2">Administrator-Zugang</h1><p class="muted">Damit meldest du dich unter /verwaltung an. Weitere Zugänge mit eingeschränkten Rechten kannst du später anlegen.</p>' . $err;
            echo '<form method="post" class="sp-form">' . $csrf
                . '<label>Benutzername<input type="text" name="admin_user" value="' . $v($S['admin'] ?? [], 'user') . '" autocomplete="username" required minlength="3" maxlength="40"></label>'
                . '<label>Passwort (mindestens 10 Zeichen)<input type="password" name="admin_pass" autocomplete="new-password" required minlength="10"></label>'
                . '<label>Passwort wiederholen<input type="password" name="admin_pass2" autocomplete="new-password" required minlength="10"></label>'
                . '<div class="sp-actions">' . $back . '<button class="btn btn-primary" type="submit"><span>Weiter</span></button></div></form>';
        }, 'admin');
        break;
    case 'mail':
        install_page('E-Mail', function () use ($S, $csrf, $err, $back, $v) {
            $m = $S['mail'] ?? [];
            echo '<h1 class="h2">E-Mail-Versand (optional)</h1><p class="muted">Für das Kontaktformular und Benachrichtigungen. Ohne SMTP nutzt SimplePage die PHP-Funktion mail() – das klappt nicht bei jedem Hoster.</p>' . $err;
            echo '<form method="post" class="sp-form">' . $csrf
                . '<div class="sp-row"><label>SMTP-Server<input type="text" name="mail_host" value="' . $v($m, 'host') . '"></label><label>Port<input type="number" name="mail_port" value="' . $v($m, 'port', '587') . '"></label></div>'
                . '<label>SMTP-Benutzer<input type="text" name="mail_user" value="' . $v($m, 'user') . '" autocomplete="off"></label>'
                . '<label>SMTP-Passwort<input type="password" name="mail_pass" autocomplete="new-password"></label>'
                . '<label>Absender-Adresse (muss zur Domain passen)<input type="email" name="mail_from" value="' . $v($m, 'from') . '"></label>'
                . '<label class="chk"><input type="checkbox" name="env_outside" value="1" checked> Konfiguration (.env) möglichst eine Ebene über dem Webordner speichern (sicherer)</label>'
                . '<div class="sp-actions">' . $back . '<span style="display:flex;gap:10px"><button class="btn btn-ghost" type="submit" name="skip" value="1" formnovalidate><span>Überspringen &amp; einrichten</span></button>'
                . '<button class="btn btn-primary" type="submit"><span>Einrichten</span></button></span></div></form>';
        }, 'mail');
        break;
    case 'manual':
        install_page('Konfiguration hochladen', function () use ($S, $csrf, $err) {
            echo '<h1 class="h2">Fast geschafft</h1><p class="muted">Die Datei <span class="mono">.env</span> konnte nicht automatisch gespeichert werden (keine Schreibrechte). '
                . 'Bitte lege eine Datei <span class="mono">.env</span> mit folgendem Inhalt in den Hauptordner von SimplePage (oder eine Ebene darüber) und klicke dann auf „Einrichtung abschließen“.</p>' . $err;
            echo '<pre class="sp-env mono">' . e((string) ($S['env'] ?? '')) . '</pre>';
            echo '<form method="post" class="sp-actions">' . $csrf . '<span></span><button class="btn btn-primary" type="submit"><span>Einrichtung abschließen</span></button></form>';
        }, 'done');
        break;
    case 'done':
    default:
        install_page('Fertig', function () use ($S) {
            echo '<h1 class="h2">SimplePage ist bereit 🎉</h1>'
                . '<p>Du bist als <b>' . e((string) ($S['admin']['user'] ?? '')) . '</b> angemeldet. Angelegt wurden die Seiten Startseite, Kontakt, Impressum und Datenschutz.</p>'
                . '<div class="notice"><div><p><b>Wichtig:</b> Die Datei <span class="mono">.env</span> enthält den Schlüssel, mit dem alle Inhalte in der Datenbank verschlüsselt sind. Bewahre eine Kopie sicher auf – ohne sie lässt sich ein Backup der Datenbank nicht mehr lesen.</p></div></div>'
                . '<div class="notice"><div><p>Bitte <b>Impressum</b> und <b>Datenschutz</b> vor dem Veröffentlichen ausfüllen. Eigene 3D-Modelle für die Hintergrund-Animation lädst du unter Verwaltung → Gestaltung → 3D-Modelle hoch.</p></div></div>'
                . '<div class="sp-actions"><a class="btn btn-ghost" href="' . e(url('')) . '"><span>Website ansehen</span></a><a class="btn btn-primary" href="' . e(url('verwaltung/')) . '"><span>Zur Verwaltung</span></a></div>';
        }, 'done');
        $_SESSION['sp_install'] = ['step' => 'locked'];
        break;
}
