<?php
/* =====================================================================
   SimplePage – Sicherheitsschlüssel (YubiKey & Co.) per WebAuthn / FIDO2
   Als zweiter Faktor nach Benutzername + Passwort. Ohne fremde Bibliotheken:
   - CBOR-Decoder (Antwort des Schlüssels), COSE-Schlüssel → PEM (ES256 / RS256)
   - Prüfung: Challenge, Herkunft (Origin), rpId-Hash, „Benutzer anwesend“, Signatur, Zähler
   Schlüssel: Tabelle sp_webauthn (Schema 6). Browser-Seite: verwaltung/assets/webauthn.js
   ===================================================================== */
declare(strict_types=1);

function wa_b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function wa_unb64u(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

/** Relying Party = Domain der Website (ohne Port), Origin = Schema + Host (+ Port) */
function wa_rp_id(): string
{
    return strtolower(preg_replace('/:\d+$/', '', preg_replace('/[^a-z0-9.:\[\]-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))));
}

function wa_origin(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . strtolower(preg_replace('/[^a-z0-9.:\[\]-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
}

/* ---------------------------------------------------------------------
   CBOR (RFC 8949) – nur was WebAuthn braucht
   --------------------------------------------------------------------- */
function wa_cbor(string $b, int &$p)
{
    if ($p >= strlen($b)) {
        throw new RuntimeException('CBOR: unerwartetes Ende');
    }
    $ib = ord($b[$p++]);
    $mt = $ib >> 5;
    $ai = $ib & 31;
    $len = function () use ($b, &$p, $ai): int {
        if ($ai < 24) return $ai;
        $n = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$ai] ?? 0;
        if (!$n) throw new RuntimeException('CBOR: unbestimmte Länge nicht unterstützt');
        $v = 0;
        for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($b[$p++]);
        return $v;
    };
    switch ($mt) {
        case 0: return $len();
        case 1: return -1 - $len();
        case 2: $l = $len(); $s = substr($b, $p, $l); $p += $l; return ['bytes' => $s];
        case 3: $l = $len(); $s = substr($b, $p, $l); $p += $l; return $s;
        case 4: $l = $len(); $a = []; for ($i = 0; $i < $l; $i++) $a[] = wa_cbor($b, $p); return $a;
        case 5: $l = $len(); $m = []; for ($i = 0; $i < $l; $i++) { $k = wa_cbor($b, $p); $m[is_array($k) ? $k['bytes'] : $k] = wa_cbor($b, $p); } return $m;
        case 7: return [20 => false, 21 => true, 22 => null][$ai] ?? null;
    }
    throw new RuntimeException('CBOR: Typ nicht unterstützt');
}

function wa_cbor_decode(string $b, ?int &$end = null)
{
    $p = 0;
    $v = wa_cbor($b, $p);
    $end = $p;
    return $v;
}

/* ---------------------------------------------------------------------
   COSE-Schlüssel → PEM (für openssl_verify)
   --------------------------------------------------------------------- */
function wa_der_len(int $n): string
{
    if ($n < 128) return chr($n);
    $s = '';
    while ($n > 0) { $s = chr($n & 255) . $s; $n >>= 8; }
    return chr(0x80 | strlen($s)) . $s;
}

function wa_der(int $tag, string $v): string
{
    return chr($tag) . wa_der_len(strlen($v)) . $v;
}

function wa_cose_to_pem(array $k): array
{
    $kty = $k[1] ?? null;
    $alg = $k[3] ?? null;
    if ($kty === 2 && ($k[-1] ?? null) === 1) {   // EC2, Kurve P-256 → ES256
        $x = $k[-2]['bytes'] ?? '';
        $y = $k[-3]['bytes'] ?? '';
        if (strlen($x) !== 32 || strlen($y) !== 32) throw new RuntimeException('Ungültiger EC-Schlüssel');
        $der = wa_der(0x30, wa_der(0x30, wa_der(0x06, "\x2a\x86\x48\xce\x3d\x02\x01") . wa_der(0x06, "\x2a\x86\x48\xce\x3d\x03\x01\x07"))
            . wa_der(0x03, "\x00\x04" . $x . $y));
        return [-7, "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n"];
    }
    if ($kty === 3) {   // RSA → RS256
        $n = $k[-1]['bytes'] ?? '';
        $e = $k[-2]['bytes'] ?? '';
        $int = fn(string $v) => wa_der(0x02, (ord($v[0]) & 0x80 ? "\x00" : '') . $v);
        $der = wa_der(0x30, wa_der(0x30, wa_der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01") . "\x05\x00")
            . wa_der(0x03, "\x00" . wa_der(0x30, $int($n) . $int($e))));
        return [-257, "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n"];
    }
    throw new RuntimeException('Schlüsseltyp nicht unterstützt (bitte ES256 oder RS256).');
}

/* ---------------------------------------------------------------------
   Gemeinsame Prüfungen
   --------------------------------------------------------------------- */
function wa_check_client(string $clientJson, string $type, string $challenge, string $origin): void
{
    $c = json_decode($clientJson, true);
    if (!is_array($c) || ($c['type'] ?? '') !== $type) throw new RuntimeException('Falscher Vorgang.');
    if (!hash_equals($challenge, wa_unb64u((string) ($c['challenge'] ?? '')))) throw new RuntimeException('Challenge stimmt nicht (Seite neu laden).');
    if (($c['origin'] ?? '') !== $origin) throw new RuntimeException('Falsche Herkunft (' . ($c['origin'] ?? '?') . ').');
}

/** authData zerlegen: rpIdHash, flags, signCount (+ bei Registrierung: credId, COSE-Schlüssel) */
function wa_auth_data(string $ad, string $rpId): array
{
    if (strlen($ad) < 37) throw new RuntimeException('authData zu kurz');
    if (!hash_equals(hash('sha256', $rpId, true), substr($ad, 0, 32))) throw new RuntimeException('Schlüssel gehört zu einer anderen Domain.');
    $flags = ord($ad[32]);
    if (!($flags & 0x01)) throw new RuntimeException('Bitte den Schlüssel antippen (Benutzer nicht anwesend).');
    $out = ['flags' => $flags, 'count' => unpack('N', substr($ad, 33, 4))[1]];
    if ($flags & 0x40) {   // angehängte Schlüsseldaten (nur bei Registrierung)
        $l = unpack('n', substr($ad, 53, 2))[1];
        $out['credId'] = substr($ad, 55, $l);
        $out['cose'] = wa_cbor_decode(substr($ad, 55 + $l));
    }
    return $out;
}

/* ---------------------------------------------------------------------
   Registrierung (Schlüssel hinzufügen) und Anmeldung (Schlüssel prüfen)
   --------------------------------------------------------------------- */
function wa_register_options(array $user, array $existing): array
{
    $ch = random_bytes(32);
    $_SESSION['wa_reg'] = ['ch' => $ch, 'uid' => (int) $user['id'], 'at' => time()];
    return [
        'challenge' => wa_b64u($ch),
        'rp' => ['name' => site_name() . ' Verwaltung', 'id' => wa_rp_id()],
        'user' => ['id' => wa_b64u('sp-user-' . $user['id']), 'name' => $user['username'], 'displayName' => $user['username']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'timeout' => 90000,
        'attestation' => 'none',
        'authenticatorSelection' => ['userVerification' => 'discouraged', 'residentKey' => 'discouraged'],
        'excludeCredentials' => array_map(fn($k) => ['type' => 'public-key', 'id' => $k['cred_id']], $existing),
    ];
}

/** Antwort des Schlüssels bei der Registrierung prüfen → ['credId' => b64u, 'pem' => …, 'count' => int] */
function wa_register_verify(array $in): array
{
    $st = $_SESSION['wa_reg'] ?? null;
    unset($_SESSION['wa_reg']);
    if (!$st || time() - $st['at'] > 300) throw new RuntimeException('Zeit abgelaufen – bitte erneut versuchen.');
    $client = wa_unb64u((string) ($in['clientDataJSON'] ?? ''));
    wa_check_client($client, 'webauthn.create', $st['ch'], wa_origin());
    $att = wa_cbor_decode(wa_unb64u((string) ($in['attestationObject'] ?? '')));
    $ad = wa_auth_data($att['authData']['bytes'] ?? '', wa_rp_id());
    if (empty($ad['credId']) || !is_array($ad['cose'] ?? null)) throw new RuntimeException('Keine Schlüsseldaten erhalten.');
    [$alg, $pem] = wa_cose_to_pem($ad['cose']);
    if (!openssl_pkey_get_public($pem)) throw new RuntimeException('Öffentlicher Schlüssel ungültig.');
    return ['credId' => wa_b64u($ad['credId']), 'pem' => $pem, 'count' => $ad['count'], 'uid' => $st['uid']];
}

function wa_login_options(array $keys): array
{
    $ch = random_bytes(32);
    $_SESSION['wa_login_ch'] = [$ch, time()];
    return [
        'challenge' => wa_b64u($ch),
        'rpId' => wa_rp_id(),
        'timeout' => 90000,
        'userVerification' => 'discouraged',
        'allowCredentials' => array_map(fn($k) => ['type' => 'public-key', 'id' => $k['cred_id']], $keys),
    ];
}

/** Anmelde-Antwort prüfen; $keys = Schlüssel des Benutzers aus der DB. Gibt den benutzten Schlüssel + neuen Zähler zurück. */
function wa_login_verify(array $in, array $keys): array
{
    [$ch, $at] = $_SESSION['wa_login_ch'] ?? ['', 0];
    unset($_SESSION['wa_login_ch']);
    if ($ch === '' || time() - $at > 300) throw new RuntimeException('Zeit abgelaufen – bitte erneut versuchen.');
    $id = (string) ($in['id'] ?? '');
    $key = null;
    foreach ($keys as $k) {
        if (hash_equals($k['cred_id'], $id)) $key = $k;
    }
    if (!$key) throw new RuntimeException('Dieser Schlüssel ist für deinen Zugang nicht eingerichtet.');
    $client = wa_unb64u((string) ($in['clientDataJSON'] ?? ''));
    wa_check_client($client, 'webauthn.get', $ch, wa_origin());
    $adRaw = wa_unb64u((string) ($in['authenticatorData'] ?? ''));
    $ad = wa_auth_data($adRaw, wa_rp_id());
    $ok = openssl_verify($adRaw . hash('sha256', $client, true), wa_unb64u((string) ($in['signature'] ?? '')), $key['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Signatur ungültig.');
    if ($key['sign_count'] > 0 && $ad['count'] > 0 && $ad['count'] <= (int) $key['sign_count']) {
        throw new RuntimeException('Zähler des Schlüssels passt nicht – möglicherweise kopiert. Anmeldung abgelehnt.');
    }
    return ['key' => $key, 'count' => $ad['count']];
}

/* ---------------------------------------------------------------------
   Datenbank
   --------------------------------------------------------------------- */
function wa_keys(int $userId): array
{
    $st = db()->prepare('SELECT * FROM sp_webauthn WHERE user_id = ? ORDER BY created_at');
    $st->execute([$userId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function wa_key_count(int $userId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM sp_webauthn WHERE user_id = ?');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}
