<?php
/* =====================================================================
   SimplePage – Verwaltung (Admin-Panel)
   Oberste Ebene: Anmeldung, Übersicht, Inhalte (Blog, Presse, Equipment,
   Startseite), Seitenliste und Einstellungen (SEO, Design, robots.txt,
   Sitemap, Konto). Der Pagebuilder (/pagebuilder/) ist ein Werkzeug
   darunter und nutzt dieselbe Anmeldung.
   Erster Aufruf: Passwort festlegen (nur lokal möglich).
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

/* Ohne Datenbank geht nichts.
   Sicherheit: Host, Datenbankname, Benutzer und Fehlergrund (z. B. „Passwort falsch“) verraten Angreifern viel –
   deshalb nur lokal (localhost) anzeigen. Von außen gibt es eine neutrale Meldung; der Grund steht im Fehlerprotokoll. */
if (!db_ok()) {
    http_response_code(503);
    header('Retry-After: 300');
    $msg = db_error();
    $local = pb_is_local();
    if (!$local) {
        error_log('SimplePage Verwaltung: keine Datenbank-Verbindung – ' . $msg);
    }
    $hint = str_contains($msg, '1045') ? 'Benutzername oder Passwort stimmen nicht (DB_USER / DB_PASS).'
        : (str_contains($msg, '1049') ? 'Die Datenbank „' . env('DB_NAME') . '“ existiert noch nicht – bitte anlegen (z. B. in phpMyAdmin).'
        : (str_contains($msg, '2002') ? 'Der Datenbank-Server ist nicht erreichbar (läuft MySQL in XAMPP? stimmt DB_HOST?).' : 'Die Verbindung ist fehlgeschlagen.'));
    panel_head('Nicht erreichbar');
    ?>
<body class="sp pb-login"><main class="pb-login-card panel">
    <span class="tag"><?= e(mb_strtoupper(db_ok() ? site_name() : SITE_NAME)) ?>  │  VERWALTUNG</span>
    <?php if ($local): ?>
    <h1 class="h2">Keine Datenbank-Verbindung</h1>
    <div class="notice err"><?= icon('press') ?><div><p><?= e($hint) ?></p></div></div>
    <p class="muted">Die Zugangsdaten stehen in der Datei <span class="mono">.env</span> (diese Angaben siehst nur du lokal, Besucher von außen nicht):</p>
    <div class="pb-env mono">DB_HOST=<?= e(env('DB_HOST', '')) ?><br>DB_NAME=<?= e(env('DB_NAME', '')) ?><br>DB_USER=<?= e(env('DB_USER', '')) ?><br>DB_PASS=<?= env('DB_PASS', '') === '' ? '<i>(leer)</i>' : '••••••' ?></div>
    <p class="hint">Technische Meldung: <span class="mono"><?= e($msg) ?></span></p>
    <?php else: ?>
    <h1 class="h2">Gerade nicht erreichbar</h1>
    <p class="muted">Die Verwaltung ist im Moment nicht verfügbar. Bitte versuche es in ein paar Minuten erneut.</p>
    <?php endif; ?>
    <a class="btn btn-primary" href="./"><?= icon('redo') ?><span>Erneut versuchen</span></a>
</main></body></html>
    <?php
    exit;
}

/** Nach der Anmeldung dorthin zurück, wo man herkam (nur Pagebuilder und Fileserver sind erlaubt) */
function after_login(): string
{
    if (($_REQUEST['weiter'] ?? '') === 'fileserver') {
        return url('fileserver/');
    }
    if (($_REQUEST['weiter'] ?? '') === 'rechnungen') {
        return url('invoices/');
    }
    if (($_REQUEST['weiter'] ?? '') === 'pagebuilder') {
        $slug = preg_replace('~[^a-z0-9/-]~', '', (string) ($_REQUEST['seite'] ?? ''));   // mit Unterordner (z. B. blog/<adresse>)
        return url('pagebuilder/') . ($slug !== '' ? '?seite=' . rawurlencode($slug) : '');
    }
    return './';
}

$error = '';
$mode  = pb_has_users() ? 'login' : 'setup';
$username = pb_clean_username((string) ($_POST['username'] ?? ''));
// Signal-Check (Einstellungen → Bot-Schutz): nur bei der Anmeldung mit Passwort, nicht beim Einrichten
require_once __DIR__ . '/../inc/captcha.php';
captcha_handle_request();
$capLevel = $mode === 'login' ? captcha_level('admin') : 'off';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!pb_csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'Die Sitzung ist abgelaufen. Bitte versuche es erneut.';
    } elseif (isset($_POST['logout'])) {
        pb_logout();
        header('Location: ' . main_url(''), true, 303);   // nach dem Abmelden zur Hauptseite der Website (auch von admin./drive.<domain>)
        exit;
    } elseif ($mode === 'setup') {
        $pw = (string) ($_POST['password'] ?? '');
        if (!pb_is_local()) {
            $error = 'Der erste Zugang kann aus Sicherheitsgründen nur lokal (localhost) angelegt werden.';
        } elseif (!pb_valid_username($username)) {
            $error = 'Der Benutzername braucht 3–40 Zeichen (Buchstaben, Ziffern, . _ - @).';
        } elseif (mb_strlen($pw) < PB_MIN_PASSWORD) {
            $error = 'Das Passwort muss mindestens ' . PB_MIN_PASSWORD . ' Zeichen lang sein.';
        } elseif ($pw !== (string) ($_POST['password2'] ?? '')) {
            $error = 'Die beiden Passwörter stimmen nicht überein.';
        } else {
            try {
                $id = pb_user_create($username, $pw);
                pb_log_login($id, $username, true);
                pb_login(['id' => $id]);
                header('Location: ' . after_login(), true, 303);
                exit;
            } catch (Throwable $e) {
                error_log('SimplePage Benutzer anlegen: ' . $e->getMessage());
                $error = 'Der Zugang konnte nicht in der Datenbank gespeichert werden.';
            }
        }
    } else {
        if (pb_login_blocked($username)) {
            $error = 'Zu viele Fehlversuche. Bitte warte 10 Minuten.';
        } elseif (!captcha_ok('admin', $capLevel)) {
            $error = 'Bitte bestätige vor dem Anmelden kurz den Signal-Check.';
        } elseif ($user = pb_verify($username, (string) ($_POST['password'] ?? ''))) {
            require_once __DIR__ . '/../inc/webauthn.php';
            if (wa_key_count((int) $user['id']) > 0) {   // Sicherheitsschlüssel eingerichtet → 2. Schritt (Schlüssel antippen)
                session_regenerate_id(true);
                $_SESSION['pb_2fa'] = ['uid' => (int) $user['id'], 'at' => time(), 'next' => after_login()];
                header('Location: ./?schritt=schluessel', true, 303);
                exit;
            }
            pb_log_login((int) $user['id'], $username, true);
            pb_login($user);
            header('Location: ' . after_login(), true, 303);
            exit;
        } else {
            pb_log_login(null, $username, false);
            usleep(800000);
            $error = 'Benutzername oder Passwort ist falsch.';
        }
    }
}

if (pb_authed()) {
    panel_shell('verwaltung');
    exit;
}

/* ---------- 2. Schritt: Sicherheitsschlüssel (YubiKey) antippen ---------- */
if (($_GET['schritt'] ?? '') === 'schluessel') {
    if (isset($_GET['abbrechen'])) {
        unset($_SESSION['pb_2fa']);
        header('Location: ./', true, 303);
        exit;
    }
    $pend = $_SESSION['pb_2fa'] ?? null;
    if (!$pend || time() - $pend['at'] > 300) {
        unset($_SESSION['pb_2fa']);
        header('Location: ./', true, 303);
        exit;
    }
    $who = pb_user((int) $pend['uid']);
    panel_head('Sicherheitsschlüssel');
    ?>
<body class="sp pb-login">
    <main class="pb-login-card panel pb-key-step">
        <span class="tag"><?= e(mb_strtoupper(db_ok() ? site_name() : SITE_NAME)) ?>  │  ZWEITER SCHRITT</span>
        <div class="pb-key-visual" aria-hidden="true"><?= icon('shield', 'ico') ?></div>
        <h1 class="h2">Sicherheitsschlüssel</h1>
        <p class="muted">Hallo <b><?= e($who['username'] ?? '') ?></b> – stecke deinen YubiKey (oder anderen Sicherheitsschlüssel) ein bzw. halte ihn ans Handy und <b>tippe ihn an</b>, wenn er blinkt.</p>
        <p class="pb-key-msg" role="status" aria-live="polite">Warte auf den Schlüssel …</p>
        <button class="btn btn-primary" type="button" id="keyRetry" hidden><?= icon('redo') ?><span>Erneut versuchen</span></button>
        <a class="back-link" href="./?schritt=schluessel&amp;abbrechen=1"><?= icon('back') ?><span>Abbrechen – anderer Zugang</span></a>
    </main>
    <script src="<?= asset('verwaltung/assets/webauthn.js') ?>"></script>
    <script>
    (function () {
        var msg = document.querySelector('.pb-key-msg'), retry = document.getElementById('keyRetry');
        var url = <?= json_encode(url('verwaltung/webauthn.php')) ?>, csrf = <?= json_encode(csrf_token()) ?>;
        function go() {
            retry.hidden = true; msg.className = 'pb-key-msg'; msg.textContent = 'Warte auf den Schlüssel … bitte antippen.';
            SPWA.login(url, csrf).then(function (r) {
                msg.className = 'pb-key-msg is-ok'; msg.textContent = 'Erkannt – du wirst angemeldet …';
                location.href = r.next || './';
            }).catch(function (e) {
                msg.className = 'pb-key-msg is-err'; msg.textContent = e.message;
                if (e.restart) { setTimeout(function () { location.href = './'; }, 2500); return; }
                retry.hidden = false;
            });
        }
        retry.addEventListener('click', go);
        go();
    })();
    </script>
</body>
</html>
    <?php
    exit;
}

panel_head($mode === 'setup' ? 'Einrichten' : 'Anmelden');
$csrf = csrf_token();
?>
<body class="sp pb-login">
    <main class="pb-login-card panel">
        <span class="tag"><?= e(mb_strtoupper(db_ok() ? site_name() : SITE_NAME)) ?>  │  VERWALTUNG</span>
        <div class="pb-login-brand">
            <span class="brand-logo"><img src="<?= e(asset('images/logo-96.png')) ?>" alt="" width="96" height="42"></span>
            <h1 class="h2"><?= $mode === 'setup' ? 'Willkommen' : 'Anmelden' ?></h1>
        </div>
        <?php if ($mode === 'setup'): ?>
            <p class="muted">Lege beim ersten Start deinen Zugang für die Verwaltung an. Benutzername und Passwort (verschlüsselt) werden in der Datenbank gespeichert.</p>
            <?php if (!pb_is_local()): ?>
                <div class="notice err"><?= icon('shield') ?><div><p>Der erste Zugang kann nur lokal (über <span class="mono">localhost</span>) angelegt werden. Richte ihn lokal mit derselben Datenbank ein.</p></div></div>
            <?php endif; ?>
        <?php elseif (in_array($_GET['weiter'] ?? '', ['pagebuilder', 'fileserver', 'rechnungen'], true)): ?>
            <p class="muted">Bitte melde dich an, um <?= ['fileserver' => 'den Fileserver', 'rechnungen' => 'die Rechnungen', 'pagebuilder' => 'den Pagebuilder'][$_GET['weiter']] ?> zu öffnen.</p>
        <?php endif; ?>
        <?php if ($error): ?><div class="notice err" role="alert"><?= icon('press') ?><div><p><?= e($error) ?></p></div></div><?php endif; ?>
        <form method="post" class="pb-form" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <?php if (in_array($_GET['weiter'] ?? '', ['fileserver', 'rechnungen'], true)): ?>
                <input type="hidden" name="weiter" value="<?= e($_GET['weiter']) ?>">
            <?php elseif (($_GET['weiter'] ?? '') === 'pagebuilder'): ?>
                <input type="hidden" name="weiter" value="pagebuilder">
                <input type="hidden" name="seite" value="<?= e(preg_replace('~[^a-z0-9/-]~', '', (string) ($_GET['seite'] ?? ''))) ?>">
            <?php endif; ?>
            <div class="field">
                <label class="label" for="user">Benutzername</label>
                <input class="input" id="user" name="username" type="text" required value="<?= e($username) ?>" <?= $username === '' ? 'autofocus' : '' ?> maxlength="40" autocomplete="username" autocapitalize="none" spellcheck="false">
            </div>
            <div class="field">
                <label class="label" for="pw">Passwort</label>
                <input class="input" id="pw" name="password" type="password" required <?= $username !== '' ? 'autofocus' : '' ?> minlength="<?= $mode === 'setup' ? PB_MIN_PASSWORD : 1 ?>" autocomplete="<?= $mode === 'setup' ? 'new-password' : 'current-password' ?>">
            </div>
            <?php if ($mode === 'setup'): ?>
                <div class="field">
                    <label class="label" for="pw2">Passwort wiederholen</label>
                    <input class="input" id="pw2" name="password2" type="password" required minlength="<?= PB_MIN_PASSWORD ?>" autocomplete="new-password">
                    <span class="hint">Mindestens <?= PB_MIN_PASSWORD ?> Zeichen.</span>
                </div>
            <?php endif; ?>
            <?= captcha_widget('admin', $capLevel) ?>
            <button class="btn btn-primary" type="submit"><?= icon($mode === 'setup' ? 'check' : 'login') ?><span><?= $mode === 'setup' ? 'Zugang anlegen' : 'Anmelden' ?></span></button>
        </form>
        <a class="back-link" href="<?= e(main_url('')) ?>"><?= icon('back') ?><span>Zur Website</span></a>
    </main>
</body>
</html>
