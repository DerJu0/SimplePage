<?php
/* =====================================================================
   SimplePage – E-Mail-Versand über SMTP (Zugangsdaten aus der .env)
   MAIL_HOST, MAIL_PORT (587 = STARTTLS, 465 = SSL), MAIL_USER, MAIL_PASS, optional MAIL_FROM.
   Ohne MAIL_HOST wird PHPs mail() benutzt (wie bisher).
   Kein externes Paket nötig; Text + HTML als multipart/alternative.
   ===================================================================== */
declare(strict_types=1);

/** Absender-Adresse: MAIL_FROM aus der .env, sonst das SMTP-Konto (falls E-Mail), sonst config.php */
function mail_from(): string
{
    foreach ([env('MAIL_FROM', ''), env('MAIL_USER', ''), MAIL_FROM] as $a) {
        if (filter_var((string) $a, FILTER_VALIDATE_EMAIL)) {
            return (string) $a;
        }
    }
    return MAIL_FROM;
}

function mail_header_text(string $s): string
{
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/* ---------------------------------------------------------------------
   E-Mail-Warteschlange (sp_mail_queue, Schema 14): jede Mail wird (verschlüsselt) protokolliert und sofort versendet.
   Klappt das nicht (SMTP-Server nicht erreichbar …), versucht mail_queue_run() es erneut – nach 5, 15, 45 Min., 2 und 6 Std.
   (aufgerufen nach Seitenaufrufen, ops_maintenance). Nach 6 Versuchen „aufgegeben“; in der Verwaltung (Einstellungen →
   E-Mail-Versand) lassen sich Mails ansehen, erneut senden und löschen.
   --------------------------------------------------------------------- */
const MAIL_RETRY_MIN = [5, 15, 45, 120, 360];   // Wartezeit vor dem 2., 3. … Versuch

/**
 * E-Mail senden. $opt: from_name, reply_to, html (optional), sonst nur Text.
 * Gibt true zurück, wenn der Server die Nachricht angenommen hat. Fehler landen im PHP-Fehlerprotokoll (ohne Passwort)
 * und die Mail bleibt in der Warteschlange für weitere Versuche.
 */
function send_mail(string $to, string $subject, string $text, array $opt = []): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
        return false;
    }
    $qid = mail_queue_add($to, $subject, $text, $opt);
    [$ok, $err] = mail_deliver($to, $subject, $text, $opt);
    if ($qid) {
        mail_queue_result($qid, $ok, $err, 0);
    }
    return $ok;
}

/** In die Warteschlange eintragen (0 = ohne Datenbank) */
function mail_queue_add(string $to, string $subject, string $text, array $opt): int
{
    if (!function_exists('db_ok') || !db_ok()) {
        return 0;
    }
    try {
        db()->prepare("INSERT INTO sp_mail_queue (to_enc, to_hash, subject_enc, body_enc, status, attempts, created_at) VALUES (?, ?, ?, ?, 'pending', 0, NOW())")
            ->execute([enc($to), bidx($to), enc(mb_substr($subject, 0, 900)), encj(['text' => $text, 'opt' => array_intersect_key($opt, array_flip(['from_name', 'reply_to', 'html', 'attach']))])]);
        return (int) db()->lastInsertId();
    } catch (Throwable $e) {
        return 0;   // Tabelle fehlt (noch) → trotzdem senden
    }
}

/** Ergebnis eines Versuchs speichern; $attemptsBefore = bisherige Versuche */
function mail_queue_result(int $id, bool $ok, string $err, int $attemptsBefore): void
{
    try {
        $n = $attemptsBefore + 1;
        if ($ok) {
            db()->prepare("UPDATE sp_mail_queue SET status = 'sent', attempts = ?, error_enc = NULL, next_try = NULL, sent_at = NOW() WHERE id = ?")->execute([$n, $id]);
        } else {
            $wait = MAIL_RETRY_MIN[$n - 1] ?? null;
            db()->prepare('UPDATE sp_mail_queue SET status = ?, attempts = ?, error_enc = ?, next_try = ' . ($wait ? 'NOW() + INTERVAL ' . (int) $wait . ' MINUTE' : 'NULL') . ' WHERE id = ?')
                ->execute([$wait ? 'failed' : 'dead', $n, enc(mb_substr($err ?: 'Unbekannter Fehler', 0, 500)), $id]);
        }
    } catch (Throwable $e) {
        error_log('SimplePage Mail-Warteschlange: ' . $e->getMessage());
    }
}

/** Fällige fehlgeschlagene Mails erneut senden (höchstens 10 pro Durchlauf) */
function mail_queue_run(): int
{
    $n = 0;
    try {
        $rows = db()->query("SELECT id FROM sp_mail_queue WHERE status = 'failed' AND next_try <= NOW() ORDER BY next_try LIMIT 10")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $id) {
            if (mail_queue_send((int) $id)) {
                $n++;
            }
        }
    } catch (Throwable $e) {
        error_log('SimplePage Mail-Warteschlange: ' . $e->getMessage());
    }
    return $n;
}

/** Eine Mail aus der Warteschlange (erneut) senden – gibt true zurück, wenn verschickt */
function mail_queue_send(int $id): bool
{
    $st = db()->prepare('SELECT * FROM sp_mail_queue WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        return false;
    }
    $to = ed($r['to_enc']);
    $body = decj($r['body_enc']);
    if ($to === '' || !is_array($body)) {
        mail_queue_result($id, false, 'Mail nicht lesbar (Schlüssel?)', 99);
        return false;
    }
    // gegen doppelten Versand bei gleichzeitigen Aufrufen: erst „belegen“
    $lock = db()->prepare("UPDATE sp_mail_queue SET status = 'sending' WHERE id = ? AND status IN ('failed','dead','pending')");
    $lock->execute([$id]);
    if (!$lock->rowCount()) {
        return false;
    }
    [$ok, $err] = mail_deliver($to, ed($r['subject_enc']), (string) ($body['text'] ?? ''), is_array($body['opt'] ?? null) ? $body['opt'] : []);
    mail_queue_result($id, $ok, $err, (int) $r['attempts']);
    return $ok;
}

/** Warteschlange für die Verwaltung */
function mail_queue_list(string $status = '', int $limit = 100): array
{
    $w = in_array($status, ['sent', 'failed', 'dead', 'pending'], true) ? ($status === 'failed' ? " WHERE status IN ('failed','sending')" : ' WHERE status = ' . db()->quote($status)) : '';
    $rows = db()->query('SELECT id, to_enc, subject_enc, status, attempts, error_enc, next_try, created_at, sent_at FROM sp_mail_queue' . $w . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)))->fetchAll();
    return array_map(fn($r) => ['id' => (int) $r['id'], 'to' => ed($r['to_enc']), 'subject' => ed($r['subject_enc']), 'status' => $r['status'],
        'attempts' => (int) $r['attempts'], 'error' => ed($r['error_enc']), 'next' => $r['next_try'], 'created' => $r['created_at'], 'sent' => $r['sent_at']], $rows);
}

/**
 * Die eigentliche Zustellung (ohne Warteschlange). Gibt [erfolgreich, Fehlertext] zurück.
 */
function mail_deliver(string $to, string $subject, string $text, array $opt = []): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
        return [false, 'Ungültige Empfänger-Adresse'];
    }
    // Nur für Test-Skripte (Kommandozeile): Mails in eine Datei schreiben statt zu senden ('fail' = Fehlschlag simulieren)
    if (defined('SP_MAIL_CAPTURE') && PHP_SAPI === 'cli') {
        if (SP_MAIL_CAPTURE === 'fail') {
            return [false, 'Testfehler (simuliert)'];
        }
        file_put_contents((string) SP_MAIL_CAPTURE, "TO: $to\nSUBJECT: $subject\n$text\n=====\n", FILE_APPEND);
        return [true, ''];
    }
    $from = mail_from();
    $fromName = mail_header_text((string) ($opt['from_name'] ?? (function_exists('site_name') ? site_name() : SITE_NAME)));
    $reply = (string) ($opt['reply_to'] ?? '');
    $domain = substr(strrchr($from, '@') ?: '@localhost', 1);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . mail_header_text($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'X-Mailer: SimplePage',
    ];
    if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n]/', $reply)) {
        $headers[] = 'Reply-To: <' . $reply . '>';
    }
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if (!empty($opt['html'])) {
        $b = 'sp-' . bin2hex(random_bytes(10));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        $body = "--$b\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n" . chunk_split(base64_encode($text), 76, "\n")
              . "--$b\nContent-Type: text/html; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n" . chunk_split(base64_encode((string) $opt['html']), 76, "\n")
              . "--$b--\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text), 76, "\n");
    }
    // Anhänge ($opt['attach'] = [['name' => …, 'type' => …, 'data' => base64]]): Inhalt oben wird erster Teil von multipart/mixed
    $att = array_values(array_filter(is_array($opt['attach'] ?? null) ? $opt['attach'] : [], fn($a) => is_array($a) && !empty($a['data']) && !empty($a['name'])));
    if ($att) {
        $m = 'spm-' . bin2hex(random_bytes(10));
        $inner = array_values(array_filter($headers, fn($l) => str_starts_with($l, 'Content-')));
        $headers = array_values(array_filter($headers, fn($l) => !str_starts_with($l, 'Content-')));
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $m . '"';
        $out = "--$m\n" . implode("\n", $inner) . "\n\n" . $body;
        foreach ($att as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $a['name']);
            $type = preg_match('~^[a-z]+/[a-z0-9.+-]+$~i', (string) ($a['type'] ?? '')) ? $a['type'] : 'application/octet-stream';
            $out .= "--$m\nContent-Type: $type; name=\"$name\"\nContent-Transfer-Encoding: base64\nContent-Disposition: attachment; filename=\"$name\"\n\n"
                . chunk_split(preg_replace('/\s+/', '', (string) $a['data']), 76, "\n");
        }
        $body = $out . "--$m--\n";
    }

    $host = trim((string) env('MAIL_HOST', ''));
    if ($host === '') {   // kein SMTP eingerichtet → mail() des Servers
        $h = array_values(array_filter($headers, fn($l) => !preg_match('/^(To|Subject):/', $l)));
        $ok = @mail($to, mail_header_text($subject), str_replace("\n", "\r\n", $body), implode("\r\n", $h));
        return [$ok, $ok ? '' : 'mail() des Servers hat die Nachricht nicht angenommen'];
    }
    try {
        smtp_send($host, (int) (env('MAIL_PORT', '587') ?: 587), (string) env('MAIL_USER', ''), (string) env('MAIL_PASS', ''),
            $from, $to, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $body));
        return [true, ''];
    } catch (Throwable $e) {
        error_log('SimplePage Mail an ' . preg_replace('/^[^@]{0,3}[^@]*/', '***', $to) . ': ' . $e->getMessage());
        return [false, $e->getMessage()];
    }
}

/** Minimaler SMTP-Client: EHLO, STARTTLS (bzw. SSL bei Port 465), AUTH LOGIN, MAIL/RCPT/DATA */
function smtp_send(string $host, int $port, string $user, string $pass, string $from, string $to, string $data): void
{
    $ssl = $port === 465;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("Verbindung zu $host:$port fehlgeschlagen ($errstr)");
    }
    stream_set_timeout($fp, 15);
    $read = function () use ($fp): array {
        $msg = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $msg .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return [(int) substr($msg, 0, 3), trim($msg)];
    };
    $cmd = function (string $c, array $ok, string $label = '') use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException('SMTP ' . ($label ?: strtok($c, ' ')) . ': ' . $msg);
        }
        return $msg;
    };
    try {
        [$code, $msg] = $read();
        if ($code !== 220) {
            throw new RuntimeException('SMTP Begrüßung: ' . $msg);
        }
        $me = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        $ehlo = $cmd('EHLO ' . $me, [250]);
        if (!$ssl && stripos($ehlo, 'STARTTLS') !== false) {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))) {
                throw new RuntimeException('STARTTLS fehlgeschlagen');
            }
            $ehlo = $cmd('EHLO ' . $me, [250]);
        } elseif (!$ssl && $user !== '') {
            throw new RuntimeException('Server bietet keine Verschlüsselung an – Anmeldung abgebrochen');
        }
        if ($user !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($user), [334], 'AUTH Benutzer');
            $cmd(base64_encode($pass), [235], 'AUTH Passwort');
        }
        $cmd('MAIL FROM:<' . $from . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $data = preg_replace('/^\./m', '..', $data);   // Punkt am Zeilenanfang verdoppeln (Dot-Stuffing)
        $cmd($data . "\r\n.", [250], 'DATA Ende');
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/** Einfache HTML-Mail im SimplePage-Stil: Titel, Absätze (Text wird escaped), optionale Tabelle [Bezeichnung => Wert] */
function mail_html(string $title, array $paragraphs, array $rows = [], string $foot = ''): string
{
    $acc = function_exists('cfg') && preg_match('/^#[0-9a-f]{6}$/i', (string) cfg('accent')) ? (string) cfg('accent') : '#2f6bff';
    $esc = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $p = implode('', array_map(fn($t) => '<p style="margin:0 0 14px;line-height:1.55">' . nl2br($esc($t)) . '</p>', $paragraphs));
    $tr = implode('', array_map(fn($k, $v) => '<tr><td style="padding:7px 14px 7px 0;color:#7a7d85;font-size:12px;text-transform:uppercase;letter-spacing:.08em;white-space:nowrap;vertical-align:top">'
        . $esc($k) . '</td><td style="padding:7px 0;color:#17181b">' . nl2br($esc($v)) . '</td></tr>', array_keys($rows), $rows));
    return '<!doctype html><html lang="de"><body style="margin:0;background:#f1f2f4;font-family:Arial,Helvetica,sans-serif;color:#17181b">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f2f4;padding:28px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden">'
        . '<tr><td style="background:#0b0c0e;padding:18px 26px;color:#fff;font-weight:700;letter-spacing:.18em;font-size:13px">' . htmlspecialchars(mb_strtoupper(function_exists('site_name') ? site_name() : SITE_NAME), ENT_QUOTES, 'UTF-8')
        . '<span style="display:inline-block;width:26px;height:3px;background:' . $acc . ';margin-left:12px;vertical-align:middle"></span></td></tr>'
        . '<tr><td style="padding:26px">'
        . '<h1 style="margin:0 0 16px;font-size:20px;line-height:1.25">' . $esc($title) . '</h1>' . $p
        . ($tr ? '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:6px 0 4px;border-top:1px solid #e6e7ea;width:100%">' . $tr . '</table>' : '')
        . '</td></tr>'
        . ($foot !== '' ? '<tr><td style="padding:14px 26px 22px;color:#7a7d85;font-size:12px;line-height:1.5;border-top:1px solid #eeeff1">' . nl2br($esc($foot)) . '</td></tr>' : '')
        . '</table></td></tr></table></body></html>';
}
