<?php
/* =====================================================================
   SimplePage – Seitenrahmen (Kopfleiste, Kopfzeile, Fußzeile)
   Design "AE" nach Vorlage Referenzen/css/ae.css
   ===================================================================== */
declare(strict_types=1);

const ICONS = [
    'home'     => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
    'camera'   => 'M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z M15 13a3 3 0 11-6 0 3 3 0 016 0z',
    'blog'     => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z',
    'mail'     => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    'press'    => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
    'lens'     => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
    'mic'      => 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z',
    'tripod'   => 'M12 3v7m0 0l-6 11m6-11l6 11m-6-11v11',
    'filter'   => 'M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z',
    'box'      => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
    'code'     => 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4',
    'link'     => 'M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14',
    'pin'      => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z',
    'calendar' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    'user'     => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
    'arrow'    => 'M14 5l7 7m0 0l-7 7m7-7H3',
    'back'     => 'M10 19l-7-7m0 0l7-7m-7 7h18',
    'menu'     => 'M4 6h16M4 12h16M4 18h16',
    'close'    => 'M6 18L18 6M6 6l12 12',
    'moon'     => 'M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z',
    'sun'      => 'M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z',
    'share'    => 'M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z',
    'copy'     => 'M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z',
    'check'    => 'M5 13l4 4L19 7',
    'search'   => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
    'shield'   => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z',
    'doc'      => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    'image'    => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z',
    'star'     => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
    'bolt'     => 'M13 10V3L4 14h7v7l9-11h-7z',
    'clock'    => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    'phone'    => 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z',
    'video'    => 'M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z',
    'globe'    => 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9',
    'quote'    => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z',
    'cursor'   => 'M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122',
    'text'     => 'M4 6h16M4 12h16M4 18h7',
    'grid'     => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6z M14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6z M4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2z M14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
    'layers'   => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
    'plus'     => 'M12 4v16m8-8H4',
    'trash'    => 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16',
    'up'       => 'M5 15l7-7 7 7',
    'down'     => 'M19 9l-7 7-7-7',
    'eye'      => 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z',
    'undo'     => 'M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6',
    'redo'     => 'M21 10H11a8 8 0 00-8 8v2m18-10l-6 6m6-6l-6-6',
    'save'     => 'M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4',
    'desktop'  => 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    'tablet'   => 'M12 18h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
    'mobile'   => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
    'settings' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
    'upload'   => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12',
    'download' => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4',
    'car'      => 'M3 13l2.2-5.2A2 2 0 017.04 6.6h9.92a2 2 0 011.84 1.2L21 13m-18 0v4h2m-2-4h18m0 0v4h-2M9 17h6 M7 19a2 2 0 100-4 2 2 0 000 4z M17 19a2 2 0 100-4 2 2 0 000 4z',
    'logout'   => 'M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1',
    'split'    => 'M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2',
    'login'    => 'M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1',
    'pencil'   => 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
    'drag'     =>'M8 6h.01 M8 12h.01 M8 18h.01 M16 6h.01 M16 12h.01 M16 18h.01',
    'duplicate'=> 'M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2',
    'folder'   => 'M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z',
    'tag'      => 'M7 7h.01 M7 3h5l9 9-8 8-9-9V5a2 2 0 012-2z',
    'lock'     => 'M6 11h12v9H6z M8 11V7a4 4 0 018 0v4',
    'sign'     => 'M3 21h18 M5 17l3-1 9-9a2.1 2.1 0 00-3-3l-9 9-1 3z M14 5l3 3',
    'flag'     => 'M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9',
    'heart'    => 'M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z',
    'music'    => 'M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3',
    'briefcase'=> 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    'users'    => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
    'cart'     => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
    'trophy'   => 'M8 21h8 M12 17v4 M7 4h10v5a5 5 0 01-10 0V4z M17 6h3v2a3 3 0 01-3 3 M7 6H4v2a3 3 0 003 3',
    'building' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
    'indent'   => 'M4 6h16 M11 12h9 M11 18h9 M4 10l3 2-3 2',
    'outdent'  => 'M4 6h16 M11 12h9 M11 18h9 M7 10l-3 2 3 2',
];

function icon(string $key, string $cls = 'ico'): string
{
    $paths = explode(' M', ICONS[$key] ?? ICONS['link']);
    $out = '';
    foreach ($paths as $i => $d) {
        $out .= '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . ($i ? 'M' . $d : $d) . '"/>';
    }
    return '<svg class="' . $cls . '" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' . $out . '</svg>';
}

function icon_instagram(string $cls = 'ico'): string
{
    return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>';
}

const NAV = [
    ''          => ['Startseite', 'home'],
    'equipment' => ['Equipment',  'camera'],
    'blog'      => ['Blog',       'blog'],
    'kontakt'   => ['Kontakt',    'mail'],
];

/** Hauptmenü: Seiten mit „Im Hauptmenü anzeigen“ (Reihenfolge aus dem Pagebuilder); ohne Datenbank die alten festen Einträge */
function site_nav(): array
{
    if (function_exists('pb_pages_live') && pb_pages_live()) {
        return nav_resolved();   // im Pagebuilder unter „Navigation“ eingestellt
    }
    $out = [];
    foreach (NAV as $route => [$label, $ico]) {
        $out[] = ['href' => url($route), 'route' => $route, 'label' => $label, 'icon' => $ico, 'blank' => false, 'children' => []];
    }
    return $out;
}

/** Hauptmenü ausgeben. Einträge mit Unterpunkten: Name bleibt ein Link (öffnet die Seite), daneben ein eigener Pfeil-Knopf
 *  für das Untermenü (.tn-item/.tn-sub, Verhalten in site.js „Untermenüs“). Eintrag „Kein Link“ (href null, .is-group):
 *  der ganze Eintrag ist der Knopf fürs Untermenü (button.topnav-link.tn-group mit Pfeil .tn-caret). Ist ein Unterpunkt die aktuelle Seite,
 *  ist auch der Haupteintrag markiert. */
function site_nav_html($section, ?array $nav = null): string
{
    $a = fn(array $n, string $cls, bool $act) => '<a href="' . e($n['href']) . '" class="' . $cls . ($act ? ' is-active' : '') . '"'
        . ($act ? ' aria-current="page"' : '') . ($n['blank'] ? ' target="_blank" rel="noopener"' : '') . '>'
        . icon($n['icon']) . '<span>' . e($n['label']) . '</span></a>';
    $isAct = fn(array $n) => $n['route'] !== null && $section === $n['route'];
    $out = '';
    foreach ($nav ?? site_nav() as $i => $n) {
        $kids = $n['children'] ?? [];
        $kidAct = false;
        foreach ($kids as $k) {
            $kidAct = $kidAct || $isAct($k);
        }
        $act = $isAct($n);
        if (!$kids) {
            $out .= $a($n, 'topnav-link', $act);
            continue;
        }
        $id = 'tn-sub-' . $i;
        if ($n['href'] === null) {
            // „Kein Link“: der ganze Eintrag ist der Knopf, der die Unterpunkte öffnet (Pfeil im Knopf)
            $head = '<button type="button" class="topnav-link tn-group' . ($kidAct ? ' is-active' : '') . '" aria-expanded="false" aria-controls="' . $id . '">'
                  . icon($n['icon']) . '<span>' . e($n['label']) . '</span>' . icon('down', 'ico tn-caret') . '</button>';
        } else {
            $head = $a($n, 'topnav-link', $act || $kidAct);
            if ($kidAct && !$act) {
                $head = str_replace(' aria-current="page"', '', $head);   // aktuell ist der Unterpunkt, nicht der Haupteintrag
            }
            $head .= '<button type="button" class="tn-sub-btn" aria-expanded="false" aria-controls="' . $id . '" aria-label="Unterpunkte von ' . e($n['label']) . ' anzeigen">' . icon('down') . '</button>';
        }
        $out .= '<div class="tn-item' . ($n['href'] === null ? ' is-group' : '') . ($kidAct ? ' has-active' : '') . '">' . $head
              . '<div class="tn-sub" id="' . $id . '">';
        foreach ($kids as $k) {
            $out .= $a($k, 'tn-sub-link', $isAct($k));
        }
        $out .= '</div></div>';
    }
    return $out;
}

/** Fußzeile: Seiten mit „In der Fußzeile verlinken“; ohne Datenbank die alten festen Einträge */
function site_footer_links(): array
{
    if (function_exists('pb_pages_live') && pb_pages_live()) {
        return pb_footer_pages();
    }
    return ['impressum' => 'Impressum', 'datenschutz' => 'Datenschutz'];
}

/**
 * Seitenanfang.
 * $p: title, description, section (aktiver Menüpunkt), tag (Kennung im Kopf-Tab),
 *     heading [Titel, Untertitel] – ohne heading keine Kopfzeile (Startseite hat eigenen Hero),
 *     image (OG-Bild), bodyClass
 */
function page_start(array $p): void
{
    require_once __DIR__ . '/imgguard.php';
    img_pass_issue();   // Bildschutz (auch für Seiten außerhalb von index.php, z. B. Pagebuilder-Vorschau)
    $route   = $GLOBALS['ROUTE'] ?? '';
    // SEO je Seite kommt aus den Seiten-Einstellungen im Pagebuilder, der Rest aus der Verwaltung
    $site    = site_name();
    $pTitle  = $p['title'] ?? '';
    $title   = match (true) {
        $pTitle === ''                     => $site . (trim((string) cfg('tagline')) !== '' ? ' | ' . cfg('tagline') : ''),
        cfg('titleFormat') === 'page_only' => $pTitle,
        cfg('titleFormat') === 'page_dash' => $pTitle . ' – ' . $site,
        default                            => $pTitle . ' | ' . $site,
    };
    $desc    = $p['description'] ?? cfg('description');
    $noindex = !empty($p['noindex']) || cfg('noindex');
    // Hintergrund-Animation: Seite → sonst Einstellung; Maus-Folgen genauso
    $pageBg  = ($p['bg'] ?? 'default') !== 'default';
    $bg      = $pageBg ? $p['bg'] : (string) cfg('bgModel');
    $bgImage = $bg === 'image' ? (string) ($pageBg ? ($p['bgImage'] ?? '') : cfg('bgImage')) : '';
    $bgImgMode = (string) ($pageBg ? ($p['bgImageMode'] ?? 'shape') : cfg('bgImageMode'));   // Silhouette, Punktbild oder normales Bild
    $bgImgMode = in_array($bgImgMode, ['photo', 'plain'], true) ? $bgImgMode : 'shape';
    // Farben des eigenen Bildes: Seite (on/off) → sonst Einstellung; aus = einfarbige Punkte (beim normalen Bild ohne Wirkung)
    $bgImgColor = $pageBg ? ($p['bgImageColor'] ?? 'on') !== 'off' : (bool) cfg('bgImageColor');
    // Detailgrad des eigenen Bildes: Seite (eigene Wahl) → sonst Einstellung
    $bgDetail = (string) ($pageBg && ($p['bgDetail'] ?? 'default') !== 'default' ? $p['bgDetail'] : cfg('bgDetail'));
    $bgDetail = defined('BG_DETAILS') && isset(BG_DETAILS[$bgDetail]) ? $bgDetail : '200';
    if (!function_exists('bg_models') || !isset(bg_models()[$bg]) || ($bg === 'image' && $bgImage === '')) {
        $bg = $bg === 'none' ? 'none' : 'camera';   // unbekannt oder Bild fehlt → Kamera
    }
    // Maus folgen ist ohne eigene Wahl der Seite aus (ANIM_OFF in inc/pages.php)
    $follow  = ($p['bgFollow'] ?? 'default') === 'on';
    $section = $p['section'] ?? null;
    $canon   = site_url() . '/' . ($GLOBALS['SUB_CANON'] ?? $route);   // Seite auf eigener Subdomain: Original-Adresse als Canonical
    // Seite (z. B. Blog-Titelbild) → Einstellungen → SEO → Standardbild (nur, wenn die Datei auch existiert)
    $ogImage = $p['image'] ?? (cfg('ogImage') !== '' ? img(cfg('ogImage')) : site_image(['images/og-image.jpg', 'images/logo_black.png']));
    // Teilen-Vorschau automatisch gestalten (Einstellungen → SEO): Bild + Kategorie + Titel als 1200×630-Karte (inc/ogimage.php)
    if (cfg('ogAuto') && !$noindex && empty($GLOBALS['PB_PREVIEW'])) {
        try {
            require_once __DIR__ . '/ogimage.php';
            // Foto: Bild der Seite (z. B. Titelbild des Beitrags) → Vorschaubild aus Einstellungen → SEO → sonst ohne Foto (nicht das Logo)
            $photo = (string) ($p['ogPhoto'] ?? ($p['image'] ?? (cfg('ogImage') !== '' ? img(cfg('ogImage')) : '')));
            // Karte im Website-Stil: Titel, Kategorie, Bild, Beschreibung und Adresse der Seite (inc/ogimage.php)
            $card = og_card($pTitle !== '' ? $pTitle : (string) cfg('tagline'), (string) ($p['ogKicker'] ?? ($pTitle !== '' ? ($p['tag'] ?? '') : '')), $photo,
                (string) $desc, (string) ($GLOBALS['SUB_CANON'] ?? $route));
            if ($card !== '') {
                $ogImage = $card;
            }
        } catch (Throwable $e) {
            error_log('SimplePage Teilen-Vorschau: ' . $e->getMessage());
        }
    }
    // Discord, WhatsApp, Facebook & Co. brauchen eine vollständige Adresse – img()/url() liefern bei hochgeladenen Bildern
    // nur „/uploads/…“ (bzw. lokal „/Ordner/uploads/…“), damit wurde das Vorschaubild ignoriert.
    $ogDim = null;
    if ($ogImage !== '' && !preg_match('~^https?://~i', $ogImage)) {
        $rel = rawurldecode(ltrim(str_starts_with($ogImage, url('')) ? substr($ogImage, strlen(url(''))) : $ogImage, '/'));
        $rel = (string) preg_replace('~\?.*$~', '', $rel);
        // Bildschutz an: geschützte Fotos bekommen die Vorschau-Dienste nicht – stattdessen eine öffentliche Kopie in uploads/_og/
        if (preg_match('~^uploads/(?!_og/)[^?]+\.(?:jpe?g|png|webp|gif)$~i', $rel) && function_exists('img_guard_cfg')
            && img_guard_cfg()['on'] && !in_array($rel, img_guard_cfg()['pub'], true)) {
            try {
                require_once __DIR__ . '/ogimage.php';
                $rel = og_copy($rel) ?: $rel;
            } catch (Throwable $e) {
                error_log('SimplePage Vorschaubild-Kopie: ' . $e->getMessage());
            }
        }
        $ogDim = is_file(ROOT . '/' . $rel) ? @getimagesize(ROOT . '/' . $rel) : null;   // Größe mitschicken: Vorschau erscheint dann sofort groß
        $ogImage = site_url() . '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
    }
    $preview = !empty($GLOBALS['PB_PREVIEW']);
    // Werte je Seite (Pagebuilder → Seite) vor den Einstellungen: Hell/Dunkel erzwingen, Akzentfarbe, Muster, Einblenden;
    // ohne eigene Wahl („default“) gilt Einstellungen → Design
    $pTheme  = in_array($p['pTheme'] ?? '', ['dark', 'light'], true) ? $p['pTheme'] : '';
    $theme   = $pTheme ?: cfg('theme');
    $pAccent = preg_match('/^#[0-9a-f]{6}$/i', (string) ($p['pAccent'] ?? '')) ? (string) $p['pAccent'] : null;
    $L       = look_opts();
    $GLOBALS['SP_LOOK'] = $L;
    $motion  = in_array($p['fxMotion'] ?? '', ['on', 'off'], true) ? $p['fxMotion'] === 'on' : (bool) cfg('motion');
    // Hintergrund-Muster (+ Maus-Effekt); eigene Muster-Einstellungen der Seite überlagern dabei die aus dem Design
    $ovr = is_array($p['bgPatOpts'] ?? null) && function_exists('pb_pat_opts_clean') ? pb_pat_opts_clean($p['bgPatOpts']) : [];
    $GLOBALS['SP_CFG_OVR'] = $ovr;
    $bgp     = bg_pattern_attrs(in_array($p['bgPattern'] ?? '', BG_PATTERNS, true) ? ['pattern' => $p['bgPattern']] : []);
    $GLOBALS['SP_CFG_OVR'] = null;
    $hcls    = trim(($preview || !$motion ? 'sp-calm' . ($preview ? ' pb-preview' . (!empty($GLOBALS['PB_PREVIEW_ANIM']) ? ' pb-preview-anim' : '') : '') : '')
             . ((in_array($p['fxRead'] ?? '', ['on', 'off'], true) ? $p['fxRead'] === 'on' : cfg('readBoost')) ? ' sp-read' : ''));   // Lesbarkeit: Seite (on/off) → sonst Einstellung
    // Layout je Seite: Menüleiste/Fußzeile ausblenden, Inhaltsbreite, erzwungenes Hell/Dunkel (Umschalter aus) → Klassen am <body>
    $pgCls   = trim((!empty($p['hideNav']) ? ' pg-nonav' : '') . (!empty($p['hideFoot']) ? ' pg-nofoot' : '')
             . (in_array($p['pWidth'] ?? '', ['narrow', 'wide'], true) ? ' pg-w-' . $p['pWidth'] : '') . ($pTheme ? ' pg-theme-fixed' : ''));
    $pageCss = trim(str_replace('<', '', (string) ($p['pageCss'] ?? '')));   // ohne „<“ kann der <style>-Block nicht verlassen werden
    ?>
<!DOCTYPE html>
<html lang="de"<?= $bgp ?><?= $hcls !== '' ? ' class="' . $hcls . '"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta name="robots" content="<?= $noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large' ?>">
    <link rel="canonical" href="<?= e($canon) ?>">
    <meta property="og:site_name" content="<?= e($site) ?>">
    <meta property="og:locale" content="de_DE">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
    <meta property="og:type" content="<?= e($p['ogType'] ?? 'website') ?>">
    <meta property="og:url" content="<?= e($canon) ?>">
    <?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= e($ogImage) ?>">
    <?php endif; ?><?php if ($ogDim): ?><meta property="og:image:width" content="<?= (int) $ogDim[0] ?>">
    <meta property="og:image:height" content="<?= (int) $ogDim[1] ?>">
    <meta property="og:image:type" content="<?= e($ogDim['mime']) ?>">
    <?php endif; ?><meta property="og:image:alt" content="<?= e($site) ?>">
    <?php foreach (array_slice($p['articleTags'] ?? [], 0, 12) as $at): /* Kategorien + Schlagwörter des Beitrags */ ?><meta property="article:tag" content="<?= e($at) ?>">
    <?php endforeach; ?><meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <meta name="twitter:description" content="<?= e($desc) ?>">
    <?php if ($ogImage !== ''): ?><meta name="twitter:image" content="<?= e($ogImage) ?>"><?php endif; ?>
    <?php if (cfg('googleVerify') !== '' && google_verify_file() === ''): /* per HTML-Datei bestätigt → kein Meta-Tag */ ?><meta name="google-site-verification" content="<?= e(cfg('googleVerify')) ?>"><?php endif; ?>
    <?php if (cfg('bingVerify') !== ''): ?><meta name="msvalidate.01" content="<?= e(cfg('bingVerify')) ?>"><?php endif; ?>
    <meta name="theme-color" content="#f3f5f9" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f1115" media="(prefers-color-scheme: dark)">
    <?= favicon_tag() ?>
    <link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>">
    <style><?= accent_css($pAccent) /* Akzentfarbe: Seite → sonst Einstellung */ ?><?= custom_fonts_css() /* eigene Schriften aus fonts/ */ ?></style>
    <?= look_head() /* lokale Schriften */ ?>
    <?php if ($pageCss !== ''): ?><style id="page-css"><?= $pageCss /* eigenes CSS dieser Seite (nur Admins) */ ?></style>
    <?php endif; ?><script>
    /* Hell/Dunkel vor dem ersten Zeichnen setzen (kein Aufblitzen); Standard aus dem Admin-Panel – erzwingt die Seite eines, gilt nur das */
    (function(){var d=document.documentElement,t=null,def=<?= json_encode($theme) ?>;d.classList.add('js');<?php if (!$pTheme): ?>try{t=localStorage.getItem('theme')}catch(e){}<?php endif; ?>
    if(t==='dark'||(!t&&(def==='dark'||(def==='system'&&matchMedia('(prefers-color-scheme: dark)').matches))))d.classList.add('dark');
    try{var k='sp-seen:'+location.pathname;if(sessionStorage.getItem(k))d.classList.add('sp-calm');sessionStorage.setItem(k,'1')}catch(e){}
    })();
    </script>
    <script defer src="<?= asset('assets/js/site.js') ?>"></script>
    <?php if (bg_pattern_js($bgp)): ?><script defer src="<?= asset('assets/js/pattern.js') ?>"></script><?php endif; ?>
    <script defer src="<?= asset('assets/js/effects.js') ?>"></script><?php /* Überschriften, 3D-Neigung, Einblenden je Baustein */ ?>
    <?php if (defined('BG_SHAPES') && isset(BG_SHAPES[$bg])): ?><script defer src="<?= asset('assets/js/shapes.js') ?>"></script><?php endif; ?>
    <?php if (function_exists('model_get') && ($mdl = model_get($bg)) !== null): /* eigenes 3D-Modell: Angaben aller Modelle (Überholer) + Punktdatei */ ?><script><?= model_meta_js() ?></script><script defer src="<?= e($mdl['url']) ?>"></script><?php endif; ?>
    <?php if ($bg !== 'none'): ?><script defer src="<?= asset('assets/js/animation.js') ?>"></script><?php endif; ?>
    <?= $route === '' ? jsonld() : '' ?>
</head>
<body class="sp <?= e(trim(($p['bodyClass'] ?? '') . ' ' . $pgCls)) ?>" data-site-label="<?= e(mb_strtoupper(site_name())) ?>" data-site-initials="<?= e(site_initials()) ?>"<?= !empty($p['toTop']) || $L['toTop'] ? ' data-to-top="1"' : '' ?><?= !empty($p['readProgress']) ? ' data-read-progress="1"' : '' ?> data-theme-default="<?= e((string) $theme) ?>" data-bg="<?= e($bg) ?>" data-bg-intro="<?= cfg('bgIntro') === 'none' ? 'none' : 'fly' ?>" data-bg-auto="<?= cfg('bgAuto') ? '1' : '0' ?>" data-bg-size="<?= isset($p['bgSize']) ? (float) $p['bgSize'] : bg_size() ?>" data-bg-img-size="<?= isset($p['bgImgSize']) ? (float) $p['bgImgSize'] : bg_img_size() ?>" data-kb-text="<?= e((string) (cfg('kbText') ?: site_name())) ?>" data-bg-follow="<?= $follow ? '1' : '0' ?>" data-protect="<?= cfg('protectImages') ? '1' : '0' ?>"<?= fx_body_attrs(array_filter(['headFx' => in_array($p['fxHead'] ?? '', HEAD_FX, true) ? $p['fxHead'] : null,
        'tilt' => in_array($p['fxTilt'] ?? '', ['on', 'off'], true) ? $p['fxTilt'] === 'on' : null], fn($v) => $v !== null)) /* Seite → sonst Einstellung */ ?><?php $bgc = $p['bgColor'] ?? bg_color(); echo $bgc !== '' ? ' data-bg-color="' . e($bgc) . '"' : ''; ?><?= $bg === 'image' ? ' data-bg-image="' . e(function_exists('bg_mask_src') ? bg_mask_src($bgImage, $bgImgMode !== 'shape') : pb_src($bgImage)) . '" data-bg-image-mode="' . $bgImgMode . '" data-bg-image-color="' . ($bgImgColor ? '1' : '0') . '" data-bg-detail="' . $bgDetail . '"' : '' ?>>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>
<?php if (!$preview && cfg('maint') && pb_viewer('pages')): /* Wartungsmodus: Bearbeiter sehen die Website, Besucher die Wartungsseite */ ?>
<a class="sp-maint-pill" href="<?= url('verwaltung/') ?>?einstellungen=design" title="Einstellungen → Design → Wartungsmodus">Wartungsmodus aktiv – Besucher sehen die Wartungsseite</a>
<?php endif; ?>
<div class="shell">
    <header class="topbar" id="topbar">
        <a class="brand" href="<?= url('') ?>" aria-label="<?= e(site_name()) ?> – Startseite">
            <span class="brand-logo"><img src="<?= e(asset('images/logo-96.png')) ?>" alt="" width="96" height="42"></span>
            <span class="brand-text"><strong><?= e(site_name()) ?></strong><small><?= e($p['tag'] ?? cfg('tagline')) ?></small></span>
        </a>
        <nav class="topnav" id="topnav" aria-label="Hauptmenü">
            <?= site_nav_html($section) ?>
            <?php if (trim((string) cfg('instagram')) !== ''): ?><a href="<?= e(cfg('instagram')) ?>" class="topnav-link topnav-insta" target="_blank" rel="noopener"><?= icon_instagram() ?><span>Instagram</span></a><?php endif; ?>
        </nav>
        <div class="top-actions">
            <?php if (!$preview && pb_viewer('editor')): ?>
                <?php if (!empty($GLOBALS['pbPage']['slug'])): ?>
                    <a class="icon-btn is-admin" href="<?= url('pagebuilder/') ?>?seite=<?= e(rawurlencode($GLOBALS['pbPage']['slug'])) ?>" title="Bearbeiten" aria-label="Seite bearbeiten"><?= icon('pencil') ?></a>
                <?php endif; ?>
                <a class="icon-btn is-admin" href="<?= url('verwaltung/') ?>" title="Zur Verwaltung (angemeldet)" aria-label="Zur Verwaltung"><?= icon('settings') ?></a>
            <?php elseif (!$preview && cfg('loginButton')): ?>
                <a class="icon-btn" href="<?= url('verwaltung/') ?>" title="Anmelden" aria-label="Anmelden" rel="nofollow"><?= icon('login') ?></a>
            <?php endif; ?>
            <button type="button" class="icon-btn" data-theme-toggle title="Hell/Dunkel umschalten" aria-label="Hell/Dunkel umschalten">
                <?= icon('moon', 'ico i-moon') . icon('sun', 'ico i-sun') ?>
            </button>
            <button type="button" class="icon-btn menu-btn" data-menu-toggle aria-controls="topnav" aria-expanded="false" title="Menü" aria-label="Menü">
                <?= icon('menu', 'ico i-menu') . icon('close', 'ico i-close') ?>
            </button>
        </div>
    </header>

    <div class="content">
    <?php if (!empty($p['heading'])): ?>
        <header class="page-head">
            <div data-tag="<?= e($p['tag'] ?? $p['heading'][0]) ?>">
                <?php if (!empty($p['back'])): ?>
                    <a class="back-link" href="<?= e($p['back'][0]) ?>"><?= icon('back') ?><span><?= e($p['back'][1]) ?></span></a>
                <?php endif; ?>
                <h1 class="page-title"><?= e($p['heading'][0]) ?></h1>
                <?php if (!empty($p['heading'][1])): ?><p class="page-sub"><?= $p['heading'][1] ?></p><?php endif; ?>
            </div>
        </header>
    <?php endif; ?>
        <main id="inhalt">
    <?php
}

// Hintergrund-Muster (Einstellung bgPattern): rings/dots reines CSS, die übrigen zeichnet assets/js/pattern.js
const BG_PATTERNS = ['none', 'rings', 'dots', 'iso', 'squares', 'diamonds', 'net', 'hex', 'bokeh', 'contour', 'aurora'];

/**
 * Attribute für <html>: Muster (+ Stärke) und Maus-Effekt.
 * $o: Werte statt der Einstellungen (Vorschau) – pattern, str, mouse; fehlend = Einstellung
 */
function bg_pattern_attrs(array $o = []): string
{
    $pat = (string) ($o['pattern'] ?? cfg('bgPattern'));
    if (!in_array($pat, BG_PATTERNS, true)) $pat = 'none';
    $str = (string) ($o['str'] ?? cfg('bgPatternStr'));
    $s   = in_array($str, ['0.6', '1', '1.5'], true) ? $str : '1';
    $out = ' data-bgp="' . $pat . '"' . ($s !== '1' ? ' data-bgp-str="' . $s . '"' : '');
    if ($o['mouse'] ?? cfg('bgPatternMouse')) $out .= ' data-bgp-mouse="1"';
    return $out;
}

/** Braucht es das Zeichen-Skript (Canvas-Muster oder Maus-Effekt)? */
function bg_pattern_js(string $attrs): bool
{
    return (bool) preg_match('/data-bgp="(iso|squares|diamonds|net|hex|bokeh|contour|aurora)"|data-bgp-mouse/', $attrs);
}

/** Effekte für Inhalte (assets/js/effects.js): Überschriften, 3D-Neigung der Bilder – Attribute für <body> */
const HEAD_FX = ['none', 'words', 'type', 'swirl'];
function fx_body_attrs(array $o = []): string
{
    $h = (string) ($o['headFx'] ?? cfg('headFx'));
    $h = in_array($h, HEAD_FX, true) ? $h : 'none';
    $t = (bool) ($o['tilt'] ?? cfg('imgTilt'));
    return ($h !== 'none' ? ' data-head-fx="' . $h . '"' : '') . ($t ? ' data-img-tilt="1"' : '');
}

/** Darstellungs-Werte für Fußbereich und „Nach oben“-Knopf (Einstellungen → Design); $o überschreibt (Vorschau) */
function look_opts(array $o = []): array
{
    $g   = fn(string $k) => array_key_exists($k, $o) ? $o[$k] : (function_exists('cfg') ? cfg($k) : null);
    $txt = fn(string $k, int $max) => mb_substr(trim(strip_tags((string) $g($k))), 0, $max);
    return [
        'toTop'     => (bool) $g('toTopAll'),
        'footCopy'  => $txt('footerCopy', 80),
        'footLogo'  => function_exists('pb_clean_image') ? pb_clean_image((string) $g('footerLogo')) : '',
        'footName'  => $txt('footerName', 40),
        'footSub'   => $txt('footerSub', 60),
        'footInsta' => $g('footerInsta') !== false,
    ];
}

/** Zusätzliche <link> im <head>: lokale Schriften (je Baustein wählbar) – der Browser lädt eine Datei erst, wenn sie benutzt wird */
function look_head(): string
{
    return '<link rel="stylesheet" href="' . asset('assets/css/fonts.css') . '">';
}

function page_end(): void
{
    $L = $GLOBALS['SP_LOOK'] ?? look_opts();
    ?>
        </main>

        <?= site_footer_html($L) ?>
    </div>
</div>

<div class="lightbox" id="lightbox" hidden role="dialog" aria-modal="true" aria-label="Bildansicht">
    <button type="button" class="lb-btn lb-close" data-lb="close" aria-label="Schließen"><?= icon('close') ?></button>
    <button type="button" class="lb-btn lb-prev" data-lb="prev" aria-label="Vorheriges Bild"><?= icon('back') ?></button>
    <figure><img alt=""><figcaption><span class="lb-cap"></span><span class="lb-exif mono"></span><span class="lb-count"></span></figcaption></figure>
    <button type="button" class="lb-btn lb-next" data-lb="next" aria-label="Nächstes Bild"><?= icon('arrow') ?></button>
</div>
<?= function_exists('bgm_tag') ? bgm_tag() : '' /* Hintergrundmusik (Einstellungen → Musik) – unsichtbar, startet automatisch */ ?>
<?php if (!empty($GLOBALS['PB_PREVIEW'])) require ROOT . '/pagebuilder/inc/preview-bridge.php'; ?>
</body>
</html>
    <?php
}

/** Fußbereich der Website (und der Vorschau verwaltung/bgpreview.php) */
function site_footer_html(array $L): string
{
    $copy = date('Y') . ' ' . ($L['footCopy'] !== '' ? $L['footCopy'] : '© ' . site_name());
    $fLogo = ($L['footLogo'] ?? '') !== '' && function_exists('pb_src') ? pb_src($L['footLogo']) : '';   // eigenes Logo (Design → Fußbereich)
    $insta = trim((string) cfg('instagram'));
    ob_start(); ?>
        <footer class="site-foot">
            <div class="foot-panel">
                <div class="foot-brand">
                    <span class="brand-logo<?= $fLogo !== '' ? ' is-own' : '' ?>"><img src="<?= e($fLogo !== '' ? $fLogo : asset('images/logo-96.png')) ?>" alt="" width="96" height="42" loading="lazy"></span>
                    <div>
                        <strong><?= e(($L['footName'] ?? '') !== '' ? $L['footName'] : site_name()) ?></strong>
                        <small><?= e(($L['footSub'] ?? '') !== '' ? $L['footSub'] : cfg('tagline')) ?></small>
                    </div>
                </div>
                <nav class="foot-links" aria-label="Rechtliches">
                    <?php foreach (site_footer_links() as $fRoute => $fLabel): ?>
                        <a href="<?= url($fRoute) ?>"><?= e($fLabel) ?></a>
                    <?php endforeach; ?>
                </nav>
                <?php if (($L['footInsta'] ?? true) && $insta !== ''): ?>
                <a class="icon-btn foot-insta" href="<?= e($insta) ?>" target="_blank" rel="noopener" title="Instagram <?= e(cfg('instaHandle')) ?>" aria-label="Instagram"><?= icon_instagram() ?></a>
                <?php endif; ?>
            </div>
            <p class="foot-copy"><span><?= e($copy) ?></span></p>
        </footer>
    <?php
    return (string) ob_get_clean();
}
