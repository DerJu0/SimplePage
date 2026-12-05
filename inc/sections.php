<?php
/* =====================================================================
   SimplePage – Baustein „Website-Inhalte“
   Zeigt Einträge aus der Verwaltung (Blog, Pressefotos, Equipment,
   Aktivitäten, Marken) – so wie früher die festen Seiten.
   ===================================================================== */
declare(strict_types=1);

const SECTION_SOURCES = [
    'activities' => 'Aktivitäten (Bildkarten)',
    'brands'     => 'Marken / Netzwerk',
    'blog'       => 'Blog-Übersicht',
    'press'      => 'Pressefotos-Archiv (mit Suche)',
    'equipment'  => 'Equipment-Liste',
];

/** Kopf eines Bereichs: Überzeile, Titel (mit @-Handle als Link), optionaler Button rechts */
function section_head(array $d, string $btnClass = 'btn-ghost'): string
{
    $title = e($d['title'] ?? '');
    $handle = (string) cfg('instaHandle');
    if ($handle !== '' && str_contains($title, e($handle))) {   // „@name“ im Titel verlinken
        $title = str_replace(e($handle), '<a class="link" href="' . e(cfg('instagram')) . '" target="_blank" rel="noopener">' . e($handle) . '</a>', $title);
    }
    $btn = '';
    if (($d['btn_label'] ?? '') !== '' && ($d['btn_url'] ?? '') !== '') {
        $ext = pb_is_external($d['btn_url']);
        $ig = str_contains($d['btn_url'], 'instagram.com');
        $btn = '<a class="btn ' . ($ig ? 'btn-primary' : $btnClass) . '" href="' . e(pb_href($d['btn_url'])) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>'
            . ($ig ? icon_instagram() : '') . '<span>' . e($d['btn_label']) . '</span>' . ($ig ? '' : icon($ext ? 'link' : 'arrow')) . '</a>';
    }
    if (($d['kicker'] ?? '') === '' && $title === '' && $btn === '') {
        return '';
    }
    return '<div class="panel-head"><div>'
        . (($d['kicker'] ?? '') !== '' ? '<span class="kicker">' . e($d['kicker']) . '</span>' : '')
        . ($title !== '' ? '<h2 class="h2">' . $title . '</h2>' : '')
        . '</div>' . $btn . '</div>';
}

function section_render(array $d, string $attr): string
{
    $limit = (int) ($d['limit'] ?? 0);
    $take = fn(array $a) => $limit > 0 ? array_slice($a, 0, $limit, true) : $a;
    $intro = trim((string) ($d['text'] ?? '')) !== '' ? '<div class="prose muted pb-section-intro">' . pb_md($d['text']) . '</div>' : '';
    ob_start();

    switch ($d['source'] ?? '') {
        case 'activities': ?>
<section class="panel"<?= $attr ?>>
    <?= section_head($d) ?><?= $intro ?>
    <div class="grid grid-3">
        <?php foreach ($take($GLOBALS['ACTIVITIES'] ?? []) as $a): ?>
            <a class="card" href="<?= e(pb_href($a['href'])) ?>"<?= pb_is_external($a['href']) ? ' target="_blank" rel="noopener"' : '' ?>>
                <div class="card-media<?= !empty($a['logo']) ? ' is-logo' : '' ?>"><img src="<?= e(img($a['image'])) ?>" alt="<?= e($a['title']) ?>" loading="lazy"></div>
                <div class="card-body">
                    <span class="kicker"><?= e($a['meta']) ?></span>
                    <h3 class="h3"><?= e($a['title']) ?></h3>
                    <span class="card-go">Ansehen <?= icon('arrow') ?></span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'brands': ?>
<section class="panel"<?= $attr ?>>
    <?= section_head($d) ?><?= $intro ?>
    <div class="grid grid-4">
        <?php foreach ($take($GLOBALS['BRANDS'] ?? []) as $b):
            $ext = str_starts_with($b['href'], 'http'); ?>
            <a class="brand-tile" href="<?= e($b['href']) ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?>>
                <span class="brand-tile-logo<?= $b['dark'] ? ' is-dark' : '' ?>">
                    <?php if ($b['logo']): ?><img src="<?= e(img($b['logo'])) ?>" alt="<?= e($b['name']) ?> Logo" loading="lazy">
                    <?php else: ?><span class="wordmark"><?= e($b['name']) ?></span><?php endif; ?>
                </span>
                <strong><?= e($b['name']) ?><?= icon($ext ? 'link' : 'arrow') ?></strong>
                <small><?= e($b['text']) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'blog':
            $posts = $GLOBALS['POSTS'] ?? [];
            uasort($posts, fn($a, $b) => strcmp($b['published'], $a['published']));
            $posts = $take($posts);
            // Filter (Kategorien), Suche und „Mehr laden“ – nur bei der vollen Übersicht (Anzahl „Alle“) und genug Beiträgen
            $tags = [];
            foreach ($posts as $p) {
                foreach ($p['tags'] ?? [] as $t) {
                    $tags[$t] = ($tags[$t] ?? 0) + 1;
                }
            }
            arsort($tags);
            $tools = $limit === 0 && count($posts) > 3; ?>
<section class="pb-stack"<?= $attr ?><?= $tools ? ' data-blogfilter data-page="9"' : '' ?>>
    <?php if (section_head($d) . $intro !== ''): ?><div class="panel"><?= section_head($d) ?><?= $intro ?></div><?php endif; ?>
    <?php if ($tools): ?>
    <div class="panel blog-tools">
        <label class="blog-search"><?= icon('search') ?><input class="input" type="search" placeholder="Beiträge durchsuchen …" aria-label="Beiträge durchsuchen" data-bf-q></label>
        <?php if ($tags): ?>
        <div class="chips blog-tags" role="group" aria-label="Kategorien">
            <button type="button" class="chip is-active" data-bf-tag="">Alle</button>
            <?php foreach ($tags as $t => $n): ?><button type="button" class="chip" data-bf-tag="<?= e(mb_strtolower($t)) ?>"><?= e($t) ?> <small><?= $n ?></small></button><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <p class="blog-kw" data-bf-kwbar hidden><span>Schlagwort: <b data-bf-kwname></b></span> <button type="button" class="chip" data-bf-kwclear>✕ Filter aufheben</button></p>
    </div>
    <?php endif; ?>
    <div class="grid grid-3">
        <?php foreach ($posts as $slug => $p): ?>
            <a class="card" href="<?= e(post_url($slug)) ?>"<?= $tools ? ' data-bf-tags="' . e(mb_strtolower(implode('|', $p['tags'] ?? []))) . '" data-bf-kw="' . e(implode('|', array_map('post_tag_key', $p['keywords'] ?? []))) . '" data-bf-text="' . e(mb_strtolower($p['title'] . ' ' . $p['subtitle'] . ' ' . $p['excerpt'] . ' ' . implode(' ', $p['tags'] ?? []) . ' ' . implode(' ', $p['keywords'] ?? []))) . '"' : '' ?>>
                <div class="card-media<?= in_array($p['cover'], $p['logos'] ?? [], true) ? ' is-logo' : '' ?>">
                    <img src="<?= e(img($p['cover'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                    <span class="tag"><?= e(de_date($p['shot'])) ?></span>
                </div>
                <div class="card-body">
                    <div class="meta"><span><?= icon('user') ?>von <?= e($p['author']) ?></span><span><?= icon('calendar') ?><?= e(de_date_long($p['published'])) ?></span></div>
                    <h2 class="h3"><?= e($p['title']) ?></h2>
                    <p class="muted"><?= e($p['excerpt']) ?></p>
                    <?php if (!empty($p['tags'])): ?><div class="card-tags"><?php foreach ($p['tags'] as $t): ?><span><?= e($t) ?></span><?php endforeach; ?></div><?php endif; ?>
                    <span class="card-go">Beitrag lesen <?= icon('arrow') ?></span>
                </div>
            </a>
        <?php endforeach; ?>
        <?php if (!$posts): ?><div class="panel pb-empty"><?= icon('blog') ?><span>Noch keine Beiträge</span></div><?php endif; ?>
    </div>
    <?php if ($tools): ?>
    <p class="panel pb-empty blog-none" hidden><?= icon('search') ?><span>Kein Beitrag passt zu deiner Suche.</span></p>
    <div class="blog-more" hidden><button type="button" class="btn btn-silver" data-bf-more><span>Mehr laden</span><?= icon('down') ?></button></div>
    <?php endif; ?>
</section>
<?php       break;

        case 'press':
            $press = $take($GLOBALS['PRESS'] ?? []); ?>
<section class="pb-stack"<?= $attr ?>>
    <div class="panel">
        <?= section_head($d) ?>
        <div class="toolbar">
            <label class="search">
                <?= icon('search') ?>
                <span class="hp">Einsätze durchsuchen</span>
                <input class="input" type="search" placeholder="Ort, Einsatz oder Medium suchen …" data-filter>
            </label>
            <span class="chip chip-dot" data-filter-count><?= count($press) ?> <?= count($press) === 1 ? 'Einsatz' : 'Einsätze' ?></span>
        </div>
        <?php if ($intro !== ''): ?><div class="license" style="margin-top:14px"><?= icon('shield') ?><?= $intro ?></div><?php endif; ?>
    </div>
    <div class="press-list">
        <?php foreach ($press as $n => $p):
            $hay = implode(' ', [$p['title'], $p['place'], de_date($p['date']), implode(' ', array_column($p['links'], 0))]); ?>
            <article class="panel press-item" data-filter-item="<?= e($hay) ?>">
                <div class="press-side">
                    <?php if ($p['id'] !== ''): ?><span class="tag"><?= e($p['id']) ?></span><?php endif; ?>
                    <h2 class="h2"><?= e($p['title']) ?></h2>
                    <div class="meta">
                        <span><?= icon('pin') ?><?= e($p['place']) ?></span>
                        <span><?= icon('calendar') ?><?= e(de_date($p['date'])) ?></span>
                    </div>
                    <?php if ($p['links']): ?>
                        <div class="chips">
                            <?php foreach ($p['links'] as [$label, $href]): ?>
                                <a class="chip" href="<?= e($href) ?>" target="_blank" rel="noopener"><?= e($label) ?><?= icon('link') ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="gallery">
                    <?php foreach ($p['images'] as $i => $im): ?>
                        <button type="button" class="gallery-item" data-gallery="press-<?= $n ?>" data-credit="<?= e(CREDIT_5V) ?>">
                            <img src="<?= e(img($im)) ?>" alt="<?= e($p['title'] . ', ' . $p['place'] . ($i ? ' – Bild ' . ($i + 1) : '')) ?>" loading="<?= $n < 2 ? 'eager' : 'lazy' ?>">
                        </button>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
        <div class="panel press-empty" data-filter-empty hidden><p class="muted">Keine Einsätze gefunden. Versuche einen anderen Suchbegriff.</p></div>
    </div>
</section>
<?php       break;

        case 'equipment': ?>
<section class="pb-stack"<?= $attr ?>>
    <?php if (section_head($d) . $intro !== ''): ?><div class="panel"><?= section_head($d) ?><?= $intro ?></div><?php endif; ?>
    <div class="masonry">
        <?php foreach ($GLOBALS['EQUIPMENT'] ?? [] as $group => $g):
            $gid = 'g-' . preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($group)); ?>
            <section class="panel gear-group" aria-labelledby="<?= e($gid) ?>">
                <div class="gear-group-head">
                    <?= icon($g['icon'], 'gear-icon') ?>
                    <h2 class="h3" id="<?= e($gid) ?>"><?= e($group) ?></h2>
                    <span class="chip gear-count"><?= count($g['items']) ?></span>
                </div>
                <div class="gear-list">
                    <?php foreach ($g['items'] as [$maker, $name, $src]): ?>
                        <a class="gear-item" href="<?= e($src ?: '#') ?>"<?= $src ? ' target="_blank" rel="noopener nofollow"' : '' ?>>
                            <span class="gear-text"><span class="gear-maker"><?= e($maker) ?></span><span class="gear-name"><?= e($name) ?></span></span>
                            <?php if ($src): ?><span class="gear-src">Quelle <?= icon('link') ?></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;
    }
    return (string) ob_get_clean();
}
