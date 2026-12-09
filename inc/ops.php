<?php
/* =====================================================================
   SimplePage – Betrieb: Sitzungen, Änderungsprotokoll, Aufbewahrung (Schema 14)
   - Sitzungen (sp_sessions): jede Anmeldung an der Verwaltung ist eine Zeile (Gerät, Adresse, zuletzt aktiv).
     Im Konto lassen sich einzelne oder alle anderen Sitzungen beenden – das Gerät ist beim nächsten Klick abgemeldet.
   - Änderungsprotokoll (sp_audit): jede erfolgreiche Änderung über die Schnittstellen (Verwaltung, Fileserver, Rechnungen)
     wird mit Benutzer, Bereich, Aktion und Ziel festgehalten – zentral über pb_json() (audit_request()).
   - Aufbewahrung (Einstellungen → Datenschutz): alte Anfragen, Aktivitäten, Protokolle und Mails automatisch löschen.
   Alles Lesbare liegt verschlüsselt in der Datenbank (inc/crypto.php).
   ===================================================================== */
declare(strict_types=1);

/* ---------------------------------------------------------------------
   Sitzungen
   --------------------------------------------------------------------- */
const SESS_IDLE = 4 * 3600;   // wie PB_SESSION_TTL: nach 4 Std. ohne Aktivität abgelaufen

function sess_hash(string $t): string
{
    return hash('sha256', $t);
}

function sess_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function sess_ua(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
}

/** Neue Sitzung für den Benutzer (bei der Anmeldung) */
function sess_start(int $userId): void
{
    $t = bin2hex(random_bytes(24));
    $_SESSION['pb_sid'] = $t;
    try {
        db()->prepare('INSERT INTO sp_sessions (user_id, token_hash, ip_enc, ua_enc, created_at, last_seen) VALUES (?, ?, ?, ?, NOW(), NOW())')
            ->execute([$userId, sess_hash($t), enc(sess_ip()), enc(sess_ua())]);
    } catch (Throwable $e) {
        error_log('SimplePage Sitzung anlegen: ' . $e->getMessage());
    }
}

/** Ist die Sitzung noch gültig (nicht beendet)? Aktualisiert „zuletzt aktiv“ höchstens einmal pro Minute. */
function sess_check(int $userId): bool
{
    $t = (string) ($_SESSION['pb_sid'] ?? '');
    try {
        if ($t === '') {   // Anmeldung von vor dem Update → Sitzung nachträglich anlegen statt abzumelden
            sess_start($userId);
            return true;
        }
        $st = db()->prepare('SELECT id, user_id, revoked_at, last_seen FROM sp_sessions WHERE token_hash = ?');
        $st->execute([sess_hash($t)]);
        $r = $st->fetch();
        if (!$r) {   // Zeile fehlt (z. B. nach dem Wiederherstellen eines Backups) → neu anlegen
            sess_start($userId);
            return true;
        }
        if ($r['revoked_at'] !== null || (int) $r['user_id'] !== $userId) {
            return false;
        }
        if (strtotime((string) $r['last_seen']) < time() - 60) {
            db()->prepare('UPDATE sp_sessions SET last_seen = NOW(), ip_enc = ?, ua_enc = ? WHERE id = ?')->execute([enc(sess_ip()), enc(sess_ua()), (int) $r['id']]);
        }
        return true;
    } catch (Throwable $e) {
        return true;   // Tabelle (noch) nicht da → nicht aussperren
    }
}

/** Eigene Sitzung beenden (Abmelden) */
function sess_end(): void
{
    $t = (string) ($_SESSION['pb_sid'] ?? '');
    unset($_SESSION['pb_sid']);
    if ($t === '') {
        return;
    }
    try {
        db()->prepare('UPDATE sp_sessions SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL')->execute([sess_hash($t)]);
    } catch (Throwable $e) {
        /* egal */
    }
}

/** Aktive Sitzungen (nicht beendet, in den letzten 4 Std. aktiv); $userId = null → alle (für Administratoren) */
function sess_list(?int $userId): array
{
    $cur = sess_hash((string) ($_SESSION['pb_sid'] ?? ''));
    $sql = 'SELECT s.id, s.user_id, s.token_hash, s.ip_enc, s.ua_enc, s.created_at, s.last_seen, u.username, u.name_enc
        FROM sp_sessions s LEFT JOIN sp_users u ON u.id = s.user_id
        WHERE s.revoked_at IS NULL AND s.last_seen > NOW() - INTERVAL ' . (int) SESS_IDLE . ' SECOND' . ($userId !== null ? ' AND s.user_id = ' . (int) $userId : '')
        . ' ORDER BY s.last_seen DESC LIMIT 200';
    return array_map(fn($r) => ['id' => (int) $r['id'], 'userId' => (int) $r['user_id'], 'user' => user_display_name($r) ?: '–',
        'ip' => ed($r['ip_enc']), 'agent' => ed($r['ua_enc']), 'created' => $r['created_at'], 'seen' => $r['last_seen'],
        'current' => hash_equals((string) $r['token_hash'], $cur)], db()->query($sql)->fetchAll());
}

/** Eine Sitzung beenden; $userId: nur Sitzungen dieses Benutzers (null = jede, für Administratoren). Gibt true zurück, wenn beendet. */
function sess_revoke(int $id, ?int $userId): bool
{
    $st = db()->prepare('UPDATE sp_sessions SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL' . ($userId !== null ? ' AND user_id = ' . (int) $userId : ''));
    $st->execute([$id]);
    return $st->rowCount() > 0;
}

/** Alle Sitzungen eines Benutzers beenden – optional außer der eigenen (z. B. nach Passwortänderung) */
function sess_revoke_user(int $userId, bool $exceptCurrent = true): int
{
    $cur = sess_hash((string) ($_SESSION['pb_sid'] ?? ''));
    $st = db()->prepare('UPDATE sp_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL' . ($exceptCurrent ? ' AND token_hash <> ?' : ''));
    $st->execute($exceptCurrent ? [$userId, $cur] : [$userId]);
    return $st->rowCount();
}

/* ---------------------------------------------------------------------
   Änderungsprotokoll
   --------------------------------------------------------------------- */
/** Bezeichnungen der Aktionen (Bereich:Aktion) für die Anzeige */
const AUDIT_LABELS = [
    'verwaltung:save' => 'Seite gespeichert', 'verwaltung:delete' => 'Seite gelöscht', 'verwaltung:nav_save' => 'Navigation geändert',
    'verwaltung:upload' => 'Bild hochgeladen', 'verwaltung:media_delete' => 'Bild gelöscht', 'verwaltung:media_cleanup' => 'Ungenutzte Bilder gelöscht',
    'verwaltung:media_meta' => 'Mediathek: Ordner/Schlagwörter geändert', 'verwaltung:media_folder' => 'Mediathek: Ordner geändert',
    'verwaltung:entry_save' => 'Inhalt gespeichert', 'verwaltung:entry_delete' => 'Inhalt gelöscht', 'verwaltung:entry_reorder' => 'Reihenfolge geändert',
    'verwaltung:fs_import' => 'Bilder aus dem Fileserver übernommen', 'verwaltung:client_save' => 'Kundenakte gespeichert', 'verwaltung:client_delete' => 'Kundenakte gelöscht',
    'verwaltung:client_access_save' => 'Kundenzugang gespeichert', 'verwaltung:client_access_delete' => 'Kundenzugang gelöscht', 'verwaltung:client_comment' => 'Kommentar beantwortet',
    'verwaltung:client_subdomain' => 'Kunden-Subdomain angelegt', 'verwaltung:client_subdomain_delete' => 'Kunden-Subdomain entfernt',
    'verwaltung:client_doc_save' => 'Angebot/Vertrag gespeichert', 'verwaltung:client_doc_send' => 'Angebot/Vertrag freigegeben', 'verwaltung:client_doc_delete' => 'Angebot/Vertrag gelöscht',
    'verwaltung:client_doc_withdraw' => 'Angebot/Vertrag zurückgezogen',
    'verwaltung:subdomain_create' => 'Subdomain angelegt', 'verwaltung:subdomain_delete' => 'Subdomain entfernt', 'verwaltung:message_status' => 'Anfrage-Status geändert',
    'verwaltung:message_delete' => 'Anfrage gelöscht', 'verwaltung:preview_link' => 'Vorschau-Link erstellt', 'verwaltung:post_page' => 'Beitragsseite angelegt',
    'verwaltung:backup_create' => 'Backup erstellt', 'verwaltung:backup_delete' => 'Backup gelöscht', 'verwaltung:backup_upload' => 'Backup hochgeladen',
    'verwaltung:backup_restore' => 'Backup wiederhergestellt', 'verwaltung:bg_image_save' => 'Hintergrundbild gespeichert', 'verwaltung:bg_image_delete' => 'Hintergrundbild gelöscht',
    'verwaltung:template_save' => 'Seiten-Vorlage gespeichert', 'verwaltung:template_delete' => 'Seiten-Vorlage gelöscht', 'verwaltung:collection_save' => 'Inhaltsart gespeichert',
    'verwaltung:collection_delete' => 'Inhaltsart entfernt', 'verwaltung:collection_restore' => 'Inhaltsart wiederhergestellt', 'verwaltung:settings_save' => 'Einstellungen gespeichert',
    'verwaltung:password' => 'Eigenes Konto geändert', 'verwaltung:user_create' => 'Zugang angelegt', 'verwaltung:user_update' => 'Rechte geändert', 'verwaltung:user_delete' => 'Zugang gelöscht',
    'verwaltung:session_revoke' => 'Sitzung beendet', 'verwaltung:sessions_revoke' => 'Andere Sitzungen beendet', 'verwaltung:mail_retry' => 'E-Mail erneut gesendet',
    'verwaltung:mail_delete' => 'E-Mail aus der Warteschlange gelöscht', 'verwaltung:privacy_delete' => 'Personenbezogene Daten gelöscht (DSGVO)',
    'verwaltung:privacy_export' => 'Datenauskunft erstellt (DSGVO)', 'verwaltung:cpanel_test' => 'cPanel-Verbindung getestet',
    'verwaltung:api_toggle' => 'API an-/ausgeschaltet', 'verwaltung:api_key_create' => 'API-Schlüssel angelegt', 'verwaltung:api_key_update' => 'API-Schlüssel geändert',
    'verwaltung:api_key_delete' => 'API-Schlüssel gelöscht', 'verwaltung:webhook_save' => 'Webhook gespeichert', 'verwaltung:webhook_delete' => 'Webhook gelöscht',
    'verwaltung:webhook_test' => 'Webhook-Testnachricht gesendet', 'verwaltung:webhook_retry' => 'Webhook-Zustellung erneut gesendet',
    'konto:login' => 'Angemeldet', 'konto:logout' => 'Abgemeldet', 'verwaltung:logout' => 'Abgemeldet',
    'fileserver:mkdir' => 'Ordner angelegt', 'fileserver:upload_init' => 'Datei hochgeladen', 'fileserver:rename' => 'Umbenannt', 'fileserver:move' => 'Verschoben',
    'fileserver:delete' => 'Gelöscht', 'fileserver:share_create' => 'Freigabe-Link erstellt', 'fileserver:share_delete' => 'Freigabe-Link gelöscht',
    'fileserver:expire_set' => 'Automatisches Löschen festgelegt', 'fileserver:uplink_create' => 'Upload-Link erstellt', 'fileserver:uplink_delete' => 'Upload-Link gelöscht',
    'rechnungen:save' => 'Rechnungsentwurf gespeichert', 'rechnungen:delete' => 'Rechnungsentwurf gelöscht', 'rechnungen:duplicate' => 'Rechnung dupliziert',
    'rechnungen:finalize' => 'Rechnung abgeschlossen', 'rechnungen:paid' => 'Zahlungsstatus geändert', 'rechnungen:cancel' => 'Rechnung storniert',
    'rechnungen:dunning_create' => 'Mahnung erstellt', 'rechnungen:customer_save' => 'Rechnungs-Kunde gespeichert', 'rechnungen:customer_delete' => 'Rechnungs-Kunde ausgeblendet',
    'rechnungen:settings_save' => 'Firmendaten geändert', 'rechnungen:logo' => 'Logo geändert',
];
const AUDIT_AREAS = ['verwaltung' => 'Verwaltung', 'fileserver' => 'Fileserver', 'rechnungen' => 'Rechnungen', 'konto' => 'Anmeldung'];
/** Nicht protokolliert (Hilfsaufrufe ohne echte Änderung oder zu häufig) */
const AUDIT_SKIP = ['logout', 'upload_chunk', 'thumb_put', 'upload_variant', 'client_comments_seen', 'preview', 'dunning_preview', 'subdomain_check', 'cpanel_https', 'cpanel_autossl'];

/** Eintrag schreiben */
function audit(string $area, string $action, string $target = '', array $detail = [], ?array $user = null): void
{
    if (!function_exists('db_ok') || !db_ok()) {
        return;
    }
    try {
        $me = $user ?? (function_exists('pb_me') ? pb_me() : null);
        db()->prepare('INSERT INTO sp_audit (user_id, user_enc, area, action, target_enc, detail_enc, ip_enc, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([$me ? (int) $me['id'] : null, $me ? enc((string) $me['username']) : null, mb_substr($area, 0, 20), mb_substr($action, 0, 40),
                $target !== '' ? enc(mb_substr($target, 0, 400)) : null, $detail ? encj($detail) : null, enc(sess_ip())]);
    } catch (Throwable $e) {
        error_log('SimplePage Protokoll: ' . $e->getMessage());
    }
}

/** Anfrage vormerken: pb_json() schreibt den Eintrag, wenn die Antwort erfolgreich war (kein Fehler, Status < 400) */
function audit_request(string $area, string $action, array $in): void
{
    if ($action !== '' && !in_array($action, AUDIT_SKIP, true)) {
        $GLOBALS['SP_AUDIT'] = ['area' => $area, 'action' => $action, 'in' => $in];
    }
}

/** von pb_json() aufgerufen */
function audit_flush($out, int $code): void
{
    $a = $GLOBALS['SP_AUDIT'] ?? null;
    unset($GLOBALS['SP_AUDIT']);
    if (!$a || $code >= 400 || (is_array($out) && isset($out['error']))) {
        return;
    }
    audit($a['area'], $a['action'], audit_target($a['in'], is_array($out) ? $out : []), audit_detail($a['in']));
}

/** Lesbares Ziel einer Änderung aus der Anfrage (bzw. Antwort): Seitentitel, Name, Pfad, Nummer … */
function audit_target(array $in, array $out): string
{
    if (is_array($in['page'] ?? null)) {
        return trim((string) ($in['page']['title'] ?? '') . ' (/' . ($in['page']['slug'] ?? '') . ')');
    }
    if (isset($in['path'], $in['name']) && is_scalar($in['path']) && is_scalar($in['name'])) {   // Fileserver: Umbenennen / Ordner anlegen
        return ((string) $in['path'] === '' ? '/' : (string) $in['path']) . ' → ' . $in['name'];
    }
    foreach (['title', 'name', 'label', 'username', 'login', 'company', 'slug', 'original', 'path', 'to', 'number', 'email', 'file', 'key', 'c'] as $k) {
        if (isset($in[$k]) && is_scalar($in[$k]) && trim((string) $in[$k]) !== '') {
            $v = (string) $in[$k];
            if ($k === 'to' && isset($in['paths']) && is_array($in['paths'])) {
                return implode(', ', array_slice(array_map('strval', $in['paths']), 0, 3)) . ' → ' . ($v === '' ? '/' : $v);
            }
            return $v;
        }
    }
    if (isset($in['paths']) && is_array($in['paths'])) {
        return implode(', ', array_slice(array_map('strval', $in['paths']), 0, 5)) . (count($in['paths']) > 5 ? ' …' : '');
    }
    foreach (['client', 'customer', 'entry', 'invoice'] as $k) {   // Antwort: gespeicherter Datensatz
        if (is_array($out[$k] ?? null)) {
            $o = $out[$k];
            $t = (string) ($o['number'] ?? $o['company'] ?? $o['title'] ?? $o['name'] ?? '');
            if (isset($o['data']['title'])) $t = (string) $o['data']['title'];
            if (trim($t) !== '') return $t;
        }
    }
    if (isset($in['id']) && is_scalar($in['id'])) {
        return '#' . $in['id'];
    }
    return '';
}

/** Kurze Einzelheiten ohne Passwörter, Tokens, Bankdaten oder große Inhalte */
function audit_detail(array $in): array
{
    $out = [];
    foreach ($in as $k => $v) {
        // hookUrl: Webhook-Adresse (bei Discord mit geheimem Schlüssel darin) – nie ins Protokoll
        if (count($out) >= 20 || !is_string($k) || preg_match('/pass|pw|^new$|current|credential|token|csrf|secret|iban|bic|key|^a$|text|body|message|hookurl/i', $k)) {
            continue;
        }
        if (is_bool($v) || is_int($v) || is_float($v)) {
            $out[$k] = $v;
        } elseif (is_string($v) && mb_strlen($v) <= 120) {
            $out[$k] = $v;
        } elseif (is_array($v)) {
            $out[$k] = '[' . count($v) . ']';
        }
    }
    return $out;
}

/** Einträge für die Anzeige (Filter: Bereich, Benutzer, Suche im Ziel) */
function audit_list(int $limit = 100, int $offset = 0, string $area = '', int $userId = 0, string $q = ''): array
{
    $w = [];
    $p = [];
    if ($area !== '' && isset(AUDIT_AREAS[$area])) { $w[] = 'area = ?'; $p[] = $area; }
    if ($userId > 0) { $w[] = 'user_id = ?'; $p[] = $userId; }
    $sql = 'SELECT * FROM sp_audit' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC';
    $q = mb_strtolower(trim($q));
    // Ziel/Benutzer sind verschlüsselt → bei einer Suche in PHP filtern (höchstens 5000 Einträge durchsuchen)
    $sql .= $q !== '' ? ' LIMIT 5000' : ' LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset);
    $st = db()->prepare($sql);
    $st->execute($p);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $e = ['id' => (int) $r['id'], 'user' => ed($r['user_enc']) ?: '–', 'userId' => (int) $r['user_id'], 'area' => $r['area'], 'areaLabel' => AUDIT_AREAS[$r['area']] ?? $r['area'],
            'action' => $r['action'], 'label' => AUDIT_LABELS[$r['area'] . ':' . $r['action']] ?? $r['action'], 'target' => ed($r['target_enc']),
            'detail' => decj($r['detail_enc']) ?: null, 'ip' => ed($r['ip_enc']), 'time' => $r['created_at']];
        if ($q !== '' && !str_contains(mb_strtolower($e['target'] . ' ' . $e['user'] . ' ' . $e['label'] . ' ' . $e['areaLabel']), $q)) {
            continue;
        }
        $rows[] = $e;
    }
    if ($q !== '') {
        $rows = array_slice($rows, max(0, $offset), max(1, min(500, $limit)));
    }
    return $rows;
}

/* ---------------------------------------------------------------------
   Wartung: Aufbewahrungsfristen (Einstellungen → Datenschutz) + Mail-Warteschlange
   --------------------------------------------------------------------- */
/** Nach Seitenaufrufen (index.php): Mails erneut versuchen (alle 5 Min.), alte Daten löschen (alle 6 Std.), Webhooks (jede Minute) */
function ops_maintenance(): void
{
    if (!function_exists('db_ok') || !db_ok()) {
        return;
    }
    $dir = ROOT . '/storage';
    if (!is_dir($dir)) {
        return;
    }
    $mark = fn(string $n, int $sec) => !is_file("$dir/.$n") || filemtime("$dir/.$n") < time() - $sec ? (@touch("$dir/.$n") || true) : false;
    if ($mark('mailq', 300)) {
        require_once __DIR__ . '/mailer.php';
        mail_queue_run();
    }
    if ($mark('retention', 6 * 3600)) {
        retention_run();
    }
    // Webhooks (inc/webhooks.php): fehlgeschlagene erneut senden, geplante Beiträge/Seiten erkennen – höchstens jede Minute
    if ($mark('webhooks', 60)) {
        require_once __DIR__ . '/webhooks.php';
        if (wh_cfg()['hooks']) {
            wh_scan();
            wh_run(10);
        }
    }
}

/** Alte Daten löschen – Fristen aus Einstellungen → Datenschutz (0 = nie automatisch) */
function retention_run(): array
{
    $n = [];
    $months = fn(string $k) => max(0, (int) (function_exists('cfg') ? cfg($k) : 0));
    try {
        $pdo = db();
        $n['sessions'] = $pdo->exec('DELETE FROM sp_sessions WHERE (revoked_at IS NOT NULL AND revoked_at < NOW() - INTERVAL 30 DAY) OR last_seen < NOW() - INTERVAL 30 DAY');
        $n['live'] = $pdo->exec('DELETE FROM sp_live WHERE t < ' . (time() - 86400));   // Live-Zugriffe: fest 24 Stunden (inc/live.php)
        if ($d = $months('keepAudit')) $n['audit'] = $pdo->exec('DELETE FROM sp_audit WHERE created_at < NOW() - INTERVAL ' . $d . ' DAY');
        if ($d = $months('keepMail')) $n['mail'] = $pdo->exec("DELETE FROM sp_mail_queue WHERE status IN ('sent','dead') AND created_at < NOW() - INTERVAL " . $d . ' DAY');
        if ($m = $months('keepMessages')) $n['messages'] = $pdo->exec('DELETE FROM sp_messages WHERE created_at < NOW() - INTERVAL ' . $m . ' MONTH');
        if (is_dir(ROOT . '/uploads/_og')) {   // alte Teilen-Vorschauen (werden bei Bedarf neu erzeugt)
            require_once __DIR__ . '/ogimage.php';
            $n['og'] = og_prune();
        }
    } catch (Throwable $e) {
        error_log('SimplePage Aufbewahrung: ' . $e->getMessage());
    }
    return $n;
}
