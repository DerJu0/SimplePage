<?php
/* =====================================================================
   SimplePage – Backup & Wiederherstellung
   Ein Backup ist eine ZIP-Datei in storage/backups/ (per .htaccess gesperrt) mit:
     backup.json    – Infos (Zeitpunkt, Art, Tabellen, Dateien)
     datenbank.sql  – alle Tabellen sp_* (Aufbau + Inhalt)
     uploads/…      – hochgeladene Bilder
     fonts/…        – eigene Schriften
     storage/files/… – Fileserver-Dateien (nur wenn gewählt)
   Kein ZipArchive nötig: Schreiben ohne Komprimierung, Lesen kann auch „deflate“ (gzinflate).
   Automatisch: wöchentlich (Einstellung), beim ersten Seitenaufruf nach Ablauf der Woche.
   ===================================================================== */
declare(strict_types=1);

defined('BK_DIR') || define('BK_DIR', ROOT . '/storage/backups');   // vorher definiert = anderer Ordner (nur für Tests)
const BK_SQL_END = "\n/*SP-END*/\n";   // Trenner zwischen SQL-Befehlen (Texte dürfen „;“ und Zeilenumbrüche enthalten)

function bk_init(): void
{
    if (!is_dir(BK_DIR)) {
        @mkdir(BK_DIR, 0775, true);
    }
    if (!is_file(BK_DIR . '/.htaccess')) {
        @file_put_contents(BK_DIR . '/.htaccess', "Require all denied\n");
    }
}

/* ---------------------------------------------------------------------
   ZIP schreiben (gespeichert, ohne Komprimierung) – in eine Datei
   --------------------------------------------------------------------- */
final class SPZip
{
    private $fh;
    private string $central = '';
    private int $offset = 0;
    private int $count = 0;

    public function __construct(string $file)
    {
        $this->fh = fopen($file, 'wb');
        if (!$this->fh) {
            throw new RuntimeException('Backup-Datei kann nicht geschrieben werden (Schreibrechte für storage/backups?).');
        }
    }

    private static function dos(int $t): array
    {
        $d = getdate($t);
        return [(($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2)) & 0xffff,
                ((max(0, $d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday']) & 0xffff];
    }

    private function header(string $name, int $crc, int $size, int $mtime): void
    {
        if ($this->offset + $size > 0xFFFFFFF0) {
            throw new RuntimeException('Backup wird größer als 4 GB – bitte ohne Fileserver-Dateien sichern.');
        }
        [$t, $d] = self::dos($mtime);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $t, $d, $crc, $size, $size, strlen($name), 0) . $name;
        $this->put($local);
        $this->central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $t, $d, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $this->offset) . $name;
        $this->offset += strlen($local) + $size;
        $this->count++;
    }

    public function addString(string $name, string $data): void
    {
        $this->header($name, (int) hexdec(hash('crc32b', $data)), strlen($data), time());
        $this->put($data);
    }

    /** Schreiben mit Prüfung – bei voller Platte bricht das Backup ab, statt eine abgeschnittene ZIP als „fertig“ abzulegen */
    private function put(string $s): void
    {
        $w = fwrite($this->fh, $s);
        if ($w === false || $w < strlen($s)) {
            throw new RuntimeException('Backup konnte nicht vollständig geschrieben werden – Speicherplatz voll?');
        }
    }

    public function addFile(string $name, string $abs): void
    {
        $size = (int) filesize($abs);
        $this->header($name, (int) hexdec(hash_file('crc32b', $abs)), $size, (int) filemtime($abs));
        $in = fopen($abs, 'rb');
        $w = stream_copy_to_stream($in, $this->fh);
        fclose($in);
        if ($w !== $size) {
            throw new RuntimeException('Backup konnte nicht vollständig geschrieben werden – Speicherplatz voll? (' . $name . ')');
        }
    }

    public function finish(): void
    {
        $this->put($this->central . pack('VvvvvVVv', 0x06054b50, 0, 0, $this->count, $this->count, strlen($this->central), $this->offset, 0));
        if (!fclose($this->fh)) {
            throw new RuntimeException('Backup konnte nicht abgeschlossen werden – Speicherplatz voll?');
        }
    }

    /** Datei schließen ohne Fertigstellen (nach einem Fehler, damit sie gelöscht werden kann – Windows sperrt offene Dateien) */
    public function abort(): void
    {
        if (is_resource($this->fh)) @fclose($this->fh);
    }
}

/* ---------------------------------------------------------------------
   ZIP lesen: Inhaltsverzeichnis + einzelne Einträge (stored oder deflate)
   --------------------------------------------------------------------- */
function bk_zip_index(string $file): array
{
    $fh = fopen($file, 'rb');
    $size = filesize($file);
    $tail = min($size, 65557);
    fseek($fh, $size - $tail);
    $buf = fread($fh, $tail);
    $pos = strrpos($buf, pack('V', 0x06054b50));
    if ($pos === false) {
        fclose($fh);
        throw new RuntimeException('Keine gültige ZIP-Datei.');
    }
    $eocd = unpack('Vsig/vdisk/vcd/ventries/vtotal/Vsize/Voffset', substr($buf, $pos, 20));
    fseek($fh, $eocd['offset']);
    $cd = fread($fh, $eocd['size']);
    $out = [];
    for ($p = 0, $i = 0; $i < $eocd['total'] && $p < strlen($cd); $i++) {
        $h = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/vint/Vext/Voffset', substr($cd, $p, 46));
        $name = substr($cd, $p + 46, $h['nlen']);
        $out[$name] = ['method' => $h['method'], 'csize' => $h['csize'], 'usize' => $h['usize'], 'offset' => $h['offset'], 'crc' => $h['crc']];
        $p += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
    }
    fclose($fh);
    return $out;
}

/** Eintrag in eine Datei entpacken (oder als Text zurückgeben, wenn $target null ist) */
function bk_zip_extract(string $file, array $e, ?string $target)
{
    $fh = fopen($file, 'rb');
    fseek($fh, $e['offset']);
    $lh = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', fread($fh, 30));
    fseek($fh, $e['offset'] + 30 + $lh['nlen'] + $lh['elen']);
    if ($e['method'] === 8) {   // deflate (z. B. mit Windows gepackt)
        $data = gzinflate(fread($fh, max(1, $e['csize'])));
        fclose($fh);
        if ($data === false) {
            throw new RuntimeException('Eintrag kann nicht entpackt werden.');
        }
        return $target === null ? $data : file_put_contents($target, $data);
    }
    if ($e['method'] !== 0) {
        fclose($fh);
        throw new RuntimeException('Nicht unterstütztes Packverfahren in der ZIP-Datei.');
    }
    if ($target === null) {
        $data = $e['csize'] ? fread($fh, $e['csize']) : '';
        fclose($fh);
        return $data;
    }
    $out = fopen($target, 'wb');
    stream_copy_to_stream($fh, $out, $e['csize']);
    fclose($out);
    fclose($fh);
    return true;
}

/* ---------------------------------------------------------------------
   Datenbank als SQL
   --------------------------------------------------------------------- */
function bk_tables(): array
{
    return array_values(array_filter(db()->query("SHOW TABLES LIKE 'e5\\_%'")->fetchAll(PDO::FETCH_COLUMN), fn($t) => preg_match('/^sp_[a-z0-9_]+$/', $t)));
}

function bk_sql(): string
{
    $pdo = db();
    $sql = "-- SimplePage Datenbank-Backup " . date('c') . "\nSET NAMES utf8mb4" . BK_SQL_END . "SET FOREIGN_KEY_CHECKS=0" . BK_SQL_END;
    foreach (bk_tables() as $t) {
        $create = $pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(PDO::FETCH_NUM)[1];
        $sql .= 'DROP TABLE IF EXISTS `' . $t . '`' . BK_SQL_END . $create . BK_SQL_END;
        $rows = $pdo->query('SELECT * FROM `' . $t . '`', PDO::FETCH_ASSOC);
        $batch = [];
        $cols = null;
        foreach ($rows as $r) {
            $cols ??= '(`' . implode('`,`', array_keys($r)) . '`)';
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $r)) . ')';
            if (count($batch) >= 200) {
                $sql .= 'INSERT INTO `' . $t . '` ' . $cols . ' VALUES ' . implode(',', $batch) . BK_SQL_END;
                $batch = [];
            }
        }
        if ($batch) {
            $sql .= 'INSERT INTO `' . $t . '` ' . $cols . ' VALUES ' . implode(',', $batch) . BK_SQL_END;
        }
    }
    return $sql . 'SET FOREIGN_KEY_CHECKS=1' . BK_SQL_END;
}

/** Dateien eines Ordners (rekursiv, ohne versteckte) → [Pfad im ZIP => absoluter Pfad] */
function bk_walk(string $abs, string $prefix): array
{
    $out = [];
    foreach (is_dir($abs) ? (scandir($abs) ?: []) : [] as $n) {
        if ($n === '.' || $n === '..' || $n[0] === '.') {
            continue;
        }
        if (is_dir("$abs/$n")) {
            $out += bk_walk("$abs/$n", "$prefix$n/");
        } else {
            $out["$prefix$n"] = "$abs/$n";
        }
    }
    return $out;
}

/* ---------------------------------------------------------------------
   Anlegen / Liste / Löschen
   --------------------------------------------------------------------- */
function backup_create(bool $withFiles, string $kind = 'manuell'): array
{
    bk_init();
    @set_time_limit(0);
    $name = 'sp-backup-' . date('Y-m-d-His') . '-' . preg_replace('/[^a-z]/', '', $kind) . '.zip';
    $tmp = BK_DIR . '/.' . $name . '.part';
    // Rechnungs-PDFs und Logo gehören immer ins Backup (Aufbewahrungspflicht)
    $files = bk_walk(ROOT . '/uploads', 'uploads/') + bk_walk(ROOT . '/fonts', 'fonts/');
    $zip = null;
    try {
        $zip = new SPZip($tmp);
        $zip->addString('datenbank.sql', bk_sql());
        foreach ($files as $inner => $abs) {
            $zip->addFile($inner, $abs);
        }
        $zip->addString('backup.json', json_encode(['app' => 'SimplePage', 'created' => date('c'), 'kind' => $kind, 'withFiles' => $withFiles,
            'tables' => bk_tables(), 'files' => count($files), 'by' => function_exists('pb_me') ? (pb_me()['username'] ?? '') : ''], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->finish();
        if (!@rename($tmp, BK_DIR . '/' . $name)) {
            throw new RuntimeException('Backup-Datei konnte nicht umbenannt werden.');
        }
    } catch (Throwable $e) {
        if ($zip) $zip->abort();
        @unlink($tmp);
        throw $e;
    }
    return ['name' => $name, 'size' => filesize(BK_DIR . '/' . $name), 'files' => count($files)];
}

function backup_list(): array
{
    bk_init();
    $out = [];
    foreach (glob(BK_DIR . '/*.zip') ?: [] as $f) {
        $n = basename($f);
        preg_match('/-(manuell|automatisch|vorwiederherstellung|hochgeladen)\.zip$/', $n, $m);
        $out[] = ['name' => $n, 'size' => filesize($f), 'time' => date('c', filemtime($f)), 'kind' => $m[1] ?? 'unbekannt'];
    }
    usort($out, fn($a, $b) => strcmp($b['time'], $a['time']));
    return $out;
}

function backup_file(string $name): ?string
{
    $name = basename($name);
    return preg_match('/^[A-Za-z0-9._-]+\.zip$/', $name) && is_file(BK_DIR . '/' . $name) ? BK_DIR . '/' . $name : null;
}

/* ---------------------------------------------------------------------
   Wiederherstellen: vorher automatisch ein Sicherheits-Backup; dann Datenbank ersetzen
   und Dateien zurückschreiben (vorhandene gleichnamige werden überschrieben, andere bleiben).
   --------------------------------------------------------------------- */
/** Ist ein Befehl aus datenbank.sql harmlos? Nur genau die Befehlsarten, die backup_create() schreibt, genau ein Befehl je
 *  Abschnitt und nichts Gefährliches – sonst ließe sich hinter „INSERT INTO `sp_x` …;“ beliebiges SQL anhängen
 *  (z. B. SELECT … INTO OUTFILE → Webshell). Zeichenketten und `Namen` werden vor der Prüfung ausgeblendet. */
function bk_stmt_ok(string $stmt): bool
{
    if (!preg_match('/^(SET (NAMES utf8mb4|FOREIGN_KEY_CHECKS=[01])$|DROP TABLE IF EXISTS `sp_\w+`$|CREATE TABLE `sp_\w+` |INSERT INTO `sp_\w+` )/', $stmt)) {
        return false;
    }
    $bare = preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/s", '/`[^`]*`/'], ["''", '``'], $stmt);
    return $bare !== null && !str_contains($bare, ';') && !str_contains($bare, '"') && !str_contains($bare, '/*') && !str_contains($bare, '#') && !str_contains($bare, '--')
        && !preg_match('/\b(SELECT|UNION|OUTFILE|DUMPFILE|LOAD_FILE|LOAD\s+DATA|GRANT|REVOKE|ALTER\s+USER|CREATE\s+(USER|FUNCTION|PROCEDURE|TRIGGER|EVENT|VIEW)|SLEEP|BENCHMARK|SHUTDOWN|INSTALL|HANDLER|PREPARE|EXECUTE|CALL|DO)\b/i', $bare);
}

function backup_restore(string $file): array
{
    @set_time_limit(0);
    $idx = bk_zip_index($file);
    if (!isset($idx['datenbank.sql'])) {
        throw new RuntimeException('Das ist kein SimplePage-Backup (datenbank.sql fehlt).');
    }
    // Sicherheits-Backup des aktuellen Stands (mit Fileserver-Dateien nur, wenn das Backup selbst welche enthält)
    $hasFiles = (bool) array_filter(array_keys($idx), fn($k) => str_starts_with($k, 'storage/files/'));
    $safety = backup_create($hasFiles, 'vorwiederherstellung');
    $sql = (string) bk_zip_extract($file, $idx['datenbank.sql'], null);
    $pdo = db();
    // Zeichenketten so lesen, wie bk_stmt_ok() sie prüft (Backslash maskiert) – mit NO_BACKSLASH_ESCAPES endete ein Text früher
    $pdo->exec("SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'NO_BACKSLASH_ESCAPES', '')");
    $n = 0;
    foreach (explode(BK_SQL_END, $sql) as $stmt) {
        $stmt = trim(preg_replace('/^--[^\n]*\n/m', '', $stmt));
        if ($stmt === '') {
            continue;
        }
        if (!bk_stmt_ok($stmt)) {
            throw new RuntimeException('Unerwarteter Befehl im Backup – Wiederherstellung abgebrochen.');
        }
        $pdo->exec($stmt);
        $n++;
    }
    $files = 0;
    foreach ($idx as $inner => $e) {
        if (!preg_match('~^(uploads|fonts|storage/files|storage/invoices)/(.+)$~', $inner, $m) || str_ends_with($inner, '/')) {
            continue;
        }
        // keine Pfad-Tricks: unter Windows ist auch „\“ ein Trenner, „:“ öffnet Laufwerke/Datenströme
        if (preg_match('~[\\\\:\x00-\x1f]~', $m[2])) {
            continue;
        }
        $parts = explode('/', $m[2]);
        if (array_filter($parts, fn($p) => $p === '' || $p === '.' || $p === '..' || $p[0] === '.' || rtrim($p, '. ') !== $p)) {
            continue;   // keine versteckten Dateien, keine Namen mit Punkt/Leerzeichen am Ende (Windows schneidet sie ab)
        }
        // Website-Ordner (uploads, fonts) nur mit unbedenklichen Endungen – kein Skript/HTML/SVG auf der eigenen Domain;
        // Fileserver und Rechnungen liegen unter storage/ (dort gesperrt, Auslieferung nur als Download) – Skripte trotzdem nie
        $ext = strtolower(pathinfo($inner, PATHINFO_EXTENSION));
        if ($m[1] === 'uploads' && !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'ico', 'json', 'mp4', 'webm', 'mov', 'm4v'], true)) {
            continue;
        }
        if ($m[1] === 'fonts' && !in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) {
            continue;
        }
        if (preg_match('/\.(php\d?|phtml|pht|phps|phar|shtml|cgi|pl|py|asp|aspx|jsp|htaccess|htpasswd|user\.ini)$/i', $inner) || preg_match('/\.php\d?\./i', $inner)) {
            continue;
        }
        $target = ROOT . '/' . $inner;
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0775, true);
        }
        bk_zip_extract($file, $e, $target);
        $files++;
    }
    return ['statements' => $n, 'files' => $files, 'safety' => $safety['name']];
}

/** Alte automatische Backups löschen (nur die neuesten $keep bleiben) und Reste abgebrochener Läufe (*.part) entfernen.
 *  Läuft unabhängig davon, ob gerade ein neues Backup angelegt wird – früher wurde nur nach einem erfolgreichen Backup
 *  aufgeräumt, und abgebrochene Läufe ließen jedes Mal eine versteckte, nie gelöschte .part-Datei zurück (Speicher voll). */
function backup_prune(int $keep, int $partAge = 3 * 3600): int
{
    bk_init();
    $n = 0;
    $auto = array_values(array_filter(backup_list(), fn($b) => $b['kind'] === 'automatisch'));
    foreach (array_slice($auto, max(1, $keep)) as $old) {
        if (@unlink(BK_DIR . '/' . $old['name'])) $n++;
    }
    return $n + bk_clean_parts($partAge);
}

/** Reste abgebrochener Backups (.…zip.part) löschen – läuft gerade ein Backup, ist seine .part-Datei frisch und bleibt */
function bk_clean_parts(int $partAge = 3 * 3600): int
{
    $n = 0;
    foreach (glob(BK_DIR . '/.*.part') ?: [] as $f) {
        if (@filemtime($f) < time() - $partAge && @unlink($f)) $n++;
    }
    return $n;
}

/** Zustand des automatischen Backups für die Verwaltung: Text des letzten Fehlschlags (leer = alles gut) */
function backup_auto_problem(): string
{
    $try = BK_DIR . '/.attempt';
    if (!is_file($try)) return '';
    $t = trim((string) @file_get_contents($try));
    // „Läuft …“ älter als 3 h = hart abgebrochen (Zeitlimit des Servers)
    if (str_starts_with($t, 'Läuft')) {
        return filemtime($try) < time() - 3 * 3600 ? 'Das letzte automatische Backup wurde vom Server abgebrochen (vermutlich Zeitlimit) – nächster Versuch nach 24 h. Tipp: ohne Fileserver-Dateien sichern.' : '';
    }
    return $t . ' – nächster Versuch ' . date('d.m.Y H:i', filemtime($try) + 86400) . '.';
}

/** Ungefähre Größe eines Backups in Bytes (Dateien + Puffer für die Datenbank) – für die Platzprüfung vorher */
function backup_estimate(bool $withFiles): int
{
    $files = bk_walk(ROOT . '/uploads', 'uploads/') + bk_walk(ROOT . '/fonts', 'fonts/');
    return array_sum(array_map(fn($a) => (int) @filesize($a), $files)) + 64 * 1024 * 1024;
}

/** Wöchentliches automatisches Backup (Einstellung) + alte automatische aufräumen; höchstens einmal pro Stunde geprüft.
 *  Nach einem Fehlschlag (Fehler, zu wenig Platz oder abgebrochener Lauf) erst nach 24 h ein neuer Versuch. */
function backup_maintenance(): void
{
    if (!cfg('backupAuto')) {
        return;
    }
    bk_init();
    $mark = BK_DIR . '/.check';
    if (is_file($mark) && filemtime($mark) > time() - 3600) {
        return;
    }
    @touch($mark);
    // nur ein Lauf gleichzeitig (zwei Seitenaufrufe in derselben Sekunde)
    $lock = @fopen(BK_DIR . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    try {
        $keep = max(1, (int) cfg('backupKeep'));
        backup_prune($keep);   // immer aufräumen – auch wenn danach kein neues Backup entsteht oder es fehlschlägt
        $auto = array_values(array_filter(backup_list(), fn($b) => $b['kind'] === 'automatisch'));
        if ($auto && strtotime($auto[0]['time']) >= time() - 7 * 86400) {
            return;
        }
        // letzter Versuch fehlgeschlagen/abgebrochen (Marke ohne Erfolg) → erst nach 24 h wieder
        $try = BK_DIR . '/.attempt';
        if (is_file($try) && filemtime($try) > time() - 86400) {
            return;
        }
        $withFiles = (bool) cfg('backupFiles');
        $need = backup_estimate($withFiles);
        $free = @disk_free_space(BK_DIR);
        // vorher Platz schaffen: das älteste behaltene muss ohnehin gleich weichen (danach wären es $keep + 1)
        if ($free !== false && $free < $need * 1.2 && count($auto) >= $keep) {
            @unlink(BK_DIR . '/' . $auto[count($auto) - 1]['name']);
            $free = @disk_free_space(BK_DIR);
        }
        if ($free !== false && $free < $need * 1.2) {
            @file_put_contents($try, 'Zu wenig Speicherplatz: frei ' . round($free / 1048576) . ' MB, benötigt etwa ' . round($need * 1.2 / 1048576) . ' MB');
            error_log('SimplePage Backup übersprungen: zu wenig Speicherplatz');
            return;
        }
        @file_put_contents($try, 'Läuft/abgebrochen seit ' . date('c'));   // bleibt stehen, falls der Lauf hart abgebrochen wird
        @ignore_user_abort(true);
        try {
            backup_create($withFiles, 'automatisch');
            @unlink($try);
        } catch (Throwable $e) {
            @file_put_contents($try, 'Fehler: ' . $e->getMessage());
            throw $e;
        } finally {
            backup_prune($keep);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
