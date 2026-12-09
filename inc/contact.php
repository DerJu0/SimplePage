<?php
/* =====================================================================
   SimplePage – Kontaktformular (Baustein „Kontaktformular“)
   Mehrstufig, mit Server-Prüfung, CSRF, Honeypot und Rate-Limit.
   contact_handle() muss VOR der Ausgabe laufen (Weiterleitung nach Senden),
   contact_render() gibt das Formular aus.
   ===================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/mailer.php';

const CONTACT_DEFAULT_CATEGORIES = [
    ['name' => 'Fotografie',  'hint' => 'Shooting, Event, Auftrag', 'icon' => 'camera'],
    ['name' => 'SerialIdent', 'hint' => 'Fragen zum Register',      'icon' => 'shield'],
    ['name' => 'Log-Ix',      'hint' => 'Fragen zu Log-Ix',         'icon' => 'box'],
];

/** Formular-Zustand (wird von contact_handle gefüllt, von contact_render gelesen) */
$GLOBALS['CONTACT'] = ['errors' => [], 'old' => [], 'status' => null];

function contact_categories(array $d): array
{
    $cats = array_values(array_filter($d['categories'] ?? [], fn($c) => trim((string) ($c['name'] ?? '')) !== ''));
    return $cats ?: CONTACT_DEFAULT_CATEGORIES;
}

/** Zeitpunkt des Formular-Aufrufs, signiert (ein Bot kann ihn nicht einfach in die Vergangenheit setzen) */
function contact_ts_sign(int $t): string
{
    $k = (function_exists('enc_key') ? enc_key() : null) ?: (string) ($_SESSION['csrf'] ?? 'e5');
    return $t . '.' . substr(hash_hmac('sha256', 'sp-kontakt-ts|' . $t, $k), 0, 24);
}
/** Alter des Formulars in Sekunden – oder null, wenn der Wert fehlt bzw. nicht von uns stammt */
function contact_ts_age(string $v): ?int
{
    if (!preg_match('/^(\d{9,11})\.[0-9a-f]{24}$/', $v, $m) || !hash_equals(contact_ts_sign((int) $m[1]), $v)) {
        return null;
    }
    return time() - (int) $m[1];
}

/** POST verarbeiten. $self = Adresse der Seite mit dem Formular (für die Weiterleitung) */
function contact_handle(string $self, array $d = []): void
{
    $C = &$GLOBALS['CONTACT'];
    $C['old'] = ['name' => '', 'email' => '', 'kategorie' => '', 'datum' => '', 'nachricht' => '', 'consent' => ''];
    $C['status'] = $_SESSION['kontakt_status'] ?? null;   // 'ok' | 'fail' (Post/Redirect/Get)
    unset($_SESSION['kontakt_status']);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['nachricht'])) {
        return;
    }
    $old = &$C['old'];
    $errors = &$C['errors'];
    foreach ($old as $k => $_) {
        $old[$k] = is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';   // Liste statt Text (manipuliert) = leer
    }
    $catNames = array_column(contact_categories($d), 'name');

    // 1) Schutzmechanismen
    $age = contact_ts_age((string) ($_POST['ts'] ?? ''));
    $spam = !empty($_POST['website'])                                // Honeypot
        || ($age !== null && $age < 3);                              // zu schnell ausgefüllt
    $stale = $age === null || $age > 86400;                          // signierter Zeitpunkt fehlt/gefälscht oder Formular uralt → neu senden
    $csrfOk = hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''));
    $_SESSION['kontakt_log'] = array_values(array_filter($_SESSION['kontakt_log'] ?? [], fn($t) => $t > time() - 600));
    // max. 3 Nachrichten / 10 Min. je Sitzung – und unabhängig von der Sitzung in der Datenbank: 5 je IP bzw. 40 insgesamt pro Stunde
    $limited = count($_SESSION['kontakt_log']) >= 3 || throttle_blocked('kontakt', 'alle', 5, 40, 60);

    // 2) Felder prüfen
    $name = preg_replace('/[\r\n]+/', ' ', $old['name']);
    if ($name === '' || mb_strlen($name) > 100) {
        $errors['name'] = 'Dies ist ein Pflichtfeld.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $old['email'])) {
        $errors['email'] = 'Bitte gib eine gültige E-Mail-Adresse ein (mit @ und Punkt).';
    }
    if (!in_array($old['kategorie'], $catNames, true)) {
        $errors['kategorie'] = 'Bitte wähle eine Kategorie.';
    }
    if ($old['datum'] !== '') {
        $dt = DateTime::createFromFormat('!Y-m-d', $old['datum']);
        if (!$dt || $dt->format('Y-m-d') !== $old['datum']) {
            $errors['datum'] = 'Bitte gib ein gültiges Datum ein.';
        } elseif ($dt < new DateTime('today')) {
            $errors['datum'] = 'Das Datum darf nicht in der Vergangenheit liegen.';
        }
    }
    if (mb_strlen($old['nachricht']) < 10 || mb_strlen($old['nachricht']) > 5000) {
        $errors['nachricht'] = 'Bitte schreibe uns mindestens 10 Zeichen.';
    }
    if ($old['consent'] !== '1') {
        $errors['consent'] = 'Bitte bestätige den Datenschutzhinweis.';
    }
    require_once __DIR__ . '/captcha.php';
    if (!$csrfOk || $stale) {
        $errors['form'] = 'Die Sitzung ist abgelaufen. Bitte sende das Formular erneut.';
    } elseif (!captcha_ok('contact', captcha_level('contact'))) {   // Signal-Check (Einstellungen → Bot-Schutz)
        $errors['form'] = 'Bitte bestätige vor dem Senden kurz den Signal-Check unten im Formular.';
    } elseif ($limited) {
        $errors['form'] = 'Zu viele Nachrichten in kurzer Zeit. Bitte versuche es in ein paar Minuten erneut.';
    }

    if ($spam) {
        // Bots bekommen eine Erfolgsmeldung, es wird aber nichts versendet
        $_SESSION['kontakt_status'] = 'ok';
        header('Location: ' . $self, true, 303);
        exit;
    }
    if ($errors) {
        return;
    }

    // 3) Nachricht an uns (SMTP-Zugang aus der .env, siehe inc/mailer.php); „Antworten“ geht direkt an den Absender
    $site = (string) (site_name());
    $when = $old['datum'] !== '' ? de_date($old['datum']) : '–';
    $rows = ['Name' => $name, 'E-Mail' => $old['email'], 'Kategorie' => $old['kategorie'], 'Datum' => $when];
    $body = "Neue Nachricht über das Kontaktformular auf " . preg_replace('~^https?://~', '', site_url()) . "\n"
        . str_repeat('-', 56) . "\n"
        . "Name:      {$name}\n"
        . "E-Mail:    {$old['email']}\n"
        . "Kategorie: {$old['kategorie']}\n"
        . "Datum:     {$when}\n"
        . str_repeat('-', 56) . "\n\n"
        . $old['nachricht'] . "\n";
    // Anfrage zuerst speichern (Verwaltung → Anfragen) – geht so auch bei einem E-Mail-Ausfall nicht verloren
    $msgId = contact_store($name, $old['email'], $old['kategorie'], $old['datum'], $old['nachricht'], $self);
    $sent = send_mail((string) cfg('mailTo'), '[' . $site . '] ' . $old['kategorie'] . ' – ' . $name, $body, [
        'from_name' => $site . ' Website',
        'reply_to'  => $old['email'],
        'html'      => mail_html('Neue Anfrage: ' . $old['kategorie'], [$old['nachricht']], $rows, 'Gesendet über das Kontaktformular – „Antworten“ schreibt direkt an ' . $old['email'] . '.'),
    ]);
    if ($sent && $msgId) {
        try {
            db()->prepare('UPDATE sp_messages SET mailed = 1 WHERE id = ?')->execute([$msgId]);
        } catch (Throwable $e) { /* egal */ }
    }
    $sent = $sent || $msgId > 0;   // gespeichert = angekommen (auch wenn die E-Mail gerade nicht rausging)
    $_SESSION['kontakt_log'][] = time();
    throttle_hit('kontakt', 'alle');
    // 4) Rückmeldung an den Absender (Einstellungen → Allgemein). Bewusst ohne den Nachrichtentext, damit das Formular
    //    nicht missbraucht werden kann, um beliebige Texte an fremde Adressen zu schicken. Gegen Mail-Bombing fremder Adressen:
    //    höchstens eine Bestätigung je Adresse in 24 Std. und 30 insgesamt pro Tag (gezählt in der Datenbank).
    $confirmOk = !throttle_blocked('kontakt-mail', mb_strtolower($old['email']), 0, 1, 1440) && !throttle_blocked('kontakt-mail-alle', 'alle', 0, 30, 1440);
    if ($sent && cfg('contactConfirm') && $confirmOk) {
        throttle_hit('kontakt-mail', mb_strtolower($old['email']));
        throttle_hit('kontakt-mail-alle', 'alle');
        $intro = trim((string) cfg('contactConfirmText')) ?: 'vielen Dank für deine Nachricht! Wir haben sie erhalten und melden uns so schnell wie möglich bei dir.';
        $first = trim(strtok($name, ' ') ?: $name);
        $greet = 'Hallo ' . $first . ',';
        send_mail($old['email'], 'Deine Nachricht an ' . $site . ' ist angekommen', $greet . "\n\n" . $intro . "\n\n"
            . "Kategorie: {$old['kategorie']}\nWunschdatum: {$when}\n\n"
            . "Bitte antworte nicht auf diese automatische E-Mail – schreib uns bei Fragen an " . cfg('mailTo') . ".\n\n" . $site . "\n" . site_url(), [
            'from_name' => $site,
            'reply_to'  => (string) cfg('mailTo'),
            'html'      => mail_html('Nachricht erhalten', [$greet, $intro], ['Kategorie' => $old['kategorie'], 'Wunschdatum' => $when],
                'Diese E-Mail wurde automatisch versendet, weil über ' . preg_replace('~^https?://~', '', site_url()) . ' eine Nachricht mit dieser Adresse geschickt wurde. Fragen? ' . cfg('mailTo')),
        ]);
    }
    if ($sent) {
        $_SESSION['kontakt_status'] = 'ok';
        unset($_SESSION['csrf']);
        header('Location: ' . $self, true, 303);
        exit;
    }
    $C['status'] = 'fail';   // Eingaben bleiben erhalten
}

/* ---------------------------------------------------------------------
   Termin-Anfrage (Baustein „booking“): gleiche Schutzmechanismen wie das Kontaktformular (CSRF, signierter Zeitpunkt,
   Honeypot, Signal-Check, Rate-Limit). Landet unter „Anfragen“ (Kategorie „Terminanfrage · <Art>“) und per E-Mail.
   Zustand je Baustein in $GLOBALS['BOOKING'][<id>]; nach Erfolg Weiterleitung (Post/Redirect/Get) zurück zum Kalender.
   --------------------------------------------------------------------- */
$GLOBALS['BOOKING'] = [];

function booking_handle(string $self, array $b): void
{
    $id = (string) ($b['id'] ?? '');
    $d = is_array($b['data'] ?? null) ? $b['data'] : [];
    $st = ['errors' => [], 'old' => [], 'status' => $_SESSION['booking_status'][$id] ?? null];
    unset($_SESSION['booking_status'][$id]);
    $GLOBALS['BOOKING'][$id] = $st;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || (string) ($_POST['bk'] ?? '') !== $id || $id === '') {
        return;
    }
    $old = [];
    foreach (['name', 'email', 'datum', 'art', 'nachricht', 'consent'] as $k) {
        $old[$k] = is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
    }
    $errors = [];
    $age = contact_ts_age((string) ($_POST['ts'] ?? ''));
    $spam = !empty($_POST['website']) || ($age !== null && $age < 3);
    $stale = $age === null || $age > 86400;
    $_SESSION['kontakt_log'] = array_values(array_filter($_SESSION['kontakt_log'] ?? [], fn($t) => $t > time() - 600));
    $limited = count($_SESSION['kontakt_log']) >= 3 || throttle_blocked('kontakt', 'alle', 5, 40, 60);

    $name = preg_replace('/[\r\n]+/', ' ', $old['name']);
    if ($name === '' || mb_strlen($name) > 100) $errors['name'] = 'Dies ist ein Pflichtfeld.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $old['email'])) $errors['email'] = 'Bitte gib eine gültige E-Mail-Adresse ein.';
    if (($why = booking_day_error($d, $old['datum'])) !== '') $errors['datum'] = $why;
    $kinds = booking_kinds($d);
    if ($kinds && !in_array($old['art'], $kinds, true)) $errors['art'] = 'Bitte wähle eine Art aus.';
    if (mb_strlen($old['nachricht']) > 3000) $errors['form'] = 'Die Nachricht ist zu lang (höchstens 3000 Zeichen).';
    if ($old['consent'] !== '1') $errors['consent'] = 'Bitte bestätige den Datenschutzhinweis.';
    require_once __DIR__ . '/captcha.php';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? '')) || $stale) {
        $errors['form'] = 'Die Sitzung ist abgelaufen. Bitte sende die Anfrage erneut.';
    } elseif (!captcha_ok('contact', captcha_level('contact'))) {
        $errors['form'] = 'Bitte bestätige vor dem Senden kurz den Signal-Check.';
    } elseif ($limited) {
        $errors['form'] = 'Zu viele Anfragen in kurzer Zeit. Bitte versuche es in ein paar Minuten erneut.';
    }
    $back = $self . '#termin-' . $id;
    if ($spam) {
        $_SESSION['booking_status'][$id] = 'ok';
        header('Location: ' . $back, true, 303);
        exit;
    }
    if ($errors) {
        $GLOBALS['BOOKING'][$id] = ['errors' => $errors, 'old' => $old, 'status' => null];
        return;
    }
    $cat = 'Terminanfrage' . ($old['art'] !== '' ? ' · ' . $old['art'] : '');
    $text = $old['nachricht'] !== '' ? $old['nachricht'] : '(ohne Nachricht)';
    $msgId = contact_store($name, $old['email'], $cat, $old['datum'], 'Wunschtermin: ' . de_date($old['datum']) . "\n\n" . $text, $self);
    $site = (string) (site_name());
    $rows = ['Name' => $name, 'E-Mail' => $old['email'], 'Art' => $old['art'] ?: '–', 'Wunschtermin' => de_date($old['datum'])];
    $sent = send_mail((string) cfg('mailTo'), '[' . $site . '] Terminanfrage ' . de_date($old['datum']) . ' – ' . $name,
        "Neue Terminanfrage über " . preg_replace('~^https?://~', '', site_url()) . "\n" . str_repeat('-', 56) . "\n"
        . "Name:         {$name}\nE-Mail:       {$old['email']}\nArt:          " . ($old['art'] ?: '–') . "\nWunschtermin: " . de_date($old['datum']) . "\n" . str_repeat('-', 56) . "\n\n" . $text . "\n",
        ['from_name' => $site . ' Website', 'reply_to' => $old['email'],
         'html' => mail_html('Neue Terminanfrage', [$text], $rows, 'Gesendet über den Kalender – „Antworten“ schreibt direkt an ' . $old['email'] . '.')]);
    if ($sent && $msgId) {
        try { db()->prepare('UPDATE sp_messages SET mailed = 1 WHERE id = ?')->execute([$msgId]); } catch (Throwable $e) { /* egal */ }
    }
    if ($sent || $msgId > 0) {
        $_SESSION['kontakt_log'][] = time();
        throttle_hit('kontakt', 'alle');
        $_SESSION['booking_status'][$id] = 'ok';
        unset($_SESSION['csrf']);
        header('Location: ' . $back, true, 303);
        exit;
    }
    $GLOBALS['BOOKING'][$id] = ['errors' => ['form' => 'Die Anfrage konnte nicht gesendet werden. Bitte versuche es erneut oder schreib uns an ' . cfg('mailTo') . '.'], 'old' => $old, 'status' => 'fail'];
}

/** Anfrage in sp_messages speichern; gibt die ID zurück (0 = ohne Datenbank / Fehler) */
function contact_store(string $name, string $email, string $cat, string $date, string $text, string $page): int
{
    if (!function_exists('db_ok') || !db_ok()) {
        return 0;
    }
    try {
        $subject = $cat . ($date !== '' ? ' · Wunschdatum ' . de_date($date) : '');
        db()->prepare('INSERT INTO sp_messages (category, name, email, subject, message, page, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())')
            ->execute([enc(mb_substr($cat, 0, 120)), enc(mb_substr($name, 0, 160)), enc(mb_substr($email, 0, 200)), enc(mb_substr($subject, 0, 200)), enc($text),
                enc(mb_substr((string) (parse_url($page, PHP_URL_PATH) ?: $page), 0, 200)), 'new']);
        $id = (int) db()->lastInsertId();
        // Webhooks (Einstellungen → Webhooks): Name, E-Mail und Nachricht nur bei „Personenbezogene Inhalte mitsenden“
        try {
            require_once __DIR__ . '/webhooks.php';
            $booking = str_starts_with($cat, 'Terminanfrage');
            wh_emit($booking ? 'booking.received' : 'contact.received', [
                'title' => $booking ? 'Neue Terminanfrage' : 'Neue Kontaktanfrage',
                'text'  => 'In der Verwaltung unter „Anfragen“ ansehen und beantworten.',
                'url'   => wh_admin_link('verwaltung/?bereich=anfragen'),
                'fields'  => ['Kategorie' => $cat, ($booking ? 'Wunschtermin' : 'Wunschdatum') => $date !== '' ? de_date($date) : ''],
                'private' => ['Name' => $name, 'E-Mail' => $email, 'Nachricht' => mb_substr($text, 0, 900)],
            ]);
        } catch (Throwable $e) {
            error_log('SimplePage Webhook Anfrage: ' . $e->getMessage());
        }
        return $id;
    } catch (Throwable $e) {
        error_log('SimplePage Anfrage speichern: ' . $e->getMessage());
        return 0;
    }
}

/** Formular ausgeben (Baustein-Daten: title, intro, categories, aside, place) */
function contact_render(array $d, string $self, string $attr = ''): string
{
    $C = $GLOBALS['CONTACT'];
    $errors = $C['errors'];
    $old = $C['old'] + ['name' => '', 'email' => '', 'kategorie' => '', 'datum' => '', 'nachricht' => '', 'consent' => ''];
    $status = $C['status'];
    // Vorbelegen per Link, z. B. kontakt?kategorie=Motorsport&paket=Rennwochenende (Buttons, Preis-Pakete) – nur ohne abgeschickte Eingaben
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $wantCat = mb_strtolower(trim((string) ($_GET['kategorie'] ?? '')));
        if ($wantCat !== '' && $old['kategorie'] === '') {
            foreach (contact_categories($d) as $c) {
                if (mb_strtolower(trim((string) $c['name'])) === $wantCat) { $old['kategorie'] = $c['name']; break; }
            }
        }
        $paket = trim(mb_substr(strip_tags((string) ($_GET['paket'] ?? '')), 0, 80));
        if ($paket !== '' && $old['nachricht'] === '') $old['nachricht'] = 'Anfrage zum Paket „' . $paket . '“: ';
        $dat = (string) ($_GET['datum'] ?? '');
        if ($old['datum'] === '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dat) && $dat >= date('Y-m-d')) $old['datum'] = $dat;
    }
    $err = fn($k) => isset($errors[$k]) ? ' has-error' : '';
    $msg = fn($k) => '<span class="field-error" role="alert">' . e($errors[$k] ?? '') . '</span>';
    $preview = !empty($GLOBALS['PB_PREVIEW']);
    ob_start();
    ?>
<div class="form-wrap<?= empty($d['aside']) ? ' no-aside' : '' ?>"<?= $attr ?>>
    <section class="panel" aria-label="Kontaktformular">
    <?php if ($status === 'ok'): ?>
        <div class="notice ok" role="status">
            <?= icon('check') ?>
            <div>
                <h2 class="h3">Nachricht erhalten</h2>
                <p>Vielen Dank für deine Nachricht! Wir melden uns so schnell wie möglich bei dir.</p>
                <a class="btn btn-ghost" href="<?= url('') ?>" style="margin-top:14px"><?= icon('back') ?><span>Zur Startseite</span></a>
            </div>
        </div>
    <?php else: ?>
        <?php if (trim((string) ($d['title'] ?? 'Nachricht senden')) !== ''): /* leere Überschrift → kein leeres <h2> */ ?>
        <h2 class="h2" style="margin-bottom:<?= trim((string) ($d['intro'] ?? '')) !== '' ? '8px' : '18px' ?>"><?= e($d['title'] ?? 'Nachricht senden') ?></h2>
        <?php endif; ?>
        <?php if (trim((string) ($d['intro'] ?? '')) !== ''): ?><div class="prose muted" style="margin-bottom:18px"><?= pb_md($d['intro']) ?></div><?php endif; ?>

        <?php if ($status === 'fail' || isset($errors['form'])): ?>
            <div class="notice err" role="alert" style="margin-bottom:18px">
                <?= icon('press') ?>
                <div>
                    <h3 class="h3">Das hat nicht geklappt</h3>
                    <p><?= e($errors['form'] ?? 'Die Nachricht konnte nicht gesendet werden. Bitte versuche es erneut oder schreib uns direkt an ' . cfg('mailTo') . '.') ?></p>
                </div>
            </div>
        <?php endif; ?>

        <ol class="steps" aria-label="Fortschritt">
            <li class="step">1 · Kontakt</li>
            <li class="step">2 · Anliegen</li>
            <li class="step">3 · Nachricht</li>
        </ol>

        <form method="post" action="<?= e($self) ?>" novalidate data-steps<?= $preview ? ' onsubmit="return false"' : '' ?>>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="ts" value="<?= e(contact_ts_sign(time())) ?>">
            <div class="hp" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <fieldset class="fieldset is-current">
                <legend class="hp">Kontaktdaten</legend>
                <div class="field<?= $err('name') ?>">
                    <label class="label" for="f-name">Name <i>*</i></label>
                    <input class="input" id="f-name" name="name" type="text" required maxlength="100" autocomplete="name" value="<?= e($old['name']) ?>" placeholder="Vor- und Nachname">
                    <?= $msg('name') ?>
                </div>
                <div class="field<?= $err('email') ?>">
                    <label class="label" for="f-email">E-Mail-Adresse <i>*</i></label>
                    <input class="input" id="f-email" name="email" type="email" required maxlength="190" autocomplete="email" value="<?= e($old['email']) ?>" placeholder="name@beispiel.de">
                    <?= $msg('email') ?>
                </div>
                <div class="form-nav">
                    <button type="button" class="btn btn-primary" data-step="next"><span>Weiter</span><?= icon('arrow') ?></button>
                </div>
            </fieldset>

            <fieldset class="fieldset">
                <legend class="hp">Anliegen</legend>
                <div class="field<?= $err('kategorie') ?>">
                    <span class="label" id="l-kat">Kategorie <i>*</i></span>
                    <div class="choice-grid" role="radiogroup" aria-labelledby="l-kat">
                        <?php foreach (contact_categories($d) as $c): ?>
                            <label class="choice">
                                <input type="radio" name="kategorie" value="<?= e($c['name']) ?>" required<?= $old['kategorie'] === $c['name'] ? ' checked' : '' ?>>
                                <span><?= icon($c['icon'] ?? 'mail') ?><span><?= e($c['name']) ?><br><small class="hint" style="text-transform:none;letter-spacing:0;font-family:var(--sp-font);font-weight:400"><?= e($c['hint'] ?? '') ?></small></span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?= $msg('kategorie') ?>
                </div>
                <div class="field<?= $err('datum') ?>">
                    <label class="label" for="f-datum">Gewünschtes Datum</label>
                    <input class="input" id="f-datum" name="datum" type="date" min="<?= date('Y-m-d') ?>" value="<?= e($old['datum']) ?>">
                    <span class="hint">Optional – z. B. für ein Shooting oder einen Termin.</span>
                    <?= $msg('datum') ?>
                </div>
                <div class="form-nav">
                    <button type="button" class="btn btn-ghost" data-step="prev"><?= icon('back') ?><span>Zurück</span></button>
                    <button type="button" class="btn btn-primary" data-step="next"><span>Weiter</span><?= icon('arrow') ?></button>
                </div>
            </fieldset>

            <fieldset class="fieldset">
                <legend class="hp">Nachricht</legend>
                <div class="field<?= $err('nachricht') ?>">
                    <label class="label" for="f-msg">Nachricht <i>*</i></label>
                    <textarea class="textarea" id="f-msg" name="nachricht" required minlength="10" maxlength="5000" placeholder="Worum geht es?"><?= e($old['nachricht']) ?></textarea>
                    <?= $msg('nachricht') ?>
                </div>
                <div class="field<?= $err('consent') ?>">
                    <label class="consent">
                        <input type="checkbox" name="consent" value="1" required<?= $old['consent'] === '1' ? ' checked' : '' ?>>
                        <span>Ich bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage verarbeitet werden. Details in der <a class="link" href="<?= url('datenschutz') ?>" target="_blank">Datenschutzerklärung</a>.</span>
                    </label>
                    <?= $msg('consent') ?>
                </div>
                <?php if (!$preview) { require_once __DIR__ . '/captcha.php'; echo captcha_widget('contact', captcha_level('contact')); } /* Bot-Schutz (Einstellungen → Bot-Schutz) */ ?>
                <div class="form-nav">
                    <button type="button" class="btn btn-ghost" data-step="prev"><?= icon('back') ?><span>Zurück</span></button>
                    <button type="submit" class="btn btn-primary"><?= icon('mail') ?><span>Senden</span></button>
                </div>
            </fieldset>
        </form>
    <?php endif; ?>
    </section>

    <?php if (!empty($d['aside'])): ?>
    <aside class="panel">
        <span class="kicker">Direkt</span>
        <h2 class="h3" style="margin-bottom:12px">So erreichst du uns</h2>
        <div class="info-list">
            <a class="info-row" href="mailto:<?= e(cfg('mailTo')) ?>"><?= icon('mail', 'gear-icon') ?><span><small>E-Mail</small><b><?= e(cfg('mailTo')) ?></b></span></a>
            <a class="info-row" href="<?= e(cfg('instagram')) ?>" target="_blank" rel="noopener"><?= icon_instagram('gear-icon') ?><span><small>Instagram</small><b><?= e(cfg('instaHandle')) ?></b></span></a>
            <?php if (trim((string) ($d['place'] ?? '')) !== ''): ?><div class="info-row"><?= icon('pin', 'gear-icon') ?><span><small>Standort</small><b><?= e($d['place']) ?></b></span></div><?php endif; ?>
        </div>
        <p class="hint" style="margin-top:14px">Felder mit <span style="color:var(--sp-accent-ink)">*</span> sind Pflichtfelder.</p>
    </aside>
    <?php endif; ?>
</div>
    <?php
    return (string) ob_get_clean();
}
