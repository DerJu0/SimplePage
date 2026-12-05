<?php
/* =====================================================================
   SimplePage – Datenbank (MySQL/MariaDB über PDO)
   Zugangsdaten kommen aus der .env (env() in inc/config.php: DB_HOST, DB_NAME, DB_USER, DB_PASS,
   optional DB_PORT). Gesucht wird zuerst eine Ebene ÜBER dem Webordner
   (empfohlen für den Live-Server), dann im Projektordner.
   Die Tabellen legt db() beim ersten Zugriff selbst an.
   ===================================================================== */
declare(strict_types=1);

require_once __DIR__ . '/crypto.php';   // alle Inhalte liegen verschlüsselt in der Datenbank (Schema 13)

/** Verbindung (einmal pro Aufruf). Wirft PDOException, wenn die DB nicht erreichbar ist. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        env('DB_HOST', 'localhost'), env('DB_PORT', '3306'), env('DB_NAME', 'simplepage'));
    $pdo = new PDO($dsn, (string) env('DB_USER', ''), (string) env('DB_PASS', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    db_migrate($pdo);
    return $pdo;
}

/** true, wenn die Datenbank erreichbar ist (Fehler landen im PHP-Fehlerlog, nicht auf der Seite) */
function db_ok(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db();
            $ok = true;
        } catch (Throwable $e) {
            error_log('SimplePage DB: ' . $e->getMessage());
            $ok = false;
        }
    }
    return $ok;
}

/** Fehlermeldung für den Pagebuilder (ohne Passwort) */
function db_error(): string
{
    try {
        db();
        return '';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/* ---------------------------------------------------------------------
   Tabellen (Präfix sp_ – historisch, damit die Datenbank mit anderen Projekten geteilt werden kann)
   Eine neue Installation legt das komplette Schema in einem Schritt an (Stand „Schema 19“ der
   ursprünglichen Fassung). Spätere Änderungen kommen als db_migrate_v20, v21 … dazu.
   --------------------------------------------------------------------- */
const DB_SCHEMA = 19;

function db_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS sp_settings (
        name       VARCHAR(64)  NOT NULL PRIMARY KEY,
        value      MEDIUMTEXT   NOT NULL,
        updated_at DATETIME     NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $version = (int) $pdo->query("SELECT value FROM sp_settings WHERE name = 'schema_version'")->fetchColumn();
    if ($version < DB_SCHEMA) {
        db_install($pdo);
    }
    // künftige Änderungen: if ($version < 20) db_migrate_v20($pdo); …
}

/** Komplettes Schema anlegen (neue Installation) */
function db_install(PDO $pdo): void
{
    $opt = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        // Pagebuilder-Seiten (Inhalt verschlüsselt als JSON, gelöschte Seiten bleiben mit deleted_at im Papierkorb)
        "sp_pages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL,
            title VARCHAR(1000) NOT NULL,
            status ENUM('draft','published') NOT NULL DEFAULT 'draft',
            in_menu TINYINT(1) NOT NULL DEFAULT 0,
            content LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            deleted_at DATETIME NULL,
            UNIQUE KEY uq_slug (slug),
            KEY idx_status (status, deleted_at))",
        // Inhalte (Blog und eigene Inhaltsarten): eine Tabelle für alle Sammlungen, Felder als JSON in data
        "sp_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            collection VARCHAR(32) NOT NULL,
            slug VARCHAR(80) NULL,
            sort_date DATE NULL,
            position INT NOT NULL DEFAULT 0,
            visible TINYINT(1) NOT NULL DEFAULT 1,
            data LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            deleted_at DATETIME NULL,
            UNIQUE KEY uq_slug (collection, slug),
            KEY idx_list (collection, deleted_at, visible, position))",
        // Zugänge zur Verwaltung (username = Such-Hash, lesbarer Name verschlüsselt in name_enc; perms NULL = Administrator)
        "sp_users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(60) NOT NULL,
            name_enc VARCHAR(255) NULL,
            password_hash VARCHAR(255) NOT NULL,
            perms TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            last_login_at DATETIME NULL,
            last_login_ip VARCHAR(200) NULL,
            UNIQUE KEY uq_username (username))",
        // Anmeldeversuche (Bremse gegen Passwort-Raten + Protokoll)
        "sp_logins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            username VARCHAR(60) NOT NULL,
            username_enc VARCHAR(400) NULL,
            ip VARCHAR(45) NOT NULL,
            ip_enc VARCHAR(200) NULL,
            success TINYINT(1) NOT NULL,
            user_agent VARCHAR(1000) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY idx_ip (ip, created_at),
            KEY idx_user (username, created_at))",
        // angemeldete Geräte (Sitzungen lassen sich einzeln abmelden)
        "sp_sessions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            ip_enc VARCHAR(200) NULL,
            ua_enc VARCHAR(1000) NULL,
            created_at DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            UNIQUE KEY uq_token (token_hash),
            KEY idx_user (user_id, last_seen))",
        // Sicherheitsschlüssel (WebAuthn / Passkeys) als zweiter Schritt der Anmeldung
        "sp_webauthn (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            cred_id VARCHAR(512) NOT NULL,
            public_key TEXT NOT NULL,
            sign_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            UNIQUE KEY uq_cred (cred_id(255)),
            KEY idx_user (user_id))",
        // Änderungsprotokoll der Verwaltung
        "sp_audit (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            user_enc VARCHAR(400) NULL,
            area VARCHAR(20) NOT NULL,
            action VARCHAR(40) NOT NULL,
            target_enc VARCHAR(2000) NULL,
            detail_enc TEXT NULL,
            ip_enc VARCHAR(200) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_time (created_at),
            KEY idx_area (area, created_at),
            KEY idx_user (user_id, created_at))",
        // Kontaktanfragen (verschlüsselt)
        "sp_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            category VARCHAR(1000) NOT NULL DEFAULT '',
            name VARCHAR(1000) NOT NULL DEFAULT '',
            email VARCHAR(1000) NOT NULL DEFAULT '',
            phone VARCHAR(1000) NOT NULL DEFAULT '',
            subject VARCHAR(1000) NOT NULL DEFAULT '',
            message MEDIUMTEXT NOT NULL,
            page VARCHAR(1000) NOT NULL DEFAULT '',
            status VARCHAR(12) NOT NULL DEFAULT 'new',
            mailed TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            deleted_at DATETIME NULL,
            KEY idx_status (status, created_at))",
        // E-Mail-Warteschlange (Versand mit Wiederholung)
        "sp_mail_queue (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            to_enc VARCHAR(1000) NOT NULL,
            to_hash VARCHAR(64) NOT NULL DEFAULT '',
            subject_enc VARCHAR(2000) NOT NULL,
            body_enc MEDIUMTEXT NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pending',
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            error_enc VARCHAR(2000) NULL,
            next_try DATETIME NULL,
            created_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            KEY idx_status (status, next_try),
            KEY idx_to (to_hash),
            KEY idx_time (created_at))",
        // Live-Zugriffe (24 Stunden, IP gekürzt)
        "sp_live (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            t INT UNSIGNED NOT NULL,
            kind VARCHAR(8) NOT NULL,
            status SMALLINT UNSIGNED NOT NULL DEFAULT 200,
            method VARCHAR(7) NOT NULL DEFAULT 'GET',
            host VARCHAR(100) NOT NULL DEFAULT '',
            path VARCHAR(300) NOT NULL DEFAULT '',
            ref VARCHAR(120) NOT NULL DEFAULT '',
            ua VARCHAR(300) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            vid CHAR(8) NOT NULL DEFAULT '',
            bot TINYINT(1) NOT NULL DEFAULT 0,
            info VARCHAR(200) NOT NULL DEFAULT '',
            ms SMALLINT UNSIGNED NULL,
            KEY k_t (t))",
    ];
    foreach ($tables as $sql) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $sql . $opt);
    }
    setting_set('schema_version', (string) DB_SCHEMA, $pdo);
}

// technische Einträge (Schema-Stand), die db_migrate direkt liest – bleiben Klartext, alles andere wird verschlüsselt
const SETTINGS_PLAIN = ['schema_version'];

function setting_get(string $name): ?string
{
    $st = db()->prepare('SELECT value FROM sp_settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? null : ed((string) $v);
}

function setting_set(string $name, string $value, ?PDO $pdo = null): void
{
    ($pdo ?? db())->prepare('INSERT INTO sp_settings (name, value, updated_at) VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)')->execute([$name, in_array($name, SETTINGS_PLAIN, true) ? $value : enc($value)]);
}

/* ---------------------------------------------------------------------
   Bremse gegen Durchprobieren und Massen-Anfragen (Passwort-Seiten, Freigabe- und Upload-Links, Kontaktformular).
   Zählt in der Datenbank – nicht in der Sitzung, die ein Angreifer mit jedem Aufruf neu holen kann.
   scope = Art (z. B. 'seite'), key = Ziel (Seite, Token, E-Mail-Adresse); IP und Ziel nur als HMAC-Hash gespeichert.
   Fällt die Datenbank aus, greift die Bremse nicht (die Website funktioniert dann ohnehin nicht).
   --------------------------------------------------------------------- */
function throttle_hash(string $v): string
{
    $k = function_exists('enc_key') ? enc_key() : null;
    return substr(hash_hmac('sha256', 'sp-throttle|' . $v, $k ?: 'sp-throttle-no-key'), 0, 40);
}
function throttle_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->exec("CREATE TABLE IF NOT EXISTS sp_throttle (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                scope      VARCHAR(20)  NOT NULL,
                tkey       VARCHAR(40)  NOT NULL,
                ip         VARCHAR(40)  NOT NULL,
                created_at DATETIME     NOT NULL,
                KEY idx_ip  (scope, ip, created_at),
                KEY idx_key (scope, tkey, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $ok = true;
        } catch (Throwable $e) {
            error_log('SimplePage throttle: ' . $e->getMessage());
            $ok = false;
        }
    }
    return $ok;
}
/** Anzahl der Einträge der letzten $minutes Minuten: [je IP, je Ziel] */
function throttle_count(string $scope, string $key, int $minutes): array
{
    if (!throttle_ready()) {
        return [0, 0];
    }
    try {
        $st = db()->prepare('SELECT COALESCE(SUM(ip = ?), 0) AS by_ip, COALESCE(SUM(tkey = ?), 0) AS by_key FROM sp_throttle
            WHERE scope = ? AND created_at > NOW() - INTERVAL ? MINUTE');
        $st->execute([throttle_hash((string) ($_SERVER['REMOTE_ADDR'] ?? '')), throttle_hash($scope . '|' . $key), $scope, max(1, $minutes)]);
        $r = $st->fetch();
        return [(int) $r['by_ip'], (int) $r['by_key']];
    } catch (Throwable $e) {
        error_log('SimplePage throttle: ' . $e->getMessage());
        return [0, 0];
    }
}
/** Gesperrt? max. $maxIp Einträge je IP und $maxKey je Ziel (alle IPs zusammen) in $minutes Minuten; 0 = keine Grenze */
function throttle_blocked(string $scope, string $key, int $maxIp, int $maxKey, int $minutes): bool
{
    [$ip, $k] = throttle_count($scope, $key, $minutes);
    return ($maxIp > 0 && $ip >= $maxIp) || ($maxKey > 0 && $k >= $maxKey);
}
/** Eintrag zählen (Fehlversuch bzw. Nachricht); alte Einträge (> 2 Tage) gelegentlich löschen */
function throttle_hit(string $scope, string $key): void
{
    if (!throttle_ready()) {
        return;
    }
    try {
        db()->prepare('INSERT INTO sp_throttle (scope, tkey, ip, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$scope, throttle_hash($scope . '|' . $key), throttle_hash((string) ($_SERVER['REMOTE_ADDR'] ?? ''))]);
        if (random_int(1, 50) === 1) {
            db()->exec('DELETE FROM sp_throttle WHERE created_at < NOW() - INTERVAL 2 DAY');
        }
    } catch (Throwable $e) {
        error_log('SimplePage throttle: ' . $e->getMessage());
    }
}
