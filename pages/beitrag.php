<?php
/** Einzelner Blogbeitrag (Standard-Aufbau, ohne eigene Seite aus Bausteinen) – $POST_SLUG kommt aus dem Router.
 *  Mit „Im Pagebuilder gestalten“ bekommt ein Beitrag stattdessen eine Seite blog/<adresse> (siehe pb_render_page). */
$p = $POSTS[$POST_SLUG];

page_start([
    'title'       => $p['title'],
    'description' => $p['excerpt'],
    'section'     => 'blog',
    'tag'         => 'Blog',
    'ogType'      => 'article',
    'image'       => $p['cover'] !== '' ? img($p['cover']) : null,   // ohne Titelbild: Vorschaubild aus Einstellungen → SEO
    'ogKicker'    => ($p['tags'][0] ?? '') !== '' ? 'Blog · ' . $p['tags'][0] : 'Blog',   // Teilen-Vorschau: Kategorie über dem Titel
    'articleTags' => array_merge($p['tags'] ?? [], $p['keywords'] ?? []),
    'back'        => [url('blog'), 'Alle Beiträge'],
    'heading'     => [$p['title'], e($p['subtitle'])],
]);
echo post_parts_html($POST_SLUG, $p, ['meta' => 1, 'gallery' => 1, 'cars' => 1, 'share' => 1, 'more' => 1]);
page_end();
