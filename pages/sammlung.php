<?php
/** Eigene Inhaltsart (in der Verwaltung angelegt): Übersicht /<base> oder Eintrag /<base>/<adresse>
 *  $CC = Inhaltsart (key, label, item, base, desc), $CC_SLUG = Adresse des Eintrags ('' = Übersicht) – kommen aus dem Router */
$authed = pb_viewer('editor');   // versteckte Einträge nur für gültige Sitzungen mit Bearbeitungsrecht
$all = array_values(array_filter(entries($CC['key'], !$authed), fn($e) => ($e['data']['slug'] ?? '') !== ''));   // Entwürfe nur für Angemeldete
$card = function (array $d): array {
    $imgs = array_values(array_filter(array_column($d['images'] ?? [], 'image')));
    return ['cover' => ($d['cover'] ?? '') ?: ($imgs[0] ?? ''), 'imgs' => $imgs];
};

if ($CC_SLUG === '') {
    /* ---------- Übersicht ---------- */
    page_start([
        'title'       => $CC['label'],
        'description' => ($CC['desc'] ?? '') !== '' ? $CC['desc'] : $CC['label'] . ' – ' . site_name(),
        'section'     => $CC['base'],
        'tag'         => $CC['label'],
        'heading'     => [$CC['label'], e($CC['desc'] ?? '')],
    ]);
    ?>
<section class="pb-stack">
    <div class="grid grid-3">
        <?php foreach ($all as $e):
            $d = $e['data'];
            $c = $card($d); ?>
            <a class="card" href="<?= url($CC['base'] . '/' . $d['slug']) ?>">
                <div class="card-media">
                    <?php if ($c['cover'] !== ''): ?><img src="<?= e(img($c['cover'])) ?>" alt="<?= e($d['title']) ?>" loading="lazy"><?php else: ?><span class="card-noimg"><?= icon($CC['icon'] ?? 'blog') ?></span><?php endif; ?>
                    <?php if (($d['date'] ?? '') !== ''): ?><span class="tag"><?= e(de_date($d['date'])) ?></span><?php endif; ?>
                </div>
                <div class="card-body">
                    <h2 class="h3"><?= e($d['title']) ?><?= !$e['visible'] ? ' (Entwurf)' : '' ?></h2>
                    <?php if (($d['excerpt'] ?? '') !== ''): ?><p class="muted"><?= e($d['excerpt']) ?></p><?php endif; ?>
                    <span class="card-go"><?= e($CC['item'] ?: 'Eintrag') ?> ansehen <?= icon('arrow') ?></span>
                </div>
            </a>
        <?php endforeach; ?>
        <?php if (!$all): ?><div class="panel pb-empty"><?= icon('blog') ?><span>Noch keine Einträge</span></div><?php endif; ?>
    </div>
</section>
    <?php
    page_end();
    return;
}

/* ---------- Einzelner Eintrag ---------- */
$e = custom_entry_by_slug($CC['key'], $CC_SLUG);
if (!$e || (!$e['visible'] && !$authed)) {
    require_once __DIR__ . '/../error/_render.php';
    sp_error_page(404);
}
$d = $e['data'];
$c = $card($d);
$url = site_url() . '/' . $CC['base'] . '/' . $d['slug'];
$shareText = $d['title'] . ' – ' . $url;
$others = array_values(array_filter($all, fn($o) => $o['id'] !== $e['id']));
page_start([
    'title'       => $d['title'],
    'description' => $d['excerpt'] ?: $CC['label'],
    'section'     => $CC['base'],
    'tag'         => $CC['label'],
    'ogType'      => 'article',
    'image'       => $c['cover'] !== '' ? img($c['cover']) : null,
    'back'        => [url($CC['base']), 'Alle ' . $CC['label']],
    'heading'     => [$d['title'], e($d['subtitle'] ?? '')],
]);
?>
<article class="panel post-hero">
    <div class="post-body">
        <?php if (($d['date'] ?? '') !== ''): ?>
            <div class="meta"><span><?= icon('calendar') ?><?= e(de_date_long($d['date'])) ?></span></div>
        <?php endif; ?>
        <?php if (trim($d['text'] ?? '') !== ''): ?><div class="prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
        <?php $gallery = $c['imgs'] ?: ($c['cover'] !== '' ? [$c['cover']] : []);
        if ($gallery): ?>
        <div class="gallery">
            <?php foreach ($gallery as $i => $im): ?>
                <button type="button" class="gallery-item" data-gallery="entry" data-credit="<?= e($d['credit'] ?? '') ?>">
                    <img src="<?= e(img($im)) ?>" alt="<?= e(($d['images'][$i]['alt'] ?? '') ?: $d['title'] . ' – Bild ' . ($i + 1)) ?>" loading="<?= $i < 2 ? 'eager' : 'lazy' ?>">
                </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="share">
            <span class="kicker"><?= icon('share', 'ico') ?> Teilen</span>
            <a class="chip" href="https://api.whatsapp.com/send?text=<?= rawurlencode($shareText) ?>" target="_blank" rel="noopener">WhatsApp</a>
            <a class="chip" href="mailto:?subject=<?= rawurlencode($d['title']) ?>&amp;body=<?= rawurlencode($shareText) ?>">E-Mail</a>
            <button type="button" class="chip" data-copy="<?= e($url) ?>"><?= icon('copy') ?><span>Link kopieren</span></button>
        </div>
    </div>
</article>
<?php if ($others): ?>
<section class="panel">
    <span class="kicker">Weitere <?= e($CC['label']) ?></span>
    <div class="grid grid-3" style="margin-top:12px">
        <?php foreach (array_slice($others, 0, 3) as $o):
            $oc = $card($o['data']); ?>
            <a class="card" href="<?= url($CC['base'] . '/' . $o['data']['slug']) ?>">
                <div class="card-media"><?php if ($oc['cover'] !== ''): ?><img src="<?= e(img($oc['cover'])) ?>" alt="" loading="lazy"><?php endif; ?></div>
                <div class="card-body"><h3 class="h3"><?= e($o['data']['title']) ?></h3><span class="card-go">Ansehen <?= icon('arrow') ?></span></div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php page_end();
