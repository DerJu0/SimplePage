<?php
/* =====================================================================
   SimplePage – Verschlüsselung sensibler Daten in der Datenbank
   AES-256-GCM (OpenSSL). Gespeichert als "enc:v1:<base64(iv | tag | daten)>".
   Schlüssel: ENC_KEY aus der .env (64 Hex-Zeichen oder Base64 mit 32 Bytes) – empfohlen, weil er dann
   unabhängig von den Dateien auf dem Server gesichert werden kann. Fehlt ENC_KEY, wird einmalig ein
   zufälliger Schlüssel in storage/keys/enc.key angelegt (Ordner storage/ ist für das Web gesperrt).
   WICHTIG: Ohne Schlüssel lassen sich die Daten nicht mehr lesen – Schlüssel sicher aufbewahren!
   Werte ohne "enc:"-Kennung (ältere Daten) werden unverändert gelesen.
   ===================================================================== */
declare(strict_types=1);

const ENC_PREFIX = 'enc:v1:';
const ENC_KEY_FILE = ROOT . '/storage/keys/enc.key';
// Sicherer: Schlüssel außerhalb des Web-Ordners (eine Ebene über der Website, Ordner sp-keys) – wird bevorzugt, wenn vorhanden.
// So hängt sein Schutz nicht allein an der .htaccess.
define('ENC_KEY_FILE_OUTSIDE', dirname(ROOT) . '/sp-keys/enc.key');

/** 32-Byte-Schlüssel oder null (z. B. wenn der Ordner nicht beschreibbar ist) */
function enc_key(): ?string
{
    static $key = false;
    if ($key !== false) {
        return $key;
    }
    $key = null;
    $env = trim((string) (function_exists('env') ? env('ENC_KEY', '') : ''));
    if ($env !== '') {
        if (preg_match('/^[0-9a-f]{64}$/i', $env)) {
            $key = hex2bin($env);
        } elseif (($b = base64_decode($env, true)) !== false && strlen($b) === 32) {
            $key = $b;
        } else {
            $key = hash('sha256', $env, true);   // beliebiger langer Text als Passphrase
        }
        return $key;
    }
    if (@is_file(ENC_KEY_FILE_OUTSIDE) || is_file(ENC_KEY_FILE)) {
        $raw = trim((string) @file_get_contents(@is_file(ENC_KEY_FILE_OUTSIDE) ? ENC_KEY_FILE_OUTSIDE : ENC_KEY_FILE));
        if (preg_match('/^[0-9a-f]{64}$/i', $raw)) {
            return $key = hex2bin($raw);
        }
        return $key = null;   // Datei beschädigt → lieber nichts verschlüsseln als mit falschem Schlüssel
    }
    $dir = dirname(ENC_KEY_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (is_dir($dir) && @file_put_contents(ENC_KEY_FILE, bin2hex(random_bytes(32)) . "\n", LOCK_EX) !== false) {
        @chmod(ENC_KEY_FILE, 0600);
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }
        return $key = hex2bin(trim((string) file_get_contents(ENC_KEY_FILE)));
    }
    return $key = null;
}

function enc_is(string $v): bool
{
    return str_starts_with($v, ENC_PREFIX);
}

/** Text verschlüsseln; leere Werte bleiben leer, ohne Schlüssel bleibt der Klartext (nichts geht verloren) */
function enc(string $plain): string
{
    if ($plain === '' || enc_is($plain) || !($k = enc_key())) {
        return $plain;
    }
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    return $ct === false ? $plain : ENC_PREFIX . base64_encode($iv . $tag . $ct);
}

/** Entschlüsseln; Klartext (ältere Daten) kommt unverändert zurück, bei falschem Schlüssel null */
function dec(string $v): ?string
{
    if (!enc_is($v)) {
        return $v;
    }
    $raw = base64_decode(substr($v, strlen(ENC_PREFIX)), true);
    if (!($k = enc_key()) || $raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/* ---------------------------------------------------------------------
   Datenbank-Verschlüsselung (Schema 13): alle Inhalte liegen verschlüsselt in der Datenbank.
   Lesbar bleiben nur technische Felder (IDs, Seiten-Adressen, Datum, Status, Beträge, Tokens).
   Felder, nach denen gesucht wird (Benutzername, Kunden-Login, IP), stehen als Schlüssel-Hash (bidx) in der Spalte
   und zusätzlich verschlüsselt in einer eigenen Spalte (…_enc) für die Anzeige.
   --------------------------------------------------------------------- */

/** Entschlüsseln für die Anzeige/Verarbeitung: null/unlesbar → '' (Klartext älterer Daten kommt unverändert zurück) */
function ed(?string $v): string
{
    return $v === null ? '' : (string) dec($v);
}

/** Verschlüsseln, NULL bleibt NULL */
function ee(?string $v): ?string
{
    return $v === null ? null : enc($v);
}

/** JSON verschlüsselt speichern bzw. lesen */
function encj($data): string
{
    return enc((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function decj(?string $v)
{
    return json_decode(ed($v), true);
}

/** Such-Index: Schlüssel-Hash (HMAC-SHA256, gekürzt) eines Werts – gleiche Eingabe ergibt immer denselben Index, aus dem
 *  Index lässt sich der Wert aber nicht zurückrechnen. Groß/Klein egal. Ohne Schlüssel: der Wert selbst (alles bleibt Klartext). */
function bidx(string $v): string
{
    $k = enc_key();
    if (!$k) {
        return $v;
    }
    static $ik = null;
    $ik ??= hash_hmac('sha256', 'sp-blind-index-v1', $k, true);
    return 'h:' . rtrim(strtr(base64_encode(substr(hash_hmac('sha256', mb_strtolower(trim($v)), $ik, true), 0, 30)), '+/', '-_'), '=');
}

function bidx_is(string $v): bool
{
    return str_starts_with($v, 'h:');
}

/** Benutzername aus einer Zeile mit username (Such-Hash) und name_enc (verschlüsselt) – ältere Klartext-Zeilen gehen auch */
function user_display_name(array $r): string
{
    $n = ed($r['name_enc'] ?? null);
    return $n !== '' ? $n : (bidx_is((string) ($r['username'] ?? '')) ? '' : (string) ($r['username'] ?? ''));
}

/** Ausgewählte Felder eines Arrays ver- bzw. entschlüsseln. $failed sammelt Felder, die nicht lesbar waren. */
function enc_fields(array $a, array $keys): array
{
    foreach ($keys as $k) {
        if (isset($a[$k]) && is_string($a[$k])) {
            $a[$k] = enc($a[$k]);
        }
    }
    return $a;
}

function dec_fields(array $a, array $keys, ?array &$failed = null): array
{
    $failed = [];
    foreach ($keys as $k) {
        if (isset($a[$k]) && is_string($a[$k])) {
            $p = dec($a[$k]);
            if ($p === null) {
                $failed[$k] = $a[$k];   // Original (verschlüsselt) behalten, damit es beim Speichern nicht verloren geht
                $p = '';
            }
            $a[$k] = $p;
        }
    }
    return $a;
}
