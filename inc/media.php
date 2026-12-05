<?php
/* =====================================================================
   SimplePage – Bilder aufräumen (Einstellungen → Bilder & Speicher)
   Findet hochgeladene Bilder (uploads/), die nirgends mehr verwendet werden, und löscht sie samt
   ihren verkleinerten Fassungen (uploads/_sizes/). „Verwendet“ = der Pfad steht irgendwo in der
   Datenbank: Seiten (auch im Papierkorb), Blog & Inhalte, Einstellungen, Vorlagen, Navigation …
   Es werden bewusst ALLE Textspalten aller Tabellen durchsucht – lieber ein Bild zu viel behalten.
   ===================================================================== */
declare(strict_types=1);

const MEDIA_DIR   = ROOT . '/uploads';
const MEDIA_GRACE = 86400;   // frisch hochgeladene Bilder (24 h) nie anbieten: könnten in einem ungespeicherten Entwurf stecken

/** Alle in der Datenbank erwähnten Upload-Dateinamen: [dateiname => true].
 *  $skipPage: Datensatz-Nummer einer Seite, die (samt ihren Versionen) nicht mitzählt – für „Seite löschen + Bilder mitlöschen“. */
function media_refs(int $skipPage = 0): array
{
    $found = [];
    $cols = db()->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json')")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        if (!preg_match('/^\w+$/', $c['t'] . $c['c']) || in_array($c['t'], ['sp_audit', 'sp_mail_queue', 'sp_sessions', 'sp_logins'], true)) {
            continue;   // Protokolle zählen nicht als „Verwendung“ (ein gelöschtes Bild steht dort ggf. noch drin)
        }
        // Inhalte liegen verschlüsselt in der Datenbank → verschlüsselte Werte entschlüsseln und dann durchsuchen.
        // (Kann ein Wert nicht entschlüsselt werden, zählt er nicht – darum vorher prüfen, dass der Schlüssel passt: media_cleanup)
        $skip = $skipPage > 0 && $c['t'] === 'sp_pages' ? ' AND id <> ' . $skipPage
            : ($skipPage > 0 && $c['t'] === 'sp_page_versions' ? ' AND page_id <> ' . $skipPage : '');
        $q = db()->query('SELECT `' . $c['c'] . '` FROM `' . $c['t'] . '` WHERE (`' . $c['c'] . "` LIKE '%uploads%' OR `" . $c['c'] . "` LIKE 'enc:v1:%')" . $skip);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $v) {
            $d = dec((string) $v);
            if ($d === null) {   // nicht lesbar (falscher/fehlender Schlüssel) → sicherheitshalber nichts als „unbenutzt“ melden
                $GLOBALS['MEDIA_UNREADABLE'] = true;
                continue;
            }
            $v = $d;
            // auch JSON mit maskiertem Schrägstrich (uploads\/datei.jpg) und URL-kodierte Pfade
            if (preg_match_all('~uploads(?:\\\\?/|%2F)([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))~i', (string) $v, $m)) {
                foreach ($m[1] as $f) {
                    $found[strtolower($f)] = true;
                }
            }
        }
    }
    return $found;
}

/** Wo wird welches Bild verwendet? [dateiname (klein) => ['Seite „Start“', 'Einstellungen', …]] – für die Mediathek.
 *  Gleiche Suche wie media_refs(), merkt sich aber die Stelle (Seite, Inhalt, Einstellung …). */
function media_where(): array
{
    $where = [];
    $put = function (string $text, string $label) use (&$where) {
        if (preg_match_all('~uploads(?:\\\\?/|%2F)([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))~i', $text, $m)) {
            foreach (array_unique(array_map('strtolower', $m[1])) as $f) {
                if (!in_array($label, $where[$f] ?? [], true)) $where[$f][] = $label;
            }
        }
    };
    // alles verschlüsselt gespeichert → entschlüsseln, dann durchsuchen
    foreach (db()->query('SELECT slug, title, content, deleted_at FROM sp_pages') as $r) {
        $put(ed($r['content']), ($r['deleted_at'] ? 'Papierkorb: ' : 'Seite ') . '„' . (ed($r['title']) ?: $r['slug']) . '“');
    }
    foreach (db()->query('SELECT collection, data, deleted_at FROM sp_entries') as $r) {
        $c = COLLECTIONS_ALL[$r['collection']] ?? null;
        $raw = ed($r['data']);
        $dat = json_decode($raw, true) ?: [];
        $title = (string) ($dat[$c['titleKey'] ?? 'title'] ?? '');
        $put($raw, ($r['deleted_at'] ? 'Papierkorb: ' : '') . ($c['label'] ?? $r['collection']) . ($title !== '' ? ' „' . mb_substr($title, 0, 40) . '“' : ''));
    }
    $setLabel = ['site' => 'Einstellungen', 'invoice' => 'Firmendaten (Rechnungen)', 'page_templates' => 'Seiten-Vorlage', 'nav' => 'Navigation'];
    foreach (db()->query('SELECT name, value FROM sp_settings') as $r) {
        $put(ed($r['value']), $setLabel[$r['name']] ?? 'Einstellung „' . $r['name'] . '“');
    }
    // alles Übrige (andere Tabellen) wie media_refs: lieber „verwendet“ als versehentlich gelöscht
    foreach (array_keys(media_refs()) as $f) {
        if (!isset($where[$f])) $where[$f] = ['Datenbank'];
    }
    return $where;
}

/** Fingerabdruck (SHA-1) je Upload, zwischengespeichert in sp_settings 'media_hashes' ({datei: [größe, mtime, sha1]}) –
 *  so wird ein Bild nur einmal gelesen. Liefert [dateiname => sha1] für alle vorhandenen Uploads. */
function media_hashes(): array
{
    $cache = json_decode((string) setting_get('media_hashes'), true);
    $cache = is_array($cache) ? $cache : [];
    $out = [];
    $fresh = [];
    $changed = false;
    foreach (glob(MEDIA_DIR . '/*.{jpg,jpeg,png,webp,gif,JPG,JPEG,PNG,WEBP,GIF}', GLOB_BRACE) ?: [] as $f) {
        $n = basename($f);
        $sz = (int) filesize($f);
        $mt = (int) filemtime($f);
        $e = $cache[$n] ?? null;
        if (!is_array($e) || $e[0] !== $sz || $e[1] !== $mt) {
            $e = [$sz, $mt, (string) sha1_file($f)];
            $changed = true;
        }
        $fresh[$n] = $e;
        $out[$n] = $e[2];
    }
    if ($changed || count($fresh) !== count($cache)) {
        setting_set('media_hashes', json_encode($fresh));
    }
    return $out;
}

/** Gibt es dieses Bild (gleicher Inhalt) schon? → Dateiname oder null */
function media_find_duplicate(string $tmpFile): ?string
{
    $h = sha1_file($tmpFile);
    $hits = array_keys(array_filter(media_hashes(), fn($x) => $x === $h));
    if (!$hits) return null;
    // mehrere gleiche Kopien: die schon verwendete nehmen (die übrigen lassen sich dann gefahrlos löschen)
    $refs = count($hits) > 1 ? media_refs() : [];
    foreach ($hits as $n) {
        if (isset($refs[strtolower($n)])) return $n;
    }
    return $hits[0];
}

/** Bilddatei samt verkleinerten Fassungen und Ordner/Schlagwörtern entfernen ($name = Dateiname in uploads/) */
function media_unlink(string $name): bool
{
    $file = MEDIA_DIR . '/' . $name;
    if (!preg_match('~^[A-Za-z0-9._-]+\.(jpe?g|png|webp|gif)$~i', $name) || !is_file($file)) {
        return false;
    }
    media_meta_set(['uploads/' . $name], '', []);   // Ordner/Schlagwörter vergessen (vor dem Löschen – prüft, ob die Datei existiert)
    if (!@unlink($file)) {
        return false;
    }
    foreach (glob(MEDIA_DIR . '/_sizes/' . $name . '.*') ?: [] as $v) {
        @unlink($v);
    }
    return true;
}

/** Mehrere Bilder löschen (Mediathek). Verwendete bleiben; $trash = Bilder, die nur noch im Papierkorb stecken, dürfen weg.
 *  → ['deleted' => [pfad …], 'skipped' => [['path', 'why', 'code'] …]] */
function media_delete_files(array $paths, bool $trash = false): array
{
    $where = media_where();
    $out = ['deleted' => [], 'skipped' => []];
    foreach (array_unique($paths) as $p) {
        if (!preg_match('~^uploads/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~i', $p, $m) || !is_file(MEDIA_DIR . '/' . $m[1])) {
            $out['skipped'][] = ['path' => $p, 'why' => 'Bild nicht gefunden.', 'code' => 404];
            continue;
        }
        $used = $where[strtolower($m[1])] ?? [];
        $live = array_values(array_filter($used, fn($u) => !str_starts_with($u, 'Papierkorb: ')));
        if ($live || ($used && !$trash)) {
            $show = $live ?: $used;
            $out['skipped'][] = ['path' => $p, 'code' => 409, 'why' => 'Das Bild wird noch verwendet: ' . implode(', ', array_slice($show, 0, 3)) . (count($show) > 3 ? ' …' : '') . '.'];
            continue;
        }
        if (media_unlink($m[1])) {
            $out['deleted'][] = $p;
        } else {
            $out['skipped'][] = ['path' => $p, 'why' => 'Die Datei konnte nicht gelöscht werden.', 'code' => 500];
        }
    }
    return $out;
}

/** Bilder einer Seite, die sonst nirgends verwendet werden (auch nicht in anderen Seiten, Inhalten, Einstellungen …).
 *  $pageId = Datensatz-Nummer (sp_pages.id), $content = Inhalt der Seite (JSON). → [dateiname …] */
function media_page_only(int $pageId, string $content): array
{
    if ($pageId <= 0 || !preg_match_all('~uploads(?:\\\\?/|%2F)([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))~i', $content, $m)) {
        return [];
    }
    $mine = array_values(array_unique($m[1]));
    $GLOBALS['MEDIA_UNREADABLE'] = false;
    $others = media_refs($pageId);
    if (!empty($GLOBALS['MEDIA_UNREADABLE'])) {
        return [];   // Teile der Datenbank nicht lesbar → lieber nichts löschen
    }
    return array_values(array_filter($mine, fn($f) => !isset($others[strtolower($f)]) && is_file(MEDIA_DIR . '/' . $f)));
}

/* ---------------------------------------------------------------------
   Ordner und Schlagwörter (nur zum Ordnen in der Mediathek – die Dateien bleiben in uploads/ liegen, Adressen ändern sich nie).
   Gespeichert in sp_settings 'media_meta' (verschlüsselt): {"datei.jpg": {"f": "Ordner", "t": ["Schlagwort", …]}}
   Schlüssel bewusst ohne „uploads/“, damit die Verwendungssuche (media_refs) sie nicht als „verwendet“ zählt.
   --------------------------------------------------------------------- */
function media_meta(): array
{
    $m = json_decode((string) setting_get('media_meta'), true);
    return is_array($m) ? $m : [];
}

function media_clean_label(string $s, int $max): string
{
    return mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['"', '\\'], '', $s)))), 0, $max);
}

/** Ordner/Schlagwörter für Bilder setzen. $folder: null = unverändert, '' = kein Ordner · $tags: null = unverändert (sonst ersetzen) */
function media_meta_set(array $paths, ?string $folder, ?array $tags, array $add = [], array $remove = []): array
{
    $meta = media_meta();
    $clean = fn(array $l) => array_values(array_unique(array_filter(array_map(fn($t) => media_clean_label((string) $t, 30), $l), fn($t) => $t !== '')));
    foreach ($paths as $p) {
        if (!preg_match('~^(?:uploads/)?([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~i', (string) $p, $m) || !is_file(MEDIA_DIR . '/' . $m[1])) {
            continue;
        }
        $e = $meta[$m[1]] ?? ['f' => '', 't' => []];
        if ($folder !== null) $e['f'] = media_clean_label($folder, 60);
        if ($tags !== null) $e['t'] = array_slice($clean($tags), 0, 20);
        if ($add) $e['t'] = array_slice($clean(array_merge($e['t'] ?? [], $add)), 0, 20);
        if ($remove) {
            $rm = array_map('mb_strtolower', $clean($remove));
            $e['t'] = array_values(array_filter($e['t'] ?? [], fn($t) => !in_array(mb_strtolower($t), $rm, true)));
        }
        if (($e['f'] ?? '') === '' && empty($e['t'])) unset($meta[$m[1]]); else $meta[$m[1]] = $e;
    }
    setting_set('media_meta', json_encode($meta, JSON_UNESCAPED_UNICODE));
    return $meta;
}

/** Ordner umbenennen ($to = '' → Ordner auflösen, Bilder bleiben). Gleicher Name wie ein vorhandener Ordner = zusammenführen. */
function media_folder_rename(string $from, string $to): void
{
    $meta = media_meta();
    $to = media_clean_label($to, 60);
    foreach ($meta as $n => $e) {
        if (($e['f'] ?? '') === $from) {
            $meta[$n]['f'] = $to;
            if ($to === '' && empty($e['t'])) unset($meta[$n]);
        }
    }
    setting_set('media_meta', json_encode($meta, JSON_UNESCAPED_UNICODE));
    // auch in der Liste der angelegten Ordner (leere Ordner)
    $list = array_values(array_filter(media_folders_saved(), fn($f) => $f !== $from));
    if ($to !== '') $list[] = $to;
    media_folders_store($list);
}

/* Angelegte Ordner (sp_settings 'media_folders', JSON-Liste): damit ein Ordner auch ohne Bilder bestehen bleibt – z. B. direkt
   nach „Neuer Ordner“, bevor etwas hineingezogen oder hochgeladen wurde. Ordner mit Bildern ergeben sich zusätzlich aus media_meta. */
const MEDIA_FOLDERS_MAX = 200;
function media_folders_saved(): array
{
    $l = json_decode((string) setting_get('media_folders'), true);
    return is_array($l) ? array_values(array_filter($l, fn($f) => is_string($f) && $f !== '')) : [];
}
function media_folders_store(array $list): void
{
    $list = array_values(array_unique(array_filter(array_map(fn($f) => media_clean_label((string) $f, 60), $list), fn($f) => $f !== '')));
    setting_set('media_folders', json_encode(array_slice($list, 0, MEDIA_FOLDERS_MAX), JSON_UNESCAPED_UNICODE));
}
/** Alle Ordner (angelegte + mit Bildern), alphabetisch */
function media_folders(): array
{
    $all = media_folders_saved();
    foreach (media_meta() as $e) if (($e['f'] ?? '') !== '') $all[] = $e['f'];
    $all = array_values(array_unique($all));
    usort($all, fn($a, $b) => strnatcasecmp($a, $b));
    return $all;
}
/** Neuen (leeren) Ordner anlegen; liefert den bereinigten Namen */
function media_folder_create(string $name): string
{
    $name = media_clean_label($name, 60);
    if ($name === '') {
        throw new InvalidArgumentException('Bitte gib einen Ordnernamen ein.');
    }
    $list = media_folders_saved();
    if (count($list) >= MEDIA_FOLDERS_MAX) {
        throw new InvalidArgumentException('Höchstens ' . MEDIA_FOLDERS_MAX . ' Ordner.');
    }
    $list[] = $name;
    media_folders_store($list);
    return $name;
}

/** Alle Bilder der Mediathek mit Größe, Maßen, Verwendung und Doppelten (gleicher Fingerabdruck) */
function media_list(): array
{
    $where = media_where();
    $hashes = media_hashes();
    $meta = media_meta();
    $byHash = [];
    foreach ($hashes as $n => $h) $byHash[$h][] = $n;
    $out = [];
    foreach ($hashes as $n => $h) {
        $f = MEDIA_DIR . '/' . $n;
        $dim = @getimagesize($f);
        $vb = 0;
        foreach (media_variant_files($n) as $v) $vb += (int) filesize($v);
        $out[] = ['path' => 'uploads/' . $n, 'name' => $n, 'url' => url('uploads/' . $n), 'bytes' => (int) filesize($f), 'variantBytes' => $vb,
            'time' => (int) filemtime($f), 'w' => $dim[0] ?? 0, 'h' => $dim[1] ?? 0, 'used' => $where[strtolower($n)] ?? [],
            'dupes' => array_values(array_diff($byHash[$h], [$n])), 'recent' => time() - (int) filemtime($f) < MEDIA_GRACE,
            'folder' => (string) ($meta[$n]['f'] ?? ''), 'tags' => array_values($meta[$n]['t'] ?? [])];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

/** Verkleinerte Fassungen eines Bildes (Dateipfade) */
function media_variant_files(string $file): array
{
    return glob(MEDIA_DIR . '/_sizes/' . $file . '.*') ?: [];
}

/** Übersicht: alle Bilder mit Status; dazu verwaiste Fassungen (Original fehlt) */
function media_scan(): array
{
    $refs = media_refs();
    $now = time();
    $out = ['unused' => [], 'used' => 0, 'usedBytes' => 0, 'recent' => 0, 'total' => 0, 'totalBytes' => 0, 'orphans' => 0, 'orphanBytes' => 0];
    $originals = [];
    foreach (glob(MEDIA_DIR . '/*.{jpg,jpeg,png,webp,gif,JPG,JPEG,PNG,WEBP,GIF}', GLOB_BRACE) ?: [] as $f) {
        $name = basename($f);
        $originals[$name] = true;
        $bytes = (int) filesize($f);
        foreach (media_variant_files($name) as $v) {
            $bytes += (int) filesize($v);
        }
        $out['total']++;
        $out['totalBytes'] += $bytes;
        if (isset($refs[strtolower($name)])) {
            $out['used']++;
            $out['usedBytes'] += $bytes;
        } elseif ($now - (int) filemtime($f) < MEDIA_GRACE) {
            $out['recent']++;
        } else {
            $dim = @getimagesize($f);
            $out['unused'][] = ['path' => 'uploads/' . $name, 'name' => $name, 'url' => url('uploads/' . $name), 'bytes' => $bytes,
                'time' => (int) filemtime($f), 'w' => $dim[0] ?? 0, 'h' => $dim[1] ?? 0];
        }
    }
    foreach (glob(MEDIA_DIR . '/_sizes/*') ?: [] as $v) {   // Fassungen, deren Original es nicht mehr gibt
        $orig = preg_replace('~\.\d+\.(webp|jpg)$~', '', basename($v));
        if (!isset($originals[$orig])) {
            $out['orphans']++;
            $out['orphanBytes'] += (int) filesize($v);
        }
    }
    usort($out['unused'], fn($a, $b) => $b['bytes'] <=> $a['bytes']);   // größte zuerst – da lohnt es sich
    if (!empty($GLOBALS['MEDIA_UNREADABLE'])) {   // Daten nicht vollständig lesbar → nichts zum Löschen anbieten
        $out['used'] += count($out['unused']);
        $out['unused'] = [];
        $out['unreadable'] = true;
    }
    return $out;
}

/** Ausgewählte Bilder löschen – jedes wird direkt vorher noch einmal geprüft. Verwaiste Fassungen gehen immer mit. */
function media_cleanup(array $paths, bool $orphans = true): array
{
    $refs = media_refs();
    $deleted = 0;
    $freed = 0;
    $skipped = [];
    if (!empty($GLOBALS['MEDIA_UNREADABLE'])) {   // verschlüsselte Daten nicht lesbar → Verwendung unklar → nichts löschen
        return ['deleted' => 0, 'orphans' => 0, 'freed' => 0, 'skipped' => array_map('basename', array_filter($paths, 'is_string'))];
    }
    foreach (array_slice(array_unique($paths), 0, 2000) as $p) {
        if (!is_string($p) || !preg_match('~^uploads/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~i', $p, $m) || !is_file(MEDIA_DIR . '/' . $m[1])) {
            continue;
        }
        $file = MEDIA_DIR . '/' . $m[1];
        if (isset($refs[strtolower($m[1])]) || time() - (int) filemtime($file) < MEDIA_GRACE) {
            $skipped[] = $m[1];   // inzwischen wieder verwendet bzw. ganz neu
            continue;
        }
        foreach (array_merge([$file], media_variant_files($m[1])) as $f) {
            $b = (int) @filesize($f);
            if (@unlink($f)) {
                $freed += $b;
            }
        }
        $deleted++;
    }
    $orph = 0;
    if ($orphans) {
        foreach (glob(MEDIA_DIR . '/_sizes/*') ?: [] as $v) {
            $orig = preg_replace('~\.\d+\.(webp|jpg)$~', '', basename($v));
            if (!is_file(MEDIA_DIR . '/' . $orig)) {
                $b = (int) filesize($v);
                if (@unlink($v)) {
                    $freed += $b;
                    $orph++;
                }
            }
        }
    }
    return ['deleted' => $deleted, 'orphans' => $orph, 'freed' => $freed, 'skipped' => $skipped];
}
