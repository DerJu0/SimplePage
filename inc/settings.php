<?php
/* =====================================================================
   SimplePage – Website-Einstellungen (Admin-Panel → „Einstellungen“)
   Gespeichert als JSON in sp_settings (name = 'site'). Fehlt ein Wert
   oder ist die Datenbank nicht erreichbar, gelten die Standardwerte unten.
   Abruf überall mit cfg('schlüssel').
   ===================================================================== */
declare(strict_types=1);

/** Feste Seiten der Website (für Seiten-SEO und Sitemap): Adresse => [Schlüssel, Name] */
const FIXED_PAGES = [
    ''            => ['home',        'Startseite'],
    'blog'        => ['blog',        'Blog'],
    'kontakt'     => ['kontakt',     'Kontakt'],
    'impressum'   => ['impressum',   'Impressum'],
    'datenschutz' => ['datenschutz', 'Datenschutz'],
];

const ACCENT_PRESETS = [
    '#2f6bff' => 'Blau (Standard)',
    '#0ea5a4' => 'Petrol',
    '#16a34a' => 'Grün',
    '#7c3aed' => 'Violett',
    '#db2777' => 'Pink',
    '#dc2626' => 'Rot',
    '#475569' => 'Schiefer',
];


/** Bestätigungsdatei der Google Search Console im Hauptordner (z. B. googleef86ce4ad4b95c74.html) – Dateiname oder '' */
function google_verify_file(bool $fresh = false): string
{
    static $name = null;
    if ($name === null || $fresh) {
        $name = '';
        foreach (glob(ROOT . '/google*.html') ?: [] as $file) {
            if (preg_match('/^google[0-9a-f]+\.html$/i', basename($file)) && str_contains((string) @file_get_contents($file, false, null, 0, 300), 'google-site-verification')) {
                $name = basename($file);
                break;
            }
        }
    }
    return $name;
}

/** Bestätigungsdatei der Google Search Console speichern (Verwaltung → Einstellungen → Sitemap). Erlaubt ist genau eine Datei:
 *  Name googleXXXX.html, Inhalt genau „google-site-verification: googleXXXX.html“ (so liefert Google sie aus). Gibt den Dateinamen zurück. */
function google_verify_save(string $name, string $content): string
{
    if (google_verify_file(true) !== '') {
        throw new InvalidArgumentException('Es ist bereits eine Bestätigungsdatei vorhanden – bitte zuerst entfernen.');
    }
    if (!preg_match('/^google[0-9a-f]{8,40}\.html$/', $name)) {
        throw new InvalidArgumentException('Das ist keine Google-Bestätigungsdatei (Name wie „google1234abcd.html“ erwartet).');
    }
    if (strlen($content) > 1024 || !preg_match('/^\s*google-site-verification:\s*(google[0-9a-f]{8,40}\.html)\s*$/', $content, $m) || $m[1] !== $name) {
        throw new InvalidArgumentException('Der Inhalt passt nicht: Die Datei muss genau so hochgeladen werden, wie Google sie zum Herunterladen anbietet.');
    }
    if (@file_put_contents(ROOT . '/' . $name, 'google-site-verification: ' . $name, LOCK_EX) === false) {
        throw new RuntimeException('Die Datei konnte nicht im Hauptordner gespeichert werden (Schreibrechte?).');
    }
    google_verify_file(true);
    return $name;
}

/** Bestätigungsdatei entfernen (nur Dateien im Google-Format) */
function google_verify_delete(): bool
{
    $name = google_verify_file(true);
    $ok = $name !== '' && @unlink(ROOT . '/' . $name);
    google_verify_file(true);
    return $ok;
}

/** Hinweis im Formular, wenn die Inhaberschaft schon per HTML-Datei bestätigt ist (dann ist der Meta-Tag aus) */
function google_file_note(): array
{
    $file = google_verify_file();
    return $file === '' ? [] : [['key' => 'n_gfile', 'type' => 'note',
        'label' => 'Google ist bereits über die Datei „' . $file . '“ im Hauptordner bestätigt – der Meta-Tag ist deshalb aus. Wird die Datei gelöscht, ist das Feld wieder aktiv.']];
}

/** Stufen des Signal-Checks (Bot-Schutz) – gleiche Schlüssel wie CAP_LEVELS in inc/captcha.php */
const CAP_LEVELS_UI = ['off' => 'Aus', 'invisible' => 'Unsichtbar – läuft im Hintergrund, nur bei Verdacht sichtbar', 'normal' => 'Normal – ein Klick, Zusatzaufgabe nur bei Verdacht', 'strict' => 'Streng – immer „Bild scharf stellen“'];

/** Einstellungs-Gruppen nur für Administratoren (Verwaltung → Einstellungen) */
const SETTINGS_ADMIN_GROUPS = ['backup', 'mail', 'audit', 'live', 'privacy', 'security', 'api', 'webhooks'];

function settings_schema(): array
{
    return [
        'general' => ['label' => 'Allgemein', 'icon' => 'globe', 'desc' => 'Name, Slogan, Firmenlogo, Adresse der Website und Social Media.', 'fields' => [
            ['key' => 'siteName',    'type' => 'text', 'label' => 'Name der Website', 'default' => SITE_NAME],
            ['key' => 'tagline',     'type' => 'text', 'label' => 'Slogan', 'default' => ''],
            // Firmenlogo: beim Speichern entstehen die Fassungen in uploads/_og/brand/ (inc/brand.php), ausgelesen über brand_logo()
            ['key' => 'brandLogo',   'type' => 'image', 'label' => 'Firmenlogo – ersetzt das Standard-Logo überall (Kopf- und Fußzeile, Anmeldung, Verwaltung, Fehlerseiten, Teilen-Vorschau, Google). Am besten PNG mit transparentem Hintergrund. Ränder werden automatisch abgeschnitten. Leer = Standard-Logo.', 'default' => ''],
            // SVG-Quelle des Firmenlogos (Editor in der Verwaltung, panel.js svgEditor): wird nur dort angezeigt und bearbeitet;
            // „Als Firmenlogo übernehmen“ rechnet sie im Browser in ein PNG um und setzt brandLogo
            ['key' => 'brandLogoSvg', 'type' => 'svg', 'label' => 'Logo als SVG anpassen', 'default' => ''],
            ['key' => 'siteUrl',     'type' => 'url',  'label' => 'Adresse der Live-Website (für Google, Sitemap, Teilen-Links)', 'default' => SITE_URL],
            ['key' => 'instagram', 'adv' => true,   'type' => 'url',  'label' => 'Instagram-Profil', 'default' => ''],
            ['key' => 'instaHandle', 'adv' => true, 'type' => 'text', 'label' => 'Instagram-Name', 'default' => ''],
            ['key' => 'loginButton', 'adv' => true, 'type' => 'checkbox', 'label' => 'Anmelde-Button oben auf der Website anzeigen (sonst nur über /verwaltung erreichbar)', 'default' => true],
        ]],
        // Kontaktformular – gespeichert wird je Schlüssel, nicht je Gruppe
        'contact' => ['label' => 'Kontakt', 'icon' => 'mail', 'desc' => 'Empfänger des Kontaktformulars und Bestätigung an den Absender.', 'fields' => [
            ['key' => 'mailTo',      'type' => 'text', 'label' => 'E-Mail für das Kontaktformular', 'default' => ''],
            ['key' => 'contactConfirm', 'type' => 'checkbox', 'label' => 'Kontaktformular: Absender bekommt automatisch eine Bestätigung per E-Mail (Versand über den Mail-Zugang aus der .env)', 'default' => true],
            ['key' => 'contactConfirmText', 'type' => 'textarea', 'plain' => true, 'label' => 'Text der Bestätigung (nach „Hallo <Vorname>,“ – leer = Standardtext)', 'default' => 'vielen Dank für deine Nachricht! Wir haben sie erhalten und melden uns so schnell wie möglich bei dir.'],
        ]],
        'seo' => ['label' => 'SEO', 'icon' => 'search', 'desc' => 'Wie die Website bei Google & Co. und beim Teilen erscheint.', 'fields' => [
            ['key' => 'titleFormat',  'type' => 'select',   'label' => 'Aufbau des Seitentitels', 'default' => 'page_site',
                'options' => ['page_site' => 'Seite | Website-Name', 'page_dash' => 'Seite – Website-Name', 'page_only' => 'Nur Seitentitel']],
            ['key' => 'description',  'type' => 'textarea', 'plain' => true, 'label' => 'Standard-Beschreibung (wenn eine Seite keine eigene hat, ideal 120–160 Zeichen)', 'default' => ''],
            ['key' => 'ogImage',      'type' => 'image',    'label' => 'Vorschaubild beim Teilen (WhatsApp, Facebook …)', 'default' => '', 'size' => [1200, 630]],   // Open-Graph-Standard 1,91 : 1
            ['key' => 'ogAuto', 'adv' => true,       'type' => 'checkbox', 'label' => 'Teilen-Vorschau automatisch gestalten: für jede Seite und jeden Beitrag ein Banner im Website-Stil (1200 × 630) mit Titel, Kategorie, Beschreibung, Adresse und Titelbild bzw. Vorschaubild oben (ohne Bild: Logo) – Farben aus der Akzentfarbe', 'default' => true],
            ['key' => 'jsonld', 'adv' => true,       'type' => 'checkbox', 'label' => 'Strukturierte Daten für Google (Organisation, Logo, Instagram)', 'default' => true],
            ['key' => 'h_verify', 'adv' => true,     'type' => 'heading',  'label' => 'Bestätigung der Inhaberschaft'],
            ...google_file_note(),
            ['key' => 'googleVerify', 'type' => 'text',     'label' => 'Google Search Console (Inhalt des Meta-Tags)', 'default' => '', 'disabled' => google_verify_file() !== ''],
            ['key' => 'bingVerify',   'type' => 'text',     'label' => 'Bing Webmaster Tools (Inhalt des Meta-Tags)', 'default' => ''],
            ['key' => 'h_index',      'type' => 'heading',  'label' => 'Sichtbarkeit'],
            ['key' => 'noindex',      'type' => 'checkbox', 'label' => 'Ganze Website vor Suchmaschinen verbergen (z. B. während der Entwicklung)', 'default' => false],
        ]],
        'design' => ['label' => 'Design', 'icon' => 'star', 'desc' => 'Akzentfarbe, Hintergrund-Animation und Darstellung der Website.', 'fields' => [
            ['key' => 'accent',   'type' => 'color',    'label' => 'Akzentfarbe', 'default' => '#2f6bff', 'options' => ACCENT_PRESETS],
            ['key' => 'theme',    'type' => 'select',   'label' => 'Standard-Darstellung für neue Besucher', 'default' => 'system',
                'options' => ['system' => 'Wie im Gerät eingestellt', 'dark' => 'Dunkel', 'light' => 'Hell']],
            // Grundfläche hinter der Punkt-Animation (Werte wie BG_PATTERNS in inc/layout.php, Zeichnung: assets/js/pattern.js)
            ['key' => 'bgPattern', 'type' => 'select',  'label' => 'Hintergrund-Muster (gilt für alle Seiten)', 'default' => 'none',
                'options' => ['none' => 'Keins – schlichte Fläche (Standard)', 'rings' => 'Kreise', 'dots' => 'Punktraster – ruhig',
                              'iso' => 'Isometrisches Raster', 'squares' => 'Quadrate', 'diamonds' => 'Rauten',
                              'net' => 'Konstellation – Punkte verbinden sich', 'hex' => 'Waben', 'bokeh' => 'Bokeh – weiche Lichtkreise',
                              'contour' => 'Höhenlinien', 'aurora' => 'Polarlicht – wogende Lichtvorhänge in der Akzentfarbe']],
            ['key' => 'bgPatternStr', 'type' => 'select', 'label' => 'Stärke des Hintergrund-Musters', 'default' => '1',
                'options' => ['0.6' => 'Dezent', '1' => 'Normal', '1.5' => 'Kräftig']],
            ['key' => 'bgPatternMouse', 'type' => 'checkbox', 'label' => 'Muster reagiert auf die Maus (nur am Computer)', 'default' => false],
            ['key' => 'h_bg',     'type' => 'heading',  'label' => 'Hintergrund-Animation aus Punkten'],
            ['key' => 'bgModel',  'type' => 'select',   'label' => 'Motiv (gilt für alle Seiten – im Pagebuilder je Seite änderbar). Eigene 3D-Modelle: Gestaltung → 3D-Modelle', 'default' => 'none',
                'options' => bg_models(), 'groups' => bg_groups()],
            ['key' => 'bgImage',  'type' => 'image',    'label' => 'Bild für „Eigenes Bild“ – z. B. ein Logo oder eine Silhouette als PNG (dunkle Form auf hellem oder transparentem Grund)', 'default' => '',
                'showIf' => ['bgModel', 'image']],
            ['key' => 'bgImageMode', 'type' => 'select', 'label' => 'Darstellung des eigenen Bildes: Silhouette, Punktbild (farbige Punkte) oder normales Bild', 'default' => 'shape',
                'options' => BG_IMAGE_MODES, 'showIf' => ['bgModel', 'image']],
            ['key' => 'bgImageColor', 'type' => 'checkbox', 'label' => 'Farben des eigenen Bildes – aus: Punkte in der Farbe der Animation', 'default' => true,
                'showIf' => ['bgModel', 'image']],
            ['key' => 'bgDetail', 'type' => 'select', 'label' => 'Detailgrad des eigenen Bildes (je Seite änderbar) – ab 200 % ist das Motiv ein Standbild', 'default' => '200',
                'options' => BG_DETAILS, 'showIf' => ['bgModel', 'image']],
            ['key' => 'bgColor',  'type' => 'select',   'label' => 'Farbe der Animation (je Seite im Pagebuilder änderbar)', 'default' => 'accent', 'options' => BG_COLORS, 'rerender' => true],
            ['key' => 'bgColorHex', 'type' => 'color',  'label' => 'Eigene Farbe der Animation', 'default' => '#2f6bff', 'options' => ACCENT_PRESETS, 'showIf' => ['bgColor', 'custom']],
            ['key' => 'bgSize',   'type' => 'select',   'label' => 'Größe der Animation (je Seite im Pagebuilder änderbar)', 'default' => 'normal', 'options' => BG_SIZES],
            ['key' => 'bgImgSize', 'type' => 'select',  'label' => 'Größe des eigenen Bildes (je Seite änderbar)', 'default' => 'normal',
                'options' => BG_SIZES, 'showIf' => ['bgModel', 'image']],
            ['key' => 'kbText',    'type' => 'text',   'label' => 'Tastatur: Text, der getippt wird', 'default' => SITE_NAME],
            ['key' => 'bgIntro',  'type' => 'select',   'label' => 'Intro beim ersten Aufruf einer Seite', 'default' => 'fly',
                'options' => ['fly' => 'Punkte fliegen zusammen', 'none' => 'Kein Intro (sofort sichtbar)']],
            ['key' => 'h_perf',   'type' => 'heading',  'label' => 'Verhalten und Leistung'],
            ['key' => 'bgAuto',   'type' => 'checkbox', 'label' => 'Leistung automatisch anpassen – auf langsamen Geräten werden weniger Punkte gezeichnet', 'default' => true],
            ['key' => 'motion',   'type' => 'checkbox', 'label' => 'Einblend-Animationen beim ersten Besuch', 'default' => true],
            ['key' => 'readBoost','type' => 'checkbox', 'label' => 'Lesbarkeit: hinter Texten wird die Animation abgedunkelt bzw. unscharf', 'default' => true],
            ['key' => 'headFx',   'type' => 'select',   'label' => 'Überschriften-Effekt (beim ersten Aufruf)', 'default' => 'none',
                'options' => ['none' => 'Aus', 'words' => 'Wort für Wort einblenden', 'type' => 'Schreibmaschine', 'swirl' => 'Buchstaben-Wirbel']],
            ['key' => 'imgTilt',  'type' => 'checkbox', 'label' => 'Bilder kippen beim Überfahren mit der Maus leicht in 3D (nur am Computer)', 'default' => false],
            ['key' => 'toTopAll',  'type' => 'checkbox', 'label' => '„Nach oben“-Knopf mit Fortschrittsring auf allen Seiten', 'default' => false],
            ['key' => 'h_frame',   'type' => 'heading', 'label' => 'Fußbereich'],
            ['key' => 'footerCopy',   'type' => 'text', 'label' => 'Fußbereich: Copyright (nach der Jahreszahl, leer = © Name der Website)', 'default' => ''],
            ['key' => 'footerLogo',   'type' => 'image', 'label' => 'Fußbereich: Logo (leer = Standard-Logo)', 'default' => ''],
            ['key' => 'footerName',   'type' => 'text', 'label' => 'Fußbereich: Name neben dem Logo (leer = Name der Website)', 'default' => ''],
            ['key' => 'footerSub',    'type' => 'text', 'label' => 'Fußbereich: Zeile unter dem Namen (leer = Slogan)', 'default' => ''],
            ['key' => 'footerInsta',  'type' => 'checkbox', 'label' => 'Fußbereich: Instagram-Knopf (nur mit Instagram-Adresse unter „Allgemein“)', 'default' => true],
            ['key' => 'h_special', 'type' => 'heading', 'label' => 'Sonderseiten: 404 und Wartungsmodus'],
            ['key' => 'err404Title', 'type' => 'text', 'label' => '404-Seite: Überschrift (leer = Standard)', 'default' => ''],
            ['key' => 'err404Text',  'type' => 'text', 'label' => '404-Seite: Text (leer = Standard)', 'default' => ''],
            ['key' => 'maint',       'type' => 'checkbox', 'label' => 'Wartungsmodus – Besucher sehen nur die Wartungsseite (angemeldete Bearbeiter sehen die Website)', 'default' => false],
            ['key' => 'maintTitle',  'type' => 'text', 'label' => 'Wartung: Überschrift', 'default' => 'Wartung'],
            ['key' => 'maintText',   'type' => 'text', 'label' => 'Wartung: Text', 'default' => 'Wir arbeiten gerade an der Website. Gleich sind wir wieder für dich da.'],
            ['key' => 'maintUntil',  'type' => 'text', 'label' => 'Wartung: voraussichtlich zurück (frei, z. B. „heute um 14:00 Uhr“)', 'default' => ''],
            ['key' => 'maintBand',   'type' => 'checkbox', 'label' => 'Wartung: Warnstreifen und Fortschrittsbalken', 'default' => false],
        ]],
        'robots' => ['label' => 'robots.txt', 'icon' => 'shield', 'desc' => 'Regeln für Suchmaschinen-Crawler. Wird unter /robots.txt ausgeliefert.', 'fields' => [
            ['key' => 'robotsMode',   'type' => 'select',   'label' => 'Inhalt', 'default' => 'auto',
                'options' => ['auto' => 'Automatisch (empfohlen)', 'custom' => 'Komplett eigener Inhalt']],
            ['key' => 'robotsExtra',  'type' => 'code',     'label' => 'Zusätzliche Regeln (bei „Automatisch“ angehängt)', 'default' => ''],
            ['key' => 'robotsCustom', 'type' => 'code',     'label' => 'Eigener Inhalt (bei „Komplett eigener Inhalt“)', 'default' => "User-agent: *\nAllow: /\n"],
            ['key' => 'robotsAi',     'type' => 'checkbox', 'label' => 'KI-Crawler aussperren (GPTBot, CCBot, Google-Extended …)', 'default' => false],
        ]],
        'sitemap' => ['label' => 'Sitemap', 'icon' => 'layers', 'desc' => 'Liste aller Seiten für Suchmaschinen. Wird unter /sitemap.xml automatisch erzeugt.', 'fields' => [
            ['key' => 'smPosts',   'type' => 'checkbox', 'label' => 'Blogbeiträge aufnehmen', 'default' => true],
            ['key' => 'smPages',   'type' => 'checkbox', 'label' => 'Seiten aufnehmen (nur veröffentlichte, ohne „nicht indexieren“)', 'default' => true],
            ['key' => 'smImages',  'type' => 'checkbox', 'label' => 'Bilder mit angeben (Google Bildersuche)', 'default' => true],
            ['key' => 'smExclude', 'type' => 'code',     'label' => 'Zusätzlich ausschließen (eine Adresse pro Zeile). Normalerweise leer lassen – einzelne Seiten blendest du im Pagebuilder unter „Seite → SEO → nicht indexieren“ aus.', 'default' => ''],
        ]],
        // Hintergrundmusik: läuft automatisch (unsichtbar, assets/js/audio.js), nur die Verwaltung schaltet sie an/aus;
        // Datei in uploads/audio/ (Upload: api.php audio_upload)
        'audio' => ['label' => 'Musik', 'icon' => 'music', 'desc' => 'Hintergrundmusik für die ganze Website – startet automatisch, nur hier an- und abschaltbar.', 'fields' => [
            ['key' => 'bgmOn',     'type' => 'checkbox', 'label' => 'Hintergrundmusik abspielen', 'default' => false],
            ['key' => 'bgmFile',   'type' => 'audio',    'label' => 'Musikdatei (MP3, M4A/AAC, OGG/Opus oder WAV – höchstens 20 MB; MP3 mit 128–192 kbit/s lädt am schnellsten)', 'default' => ''],
            ['key' => 'bgmVolume', 'type' => 'select',   'label' => 'Lautstärke', 'default' => '35',
                'options' => ['15' => 'Sehr leise (15 %)', '25' => 'Leise (25 %)', '35' => 'Dezent (35 %)', '50' => 'Mittel (50 %)', '70' => 'Laut (70 %)', '100' => 'Voll (100 %)']],
            ['key' => 'bgmMobile', 'type' => 'checkbox', 'label' => 'Auch auf Handys und Tablets abspielen', 'default' => true],
            ['key' => 'bgmNote',   'type' => 'note',     'label' => 'Die Musik startet von selbst, sobald der Browser es erlaubt – Chrome, Safari und Firefox verbieten Ton ohne Zutun, dann beginnt sie beim ersten Klick, Tippen oder Tastendruck auf der Seite. Sie läuft in Endlosschleife, beim Seitenwechsel an derselben Stelle weiter und pausiert, solange der Tab im Hintergrund ist. Besucher haben keinen Schalter. Bitte nur Musik verwenden, für die du die Rechte hast (z. B. GEMA-frei oder eigene Lizenz).'],
        ]],
        // ohne Felder: der Bereich besteht nur aus dem Aufräum-Werkzeug (panel.js → mediaPanel)
        // Bilder: Schutz und Kameradaten (früher unter „Allgemein“), darunter die Aufräum-Funktion (mediaPanel in panel.js)
        'media' => ['label' => 'Bilder & Speicher', 'icon' => 'image', 'desc' => 'Bilder schützen, Kameradaten anzeigen und nicht verwendete Bilder finden und löschen.', 'fields' => [
            ['key' => 'protectImages', 'type' => 'checkbox', 'label' => 'Bilder schützen: kein „Bild speichern unter“ / „Bild kopieren“ per Rechtsklick, kein Herausziehen, kein langes Drücken auf dem Handy (Screenshots bleiben möglich)', 'default' => true],
            ['key' => 'protectDirect', 'type' => 'checkbox', 'label' => 'Bilder nur auf der Website ausliefern: hochgeladene Fotos gibt es nur für Besucher, die gerade eine Seite geöffnet haben (Schlüssel in der Bildadresse, läuft nach spätestens 4 Std. ab). Download-Seiten wie Extract.pics, Einbinden auf fremden Seiten und „Bild in neuem Tab öffnen“ bekommen kein Bild. Suchmaschinen (per DNS geprüft, mit festen Bildadressen), Teilen-Vorschauen (öffentliche Kopie) und Bilder aus den Einstellungen (Logo …) bleiben erreichbar; Bilder aus dem alten CDN sind nicht betroffen.', 'default' => true],
            ['key' => 'showExif', 'type' => 'checkbox', 'label' => 'Kameradaten der Fotos anzeigen: Kamera, Brennweite, Blende, Belichtungszeit und ISO aus den EXIF-Daten hochgeladener Bilder erscheinen in der Bildecke und in der Großansicht (Name, E-Mail und GPS des Fotografen werden nie angezeigt)', 'default' => true],
        ]],
        // Bot-Schutz „Signal-Check“ (inc/captcha.php): eigenes Captcha je Bereich; einzelne Seiten: Pagebuilder → Seite → Bot-Schutz
        'security' => ['label' => 'Bot-Schutz', 'icon' => 'shield', 'desc' => 'Signal-Check: eigenes Captcha ohne Google – für Formulare und Logins. Einzelne Seiten: Pagebuilder → Seite → Bot-Schutz.', 'fields' => [
            ['key' => 'capContact',  'type' => 'select', 'label' => 'Kontaktformular', 'default' => 'off', 'options' => CAP_LEVELS_UI],
            ['key' => 'capAdmin',    'type' => 'select', 'label' => 'Anmeldung zur Verwaltung (Passkey-Anmeldung bleibt ohne)', 'default' => 'off', 'options' => CAP_LEVELS_UI],
        ]],
        // Datenschutz (DSGVO): Aufbewahrungsfristen (inc/ops.php → retention_run)
        'privacy' => ['label' => 'Datenschutz', 'icon' => 'shield', 'desc' => 'Aufbewahrungsfristen für Anfragen, Protokoll und E-Mails.', 'fields' => [
            ['key' => 'keepMessages', 'type' => 'select', 'label' => 'Anfragen aus dem Kontaktformular automatisch löschen nach', 'default' => '0',
                'options' => ['0' => 'Nie automatisch', '6' => '6 Monaten', '12' => '12 Monaten', '24' => '24 Monaten', '36' => '36 Monaten']],
            ['key' => 'keepAudit', 'type' => 'select', 'label' => 'Änderungsprotokoll aufbewahren', 'default' => '365',
                'options' => ['90' => '90 Tage', '180' => '180 Tage', '365' => '1 Jahr', '730' => '2 Jahre', '0' => 'Unbegrenzt']],
            ['key' => 'keepMail', 'type' => 'select', 'label' => 'Versendete E-Mails in der Warteschlange aufbewahren', 'default' => '90',
                'options' => ['30' => '30 Tage', '90' => '90 Tage', '180' => '180 Tage', '365' => '1 Jahr', '0' => 'Unbegrenzt']],
        ]],
        'mail' => ['label' => 'E-Mail-Versand', 'icon' => 'mail', 'desc' => 'Warteschlange: versendete und fehlgeschlagene E-Mails, erneut senden.', 'fields' => []],
        // Schnittstellen (nur Administratoren): Daten liegen getrennt in sp_settings „api“ / „webhooks“ (verschlüsselt), nicht in diesen Feldern
        'api' => ['label' => 'API', 'icon' => 'link', 'desc' => 'Eigene Schnittstelle der Website: Blog, Termine, Seiten … als JSON für andere Programme – mit API-Schlüsseln.', 'fields' => []],
        'webhooks' => ['label' => 'Webhooks', 'icon' => 'bolt', 'desc' => 'Ereignisse der Website (neuer Blogbeitrag, Anfrage …) automatisch an Discord oder andere Dienste melden.', 'fields' => []],
        'live' => ['label' => 'Live-Zugriffe', 'icon' => 'eye', 'desc' => 'Seitenaufrufe, Fehler, gesperrte Bilder, Anmeldungen und Downloads in Echtzeit (letzte 24 Stunden).', 'fields' => []],
        'audit' => ['label' => 'Änderungsprotokoll', 'icon' => 'layers', 'desc' => 'Wer hat wann was geändert – Seiten, Inhalte, Einstellungen, Zugänge.', 'fields' => []],
        'backup' => ['label' => 'Backup', 'icon' => 'save', 'desc' => 'Datenbank und hochgeladene Dateien sichern und wiederherstellen.', 'fields' => [
            ['key' => 'backupAuto',  'type' => 'checkbox', 'label' => 'Automatisch jede Woche ein Backup anlegen (läuft beim nächsten Seitenaufruf nach Ablauf der Woche – kein Cronjob nötig)', 'default' => false],
            ['key' => 'backupKeep',  'type' => 'select',   'label' => 'Wie viele automatische Backups behalten (ältere werden gelöscht)', 'default' => '4',
                'options' => ['2' => '2 (zwei Wochen)', '4' => '4 (ein Monat)', '8' => '8 (zwei Monate)', '12' => '12 (drei Monate)']],
        ]],
    ];
}

/** Alle Einstellungen (Standardwerte + gespeicherte Werte) */
function settings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $cache = [];
    foreach (settings_schema() as $g) {
        foreach ($g['fields'] as $f) {
            if (!in_array($f['type'], ['heading', 'note'], true)) {
                $cache[$f['key']] = $f['default'];
            }
        }
    }
    if (function_exists('db_ok') && db_ok()) {
        try {
            $saved = json_decode((string) setting_get('site'), true);
            if (is_array($saved)) {
                // ältere Einstellung „Kamera an/aus“ → neues Motiv-Feld
                if (array_key_exists('camera', $saved) && !array_key_exists('bgModel', $saved)) {
                    $saved['bgModel'] = $saved['camera'] ? 'camera' : 'none';
                }
                $cache = array_merge($cache, array_intersect_key($saved, $cache));
            }
        } catch (Throwable $e) {
            error_log('SimplePage Einstellungen: ' . $e->getMessage());
        }
    }
    $cache['siteUrl'] = site_url_clean((string) $cache['siteUrl']);   // gespeichertes „www.<domain>“ gilt als „<domain>“, wenn SITE_URL ohne www ist (auch im Formular)
    return $cache;
}

function cfg(string $key)
{
    // Überlagerung für einen Abschnitt des Seitenaufbaus (z. B. eigene Muster-Einstellungen einer Seite, page_start)
    $o = $GLOBALS['SP_CFG_OVR'] ?? null;
    if (is_array($o) && array_key_exists($key, $o)) return $o[$key];
    return settings()[$key] ?? null;
}

/** Einstellungen prüfen und speichern; gibt die gespeicherten Werte zurück */
function settings_save(array $in, ?array $groups = null): array   // $groups: nur diese Gruppen übernehmen (null = alle)
{
    $out = settings(true);
    foreach (settings_schema() as $gk => $g) {
        if ($groups !== null && !in_array($gk, $groups, true)) {
            continue;
        }
        foreach ($g['fields'] as $f) {
            if (in_array($f['type'], ['heading', 'note'], true) || !array_key_exists($f['key'], $in)) {
                continue;
            }
            $v = $in[$f['key']];
            switch ($f['type']) {
                case 'color':
                    $out[$f['key']] = preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtolower((string) $v) : $f['default'];
                    break;
                case 'code':
                    $out[$f['key']] = mb_substr(str_replace("\r", '', strip_tags((string) $v)), 0, 5000);
                    break;
                case 'audio':   // Musikdatei: nur aus uploads/audio/ (Upload in der Verwaltung) und nur, wenn sie existiert
                    $out[$f['key']] = bgm_file_ok((string) $v) ? (string) $v : '';
                    break;
                case 'svg':   // SVG-Quelle (Logo-Editor): nur gezeichnete Formen, keine Skripte, Ereignisse oder fremde Verweise
                    $out[$f['key']] = svg_clean((string) (is_scalar($v) ? $v : ''));
                    break;
                default:
                    $out[$f['key']] = pb_clean_field($f, $v);
            }
        }
    }
    if (array_key_exists('bgmFile', $in)) {
        bgm_cleanup((string) $out['bgmFile']);   // ersetzte/nie gespeicherte Musikdateien entfernen
    }
    if (array_key_exists('brandLogo', $in)) {   // Firmenlogo: Fassungen erzeugen bzw. entfernen (inc/brand.php)
        require_once ROOT . '/inc/brand.php';
        if (!brand_build((string) $out['brandLogo'])) {
            $out['brandLogo'] = '';   // Bild nicht lesbar → beim Standard-Logo bleiben
            brand_clear();
        }
    }
    if ($out['mailTo'] !== '' && !filter_var($out['mailTo'], FILTER_VALIDATE_EMAIL)) {
        $out['mailTo'] = '';   // ungültige Adresse nicht speichern
    }
    $out['siteUrl'] = preg_match('~^https?://[^/\s]+~i', $out['siteUrl']) ? site_url_clean($out['siteUrl']) : SITE_URL;
    setting_set('site', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $fresh = settings(true);
    require_once ROOT . '/inc/imgguard.php';
    img_guard_write($fresh);   // Bildschutz: Schalter + öffentliche Bilder für img.php (ohne Datenbank lesbar)
    return $fresh;
}

/** SVG-Quelltext für den Logo-Editor bereinigen ('' = ungültig/leer). Max. 200 KB; entfernt Skripte, foreignObject,
 *  on…-Attribute sowie Verweise nach außen (href nur auf #id oder eingebettete Rasterbilder). Angezeigt wird die Quelle nur
 *  als <img> (Blob) in der Verwaltung – die Bereinigung ist eine zusätzliche Sicherung. */
function svg_clean(string $s): string
{
    $s = trim(str_replace("\r", '', $s));
    if ($s === '' || strlen($s) > 200_000) {
        return '';
    }
    $s = preg_replace('~<!DOCTYPE[^>]*>|<\?(?!xml\s)[^>]*\?>~i', '', $s) ?? '';
    $s = preg_replace('~<(script|foreignObject|iframe|object|embed|audio|video)\b.*?</\1\s*>|<(script|foreignObject|iframe|object|embed|audio|video)\b[^>]*/?>~is', '', $s) ?? '';
    $s = preg_replace('~\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $s) ?? '';
    $s = preg_replace_callback('~\s(?:xlink:)?href\s*=\s*("[^"]*"|\'[^\']*\')~i', function ($m) {
        $u = trim(substr($m[1], 1, -1));
        return preg_match('~^(#[\w.:-]+|data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=\s]+)$~i', $u) ? $m[0] : '';
    }, $s) ?? '';
    $s = preg_replace('~(javascript|vbscript):~i', '', $s) ?? '';
    return preg_match('~^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<svg[\s>]~is', $s) ? $s : '';
}

/** Erstes vorhandene Bild aus einer Liste (Pfade relativ zum Website-Ordner) – fehlt eine Standard-Datei
 *  (z. B. images/og-image.jpg), wird die nächste genommen statt einer toten Adresse. '' = keines vorhanden */
function site_image(array $candidates): string
{
    foreach ($candidates as $c) {
        if (is_file(ROOT . '/' . $c)) {
            return $c;
        }
    }
    return '';
}

/** Name der Website (Einstellungen → Allgemein, sonst SITE_NAME aus der .env) */
/** Zwei Buchstaben für Favicon & Co. aus dem Website-Namen („Simple Page“ → „SP“, „Studio“ → „ST“) */
function site_initials(): string
{
    $w = preg_split('/[^\p{L}\p{N}]+/u', site_name(), -1, PREG_SPLIT_NO_EMPTY) ?: ['SP'];
    if (count($w) === 1 && preg_match_all('/\p{Lu}/u', $w[0], $m) >= 2) {   // „SimplePage“ → „SP“
        return mb_substr(implode('', $m[0]), 0, 2);
    }
    return mb_strtoupper(count($w) > 1 ? mb_substr($w[0], 0, 1) . mb_substr($w[1], 0, 1) : mb_substr($w[0], 0, 2));
}

function site_name(): string
{
    $n = function_exists('cfg') ? trim((string) cfg('siteName')) : '';
    return $n !== '' ? $n : SITE_NAME;
}

/** Live-Adresse ohne / am Ende */
function site_url(): string
{
    return site_url_clean((string) cfg('siteUrl'));
}

/** Adresse vereinheitlichen: ohne / am Ende; ist SITE_URL ohne „www.“ eingerichtet, wird eine www-Adresse angeglichen (Zertifikat oft nur ohne www –
 *  eine früher gespeicherte www-Adresse würde sonst in Sitemap, robots.txt und Canonical landen und dort Zertifikatsfehler auslösen) */
function site_url_clean(string $u): string
{
    $u = rtrim(trim($u), '/');
    $host = (string) parse_url(SITE_URL, PHP_URL_HOST);
    if ($u === '') {
        return SITE_URL;
    }
    return preg_replace('~^(https?://)www\.' . preg_quote($host, '~') . '(?=$|[/:])~i', 'https://' . $host, $u);
}

/* ---------------------------------------------------------------------
   Akzentfarbe → CSS-Variablen (Schrift darauf, lesbare Akzent-Schrift)
   --------------------------------------------------------------------- */
function hex_rgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function rel_lum(array $c): float
{
    $l = array_map(function ($v) {
        $v /= 255;
        return $v <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
    }, $c);
    return .2126 * $l[0] + .7152 * $l[1] + .0722 * $l[2];
}

function contrast(array $a, array $b): float
{
    [$x, $y] = [rel_lum($a), rel_lum($b)];
    return (max($x, $y) + .05) / (min($x, $y) + .05);
}

/** Farbe so lange abdunkeln/aufhellen, bis sie auf $bg lesbar ist (Kontrast ≥ 4.5) */
function readable_on(array $c, array $bg): array
{
    $toward = rel_lum($bg) > .5 ? [0, 0, 0] : [255, 255, 255];
    for ($i = 0; $i < 20 && contrast($c, $bg) < 4.5; $i++) {
        foreach ($c as $k => $v) {
            $c[$k] = (int) round($v + ($toward[$k] - $v) * .12);
        }
    }
    return $c;
}

function accent_css(?string $hex = null): string   // $hex: z. B. ungespeicherte Farbe für die Vorschau
{
    $rgb = hex_rgb($hex !== null && preg_match('/^#[0-9a-f]{6}$/i', $hex) ? $hex : (string) cfg('accent'));
    $on = contrast($rgb, [19, 20, 23]) >= contrast($rgb, [255, 255, 255]) ? '#131417' : '#ffffff';
    $inkLight = readable_on($rgb, [251, 251, 252]);
    $inkDark  = readable_on($rgb, [23, 25, 29]);
    return ':root{--sp-accent-rgb:' . implode(' ', $rgb) . ';--sp-on-accent:' . $on . ';--sp-accent-ink:rgb(' . implode(' ', $inkLight) . ');--sp-accent-ink-dark:rgb(' . implode(' ', $inkDark) . ')}'
        . 'html.dark{--sp-accent-ink:rgb(' . implode(' ', $inkDark) . ')}';
}

/* ---------------------------------------------------------------------
   Hintergrundmusik (Einstellungen → Musik): Datei in uploads/audio/, Wiedergabe über assets/js/audio.js
   --------------------------------------------------------------------- */
const BGM_DIR = ROOT . '/uploads/audio';
const BGM_EXT = ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav'];
const BGM_MAX = 20 * 1024 * 1024;

/** Gültige Musikdatei? (uploads/audio/<name>.<endung>, vorhanden) */
function bgm_file_ok(string $p): bool
{
    return (bool) preg_match('~^uploads/audio/[A-Za-z0-9._-]+\.(' . implode('|', BGM_EXT) . ')$~i', $p) && !str_contains($p, '..') && is_file(ROOT . '/' . $p);
}

/** Musikdateien löschen, die nicht (mehr) eingestellt sind – nur ältere als 1 Std. (ein gerade hochgeladener Titel, der noch
 *  nicht gespeichert wurde, bleibt so lange liegen) */
function bgm_cleanup(string $keep): void
{
    foreach (glob(BGM_DIR . '/*') ?: [] as $f) {
        if (is_file($f) && 'uploads/audio/' . basename($f) !== $keep && filemtime($f) < time() - 3600) {
            @unlink($f);
        }
    }
}

/** Hintergrundmusik: unsichtbares Element + Skript ('' = aus). Kein Schalter für Besucher – an/aus nur in der Verwaltung. */
function bgm_tag(): string
{
    if (!cfg('bgmOn') || !bgm_file_ok((string) cfg('bgmFile')) || !empty($GLOBALS['PB_PREVIEW'])) {
        return '';
    }
    $vol = max(5, min(100, (int) cfg('bgmVolume'))) / 100;
    return '<div hidden data-bgm data-src="' . e(asset((string) cfg('bgmFile'))) . '" data-vol="' . $vol . '" data-mobile="' . (cfg('bgmMobile') ? '1' : '0') . '"></div>'
        . '<script src="' . e(asset('assets/js/audio.js')) . '" defer></script>';
}

/** <link>-Tag fürs Favicon: eigene Datei images/favicon.ico (mit Cache-Version), sonst die Initialen der Website in Akzentfarbe */
function favicon_tag(): string
{
    // Apple-Symbol (iPhone/iPad: Home-Bildschirm, Link-Vorschau, Safari-Favoriten) – 180 × 180 px, siehe auch .htaccess
    $apple = is_file(ROOT . '/images/apple-touch-icon.png') ? '<link rel="apple-touch-icon" sizes="180x180" href="' . e(asset('images/apple-touch-icon.png')) . '">' : '';
    if (is_file(ROOT . '/images/favicon.ico')) {
        return '<link rel="icon" type="image/x-icon" sizes="any" href="' . e(asset('images/favicon.ico')) . '">' . $apple;
    }
    return '<link rel="icon" type="image/svg+xml" href="' . e(favicon_uri()) . '">' . $apple;
}

/** Ersatz-Favicon in Akzentfarbe (als data-URI), wenn images/favicon.ico fehlt */
function favicon_uri(): string
{
    $rgb = hex_rgb((string) cfg('accent'));
    $on = contrast($rgb, [19, 20, 23]) >= contrast($rgb, [255, 255, 255]) ? '#131417' : '#ffffff';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="16" fill="#17181b"/>'
        . '<rect x="10" y="10" width="44" height="44" rx="11" fill="' . cfg('accent') . '"/>'
        . '<text x="32" y="41" font-family="Bahnschrift,Segoe UI,Arial,sans-serif" font-size="24" font-weight="700" text-anchor="middle" fill="' . $on . '">' . htmlspecialchars(site_initials(), ENT_XML1) . '</text></svg>';
    return 'data:image/svg+xml,' . rawurlencode($svg);
}

/* ---------------------------------------------------------------------
   robots.txt
   --------------------------------------------------------------------- */
function robots_txt(): string
{
    if (cfg('robotsMode') === 'custom') {
        return rtrim((string) cfg('robotsCustom')) . "\n";
    }
    $base = rtrim((string) (parse_url(site_url(), PHP_URL_PATH) ?? ''), '/');
    $lines = ['# robots.txt – erzeugt von SimplePage', '', 'User-agent: *'];
    if (cfg('noindex')) {
        $lines[] = 'Disallow: /';
    } else {
        $lines[] = 'Disallow: ' . $base . '/verwaltung/';
        $lines[] = 'Disallow: ' . $base . '/pagebuilder/';
        $lines[] = 'Disallow: ' . $base . '/install/';
        $lines[] = 'Allow: /';
    }
    if (cfg('robotsAi')) {
        foreach (['GPTBot', 'ChatGPT-User', 'CCBot', 'Google-Extended', 'anthropic-ai', 'ClaudeBot', 'PerplexityBot', 'Bytespider'] as $bot) {
            $lines[] = '';
            $lines[] = 'User-agent: ' . $bot;
            $lines[] = 'Disallow: /';
        }
    }
    if (trim((string) cfg('robotsExtra')) !== '') {
        $lines[] = '';
        $lines[] = trim((string) cfg('robotsExtra'));
    }
    if (!cfg('noindex')) {
        $lines[] = '';
        $lines[] = 'Sitemap: ' . site_url() . '/sitemap.xml';
    }
    return implode("\n", $lines) . "\n";
}

/* ---------------------------------------------------------------------
   sitemap.xml
   --------------------------------------------------------------------- */
/**
 * robots.txt und sitemap.xml zusätzlich als echte Dateien in den Webordner schreiben
 * (nach jeder Änderung in Verwaltung/Pagebuilder). Ausgeliefert wird trotzdem immer die
 * aktuelle Fassung über den Router (.htaccess) – die Dateien sind eine Kopie zum Ansehen,
 * z. B. im Editor oder per FTP, und ein Rückfall, falls mod_rewrite einmal fehlt.
 * Fehlen Schreibrechte, passiert einfach nichts.
 */
/** Apache-Fehlerseiten (ErrorDocument) in .htaccess mit dem richtigen Pfad eintragen – im Unterordner (lokal)
 *  wie im Root (online). Nur der markierte Block wird ersetzt; ohne Schreibrechte bleibt alles, wie es ist. */
function error_docs_sync(): void
{
    $file = ROOT . '/.htaccess';
    $ht = is_file($file) ? (string) @file_get_contents($file) : '';
    if ($ht === '') {
        return;
    }
    $block = "# BEGIN SP-ERRORDOCS (automatisch erzeugt – Fehlerseiten aus error/, Pfad passt sich dem Ordner an)\n";
    foreach ([400, 401, 403, 404, 405, 408, 410, 429, 500, 502, 503, 504] as $code) {
        if (is_file(ROOT . '/error/' . $code . '.php')) {
            $block .= 'ErrorDocument ' . $code . ' ' . url('error/' . $code . '.php') . "\n";
        }
    }
    $block .= "# END SP-ERRORDOCS\n";
    $new = preg_match('/# BEGIN SP-ERRORDOCS.*?# END SP-ERRORDOCS\n?/s', $ht)
        ? preg_replace('/# BEGIN SP-ERRORDOCS.*?# END SP-ERRORDOCS\n?/s', str_replace('$', '\$', $block), $ht)
        : rtrim($ht) . "\n\n" . $block;
    if ($new !== $ht) {
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $new, LOCK_EX) !== false) {
            @rename($tmp, $file) || @unlink($tmp);
        }
    }
}

function seo_files_write(): void
{
    try {
        settings(true);
        if (function_exists('content_from_db')) {
            content_from_db();          // Blogbeiträge frisch aus der Datenbank
        }
        if (function_exists('pb_published')) {
            pb_published(true);         // Seitenliste frisch (nicht aus dem Zwischenspeicher)
        }
        error_docs_sync();
        foreach (['robots.txt' => robots_txt(), 'sitemap.xml' => sitemap_xml()] as $file => $content) {
            $path = ROOT . '/' . $file;
            if (is_file($path) && (string) @file_get_contents($path) === $content) {
                continue;
            }
            $tmp = $path . '.tmp';
            if (@file_put_contents($tmp, $content, LOCK_EX) !== false) {
                @rename($tmp, $path) || @unlink($tmp);
            }
        }
    } catch (Throwable $e) {
        error_log('SimplePage robots/sitemap schreiben: ' . $e->getMessage());
    }
}

/** Zeitpunkt im W3C-Format für <lastmod> (2026-11-16T01:20:33+01:00) */
function sitemap_time(string $t): ?string
{
    $ts = strtotime($t);
    return $ts ? date('c', $ts) : null;
}

/** Privat: Verwaltung, Pagebuilder, Einrichtung, storage – gehört nie in die Sitemap */
function sitemap_private(string $u): bool
{
    return (bool) preg_match('~(^|/)(verwaltung|pagebuilder|install|storage)(/|$|\?)~i', $u);
}

/** Alle Einträge: [['loc' => …, 'lastmod' => …|null, 'images' => [...]], …] */
function sitemap_entries(): array
{
    if (cfg('noindex')) {
        return [];
    }
    $exclude = array_filter(array_map(fn($l) => trim(trim($l), '/'), explode("\n", (string) cfg('smExclude'))), fn($l) => $l !== '');
    $out = [];
    $add = function (string $route, ?string $lastmod = null, array $images = []) use (&$out, $exclude) {
        if (in_array($route, $exclude, true) || sitemap_private($route)) {
            return;
        }
        // Bilder aus privaten Bereichen (z. B. ein Fileserver-Freigabelink als Bildadresse) nie veröffentlichen
        $images = array_values(array_filter($images, fn($i) => !sitemap_private((string) $i)));
        $out[] = ['loc' => site_url() . '/' . $route, 'lastmod' => $lastmod, 'images' => cfg('smImages') ? $images : []];
    };
    $newestPost = '';
    foreach ($GLOBALS['POSTS'] ?? [] as $p) {
        $newestPost = max($newestPost, $p['published']);
    }
    $pressImages = [];
    foreach ($GLOBALS['PRESS'] ?? [] as $p) {
        foreach ($p['images'] as $i) {
            $pressImages[] = img($i);
        }
    }

    if (function_exists('pb_pages_live') && pb_pages_live()) {
        // Alle veröffentlichten Seiten aus dem Pagebuilder (ohne „nicht indexieren“)
        if (cfg('smPages')) {
            foreach (pb_published() as $meta) {
                // passwortgeschützt → nicht in die Sitemap
                if ($meta['noindex'] || ($meta['passHash'] ?? '') !== '') {
                    continue;
                }
                if (str_starts_with($meta['slug'], 'blog/') && post_get(substr($meta['slug'], 5), true)) {
                    continue;   // Beitragsseite aus Bausteinen: steht schon über den Blogbeitrag in der Sitemap (bzw. ist noch nicht veröffentlicht)
                }
                $page = pb_load($meta['slug']);
                $imgs = [];
                // genaue Zeit (W3C), damit Google auch mehrere Änderungen am selben Tag erkennt
                $mod = sitemap_time((string) $meta['updated']);
                // Bausteine in Gruppen („Nebeneinander“ → Bausteine) mitzählen (z. B. Bilder)
                $flat = [];
                foreach ($page['blocks'] ?? [] as $b) {
                    $flat[] = $b;
                    if (($b['type'] ?? '') === 'row' && ($b['data']['mode'] ?? '') === 'blocks' && empty($b['hidden'])) {
                        foreach ((array) ($b['data']['blocks'] ?? []) as $c) $flat[] = $c;
                    }
                }
                foreach ($flat as $b) {
                    if (!empty($b['hidden'])) {
                        continue;
                    }
                    $d = $b['data'];
                    if ($b['type'] === 'content' && ($d['source'] ?? '') === 'press') {
                        $imgs = array_merge($imgs, $pressImages);
                    }
                    if ($b['type'] === 'content' && ($d['source'] ?? '') === 'blog' && $newestPost > $mod) {
                        $mod = $newestPost;
                    }
                    foreach (['image'] as $k) {
                        if (!empty($d[$k]) && $b['type'] !== 'hero') {
                            $imgs[] = pb_src($d[$k]);
                        }
                    }
                    foreach ($d['images'] ?? [] as $im) {
                        if (!empty($im['image'])) {
                            $imgs[] = pb_src($im['image']);
                        }
                    }
                }
                $add(pb_route($meta['slug']), $mod, array_values(array_unique($imgs)));
            }
        }
    } else {
        // Rückfall ohne Datenbank: die alten festen Seiten
        foreach (FIXED_PAGES as $route => $_) {
            $add($route, $route === 'blog' ? ($newestPost ?: null) : null, $route === 'pressefotos' ? $pressImages : []);
        }
    }
    if (cfg('smPosts')) {
        foreach ($GLOBALS['POSTS'] ?? [] as $slug => $p) {
            $add('blog/' . $slug, $p['published'], array_map('img', $p['images']));
        }
        // eigene Inhaltsarten: Übersicht + veröffentlichte Einträge (gleicher Schalter wie Blogbeiträge)
        if (function_exists('custom_collections') && function_exists('pb_pages_live') && pb_pages_live()) {
            foreach (custom_collections() as $cc) {
                $list = array_filter(entries($cc['key']), fn($e) => ($e['data']['slug'] ?? '') !== '');
                $newest = $list ? max(array_map(fn($e) => (string) ($e['data']['date'] ?? ''), $list)) : null;
                $add($cc['base'], $newest ?: null);
                foreach ($list as $e) {
                    $d = $e['data'];
                    $imgs = array_values(array_filter(array_merge([$d['cover'] ?? ''], array_column($d['images'] ?? [], 'image'))));
                    $add($cc['base'] . '/' . $d['slug'], ($d['date'] ?? '') ?: null, array_map('img', array_unique($imgs)));
                }
            }
        }
    }
    return $out;
}

function sitemap_xml(): string
{
    $x = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $abs = function (string $u) {   // relative Bild-Adressen absolut machen
        return preg_match('~^https?://~', $u) ? $u : site_url() . '/' . ltrim(preg_replace('~^' . preg_quote(url(''), '~') . '~', '', $u), '/');
    };
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
    foreach (sitemap_entries() as $e) {
        $xml .= "  <url>\n    <loc>" . $x($e['loc']) . "</loc>\n";
        if ($e['lastmod']) {
            $xml .= '    <lastmod>' . $x($e['lastmod']) . "</lastmod>\n";
        }
        foreach (array_slice($e['images'], 0, 50) as $i) {
            $xml .= '    <image:image><image:loc>' . $x($abs($i)) . "</image:loc></image:image>\n";
        }
        $xml .= "  </url>\n";
    }
    return $xml . "</urlset>\n";
}

/** JSON-LD: Organisation mit Logo und Instagram */
function jsonld(): string
{
    if (!cfg('jsonld')) {
        return '';
    }
    $data = [
        '@context' => 'https://schema.org', '@type' => 'Organization',
        'name' => cfg('siteName'), 'url' => site_url() . '/', 'logo' => site_url() . '/' . brand_logo('tile'),
        'slogan' => cfg('tagline'), 'email' => cfg('mailTo'), 'sameAs' => array_values(array_filter([cfg('instagram')])),
    ];
    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
}
