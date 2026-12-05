<?php
/* =====================================================================
   SimplePage – Website-Inhalte aus der Datenbank (Tabelle sp_entries)
   COLLECTIONS beschreibt jede Sammlung (Felder wie bei den Bausteinen);
   der Pagebuilder baut daraus seine Formulare, die Website liest hier.

   Am Ende dieser Datei werden $POSTS, $PRESS, $EQUIPMENT, $ACTIVITIES,
   $BRANDS aus der Datenbank gefüllt – im selben
   Format wie früher in inc/data.php. Ist die Datenbank nicht erreichbar,
   bleiben die Inhalte aus inc/data.php als Rückfall stehen.
   ===================================================================== */
declare(strict_types=1);

const EQUIPMENT_CATEGORIES = [
    'Kamera'    => 'camera',
    'Objektive' => 'lens',
    'Mikrofon'  => 'mic',
    'Stativ'    => 'tripod',
    'Filter'    => 'filter',
    'Sonstige'  => 'box',
    'Software'  => 'code',
];

/* ---------------------------------------------------------------------
   Eigene Inhaltsarten (in der Verwaltung angelegt, z. B. „Reisen“ oder „Projekte“)
   Gespeichert in sp_settings 'collections_custom' als Liste [{key, label, item, icon, base, desc}].
   Jede funktioniert wie ein Blog: Übersicht unter /<base>, Einträge unter /<base>/<adresse>.
   --------------------------------------------------------------------- */
const CUSTOM_ICONS = ['blog', 'camera', 'image', 'video', 'star', 'globe', 'pin', 'calendar', 'bolt', 'layers', 'doc', 'mic', 'user', 'grid'];
const CUSTOM_FIELDS = [
    ['key' => 'title',     'type' => 'text',     'label' => 'Titel', 'default' => 'Neuer Eintrag'],
    ['key' => 'slug',      'type' => 'slug',     'label' => 'Adresse', 'default' => ''],
    ['key' => 'subtitle',  'type' => 'text',     'label' => 'Untertitel', 'default' => ''],
    ['key' => 'date',      'type' => 'date',     'label' => 'Datum', 'default' => ''],
    ['key' => 'excerpt',   'type' => 'textarea', 'label' => 'Kurztext (Vorschau in der Übersicht)', 'default' => ''],
    ['key' => 'cover',     'type' => 'image',    'label' => 'Titelbild', 'default' => ''],
    ['key' => 'text',      'type' => 'textarea', 'label' => 'Text', 'default' => ''],
    ['key' => 'images',    'type' => 'list',     'label' => 'Bilder', 'item' => 'Bild', 'max' => 80, 'fields' => [
        ['key' => 'image', 'type' => 'image', 'label' => 'Bild', 'default' => ''],
        ['key' => 'alt',   'type' => 'text',  'label' => 'Beschreibung', 'default' => ''],
    ]],
    ['key' => 'credit',    'type' => 'text',     'label' => 'Bildnachweis', 'default' => ''],
];

/** Eigene Inhaltsarten aus der Datenbank (ohne Datenbank: keine) */
function custom_collections(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $cache = [];
    if (function_exists('db_ok') && db_ok()) {
        try {
            $list = json_decode((string) setting_get('collections_custom'), true);
            foreach (is_array($list) ? $list : [] as $c) {
                if (is_array($c) && preg_match('/^c_[a-z0-9]{4,20}$/', (string) ($c['key'] ?? '')) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) ($c['base'] ?? ''))) {
                    $cache[$c['key']] = $c;
                }
            }
        } catch (Throwable $e) {
            error_log('SimplePage eigene Inhaltsarten: ' . $e->getMessage());
        }
    }
    return $cache;
}

function custom_collections_save(array $list): void
{
    setting_set('collections_custom', json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    custom_collections(true);
}

/** Sammlungs-Beschreibung für eine eigene Inhaltsart (gleiches Format wie die festen) */
function custom_collection_def(array $c): array
{
    return [
        'label' => $c['label'], 'item' => $c['item'] ?: 'Eintrag', 'icon' => $c['icon'] ?: 'blog', 'order' => 'date', 'dateKey' => 'date', 'slugKey' => 'slug',
        'titleKey' => 'title', 'subKey' => 'date', 'view' => $c['base'], 'base' => $c['base'], 'custom' => true,
        'desc' => ($c['desc'] ?? '') !== '' ? $c['desc'] : 'Eigene Inhaltsart – Übersicht unter /' . $c['base'] . ', Einträge unter /' . $c['base'] . '/<adresse>.',
        'fields' => CUSTOM_FIELDS,
    ];
}

/* Feste Inhaltsarten (Blog, Pressefotos …) lassen sich unter Verwaltung → Inhalte entfernen. Sie verschwinden dann aus der
   Verwaltung und von der Website (Listen, Bausteine, Sitemap); die Einträge bleiben in der Datenbank und kommen mit
   „Wiederherstellen“ (Inhalte → „+ Neu“) unverändert zurück. Gespeichert in sp_settings 'collections_removed'. */
const BUILTIN_COLLECTIONS = ['posts', 'press', 'equipment', 'activities', 'brands'];

function removed_collections(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $cache = [];
    if (function_exists('db_ok') && db_ok()) {
        try {
            $list = json_decode((string) setting_get('collections_removed'), true);
            $cache = array_values(array_intersect(is_array($list) ? array_map('strval', $list) : [], BUILTIN_COLLECTIONS));
        } catch (Throwable $e) {
            error_log('SimplePage entfernte Inhaltsarten: ' . $e->getMessage());
        }
    }
    return $cache;
}

function removed_collections_save(array $keys): void
{
    setting_set('collections_removed', json_encode(array_values(array_intersect(array_unique($keys), BUILTIN_COLLECTIONS))));
    removed_collections(true);
}

define('COLLECTIONS_ALL', array_merge([
    'posts' => [
        'label' => 'Blog', 'item' => 'Beitrag', 'icon' => 'blog', 'order' => 'date', 'dateKey' => 'published', 'slugKey' => 'slug',
        'titleKey' => 'title', 'subKey' => 'published', 'view' => '{slug}', 'base' => 'blog', 'postPages' => true,
        'desc' => 'Beiträge erscheinen unter „Blog“ und unter /blog/<adresse>. Mit „Im Pagebuilder gestalten“ bekommt ein Beitrag eine eigene Seite aus Bausteinen.',
        'fields' => [
            ['key' => 'title',     'type' => 'text',     'label' => 'Titel', 'default' => 'Neuer Beitrag'],
            ['key' => 'slug',      'type' => 'slug',     'label' => 'Adresse', 'default' => ''],
            ['key' => 'subtitle',  'type' => 'text',     'label' => 'Untertitel', 'default' => ''],
            ['key' => 'excerpt',   'type' => 'textarea', 'label' => 'Kurztext (Vorschau in der Übersicht)', 'default' => ''],
            ['key' => 'tags',      'type' => 'text',     'label' => 'Kategorien (mit Komma getrennt, z. B. Motorsport, Automotive) – erscheinen als Filter in der Blog-Übersicht', 'default' => ''],
            ['key' => 'keywords',  'type' => 'text',     'label' => 'Schlagwörter (mit Komma getrennt, z. B. Porsche, 24h Nürburgring, Nachtfotografie) – erscheinen als #Schlagwort im Beitrag, anklickbar', 'default' => ''],
            ['key' => 'author',    'type' => 'text',     'label' => 'Autor', 'default' => ''],
            ['key' => 'published', 'type' => 'date',     'label' => 'Veröffentlicht am (liegt das Datum in der Zukunft, erscheint der Beitrag erst an diesem Tag)', 'default' => ''],
            ['key' => 'shot',      'type' => 'date',     'label' => 'Aufgenommen am', 'default' => ''],
            ['key' => 'cover',     'type' => 'image',    'label' => 'Titelbild', 'default' => ''],
            ['key' => 'coverLogo', 'type' => 'checkbox', 'label' => 'Titelbild ist ein Logo (ganz zeigen)', 'default' => false],
            ['key' => 'gear',      'type' => 'list',     'label' => 'Ausrüstung', 'item' => 'Gerät', 'max' => 12, 'fields' => [
                ['key' => 'text', 'type' => 'text', 'label' => 'Kamera / Objektiv', 'default' => ''],
            ]],
            ['key' => 'images',    'type' => 'list',     'label' => 'Bilder', 'item' => 'Bild', 'max' => 80, 'fields' => [
                ['key' => 'image', 'type' => 'image',    'label' => 'Bild', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',     'label' => 'Beschreibung', 'default' => ''],
                ['key' => 'logo',  'type' => 'checkbox', 'label' => 'Ist ein Logo (ganz zeigen)', 'default' => false],
            ]],
            ['key' => 'credit',    'type' => 'text',     'label' => 'Bildnachweis', 'default' => ''],
        ],
    ],
    'press' => [
        'label' => 'Pressefotos', 'item' => 'Einsatz', 'icon' => 'press', 'order' => 'date', 'dateKey' => 'date',
        'titleKey' => 'title', 'subKey' => 'place', 'view' => 'pressefotos',
        'desc' => 'Pressefotos nach Einsatz – neueste zuerst. Die Übersicht zeigt der Baustein „Website-Inhalte“ (Quelle Pressefotos).',
        'fields' => [
            ['key' => 'title',  'type' => 'text', 'label' => 'Überschrift', 'default' => 'Neuer Einsatz'],
            ['key' => 'code',   'type' => 'text', 'label' => 'Kennung (z. B. 2026-0442)', 'default' => ''],
            ['key' => 'place',  'type' => 'text', 'label' => 'Ort', 'default' => ''],
            ['key' => 'date',   'type' => 'date', 'label' => 'Datum', 'default' => ''],
            ['key' => 'links',  'type' => 'list', 'label' => 'Veröffentlicht bei', 'item' => 'Link', 'max' => 10, 'fields' => [
                ['key' => 'label', 'type' => 'text', 'label' => 'Medium (z. B. HNA.DE)', 'default' => ''],
                ['key' => 'url',   'type' => 'url',  'label' => 'Link zum Artikel', 'default' => ''],
            ]],
            ['key' => 'images', 'type' => 'list', 'label' => 'Bilder', 'item' => 'Bild', 'max' => 30, 'fields' => [
                ['key' => 'image', 'type' => 'image', 'label' => 'Bild', 'default' => ''],
            ]],
        ],
    ],
    'equipment' => [
        'label' => 'Equipment', 'item' => 'Gerät', 'icon' => 'camera', 'order' => 'position', 'groupKey' => 'category',
        'titleKey' => 'name', 'subKey' => 'maker', 'view' => 'equipment',
        'desc' => 'Reihenfolge per Pfeil ändern. Leere Kategorien werden nicht angezeigt.',
        'fields' => [
            ['key' => 'category', 'type' => 'select', 'label' => 'Kategorie', 'default' => 'Kamera', 'options' => array_combine(array_keys(EQUIPMENT_CATEGORIES), array_keys(EQUIPMENT_CATEGORIES))],
            ['key' => 'maker',    'type' => 'text',   'label' => 'Hersteller', 'default' => ''],
            ['key' => 'name',     'type' => 'text',   'label' => 'Modell', 'default' => 'Neues Gerät'],
            ['key' => 'url',      'type' => 'url',    'label' => 'Quelle (Herstellerseite)', 'default' => ''],
        ],
    ],
    'activities' => [
        'label' => 'Aktivitäten', 'item' => 'Aktivität', 'icon' => 'layers', 'order' => 'position', 'group' => 'Startseite',
        'titleKey' => 'title', 'subKey' => 'meta', 'view' => '',
        'desc' => 'Karten im Bereich „Entdecke unsere Erfahrungen“ auf der Startseite.',
        'fields' => [
            ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Neue Aktivität'],
            ['key' => 'meta',  'type' => 'text',     'label' => 'Kleine Zeile (z. B. Motorsport · 01.08.2026)', 'default' => ''],
            ['key' => 'image', 'type' => 'image',    'label' => 'Bild', 'default' => ''],
            ['key' => 'logo',  'type' => 'checkbox', 'label' => 'Bild ist ein Logo (ganz zeigen)', 'default' => false],
            ['key' => 'url',   'type' => 'url',      'label' => 'Ziel', 'default' => 'blog'],
        ],
    ],
    'brands' => [
        'label' => 'Marken', 'item' => 'Marke', 'icon' => 'star', 'order' => 'position', 'group' => 'Startseite',
        'titleKey' => 'name', 'subKey' => 'text', 'view' => '',
        'desc' => 'Kacheln „Das Netzwerk“ auf der Startseite.',
        'fields' => [
            ['key' => 'name', 'type' => 'text',     'label' => 'Name', 'default' => 'Neue Marke'],
            ['key' => 'text', 'type' => 'text',     'label' => 'Kurzbeschreibung', 'default' => ''],
            ['key' => 'logo', 'type' => 'image',    'label' => 'Logo (leer = Schriftzug)', 'default' => ''],
            ['key' => 'dark', 'type' => 'checkbox', 'label' => 'Logo auf schwarzem Grund', 'default' => false],
            ['key' => 'url',  'type' => 'url',      'label' => 'Link', 'default' => ''],
        ],
    ],
], array_map('custom_collection_def', custom_collections())));   // + eigene Inhaltsarten
/** Wirksame Inhaltsarten: ohne die entfernten festen */
define('COLLECTIONS', array_diff_key(COLLECTIONS_ALL, array_flip(removed_collections())));

/** Eintrag einer eigenen Inhaltsart über die Adresse finden */
function custom_entry_by_slug(string $c, string $slug): ?array
{
    $st = db()->prepare('SELECT id, visible, data FROM sp_entries WHERE collection = ? AND slug = ? AND deleted_at IS NULL');
    $st->execute([$c, $slug]);
    $row = $st->fetch();
    return $row ? ['id' => (int) $row['id'], 'visible' => (bool) $row['visible'], 'data' => decj($row['data']) ?: []] : null;
}

/** Ist die Adresse in dieser Inhaltsart schon vergeben? */
function custom_slug_taken(string $c, string $slug, ?int $exceptId): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM sp_entries WHERE collection = ? AND slug = ? AND deleted_at IS NULL AND id <> ?');
    $st->execute([$c, $slug, (int) $exceptId]);
    return (int) $st->fetchColumn() > 0;
}

/* ---------------------------------------------------------------------
   Lesen / Schreiben
   --------------------------------------------------------------------- */

/** Alle Einträge einer Sammlung: [['id'=>…, 'visible'=>bool, 'data'=>[…]], …] */
/** Beschreibung einer Sammlung – auch für eine eigene Inhaltsart, die erst in dieser Anfrage angelegt wurde */
function col_def(string $c): ?array
{
    if (isset(COLLECTIONS[$c])) {
        return COLLECTIONS[$c];
    }
    $custom = custom_collections();
    return isset($custom[$c]) ? custom_collection_def($custom[$c]) : null;
}

function entries(string $c, bool $onlyVisible = true): array
{
    $def = col_def($c);
    if (!$def) {
        return [];
    }
    $order = $def['order'] === 'date' ? 'sort_date DESC, position ASC, id DESC' : 'position ASC, id ASC';
    $st = db()->prepare('SELECT id, visible, data FROM sp_entries WHERE collection = ? AND deleted_at IS NULL'
        . ($onlyVisible ? ' AND visible = 1' : '') . ' ORDER BY ' . $order);
    $st->execute([$c]);
    $out = [];
    foreach ($st as $row) {
        $data = decj($row['data']);
        if (is_array($data)) {
            $out[] = ['id' => (int) $row['id'], 'visible' => (bool) $row['visible'], 'data' => $data];
        }
    }
    return $out;
}

function entry(string $c, int $id): ?array
{
    $st = db()->prepare('SELECT id, visible, data FROM sp_entries WHERE collection = ? AND id = ? AND deleted_at IS NULL');
    $st->execute([$c, $id]);
    $row = $st->fetch();
    return $row ? ['id' => (int) $row['id'], 'visible' => (bool) $row['visible'], 'data' => decj($row['data']) ?: []] : null;
}

/** Felder einer Sammlung prüfen (gleiche Regeln wie Pagebuilder-Bausteine) */
function entry_clean(string $c, array $in): array
{
    $data = [];
    foreach (COLLECTIONS[$c]['fields'] as $f) {
        $data[$f['key']] = pb_clean_field($f, $in[$f['key']] ?? ($f['type'] === 'list' ? [] : $f['default']));
    }
    return $data;
}

/** Speichern; gibt die ID zurück. Neue Einträge bei Positions-Sammlungen ans Ende. */
function entry_save(string $c, ?int $id, array $data, bool $visible): int
{
    $def  = COLLECTIONS[$c];
    $slug = isset($def['slugKey']) ? ($data[$def['slugKey']] ?: null) : null;
    $date = isset($def['dateKey']) && $data[$def['dateKey']] !== '' ? $data[$def['dateKey']] : null;
    $json = encj($data);   // Inhalt verschlüsselt; Adresse, Datum und Reihenfolge bleiben lesbar (Aufruf, Sortierung)
    if ($id) {
        $st = db()->prepare('UPDATE sp_entries SET slug = ?, sort_date = ?, visible = ?, data = ?, updated_at = NOW() WHERE id = ? AND collection = ? AND deleted_at IS NULL');
        $st->execute([$slug, $date, (int) $visible, $json, $id, $c]);
        return $id;
    }
    $pos = (int) db()->query('SELECT COALESCE(MAX(position), -1) + 1 FROM sp_entries WHERE collection = ' . db()->quote($c))->fetchColumn();
    db()->prepare('INSERT INTO sp_entries (collection, slug, sort_date, position, visible, data, created_at, updated_at) VALUES (?,?,?,?,?,?,NOW(),NOW())')
        ->execute([$c, $slug, $date, $pos, (int) $visible, $json]);
    return (int) db()->lastInsertId();
}

/** Löschen: bleibt mit deleted_at erhalten, Adresse wird frei */
function entry_delete(string $c, int $id): bool
{
    $st = db()->prepare("UPDATE sp_entries SET deleted_at = NOW(), slug = IF(slug IS NULL, NULL, CONCAT(LEFT(slug, 60), '~', UNIX_TIMESTAMP())) WHERE id = ? AND collection = ? AND deleted_at IS NULL");
    $st->execute([$id, $c]);
    return $st->rowCount() === 1;
}

/** Reihenfolge setzen (IDs in neuer Reihenfolge) */
function entry_reorder(string $c, array $ids): void
{
    $st = db()->prepare('UPDATE sp_entries SET position = ? WHERE id = ? AND collection = ?');
    foreach (array_values($ids) as $pos => $id) {
        $st->execute([$pos, (int) $id, $c]);
    }
}

/** Ist eine Blog-Adresse frei? ($exceptId = eigener Eintrag) */
function post_slug_taken(string $slug, ?int $exceptId): bool
{
    $st = db()->prepare("SELECT COUNT(*) FROM sp_entries WHERE collection = 'posts' AND slug = ? AND deleted_at IS NULL AND id <> ?");
    $st->execute([$slug, (int) $exceptId]);
    return (int) $st->fetchColumn() > 0;
}

/* ---------------------------------------------------------------------
   Website-Format (wie früher inc/data.php)
   --------------------------------------------------------------------- */
/** Adresse eines Blogbeitrags auf der Website: /blog/<adresse> (alte Adressen /<adresse> leiten dorthin um) */
function post_url(string $slug): string
{
    return url('blog/' . $slug);
}

/** „Motorsport, automotive ,Events“ → ['Motorsport', 'Automotive', 'Events'] (ohne Doppelte, höchstens $max) */
function post_tags(string $s, int $max = 8): array
{
    $out = [];
    foreach (explode(',', $s) as $t) {
        $t = trim(preg_replace('/\s+/', ' ', strip_tags($t)));
        if ($t !== '' && mb_strlen($t) <= 40) {
            $t = mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
            $out[mb_strtolower($t)] ??= $t;
        }
    }
    return array_slice(array_values($out), 0, $max);
}

/** Alle Kategorien bzw. Schlagwörter der Blogbeiträge mit Anzahl (für Vorschläge in der Verwaltung) – auch Entwürfe/geplante */
function post_taxonomy(): array
{
    $out = ['tags' => [], 'keywords' => []];
    foreach (function_exists('entries') ? entries('posts') : [] as $e) {
        foreach (['tags', 'keywords'] as $k) {
            foreach (post_tags((string) ($e['data'][$k] ?? ''), 20) as $t) {
                $out[$k][$t] = ($out[$k][$t] ?? 0) + 1;
            }
        }
    }
    foreach ($out as &$l) {
        arsort($l);
    }
    return $out;
}

/** Schlagwort für Adressen: „24h Nürburgring“ → „24h-nürburgring“ */
function post_tag_key(string $t): string
{
    return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($t)), '-');
}

/** Blogbeitrag (Datenbank-Felder) → Website-Format */
function post_format(array $d): array
{
    $images = array_values(array_filter(array_column($d['images'] ?? [], 'image')));
    $logos  = array_column(array_filter($d['images'] ?? [], fn($i) => !empty($i['logo'])), 'image');
    $cover  = ($d['cover'] ?? '') ?: ($images[0] ?? '');
    if (!empty($d['coverLogo'])) {
        $logos[] = $cover;
    }
    return [
        'title' => (string) ($d['title'] ?? ''), 'subtitle' => (string) ($d['subtitle'] ?? ''), 'author' => (string) ($d['author'] ?? ''),
        'published' => ($d['published'] ?? '') ?: date('Y-m-d'), 'shot' => ($d['shot'] ?? '') ?: (($d['published'] ?? '') ?: date('Y-m-d')),
        'excerpt' => (string) ($d['excerpt'] ?? ''), 'cover' => $cover, 'gear' => array_values(array_filter(array_column($d['gear'] ?? [], 'text'))),
        'images' => $images, 'logos' => $logos, 'credit' => (string) ($d['credit'] ?? ''),
        'tags' => post_tags((string) ($d['tags'] ?? '')),
        'keywords' => post_tags((string) ($d['keywords'] ?? ''), 15),
    ];
}

/** Beitrag über die Adresse – veröffentlichte aus $POSTS; mit $any auch Entwürfe/geplante (für Angemeldete und die Vorschau) */
function post_get(string $slug, bool $any = false): ?array
{
    if (isset($GLOBALS['POSTS'][$slug])) {
        return $GLOBALS['POSTS'][$slug];
    }
    if (!$any || !function_exists('db_ok') || !db_ok() || $slug === '') {
        return null;
    }
    $st = db()->prepare("SELECT data FROM sp_entries WHERE collection = 'posts' AND slug = ? AND deleted_at IS NULL");
    $st->execute([$slug]);
    $d = decj((string) $st->fetchColumn());
    return is_array($d) ? post_format($d) : null;
}

function content_from_db(): void
{
    $posts = [];
    foreach (entries('posts') as $e) {
        $d = $e['data'];
        if (($d['slug'] ?? '') === '') {
            continue;
        }
        if (($d['published'] ?? '') !== '' && $d['published'] > date('Y-m-d')) {
            continue;   // geplant: erscheint erst ab dem Veröffentlichungsdatum (auch nicht in Übersicht/Sitemap)
        }
        $posts[$d['slug']] = post_format($d);
    }
    $GLOBALS['POSTS'] = $posts;

    $GLOBALS['PRESS'] = array_map(fn($e) => [
        'id' => $e['data']['code'], 'title' => $e['data']['title'], 'place' => $e['data']['place'], 'date' => $e['data']['date'],
        'links' => array_map(fn($l) => [$l['label'], $l['url']], array_filter($e['data']['links'] ?? [], fn($l) => $l['url'] !== '')),
        'images' => array_values(array_filter(array_column($e['data']['images'] ?? [], 'image'))),
    ], array_values(array_filter(entries('press'), fn($e) => !empty($e['data']['images']))));

    $eq = [];
    foreach (EQUIPMENT_CATEGORIES as $cat => $ico) {
        $eq[$cat] = ['icon' => $ico, 'items' => []];
    }
    foreach (entries('equipment') as $e) {
        $d = $e['data'];
        $eq[$d['category']]['items'][] = [$d['maker'], $d['name'], $d['url']];
    }
    $GLOBALS['EQUIPMENT'] = array_filter($eq, fn($g) => $g['items']);

    $GLOBALS['ACTIVITIES'] = array_map(fn($e) => [
        'title' => $e['data']['title'], 'meta' => $e['data']['meta'], 'image' => $e['data']['image'],
        'href' => $e['data']['url'], 'logo' => !empty($e['data']['logo']),
    ], entries('activities'));


    $GLOBALS['BRANDS'] = array_map(fn($e) => [
        'name' => $e['data']['name'], 'text' => $e['data']['text'], 'logo' => $e['data']['logo'] ?: null,
        'href' => $e['data']['url'] === '' ? url('') : pb_href($e['data']['url']), 'dark' => !empty($e['data']['dark']),
    ], entries('brands'));
}

if (db_ok()) {
    try {
        content_from_db();
    } catch (Throwable $e) {
        error_log('SimplePage Inhalte: ' . $e->getMessage());   // Rückfall: inc/data.php
    }
}
