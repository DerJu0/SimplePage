<?php
/* =====================================================================
   SimplePage Verwaltung – Vorschau der Hintergrund-Animation (im iframe unter Einstellungen → Design)
   Zeigt Motiv, Intro, Maus-Folgen, Farbe und Größe mit den gerade eingestellten (auch noch nicht
   gespeicherten) Werten. view=look zeigt zusätzlich eine Muster-Website darüber.
   Werte kommen als GET-Parameter und werden geprüft.
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

if (!pb_authed()) {
    http_response_code(401);
    exit('Bitte in der Verwaltung anmelden.');
}
if (!pb_can('settings') && !pb_can('pages')) {   // Vorschau gehört zu Einstellungen → Design bzw. Pagebuilder → Seite
    http_response_code(403);
    exit('Dafür hat dein Zugang keine Berechtigung.');
}
header('X-Frame-Options: SAMEORIGIN');
sess_release();   // Vorschau liest nur – die Verwaltung daneben soll nicht auf sie warten

$q      = fn(string $k, string $def = '') => is_string($_GET[$k] ?? null) ? $_GET[$k] : $def;
$bg     = $q('bg', (string) cfg('bgModel'));
$bg     = isset(bg_models()[$bg]) ? $bg : 'camera';
$image  = $bg === 'image' ? pb_clean_image($q('bgImage')) : '';
if ($bg === 'image' && $image === '') {
    $bg = 'camera';
}
$imgMode = in_array($q('bgImageMode'), ['photo', 'plain'], true) ? $q('bgImageMode') : 'shape';
$intro  = $q('intro') === 'none' ? 'none' : 'fly';
$auto   = $q('auto', '1') !== '0';
$follow = $q('follow', '0') === '1';
$accent = preg_match('/^#[0-9a-f]{6}$/i', $q('accent')) ? $q('accent') : null;
// Ansicht „look“: Muster-Website über der Animation – Akzentfarbe, Hell/Dunkel-Standard und Einblend-Animationen wirken live
$look   = $q('view') === 'look';
$theme  = in_array($q('theme'), ['system', 'dark', 'light'], true) ? $q('theme') : 'system';
$motion = $q('motion', '1') !== '0';
$hcls   = trim(($look && !$motion ? 'sp-calm ' : '') . ($look && $q('read') === '1' ? ' sp-read' : '') . ($look && $q('bare') === '1' ? ' pv-bare' : ''));
$bgp    = bg_pattern_attrs(['pattern' => $q('pattern', 'none'), 'str' => $q('patternStr', '1'), 'mouse' => $q('mouse') === '1']);
$fxb    = $look ? fx_body_attrs(['headFx' => $q('headFx', 'none'), 'tilt' => $q('tilt') === '1']) : '';
// Fußbereich der Muster-Website: Werte aus „lk“ (JSON, auch ungespeichert) – look_opts() prüft alles
$lk = $look ? json_decode($q('lk', '{}'), true) : null;
$L  = look_opts(is_array($lk) ? array_intersect_key($lk, array_flip(['footerCopy', 'footerLogo', 'footerName', 'footerSub', 'footerInsta', 'toTopAll'])) : []);
?>
<!DOCTYPE html>
<html lang="de"<?= $bgp ?><?= $hcls !== '' ? ' class="' . $hcls . '"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Vorschau Hintergrund-Animation</title>
    <link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>">
    <?= look_head() ?>
    <style><?= accent_css($accent) ?>
        html, body { height: 100%; margin: 0; overflow: hidden; }
        body.sp { background: var(--sp-bg, #f3f5f9); }
        /* Motiv mittig im Vorschau-Rahmen statt rechts wie auf der Website */
        .sp-bg { --cx: 50% !important; --cy: 50% !important; }
        .sp-coord { display: block !important; }
<?php if ($look): ?>
        .sp-bg { --cx: 72% !important; --cy: 55% !important; }
        .pv-main { position: relative; z-index: 2; height: 100%; box-sizing: border-box; padding: 12px; display: flex; flex-direction: column; gap: 10px; overflow-y: auto; scrollbar-width: thin; transition: opacity .25s; }
        .pv-main > * { flex-shrink: 0; }
        .pv-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 10px; }
        .pv-brand { display: inline-flex; align-items: center; gap: 8px; font-weight: 700; font-size: 13px; color: var(--sp-ink); }
        .pv-brand img { width: 48px; height: auto; }
        .pv-nav { display: flex; gap: 4px; align-items: center; }
        .pv-nav a { padding: 7px 10px; border-radius: 9px; font-size: 12px; font-weight: 600; color: var(--sp-ink-3, var(--sp-ink)); text-decoration: none; }
        .pv-nav a.is-active { background: var(--sp-accent); color: var(--sp-on-accent); }
        .pv-nav button { width: 30px; height: 30px; border-radius: 9px; border: 1px solid var(--sp-line); background: transparent; color: var(--sp-ink); font: inherit; }
        .pv-hero { padding: 22px 22px 20px; max-width: 62%; }
        .pv-hero h1 { margin: 10px 0 8px; font-size: clamp(20px, 4.2vw, 32px); line-height: 1.1; color: var(--sp-ink); }
        .pv-hero p { margin: 0 0 16px; font-size: 13px; line-height: 1.5; color: var(--sp-ink-3, var(--sp-ink)); }
        .pv-btns { display: flex; gap: 8px; flex-wrap: wrap; }
        .pv-row { display: grid; grid-template-columns: 1.2fr 1fr; gap: 10px; max-width: 62%; }
        .pv-form { padding: 14px; display: flex; flex-direction: column; gap: 8px; }
        .pv-form .input { height: 38px; font-size: 13px; }
        .pv-card { padding: 14px; display: flex; flex-direction: column; gap: 6px; font-size: 12.5px; color: var(--sp-ink-3, var(--sp-ink)); }
        .pv-card a { color: var(--sp-accent-ink, var(--sp-accent)); font-weight: 700; text-decoration: none; }
        .pv-foot { margin-top: auto; padding-top: 6px; }
        .pv-foot .site-foot { margin: 0; }
        .pv-foot a { pointer-events: none; }
        .pv-note { position: absolute; top: 50%; right: 2px; z-index: 3; transform: translateY(-50%) rotate(180deg); writing-mode: vertical-rl; opacity: .75; font: 600 10.5px/1.3 var(--sp-font-mono); color: var(--sp-mute); }
        html.pv-bare .pv-main { opacity: 0; visibility: hidden; transition: opacity .25s, visibility 0s .25s; }
        @media (max-width: 620px) { .pv-hero, .pv-row { max-width: none; } .pv-row { grid-template-columns: 1fr; } }
<?php endif; ?>
    </style>
    <script>
    (function(){var d=document.documentElement,t=null;d.classList.add('js');
    <?php if ($look): ?>
    var th=<?= json_encode($theme) ?>;
    d.classList.toggle('dark', th==='dark'||(th==='system'&&matchMedia('(prefers-color-scheme: dark)').matches));
    <?php else: ?>
    try{t=localStorage.getItem('theme')}catch(e){}
    if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))d.classList.add('dark');
    addEventListener('storage',function(e){if(e.key==='theme')d.classList.toggle('dark',e.newValue==='dark');});
    <?php endif; ?>
    })();
    </script>
    <?php if (bg_pattern_js($bgp)): ?><script defer src="<?= asset('assets/js/pattern.js') ?>"></script><?php endif; ?>
    <?php if ($look): ?><script defer src="<?= asset('assets/js/effects.js') ?>"></script><?php endif; ?>
    <?php if (defined('BG_SHAPES') && isset(BG_SHAPES[$bg])): ?><script defer src="<?= asset('assets/js/shapes.js') ?>"></script><?php endif; ?>
    <?php if (function_exists('model_get') && ($mdl = model_get($bg)) !== null): /* eigenes 3D-Modell: Angaben + Punktdatei */ ?><script><?= model_meta_js() ?></script><script defer src="<?= e($mdl['url']) ?>"></script><?php endif; ?>
    <?php if ($bg !== 'none'): ?><script defer src="<?= asset('assets/js/animation.js') ?>"></script><?php endif; ?>
</head>
<body class="sp" data-site-label="<?= e(mb_strtoupper(site_name())) ?>" data-site-initials="<?= e(site_initials()) ?>" data-bg="<?= e($bg) ?>" data-bg-intro="<?= $intro ?>" data-bg-auto="<?= $auto ? '1' : '0' ?>" data-bg-size="<?= bg_size(['bgSize' => isset(BG_SIZES[$q('size')]) ? $q('size') : 'normal']) ?>" data-bg-img-size="<?= bg_img_size(['bgImgSize' => isset(BG_SIZES[$q('imgSize')]) ? $q('imgSize') : 'normal']) ?>" data-kb-text="<?= e(mb_substr($q('kbText', site_name()), 0, 40)) ?>" data-bg-follow="<?= $follow ? '1' : '0' ?>"<?= preg_match('/^#[0-9a-f]{6}$/i', $q('bgColor')) ? ' data-bg-color="' . e(strtolower($q('bgColor'))) . '"' : '' ?><?= $bg === 'image' ? ' data-bg-image="' . e(bg_mask_src($image, $imgMode !== 'shape')) . '" data-bg-image-mode="' . $imgMode . '" data-bg-image-color="' . ($q('imgColor') === '0' ? '0' : '1') . '" data-bg-detail="' . (isset(BG_DETAILS[$q('detail')]) ? $q('detail') : '200') . '"' : '' ?><?= $fxb ?>>
<?php if ($look): ?>
<main class="pv-main">
    <header class="panel pv-top">
        <span class="pv-brand"><img src="<?= e(asset('images/logo-96.png')) ?>" alt="" width="96" height="42"><?= e(site_name()) ?></span>
        <nav class="pv-nav">
            <a href="#" class="is-active" onclick="return false">Start</a><a href="#" onclick="return false">Blog</a><a href="#" onclick="return false">Kontakt</a>
            <button type="button" title="Hell/Dunkel umschalten (nur Vorschau)" onclick="document.documentElement.classList.toggle('dark')">◐</button>
        </nav>
    </header>
    <section class="panel pv-hero">
        <span class="tag">Vorschau</span>
        <h1>So wirkt deine Website</h1>
        <p>Akzentfarbe, Hell/Dunkel und Einblend-Animationen – mit den Werten links, auch bevor du speicherst.</p>
        <div class="pv-btns">
            <a href="#" class="btn btn-primary" onclick="return false">Kontakt aufnehmen</a>
            <a href="#" class="btn btn-ghost" onclick="return false">Mehr erfahren</a>
        </div>
    </section>
    <div class="pv-row">
        <form class="panel pv-form" onsubmit="return false">
            <span class="kicker">Anfrage</span>
            <input class="input" type="text" placeholder="Dein Name (Textfeld)">
        </form>
        <div class="panel pv-card"><span class="kicker">Blog</span><span>Ein Beispiel-Beitrag</span><a href="#" onclick="return false">Weiterlesen →</a></div>
    </div>
    <div class="pv-foot"><?= site_footer_html($L) ?></div>
</main>
<span class="pv-note">Muster – Links ohne Funktion</span>
<?php endif; ?>
<?php if ($bg === 'none'): ?><p style="position:absolute;inset:0;display:grid;place-items:center;margin:0;font:600 14px system-ui;color:#888">Keine Animation</p><?php endif; ?>
</body>
</html>
