<?php
/* =====================================================================
   SimplePage – eigene 3D-Modelle (Objekte) für die Hintergrund-Animation
   Die .glb-Datei wird im Browser in eine Punktwolke umgewandelt (verwaltung/assets/glb2points.js) –
   auf den Server kommen nur die Punktdaten, nie das Modell selbst.

   Ablage:
     sp_settings 'models'           – Liste [{key, name, kind, credit, points, size, created}]
     uploads/models/<key>.js        – erzeugte Punktdatei window.SP_POINTS[<key>] = {…}
   Die Punktdatei wird hier aus GEPRÜFTEN Werten neu geschrieben (json_encode) – vom Browser
   kommt kein ausführbarer Code, nur Zahlen und Base64.
   ===================================================================== */
declare(strict_types=1);

const MODEL_DIR    = ROOT . '/uploads/models';
const MODEL_KINDS  = ['object' => 'Objekt'];   // eigene Modelle sind ruhige Punktwolken (keine Fahrzeug-/Figuren-Animation)
const MODEL_MAX    = 40;                  // höchstens so viele Modelle
const MODEL_MAXPTS = 60000;               // Punkte je Modell
const MODEL_MAXB64 = 24 * 1024 * 1024;    // Summe aller Base64-Daten eines Modells

/** Alle hochgeladenen Modelle (ohne Punktdaten), nach Name sortiert */
function model_list(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $list = [];
    try {
        $raw = function_exists('db_ok') && db_ok() ? json_decode((string) setting_get('models'), true) : null;
    } catch (Throwable $e) {
        $raw = null;
    }
    foreach (is_array($raw) ? $raw : [] as $m) {
        if (!is_array($m) || !model_key_ok((string) ($m['key'] ?? '')) || !isset(MODEL_KINDS[$m['kind'] ?? ''])) {
            continue;
        }
        if (!is_file(model_file($m['key']))) {
            continue;   // Datei fehlt (z. B. uploads/ nicht mitkopiert) → Motiv nicht anbieten
        }
        $list[$m['key']] = [
            'key'     => $m['key'],
            'name'    => mb_substr((string) ($m['name'] ?? $m['key']), 0, 60),
            'kind'    => $m['kind'],
            'credit'  => mb_substr((string) ($m['credit'] ?? ''), 0, 160),
            'points'  => (int) ($m['points'] ?? 0),
            'size'    => (int) @filesize(model_file($m['key'])),
            'created' => (string) ($m['created'] ?? ''),
            'url'     => asset('uploads/models/' . $m['key'] . '.js'),
        ];
    }
    uasort($list, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    return $cache = $list;
}

/** Modelle einer Art: [Schlüssel => Name] */
function model_names(string $kind): array
{
    return array_map(fn($m) => $m['name'], array_filter(model_list(), fn($m) => $m['kind'] === $kind));
}

/** Schlüssel: „m-“ + 1–30 Zeichen a–z, 0–9, - (kollidiert so nie mit eingebauten Motiven) */
function model_key_ok(string $key): bool
{
    return (bool) preg_match('/^m-[a-z0-9-]{1,30}$/', $key);
}

function model_file(string $key): string
{
    return MODEL_DIR . '/' . $key . '.js';
}

/** Ist $key ein hochgeladenes Modell? */
function model_get(string $key): ?array
{
    return model_list()[$key] ?? null;
}

function model_store(array $list): void
{
    setting_set('models', json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Base64 prüfen: nur gültige Zeichen, dekodierbar, genau $bytes Bytes (null = beliebig) */
function model_b64(mixed $v, ?int $bytes, int &$budget): string
{
    if (!is_string($v) || $v === '' || !preg_match('~^[A-Za-z0-9+/]+={0,2}$~', $v)) {
        throw new InvalidArgumentException('Punktdaten sind beschädigt (Base64).');
    }
    $budget -= strlen($v);
    if ($budget < 0) {
        throw new InvalidArgumentException('Das Modell ist zu groß – bitte weniger Punkte wählen.');
    }
    $raw = base64_decode($v, true);
    if ($raw === false || ($bytes !== null && strlen($raw) !== $bytes)) {
        throw new InvalidArgumentException('Punktdaten passen nicht zusammen (Länge).');
    }
    return $v;
}

/** Punktdaten aus dem Browser prüfen → saubere Struktur für window.SP_POINTS (wirft bei Fehlern) */
function model_clean_data(array $d, string $kind, string $name, string $credit): array
{
    $n = (int) ($d['n'] ?? 0);
    if ($n < 100 || $n > MODEL_MAXPTS) {
        throw new InvalidArgumentException('Ungültige Punktzahl (100–' . MODEL_MAXPTS . ').');
    }
    $budget = MODEL_MAXB64;
    $out = [
        'n' => $n,
        'w' => [],
        'p' => model_b64($d['p'] ?? null, $n * 6, $budget),   // Int16 × 3
        't' => model_b64($d['t'] ?? null, $n, $budget),       // Uint8
    ];
    if (isset($d['o'])) {
        $out['o'] = model_b64($d['o'], $n * 3, $budget);      // Int8 × 3
    }
    foreach (array_slice(is_array($d['w'] ?? null) ? $d['w'] : [], 0, 8) as $c) {   // Radmittelpunkte [x, y]
        if (is_array($c) && count($c) === 2 && is_numeric($c[0]) && is_numeric($c[1])) {
            $out['w'][] = [max(-32767, min(32767, (int) $c[0])), max(-32767, min(32767, (int) $c[1]))];
        }
    }
    $out['m'] = ['name' => $name, 'credit' => $credit];
    return $out;
}

/** Name → Schlüssel „m-<name>“, eindeutig */
function model_new_key(string $name): string
{
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue']))), '-');
    $base = 'm-' . (substr($base, 0, 24) ?: 'modell');
    $key = rtrim($base, '-');
    $all = json_decode((string) setting_get('models'), true) ?: [];
    $taken = array_column(is_array($all) ? $all : [], 'key');
    for ($i = 2; in_array($key, $taken, true) || is_file(model_file($key)); $i++) {
        $key = rtrim($base, '-') . '-' . $i;
    }
    return $key;
}

/** Modell speichern → Eintrag der Liste */
function model_save(string $name, string $kind, string $credit, array $data): array
{
    $name = trim(preg_replace('/\s+/u', ' ', strip_tags($name)));
    $credit = trim(preg_replace('/\s+/u', ' ', strip_tags($credit)));
    if ($name === '' || mb_strlen($name) > 60) {
        throw new InvalidArgumentException('Bitte einen Namen (höchstens 60 Zeichen) angeben.');
    }
    $kind = 'object';   // einzige Art
    if ($credit === '') {
        throw new InvalidArgumentException('Bitte den Bildnachweis bzw. die Lizenz angeben (z. B. „Eigenes Modell“ oder „Name · CC BY 4.0“).');
    }
    if (mb_strlen($credit) > 160) {
        throw new InvalidArgumentException('Der Bildnachweis ist zu lang (höchstens 160 Zeichen).');
    }
    $all = json_decode((string) setting_get('models'), true);
    $all = is_array($all) ? $all : [];
    if (count($all) >= MODEL_MAX) {
        throw new InvalidArgumentException('Es sind schon ' . MODEL_MAX . ' Modelle gespeichert – bitte erst eines löschen.');
    }
    $clean = model_clean_data($data, $kind, $name, $credit);
    $key = model_new_key($name);
    if (!is_dir(MODEL_DIR) && !@mkdir(MODEL_DIR, 0775, true)) {
        throw new RuntimeException('Ordner uploads/models/ lässt sich nicht anlegen (Schreibrechte?).');
    }
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $js = '/* SimplePage – Punktwolke ' . json_encode($key, $flags) . ' (erzeugt aus einem hochgeladenen 3D-Modell, nicht von Hand ändern) */' . "\n"
        . 'window.SP_POINTS=window.SP_POINTS||{};window.SP_POINTS[' . json_encode($key, $flags) . ']=' . json_encode($clean, $flags) . ";\n";
    if (@file_put_contents(model_file($key), $js, LOCK_EX) === false) {
        throw new RuntimeException('Punktdatei konnte nicht gespeichert werden (Schreibrechte für uploads/models/?).');
    }
    $entry = ['key' => $key, 'name' => $name, 'kind' => $kind, 'credit' => $credit, 'points' => $clean['n'], 'created' => date('c')];
    $all[] = $entry;
    model_store($all);
    model_list(true);   // Zwischenspeicher erneuern
    return $entry;
}

function model_delete(string $key): bool
{
    if (!model_key_ok($key)) {
        return false;
    }
    $all = json_decode((string) setting_get('models'), true);
    $all = is_array($all) ? $all : [];
    $left = array_values(array_filter($all, fn($m) => ($m['key'] ?? '') !== $key));
    if (count($left) === count($all)) {
        return false;
    }
    model_store($left);
    @unlink(model_file($key));
    model_list(true);
    return true;
}

/** Für die Seite: Angaben zum Motiv (Art, Name, Bildnachweis) – animation.js baut daraus das Motiv */
function model_meta_js(): string
{
    $meta = [];
    foreach (model_list() as $k => $m) {
        $meta[$k] = ['kind' => $m['kind'], 'name' => $m['name'], 'credit' => $m['credit'], 'src' => $m['url']];
    }
    return $meta ? 'window.SP_MODELS=' . json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';' : '';
}
