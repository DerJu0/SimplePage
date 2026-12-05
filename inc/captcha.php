<?php
/* =====================================================================
   SimplePage – Signal-Check (eigenes Captcha, ohne Google/Cookies von Dritten)

   Ablauf (alles in der Sitzung, nichts in der Datenbank außer der Zählung für die Mengenbegrenzung):
   1. captcha_widget($scope, $level, $key) gibt den Baustein für ein Formular aus und merkt sich in der Sitzung,
      welche Stufe dort gilt (der Browser kann sie nicht ändern).
   2. assets/js/captcha.js fragt per POST an dieselbe Adresse (Kopfzeile X-SP-Cap) eine Aufgabe an:
      „Rechenaufgabe“ (Proof-of-Work): n finden, sodass sha256(salt . n) mit CAP_ZEROS Nullen (hex) beginnt.
      Für Menschen ~1 s Rechenzeit im Hintergrund, für Bots mit vielen Anfragen teuer.
   3. Bei Stufe „Streng“ oder Verdacht (viele Anfragen von derselben IP) zusätzlich „Bild scharf stellen“:
      Fokusring bis zur Zielstellung drehen und kurz halten (Zeit wird geprüft). Alternative ohne Bild: Rechenfrage in Worten.
   4. Gelöst → einmaliger Freigabe-Schlüssel (10 Min.) im versteckten Feld „spcap“; captcha_ok() prüft und verbraucht ihn.

   Endpunkt: captcha_handle_request() – wird am Anfang jeder Seite mit Formular aufgerufen (Router index.php, customer/,
   fileserver/s.php + u.php, verwaltung/). So bleibt alles auf derselben Adresse und Sitzung (auch auf admin./drive./kunde…).
   Stufen: 'off' · 'invisible' (startet selbst, sichtbar nur bei Zusatzaufgabe) · 'normal' (ein Klick) · 'strict' (immer Zusatzaufgabe)
   ===================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/db.php';   // Mengenbegrenzung (throttle_*)

const CAP_LEVELS = ['off' => 'Aus', 'invisible' => 'Unsichtbar', 'normal' => 'Normal (ein Klick)', 'strict' => 'Streng (immer Bild scharf stellen)'];
const CAP_ZEROS = 4;          // führende Hex-Nullen → im Schnitt 65 536 Versuche
const CAP_TOKEN_TTL = 600;    // Freigabe gilt 10 Minuten
const CAP_CHAL_TTL = 300;     // Aufgabe gilt 5 Minuten
const CAP_FOCUS_TOL = 3.0;    // Toleranz beim Scharfstellen (0…100)
const CAP_FOCUS_HOLD = 450;   // so lange (ms) muss mindestens eingestellt worden sein
// Einstellungen → Sicherheit: Schlüssel je Bereich
const CAP_SCOPES = ['contact' => 'capContact', 'customer' => 'capCustomer', 'share' => 'capShare', 'upload' => 'capUpload', 'admin' => 'capAdmin'];

/** Stufe eines Bereichs aus den Einstellungen ('off', wenn nicht eingestellt) */
function captcha_level(string $scope): string
{
    $key = CAP_SCOPES[$scope] ?? '';
    $v = $key !== '' && function_exists('cfg') ? (string) cfg($key) : 'off';
    return isset(CAP_LEVELS[$v]) ? $v : 'off';
}

/** Baustein ins Formular (leer bei Stufe 'off'). $key unterscheidet z. B. Seiten; $auto = nach dem Lösen Formular absenden */
function captcha_widget(string $scope, string $level, string $key = '', bool $auto = false): string
{
    if (!isset(CAP_LEVELS[$level]) || $level === 'off') {
        return '';
    }
    $wid = bin2hex(random_bytes(8));
    $w = $_SESSION['spcap_w'] ?? [];
    $w = array_filter($w, fn($x) => ($x['t'] ?? 0) > time() - 7200);
    $w = array_slice($w, -30, null, true);
    $w[$wid] = ['scope' => $scope, 'key' => $key, 'level' => $level, 't' => time()];
    $_SESSION['spcap_w'] = $w;
    static $assets = false;
    $out = '';
    if (!$assets) {   // Stil + Skript einmal je Seite (funktioniert so auch auf Seiten ohne site.css, z. B. Verwaltungs-Login)
        $assets = true;
        $out .= '<link rel="stylesheet" href="' . e(asset('assets/css/captcha.css')) . '">'
              . '<script src="' . e(asset('assets/js/captcha.js')) . '" defer></script>';
    }
    $inv = $level === 'invisible';
    return $out . '<div class="sp-cap' . ($inv ? ' is-invisible' : '') . '" data-cap="' . e($wid) . '" data-level="' . e($level) . '"' . ($auto ? ' data-auto' : '') . '>'
        . '<input type="hidden" name="spcap" value="">'
        . '<div class="sp-cap-row">'
        . '<button type="button" class="sp-cap-box" aria-label="Bestätigen, dass ich ein Mensch bin">'
        . '<svg class="sp-cap-ap" viewBox="0 0 44 44" aria-hidden="true">'
        . implode('', array_map(fn($i) => '<path d="M22 22 L22 4 A18 18 0 0 1 37.6 13 Z" transform="rotate(' . ($i * 60) . ' 22 22)" fill-opacity="' . (0.25 + $i * 0.12) . '"/>', range(0, 5)))
        . '</svg><svg class="sp-cap-ok" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button>'
        . '<div class="sp-cap-txt"><b>' . ($inv ? 'Signal wird geprüft' : 'Ich bin ein Mensch') . '</b><small aria-live="polite">' . ($inv ? 'Läuft automatisch …' : 'Ein Klick genügt') . '</small></div>'
        . '<div class="sp-cap-brand"><i>Signal-Check</i>ohne Cookies von Dritten</div>'
        . '</div><div class="sp-cap-bar"><span></span></div>'
        . '<noscript><p class="sp-cap-err">Für diese Prüfung bitte JavaScript einschalten.</p></noscript>'
        . '</div>';
}

/** Freigabe aus dem Formular prüfen und verbrauchen. Stufe 'off' → immer true */
function captcha_ok(string $scope, string $level, string $key = ''): bool
{
    if ($level === 'off' || !isset(CAP_LEVELS[$level])) {
        return true;
    }
    $tok = (string) ($_POST['spcap'] ?? '');
    $all = $_SESSION['spcap_t'] ?? [];
    $t = $tok !== '' && preg_match('/^[a-f0-9]{32}$/', $tok) ? ($all[$tok] ?? null) : null;
    unset($all[$tok]);
    $_SESSION['spcap_t'] = array_filter($all, fn($x) => $x['exp'] > time());
    return $t && $t['exp'] > time() && $t['scope'] === $scope && $t['key'] === $key;
}

/** Verdacht: viele Aufgaben von derselben IP in kurzer Zeit (oder viele Fehlversuche) → Zusatzaufgabe */
function captcha_suspicious(string $scope): bool
{
    if (!function_exists('throttle_count')) {
        return false;
    }
    [$ipNew] = throttle_count('cap-new', $scope, 10);
    [$ipBad] = throttle_count('cap-bad', $scope, 30);
    return $ipNew >= 6 || $ipBad >= 2;
}

/** Endpunkt (Kopfzeile X-SP-Cap): JSON rein, JSON raus – beendet die Anfrage */
function captcha_handle_request(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SERVER['HTTP_X_SP_CAP'])) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $in = json_decode((string) file_get_contents('php://input'), true);
    $in = is_array($in) ? $in : [];
    $out = static function (array $d, int $code = 200): void {
        http_response_code($code);
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    $a = (string) ($in['a'] ?? '');
    $C = $_SESSION['spcap_c'] ?? [];
    $C = array_filter($C, fn($x) => ($x['t'] ?? 0) > time() - CAP_CHAL_TTL);

    if ($a === 'new') {
        $w = $_SESSION['spcap_w'][(string) ($in['w'] ?? '')] ?? null;
        if (!$w) {
            $out(['error' => 'Bitte lade die Seite neu.'], 410);
        }
        if (function_exists('throttle_blocked') && throttle_blocked('cap-new', $w['scope'], 60, 100000, 10)) {
            $out(['error' => 'Zu viele Anfragen. Bitte warte ein paar Minuten.'], 429);
        }
        if (function_exists('throttle_hit')) {
            throttle_hit('cap-new', $w['scope']);
        }
        $id = bin2hex(random_bytes(8));
        $C[$id] = ['w' => $in['w'], 'scope' => $w['scope'], 'key' => $w['key'], 'level' => $w['level'], 'salt' => bin2hex(random_bytes(12)),
                   'stage' => 'pow', 't' => time(), 'fails' => 0];
        $_SESSION['spcap_c'] = array_slice($C, -20, null, true);
        $out(['id' => $id, 'salt' => $C[$id]['salt'], 'zeros' => CAP_ZEROS]);
    }

    $id = (string) ($in['id'] ?? '');
    $c = $C[$id] ?? null;
    if (!$c) {
        $out(['error' => 'Die Prüfung ist abgelaufen – bitte noch einmal.', 'restart' => true], 410);
    }
    $grant = static function () use (&$C, $id, $c, $out): void {
        unset($C[$id]);
        $_SESSION['spcap_c'] = $C;
        $tok = bin2hex(random_bytes(16));
        $T = array_filter($_SESSION['spcap_t'] ?? [], fn($x) => $x['exp'] > time());
        $T[$tok] = ['scope' => $c['scope'], 'key' => $c['key'], 'exp' => time() + CAP_TOKEN_TTL];
        $_SESSION['spcap_t'] = array_slice($T, -20, null, true);
        $out(['ok' => true, 'token' => $tok]);
    };
    $fail = static function (string $msg, bool $restart = false) use (&$C, $id, $c, $out): void {
        if (function_exists('throttle_hit')) {
            throttle_hit('cap-bad', $c['scope']);
        }
        $C[$id]['fails'] = ($c['fails'] ?? 0) + 1;
        if ($restart || $C[$id]['fails'] >= 6) {
            unset($C[$id]);
            $restart = true;
        }
        $_SESSION['spcap_c'] = $C;
        $out(['error' => $msg, 'restart' => $restart], 422);
    };

    if ($a === 'pow' && $c['stage'] === 'pow') {
        $n = (string) ($in['n'] ?? '');
        if (!preg_match('/^\d{1,12}$/', $n) || !str_starts_with(hash('sha256', $c['salt'] . $n), str_repeat('0', CAP_ZEROS))) {
            $fail('Die Prüfung ist fehlgeschlagen.', true);
        }
        if ($c['level'] !== 'strict' && !captcha_suspicious($c['scope'])) {
            $grant();
        }
        // Zusatzaufgabe „Bild scharf stellen“ – Startstellung weit weg vom Ziel
        $target = round(15 + mt_rand(0, 7000) / 100, 2);
        $C[$id] = array_merge($c, ['stage' => 'focus', 'target' => $target, 'shown' => microtime(true)]);
        $_SESSION['spcap_c'] = $C;
        $out(['next' => 'focus', 'target' => $target, 'start' => $target > 50 ? 3 : 97, 'seed' => mt_rand(1, 999999)]);
    }
    if ($a === 'focus' && $c['stage'] === 'focus') {
        $pos = (float) ($in['pos'] ?? -99);
        $moves = (int) ($in['moves'] ?? 0);
        $elapsed = (microtime(true) - (float) $c['shown']) * 1000;
        if (abs($pos - (float) $c['target']) <= CAP_FOCUS_TOL && $elapsed >= CAP_FOCUS_HOLD && $moves >= 3) {
            $grant();
        }
        $fail('Noch nicht ganz scharf – bitte etwas nachdrehen.');
    }
    if ($a === 'alt' && $c['stage'] === 'focus') {   // ohne Bild: Rechenfrage in Worten
        $num = ['null', 'eins', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun', 'zehn'];
        $x = random_int(2, 8);
        $y = random_int(1, 3);
        $C[$id]['answer'] = $x + $y;
        $_SESSION['spcap_c'] = $C;
        $out(['q' => 'Was ist ' . $num[$x] . ' plus ' . $num[$y] . '? (als Zahl)']);
    }
    if ($a === 'answer' && $c['stage'] === 'focus' && isset($c['answer'])) {
        if ((int) trim((string) ($in['answer'] ?? '')) === (int) $c['answer'] && trim((string) ($in['answer'] ?? '')) !== '') {
            $grant();
        }
        unset($C[$id]['answer']);
        $_SESSION['spcap_c'] = $C;
        $fail('Leider falsch – hier ist eine neue Frage.');
    }
    $out(['error' => 'Ungültige Anfrage.'], 400);
}

/* ---------- Seiten mit Signal-Check (Pagebuilder → Seite → Bot-Schutz) ---------- */
const CAP_PAGE_TTL = 3600;   // einmal bestanden → 1 Std. frei (je Seite)

function captcha_page_passed(string $slug): bool
{
    return ($_SESSION['spcap_pages'][$slug] ?? 0) > time() - CAP_PAGE_TTL;
}

/** Sperrseite vor einer Seite mit Signal-Check. Gibt true zurück, wenn die Seite danach gezeigt werden darf. */
function captcha_page_gate(array $page, string $route, string $selfUrl): bool
{
    $level = (string) ($page['captcha'] ?? 'off');
    if ($level === 'off' || !isset(CAP_LEVELS[$level]) || captcha_page_passed($page['slug'])) {
        return true;
    }
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['spcap_gate'])) {
        if (!hash_equals($_SESSION['csrf'] ?? '', is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '')) {
            $error = 'Die Sitzung ist abgelaufen. Bitte noch einmal.';
        } elseif (captcha_ok('page', $level, $page['slug'])) {
            $_SESSION['spcap_pages'][$page['slug']] = time();
            header('Location: ' . $selfUrl, true, 303);
            exit;
        } else {
            $error = 'Die Prüfung ist abgelaufen. Bitte noch einmal.';
        }
    }
    header('Cache-Control: no-store, private');
    page_start([
        'title' => $page['title'], 'section' => $route, 'tag' => $page['menuLabel'] ?: $page['title'], 'noindex' => true,
    ] + (function_exists('pb_page_bg') ? pb_page_bg($page) : []));
    ?>
    <section class="panel pg-lock sp-cap-gate">
        <span class="pg-lock-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg></span>
        <span class="tag">Kurze Prüfung</span>
        <h1 class="h2"><?= e($page['title']) ?></h1>
        <p class="muted">Bitte bestätige kurz, dass du kein Bot bist – danach geht es direkt weiter.</p>
        <form method="post" class="sp-cap-gate-form" action="<?= e($selfUrl) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="spcap_gate" value="1">
            <?= captcha_widget('page', $level, $page['slug'], true) ?>
            <button class="btn btn-primary" type="submit">Weiter zur Seite</button>
        </form>
        <?php if ($error !== ''): ?><p class="pg-lock-err" role="alert"><?= e($error) ?></p><?php endif; ?>
    </section>
    <?php
    page_end();
    return false;
}
