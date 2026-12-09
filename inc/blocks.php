<?php
/* =====================================================================
   SimplePage – Pagebuilder-Bausteine
   Eine Definition für alles: Der Editor baut seine Formulare aus BLOCKS,
   der Server prüft Eingaben damit (pb_clean_block) und die Website
   zeichnet die Bausteine mit pb_render_block().

   Feldtypen: text, textarea (einfache Formatierung), url, image, select,
              icon, checkbox, list (Unterfelder)
   ===================================================================== */
declare(strict_types=1);

const PB_COLUMNS = ['2' => '2 Spalten', '3' => '3 Spalten', '4' => '4 Spalten'];

/* Raster-Bausteine „Nebeneinander“ (1 Zeile) und „Raster“ (2 Zeilen), je 2–4 Spalten: jedes Feld ist Bild, Text oder beides */
const PB_GRID_CELL = [
    ['key' => 'kind',     'type' => 'select',   'label' => 'Inhalt des Feldes', 'default' => 'image', 'options' => ['image' => 'Bild', 'text' => 'Text', 'both' => 'Bild + Text']],
    ['key' => 'image',    'type' => 'image',    'label' => 'Bild', 'default' => '', 'showIf' => ['kind', '!text']],
    ['key' => 'alt',      'type' => 'text',     'label' => 'Bildbeschreibung (für Suchmaschinen und Screenreader)', 'default' => '', 'showIf' => ['kind', '!text']],
    ['key' => 'title',    'type' => 'text',     'label' => 'Überschrift', 'default' => '', 'showIf' => ['kind', '!image']],
    ['key' => 'text',     'type' => 'textarea', 'label' => 'Text', 'default' => '', 'showIf' => ['kind', '!image']],
    ['key' => 'url',      'type' => 'url',      'label' => 'Link (optional – bei reinem Bild wird das ganze Bild klickbar)', 'default' => ''],
    ['key' => 'urlLabel', 'type' => 'text',     'label' => 'Link – Beschriftung', 'default' => 'Mehr erfahren', 'showIf' => ['kind', '!image']],
];
const PB_GRID_OPTIONS = [
    ['key' => 'ratio',  'type' => 'select', 'label' => 'Bildformat', 'default' => '4x3',
        'options' => ['auto' => 'Original (Bilder in eigener Höhe)', '1x1' => 'Quadrat (1:1)', '4x3' => '4:3', '3x2' => 'Foto (3:2)', '16x9' => 'Breit (16:9)', '4x5' => 'Hochformat (4:5)']],
    ['key' => 'style',  'type' => 'select', 'label' => 'Felder', 'default' => 'card', 'options' => ['card' => 'Als Kacheln (mit Hintergrund)', 'plain' => 'Ohne Rahmen']],
    ['key' => 'gap',    'type' => 'select', 'label' => 'Abstand zwischen den Feldern', 'default' => 'm', 'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
    ['key' => 'credit', 'type' => 'text',   'label' => 'Bildnachweis', 'default' => CREDIT_E5],
];

/* „Nebeneinander“ als Gruppe: echte Bausteine nebeneinander (je Baustein eine Spalte, höchstens 4).
   Erlaubt sind Bausteine, die in eine Spalte passen – keine Raster/Gruppen (keine Verschachtelung), keine bildschirmfüllenden
   Scroll-Bausteine, keine Formulare/Pop-ups (die werden vor der Ausgabe auf oberster Ebene verarbeitet). */
const PB_GROUP_TYPES = ['text', 'heading', 'quote', 'image', 'video', 'split', 'buttons', 'cta', 'notice', 'counter', 'countdown',
    'social', 'loupe', 'live', 'polaroid', 'steps', 'faq', 'table', 'map', 'logos', 'beforeafter', 'slider', 'spacer', 'empty', 'wave'];
// Bild-Bausteine: in der Gruppe randlos über die ganze Spaltenhöhe
const PB_GROUP_MEDIA = ['image', 'video', 'loupe'];
// Spaltenbreite je Baustein (Anteil der Zeile; auto = teilt sich den Rest)
const PB_GROUP_W = ['auto' => 0, '25' => .25, '33' => 1 / 3, '50' => .5, '67' => 2 / 3, '75' => .75];

const BLOCKS = [
    'hero' => [
        'label' => 'Titelbereich', 'icon' => 'home', 'desc' => 'Großer Einstieg mit Titel, Text, Buttons und Logo',
        'fields' => [
            ['key' => 'tag',        'type' => 'text',     'label' => 'Kennung (kleiner schwarzer Tab)', 'default' => 'NEU'],
            ['key' => 'title',      'type' => 'text',     'label' => 'Titel', 'default' => 'Neuer Titel'],
            ['key' => 'accent',     'type' => 'text',     'label' => 'Zweite Titelzeile (orange)', 'default' => ''],
            ['key' => 'text',       'type' => 'textarea', 'label' => 'Text', 'default' => 'Ein kurzer Einleitungstext.'],
            ['key' => 'btn1_label', 'type' => 'text',     'label' => 'Button 1 – Beschriftung', 'default' => 'Kontakt aufnehmen'],
            ['key' => 'btn1_url',   'type' => 'url',      'label' => 'Button 1 – Ziel', 'default' => 'kontakt'],
            ['key' => 'btn2_label', 'type' => 'text',     'label' => 'Button 2 – Beschriftung', 'default' => ''],
            ['key' => 'btn2_url',   'type' => 'url',      'label' => 'Button 2 – Ziel', 'default' => ''],
            ['key' => 'ring',       'type' => 'checkbox', 'label' => 'Rechte Seite anzeigen (Logo bzw. Hintergrund-Animation)', 'default' => true, 'main' => true],
            ['key' => 'rings',      'type' => 'checkbox', 'label' => 'Ringe anzeigen (aus = nichts liegt über Logo oder Hintergrundbild)', 'default' => true, 'main' => true, 'showIf' => ['ring', true]],
            ['key' => 'image',      'type' => 'image',    'label' => 'Logo / Bild rechts (leer = kein Logo, nur Hintergrund-Animation)', 'default' => '', 'showIf' => ['ring', true]],
            ['key' => 'stats',      'type' => 'checkbox', 'label' => 'Zahlen anzeigen (Presseeinsätze, Geräte, Blogbeiträge)', 'default' => false],
        ],
    ],
    'content' => [
        'label' => 'Website-Inhalte', 'icon' => 'bolt', 'desc' => 'Blog, Pressefotos, Equipment, Aktivitäten, Instagram oder Marken aus der Verwaltung',
        'fields' => [
            ['key' => 'source',    'type' => 'select',   'label' => 'Was soll angezeigt werden?', 'default' => 'activities', 'options' => SECTION_SOURCES],
            ['key' => 'kicker',    'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',     'type' => 'text',     'label' => 'Überschrift', 'default' => ''],
            ['key' => 'text',      'type' => 'textarea', 'label' => 'Text (bei Pressefotos: Lizenz-Hinweis)', 'default' => ''],
            ['key' => 'btn_label', 'type' => 'text',     'label' => 'Button rechts – Beschriftung (optional)', 'default' => ''],
            ['key' => 'btn_url',   'type' => 'url',      'label' => 'Button rechts – Ziel', 'default' => ''],
            ['key' => 'limit',     'type' => 'select',   'label' => 'Anzahl', 'default' => '0', 'showIf' => ['source', '!equipment'], 'options' => ['0' => 'Alle', '2' => '2', '3' => '3', '4' => '4', '6' => '6', '8' => '8', '12' => '12']],
        ],
    ],
    'contact' => [
        'label' => 'Kontaktformular', 'icon' => 'mail', 'desc' => 'Mehrstufiges Formular – Nachrichten gehen an die E-Mail aus den Einstellungen',
        'fields' => [
            ['key' => 'title',      'type' => 'text',     'label' => 'Überschrift', 'default' => 'Nachricht senden'],
            ['key' => 'intro',      'type' => 'textarea', 'label' => 'Einleitung (optional)', 'default' => ''],
            ['key' => 'categories', 'type' => 'list',     'label' => 'Kategorien zur Auswahl', 'item' => 'Kategorie', 'max' => 8, 'fields' => [
                ['key' => 'name', 'type' => 'text', 'label' => 'Name', 'default' => 'Neue Kategorie'],
                ['key' => 'hint', 'type' => 'text', 'label' => 'Kurzbeschreibung', 'default' => ''],
                ['key' => 'icon', 'type' => 'icon', 'label' => 'Symbol', 'default' => 'mail'],
            ]],
            ['key' => 'aside',      'type' => 'checkbox', 'label' => 'Kasten „So erreichst du uns“ daneben anzeigen', 'default' => true, 'main' => true],
            ['key' => 'place',      'type' => 'text',     'label' => 'Standort im Kasten', 'default' => '', 'showIf' => ['aside', true]],
        ],
    ],
    'text' => [
        'label' => 'Text', 'icon' => 'text', 'desc' => 'Überschrift und Fließtext mit einfacher Formatierung',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Überschrift'],
            ['key' => 'body',   'type' => 'textarea', 'label' => 'Text', 'default' => "Hier steht dein Text.\n\n**Fett**, *kursiv*, [Link](kontakt) und Listen mit „- “ am Zeilenanfang sind möglich."],
            ['key' => 'anchor', 'type' => 'text',     'label' => 'Sprungmarke (optional, z. B. ELS → Link /impressum#ELS)', 'default' => ''],
        ],
    ],
    'split' => [
        'label' => 'Text & Bild', 'icon' => 'split', 'desc' => 'Text und Bild nebeneinander – Bild links oder rechts',
        'fields' => [
            ['key' => 'kicker',    'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',     'type' => 'text',     'label' => 'Überschrift', 'default' => 'Überschrift'],
            ['key' => 'body',      'type' => 'textarea', 'label' => 'Text', 'default' => 'Hier steht dein Text neben dem Bild.'],
            ['key' => 'btn_label', 'type' => 'text',     'label' => 'Button – Beschriftung (optional)', 'default' => ''],
            ['key' => 'btn_url',   'type' => 'url',      'label' => 'Button – Ziel', 'default' => ''],
            ['key' => 'image',     'type' => 'image',    'label' => 'Bild', 'default' => ''],
            ['key' => 'alt',       'type' => 'text',     'label' => 'Bildbeschreibung (für Barrierefreiheit)', 'default' => ''],
            ['key' => 'credit',    'type' => 'text',     'label' => 'Bildnachweis', 'default' => CREDIT_E5],
            ['key' => 'side',      'type' => 'select',   'label' => 'Bild-Position', 'default' => 'right', 'options' => ['right' => 'Bild rechts', 'left' => 'Bild links']],
            ['key' => 'width',     'type' => 'select',   'label' => 'Bild-Breite', 'default' => '50', 'options' => ['40' => 'Schmal (40 %)', '50' => 'Halb (50 %)', '60' => 'Breit (60 %)']],
            ['key' => 'ratio',     'type' => 'select',   'label' => 'Bild-Format', 'default' => '4/3', 'options' => ['4/3' => 'Klassisch (4:3)', '1/1' => 'Quadrat', '3/4' => 'Hochformat (3:4)', '16/9' => 'Breit (16:9)', 'auto' => 'Original']],
            ['key' => 'fit',       'type' => 'select',   'label' => 'Darstellung', 'default' => 'cover', 'showIf' => ['ratio', '!auto'], 'options' => ['cover' => 'Fläche füllen', 'contain' => 'Ganz zeigen (für Logos)']],
            ['key' => 'valign',    'type' => 'select',   'label' => 'Text vertikal', 'default' => 'center', 'options' => ['center' => 'Mittig zum Bild', 'start' => 'Oben']],
            // Größe des Bildes innerhalb seiner Spalte (zentriert) und Höchsthöhe – wie beim Baustein „Bild“
            ['key' => 'size',      'type' => 'select',   'label' => 'Bildgröße', 'default' => '100', 'options' => ['100' => '100 %', '85' => '85 %', '70' => '70 %', '55' => '55 %', '40' => '40 %']],
            ['key' => 'focus',     'type' => 'select',   'label' => 'Bildausschnitt (wirkt nicht beim Format „Original“)', 'default' => '50', 'showIf' => ['fit', 'cover'], 'options' => ['0' => 'Oben', '25' => 'Oberes Drittel', '50' => 'Mitte', '75' => 'Unteres Drittel', '100' => 'Unten']],
            ['key' => 'maxh',      'type' => 'number',   'label' => 'Maximale Bildhöhe in px (leer = keine Grenze)', 'default' => '', 'min' => 120, 'max' => 2000],
        ],
    ],
    // Text & Video: wie „Text & Bild“, rechts/links ein Video (YouTube, Vimeo, MP4 – lädt erst nach Klick, siehe pb_video_embed)
    'splitvideo' => [
        'label' => 'Text & Video', 'icon' => 'video', 'desc' => 'Text und Video nebeneinander – Video links oder rechts, lädt erst nach Klick',
        'fields' => [
            ['key' => 'kicker',    'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',     'type' => 'text',     'label' => 'Überschrift', 'default' => 'Überschrift'],
            ['key' => 'body',      'type' => 'textarea', 'label' => 'Text', 'default' => 'Hier steht dein Text neben dem Video.'],
            ['key' => 'btn_label', 'type' => 'text',     'label' => 'Button – Beschriftung (optional)', 'default' => ''],
            ['key' => 'btn_url',   'type' => 'url',      'label' => 'Button – Ziel', 'default' => ''],
            ['key' => 'url',       'type' => 'url',      'label' => 'Video-Link (YouTube, Vimeo oder https://…/video.mp4)', 'default' => ''],
            ['key' => 'poster',    'type' => 'image',    'label' => 'Vorschaubild (empfohlen)', 'default' => ''],
            ['key' => 'ratio',     'type' => 'select',   'label' => 'Video-Format', 'default' => '16x9', 'options' => ['16x9' => '16:9 (Querformat)', '4x3' => '4:3', '1x1' => '1:1 (quadratisch)', '9x16' => '9:16 (Hochformat, Reels)']],
            ['key' => 'loop',      'type' => 'checkbox', 'label' => 'Nur MP4: stumm in Endlosschleife abspielen', 'default' => false],
            ['key' => 'caption',   'type' => 'text',     'label' => 'Bildunterschrift (unter dem Video)', 'default' => ''],
            ['key' => 'side',      'type' => 'select',   'label' => 'Video-Position', 'default' => 'right', 'options' => ['right' => 'Video rechts', 'left' => 'Video links']],
            ['key' => 'width',     'type' => 'select',   'label' => 'Video-Breite', 'default' => '50', 'options' => ['40' => 'Schmal (40 %)', '50' => 'Halb (50 %)', '60' => 'Breit (60 %)']],
            ['key' => 'valign',    'type' => 'select',   'label' => 'Text vertikal', 'default' => 'center', 'options' => ['center' => 'Mittig zum Video', 'start' => 'Oben']],
        ],
    ],
    'image' => [
        'label' => 'Bild', 'icon' => 'image', 'desc' => 'Ein großes Bild mit Bildunterschrift',
        'fields' => [
            ['key' => 'image',   'type' => 'image',  'label' => 'Bild', 'default' => ''],
            ['key' => 'alt',     'type' => 'text',   'label' => 'Bildbeschreibung (für Barrierefreiheit)', 'default' => ''],
            ['key' => 'caption', 'type' => 'text',   'label' => 'Bildunterschrift', 'default' => ''],
            ['key' => 'credit',  'type' => 'text',   'label' => 'Bildnachweis', 'default' => CREDIT_E5],
            ['key' => 'ratio',   'type' => 'select', 'label' => 'Format', 'default' => '16/9', 'options' => ['16/9' => 'Breit (16:9)', '21/9' => 'Kino (21:9)', '4/3' => 'Klassisch (4:3)', '1/1' => 'Quadrat', 'auto' => 'Original']],
            ['key' => 'fit',     'type' => 'select', 'label' => 'Darstellung', 'default' => 'cover', 'showIf' => ['ratio', '!auto'], 'options' => ['cover' => 'Fläche füllen', 'contain' => 'Ganz zeigen (für Logos)']],
            // Größe: Breite des Bildes im Kasten, Ausrichtung, Ausschnitt beim Zuschneiden und Höchsthöhe (z. B. für Hochformat-Bilder)
            ['key' => 'size',    'type' => 'select', 'label' => 'Größe', 'default' => '100', 'options' => ['100' => 'Volle Breite', '75' => 'Groß (75 %)', '50' => 'Mittel (50 %)', '33' => 'Klein (33 %)']],
            ['key' => 'align',   'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'center', 'showIf' => ['size', ['75', '50', '33']], 'options' => ['left' => 'Links', 'center' => 'Mitte', 'right' => 'Rechts']],
            ['key' => 'focus',   'type' => 'select', 'label' => 'Bildausschnitt (wirkt nicht beim Format „Original“)', 'default' => '50', 'showIf' => ['fit', 'cover'], 'options' => ['0' => 'Oben', '25' => 'Oberes Drittel', '50' => 'Mitte', '75' => 'Unteres Drittel', '100' => 'Unten']],
            ['key' => 'maxh',    'type' => 'number', 'label' => 'Maximale Höhe in px (leer = keine Grenze)', 'default' => '', 'min' => 120, 'max' => 2000],
            // Maus-Effekt: 3D-Neigung (Design → Effekte für Inhalte) und leichter Zoom beim Überfahren – je Bild abschaltbar
            ['key' => 'hoverFx', 'type' => 'checkbox', 'label' => 'Maus-Effekt: Bild kippt beim Überfahren leicht in 3D und zoomt etwas heran (aus = Bild bleibt ruhig)', 'default' => true, 'main' => true],
        ],
    ],
    'gallery' => [
        'label' => 'Galerie', 'icon' => 'grid', 'desc' => 'Mehrere Bilder mit Großansicht beim Klick',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text', 'label' => 'Kleine Überzeile', 'default' => 'Galerie'],
            ['key' => 'title',  'type' => 'text', 'label' => 'Überschrift', 'default' => ''],
            ['key' => 'credit', 'type' => 'text', 'label' => 'Bildnachweis', 'default' => CREDIT_E5],
            // Layout: Raster schneidet auf 3:2 zu; Masonry und Reihen zeigen jedes Bild im eigenen Seitenverhältnis (Hochformat bleibt ganz)
            ['key' => 'layout',   'type' => 'select', 'label' => 'Layout', 'default' => 'grid', 'main' => true, 'options' => ['grid' => 'Raster (einheitlich 3:2)', 'masonry' => 'Masonry (Spalten, Originalformat)', 'rows' => 'Reihen (Originalformat, gleiche Höhe)']],
            // Eingeklappt starten – an/aus (Verhalten: assets/js/blocks.js → galfold); passt alles in eine Reihe, gibt es keinen Knopf.
            // In der Pagebuilder-Vorschau startet die Galerie immer offen (Bilder verschieben), auf der Website gilt diese Wahl.
            ['key' => 'fold', 'type' => 'select', 'label' => 'Galerie eingeklappt anzeigen', 'default' => 'peek', 'main' => true, 'options' => [
                'peek'  => 'An – erste Reihe, Rest per „Alle anzeigen“',
                'strip' => 'An – nur kleine Vorschaubilder',
                'open'  => 'Aus – alle Bilder sichtbar (Besucher können einklappen)',
                'off'   => 'Aus – alle Bilder sichtbar, ohne Einklapp-Knopf']],
            ['key' => 'captions', 'type' => 'select', 'label' => 'Bildunterschriften', 'default' => 'over', 'options' => ['over' => 'Im Bild (unten)', 'below' => 'Unter dem Bild', 'none' => 'Nicht anzeigen']],
            ['key' => 'images', 'type' => 'list', 'label' => 'Bilder', 'item' => 'Bild', 'max' => 60, 'fields' => [
                ['key' => 'image',   'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ['key' => 'caption', 'type' => 'text',  'label' => 'Bildunterschrift (optional)', 'default' => ''],
                ['key' => 'alt',     'type' => 'text',  'label' => 'Beschreibung für Google & Screenreader (leer = Bildunterschrift)', 'default' => ''],
            ]],
        ],
    ],
    'cards' => [
        'label' => 'Karten', 'icon' => 'layers', 'desc' => 'Bildkarten mit Titel, Text und Link',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => 'Unsere Themen'],
            ['key' => 'columns', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'options' => PB_COLUMNS],
            ['key' => 'items',   'type' => 'list',   'label' => 'Karten', 'item' => 'Karte', 'max' => 24, 'fields' => [
                ['key' => 'image', 'type' => 'image',    'label' => 'Bild', 'default' => ''],
                ['key' => 'logo',  'type' => 'checkbox', 'label' => 'Bild ist ein Logo (ganz zeigen)', 'default' => false],
                ['key' => 'meta',  'type' => 'text',     'label' => 'Kleine Zeile', 'default' => ''],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Titel'],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
                ['key' => 'url',   'type' => 'url',      'label' => 'Link (optional)', 'default' => ''],
            ]],
        ],
    ],
    'features' => [
        'label' => 'Merkmale', 'icon' => 'star', 'desc' => 'Kacheln mit Symbol, Titel und kurzem Text',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => 'Das bieten wir'],
            ['key' => 'columns', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'options' => PB_COLUMNS],
            ['key' => 'items',   'type' => 'list',   'label' => 'Kacheln', 'item' => 'Kachel', 'max' => 24, 'fields' => [
                ['key' => 'icon',  'type' => 'icon',     'label' => 'Symbol', 'default' => 'camera'],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Titel'],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
            ]],
        ],
    ],
    'cta' => [
        'label' => 'Aufruf', 'icon' => 'cursor', 'desc' => 'Hervorgehobener Kasten mit Button (z. B. „Jetzt anfragen“)',
        'fields' => [
            ['key' => 'kicker',    'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Interesse?'],
            ['key' => 'title',     'type' => 'text',     'label' => 'Überschrift', 'default' => 'Lass uns zusammenarbeiten'],
            ['key' => 'text',      'type' => 'textarea', 'label' => 'Text', 'default' => 'Schreib uns einfach eine Nachricht.'],
            ['key' => 'btn_label', 'type' => 'text',     'label' => 'Button – Beschriftung', 'default' => 'Kontakt aufnehmen'],
            ['key' => 'btn_url',   'type' => 'url',      'label' => 'Button – Ziel', 'default' => 'kontakt'],
            ['key' => 'style',     'type' => 'select',   'label' => 'Farbe', 'default' => 'accent', 'options' => ['accent' => 'Orange', 'dark' => 'Schwarz', 'plain' => 'Hell']],
        ],
    ],
    // Nur Buttons (1–3), z. B. zwischen zwei Abschnitten oder unter einem Text – Link-Ziele wie überall (Seiten, Kontakt mit Kategorie, https://…)
    'buttons' => [
        'label' => 'Button', 'icon' => 'link', 'desc' => 'Ein bis drei Buttons nebeneinander – links, mittig oder rechts, ohne eigenen Text',
        'fields' => [
            ['key' => 'items', 'type' => 'list', 'label' => 'Buttons', 'item' => 'Button', 'max' => 3, 'fields' => [
                ['key' => 'label', 'type' => 'text',   'label' => 'Beschriftung', 'default' => 'Mehr erfahren'],
                ['key' => 'url',   'type' => 'url',    'label' => 'Ziel (Seite, z. B. kontakt, oder https://…)', 'default' => 'kontakt'],
                ['key' => 'style', 'type' => 'select', 'label' => 'Aussehen', 'default' => 'primary', 'options' => ['primary' => 'Hauptbutton (dunkel, beim Überfahren Akzentfarbe)', 'silver' => 'Silber', 'ghost' => 'Dezent (nur Umriss)', 'accent' => 'Akzentfarbe']],
            ], 'items' => [
                ['label' => 'Kontakt aufnehmen', 'url' => 'kontakt', 'style' => 'primary'],
            ]],
            ['key' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'center', 'main' => true, 'options' => ['left' => 'Links', 'center' => 'Mittig', 'right' => 'Rechts']],
            ['key' => 'size',  'type' => 'select', 'label' => 'Größe', 'default' => 'm', 'options' => ['m' => 'Normal', 'l' => 'Groß']],
            ['key' => 'full',  'type' => 'checkbox', 'label' => 'Am Handy über die ganze Breite (Buttons untereinander)', 'default' => false],
            ['key' => 'note',  'type' => 'text',   'label' => 'Kleiner Hinweis darunter (optional, z. B. „Antwort meist innerhalb von 24 h“)', 'default' => ''],
            // designOnly: unter Design → Farben als „Glas-Effekt“ (wie beim Abschnittstitel)
            ['key' => 'frame', 'type' => 'select', 'label' => 'Glas-Effekt', 'default' => 'none', 'designOnly' => true, 'options' => ['none' => 'Transparent (frei auf dem Hintergrund)', 'panel' => 'Glas (Kasten wie die anderen Bausteine)']],
        ],
    ],
    'quote' => [
        'label' => 'Zitat', 'icon' => 'quote', 'desc' => 'Großes Zitat, z. B. Kundenstimme',
        'fields' => [
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Zitat', 'default' => 'Ein Bild sagt mehr als tausend Worte.'],
            ['key' => 'author', 'type' => 'text',     'label' => 'Von', 'default' => ''],
            ['key' => 'role',   'type' => 'text',     'label' => 'Zusatz (z. B. Firma)', 'default' => ''],
        ],
    ],
    // Steckbrief im Collage-Stil der Action-Varianten: schraffierter Name, Farbblock mit Rolle, Kennnummer, Figur
    'latest' => [
        'label' => 'Neueste Inhalte', 'icon' => 'bolt', 'desc' => 'Zeigt automatisch die neuesten Blogbeiträge oder Pressefotos',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => 'Neu'],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => 'Aktuelles'],
            ['key' => 'source', 'type' => 'select', 'label' => 'Quelle', 'default' => 'press', 'options' => ['press' => 'Pressefotos', 'blog' => 'Blogbeiträge']],
            ['key' => 'count',  'type' => 'select', 'label' => 'Anzahl', 'default' => '3', 'options' => ['2' => '2', '3' => '3', '4' => '4', '6' => '6']],
        ],
    ],
    // Eigener HTML-Code (z. B. Einbettungen von YouTube, Google Maps, Widgets). Er wird unverändert ausgegeben – Skripte laufen also
    // mit (bewusst, für Widgets). Deshalb dürfen ihn nur Administratoren schreiben oder ändern (Prüfung in verwaltung/api.php,
    // pb_html_foreign() in inc/pages.php); andere Zugänge sehen ihn nur (adminOnly).
    'html' => [
        'label' => 'Eigenes HTML', 'icon' => 'code', 'desc' => 'Eigener HTML-Code, z. B. Einbettung (YouTube, Karte, Widget) oder Sonderlayout – Code nur durch Administratoren',
        'fields' => [
            ['key' => 'name',  'type' => 'text',   'label' => 'Bezeichnung (nur im Editor sichtbar)', 'default' => ''],
            ['key' => 'html',  'type' => 'code',   'label' => 'HTML-Code (wird unverändert eingefügt – auch <style> und <script>)', 'default' => "<div style=\"text-align:center\">\n  <p>Eigener Inhalt</p>\n</div>", 'adminOnly' => true],
            ['key' => 'frame', 'type' => 'select', 'label' => 'Glas-Effekt', 'default' => 'panel', 'designOnly' => true,   // Design → Farben
                'options' => ['plain' => 'Transparent (nur der Code)', 'panel' => 'Glas (Kasten wie die anderen Bausteine)']],
        ],
    ],
    /* Leerer Baustein: nur Abstand mit frei wählbarer Höhe (Computer und Handy getrennt), optional mit Trennlinie */
    'spacer' => [
        'label' => 'Abstand', 'icon' => 'menu', 'desc' => 'Leerer Bereich mit frei einstellbarer Höhe – optional mit Trennlinie',
        'fields' => [
            ['key' => 'height', 'type' => 'number', 'label' => 'Höhe am Computer', 'default' => 80, 'min' => 0, 'max' => 800],
            ['key' => 'heightMobile', 'type' => 'number', 'label' => 'Höhe am Handy (leer = wie am Computer)', 'default' => '', 'min' => 0, 'max' => 800],
            ['key' => 'line', 'type' => 'select', 'label' => 'In der Mitte', 'default' => 'none',
                'options' => ['none' => 'Nichts (nur Abstand)', 'line' => 'Feine Trennlinie', 'dots' => 'Punkte-Linie', 'accent' => 'Kurzer Strich in Akzentfarbe']],
        ],
    ],
    /* Leerer Platz: v. a. für Gruppen („Nebeneinander“) – eine Spalte bewusst leer lassen (Hintergrund bleibt sichtbar) oder
       einen noch nicht belegten Platz vorbereiten, der auf der Website wegfällt (die anderen Spalten werden breiter).
       Ausgabe: pb_group_html (Spalte .is-empty) bzw. auf oberster Ebene live nichts; die Vorschau zeigt einen Platzhalter. */
    'empty' => [
        'label' => 'Leerer Platz', 'icon' => 'layers', 'desc' => 'Freie Spalte in einer Gruppe – Hintergrund bleibt sichtbar oder der Platz fällt auf der Website weg',
        'fields' => [
            ['key' => 'mode', 'type' => 'select', 'label' => 'Auf der Website', 'default' => 'keep', 'main' => true, 'options' => [
                'keep' => 'Platz freihalten – Spalte bleibt leer, der Hintergrund ist sichtbar',
                'hide' => 'Ausblenden – die anderen Bausteine teilen sich den Platz']],
            // durchsichtig: auch im Stil „Verbunden“ (ein Kasten) ein Loch – der Seitenhintergrund ist zu sehen; aus = Kastenfläche bzw. leere Kachel
            ['key' => 'clear',  'type' => 'checkbox', 'label' => 'Durchsichtig – an dieser Stelle ist der Seitenhintergrund zu sehen (aus = Fläche wie die Gruppe)', 'default' => true, 'main' => true, 'showIf' => ['mode', 'keep']],
            ['key' => 'mobile', 'type' => 'select', 'label' => 'Am Handy (untereinander)', 'default' => 'hide', 'showIf' => ['mode', 'keep'], 'options' => [
                'hide' => 'Weglassen (keine leere Lücke zwischen den Bausteinen)', 'keep' => 'Als Abstand behalten']],
        ],
    ],
    /* ---------- weitere Bausteine (Vorher/Nachher, Video, FAQ, Preise, Zeitleiste, Zahlen) ----------
       'items' an einem Listenfeld = Beispiel-Einträge für neu angelegte Bausteine */
    'beforeafter' => [
        'label' => 'Vorher / Nachher', 'icon' => 'split', 'desc' => 'Zwei Bilder mit Schieberegler – z. B. Original und bearbeitete Fassung',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',  'label' => 'Kleine Überzeile', 'default' => 'Bildbearbeitung'],
            ['key' => 'title',   'type' => 'text',  'label' => 'Überschrift', 'default' => 'Vorher / Nachher'],
            ['key' => 'before',  'type' => 'image', 'label' => 'Bild „Vorher“ (links)', 'default' => ''],
            ['key' => 'after',   'type' => 'image', 'label' => 'Bild „Nachher“ (rechts) – gleiches Seitenverhältnis', 'default' => ''],
            ['key' => 'lBefore', 'type' => 'text',  'label' => 'Beschriftung links', 'default' => 'Vorher'],
            ['key' => 'lAfter',  'type' => 'text',  'label' => 'Beschriftung rechts', 'default' => 'Nachher'],
            ['key' => 'start',   'type' => 'select', 'label' => 'Startposition des Reglers', 'default' => '50', 'options' => ['25' => '25 %', '50' => 'Mitte', '75' => '75 %']],
            ['key' => 'caption', 'type' => 'text',  'label' => 'Bildunterschrift', 'default' => ''],
            ['key' => 'alt',     'type' => 'text',  'label' => 'Bildbeschreibung für Google & Screenreader (leer = Bildunterschrift)', 'default' => ''],
        ],
    ],
    'video' => [
        'label' => 'Video', 'icon' => 'video', 'desc' => 'YouTube, Vimeo oder eigene MP4-Datei – lädt erst nach Klick (Datenschutz)',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'url',     'type' => 'url',    'label' => 'Video-Link (YouTube, Vimeo oder https://…/video.mp4)', 'default' => ''],
            ['key' => 'poster',  'type' => 'image',  'label' => 'Vorschaubild (empfohlen – sonst dunkle Fläche mit Abspielknopf; das YouTube-Bild wird aus Datenschutzgründen nicht automatisch geladen)', 'default' => ''],
            ['key' => 'ratio',   'type' => 'select', 'label' => 'Format', 'default' => '16x9', 'options' => ['16x9' => '16:9 (Querformat)', '4x3' => '4:3', '1x1' => '1:1 (quadratisch)', '9x16' => '9:16 (Hochformat, Reels)']],
            ['key' => 'loop',    'type' => 'checkbox', 'label' => 'Nur MP4: stumm in Endlosschleife abspielen (wie ein bewegtes Bild)', 'default' => false],
            ['key' => 'caption', 'type' => 'text',   'label' => 'Bildunterschrift', 'default' => ''],
        ],
    ],
    'faq' => [
        'label' => 'Fragen & Antworten', 'icon' => 'text', 'desc' => 'Aufklappbare Liste häufiger Fragen (FAQ) – auch für Google als FAQ markiert',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'FAQ'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Häufige Fragen'],
            ['key' => 'first',  'type' => 'checkbox', 'label' => 'Erste Frage schon aufgeklappt', 'default' => true],
            ['key' => 'items',  'type' => 'list',     'label' => 'Fragen', 'item' => 'Frage', 'max' => 40, 'fields' => [
                ['key' => 'q', 'type' => 'text',     'label' => 'Frage', 'default' => 'Neue Frage?'],
                ['key' => 'a', 'type' => 'textarea', 'label' => 'Antwort', 'default' => ''],
            ], 'items' => [
                ['q' => 'Wie schnell bekomme ich die Bilder?', 'a' => 'In der Regel innerhalb von **7 Tagen** – per Download-Link.'],
                ['q' => 'Darf ich die Bilder für Social Media nutzen?', 'a' => 'Ja, mit Nennung der Quelle.'],
            ]],
        ],
    ],
    'pricing' => [
        'label' => 'Preise / Pakete', 'icon' => 'bolt', 'desc' => 'Pakete mit Preis, Leistungen und Button – eines hervorheben',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Pakete'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Preise'],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text darunter (z. B. „Alle Preise inkl. MwSt.“)', 'default' => ''],
            ['key' => 'items',  'type' => 'list',     'label' => 'Pakete', 'item' => 'Paket', 'max' => 6, 'fields' => [
                ['key' => 'name',      'type' => 'text',     'label' => 'Name', 'default' => 'Paket'],
                ['key' => 'price',     'type' => 'text',     'label' => 'Preis (z. B. 249 €)', 'default' => ''],
                ['key' => 'period',    'type' => 'text',     'label' => 'Zusatz (z. B. „ab“ – steht vor dem Preis; „pro Event“ – steht dahinter)', 'default' => ''],
                ['key' => 'features',  'type' => 'textarea', 'label' => 'Leistungen – eine pro Zeile', 'default' => ''],
                ['key' => 'highlight', 'type' => 'checkbox', 'label' => 'Hervorheben (z. B. „Beliebt“)', 'default' => false],
                ['key' => 'badge',     'type' => 'text',     'label' => 'Hinweis am hervorgehobenen Paket', 'default' => 'Beliebt', 'showIf' => ['highlight', true]],
                ['key' => 'btn_label', 'type' => 'text',     'label' => 'Button – Beschriftung', 'default' => 'Anfragen'],
                ['key' => 'btn_url',   'type' => 'url',      'label' => 'Button – Ziel', 'default' => 'kontakt'],
            ], 'items' => [
                ['name' => 'Basic', 'price' => '149 €', 'period' => 'ab', 'features' => "1 Stunde Shooting\n20 bearbeitete Bilder\nDownload-Link", 'highlight' => false, 'badge' => 'Beliebt', 'btn_label' => 'Anfragen', 'btn_url' => 'kontakt'],
                ['name' => 'Event', 'price' => '399 €', 'period' => 'ab', 'features' => "4 Stunden vor Ort\n80 bearbeitete Bilder\nVorschau innerhalb 48 h", 'highlight' => true, 'badge' => 'Beliebt', 'btn_label' => 'Anfragen', 'btn_url' => 'kontakt'],
                ['name' => 'Motorsport', 'price' => 'auf Anfrage', 'period' => '', 'features' => "Ganzer Renntag\nPresse-Auswahl am selben Abend\nNutzungsrechte inklusive", 'highlight' => false, 'badge' => 'Beliebt', 'btn_label' => 'Anfragen', 'btn_url' => 'kontakt'],
            ]],
        ],
    ],
    'timeline' => [
        'label' => 'Zeitleiste', 'icon' => 'calendar', 'desc' => 'Stationen untereinander mit Datum – z. B. Ablauf eines Events oder Werdegang',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text', 'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text', 'label' => 'Überschrift', 'default' => 'Ablauf'],
            ['key' => 'items',  'type' => 'list', 'label' => 'Stationen', 'item' => 'Station', 'max' => 40, 'fields' => [
                ['key' => 'date',  'type' => 'text',     'label' => 'Zeitpunkt (z. B. 08:00 oder März 2024)', 'default' => ''],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Station'],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
                ['key' => 'image', 'type' => 'image',    'label' => 'Bild (optional)', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',     'label' => 'Bildbeschreibung (leer = Titel)', 'default' => '', 'showIf' => ['image', '!']],
            ], 'items' => [
                ['date' => '08:00', 'title' => 'Ankunft & Absprache', 'text' => '', 'image' => '', 'alt' => ''],
                ['date' => '09:00', 'title' => 'Shooting', 'text' => '', 'image' => '', 'alt' => ''],
                ['date' => '18:00', 'title' => 'Vorschau-Auswahl', 'text' => '', 'image' => '', 'alt' => ''],
            ]],
        ],
    ],
    'counter' => [
        'label' => 'Zahlen', 'icon' => 'clock', 'desc' => 'Große Zahlen, die beim Hinscrollen hochzählen (z. B. „250+ Events“)',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text', 'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text', 'label' => 'Überschrift', 'default' => ''],
            ['key' => 'items',  'type' => 'list', 'label' => 'Zahlen', 'item' => 'Zahl', 'max' => 8, 'fields' => [
                ['key' => 'value',  'type' => 'text', 'label' => 'Zahl (z. B. 250 oder 1.200)', 'default' => '100'],
                ['key' => 'suffix', 'type' => 'text', 'label' => 'Zeichen dahinter (z. B. + oder %)', 'default' => '+'],
                ['key' => 'label',  'type' => 'text', 'label' => 'Beschriftung', 'default' => 'Beschriftung'],
            ], 'items' => [
                ['value' => '250', 'suffix' => '+', 'label' => 'Events'],
                ['value' => '40', 'suffix' => 'k', 'label' => 'Bilder'],
                ['value' => '12', 'suffix' => '', 'label' => 'Jahre Erfahrung'],
            ]],
        ],
    ],
    /* ---------- Portfolio, Showreel, Logo-Leiste, Termine, Downloads, Abschnittstitel, Fahrzeug ---------- */
    'portfolio' => [
        'label' => 'Portfolio', 'icon' => 'grid', 'desc' => 'Projekte als Raster mit Filter nach Kategorie – ein Klick öffnet die Detailansicht mit Bildern und Video',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Portfolio'],
            ['key' => 'title',   'type' => 'text',     'label' => 'Überschrift', 'default' => 'Ausgewählte Projekte'],
            ['key' => 'filter',  'type' => 'checkbox', 'label' => 'Filter nach Kategorie anzeigen (ab zwei Kategorien)', 'default' => true],
            ['key' => 'columns', 'type' => 'select',   'label' => 'Spalten', 'default' => '3', 'options' => PB_COLUMNS],
            ['key' => 'ratio',   'type' => 'select',   'label' => 'Bild-Format im Raster', 'default' => '4/3', 'options' => ['4/3' => 'Klassisch (4:3)', '16/9' => 'Breit (16:9)', '1/1' => 'Quadrat', '3/4' => 'Hochformat (3:4)']],
            ['key' => 'items',   'type' => 'list',     'label' => 'Projekte', 'item' => 'Projekt', 'max' => 48, 'fields' => [
                ['key' => 'image',    'type' => 'image',    'label' => 'Titelbild', 'default' => '', 'size' => [1600, 1200]],
                ['key' => 'title',    'type' => 'text',     'label' => 'Titel', 'default' => 'Projekt'],
                ['key' => 'category', 'type' => 'text',     'label' => 'Kategorie (für den Filter, z. B. Motorsport)', 'default' => ''],
                ['key' => 'meta',     'type' => 'text',     'label' => 'Zusatz (z. B. Jahr oder Kunde)', 'default' => ''],
                ['key' => 'text',     'type' => 'textarea', 'label' => 'Beschreibung (Detailansicht)', 'default' => ''],
                ['key' => 'video',    'type' => 'url',      'label' => 'Video (optional: YouTube, Vimeo oder MP4)', 'default' => ''],
                ['key' => 'images',   'type' => 'list',     'label' => 'Weitere Bilder (Detailansicht)', 'item' => 'Bild', 'max' => 30, 'default' => [], 'fields' => [
                    ['key' => 'image', 'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ]],
                ['key' => 'url',      'type' => 'url',      'label' => 'Link (optional, z. B. zum Blogbeitrag)', 'default' => ''],
                ['key' => 'urlLabel', 'type' => 'text',     'label' => 'Link – Beschriftung', 'default' => 'Mehr erfahren'],
            ], 'items' => [
                ['image' => '', 'title' => '24h Nürburgring', 'category' => 'Motorsport', 'meta' => '2026', 'text' => '', 'video' => '', 'images' => [], 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['image' => '', 'title' => 'Firmenevent', 'category' => 'Event', 'meta' => '2026', 'text' => '', 'video' => '', 'images' => [], 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['image' => '', 'title' => 'Pressetermin', 'category' => 'Presse', 'meta' => '2025', 'text' => '', 'video' => '', 'images' => [], 'url' => '', 'urlLabel' => 'Mehr erfahren'],
            ]],
        ],
    ],
    'reel' => [
        'label' => 'Showreel', 'icon' => 'video', 'desc' => 'Großer Einstieg mit stumm laufendem Hintergrundvideo und Text darüber',
        'fields' => [
            ['key' => 'tag',        'type' => 'text',     'label' => 'Kennung (kleiner Tab)', 'default' => 'SHOWREEL'],
            ['key' => 'title',      'type' => 'text',     'label' => 'Titel', 'default' => 'Wir halten'],
            ['key' => 'accent',     'type' => 'text',     'label' => 'Zweite Titelzeile (Akzentfarbe)', 'default' => 'Momente fest'],
            ['key' => 'text',       'type' => 'textarea', 'label' => 'Text', 'default' => ''],
            ['key' => 'btn1_label', 'type' => 'text',     'label' => 'Button 1 – Beschriftung', 'default' => 'Kontakt aufnehmen'],
            ['key' => 'btn1_url',   'type' => 'url',      'label' => 'Button 1 – Ziel', 'default' => 'kontakt'],
            ['key' => 'btn2_label', 'type' => 'text',     'label' => 'Button 2 – Beschriftung', 'default' => ''],
            ['key' => 'btn2_url',   'type' => 'url',      'label' => 'Button 2 – Ziel', 'default' => ''],
            ['key' => 'video',      'type' => 'url',      'label' => 'Video-Adresse (eigene MP4-/WebM-Datei, https://…/video.mp4 – kein YouTube)', 'default' => ''],
            ['key' => 'poster',     'type' => 'image',    'label' => 'Standbild (bis das Video lädt und bei „Bewegung reduzieren“)', 'default' => '', 'size' => [1920, 1080]],
            ['key' => 'height',     'type' => 'select',   'label' => 'Höhe', 'default' => 'l', 'options' => ['m' => 'Mittel (60 % der Bildschirmhöhe)', 'l' => 'Groß (80 %)', 'full' => 'Ganzer Bildschirm']],
            ['key' => 'shade',      'type' => 'select',   'label' => 'Abdunklung (für lesbaren Text)', 'default' => 'medium', 'options' => ['light' => 'Leicht', 'medium' => 'Mittel', 'strong' => 'Stark']],
            ['key' => 'align',      'type' => 'select',   'label' => 'Text-Position', 'default' => 'bottom', 'options' => ['bottom' => 'Unten links', 'left' => 'Mittig links', 'center' => 'Mitte']],
        ],
    ],
    'logos' => [
        'label' => 'Logo-Leiste', 'icon' => 'star', 'desc' => 'Kunden & Partner – Logos als Laufband oder Raster',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Kunden & Partner'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift (optional)', 'default' => ''],
            // wall = Marken-Wand: Kacheln mit Rahmen, beim Darüberfahren in der Markenfarbe; Einträge ohne Logo erscheinen als Schriftzug
            ['key' => 'mode',   'type' => 'select',   'label' => 'Darstellung', 'default' => 'marquee', 'main' => true, 'options' => ['marquee' => 'Laufband (läuft langsam durch, hält beim Darüberfahren)', 'grid' => 'Raster',
                'wall' => 'Marken-Wand (Kacheln, beim Darüberfahren in der Markenfarbe – auch ohne Logo als Schriftzug)']],
            ['key' => 'speed',  'type' => 'select',   'label' => 'Tempo des Laufbands', 'default' => 'normal', 'showIf' => ['mode', 'marquee'], 'options' => ['slow' => 'Langsam', 'normal' => 'Normal', 'fast' => 'Schnell']],
            ['key' => 'size',   'type' => 'select',   'label' => 'Logo-Größe', 'default' => 'm', 'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
            ['key' => 'gray',   'type' => 'checkbox', 'label' => 'Logos in Graustufen (farbig beim Darüberfahren)', 'default' => true],
            ['key' => 'items',  'type' => 'list',     'label' => 'Logos', 'item' => 'Logo', 'max' => 40, 'fields' => [
                ['key' => 'image', 'type' => 'image', 'label' => 'Logo (am besten PNG/WebP mit transparentem Hintergrund)', 'default' => '', 'size' => [400, 200]],
                ['key' => 'name',  'type' => 'text',  'label' => 'Name (für Barrierefreiheit – bei der Marken-Wand ohne Logo als Schriftzug)', 'default' => ''],
                ['key' => 'url',   'type' => 'url',   'label' => 'Link (optional)', 'default' => ''],
                ['key' => 'color', 'type' => 'color', 'label' => 'Markenfarbe (nur Marken-Wand: Rahmen und Schrift beim Darüberfahren)', 'default' => '#2f6bff',
                    'options' => ['#2f6bff' => 'Orange', '#e60012' => 'Rot', '#ffcc00' => 'Gelb', '#00a36c' => 'Grün', '#2f6bff' => 'Blau', '#58b5ff' => 'Hellblau', '#db0a40' => 'Magenta', '#ffffff' => 'Weiß']],   // PB_COLOR_PRESETS steht erst weiter unten
            ]],
        ],
    ],
    'events' => [
        'label' => 'Termine', 'icon' => 'calendar', 'desc' => 'Kommende Einsätze mit Datum und Ort – vergangene wandern automatisch ins Archiv',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Termine'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Hier sind wir als Nächstes'],
            ['key' => 'show',   'type' => 'select',   'label' => 'Vergangene Termine', 'default' => 'archive', 'options' => ['archive' => 'Im aufklappbaren Archiv darunter', 'hide' => 'Ausblenden', 'all' => 'Mit anzeigen (abgeblendet)']],
            ['key' => 'limit',  'type' => 'select',   'label' => 'Kommende Termine höchstens', 'default' => '0', 'options' => ['0' => 'Alle', '3' => '3', '5' => '5', '10' => '10']],
            ['key' => 'empty',  'type' => 'text',     'label' => 'Text, wenn nichts ansteht', 'default' => 'Gerade stehen keine öffentlichen Termine an – schau bald wieder vorbei.'],
            ['key' => 'ics',    'type' => 'checkbox', 'label' => 'Knopf „In Kalender“ bei kommenden Terminen (Handy, Outlook, Google Kalender)', 'default' => true, 'main' => true],
            ['key' => 'schema', 'type' => 'checkbox', 'label' => 'Termine für Google markieren (unsichtbar, Schema.org „Event“ – Termine können so direkt in der Suche erscheinen)', 'default' => true],
            ['key' => 'items',  'type' => 'list',     'label' => 'Termine', 'item' => 'Termin', 'max' => 80, 'fields' => [
                ['key' => 'date',     'type' => 'date',     'label' => 'Datum (Beginn)', 'default' => ''],
                ['key' => 'end',      'type' => 'date',     'label' => 'Ende (optional, bei mehrtägigen Terminen)', 'default' => ''],
                ['key' => 'time',     'type' => 'text',     'label' => 'Uhrzeit (optional, z. B. 15:30 Uhr)', 'default' => ''],
                ['key' => 'title',    'type' => 'text',     'label' => 'Titel', 'default' => 'Neuer Termin'],
                ['key' => 'place',    'type' => 'text',     'label' => 'Ort', 'default' => ''],
                ['key' => 'text',     'type' => 'textarea', 'label' => 'Text (optional)', 'default' => ''],
                ['key' => 'url',      'type' => 'url',      'label' => 'Link (optional, z. B. Tickets oder Bericht)', 'default' => ''],
                ['key' => 'urlLabel', 'type' => 'text',     'label' => 'Link – Beschriftung', 'default' => 'Mehr erfahren'],
            ], 'items' => [
                ['date' => '2027-05-13', 'end' => '2027-05-16', 'time' => '', 'title' => '24h Nürburgring', 'place' => 'Nürburgring Nordschleife', 'text' => '', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['date' => '2027-06-19', 'end' => '', 'time' => '12:00 Uhr', 'title' => 'NLS 3', 'place' => 'Nürburgring', 'text' => '', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
            ]],
        ],
    ],
    'slider' => [
        'label' => 'Bild-Slider', 'icon' => 'image', 'desc' => 'Große Bilder zum Durchwischen – mit Pfeilen, Punkten und optional automatischem Weiterblättern',
        'fields' => [
            ['key' => 'kicker',   'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',    'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'ratio',    'type' => 'select', 'label' => 'Bildformat', 'default' => '16x9', 'options' => ['16x9' => 'Breit (16:9)', '21x9' => 'Kino (21:9)', '3x2' => 'Foto (3:2)', '4x5' => 'Hochformat (4:5)']],
            ['key' => 'autoplay', 'type' => 'select', 'label' => 'Automatisch weiterblättern', 'default' => '0', 'options' => ['0' => 'Aus', '4' => 'Alle 4 Sekunden', '6' => 'Alle 6 Sekunden', '9' => 'Alle 9 Sekunden']],
            ['key' => 'credit',   'type' => 'text',   'label' => 'Bildnachweis', 'default' => CREDIT_E5],
            ['key' => 'images',   'type' => 'list',   'label' => 'Bilder', 'item' => 'Bild', 'max' => 30, 'fields' => [
                ['key' => 'image',   'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ['key' => 'alt',     'type' => 'text',  'label' => 'Beschreibung (für Suchmaschinen und Screenreader)', 'default' => ''],
                ['key' => 'caption', 'type' => 'text',  'label' => 'Bildunterschrift (optional)', 'default' => ''],
            ]],
        ],
    ],
    'baslides' => [
        'label' => 'Vorher / Nachher (Serie)', 'icon' => 'split', 'desc' => 'Mehrere Vorher/Nachher-Vergleiche zum Durchklicken – z. B. eine ganze Bildbearbeitung',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => 'Bildbearbeitung'],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => 'Vorher / Nachher'],
            ['key' => 'lBefore', 'type' => 'text',   'label' => 'Beschriftung links', 'default' => 'Vorher'],
            ['key' => 'lAfter',  'type' => 'text',   'label' => 'Beschriftung rechts', 'default' => 'Nachher'],
            ['key' => 'start',   'type' => 'select', 'label' => 'Startposition des Reglers', 'default' => '50', 'options' => ['25' => '25 %', '50' => 'Mitte', '75' => '75 %']],
            ['key' => 'items',   'type' => 'list',   'label' => 'Vergleiche', 'item' => 'Vergleich', 'max' => 20, 'fields' => [
                ['key' => 'before',  'type' => 'image', 'label' => 'Bild „Vorher“', 'default' => ''],
                ['key' => 'after',   'type' => 'image', 'label' => 'Bild „Nachher“ – gleiches Seitenverhältnis', 'default' => ''],
                ['key' => 'caption', 'type' => 'text',  'label' => 'Beschreibung (z. B. Farblook, Retusche)', 'default' => ''],
            ]],
        ],
    ],
    'countdown' => [
        'label' => 'Countdown', 'icon' => 'clock', 'desc' => 'Zählt bis zu einem Termin herunter – z. B. bis zum nächsten Rennen',
        'fields' => [
            ['key' => 'kicker',   'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Countdown'],
            ['key' => 'title',    'type' => 'text',     'label' => 'Überschrift (bei „Nächster Termin“: leer = Name des Termins)', 'default' => '24h Nürburgring'],
            // Quelle „next“: zählt automatisch auf den nächsten Termin aus allen „Termine“-Bausteinen der Website (pb_next_event)
            ['key' => 'source',   'type' => 'select',   'label' => 'Zählt auf', 'default' => 'date', 'main' => true, 'options' => ['date' => 'Ein festes Datum', 'next' => 'Den nächsten Termin (aus den „Termine“-Bausteinen der Website, automatisch)']],
            ['key' => 'date',     'type' => 'date',     'label' => 'Datum', 'default' => '', 'showIf' => ['source', 'date']],
            ['key' => 'time',     'type' => 'text',     'label' => 'Uhrzeit (z. B. 15:30)', 'default' => '15:30', 'showIf' => ['source', 'date']],
            ['key' => 'text',     'type' => 'textarea', 'label' => 'Text (optional)', 'default' => ''],
            ['key' => 'after',    'type' => 'select',   'label' => 'Nach dem Termin', 'default' => 'text', 'options' => ['text' => 'Diesen Text anzeigen', 'link' => 'Text und Link zu Galerie/Bericht anzeigen', 'hide' => 'Baustein ausblenden']],
            ['key' => 'done',     'type' => 'text',     'label' => 'Text, wenn der Termin erreicht ist', 'default' => 'Jetzt ist es so weit!', 'showIf' => ['after', ['text', 'link']]],
            ['key' => 'doneUrl',  'type' => 'url',      'label' => 'Link nach dem Termin (bei „Nächster Termin“: leer = Link des Termins)', 'default' => '', 'showIf' => ['after', 'link'], 'main' => true],
            ['key' => 'doneLabel','type' => 'text',     'label' => 'Beschriftung', 'default' => 'Galerie & Bericht ansehen', 'showIf' => ['after', 'link'], 'main' => true],
            ['key' => 'style',    'type' => 'select',   'label' => 'Darstellung', 'default' => 'big', 'options' => ['big' => 'Groß (Kacheln)', 'compact' => 'Kompakt (eine Zeile)']],
            ['key' => 'seconds',  'type' => 'checkbox', 'label' => 'Sekunden anzeigen', 'default' => true],
            ['key' => 'url',      'type' => 'url',      'label' => 'Link (optional, z. B. Tickets)', 'default' => ''],
            ['key' => 'urlLabel', 'type' => 'text',     'label' => 'Link – Beschriftung', 'default' => 'Mehr erfahren'],
        ],
    ],
    'row' => [
        'label' => 'Nebeneinander (1 × 2–4)', 'icon' => 'split', 'desc' => 'Gruppe: 2 bis 4 Bausteine nebeneinander (z. B. 2 Texte + Bild) – oder einfache Bild-/Text-Felder',
        'fields' => [
            // Gruppe (blocks): echte Bausteine als Spalten (Feldtyp „blocks“, pb_group_html) · Felder (cells): wie bisher.
            // Standard „cells“, damit gespeicherte Nebeneinander-Bausteine unverändert bleiben – neue legt der Editor als Gruppe an.
            ['key' => 'mode',    'type' => 'select', 'label' => 'Inhalt', 'default' => 'cells', 'main' => true, 'rerender' => true,
                'options' => ['blocks' => 'Bausteine (Gruppe – z. B. Text, Text, Bild)', 'cells' => 'Einfache Felder (Bild und/oder Text)']],
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'blocks',  'type' => 'blocks', 'label' => 'Bausteine in der Gruppe (von links nach rechts)', 'default' => [], 'max' => 4, 'types' => PB_GROUP_TYPES, 'showIf' => ['mode', 'blocks']],
            // Stil der Gruppe (pb_group_html, CSS .pb-grp-wrap.st-*): die Bausteine passen sich an und wirken wie ein Element
            // „gstyle“, weil „style“ schon „Felder: Kacheln/ohne Rahmen“ der einfachen Felder ist
            ['key' => 'gstyle',  'type' => 'select', 'label' => 'Stil', 'default' => 'joined', 'main' => true, 'showIf' => ['mode', 'blocks'], 'options' => [
                'joined' => 'Verbunden – ein Kasten, feine Linien, Bilder bis an die Kante', 'tiles' => 'Kacheln – eng aneinander, runde Außenecken',
                'overlap' => 'Magazin – Text-Karten liegen über dem Bild', 'open' => 'Offen – ohne Kästen, feine Linien dazwischen']],
            ['key' => 'valign',  'type' => 'select', 'label' => 'Inhalt vertikal', 'default' => 'stretch', 'showIf' => ['mode', 'blocks'], 'options' => ['stretch' => 'Oben', 'center' => 'Mitte', 'end' => 'Unten']],
            ['key' => 'mobile',  'type' => 'select', 'label' => 'Am Handy', 'default' => 'stack', 'showIf' => ['mode', 'blocks'], 'options' => ['stack' => 'Untereinander', 'two' => '2 je Reihe', 'keep' => 'Nebeneinander bleiben']],
            ['key' => 'columns', 'type' => 'select', 'label' => 'Felder nebeneinander', 'default' => '2', 'rerender' => true, 'showIf' => ['mode', 'cells'], 'options' => ['2' => '1 × 2', '3' => '1 × 3', '4' => '1 × 4']],
            // wie PB_GRID_OPTIONS, aber nur bei „Einfache Felder“ (Abstand gilt für beide)
            ['key' => 'ratio',  'type' => 'select', 'label' => 'Bildformat', 'default' => '4x3', 'showIf' => ['mode', 'cells'],
                'options' => ['auto' => 'Original (Bilder in eigener Höhe)', '1x1' => 'Quadrat (1:1)', '4x3' => '4:3', '3x2' => 'Foto (3:2)', '16x9' => 'Breit (16:9)', '4x5' => 'Hochformat (4:5)']],
            ['key' => 'style',  'type' => 'select', 'label' => 'Felder', 'default' => 'card', 'showIf' => ['mode', 'cells'], 'options' => ['card' => 'Als Kacheln (mit Hintergrund)', 'plain' => 'Ohne Rahmen']],
            ['key' => 'gap',    'type' => 'select', 'label' => 'Abstand dazwischen', 'default' => 'm', 'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
            ['key' => 'credit', 'type' => 'text',   'label' => 'Bildnachweis', 'default' => CREDIT_E5, 'showIf' => ['mode', 'cells']],
            // maxBy: höchstens so viele Felder, wie ins Raster passen (Spalten × 1) – der Editor sperrt „Feld hinzufügen“ dann
            ['key' => 'cells',   'type' => 'list',   'label' => 'Felder (von links nach rechts)', 'item' => 'Feld', 'max' => 4, 'maxBy' => ['columns', 1], 'fields' => PB_GRID_CELL, 'showIf' => ['mode', 'cells'], 'items' => [
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Erstes Feld', 'text' => 'Text, Bild oder beides – unter „Inhalt des Feldes“ wählen.', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Zweites Feld', 'text' => 'Weitere Felder über „Feld hinzufügen“ (bis zu 4).', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
            ]],
        ],
    ],
    'grid' => [
        'label' => 'Raster (2 × 2–4)', 'icon' => 'grid', 'desc' => 'Zwei Reihen mit je 2 bis 4 Feldern – z. B. 2 × 2 Bilder über- und nebeneinander',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'columns', 'type' => 'select', 'label' => 'Felder je Reihe', 'default' => '2', 'rerender' => true, 'options' => ['2' => '2 × 2', '3' => '2 × 3', '4' => '2 × 4']],
            ...PB_GRID_OPTIONS,
            // maxBy: 2 × 2 = 4 Felder, 2 × 3 = 6, 2 × 4 = 8
            ['key' => 'cells',   'type' => 'list',   'label' => 'Felder (Reihe 1 von links nach rechts, dann Reihe 2)', 'item' => 'Feld', 'max' => 8, 'maxBy' => ['columns', 2], 'fields' => PB_GRID_CELL, 'items' => [
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Feld 1', 'text' => 'Oben links', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Feld 2', 'text' => 'Oben rechts', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Feld 3', 'text' => 'Unten links', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
                ['kind' => 'text', 'image' => '', 'alt' => '', 'title' => 'Feld 4', 'text' => 'Unten rechts', 'url' => '', 'urlLabel' => 'Mehr erfahren'],
            ]],
        ],
    ],
    'instagram' => [
        'label' => 'Instagram', 'icon' => 'image', 'desc' => 'Instagram-Beiträge als Raster mit Profilkopf und „Folgen“ – eigene Bilder oder Original-Einbettung',
        'fields' => [
            ['key' => 'kicker',     'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Instagram'],
            ['key' => 'title',      'type' => 'text',     'label' => 'Überschrift', 'default' => 'Folge uns auf Instagram'],
            ['key' => 'source',     'type' => 'select',   'label' => 'Beiträge kommen aus', 'default' => 'own', 'rerender' => true, 'options' => [
                'own'        => 'Diesem Baustein (Bild + Link je Beitrag) – empfohlen',
                'embed'      => 'Original-Einbettung von Instagram (lädt erst nach Klick)',
            ]],
            ['key' => 'columns',    'type' => 'select',   'label' => 'Spalten', 'default' => '4', 'options' => PB_COLUMNS],
            ['key' => 'limit',      'type' => 'select',   'label' => 'Höchstens anzeigen', 'default' => '8', 'options' => ['3' => '3', '4' => '4', '6' => '6', '8' => '8', '9' => '9', '12' => '12', '24' => 'Alle (bis 24)']],
            ['key' => 'profile',    'type' => 'checkbox', 'label' => 'Profilkopf mit Name und „Folgen“-Knopf anzeigen', 'default' => true, 'main' => true],
            ['key' => 'handle',     'type' => 'text',     'label' => 'Profilname (leer = aus Einstellungen → Allgemein)', 'default' => '', 'showIf' => ['profile', true]],
            ['key' => 'profileUrl', 'type' => 'url',      'label' => 'Profil-Link (leer = aus Einstellungen → Allgemein)', 'default' => '', 'showIf' => ['profile', true]],
            ['key' => 'avatar',     'type' => 'image',    'label' => 'Profilbild (leer = Logo der Website)', 'default' => '', 'showIf' => ['profile', true]],
            ['key' => 'posts',      'type' => 'list',     'label' => 'Beiträge (bei „Diesem Baustein“ bzw. „Original-Einbettung“)', 'item' => 'Beitrag', 'max' => 24, 'fields' => [
                ['key' => 'url',     'type' => 'url',      'label' => 'Link zum Beitrag (z. B. https://www.instagram.com/p/…)', 'default' => ''],
                ['key' => 'image',   'type' => 'image',    'label' => 'Bild (nicht nötig bei Original-Einbettung)', 'default' => ''],
                ['key' => 'kind',    'type' => 'select',   'label' => 'Art', 'default' => 'post', 'options' => ['post' => 'Bild', 'carousel' => 'Mehrere Bilder (Karussell)', 'reel' => 'Reel / Video']],
                ['key' => 'caption', 'type' => 'textarea', 'label' => 'Bildtext (erscheint beim Darüberfahren)', 'default' => ''],
            ]],
        ],
    ],
    'downloads' => [
        'label' => 'Downloads', 'icon' => 'download', 'desc' => 'Pressekit, Preisliste & Co. – Dateien per Link anbieten',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Downloads'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Pressekit & Unterlagen'],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text (optional)', 'default' => ''],
            ['key' => 'items',  'type' => 'list',     'label' => 'Dateien', 'item' => 'Datei', 'max' => 30, 'fields' => [
                ['key' => 'url',   'type' => 'url',   'label' => 'Link zur Datei', 'default' => ''],
                ['key' => 'label', 'type' => 'text',  'label' => 'Bezeichnung (leer = Dateiname)', 'default' => ''],
                ['key' => 'note',  'type' => 'text',  'label' => 'Zusatz (z. B. „Logos in allen Farben“)', 'default' => ''],
            ]],
        ],
    ],
    'heading' => [
        'label' => 'Abschnittstitel', 'icon' => 'text', 'desc' => 'Gestaltete Überschrift mit Linie – gliedert lange Seiten in Abschnitte',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => 'Neuer Abschnitt'],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Kurzer Text darunter (optional)', 'default' => '', 'plain' => true],
            ['key' => 'align',  'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'left', 'options' => ['left' => 'Links', 'center' => 'Mittig']],
            ['key' => 'line',   'type' => 'select', 'label' => 'Linie', 'default' => 'accent', 'options' => ['accent' => 'Kurzer Strich in Akzentfarbe', 'line' => 'Feine Linie über die ganze Breite', 'dots' => 'Punkte-Linie', 'none' => 'Keine']],
            ['key' => 'size',   'type' => 'select', 'label' => 'Größe', 'default' => 'm', 'options' => ['m' => 'Normal', 'l' => 'Groß']],
            // Ebene nur für Google & Screenreader – die Optik bleibt gleich
            ['key' => 'level',  'type' => 'select', 'label' => 'Gliederungs-Ebene (für Google & Screenreader, Optik bleibt)', 'default' => 'h2', 'options' => ['h2' => 'Hauptabschnitt (H2)', 'h3' => 'Unterabschnitt (H3)']],
            // designOnly: steht im Editor unter Design → Farben als Schalter „Glas-Effekt“ (nicht im Reiter Inhalt)
            ['key' => 'frame',  'type' => 'select', 'label' => 'Glas-Effekt', 'default' => 'none', 'designOnly' => true, 'options' => ['none' => 'Transparent (frei auf dem Hintergrund)', 'panel' => 'Glas (Kasten wie die anderen Bausteine)']],
            ['key' => 'anchor', 'type' => 'text',   'label' => 'Sprungmarke (optional, z. B. leistungen → Link /seite#leistungen)', 'default' => ''],
        ],
    ],
    'jumpnav' => [
        'label' => 'Navigation (Sprungmarken)', 'icon' => 'menu', 'desc' => 'Inhaltsverzeichnis der Seite – Klick springt zum Baustein, der aktuelle Abschnitt wird markiert',
        'fields' => [
            ['key' => 'mode',   'type' => 'select', 'label' => 'Einträge', 'default' => 'auto', 'rerender' => true, 'options' => ['auto' => 'Automatisch – alle Bausteine mit Überschrift', 'manual' => 'Selbst auswählen']],
            ['key' => 'items',  'type' => 'list',   'label' => 'Einträge', 'item' => 'Eintrag', 'max' => 20, 'showIf' => ['mode', 'manual'], 'fields' => [
                ['key' => 'target', 'type' => 'blockref', 'label' => 'Springt zu', 'default' => ''],
                ['key' => 'label',  'type' => 'text',     'label' => 'Text (leer = Überschrift des Bausteins)', 'default' => ''],
            ]],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'bar', 'options' => ['bar' => 'Leiste mit Knöpfen', 'list' => 'Inhaltsverzeichnis (nummeriert)', 'dots' => 'Punkte am rechten Rand']],
            ['key' => 'sticky', 'type' => 'checkbox', 'label' => 'Mitlaufend – bleibt beim Scrollen oben sichtbar (Leiste)', 'default' => true, 'showIf' => ['style', 'bar']],
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => '', 'showIf' => ['style', '!dots']],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift (optional)', 'default' => '', 'showIf' => ['style', '!dots']],
            ['key' => 'align',  'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'left', 'showIf' => ['style', 'bar'], 'options' => ['left' => 'Links', 'center' => 'Mittig']],
        ],
    ],
    'post' => [
        'label' => 'Blogbeitrag', 'icon' => 'blog', 'desc' => 'Kopfzeile, Bilder, Fahrzeuge oder „Teilen“ eines Blogbeitrags – auf Beitragsseiten automatisch dieser Beitrag',
        'fields' => [
            // picker 'post': der Editor zeigt eine durchsuchbare Auswahl der Blogbeiträge (PB.posts) statt eines Freitextfelds
            ['key' => 'post',    'type' => 'text',     'label' => 'Beitrag (leer = der Beitrag dieser Seite, z. B. bei blog/<adresse>)', 'default' => '', 'picker' => 'post', 'main' => true],
            ['key' => 'meta',    'type' => 'checkbox', 'label' => 'Kopfzeile: Autor, Datum und Ausrüstung', 'default' => true, 'main' => true],
            ['key' => 'gallery', 'type' => 'checkbox', 'label' => 'Bilder des Beitrags (Galerie mit Großansicht)', 'default' => true, 'main' => true],
            ['key' => 'share',   'type' => 'checkbox', 'label' => '„Beitrag teilen“ (WhatsApp, E-Mail, Link kopieren)', 'default' => true, 'main' => true],
            ['key' => 'more',    'type' => 'checkbox', 'label' => '„Weitere Beiträge“ (3 andere Beiträge)', 'default' => false, 'main' => true],
        ],
    ],

    /* ---------- Neue Bausteine – Varianten je Baustein unter „Darstellung“.
       Ausgabe in pb_render_block(), Styles „NEUE BAUSTEINE“ in site.css, Verhalten in assets/js/blocks.js (lädt nur bei Bedarf). ---------- */
    'hotspots' => [
        'label' => 'Bild mit Hotspots', 'icon' => 'cursor', 'desc' => 'Klickbare Punkte auf einem Bild – z. B. Technik am Fahrzeug oder Teile der Ausrüstung',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'image',  'type' => 'image',  'label' => 'Bild', 'default' => '', 'main' => true, 'rerender' => true],
            ['key' => 'alt',    'type' => 'text',   'label' => 'Bildbeschreibung für Google & Screenreader (leer = Überschrift)', 'default' => ''],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'dots', 'main' => true, 'options' => ['dots' => 'Punkte (Text erscheint beim Klick)', 'numbers' => 'Nummern + Liste daneben']],
            // placer 'xy': im Editor Punkte per Klick ins Bild setzen und verschieben (schreibt x/y)
            ['key' => 'items',  'type' => 'list',   'label' => 'Punkte', 'item' => 'Punkt', 'max' => 20, 'placer' => 'xy', 'fields' => [
                ['key' => 'x',     'type' => 'number',   'label' => 'Lage von links in %', 'default' => 50, 'min' => 0, 'max' => 100],
                ['key' => 'y',     'type' => 'number',   'label' => 'Lage von oben in %', 'default' => 50, 'min' => 0, 'max' => 100],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Detail'],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
            ], 'items' => [
                ['x' => 25, 'y' => 60, 'title' => 'Detail 1', 'text' => 'Kurze Erklärung.'],
                ['x' => 70, 'y' => 40, 'title' => 'Detail 2', 'text' => 'Kurze Erklärung.'],
            ]],
        ],
    ],
    'team' => [
        'label' => 'Team', 'icon' => 'user', 'desc' => 'Mehrere Personen mit Foto, Rolle und Links – als Raster, Liste oder mit Akzentkante',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => 'Das Team', 'main' => true],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => 'Hinter der Kamera', 'main' => true],
            ['key' => 'style',   'type' => 'select', 'label' => 'Darstellung', 'default' => 'grid', 'main' => true, 'options' => ['grid' => 'Raster (Foto oben)', 'list' => 'Liste (Foto links, mit Text)', 'endfield' => 'Akzentkante (Farbverlauf, Kante links)']],
            ['key' => 'columns', 'type' => 'select', 'label' => 'Spalten', 'default' => '4', 'showIf' => ['style', ['grid', 'endfield']], 'options' => ['2' => '2', '3' => '3', '4' => '4']],
            ['key' => 'items',   'type' => 'list',   'label' => 'Personen', 'item' => 'Person', 'max' => 24, 'fields' => [
                ['key' => 'image', 'type' => 'image',    'label' => 'Foto (Hochformat)', 'default' => ''],
                ['key' => 'name',  'type' => 'text',     'label' => 'Name', 'default' => 'Name'],
                ['key' => 'role',  'type' => 'text',     'label' => 'Rolle (z. B. Fotografie · Leitung)', 'default' => ''],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Kurzer Text (optional)', 'default' => ''],
                ['key' => 'insta', 'type' => 'url',      'label' => 'Instagram-Link (optional)', 'default' => ''],
                ['key' => 'mail',  'type' => 'text',     'label' => 'E-Mail (optional)', 'default' => ''],
            ], 'items' => [
                ['image' => '', 'name' => 'Name', 'role' => 'Fotografie', 'text' => '', 'insta' => '', 'mail' => ''],
                ['image' => '', 'name' => 'Name', 'role' => 'Video & Schnitt', 'text' => '', 'insta' => '', 'mail' => ''],
                ['image' => '', 'name' => 'Name', 'role' => 'Drohne', 'text' => '', 'insta' => '', 'mail' => ''],
            ]],
        ],
    ],
    'table' => [
        'label' => 'Tabelle', 'icon' => 'grid', 'desc' => 'Freie Tabelle oder Vergleich (✓ / –) – eine Spalte hervorheben, am Handy seitlich wischbar',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Pakete im Vergleich'],
            ['key' => 'style',  'type' => 'select',   'label' => 'Darstellung', 'default' => 'compare', 'main' => true, 'options' => ['compare' => 'Vergleich (Linien, Kopfzeile groß)', 'zebra' => 'Gestreift (abwechselnd hinterlegt)']],
            ['key' => 'head',   'type' => 'text',     'label' => 'Kopfzeile – Spalten mit | trennen (2. Zeile je Spalte nach ;, z. B. Basic;ab 249 €)', 'default' => '|Basic;ab 249 €|Event;ab 590 €|Rennwochenende;ab 1.290 €', 'main' => true],
            ['key' => 'rows',   'type' => 'textarea', 'label' => 'Zeilen – eine Zeile je Reihe, Zellen mit | trennen. ✓ oder „ja“ = Haken, – oder „nein“ = Strich', 'default' => "Fotos (bearbeitet)|40|150|400+\nOnline-Galerie|ja|ja|ja\nVideo-Highlights|nein|ja|ja\nDrohnenaufnahmen|nein|nein|ja\nLieferung|7 Tage|3 Tage|48 h", 'main' => true, 'plain' => true],
            ['key' => 'hl',     'type' => 'select',   'label' => 'Spalte hervorheben', 'default' => '3', 'options' => ['0' => 'Keine', '2' => '2. Spalte', '3' => '3. Spalte', '4' => '4. Spalte', '5' => '5. Spalte', '6' => '6. Spalte']],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text darunter (optional)', 'default' => ''],
        ],
    ],
    'tabs' => [
        'label' => 'Reiter', 'icon' => 'layers', 'desc' => 'Inhalte in Reitern umschalten – spart Platz auf langen Seiten',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'line', 'main' => true, 'options' => ['line' => 'Linie (Unterstrich)', 'pill' => 'Pillen (Schaltflächen)', 'side' => 'Seitlich (Reiter links)']],
            ['key' => 'items',  'type' => 'list',   'label' => 'Reiter', 'item' => 'Reiter', 'max' => 10, 'fields' => [
                ['key' => 'label', 'type' => 'text',     'label' => 'Name des Reiters', 'default' => 'Reiter'],
                ['key' => 'title', 'type' => 'text',     'label' => 'Überschrift (optional)', 'default' => ''],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
                ['key' => 'image', 'type' => 'image',    'label' => 'Bild (optional)', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',     'label' => 'Bildbeschreibung (leer = Überschrift)', 'default' => '', 'showIf' => ['image', '!']],
            ], 'items' => [
                ['label' => 'Ablauf', 'title' => 'So läuft ein Shooting ab', 'text' => "- Vorgespräch\n- Shooting vor Ort\n- Auswahl in der Online-Galerie\n- Lieferung", 'image' => ''],
                ['label' => 'Ausrüstung', 'title' => 'Was wir mitbringen', 'text' => "- 2 Vollformat-Kameras\n- Objektive 14–600 mm\n- Drohne", 'image' => ''],
                ['label' => 'Lieferung', 'title' => 'Wann du die Bilder bekommst', 'text' => "- Vorschau nach 24 h\n- Alle Bilder in 3–7 Tagen", 'image' => ''],
            ]],
        ],
    ],
    'notice' => [
        'label' => 'Hinweis-Box', 'icon' => 'shield', 'desc' => 'Info, Warnung, Achtung, Erfolg, Lizenz-/Bildnachweis – optional mit Ablaufdatum und „Schließen“',
        'fields' => [
            ['key' => 'kind',   'type' => 'select',   'label' => 'Art', 'default' => 'info', 'main' => true, 'options' => ['info' => 'Info (blau, i)', 'warn' => 'Warnung (gelb, Dreieck)', 'alert' => 'Achtung (rot, !)', 'ok' => 'Erfolg (grün, Haken)',
                'accent' => 'Akzent (Akzentfarbe, Blitz)', 'license' => 'Rechte / Lizenz (Akzentfarbe, Schild)', 'custom' => 'Eigene Farbe']],
            ['key' => 'color',  'type' => 'color',    'label' => 'Eigene Farbe', 'default' => '#e6282a', 'showIf' => ['kind', 'custom']],
            ['key' => 'icon',  'type' => 'select',   'label' => 'Symbol', 'default' => 'auto', 'options' => ['auto' => 'Passend zur Art', 'info' => 'i (Info)', 'alert' => '! (Ausrufezeichen)', 'warn' => 'Warndreieck',
                'check' => 'Haken', 'shield' => 'Schild', 'bolt' => 'Blitz', 'lock' => 'Schloss', 'clock' => 'Uhr', 'calendar' => 'Kalender', 'image' => 'Bild', 'star' => 'Stern', 'none' => 'Kein Symbol']],
            ['key' => 'style',  'type' => 'select',   'label' => 'Darstellung', 'default' => 'box', 'main' => true, 'options' => ['box' => 'Kasten', 'glow' => 'Karte mit Verlauf (z. B. Bildnachweis)', 'bar' => 'Seitenlinie', 'hud' => 'HUD (abgeschrägte Ecken, Monospace)']],
            ['key' => 'bgFill', 'type' => 'select',   'label' => 'Hintergrund', 'default' => 'clear', 'main' => true, 'options' => ['clear' => 'Transparent (nur Farbschimmer)', 'glass' => 'Milchglas (Hintergrund verschwommen)',
                'half' => 'Halb deckend', 'solid' => 'Deckend']],
            ['key' => 'title',  'type' => 'text',     'label' => 'Titel', 'default' => 'Gut zu wissen', 'main' => true],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text', 'default' => 'Rohdaten (RAW) gibt es auf Wunsch gegen Aufpreis.', 'main' => true],
            ['key' => 'url',    'type' => 'url',      'label' => 'Link (optional)', 'default' => ''],
            ['key' => 'urlLabel','type' => 'text',    'label' => 'Link – Beschriftung', 'default' => 'Mehr erfahren'],
            ['key' => 'close',  'type' => 'checkbox', 'label' => 'Besucher können den Hinweis schließen (merkt sich der Browser)', 'default' => false],
            ['key' => 'until',  'type' => 'date',     'label' => 'Anzeigen bis (optional – danach automatisch ausgeblendet)', 'default' => ''],
            ['key' => 'popup',  'type' => 'text',     'label' => 'Symbol öffnet Pop-up (Name des Pop-ups, z. B. info – leer = Symbol nicht klickbar)', 'default' => ''],
        ],
    ],
    // Pop-up: öffnet sich beim Betreten der Seite, über einen eigenen Knopf („i“) oder über jeden Link auf #Name (Verhalten: blocks.js → popup)
    'popup' => [
        'label' => 'Pop-up', 'icon' => 'layers', 'desc' => 'Fenster über der Seite – beim Betreten, über einen „i“-Knopf oder über Links auf #Name',
        'fields' => [
            ['key' => 'trigger',  'type' => 'select',   'label' => 'Öffnet sich', 'default' => 'button', 'main' => true, 'options' => ['button' => 'Über einen Knopf an dieser Stelle (z. B. „i“)', 'enter' => 'Beim Betreten der Seite', 'link' => 'Nur über Links auf #Name']],
            ['key' => 'name',     'type' => 'text',     'label' => 'Name für Links (Knöpfe/Links mit dem Ziel #Name öffnen das Pop-up, z. B. #info)', 'default' => 'info', 'main' => true],
            ['key' => 'btnStyle', 'type' => 'select',   'label' => 'Knopf', 'default' => 'info', 'showIf' => ['trigger', 'button'], 'options' => ['info' => 'Rundes „i“', 'chip' => '„i“ mit Text', 'btn' => 'Normaler Knopf']],
            ['key' => 'btnLabel', 'type' => 'text',     'label' => 'Knopf – Text', 'default' => 'Mehr Infos', 'showIf' => ['trigger', 'button']],
            ['key' => 'btnAlign', 'type' => 'select',   'label' => 'Knopf – Ausrichtung', 'default' => 'left', 'showIf' => ['trigger', 'button'], 'options' => ['left' => 'Links', 'center' => 'Mitte', 'right' => 'Rechts']],
            ['key' => 'delay',    'type' => 'select',   'label' => 'Verzögerung', 'default' => '1', 'showIf' => ['trigger', 'enter'], 'options' => ['0' => 'Sofort', '1' => '1 s', '3' => '3 s', '5' => '5 s', '10' => '10 s', '30' => '30 s']],
            ['key' => 'freq',     'type' => 'select',   'label' => 'Wie oft', 'default' => 'session', 'showIf' => ['trigger', 'enter'], 'options' => ['always' => 'Bei jedem Seitenaufruf', 'session' => 'Einmal pro Besuch', 'once' => 'Nur einmal (merkt sich der Browser)']],
            ['key' => 'kind',     'type' => 'select',   'label' => 'Art', 'default' => 'info', 'main' => true, 'options' => ['info' => 'Info (blau, i)', 'warn' => 'Warnung (gelb, Dreieck)', 'alert' => 'Achtung (rot, !)', 'ok' => 'Erfolg (grün, Haken)', 'accent' => 'Akzent (Akzentfarbe)', 'plain' => 'Neutral (ohne Symbol)']],
            ['key' => 'size',     'type' => 'select',   'label' => 'Größe', 'default' => 'm', 'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
            ['key' => 'image',    'type' => 'image',    'label' => 'Bild oben (optional)', 'default' => ''],
            ['key' => 'title',    'type' => 'text',     'label' => 'Titel', 'default' => 'Gut zu wissen', 'main' => true],
            ['key' => 'text',     'type' => 'textarea', 'label' => 'Text', 'default' => 'Hier steht der Inhalt des Pop-ups – mit **fett**, Listen und [Links](/kontakt).', 'main' => true],
            ['key' => 'btn_label','type' => 'text',     'label' => 'Knopf im Pop-up – Text (optional)', 'default' => ''],
            ['key' => 'btn_url',  'type' => 'url',      'label' => 'Knopf im Pop-up – Link', 'default' => ''],
            ['key' => 'closeLabel','type' => 'text',    'label' => 'Schließen-Knopf – Text (leer = nur ×)', 'default' => 'Verstanden'],
        ],
    ],
    'map' => [
        'label' => 'Karte / Standort', 'icon' => 'pin', 'desc' => 'Karte mit Adresse und Routen-Link – lädt erst nach Klick (Datenschutz)',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Standort'],
            ['key' => 'title',   'type' => 'text',     'label' => 'Überschrift', 'default' => ''],
            ['key' => 'style',   'type' => 'select',   'label' => 'Darstellung', 'default' => 'side', 'main' => true, 'options' => ['big' => 'Karte groß', 'side' => 'Karte + Adresse daneben']],
            ['key' => 'name',    'type' => 'text',     'label' => 'Name des Ortes', 'default' => 'Unser Standort', 'main' => true],
            ['key' => 'address', 'type' => 'textarea', 'label' => 'Adresse (mehrere Zeilen)', 'default' => "Nürburgring Boulevard\n53520 Nürburg", 'main' => true, 'plain' => true],
            ['key' => 'query',   'type' => 'text',     'label' => 'Suche für die Karte (leer = Adresse, z. B. „Nürburgring“)', 'default' => ''],
            ['key' => 'lat',     'type' => 'text',     'label' => 'Breitengrad (optional, z. B. 50.3356) – mit Längengrad wird OpenStreetMap genutzt', 'default' => ''],
            ['key' => 'lon',     'type' => 'text',     'label' => 'Längengrad (optional, z. B. 6.9475)', 'default' => ''],
            ['key' => 'height',  'type' => 'select',   'label' => 'Höhe der Karte', 'default' => 'm', 'options' => ['s' => 'Niedrig', 'm' => 'Mittel', 'l' => 'Hoch']],
            ['key' => 'route',   'type' => 'checkbox', 'label' => 'Knopf „Route planen“ (öffnet Google Maps)', 'default' => true],
        ],
    ],
    'marquee' => [
        'label' => 'Laufschrift', 'icon' => 'arrow', 'desc' => 'Großer durchlaufender Text zwischen Abschnitten – hält an bei „Weniger Bewegung“',
        'fields' => [
            ['key' => 'text',  'type' => 'textarea', 'label' => 'Texte – einer je Zeile (laufen nacheinander durch)', 'default' => "We create moments\nMotorsport\nEvents", 'main' => true, 'plain' => true],
            ['key' => 'style', 'type' => 'select',   'label' => 'Darstellung', 'default' => 'full', 'main' => true, 'options' => ['full' => 'Voll (Schrift gefüllt)', 'outline' => 'Kontur (abwechselnd mit Akzentfarbe)', 'band' => 'Schräges Band in Akzentfarbe']],
            ['key' => 'size',  'type' => 'select',   'label' => 'Schriftgröße', 'default' => 'l', 'options' => ['m' => 'Mittel', 'l' => 'Groß', 'xl' => 'Sehr groß']],
            ['key' => 'speed', 'type' => 'select',   'label' => 'Tempo', 'default' => 'normal', 'options' => ['slow' => 'Langsam', 'normal' => 'Normal', 'fast' => 'Schnell']],
            ['key' => 'dir',   'type' => 'select',   'label' => 'Richtung', 'default' => 'left', 'options' => ['left' => 'Nach links', 'right' => 'Nach rechts']],
            ['key' => 'frame', 'type' => 'checkbox', 'label' => 'Glas-Effekt', 'default' => false, 'designOnly' => true],   // Design → Farben
        ],
    ],
    'social' => [
        'label' => 'Social-Media-Leiste', 'icon' => 'share', 'desc' => 'Alle Kanäle als Buttons, Symbole oder Kacheln – mit Follower-Zahl (optional)',
        'fields' => [
            ['key' => 'showHead', 'type' => 'checkbox', 'label' => 'Überschrift anzeigen (aus = nur die Kanäle, z. B. ohne „Folge uns“)', 'default' => true, 'main' => true],
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => '', 'showIf' => ['showHead', true]],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => 'Folge uns', 'showIf' => ['showHead', true]],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'buttons', 'main' => true, 'options' => ['buttons' => 'Buttons (Symbol + Name)', 'icons' => 'Nur Symbole (rund)', 'tiles' => 'Kacheln (mit Follower-Zahl)']],
            ['key' => 'align',  'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'center', 'options' => ['center' => 'Mittig', 'left' => 'Links']],
            // Größe gilt für den ganzen Baustein: Kasten-Höhe (Innenabstand), Überschrift, Kanäle
            ['key' => 'size',   'type' => 'select', 'label' => 'Größe (Höhe des Bausteins, Überschrift und Kanäle)', 'default' => 'm', 'main' => true, 'options' => ['xs' => 'Sehr klein', 's' => 'Klein', 'm' => 'Normal', 'l' => 'Groß', 'xl' => 'Sehr groß']],
            ['key' => 'layout', 'type' => 'select', 'label' => 'Aufbau', 'default' => 'stack', 'main' => true, 'options' => ['stack' => 'Überschrift über den Kanälen', 'inline' => 'Eine Zeile: Überschrift neben den Kanälen (sehr flach)']],
            ['key' => 'fill',   'type' => 'checkbox', 'label' => 'Über die ganze Breite verteilen (Kacheln und Buttons teilen sich die Breite)', 'default' => false, 'main' => true],
            ['key' => 'items',  'type' => 'list',   'label' => 'Kanäle', 'item' => 'Kanal', 'max' => 12, 'fields' => [
                ['key' => 'net',   'type' => 'select', 'label' => 'Kanal', 'default' => 'instagram', 'options' => ['instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'x' => 'X (Twitter)', 'linkedin' => 'LinkedIn', 'twitch' => 'Twitch',
                    'discord' => 'Discord', 'threads' => 'Threads', 'bluesky' => 'Bluesky', 'pinterest' => 'Pinterest', 'vimeo' => 'Vimeo', 'spotify' => 'Spotify', 'github' => 'GitHub',
                    'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'mail' => 'E-Mail', 'phone' => 'Telefon', 'web' => 'Website', 'custom' => 'Eigener Kanal (frei: Name, Symbol, Link)']],
                ['key' => 'url',   'type' => 'url',    'label' => 'Link (E-Mail-Adresse oder Telefonnummer ohne Leerzeichen, z. B. +49561123456, gehen auch direkt)', 'default' => ''],
                ['key' => 'label', 'type' => 'text',   'label' => 'Name (leer = Name des Kanals; bei „Eigener Kanal“ z. B. „Discord-Server“)', 'default' => ''],
                // nur „Eigener Kanal“: Symbol aus den Website-Symbolen (Kette = automatisch am Link erkennen) oder eigenes Logo
                ['key' => 'icon',    'type' => 'icon',  'label' => 'Symbol (Kette = automatisch am Link erkannt, z. B. Discord)', 'default' => 'link', 'showIf' => ['net', 'custom']],
                ['key' => 'iconImg', 'type' => 'image', 'label' => 'Eigenes Logo (optional, ersetzt das Symbol – am besten quadratisch, PNG mit transparentem Hintergrund)', 'default' => '', 'showIf' => ['net', 'custom']],
                ['key' => 'note',  'type' => 'text',   'label' => 'Zusatz (optional, z. B. 12,4 Tsd. Follower)', 'default' => ''],
            ], 'items' => [
                ['net' => 'instagram', 'url' => '', 'label' => '', 'note' => ''],
                ['net' => 'youtube', 'url' => '', 'label' => '', 'note' => ''],
                ['net' => 'mail', 'url' => '', 'label' => '', 'note' => 'Anfrage'],
            ]],
        ],
    ],
    'pano' => [
        'label' => '360°-Panorama', 'icon' => 'globe', 'desc' => 'Rundum-Bild zum Ziehen (Maus/Finger), dreht sich langsam von selbst – z. B. Boxengasse oder Fahrerlager',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => ''],
            ['key' => 'image',  'type' => 'image',    'label' => 'Panorama-Bild (sehr breit, z. B. 6000 × 1500 px; 360°-Aufnahmen laufen nahtlos)', 'default' => '', 'main' => true],
            ['key' => 'height', 'type' => 'select',   'label' => 'Höhe', 'default' => 'm', 'options' => ['s' => 'Niedrig', 'm' => 'Mittel', 'l' => 'Hoch']],
            ['key' => 'auto',   'type' => 'checkbox', 'label' => 'Dreht sich langsam von selbst (hält beim Ziehen an)', 'default' => true],
            ['key' => 'loop',   'type' => 'checkbox', 'label' => 'Rundum (360° – Bildende schließt an den Anfang an)', 'default' => true],
            ['key' => 'caption','type' => 'text',     'label' => 'Bildunterschrift (optional)', 'default' => ''],
        ],
    ],
    // Erweitertes Bild: Panorama-Modi wie bei DJI-Drohnen – Kugel (360° × 180°, echtes Umsehen per WebGL), Little Planet,
    // 180°, Weitwinkel, Vertikal. Verhalten: assets/js/xpano.js (lädt site.js nur, wenn der Baustein auf der Seite ist)
    'xpano' => [
        'label' => 'Erweitertes Bild', 'icon' => 'camera', 'desc' => 'Panoramas und Kugel-Panoramen (DJI: Kugel, 180°, Weitwinkel, Vertikal) – umsehen per Ziehen, Little Planet, Vollbild',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => ''],
            ['key' => 'image',  'type' => 'image',    'label' => 'Bild (DJI „Kugel“: das 2:1-Bild, z. B. 8192 × 4096 px; 180°/Weitwinkel/Vertikal: das zusammengesetzte Panorama-JPG)', 'default' => '', 'main' => true],
            ['key' => 'mode',   'type' => 'select',   'label' => 'Art', 'default' => 'auto', 'main' => true, 'options' => [
                'auto'     => 'Automatisch (nach Seitenverhältnis: 2:1 = Kugel, sehr breit = Panorama, hoch = Vertikal)',
                'sphere'   => 'Kugel 360° (DJI „Kugel“) – rundum und nach oben/unten umsehen',
                'planet'   => 'Little Planet (DJI „Kugel“ als Mini-Planet) – zum Drehen ziehen',
                'p180'     => 'Panorama 180° (DJI „180°“) – seitlich ziehen',
                'wide'     => 'Weitwinkel (DJI „Weitwinkel“) – breites Bild, seitlich ziehen',
                'vertical' => 'Vertikal (DJI „Vertikal“) – schwenkt beim Scrollen von oben nach unten',
            ]],
            ['key' => 'height', 'type' => 'select',   'label' => 'Höhe', 'default' => 'm', 'options' => ['s' => 'Niedrig (320 px)', 'm' => 'Mittel (460 px)', 'l' => 'Hoch (620 px)', 'xl' => 'Fast bildschirmfüllend']],
            ['key' => 'auto',   'type' => 'checkbox', 'label' => 'Bewegt sich langsam von selbst (hält beim Ziehen an)', 'default' => true],
            ['key' => 'intro',  'type' => 'checkbox', 'label' => 'Kugel: startet als Little Planet und taucht dann ins Bild ein', 'default' => true, 'showIf' => ['mode', ['auto', 'sphere']]],
            ['key' => 'yaw',    'type' => 'number',   'label' => 'Kugel/Planet: Blickrichtung zu Beginn in Grad (0 = Bildmitte)', 'default' => '', 'min' => -180, 'max' => 180, 'unit' => '', 'showIf' => ['mode', ['auto', 'sphere', 'planet']]],
            ['key' => 'alt',    'type' => 'text',     'label' => 'Bildbeschreibung (für Barrierefreiheit)', 'default' => ''],
            ['key' => 'caption','type' => 'text',     'label' => 'Bildunterschrift (optional)', 'default' => ''],
            ['key' => 'credit', 'type' => 'text',     'label' => 'Bildnachweis', 'default' => CREDIT_E5],
        ],
    ],
    /* ---------- Bento-Raster, Polaroid-Stapel, Ablauf in Schritten ---------- */
    'bento' => [
        'label' => 'Bento-Raster', 'icon' => 'grid', 'desc' => 'Bilder in gemischten Größen (groß, breit, klein) mit Titel darauf – Klick öffnet die Großansicht oder einen Link',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'bento', 'main' => true, 'options' => ['bento' => 'Bento (4 Spalten: groß, breit, klein)', 'mosaic' => 'Mosaik (6 Spalten, mehr Abwechslung)']],
            ['key' => 'height', 'type' => 'select', 'label' => 'Zeilenhöhe', 'default' => 'm', 'options' => ['s' => 'Niedrig', 'm' => 'Mittel', 'l' => 'Hoch']],
            ['key' => 'items',  'type' => 'list',   'label' => 'Kacheln', 'item' => 'Kachel', 'max' => 18, 'fields' => [
                ['key' => 'image', 'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ['key' => 'title', 'type' => 'text',  'label' => 'Titel auf dem Bild (optional)', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',  'label' => 'Bildbeschreibung (leer = Titel)', 'default' => '', 'showIf' => ['image', '!']],
                ['key' => 'url',   'type' => 'url',   'label' => 'Link (optional – sonst öffnet der Klick die Großansicht)', 'default' => ''],
            ], 'items' => [
                ['image' => '', 'title' => '24h Nürburgring', 'url' => ''], ['image' => '', 'title' => 'Boxengasse', 'url' => ''], ['image' => '', 'title' => 'Portrait', 'url' => ''],
                ['image' => '', 'title' => 'Cosplay', 'url' => ''], ['image' => '', 'title' => 'Drohne', 'url' => ''], ['image' => '', 'title' => 'Nachtrennen', 'url' => ''],
            ]],
        ],
    ],
    'polaroid' => [
        'label' => 'Polaroid-Stapel', 'icon' => 'image', 'desc' => 'Fotos als Sofortbilder mit Handschrift – im Stapel zum Durchklicken oder locker gestreut',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => 'Behind the Scenes'],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'stack', 'main' => true, 'options' => ['stack' => 'Stapel (Klick legt das oberste Bild nach hinten)', 'scatter' => 'Gestreut (Klick öffnet die Großansicht)']],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text daneben (optional – ohne Text steht der Stapel mittig)', 'default' => ''],
            ['key' => 'items',  'type' => 'list',   'label' => 'Fotos', 'item' => 'Foto', 'max' => 12, 'fields' => [
                ['key' => 'image',   'type' => 'image', 'label' => 'Foto', 'default' => ''],
                ['key' => 'caption', 'type' => 'text',  'label' => 'Unterschrift (Handschrift)', 'default' => ''],
                ['key' => 'alt',     'type' => 'text',  'label' => 'Bildbeschreibung (leer = Unterschrift)', 'default' => '', 'showIf' => ['image', '!']],
            ], 'items' => [
                ['image' => '', 'caption' => 'Boxenstopp'], ['image' => '', 'caption' => 'Startaufstellung'], ['image' => '', 'caption' => 'Nacht am Ring'],
            ]],
        ],
    ],
    'steps' => [
        'label' => 'Ablauf in Schritten', 'icon' => 'arrow', 'desc' => 'Nummerierte Schritte nebeneinander (01, 02, 03 …) – z. B. „So läuft eine Buchung ab“',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => 'So einfach geht\'s', 'main' => true],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => 'In vier Schritten zu deinen Bildern', 'main' => true],
            ['key' => 'style',  'type' => 'select', 'label' => 'Darstellung', 'default' => 'cards', 'main' => true, 'options' => ['cards' => 'Karten (mit Verbindungsstrich)', 'line' => 'Linie (schlicht, Fortschritt oben)']],
            ['key' => 'icons',  'type' => 'checkbox', 'label' => 'Symbol statt Nummer anzeigen (je Schritt wählbar)', 'default' => false],
            ['key' => 'items',  'type' => 'list',   'label' => 'Schritte', 'item' => 'Schritt', 'max' => 6, 'fields' => [
                ['key' => 'icon',  'type' => 'icon',     'label' => 'Symbol (nur mit „Symbol statt Nummer“)', 'default' => 'check'],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel', 'default' => 'Schritt'],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
            ], 'items' => [
                ['icon' => 'mail', 'title' => 'Anfrage', 'text' => 'Formular ausfüllen oder anrufen.'],
                ['icon' => 'phone', 'title' => 'Absprache', 'text' => 'Kurzes Vorgespräch, Angebot.'],
                ['icon' => 'camera', 'title' => 'Shooting', 'text' => 'Wir sind vor Ort.'],
                ['icon' => 'download', 'title' => 'Lieferung', 'text' => 'Online-Galerie in 3–7 Tagen.'],
            ]],
            ['key' => 'btn_label', 'type' => 'text', 'label' => 'Button darunter (optional)', 'default' => ''],
            ['key' => 'btn_url',   'type' => 'url',  'label' => 'Button – Link', 'default' => ''],
        ],
    ],
    /* ---------- Neue Bausteine aus der Ideen-Liste (Optik .pb-lp/.pb-ex/.pb-sg/.pb-st/.pb-px/.pb-hs/.pb-bk/.pb-pr/.pb-live in site.css,
       Verhalten blocks.js → loupe, story, parallax, hscroll, booking, press, live) ---------- */
    'loupe' => [
        'label' => 'Bild mit Lupe', 'icon' => 'search', 'desc' => 'Großes Foto mit Lupe – Maus darüber (am Handy: Finger halten) zeigt Details vergrößert',
        'fields' => [
            ['key' => 'kicker',  'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',   'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'image',   'type' => 'image',  'label' => 'Bild (möglichst groß, z. B. 4000 px breit – sonst wird die Lupe unscharf)', 'default' => '', 'main' => true],
            ['key' => 'alt',     'type' => 'text',   'label' => 'Bildbeschreibung (für Suchmaschinen und Screenreader)', 'default' => ''],
            ['key' => 'zoom',    'type' => 'select', 'label' => 'Vergrößerung', 'default' => '2.5', 'main' => true, 'options' => ['2' => '2-fach', '2.5' => '2,5-fach', '3' => '3-fach', '4' => '4-fach']],
            ['key' => 'lens',    'type' => 'select', 'label' => 'Größe der Lupe', 'default' => 'm', 'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
            ['key' => 'ratio',   'type' => 'select', 'label' => 'Bildformat', 'default' => 'auto', 'options' => ['auto' => 'Wie das Bild', '16x9' => 'Breit (16:9)', '21x9' => 'Kino (21:9)', '3x2' => 'Foto (3:2)']],
            ['key' => 'tag',     'type' => 'checkbox', 'label' => 'Hinweis „Lupe“ in der Bildecke', 'default' => true],
            ['key' => 'caption', 'type' => 'text',   'label' => 'Bildunterschrift (optional)', 'default' => ''],
        ],
    ],
    'story' => [
        'label' => 'Foto-Story', 'icon' => 'image', 'desc' => 'Reportage: das Bild bleibt stehen und wechselt beim Scrollen, Text-Karten gleiten darüber',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'side',   'type' => 'select', 'label' => 'Text-Karten', 'default' => 'left', 'main' => true, 'options' => ['left' => 'Links', 'right' => 'Rechts', 'center' => 'Mittig']],
            ['key' => 'height', 'type' => 'select', 'label' => 'Bildhöhe', 'default' => 'm', 'options' => ['m' => 'Mittel (65 % der Bildschirmhöhe)', 'l' => 'Groß (80 %)']],
            ['key' => 'items',  'type' => 'list',   'label' => 'Kapitel', 'item' => 'Kapitel', 'max' => 12, 'fields' => [
                ['key' => 'image', 'type' => 'image',    'label' => 'Bild', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',     'label' => 'Bildbeschreibung (leer = Titel)', 'default' => ''],
                ['key' => 'title', 'type' => 'text',     'label' => 'Titel (z. B. Uhrzeit oder Ort)', 'default' => ''],
                ['key' => 'text',  'type' => 'textarea', 'label' => 'Text', 'default' => ''],
            ], 'items' => [
                ['image' => '', 'alt' => '', 'title' => '05:30 Uhr', 'text' => 'Ankunft im Fahrerlager, Nebel über der Nordschleife.'],
                ['image' => '', 'alt' => '', 'title' => '15:30 Uhr', 'text' => 'Start: die Fahrzeuge rollen in die Einführungsrunde.'],
                ['image' => '', 'alt' => '', 'title' => '03:00 Uhr', 'text' => 'Nachtrennen – Bremsscheiben glühen.'],
            ]],
        ],
    ],
    'parallax' => [
        'label' => 'Parallax-Ebenen', 'icon' => 'layers', 'desc' => 'Hintergrund, Schriftzug und Vordergrundbild bewegen sich beim Scrollen unterschiedlich schnell',
        'fields' => [
            ['key' => 'bg',     'type' => 'image',  'label' => 'Hintergrundbild', 'default' => '', 'main' => true],
            ['key' => 'text',   'type' => 'text',   'label' => 'Großer Schriftzug (Mitte-Ebene)', 'default' => 'NORDSCHLEIFE', 'main' => true],
            ['key' => 'front',  'type' => 'image',  'label' => 'Vordergrundbild (optional – am besten freigestelltes PNG, z. B. ein Auto)', 'default' => ''],
            ['key' => 'frontStyle', 'type' => 'select', 'label' => 'Vordergrundbild', 'default' => 'card', 'showIf' => ['front', '!'], 'options' => ['card' => 'Als Foto mit Schatten', 'cut' => 'Freigestellt (ohne Rahmen)']],
            ['key' => 'sub',    'type' => 'text',   'label' => 'Kleiner Text unten (optional)', 'default' => ''],
            ['key' => 'height', 'type' => 'select', 'label' => 'Höhe', 'default' => 'm', 'options' => ['s' => 'Niedrig', 'm' => 'Mittel', 'l' => 'Hoch']],
            ['key' => 'depth',  'type' => 'select', 'label' => 'Stärke der Bewegung', 'default' => 'm', 'options' => ['s' => 'Dezent', 'm' => 'Normal', 'l' => 'Stark']],
            ['key' => 'shade',  'type' => 'select', 'label' => 'Abdunklung des Hintergrunds', 'default' => 'medium', 'options' => ['light' => 'Leicht', 'medium' => 'Mittel', 'strong' => 'Stark']],
        ],
    ],
    'hscroll' => [
        'label' => 'Horizontales Scroll-Band', 'icon' => 'arrow', 'desc' => 'Beim Herunterscrollen wandern die Bilder seitlich durch – das Band bleibt dabei stehen',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',   'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',   'label' => 'Überschrift', 'default' => ''],
            ['key' => 'ratio',  'type' => 'select', 'label' => 'Bildformat', 'default' => '4x3', 'options' => ['4x3' => 'Quer (4:3)', '16x9' => 'Breit (16:9)', '4x5' => 'Hochformat (4:5)']],
            ['key' => 'count',  'type' => 'checkbox', 'label' => 'Nummer in der Bildecke (01 / 07)', 'default' => true],
            ['key' => 'images', 'type' => 'list',   'label' => 'Bilder', 'item' => 'Bild', 'max' => 20, 'fields' => [
                ['key' => 'image',   'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ['key' => 'alt',     'type' => 'text',  'label' => 'Bildbeschreibung', 'default' => ''],
                ['key' => 'caption', 'type' => 'text',  'label' => 'Bildunterschrift (optional)', 'default' => ''],
            ]],
        ],
    ],
    'booking' => [
        'label' => 'Termin-Anfrage', 'icon' => 'calendar', 'desc' => 'Kalender mit belegten Tagen – Besucher wählen einen freien Tag und senden eine Anfrage (landet bei „Anfragen“)',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Termin anfragen'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Wann dürfen wir kommen?', 'main' => true],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text (optional)', 'default' => ''],
            ['key' => 'kinds',  'type' => 'textarea', 'label' => 'Arten zur Auswahl – eine je Zeile', 'default' => "Motorsport-Event\nFahrzeug-Shooting\nPortrait\nSonstiges", 'plain' => true],
            ['key' => 'events', 'type' => 'checkbox', 'label' => 'Termine aus allen „Termine“-Bausteinen automatisch als belegt markieren', 'default' => true, 'main' => true],
            ['key' => 'weekend','type' => 'select',   'label' => 'Wochentage', 'default' => 'all', 'options' => ['all' => 'Alle Tage wählbar', 'weekend' => 'Nur Wochenende (Fr–So)', 'weekday' => 'Nur Werktage (Mo–Fr)']],
            ['key' => 'lead',   'type' => 'select',   'label' => 'Frühestens wählbar', 'default' => '1', 'options' => ['0' => 'Ab heute', '1' => 'Ab morgen', '3' => 'In 3 Tagen', '7' => 'In einer Woche', '14' => 'In zwei Wochen']],
            ['key' => 'months', 'type' => 'select',   'label' => 'Wie weit im Voraus', 'default' => '12', 'options' => ['3' => '3 Monate', '6' => '6 Monate', '12' => '12 Monate', '24' => '24 Monate']],
            ['key' => 'busy',   'type' => 'list',     'label' => 'Belegte Zeiträume (zusätzlich)', 'item' => 'Zeitraum', 'max' => 120, 'fields' => [
                ['key' => 'from', 'type' => 'date', 'label' => 'Von', 'default' => ''],
                ['key' => 'to',   'type' => 'date', 'label' => 'Bis (leer = nur ein Tag)', 'default' => ''],
                ['key' => 'note', 'type' => 'text', 'label' => 'Notiz (nur hier sichtbar, nicht auf der Website)', 'default' => ''],
            ]],
            ['key' => 'btn',    'type' => 'text',     'label' => 'Knopf – Text', 'default' => 'Anfrage senden'],
        ],
    ],
    'press' => [
        'label' => 'Presse-Download', 'icon' => 'download', 'desc' => 'Pressebilder zum Anhaken – Besucher laden die ausgewählten Bilder in voller Größe als ZIP',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Presse'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Pressebilder', 'main' => true],
            ['key' => 'text',   'type' => 'textarea', 'label' => 'Text (z. B. Nutzungsbedingungen, Bildnachweis)', 'default' => 'Frei für redaktionelle Berichterstattung mit Bildnachweis.'],
            ['key' => 'zipName','type' => 'text',     'label' => 'Name der ZIP-Datei (ohne .zip)', 'default' => 'Pressebilder'],
            ['key' => 'columns','type' => 'select',   'label' => 'Spalten', 'default' => '4', 'options' => ['3' => '3', '4' => '4', '5' => '5']],
            ['key' => 'images', 'type' => 'list',     'label' => 'Bilder (aus der Mediathek – geladen wird das Original)', 'item' => 'Bild', 'max' => 60, 'fields' => [
                ['key' => 'image', 'type' => 'image', 'label' => 'Bild', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',  'label' => 'Bildbeschreibung / Dateiname im ZIP (optional)', 'default' => ''],
            ]],
        ],
    ],
    'live' => [
        'label' => 'Live-Status', 'icon' => 'bolt', 'desc' => 'Pulsierender Hinweis „Heute vor Ort …“ – erscheint nur im eingestellten Zeitraum oder während eines Termins',
        'fields' => [
            ['key' => 'source', 'type' => 'select',   'label' => 'Wann sichtbar', 'default' => 'range', 'main' => true, 'rerender' => true, 'options' => ['range' => 'Im eingestellten Zeitraum', 'events' => 'Automatisch, solange ein Termin läuft (aus den „Termine“-Bausteinen)', 'always' => 'Immer']],
            ['key' => 'from',   'type' => 'date',     'label' => 'Von (Datum)', 'default' => '', 'showIf' => ['source', 'range']],
            ['key' => 'fromT',  'type' => 'text',     'label' => 'Von (Uhrzeit, optional, z. B. 06:00)', 'default' => '', 'showIf' => ['source', 'range'], 'main' => true],
            ['key' => 'to',     'type' => 'date',     'label' => 'Bis (Datum)', 'default' => '', 'showIf' => ['source', 'range']],
            ['key' => 'toT',    'type' => 'text',     'label' => 'Bis (Uhrzeit, optional, z. B. 22:00)', 'default' => '', 'showIf' => ['source', 'range'], 'main' => true],
            ['key' => 'label',  'type' => 'text',     'label' => 'Kennung vor dem Titel', 'default' => 'Heute vor Ort'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Titel (bei „Automatisch“: leer = Name und Ort des Termins)', 'default' => 'Nürburgring · 24h-Rennen', 'main' => true],
            ['key' => 'text',   'type' => 'text',     'label' => 'Text darunter (optional)', 'default' => 'Fotos und Stories kommen live.'],
            ['key' => 'dates',  'type' => 'checkbox', 'label' => 'Zeitraum anzeigen (z. B. „15.05. – 16.05.“)', 'default' => true],
            ['key' => 'url',    'type' => 'url',      'label' => 'Link (optional, z. B. Instagram oder Galerie)', 'default' => ''],
            ['key' => 'urlLabel','type' => 'text',    'label' => 'Link – Beschriftung', 'default' => 'Zu den Fotos'],
            ['key' => 'color',  'type' => 'select',   'label' => 'Farbe des Punkts', 'default' => 'red', 'options' => ['red' => 'Rot (Live)', 'accent' => 'Akzentfarbe', 'green' => 'Grün']],
        ],
    ],
    // Musik: zeigt die Hintergrundmusik (Einstellungen → Musik) als Waveform – nur sichtbar, solange dort Musik an ist (pb_wave_track)
    'wave' => [
        'label' => 'Musik (Waveform)', 'icon' => 'music', 'desc' => 'Zeigt die laufende Hintergrundmusik als Waveform – nur aktiv, wenn unter Einstellungen → Musik eine Musik eingestellt ist',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => 'Musik'],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift (optional)', 'default' => ''],
            ['key' => 'track',  'type' => 'text',     'label' => 'Name des Titels (frei änderbar, leer = kein Name – der Dateiname wird nie angezeigt)', 'default' => 'Hintergrundmusik'],
            ['key' => 'style',  'type' => 'select',   'label' => 'Darstellung', 'default' => 'wave', 'main' => true,
                'options' => ['wave' => 'Waveform des ganzen Titels – füllt sich mit dem Fortschritt', 'live' => 'Live – Balken bewegen sich zur Musik']],
            ['key' => 'height', 'type' => 'select',   'label' => 'Höhe', 'default' => 'm', 'options' => ['s' => 'Flach', 'm' => 'Mittel', 'l' => 'Hoch']],
            ['key' => 'mirror', 'type' => 'checkbox', 'label' => 'Gespiegelt (Balken nach oben und unten)', 'default' => true],
            ['key' => 'time',   'type' => 'checkbox', 'label' => 'Laufzeit anzeigen (z. B. 1:23 / 3:45)', 'default' => true],
        ],
    ],
    // API-Daten: JSON einer fremden API anzeigen (Abruf auf dem Server mit Zwischenspeicher, inc/extapi.php)
    'apifeed' => [
        'label' => 'API-Daten', 'icon' => 'link', 'desc' => 'Daten einer fremden API (JSON) als Karten, Liste, Tabelle oder Kennzahlen anzeigen',
        'fields' => [
            ['key' => 'kicker', 'type' => 'text',     'label' => 'Kleine Überzeile', 'default' => ''],
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift', 'default' => 'Aktuelle Daten'],
            ['key' => 'url',    'type' => 'url',      'label' => 'Adresse der API (https://…, liefert JSON)', 'default' => '', 'main' => true],
            ['key' => 'auth',   'type' => 'text',     'label' => 'Anmeldung (optional, eine Kopfzeile, z. B. „Authorization: Bearer abc123“) – nur der Server benutzt sie, Besucher sehen sie nie', 'default' => ''],
            ['key' => 'path',   'type' => 'text',     'label' => 'Pfad zur Liste im JSON (z. B. data.items – leer = die ganze Antwort)', 'default' => ''],
            ['key' => 'layout', 'type' => 'select',   'label' => 'Darstellung', 'default' => 'cards', 'main' => true, 'rerender' => true,
                'options' => ['cards' => 'Karten (Bild, Titel, Text)', 'list' => 'Liste (Titel, Zusatz)', 'table' => 'Tabelle (eigene Spalten)', 'stats' => 'Kennzahlen (Werte eines Eintrags)']],
            ['key' => 'fTitle', 'type' => 'text',     'label' => 'Feld für den Titel (z. B. title oder name)', 'default' => 'title', 'showIf' => ['layout', ['cards', 'list']]],
            ['key' => 'fText',  'type' => 'text',     'label' => 'Feld für den Text (optional)', 'default' => '', 'showIf' => ['layout', ['cards', 'list']]],
            ['key' => 'fMeta',  'type' => 'text',     'label' => 'Feld für die Zusatzzeile, z. B. Datum (optional)', 'default' => '', 'showIf' => ['layout', ['cards', 'list']]],
            ['key' => 'fImage', 'type' => 'text',     'label' => 'Feld für die Bildadresse (optional)', 'default' => '', 'showIf' => ['layout', 'cards']],
            ['key' => 'fLink',  'type' => 'text',     'label' => 'Feld für den Link (optional)', 'default' => '', 'showIf' => ['layout', ['cards', 'list']]],
            ['key' => 'cols',   'type' => 'list',     'label' => 'Spalten bzw. Kennzahlen', 'item' => 'Spalte', 'max' => 12, 'default' => [], 'showIf' => ['layout', ['table', 'stats']], 'fields' => [
                ['key' => 'label', 'type' => 'text', 'label' => 'Beschriftung', 'default' => 'Wert'],
                ['key' => 'key',   'type' => 'text', 'label' => 'Feld im JSON (auch Pfad, z. B. stats.points)', 'default' => ''],
            ]],
            ['key' => 'limit',  'type' => 'select',   'label' => 'Höchstens anzeigen', 'default' => '6', 'options' => ['3' => '3', '6' => '6', '9' => '9', '12' => '12', '24' => '24', '50' => '50']],
            ['key' => 'cache',  'type' => 'select',   'label' => 'Neu abrufen alle', 'default' => '15', 'options' => ['5' => '5 Minuten', '15' => '15 Minuten', '60' => '1 Stunde', '360' => '6 Stunden', '1440' => '1 Tag']],
            ['key' => 'images', 'type' => 'checkbox', 'label' => 'Bilder von fremden Adressen anzeigen (Datenschutz: der Bildanbieter sieht dann die IP-Adresse der Besucher)', 'default' => false, 'showIf' => ['layout', 'cards']],
            ['key' => 'empty',  'type' => 'text',     'label' => 'Text, wenn nichts geladen werden kann (leer = Baustein ausblenden)', 'default' => ''],
            ['key' => 'source', 'type' => 'text',     'label' => 'Quellenangabe (optional, z. B. „Daten: openligadb.de“)', 'default' => ''],
        ],
    ],
    // Cover-Regal: hochformatige Cover (2:3) im Raster, Rahmen „Ticket“, Titel beim Darüberfahren,
    // Kopfzeile mit Zähler, Sortieren und Suche (Verhalten: INIT.cover in assets/js/blocks.js)
    'cover' => [
        'label' => 'Cover-Regal', 'icon' => 'grid', 'desc' => 'Hochformatige Cover im Raster wie ein Ticket – mit Zähler, Sortieren und Suche',
        'fields' => [
            ['key' => 'title',  'type' => 'text',     'label' => 'Überschrift (z. B. Projekte)', 'default' => 'Projekte'],
            ['key' => 'items',  'type' => 'list',     'label' => 'Cover', 'item' => 'Cover', 'max' => 60, 'default' => [], 'fields' => [
                ['key' => 'image', 'type' => 'image',  'label' => 'Bild (wird hochkant 2:3 zugeschnitten)', 'default' => ''],
                ['key' => 'title', 'type' => 'text',   'label' => 'Titel', 'default' => 'Neues Cover'],
                ['key' => 'date',  'type' => 'date',   'label' => 'Datum (für „Neueste/Älteste zuerst“)', 'default' => ''],
                ['key' => 'cat',   'type' => 'text',   'label' => 'Kategorie (z. B. Konzert, Messe, Presse – steht auf dem Ticket)', 'default' => ''],
                ['key' => 'place', 'type' => 'text',   'label' => 'Ort / Zusatz (erscheint beim Darüberfahren)', 'default' => ''],
                ['key' => 'flag',  'type' => 'select', 'label' => 'Kennzeichen', 'default' => '', 'options' => ['' => 'Keins', 'new' => 'Neu', 'fav' => '★ Favorit']],
                ['key' => 'url',   'type' => 'url',    'label' => 'Link beim Klick (leer = Bild groß anzeigen)', 'default' => ''],
                ['key' => 'alt',   'type' => 'text',   'label' => 'Bildbeschreibung (für Suchmaschinen und Screenreader)', 'default' => ''],
            ]],
            ['key' => 'size',   'type' => 'select',   'label' => 'Größe der Cover', 'default' => 'm', 'main' => true, 'options' => ['s' => 'S – klein', 'm' => 'M – mittel', 'l' => 'L – groß']],
            ['key' => 'ticket', 'type' => 'checkbox', 'label' => 'Ticket-Design (Einkerbungen, Abriss-Teil mit Kategorie, Datum und Barcode) – aus = schlichtes Cover', 'default' => true, 'main' => true],
            ['key' => 'sort',   'type' => 'select',   'label' => 'Reihenfolge beim Öffnen', 'default' => 'az',
                'options' => ['az' => 'Alphabetisch', 'new' => 'Neueste zuerst', 'old' => 'Älteste zuerst', 'cat' => 'Kategorie', 'list' => 'Wie in der Liste']],
            ['key' => 'count',  'type' => 'checkbox', 'label' => 'Zähler neben der Überschrift, z. B. „(12)“', 'default' => true],
            ['key' => 'sorter', 'type' => 'checkbox', 'label' => 'Menü „Sortieren nach“ für Besucher', 'default' => true],
            ['key' => 'search', 'type' => 'checkbox', 'label' => 'Suchfeld für Besucher', 'default' => true],
            ['key' => 'credit', 'type' => 'text',     'label' => 'Bildnachweis (in der Großansicht)', 'default' => CREDIT_E5],
        ],
    ],
];

/* =====================================================================
   DESIGN – gilt für jeden Baustein (im Editor unter „Design“). Gespeichert in $block['design'],
   leer/„default“ = Aussehen wie bisher. Ausgabe als Hülle <div class="pb-d …"> mit CSS-Variablen.
   ===================================================================== */
/* Schriftarten: eingebaute + alle Dateien aus dem Ordner fonts/ (woff2, woff, ttf, otf).
   Familienname = Dateiname bis zum ersten „-“ bzw. „_“ (z. B. Montserrat-Bold.woff2 → „Montserrat“, fett)
   oder der Unterordner (fonts/Montserrat/*.woff2). Gewicht/Kursiv werden am Dateinamen erkannt. */
// dazu die lokal gespeicherten Schriften aus assets/fonts/ (assets/css/fonts.css, OFL – nichts kommt von Google);
// je Baustein wählbar für Überschrift und Text (früher nur als globales „Schrift-Set“)
const PB_FONTS_BASE = ['default' => 'Standard', 'sans' => 'Text (Standard-Schrift)', 'mono' => 'Mono',
    'barlow' => 'Barlow', 'inter' => 'Inter', 'jetbrains' => 'JetBrains Mono (Code-Optik)'];
const PB_FONT_VARS = ['sans' => 'var(--sp-font)', 'wide' => 'var(--sp-font-wide)', 'mono' => 'var(--sp-font-mono)',
    'barlow' => '"Barlow", var(--sp-font)', 'inter' => '"Inter", var(--sp-font)', 'jetbrains' => '"JetBrains Mono", var(--sp-font-mono)'];

/** Eigene Schriften aus fonts/: ['Familie' => [['url' => …, 'weight' => 400, 'style' => 'normal', 'format' => 'woff2'], …]] */
function custom_fonts(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    $dir = ROOT . '/fonts';
    if (!is_dir($dir)) {
        return $cache;
    }
    $weights = ['hairline' => 100, 'thin' => 100, 'extralight' => 200, 'ultralight' => 200, 'light' => 300, 'regular' => 400, 'normal' => 400, 'book' => 400,
                'medium' => 500, 'semibold' => 600, 'demibold' => 600, 'extrabold' => 800, 'ultrabold' => 800, 'bold' => 700, 'black' => 900, 'heavy' => 900];
    $formats = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype'];
    $files = array_merge(glob($dir . '/*.{woff2,woff,ttf,otf,WOFF2,WOFF,TTF,OTF}', GLOB_BRACE) ?: [], glob($dir . '/*/*.{woff2,woff,ttf,otf,WOFF2,WOFF,TTF,OTF}', GLOB_BRACE) ?: []);
    foreach ($files as $f) {
        $rel = substr($f, strlen($dir) + 1);
        if (!preg_match('~^([A-Za-z0-9 ._-]+/)?[A-Za-z0-9 ._-]+$~', $rel)) {
            continue;   // nur einfache Dateinamen (keine Sonderzeichen in URL/CSS)
        }
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        $base = pathinfo($f, PATHINFO_FILENAME);
        $sub = str_contains($rel, '/') ? dirname($rel) : '';
        $fam = $sub !== '' ? $sub : preg_split('/[-_]/', $base)[0];
        $fam = trim(preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', preg_replace('/[^A-Za-z0-9 ]/', ' ', $fam)));   // „OpenSans“ → „Open Sans“
        if ($fam === '') {
            continue;
        }
        $low = strtolower(str_replace([' ', '-', '_'], '', $sub !== '' ? $base : substr($base, strlen(preg_split('/[-_]/', $base)[0]))));
        $w = 400;
        foreach ($weights as $k => $v) {
            if (str_contains($low, $k)) { $w = $v; break; }
        }
        $cache[$fam][] = ['url' => 'fonts/' . str_replace('%2F', '/', rawurlencode($rel)), 'weight' => $w,
                          'style' => str_contains($low, 'italic') || str_contains($low, 'oblique') ? 'italic' : 'normal', 'format' => $formats[$ext]];
    }
    ksort($cache, SORT_NATURAL | SORT_FLAG_CASE);
    return $cache;
}

/** @font-face-Regeln für alle eigenen Schriften (Browser laden nur, was auf der Seite benutzt wird) */
function custom_fonts_css(): string
{
    $css = '';
    foreach (custom_fonts() as $fam => $files) {
        foreach ($files as $f) {
            $css .= '@font-face{font-family:"' . $fam . '";src:url("' . url($f['url']) . '") format("' . $f['format'] . '");font-weight:' . $f['weight'] . ';font-style:' . $f['style'] . ';font-display:swap}';
        }
    }
    return $css;
}

/** Design-Felder mit den aktuell vorhandenen Schriften */
function block_design(): array
{
    $custom = [];
    foreach (array_keys(custom_fonts()) as $fam) {
        $custom['f:' . $fam] = $fam . ' (eigene Schrift)';
    }
    return array_map(fn($f) => !empty($f['fonts']) ? array_merge($f, ['options' => PB_FONTS_BASE + $custom]) : $f, BLOCK_DESIGN);
}

/** CSS-Wert font-family für einen Schrift-Schlüssel ('' = Standard) */
function pb_font_css(string $k): string
{
    if (isset(PB_FONT_VARS[$k])) {
        return PB_FONT_VARS[$k];
    }
    if (str_starts_with($k, 'f:') && isset(custom_fonts()[substr($k, 2)])) {
        return '"' . substr($k, 2) . '", var(--sp-font)';
    }
    return '';
}

const PB_COLOR_PRESETS =['#2f6bff' => 'Orange', '#ffd400' => 'Gelb', '#e6282a' => 'Rot', '#2f6bff' => 'Blau', '#18a058' => 'Grün', '#ffffff' => 'Weiß', '#131417' => 'Schwarz'];
const BLOCK_DESIGN = [
    ['key' => 'textColor',  'type' => 'select', 'label' => 'Textfarbe', 'default' => 'default', 'rerender' => true,
        'options' => ['default' => 'Standard', 'accent' => 'Akzentfarbe', 'light' => 'Hell (weiß)', 'dark' => 'Dunkel (schwarz)', 'mute' => 'Gedämpft (grau)', 'custom' => 'Eigene Farbe …']],
    ['key' => 'textCustom', 'type' => 'color',  'label' => 'Eigene Textfarbe', 'default' => '#2f6bff', 'options' => PB_COLOR_PRESETS, 'showIf' => ['textColor', 'custom']],
    ['key' => 'bg',         'type' => 'select', 'label' => 'Hintergrund', 'default' => 'default', 'rerender' => true,
        'options' => ['default' => 'Standard (Kasten)', 'none' => 'Ohne Hintergrund (transparent)', 'accent' => 'Akzentfarbe', 'dark' => 'Dunkel', 'light' => 'Hell', 'custom' => 'Eigene Farbe …']],
    ['key' => 'bgCustom',   'type' => 'color',  'label' => 'Eigene Hintergrundfarbe', 'default' => '#131417', 'options' => PB_COLOR_PRESETS, 'showIf' => ['bg', 'custom']],
    // Fläche hinter Bildern/Videos (dunkel bzw. weiß bei Logos) – transparent z. B. für freigestellte PNG-Figuren
    ['key' => 'mediaBg',    'type' => 'select', 'label' => 'Hintergrund hinter Bildern', 'default' => 'default',
        'options' => ['default' => 'Standard (dunkle Fläche)', 'none' => 'Transparent – ohne Fläche und ohne Kasten (für freigestellte PNGs)']],
    ['key' => 'align',      'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'default',
        'options' => ['default' => 'Standard', 'left' => 'Links', 'center' => 'Mittig', 'right' => 'Rechts']],
    ['key' => 'size',       'type' => 'select', 'label' => 'Schriftgröße', 'default' => 'default',
        'options' => ['default' => 'Standard', 's' => 'Klein', 'l' => 'Groß', 'xl' => 'Sehr groß']],
    ['key' => 'textPx',     'type' => 'number', 'label' => 'Textgröße in px (leer = automatisch)', 'default' => '', 'min' => 8, 'max' => 64],
    ['key' => 'headPx',     'type' => 'number', 'label' => 'Überschrift in px (leer = automatisch)', 'default' => '', 'min' => 8, 'max' => 160],
    ['key' => 'fontHead',   'type' => 'select', 'label' => 'Schriftart Überschrift', 'default' => 'default', 'options' => PB_FONTS_BASE, 'fonts' => true],
    ['key' => 'fontText',   'type' => 'select', 'label' => 'Schriftart Text', 'default' => 'default', 'options' => PB_FONTS_BASE, 'fonts' => true],
    ['key' => 'pad',        'type' => 'select', 'label' => 'Innenabstand', 'default' => 'default',
        'options' => ['default' => 'Standard', 's' => 'Kompakt', 'l' => 'Großzügig']],
    ['key' => 'space',      'type' => 'select', 'label' => 'Abstand oben/unten', 'default' => 'default',
        'options' => ['default' => 'Standard', 's' => 'Mehr', 'l' => 'Viel mehr']],
    ['key' => 'width',      'type' => 'select', 'label' => 'Breite', 'default' => 'default',
        'options' => ['default' => 'Volle Breite', 'wide' => 'Etwas schmaler', 'narrow' => 'Schmal (gut für Text)']],
    // Größe (gilt für jeden Baustein): Gesamtgröße skaliert Schrift, Abstände, Knöpfe und Symbole gemeinsam (CSS zoom),
    // Bildhöhe begrenzt Bilder/Videos (zu hohe werden zugeschnitten), Breite in px überstimmt „Breite“
    ['key' => 'scale',      'type' => 'select', 'label' => 'Gesamtgröße', 'default' => 'default',
        // Schlüssel mit „p“: reine Zahlen sortiert JavaScript vor „default“ (Reihenfolge der Knöpfe im Editor)
        'options' => ['default' => 'Standard (100 %)', 'p80' => '80 %', 'p90' => '90 %', 'p110' => '110 %', 'p125' => '125 %']],
    ['key' => 'imgH',       'type' => 'select', 'label' => 'Bilder höchstens', 'default' => 'default',
        'options' => ['default' => 'Automatisch', 's' => 'Klein (240 px hoch)', 'm' => 'Mittel (380 px hoch)', 'l' => 'Groß (560 px hoch)']],
    ['key' => 'scalePct',   'type' => 'number', 'label' => 'Gesamtgröße in % (leer = Auswahl oben)', 'default' => '', 'min' => 50, 'max' => 150],
    ['key' => 'imgPx',      'type' => 'number', 'label' => 'Bildhöhe höchstens in px (leer = Auswahl oben)', 'default' => '', 'min' => 60, 'max' => 1600],
    ['key' => 'maxPx',      'type' => 'number', 'label' => 'Breite höchstens in px (leer = Auswahl „Breite“)', 'default' => '', 'min' => 240, 'max' => 1600],
    ['key' => 'radius',     'type' => 'select', 'label' => 'Ecken', 'default' => 'default',
        'options' => ['default' => 'Standard', 'square' => 'Eckig', 'round' => 'Stark gerundet']],
    ['key' => 'deco',       'type' => 'select', 'label' => 'Verzierung (Strich oben + Punkt)', 'default' => 'default',
        'options' => ['default' => 'Anzeigen', 'off' => 'Ausblenden']],
    ['key' => 'show',       'type' => 'select', 'label' => 'Sichtbar auf', 'default' => 'default',
        'options' => ['default' => 'Allen Geräten', 'desktop' => 'Nur Computer/Tablet', 'mobile' => 'Nur Handy']],
    // Einblend-Effekt beim Hereinscrollen (assets/js/effects.js) – Standard = wie bisher (gestaffeltes Einblenden beim ersten Aufruf)
    ['key' => 'anim',       'type' => 'select', 'label' => 'Einblend-Effekt', 'default' => 'default',
        'options' => ['default' => 'Standard', 'up' => 'Hochgleiten', 'side' => 'Seitlich', 'zoom' => 'Zoomen', 'iris' => 'Blende auf', 'none' => 'Keiner']],
    ['key' => 'animDelay',  'type' => 'select', 'label' => 'Verzögerung', 'default' => 'default',
        'options' => ['default' => 'Keine', '150' => '0,15 s', '300' => '0,3 s', '600' => '0,6 s']],
    ['key' => 'animOnce',   'type' => 'select', 'label' => 'Wiederholen', 'default' => 'default',
        'options' => ['default' => 'Nur einmal', 'always' => 'Jedes Mal beim Hereinscrollen']],
];

/** Design-Werte prüfen; nur Abweichungen vom Standard werden gespeichert */
function pb_clean_design($in): array
{
    $out = [];
    if (!is_array($in)) {
        return $out;
    }
    foreach (block_design() as $f) {
        $v = (string) ($in[$f['key']] ?? '');
        if ($f['type'] === 'number') {   // px-Werte: ganze bzw. halbe Pixel im erlaubten Bereich
            if ($v !== '' && is_numeric($v)) {
                $out[$f['key']] = max($f['min'], min($f['max'], round((float) $v * 2) / 2));
            }
        } elseif ($f['type'] === 'color') {
            if (preg_match('/^#[0-9a-f]{6}$/i', $v)) {
                $out[$f['key']] = strtolower($v);
            }
        } elseif ($v !== 'default' && isset($f['options'][$v])) {
            $out[$f['key']] = $v;
        }
    }
    // eigene Farbe nur behalten, wenn sie auch gewählt ist
    if (($out['textColor'] ?? '') !== 'custom') unset($out['textCustom']);
    if (($out['bg'] ?? '') !== 'custom') unset($out['bgCustom']);
    return $out;
}

/** Baustein-HTML in die Design-Hülle setzen (Klassen + CSS-Variablen) */
function pb_design_wrap(string $html, array $ds): string
{
    if ($html === '' || !$ds) {
        return $html;
    }
    $cls = ['pb-d'];
    $vars = [];
    // „Transparent“: keine Fläche hinter Bildern und zusätzlich Hintergrund „Ohne“ (dunkler Kasten fällt weg) – echte Transparenz.
    // 'bare' = frühere Zwischenstufe „Ohne Kasten“ (gleiches Verhalten)
    if (in_array($ds['mediaBg'] ?? '', ['none', 'bare'], true)) {
        $ds['mediaBg'] = 'none';
        $ds['bg'] = 'none';
        unset($ds['bgCustom']);
        $cls[] = 'mb-bare';
    }
    $ink = ['accent' => 'var(--sp-accent-ink)', 'light' => '#f3f4f5', 'dark' => '#131417', 'mute' => 'var(--sp-mute)'];
    $tc = $ds['textColor'] ?? '';
    $col = $tc === 'custom' ? ($ds['textCustom'] ?? '#2f6bff') : ($ink[$tc] ?? '');   // Standard = vorausgewählte Farbe im Editor
    $bgs = ['none' => 'transparent', 'accent' => 'var(--sp-accent)', 'dark' => '#141518', 'light' => '#f6f6f7'];
    $bg = $ds['bg'] ?? '';
    $bgc = $bg === 'custom' ? ($ds['bgCustom'] ?? '#131417') : ($bgs[$bg] ?? '');
    if ($bgc !== '') {
        $vars[] = '--sp-surface:linear-gradient(' . $bgc . ',' . $bgc . ')';   // als Verlauf, weil .panel sie als Bild-Ebene nutzt
        $cls[] = 'bg-' . $bg;
        // passende Schrift, wenn keine eigene Textfarbe gewählt ist
        if ($col === '') {
            $col = ['accent' => 'var(--sp-on-accent)', 'dark' => '#f3f4f5', 'light' => '#131417'][$bg] ?? '';
            if ($bg === 'custom' && preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $bgc, $m)) {
                $col = (hexdec($m[1]) * 299 + hexdec($m[2]) * 587 + hexdec($m[3]) * 114) / 1000 > 150 ? '#131417' : '#f3f4f5';
            }
        }
    }
    if ($col !== '') {   // alle Schrift-Töne des Bausteins auf die Farbe setzen (gedämpfte Töne etwas blasser)
        $vars[] = '--pb-ink:' . $col;
        $cls[] = 'has-ink';
    }
    // Größen in px und Schriftarten (überstimmen „Schriftgröße“)
    if (isset($ds['textPx'])) { $vars[] = '--pb-tpx:' . $ds['textPx'] . 'px'; $cls[] = 'has-tpx'; }
    if (isset($ds['headPx'])) { $vars[] = '--pb-hpx:' . $ds['headPx'] . 'px'; $cls[] = 'has-hpx'; }
    if (($fh = pb_font_css((string) ($ds['fontHead'] ?? ''))) !== '') { $vars[] = '--pb-fh:' . $fh; $cls[] = 'has-fh'; }
    if (($ft = pb_font_css((string) ($ds['fontText'] ?? ''))) !== '') { $vars[] = '--pb-ft:' . $ft; $cls[] = 'has-ft'; }
    // Größe: Gesamtgröße (% überstimmt die Stufe), Bildhöhe (px überstimmt die Stufe), Breite in px
    $zoom = isset($ds['scalePct']) ? (float) $ds['scalePct'] : (isset($ds['scale']) ? (float) substr((string) $ds['scale'], 1) : 100.0);
    if ($zoom > 0 && abs($zoom - 100) > .01) { $vars[] = '--pb-zoom:' . round($zoom / 100, 4); $cls[] = 'has-zoom'; }
    $imgh = isset($ds['imgPx']) ? (float) $ds['imgPx'] : (['s' => 240, 'm' => 380, 'l' => 560][$ds['imgH'] ?? ''] ?? 0);
    if ($imgh > 0) { $vars[] = '--pb-imgh:' . $imgh . 'px'; $cls[] = 'has-imgh'; }
    if (isset($ds['maxPx'])) { $vars[] = '--pb-maxw:' . $ds['maxPx'] . 'px'; $cls[] = 'has-maxw'; }
    // Einblenden: Verzögerung/Wiederholen nur zusammen mit einem Effekt
    if (!isset($ds['anim']) || $ds['anim'] === 'none') unset($ds['animDelay'], $ds['animOnce']);
    foreach (['align' => 'al', 'size' => 'fs', 'pad' => 'pad', 'space' => 'sp', 'width' => 'w', 'radius' => 'r', 'deco' => 'deco', 'show' => 'only', 'mediaBg' => 'mb', 'anim' => 'an', 'animDelay' => 'ad', 'animOnce' => 'ao'] as $k => $p) {
        if (isset($ds[$k])) {
            $cls[] = $p . '-' . $ds[$k];
        }
    }
    return '<div class="' . e(implode(' ', $cls)) . '"' . ($vars ? ' style="' . e(implode(';', $vars)) . '"' : '') . '>' . $html . '</div>';
}

/* =====================================================================
   PRÜFEN (Server) – nur bekannte Felder, Längen begrenzt, sichere Links
   ===================================================================== */

/** Erlaubt: interne Pfade (kontakt, /blog, #anker), http(s), mailto, tel */
function pb_clean_url(string $u): string
{
    $u = trim($u);
    if ($u === '' || preg_match('/[\s<>"\']/', $u)) {
        return '';
    }
    if (preg_match('~^(https?://|mailto:|tel:)~i', $u)) {
        return mb_substr($u, 0, 500);
    }
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $u) || str_starts_with($u, '//')) {
        return '';   // javascript:, data: usw.
    }
    return mb_substr($u, 0, 300);
}

/** Bilder: aus uploads/ oder https-Adresse */
function pb_clean_image(string $u): string
{
    $u = trim($u);
    if (preg_match('~^uploads/[A-Za-z0-9._-]+\.(jpe?g|png|webp|gif)$~i', $u)) {
        return $u;
    }
    if (preg_match('~^https://[^\s<>"\']+$~i', $u)) {
        return mb_substr($u, 0, 500);
    }
    return '';
}

function pb_clean_field(array $f, $v)
{
    // Einzelwert-Felder: Liste/Objekt (nur bei manipulierten Anfragen möglich) zählt als leer
    if ($f['type'] !== 'list' && $f['type'] !== 'blocks' && !is_scalar($v) && $v !== null) $v = '';
    switch ($f['type']) {
        case 'text':     return mb_substr(trim(strip_tags((string) $v)), 0, 300);
        case 'textarea': return mb_substr(str_replace("\r", '', (string) $v), 0, 10000);
        case 'code':     return mb_substr(str_replace("\r", '', (string) $v), 0, 100000);   // eigenes HTML, unverändert
        case 'url':      return pb_clean_url((string) $v);
        case 'image':    return pb_clean_image((string) $v);
        case 'checkbox': return (bool) $v;
        case 'date':     return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) && checkdate((int) substr((string) $v, 5, 2), (int) substr((string) $v, 8, 2), (int) substr((string) $v, 0, 4)) ? (string) $v : '';
        case 'slug':     return function_exists('pb_slugify') ? pb_slugify((string) $v) : '';
        case 'select':   return array_key_exists((string) $v, $f['options']) ? (string) $v : $f['default'];
        case 'icon':     return isset(ICONS[(string) $v]) ? (string) $v : $f['default'];
        case 'color':    return preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtolower((string) $v) : $f['default'];
        case 'share':    return preg_match('/^[a-f0-9]{32}$/', (string) $v) ? (string) $v : '';   // Token einer Fileserver-Freigabe
        case 'blockref': return preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) $v) ? (string) $v : '';   // id eines Bausteins dieser Seite (Navigation)
        case 'number':   // z. B. Höhe in px – leer erlaubt, wenn der Standard leer ist; sonst im erlaubten Bereich
            if ($v === '' || $v === null || !is_numeric($v)) {
                return $f['default'];
            }
            return (int) max($f['min'] ?? 0, min($f['max'] ?? 9999, round((float) $v)));
        case 'list':
            $out = [];
            foreach (array_slice(is_array($v) ? $v : [], 0, $f['max'] ?? 50) as $item) {
                $row = [];
                foreach ($f['fields'] as $sf) {
                    $row[$sf['key']] = pb_clean_field($sf, is_array($item) ? ($item[$sf['key']] ?? $sf['default']) : $sf['default']);
                }
                $out[] = $row;
            }
            return $out;
        case 'blocks':   // Gruppe: Bausteine (erlaubte Typen) samt Design + Spaltenbreite „w“ – keine Gruppe in der Gruppe
            $out = [];
            foreach (array_slice(is_array($v) ? $v : [], 0, 40) as $c) {   // erst filtern, dann auf höchstens „max“ kürzen
                if (count($out) >= ($f['max'] ?? 4)) break;
                if (!is_array($c) || !in_array($c['type'] ?? '', $f['types'] ?? PB_GROUP_TYPES, true) || !($cb = pb_clean_block($c))) continue;
                $cb['w'] = array_key_exists((string) ($c['w'] ?? ''), PB_GROUP_W) ? (string) $c['w'] : 'auto';
                $out[] = $cb;
            }
            return $out;
    }
    return null;
}

function pb_clean_block($b): ?array
{
    if (!is_array($b) || !isset(BLOCKS[$b['type'] ?? ''])) {
        return null;
    }
    $def = BLOCKS[$b['type']];
    $data = [];
    foreach ($def['fields'] as $f) {
        $data[$f['key']] = pb_clean_field($f, $b['data'][$f['key']] ?? ($f['type'] === 'list' ? [] : $f['default']));
    }
    $id = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? '')) ?: bin2hex(random_bytes(4));
    $out = ['id' => substr($id, 0, 16), 'type' => $b['type'], 'hidden' => !empty($b['hidden']), 'data' => $data];
    // Eigener Name (nur Pagebuilder-Liste, nicht auf der Website): einzeilig, ohne HTML, max. 60 Zeichen
    $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags(is_string($b['name'] ?? null) ? $b['name'] : '')));
    if ($name !== '') {
        $out['name'] = mb_substr($name, 0, 60);
    }
    if ($ds = pb_clean_design($b['design'] ?? [])) {
        $out['design'] = $ds;
    }
    return $out;
}

/* =====================================================================
   AUSGABE
   ===================================================================== */

/** Link-Ziel für die Ausgabe (intern → url()) */
function pb_href(string $u): string
{
    if ($u === '' || preg_match('~^(https?://|mailto:|tel:|#)~i', $u)) {
        return $u;
    }
    return url($u);
}

function pb_src(string $u): string
{
    return str_starts_with($u, 'uploads/') ? url($u) : $u;
}

function pb_is_external(string $u): bool
{
    return (bool) preg_match('~^https?://~i', $u) && !str_starts_with($u, function_exists('site_url') ? site_url() : SITE_URL);
}

/** Einfache Formatierung: Absätze, - Listen, ### Zwischentitel, **fett**, *kursiv*, __unterstrichen__, [Text](Link) */
function pb_md(string $s): string
{
    $inline = function (string $t): string {
        $t = e($t);
        $t = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $u = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            // [Text](info@…) / [Text](www.…) von Hand getippt: sonst würde daraus ein kaputter Link auf eine Unterseite
            if (filter_var($u, FILTER_VALIDATE_EMAIL)) $u = 'mailto:' . $u;
            elseif (preg_match('~^www\.[^\s/]+\.[a-z]{2,}~i', $u)) $u = 'https://' . $u;
            $u = pb_clean_url($u);
            if ($u === '') {
                return $m[1];
            }
            $ext = pb_is_external($u) ? ' target="_blank" rel="noopener"' : '';
            return '<a href="' . e(pb_href($u)) . '"' . $ext . '>' . $m[1] . '</a>';
        }, $t);
        $t = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $t);
        $t = preg_replace('/(?<![\w\/=.-])__(?!\s)(.+?)(?<!\s)__(?![\w])/s', '<u>$1</u>', $t);   // __unterstrichen__ (nicht in Adressen wie …/a__b)
        $t = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $t);
        return $t;
    };
    $html = '';
    foreach (preg_split("/\n{2,}/", trim($s)) as $para) {
        $lines = explode("\n", $para);
        if (count(array_filter($lines, fn($l) => preg_match('/^\s*[-•]\s+/', $l))) === count($lines)) {
            $html .= '<ul class="dots">' . implode('', array_map(fn($l) => '<li>' . $inline(preg_replace('/^\s*[-•]\s+/', '', $l)) . '</li>', $lines)) . '</ul>';
        } elseif (preg_match('/^#{2,3}\s+(.+)$/', $lines[0], $m) && count($lines) === 1) {
            $html .= '<h3 class="h3">' . $inline($m[1]) . '</h3>';
        } elseif (trim($para) !== '') {
            $html .= '<p>' . implode('<br>', array_map($inline, $lines)) . '</p>';
        }
    }
    return $html;
}

/** Sprungmarke (id) aus der Eingabe: Umlaute umschreiben, Leerzeichen → Bindestrich, Groß-/Kleinschreibung bleibt
 *  (bestehende Links wie /impressum#ELS funktionieren weiter; „Über uns“ → „Ueber-uns“ statt „berUns“) */
function pb_anchor(string $s): string
{
    $s = strtr(trim($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '#' => '']);
    return trim((string) preg_replace(['/\s+/', '/[^A-Za-z0-9_-]/', '/-{2,}/'], ['-', '', '-'], $s), '-');
}

/** Sprungziel eines Bausteins: eigene Sprungmarke (Text, Abschnittstitel) – sonst „b-<id>“. Ziel für die Navigation (jumpnav) */
function pb_block_anchor(array $b): string
{
    $own = pb_anchor((string) ($b['data']['anchor'] ?? ''));
    return $own !== '' ? $own : 'b-' . pb_anchor((string) ($b['id'] ?? ''));
}

/** Beschriftung eines Bausteins für die Navigation: Überschrift → Überzeile → eigener Name (Pagebuilder) → '' */
function pb_block_navlabel(array $b): string
{
    $d = is_array($b['data'] ?? null) ? $b['data'] : [];
    foreach (['title', 'cardTitle', 'kicker', 'name'] as $k) {
        $raw = $k === 'name' ? ($b['name'] ?? '') : ($d[$k] ?? '');
        $v = is_scalar($raw) ? trim(strip_tags((string) $raw)) : '';
        if ($v !== '') return mb_substr($v, 0, 60);
    }
    return '';
}

/** Hintergrundmusik für den Baustein „Musik“: ['src' => Adresse] – null, wenn unter Einstellungen → Musik nichts an ist
 *  (dann bleibt der Baustein auf der Website ausgeblendet). Der Dateiname wird bewusst nie angezeigt. */
function pb_wave_track(): ?array
{
    $f = (string) cfg('bgmFile');
    if (!cfg('bgmOn') || !function_exists('bgm_file_ok') || !bgm_file_ok($f)) {
        return null;
    }
    return ['src' => asset($f)];
}

function pb_head(array $d, string $tag = 'h2'): string
{
    $out = '';
    if (($d['kicker'] ?? '') !== '') {
        $out .= '<span class="kicker">' . e($d['kicker']) . '</span>';
    }
    if (($d['title'] ?? '') !== '') {
        $out .= '<' . $tag . ' class="h2">' . e($d['title']) . '</' . $tag . '>';
    }
    return $out;
}

function pb_button(string $label, string $url, string $cls): string
{
    if ($label === '' || $url === '') {
        return '';
    }
    $ext = pb_is_external($url) ? ' target="_blank" rel="noopener"' : '';
    return '<a class="btn ' . $cls . '" href="' . e(pb_href($url)) . '"' . $ext . '><span>' . e($label) . '</span>' . icon($ext ? 'link' : 'arrow') . '</a>';
}

/* ---------------------------------------------------------------------
   Verkleinerte Bildfassungen für hochgeladene Bilder (uploads/_sizes/<datei>.<breite>.webp|jpg)
   Der Browser erzeugt sie beim Hochladen (PHP braucht dafür keine GD-Bibliothek); fehlen sie, wird das Original genommen.
   So muss z. B. das Portfolio-Raster kein 24-Megapixel-Foto dekodieren, nur um es 400 px breit zu zeigen.
   --------------------------------------------------------------------- */
const PB_IMG_SIZES = [640, 1280, 2048];

/** Vorhandene Fassungen eines Bildes aus uploads/: [Breite => 'uploads/_sizes/…'] (leer bei fremden Bildern) */
function pb_img_variants(string $u): array
{
    static $cache = [];
    if (!preg_match('~^uploads/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~i', $u, $m)) {
        return [];
    }
    if (isset($cache[$u])) {
        return $cache[$u];
    }
    $out = [];
    foreach (PB_IMG_SIZES as $w) {
        foreach (['webp', 'jpg'] as $ext) {
            if (is_file(ROOT . '/uploads/_sizes/' . $m[1] . '.' . $w . '.' . $ext)) {
                $out[$w] = 'uploads/_sizes/' . $m[1] . '.' . $w . '.' . $ext;
                break;
            }
        }
    }
    return $cache[$u] = $out;
}

/** Welche Fassungen fehlen noch? Nur Breiten, die kleiner als das Original sind (GIF bleibt unverändert – Animationen) */
function pb_variants_missing(string $u): array
{
    if (!preg_match('~^uploads/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp)$~i', $u) || !($dim = @getimagesize(ROOT . '/' . $u))) {
        return [];
    }
    $have = pb_img_variants($u);
    $long = max((int) $dim[0], (int) $dim[1]);   // längere Seite: Hochformat-Fotos können per EXIF gedreht sein
    return array_values(array_filter(PB_IMG_SIZES, fn($w) => $w < $long * .9 && !isset($have[$w])));
}

/** <img> mit passender Fassung: $w = ungefähre Anzeigebreite (für src), $sizes = sizes-Attribut für srcset */
function pb_img(string $u, int $w, string $sizes = '100vw', string $alt = '', string $extra = 'loading="lazy"'): string
{
    $v = pb_img_variants($u);
    $src = pb_src($u);
    $set = '';
    if ($v) {
        $pick = null;
        foreach ($v as $vw => $p) {
            if ($vw >= $w) { $pick = $p; break; }
        }
        $src = url($pick ?? end($v));
        $set = ' srcset="' . e(implode(', ', array_map(fn($vw, $p) => url($p) . ' ' . $vw . 'w', array_keys($v), $v))) . '" sizes="' . e($sizes) . '"';
    }
    $ex = img_exif_line($u);   // Kameradaten → Bildecke (assets/js/site.js) und Großansicht
    $lens = $ex !== '' ? (img_exif($u)['lens'] ?? '') : '';
    return '<img src="' . e($src) . '"' . $set . ' alt="' . e($alt) . '" ' . $extra . ' decoding="async"'
        . ($ex !== '' ? ' data-exif="' . e($ex) . '"' . ($lens !== '' ? ' data-exif-lens="' . e($lens) . '"' : '') : '') . '>';
}

/* ---------------------------------------------------------------------
   Kameradaten (EXIF) hochgeladener Fotos: Kamera, Objektiv, Brennweite, Blende, Belichtungszeit, ISO.
   Gelesen aus dem Original in uploads/ (die verkleinerten Fassungen haben keine EXIF-Daten mehr) und als
   uploads/_sizes/<datei>.exif.json zwischengespeichert. Fotograf/Copyright/E-Mail und GPS werden bewusst NICHT ausgegeben.
   --------------------------------------------------------------------- */
function img_exif(string $u): array
{
    static $cache = [];
    if (!preg_match('~^uploads/([A-Za-z0-9._-]+\.(?:jpe?g|webp))$~i', $u, $m) || !function_exists('exif_read_data')) {
        return [];
    }
    if (isset($cache[$u])) {
        return $cache[$u];
    }
    $file = ROOT . '/' . $u;
    $jf = ROOT . '/uploads/_sizes/' . $m[1] . '.exif.json';
    if (!is_file($file)) {
        return $cache[$u] = [];
    }
    if (is_file($jf) && filemtime($jf) >= filemtime($file) && is_array($j = json_decode((string) file_get_contents($jf), true))) {
        return $cache[$u] = $j;
    }
    $out = [];
    $e = preg_match('/\.jpe?g$/i', $m[1]) ? @exif_read_data($file, null, true) : false;
    if (is_array($e)) {
        $num = function ($v): ?float {
            if (is_array($v)) { $v = reset($v); }
            if (is_string($v) && preg_match('~^(-?\d+)/(\d+)$~', $v, $r)) { return (int) $r[2] ? (int) $r[1] / (int) $r[2] : null; }
            return is_numeric($v) ? (float) $v : null;
        };
        $str = fn($v) => trim(preg_replace('/\s+/', ' ', (string) (is_array($v) ? reset($v) : $v)), " \0");
        $make  = $str($e['IFD0']['Make'] ?? '');
        $model = $str($e['IFD0']['Model'] ?? '');
        // Hersteller lesbar: „FUJIFILM“ → „Fujifilm“, „NIKON CORPORATION“ → „Nikon“ (kurze Namen wie DJI bleiben)
        $make = preg_replace('/\s+(CORPORATION|CORP\.?|IMAGING|COMPANY|CO\.?,? ?LTD\.?|OPTICAL.*)$/i', '', $make);
        if (strlen($make) > 3 && strtoupper($make) === $make) {
            $make = ucwords(strtolower($make));
        }
        if ($model !== '') {
            $out['camera'] = $make !== '' && stripos($model, $make) !== 0 ? $make . ' ' . $model : $model;
        }
        $lens = $str($e['EXIF']['UndefinedTag:0xA434'] ?? $e['EXIF']['LensModel'] ?? '');
        if ($lens === '') {   // Lightroom & Co. schreiben das Objektiv oft nur ins XMP
            $head = (string) @file_get_contents($file, false, null, 0, 262144);
            if (preg_match('~(?:aux:Lens|exifEX:LensModel)(?:="([^"]{2,80})"|>([^<]{2,80})<)~', $head, $lm)) {
                $lens = trim(html_entity_decode($lm[1] !== '' ? $lm[1] : $lm[2]));
            }
        }
        if ($lens !== '' && !preg_match('/^[\d.,\s\-mm]+$/i', $lens)) {
            $out['lens'] = $lens;
        }
        if (($fl = $num($e['EXIF']['FocalLength'] ?? null)) > 0) {
            $out['mm'] = ($fl < 10 ? rtrim(rtrim(number_format($fl, 1, ',', ''), '0'), ',') : (string) round($fl)) . ' mm';   // ganze mm (Handys: eine Nachkommastelle)
        }
        if (($fn = $num($e['EXIF']['FNumber'] ?? null)) > 0) {
            $out['f'] = 'f/' . rtrim(rtrim(number_format($fn, 1, ',', ''), '0'), ',');
        }
        if (($t = $num($e['EXIF']['ExposureTime'] ?? null)) > 0) {
            $out['t'] = $t >= 1 ? rtrim(rtrim(number_format($t, 1, ',', ''), '0'), ',') . ' s' : '1/' . round(1 / $t) . ' s';
        }
        $iso = $num($e['EXIF']['ISOSpeedRatings'] ?? $e['EXIF']['PhotographicSensitivity'] ?? null);
        if ($iso > 0) {
            $out['iso'] = 'ISO ' . (int) $iso;
        }
    }
    if (is_dir(dirname($jf)) || @mkdir(dirname($jf), 0775, true)) {
        @file_put_contents($jf, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    return $cache[$u] = $out;
}

/** Kameradaten als eine Zeile für die Bildecke, z. B. „Fujifilm X-S20 · 100 mm · f/5,6 · 1/340 s · ISO 400“ ('' = keine/ausgeschaltet) */
function img_exif_line(string $u): string
{
    if (!function_exists('cfg') || !cfg('showExif')) {
        return '';
    }
    $x = img_exif($u);
    $tech = array_values(array_filter([$x['mm'] ?? '', $x['f'] ?? '', $x['t'] ?? '', $x['iso'] ?? '']));
    if (!$tech && !isset($x['camera'])) {
        return '';
    }
    return implode(' · ', array_merge(isset($x['camera']) ? [$x['camera']] : [], $tech));
}

/** Bild für die Punkt-Animation (Motiv „Eigenes Bild“): kleinste Fassung genügt – die Animation rastert auf ~150 px */
function bg_mask_src(string $u, bool $large = false): string
{
    // $large: Punktbild / normales Bild → Original in voller Qualität (keine verkleinerte, neu komprimierte WebP-Fassung);
    // Silhouette braucht nur den Umriss → kleinste Fassung.
    if ($large) {
        return pb_src($u);
    }
    $v = pb_img_variants($u);
    return $v ? url(reset($v)) : pb_src($u);
}

/** Adresse für die Großansicht (Lightbox): größte Fassung statt des Originals */
function pb_img_full(string $u): string
{
    $v = pb_img_variants($u);
    return $v ? url(end($v)) : pb_src($u);
}

/** Video-Rahmen: YouTube/Vimeo erst nach Klick (Datenschutz), MP4 direkt. '' = kein erkannter Link */
function pb_video_embed(string $vu, string $poster = '', string $ratio = '16x9', bool $loop = false): string
{
    $kind = '';
    $vid = '';
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $vu, $m)) {
        [$kind, $vid] = ['youtube', $m[1]];
    } elseif (preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $vu, $m)) {
        [$kind, $vid] = ['vimeo', $m[1]];
    } elseif ($vu !== '' && preg_match('~\.(mp4|webm|m4v|mov)(\?.*)?$~i', $vu)) {
        $kind = 'file';
    }
    if ($kind === '') {
        return '';
    }
    // Startzeit aus dem Link übernehmen (…?t=90, &t=1m30s, #t=2m) – z. B. für Onboard-Clips ab einer bestimmten Stelle
    $start = 0;
    if (preg_match('~[?&#](?:t|start)=(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?~', $vu, $tm)) {
        $start = (int) ($tm[1] ?? 0) * 3600 + (int) ($tm[2] ?? 0) * 60 + (int) ($tm[3] ?? 0);
    }
    $embed = $kind === 'youtube' ? 'https://www.youtube-nocookie.com/embed/' . $vid . '?autoplay=1&rel=0&modestbranding=1' . ($start ? '&start=' . $start : '')
        : ($kind === 'vimeo' ? 'https://player.vimeo.com/video/' . $vid . '?autoplay=1&dnt=1' . ($start ? '#t=' . $start . 's' : '') : '');
    ob_start(); ?>
    <div class="pb-video is-<?= e($ratio) ?>">
        <?php if ($kind === 'file' && $loop): /* stumm in Schleife: mit Pause-Knopf (WCAG 2.2.2), bei „Weniger Bewegung“ angehalten – site.js */ ?>
            <video src="<?= e(pb_href($vu)) ?>" <?= $poster !== '' ? 'poster="' . e(pb_src($poster)) . '"' : '' ?> autoplay muted loop playsinline data-loop></video>
            <button type="button" class="pb-video-pause" aria-label="Video anhalten" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M7 5h3v14H7zM14 5h3v14h-3z" fill="currentColor"/><path class="i-play" d="M8 5v14l11-7z" fill="currentColor"/></svg></button>
        <?php elseif ($kind === 'file'): ?>
            <video src="<?= e(pb_href($vu)) ?>" <?= $poster !== '' ? 'poster="' . e(pb_src($poster)) . '"' : '' ?> controls playsinline preload="metadata"></video>
        <?php else: ?>
            <button type="button" class="pb-video-load" data-embed="<?= e($embed) ?>" aria-label="Video abspielen">
                <?php if ($poster !== ''): /* kein automatisches YouTube-Vorschaubild: würde schon vor dem Klick Google kontaktieren */ ?><img src="<?= e(pb_src($poster)) ?>" alt="" loading="lazy"><?php endif; ?>
                <span class="pb-video-play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></span>
                <span class="pb-video-note">Beim Abspielen wird <?= $kind === 'youtube' ? 'YouTube' : 'Vimeo' ?> geladen (Datenschutz: Daten gehen an <?= $kind === 'youtube' ? 'Google' : 'Vimeo' ?>).</span>
            </button>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/** Symbole der Social-Media-Leiste (eigene, schlichte Linien-Symbole – keine Marken-Logos von fremden Servern) */
const PB_SOCIAL = [
    'instagram' => ['Instagram', '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5v.01"/>'],
    'youtube'   => ['YouTube', '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="M10 9l5 3-5 3z"/>'],
    'tiktok'    => ['TikTok', '<path d="M14 3v11a4 4 0 11-4-4M14 3c1 3 3 4 6 4"/>'],
    'facebook'  => ['Facebook', '<path d="M14 8h3V4h-3a4 4 0 00-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8a1 1 0 011-1z"/>'],
    'x'         => ['X', '<path d="M4 4l16 16M20 4L4 20"/>'],
    'linkedin'  => ['LinkedIn', '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 014 0v4M12 10v7"/>'],
    'twitch'    => ['Twitch', '<path d="M4 3h16v11l-4 4h-4l-3 3v-3H4z"/><path d="M11 8v4M15 8v4"/>'],
    'whatsapp'  => ['WhatsApp', '<path d="M4 20l1.3-3.9A8 8 0 1112 20a8 8 0 01-4-1.1z"/><path d="M9 9c0 3 3 6 6 6l1-1.5-2-1-1 .8c-1-.5-2-1.5-2.4-2.4l.8-1-1-2z"/>'],
    'mail'      => ['E-Mail', '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 7l9 6 9-6"/>'],
    'web'       => ['Website', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>'],
    'discord'   => ['Discord', '<path d="M8.5 6.5 7.2 5C5.3 5.5 4.2 6.3 3.6 7.1 2.4 9.9 2 13 2.6 16.3 3.9 17.6 5.4 18.4 7 18.9l1.2-1.9M15.5 6.5 16.8 5c1.9.5 3 1.3 3.6 2.1 1.2 2.8 1.6 5.9 1 9.2-1.3 1.3-2.8 2.1-4.4 2.6l-1.2-1.9"/><path d="M7.5 8c3-1 6-1 9 0M7 16.2c3.3 1.3 6.7 1.3 10 0"/><circle cx="9.2" cy="12.4" r="1.2"/><circle cx="14.8" cy="12.4" r="1.2"/>'],
    'telegram'  => ['Telegram', '<path d="M21 4 3 11l6 2.2L11 20l3.2-4 4.8 3.6z"/><path d="M9 13.2 17.5 7"/>'],
    'threads'   => ['Threads', '<path d="M16.8 11.6C16.3 8.4 14.3 6.8 11.8 6.8 8.7 6.8 6.6 9.1 6.6 12.4s2 5.6 5.4 5.6c3 0 5.4-1.8 5.4-4.4 0-2.3-2-3.5-4.4-3.5-2 0-3.3 1-3.3 2.3 0 1.2 1 2 2.3 2 2.4 0 3.4-2.2 2.9-5"/><circle cx="12" cy="12" r="9.5"/>'],
    'bluesky'   => ['Bluesky', '<path d="M12 11.2C10 7.3 6.6 4.8 4.2 4.8c-1.5 0-1.5 2.4-1 4.8.5 2 2.4 2.9 4.9 2.9-2.4.5-3.4 2-1.9 3.4 2 1.9 4.3.5 5.8-2.4 1.5 2.9 3.8 4.3 5.8 2.4 1.5-1.4.5-2.9-1.9-3.4 2.5 0 4.4-.9 4.9-2.9.5-2.4.5-4.8-1-4.8-2.4 0-5.8 2.5-7.8 6.4z"/>'],
    'pinterest' => ['Pinterest', '<circle cx="12" cy="12" r="9"/><path d="M10.2 20 12 12.5M11.4 15c3.3.8 5.6-1.4 5.6-4.2 0-2.6-2.2-4.6-5-4.6-3.2 0-5 2.2-5 4.6 0 1 .4 2 1.1 2.4"/>'],
    'spotify'   => ['Spotify', '<circle cx="12" cy="12" r="9"/><path d="M7.5 9.6c3-1 6.5-.7 9 .8M8 12.6c2.5-.7 5.2-.4 7.3.8M8.6 15.4c2-.5 4-.3 5.6.6"/>'],
    'vimeo'     => ['Vimeo', '<path d="M3 8.6 4 9.8c1.6-1.2 2.4-1.4 3 .6l2 7c.6 2 1.8 2 3.2.2C15 14 18 9.6 19.5 7c1.2-2.4-.4-3.6-2.6-3-1.4.4-2.6 1.8-3 3.4 1.6-.8 2.6-.2 1.6 1.8L12.6 13"/>'],
    'github'    => ['GitHub', '<path d="M9 19c-4.3 1.4-4.3-2-6-2.5M15 21v-3.4c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.7 4.7 0 00-1.3-3.2 4.4 4.4 0 00-.1-3.2s-1-.3-3.4 1.3a11.6 11.6 0 00-6.2 0C6.6 2.9 5.6 3.2 5.6 3.2a4.4 4.4 0 00-.1 3.2 4.7 4.7 0 00-1.3 3.2c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>'],
    'phone'     => ['Telefon', '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>'],
    'custom'    => ['Link', '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>'],
];
/** Netzwerk am Link erkennen (für „Website“ und „Eigener Kanal“): discord.gg/… → discord usw.; '' = unbekannt */
function pb_social_detect(string $u): string
{
    $host = strtolower((string) parse_url($u, PHP_URL_HOST));
    $host = preg_replace('/^(www\.|m\.)/', '', $host);
    $map = ['discord.gg' => 'discord', 'discord.com' => 'discord', 'discordapp.com' => 'discord', 't.me' => 'telegram', 'telegram.me' => 'telegram',
        'threads.net' => 'threads', 'threads.com' => 'threads', 'bsky.app' => 'bluesky', 'open.spotify.com' => 'spotify', 'spotify.com' => 'spotify',
        'vimeo.com' => 'vimeo', 'github.com' => 'github', 'youtube.com' => 'youtube', 'youtu.be' => 'youtube', 'tiktok.com' => 'tiktok',
        'facebook.com' => 'facebook', 'fb.com' => 'facebook', 'x.com' => 'x', 'twitter.com' => 'x', 'linkedin.com' => 'linkedin', 'twitch.tv' => 'twitch',
        'instagram.com' => 'instagram', 'wa.me' => 'whatsapp', 'whatsapp.com' => 'whatsapp'];
    if (isset($map[$host])) return $map[$host];
    if (preg_match('/(^|\.)pinterest\.[a-z.]+$/', $host)) return 'pinterest';
    if (str_starts_with(strtolower($u), 'mailto:')) return 'mail';
    if (str_starts_with(strtolower($u), 'tel:')) return 'phone';
    return '';
}

/** Früher: Fileserver-Freigaben in Downloads/Showreel. SimplePage hat keinen Fileserver → immer null (alte Seiten-Daten bleiben gültig). */
function pb_share_info(string $token): ?array
{
    return null;
}

/** Datum(sbereich) für Termine: „13.–16. Mai 2027“, „30. Mai – 2. Juni 2027“, „Termin folgt“ */
function pb_date_range(string $from, string $to = ''): string
{
    if ($from === '') {
        return 'Termin folgt';
    }
    if ($to === '' || $to <= $from) {
        return de_date_long($from);
    }
    [$y1, $m1] = [substr($from, 0, 4), substr($from, 5, 2)];
    [$y2, $m2] = [substr($to, 0, 4), substr($to, 5, 2)];
    if ($y1 === $y2 && $m1 === $m2) {
        return (int) substr($from, 8, 2) . '.–' . de_date_long($to);
    }
    $long = de_date_long($from);
    return ($y1 === $y2 ? substr($long, 0, strrpos($long, ' ')) : $long) . ' – ' . de_date_long($to);
}

/* ---------------------------------------------------------------------
   Termine: Kalender-Datei (.ics), Google-Markierung (Schema.org Event), nächster Termin für den Countdown
   --------------------------------------------------------------------- */
/** „12:00 Uhr“, „9.30“ → „12:00“ / „09:30“, sonst '' (ganztägig) */
function pb_ev_time(string $t): string
{
    return preg_match('/\b([01]?\d|2[0-3])[:.]([0-5]\d)\b/', $t, $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : '';
}

/** Letzter Tag eines Termins (Ende oder Beginn) */
function pb_ev_last(array $ev): string
{
    return ($ev['end'] ?? '') !== '' && $ev['end'] > $ev['date'] ? $ev['end'] : (string) $ev['date'];
}

/** Link „In Kalender“: .ics als data:-Adresse (kein Server-Aufruf, funktioniert auch im Cache) – mit Uhrzeit 2 h, sonst ganztägig */
function pb_ics_href(array $ev, string $url = ''): string
{
    if (($ev['date'] ?? '') === '') return '';
    $esc = fn(string $s) => str_replace(["\\", ';', ',', "\r", "\n"], ["\\\\", '\;', '\,', '', '\n'], $s);
    $t = pb_ev_time((string) ($ev['time'] ?? ''));
    $d = str_replace('-', '', $ev['date']);
    $L = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . $esc((string) (function_exists('site_name') ? site_name() : SITE_NAME)) . '//Termine//DE', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
        'UID:' . md5($ev['date'] . '|' . $ev['title'] . '|' . ($ev['place'] ?? '')) . '@' . preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')),
        'DTSTAMP:' . gmdate('Ymd\THis\Z')];
    if ($t !== '') {
        $L[] = 'DTSTART;TZID=Europe/Berlin:' . $d . 'T' . str_replace(':', '', $t) . '00';
        $L[] = 'DURATION:PT2H';
    } else {
        $L[] = 'DTSTART;VALUE=DATE:' . $d;
        $L[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime(pb_ev_last($ev) . ' +1 day'));   // Ende ist bei Ganztägigen „exklusiv“
    }
    $L[] = 'SUMMARY:' . $esc((string) $ev['title']);
    if (($ev['place'] ?? '') !== '') $L[] = 'LOCATION:' . $esc($ev['place']);
    $desc = trim(strip_tags((string) ($ev['text'] ?? '')));
    if ($desc !== '') $L[] = 'DESCRIPTION:' . $esc(mb_substr($desc, 0, 500));
    if ($url !== '') $L[] = 'URL:' . $url;
    array_push($L, 'END:VEVENT', 'END:VCALENDAR');
    return 'data:text/calendar;charset=utf-8,' . rawurlencode(implode("\r\n", $L) . "\r\n");
}

/** Schema.org-Event-Daten für Google (nur Termine mit Datum) */
function pb_events_ld(array $events): string
{
    $out = [];
    foreach ($events as $ev) {
        if (($ev['date'] ?? '') === '') continue;
        $t = pb_ev_time((string) ($ev['time'] ?? ''));
        $tz = (new DateTimeImmutable($ev['date'] . ' 12:00'))->format('P');   // Sommer-/Winterzeit des Tages
        $x = ['@context' => 'https://schema.org', '@type' => 'Event', 'name' => $ev['title'],
            'startDate' => $t !== '' ? $ev['date'] . 'T' . $t . ':00' . $tz : $ev['date'],
            'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode'];
        if (($ev['end'] ?? '') !== '' && $ev['end'] > $ev['date']) $x['endDate'] = $ev['end'];
        if (($ev['place'] ?? '') !== '') $x['location'] = ['@type' => 'Place', 'name' => $ev['place'], 'address' => $ev['place']];
        $desc = trim(strip_tags((string) ($ev['text'] ?? '')));
        if ($desc !== '') $x['description'] = mb_substr($desc, 0, 300);
        $eu = (string) ($ev['url'] ?? '');
        if (preg_match('~^https?://~i', $eu)) $x['url'] = $eu;
        elseif ($eu !== '' && !preg_match('~^(mailto:|tel:|#)~i', $eu) && function_exists('site_url') && site_url() !== '') $x['url'] = site_url() . '/' . ltrim($eu, '/');
        // bewusst kein „organizer“: die Website ist Fotograf vor Ort, nicht Veranstalter
        $out[] = $x;
    }
    return $out ? '<script type="application/ld+json">' . json_encode(count($out) === 1 ? $out[0] : $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' : '';
}

/** Alle „Termine“-Einträge der Website: dieser Seite (auch ungespeichert in der Vorschau) + aller veröffentlichten Seiten ohne Passwort */
function pb_all_events(): array
{
    static $site = null;
    $walk = function ($v, array &$out) use (&$walk) {
        if (!is_array($v)) return;
        if (($v['type'] ?? null) === 'events' && is_array($v['data']['items'] ?? null) && empty($v['hidden'])) {
            foreach ($v['data']['items'] as $ev) {
                if (is_array($ev) && trim((string) ($ev['title'] ?? '')) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($ev['date'] ?? ''))) {
                    $out[] = $ev + ['end' => '', 'time' => '', 'place' => '', 'text' => '', 'url' => '', 'urlLabel' => ''];
                }
            }
            return;
        }
        foreach ($v as $c) if (is_array($c)) $walk($c, $out);
    };
    if ($site === null) {
        $site = [];
        if (function_exists('db_ok') && db_ok() && function_exists('pb_live')) {
            try {
                foreach (db()->query('SELECT content FROM sp_pages WHERE deleted_at IS NULL') as $row) {
                    $p = decj((string) $row['content']);
                    if (!is_array($p) || !pb_live(pb_page_defaults($p)) || (string) ($p['passHash'] ?? '') !== '') continue;
                    $walk($p['blocks'] ?? [], $site);
                }
            } catch (Throwable $e) { /* ohne Datenbank: nur die Termine dieser Seite */ }
        }
    }
    $all = [];
    $walk($GLOBALS['PB_PAGE_BLOCKS'] ?? [], $all);
    $seen = [];
    foreach (array_merge($all, $site) as $ev) {
        $k = $ev['date'] . '|' . mb_strtolower(trim($ev['title']));
        if (!isset($seen[$k])) $seen[$k] = $ev;
    }
    $list = array_values($seen);
    usort($list, fn($a, $b) => strcmp($a['date'] . pb_ev_time($a['time']), $b['date'] . pb_ev_time($b['time'])));
    return $list;
}

/** Termin für den Countdown: läuft gerade bzw. ist höchstens $grace Tage vorbei (nur mit $grace > 0) – sonst der nächste kommende.
    Rückgabe [Termin, Startzeit als DateTimeImmutable] oder null */
function pb_next_event(int $grace = 0): ?array
{
    $now = time();
    $today = date('Y-m-d');
    $list = pb_all_events();
    $start = function (array $ev) { try { return new DateTimeImmutable($ev['date'] . ' ' . (pb_ev_time($ev['time']) ?: '00:00') . ':00'); } catch (Throwable $e) { return null; } };
    if ($grace > 0) {
        $recent = null;
        foreach ($list as $ev) {
            $s = $start($ev);
            if ($s && $s->getTimestamp() <= $now && pb_ev_last($ev) >= date('Y-m-d', strtotime($today . ' -' . $grace . ' days'))) $recent = [$ev, $s];
        }
        if ($recent) return $recent;
    }
    foreach ($list as $ev) {
        $s = $start($ev);
        if ($s && $s->getTimestamp() > $now) return [$ev, $s];
    }
    return null;
}

/** „Nebeneinander“ als Gruppe: jeder Baustein eine Spalte (fr-Anteile aus der Breite, „Auto“ teilt sich den Rest).
 *  Bausteine darin bekommen kein data-pb (PB_NESTED) – Klick in der Vorschau wählt die Gruppe. Leer: live nichts, Vorschau Platzhalter. */
function pb_group_html(array $d, string $attr = ''): string
{
    $prev = !empty($GLOBALS['PB_PREVIEW']);
    $kids = [];
    foreach (array_slice(is_array($d['blocks'] ?? null) ? $d['blocks'] : [], 0, 4) as $k => $c) {
        if (!is_array($c) || !isset(BLOCKS[$c['type'] ?? '']) || !empty($c['hidden'])) continue;
        // Leerer Platz: „freihalten“ = leere Spalte (Hintergrund sichtbar), „ausblenden“ = fällt live weg (Rest wird breiter)
        if ($c['type'] === 'empty') {
            $em = ($c['data']['mode'] ?? 'keep') === 'hide' ? 'hide' : 'keep';
            if ($em === 'hide' && !$prev) continue;
            $GLOBALS['PB_NESTED'] = ($GLOBALS['PB_NESTED'] ?? 0) + 1;
            $html = $prev ? pb_render_block($c, $k) : '';
            $GLOBALS['PB_NESTED']--;
            $clear = $em === 'hide' || !array_key_exists('clear', $c['data'] ?? []) || !empty($c['data']['clear']);
            $kids[] = [$html, PB_GROUP_W[(string) ($c['w'] ?? 'auto')] ?? 0, 'empty' . ($clear ? ' is-clear' : ' is-box') . ($em === 'keep' && ($c['data']['mobile'] ?? 'hide') === 'hide' ? ' m-hide' : '')];
            continue;
        }
        $GLOBALS['PB_NESTED'] = ($GLOBALS['PB_NESTED'] ?? 0) + 1;
        $html = pb_render_block($c, $k);
        $GLOBALS['PB_NESTED']--;
        if ($html !== '' && !empty($c['design']) && is_array($c['design'])) $html = pb_design_wrap($html, $c['design']);
        if ($html === '' && !$prev) continue;
        // Art der Spalte: Bild (randlos), Knöpfe (mittig), Text bzw. Sonstiges (Innenabstand) – steuert die Anpassung in site.css
        $t = (string) $c['type'];
        $kind = in_array($t, PB_GROUP_MEDIA, true) ? 'media' : (in_array($t, ['buttons', 'social'], true) ? 'action' : (in_array($t, ['text', 'heading', 'quote', 'counter', 'notice', 'cta'], true) ? 'text' : 'other'));
        $kids[] = [$html, PB_GROUP_W[(string) ($c['w'] ?? 'auto')] ?? 0, $kind];
    }
    $head = ($d['kicker'] ?? '') . ($d['title'] ?? '') !== '' ? '<div class="pb-grp-head">' . pb_head($d) . '</div>' : '';
    // nur leere Plätze übrig (live): keine Gruppe ausgeben
    if (!$prev && !array_filter($kids, fn($x) => !str_starts_with($x[2], 'empty'))) $kids = [];
    if (!$kids) {
        return $prev ? '<section class="panel"' . $attr . '>' . $head . '<div class="pb-empty">' . icon('split') . '<span>Gruppe: noch keine Bausteine – links in der Liste hineinziehen oder „+ Baustein in die Gruppe“</span></div></section>' : '';
    }
    $fixed = array_sum(array_column($kids, 1));
    $autoN = count(array_filter($kids, fn($x) => !$x[1]));
    $autoEach = $autoN ? max(.08, (1 - $fixed) / $autoN) : 0;
    $cols = implode(' ', array_map(fn($x) => 'minmax(0,' . round(($x[1] ?: $autoEach) * 100, 2) . 'fr)', $kids));
    $st = in_array($d['gstyle'] ?? '', ['joined', 'tiles', 'overlap', 'open'], true) ? $d['gstyle'] : 'joined';
    $cls = 'pb-grp gap-' . e((string) ($d['gap'] ?? 'm')) . ' va-' . e((string) ($d['valign'] ?? 'stretch')) . ' mob-' . e((string) ($d['mobile'] ?? 'stack'));
    $grid = '<div class="' . $cls . '" style="--grp-cols:' . e($cols) . '">';
    foreach ($kids as [$html, , $kind]) {
        if (str_starts_with($kind, 'empty')) { $grid .= '<div class="pb-grp-col is-' . $kind . '" aria-hidden="true">' . $html . '</div>'; continue; }
        $grid .= '<div class="pb-grp-col is-' . $kind . '">' . ($html !== '' ? $html : '<div class="pb-grp-empty">' . icon('eye') . '<span>Leer – erscheint nicht auf der Website</span></div>') . '</div>';
    }
    $grid .= '</div>';
    // Verbunden = ein gemeinsamer Kasten (.panel) um Überschrift und Spalten · sonst eine unsichtbare Hülle.
    // Durchsichtiger leerer Platz in „Verbunden“ (has-hole): die Fläche liegt dann je Spalte statt auf dem ganzen Kasten
    $hole = $st === 'joined' && array_filter($kids, fn($x) => str_contains($x[2], 'is-clear'));
    return '<section class="pb-grp-wrap st-' . $st . ($st === 'joined' ? ' panel' : '') . ($hole ? ' has-hole' : '') . '"' . $attr . '>' . $head . $grid . '</section>';
}

/** Dateigröße lesbar (1,4 MB) */
function pb_bytes(int $b): string
{
    if ($b < 1024 * 1024) return max(1, (int) round($b / 1024)) . ' KB';
    return number_format($b / 1048576, $b < 10 * 1048576 ? 1 : 0, ',', '.') . ' MB';
}

/** Uhrzeit aus „6:00“, „06.30“ → „06:00“ ('' = keine/ungültig) */
function pb_hm(string $t): string
{
    return preg_match('/^\s*(\d{1,2})[:.](\d{2})\s*(Uhr)?\s*$/i', $t, $m) && (int) $m[1] < 24 && (int) $m[2] < 60 ? sprintf('%02d:%02d', $m[1], $m[2]) : '';
}

/* ---------- Termin-Anfrage (Baustein „booking“) ---------- */
/** Arten zur Auswahl (eine je Zeile) */
function booking_kinds(array $d): array
{
    return array_values(array_unique(array_filter(array_map(fn($l) => mb_substr(trim($l), 0, 60), explode("\n", (string) ($d['kinds'] ?? ''))))));
}

/** Wählbarer Zeitraum und belegte Tage: ['min' => Y-m-d, 'max' => Y-m-d, 'busy' => [Y-m-d, …]] */
function booking_window(array $d): array
{
    $today = new DateTimeImmutable('today');
    $min = $today->modify('+' . max(0, (int) ($d['lead'] ?? 1)) . ' days');
    $max = $today->modify('+' . max(1, min(24, (int) ($d['months'] ?? 12))) . ' months');
    $ranges = [];
    foreach ($d['busy'] ?? [] as $r) {
        if (!empty($r['from'])) $ranges[] = [$r['from'], ($r['to'] ?? '') !== '' && $r['to'] >= $r['from'] ? $r['to'] : $r['from']];
    }
    if (!empty($d['events'])) {
        foreach (pb_all_events() as $ev) $ranges[] = [$ev['date'], pb_ev_last($ev)];
    }
    $busy = [];
    $lo = $today->format('Y-m-d');
    $hi = $max->format('Y-m-d');
    foreach ($ranges as [$a, $z]) {
        if ($z < $lo || $a > $hi) continue;
        try { $t = new DateTimeImmutable(max($a, $lo)); } catch (Throwable $e) { continue; }
        for ($n = 0; $n < 400 && ($s = $t->format('Y-m-d')) <= min($z, $hi); $n++, $t = $t->modify('+1 day')) $busy[$s] = true;
    }
    $busy = array_keys($busy);
    sort($busy);
    return ['min' => $min->format('Y-m-d'), 'max' => $hi, 'busy' => $busy];
}

/** Ist der Tag wählbar? '' = ja, sonst der Grund */
function booking_day_error(array $d, string $day): string
{
    $w = booking_window($d);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))) return 'Bitte wähle im Kalender einen Tag.';
    if ($day < $w['min'] || $day > $w['max']) return 'Dieser Tag kann nicht angefragt werden – bitte einen anderen wählen.';
    if (in_array($day, $w['busy'], true)) return 'An diesem Tag sind wir leider schon belegt.';
    $wd = (int) date('N', strtotime($day));
    if (($d['weekend'] ?? 'all') === 'weekend' && $wd < 5) return 'Bitte wähle einen Tag von Freitag bis Sonntag.';
    if (($d['weekend'] ?? 'all') === 'weekday' && $wd > 5) return 'Bitte wähle einen Werktag (Montag bis Freitag).';
    return '';
}

/* ---------- Live-Status (Baustein „live“) ---------- */
/** ['on' => sichtbar?, 'title', 'range' => Zeitraum als Text, 'url', 'until' => Ende in ms (für das Ausblenden im Browser) | 0, 'note' => Hinweis für die Vorschau] */
function live_state(array $d): array
{
    $now = time();
    $out = ['on' => false, 'title' => trim((string) $d['title']), 'range' => '', 'url' => (string) $d['url'], 'until' => 0, 'note' => ''];
    $fmt = fn(int $ts, string $hm) => date('d.m.', $ts) . ($hm !== '' ? ' ' . $hm : '');
    switch ($d['source']) {
        case 'always':
            $out['on'] = true;
            break;
        case 'events':
            foreach (pb_all_events() as $ev) {
                $last = pb_ev_last($ev);
                if ($ev['date'] <= date('Y-m-d') && $last >= date('Y-m-d')) {
                    $out['on'] = true;
                    $out['title'] = $out['title'] !== '' ? $out['title'] : trim($ev['title'] . ($ev['place'] !== '' ? ' · ' . $ev['place'] : ''));
                    $out['range'] = pb_date_range($ev['date'], $ev['end']);
                    $out['url'] = $out['url'] !== '' ? $out['url'] : (string) $ev['url'];
                    $out['until'] = (strtotime($last . ' 23:59:59') ?: 0) * 1000;
                    break 2;
                }
            }
            $out['note'] = 'Gerade läuft kein Termin – auf der Website ist der Hinweis ausgeblendet.';
            $out['title'] = $out['title'] !== '' ? $out['title'] : 'Name des Termins';
            break;
        default:   // range
            if (($d['from'] ?? '') === '') {
                $out['note'] = 'Noch kein Zeitraum eingestellt – auf der Website ausgeblendet.';
                break;
            }
            $fh = pb_hm((string) $d['fromT']);
            $th = pb_hm((string) $d['toT']);
            $to = ($d['to'] ?? '') !== '' && $d['to'] >= $d['from'] ? $d['to'] : $d['from'];
            $a = strtotime($d['from'] . ' ' . ($fh ?: '00:00') . ':00') ?: 0;
            $z = strtotime($to . ' ' . ($th ?: '23:59') . ':59') ?: 0;
            $out['on'] = $now >= $a && $now <= $z;
            $out['until'] = $z * 1000;
            $out['range'] = $to === $d['from'] && $fh . $th === '' ? date('d.m.', $a) : $fmt($a, $fh) . ' – ' . $fmt($z, $th);
            if (!$out['on']) $out['note'] = $now < $a ? 'Erscheint ab ' . date('d.m.Y', $a) . ($fh !== '' ? ', ' . $fh . ' Uhr' : '') . ' – bis dahin auf der Website ausgeblendet.' : 'Zeitraum ist vorbei – auf der Website ausgeblendet.';
    }
    if ($out['title'] === '') $out['title'] = 'Live';
    return $out;
}

/* ---------- Presse-Download (Baustein „press“): ?sppress=<Baustein-ID>&f0=1&f2=1 → ZIP der Originale ----------
   Nur Bilder, die in genau diesem (sichtbaren) Baustein der aufgerufenen Seite stehen – Passwortschutz der Seite gilt davor. */
function press_handle(array $blocks): void
{
    $id = (string) ($_GET['sppress'] ?? '');
    if ($id === '' || !preg_match('/^[A-Za-z0-9]{1,16}$/', $id)) return;
    $blk = null;
    foreach ($blocks as $b) {
        if (is_array($b) && ($b['type'] ?? '') === 'press' && ($b['id'] ?? '') === $id && empty($b['hidden'])) { $blk = $b; break; }
    }
    if (!$blk) return;
    // je Bild ein eigener Parameter (f0=1&f3=1) – Listen wie f[]=… leert inc/config.php aus Sicherheitsgründen
    $want = [];
    foreach ($_GET as $gk => $gv) {
        if (preg_match('/^f(\d{1,2})$/', (string) $gk, $gm) && $gv === '1') $want[] = (int) $gm[1];
    }
    $imgs = $blk['data']['images'] ?? [];
    $files = [];
    $used = [];
    foreach ($want as $k) {
        $u = (string) ($imgs[$k]['image'] ?? '');
        if (!preg_match('~^uploads/([A-Za-z0-9._-]+)$~', $u, $m) || !is_file(ROOT . '/' . $u)) continue;
        $ext = strtolower(pathinfo($m[1], PATHINFO_EXTENSION));
        $base = function_exists('pb_slugify') ? pb_slugify((string) ($imgs[$k]['alt'] ?? '')) : '';
        $name = sprintf('%02d', $k + 1) . '_' . ($base !== '' ? mb_substr($base, 0, 60) : pathinfo($m[1], PATHINFO_FILENAME)) . '.' . $ext;
        if (isset($used[$name])) continue;
        $used[$name] = true;
        $files[$name] = ROOT . '/' . $u;
    }
    if (!$files) return;   // nichts Gültiges gewählt → normale Seite
    if (function_exists('throttle_blocked') && throttle_blocked('presse-zip', 'alle', 40, 0, 10)) {
        http_response_code(429);
        exit('Zu viele Downloads in kurzer Zeit – bitte in ein paar Minuten erneut versuchen.');
    }
    if (function_exists('throttle_hit')) throttle_hit('presse-zip', 'alle');
    require_once __DIR__ . '/send.php';
    $zn = trim((string) preg_replace('/[^\p{L}\p{N} ._-]+/u', '', (string) ($blk['data']['zipName'] ?? ''))) ?: 'Pressebilder';
    fs_send_zip($files, mb_substr($zn, 0, 80) . '.zip');
}

/** Seitenverhältnis eines Bildes (Breite/Höhe) – aus der verkleinerten Fassung (richtig gedreht), sonst dem Original; 0 = unbekannt */
function pb_img_ratio(string $u): float
{
    static $cache = [];
    if (isset($cache[$u])) return $cache[$u];
    $v = pb_img_variants($u);
    $file = $v ? ROOT . '/' . reset($v) : (preg_match('~^uploads/[A-Za-z0-9._-]+$~', $u) ? ROOT . '/' . $u : '');
    $dim = $file !== '' && is_file($file) ? @getimagesize($file) : false;
    return $cache[$u] = $dim && $dim[1] > 0 ? round($dim[0] / $dim[1], 3) : 0.0;
}

function pb_render_block(array $b, int $i): string
{
    $d = is_array($b['data'] ?? null) ? $b['data'] : [];
    // ältere, gespeicherte Bausteine kennen später ergänzte Felder noch nicht → Standardwert einsetzen
    foreach (BLOCKS[$b['type']]['fields'] ?? [] as $f) {
        if (!array_key_exists($f['key'], $d)) $d[$f['key']] = $f['type'] === 'list' ? [] : $f['default'];
        // auch in Listen-Einträgen (z. B. später ergänzte Alt-Texte oder Bildunterschriften)
        if ($f['type'] === 'list' && is_array($d[$f['key']])) {
            foreach ($d[$f['key']] as &$it) {
                if (!is_array($it)) { $it = []; }
                foreach ($f['fields'] as $sf) { if (!array_key_exists($sf['key'], $it)) $it[$sf['key']] = $sf['default']; }
            }
            unset($it);
        }
    }
    // data-pb (Auswahl/Text-Bearbeiten in der Vorschau) nur auf oberster Ebene – Bausteine in einer Gruppe gehören zur Gruppe
    $attr = !empty($GLOBALS['PB_PREVIEW']) && empty($GLOBALS['PB_NESTED']) ? ' data-pb="' . $i . '"' : '';
    ob_start();
    switch ($b['type']) {
        case 'hero': ?>
<section class="panel hero<?= $d['ring'] ? '' : ' hero-plain' ?>"<?= $attr ?>>
    <div class="hero-text">
        <?php if ($d['tag'] !== ''): ?><span class="tag"><?= e($d['tag']) ?></span><?php endif; ?>
        <?php if ($d['title'] . $d['accent'] !== ''): /* leer → kein leeres <h1> */ ?><h1 class="display"><?= e($d['title']) ?><?php if ($d['accent'] !== ''): ?> <em><?= e($d['accent']) ?></em><?php endif; ?></h1><?php endif; ?>
        <?php if (trim($d['text']) !== ''): ?><div class="hero-lead prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
        <?php $btns = pb_button($d['btn1_label'], $d['btn1_url'], 'btn-primary') . pb_button($d['btn2_label'], $d['btn2_url'], 'btn-silver');
        if ($btns !== ''): ?><div class="btn-row"><?= $btns ?></div><?php endif; ?>
        <?php if (!empty($d['stats'])):
            $nPosts = count($GLOBALS['POSTS'] ?? []); ?>
            <div class="hero-stats" aria-label="Kurz &amp; knapp">
                <div class="stat"><b><?= count($GLOBALS['PRESS'] ?? []) ?></b><span>Presseeinsätze</span></div>
                <div class="stat"><b><?= array_sum(array_map(fn($g) => count($g['items']), $GLOBALS['EQUIPMENT'] ?? [])) ?></b><span>Geräte im Einsatz</span></div>
                <div class="stat"><b><?= $nPosts ?></b><span><?= $nPosts === 1 ? 'Blogbeitrag' : 'Blogbeiträge' ?></span></div>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($d['ring']): ?>
    <div class="hero-visual<?= $d['image'] === '' ? ' has-camera" data-camera="' : '' ?>" aria-hidden="true">
        <?php if (!empty($d['rings'])): /* Ringe abschaltbar – liegen sonst über Logo bzw. Hintergrundbild */ ?><span class="ring"></span><span class="ring ring-2"></span><span class="ring ring-3"></span><?php endif; ?>
        <?php if ($d['image'] !== ''): ?><div class="hero-logo"><img src="<?= e(pb_src($d['image'])) ?>" alt=""></div><?php endif; /* ohne eigenes Bild kein Logo – nur Ringe + Hintergrund-Animation */ ?>
    </div>
    <?php endif; ?>
</section>
<?php       break;

        case 'content':
            echo section_render($d, $attr);
            break;

        case 'contact':
            echo contact_render($d, url($GLOBALS['ROUTE'] ?? ''), $attr);
            break;

        case 'text':
            $anchor = pb_anchor((string) ($d['anchor'] ?? '')); ?>
<section class="panel pb-text"<?= $anchor !== '' ? ' id="' . e($anchor) . '"' : '' ?><?= $attr ?>>
    <?= pb_head($d) ?>
    <div class="prose pb-prose"><?= pb_md($d['body']) ?></div>
</section>
<?php       break;

        case 'split':
            $ratio = $d['ratio'] === 'auto' ? '' : 'aspect-ratio:' . $d['ratio'] . ';';
            $iSize = (int) ($d['size'] ?? 100); $iMaxh = (int) ($d['maxh'] ?? 0);
            $frameCss = $ratio . ($iSize < 100 ? 'width:' . $iSize . '%;align-self:center;' : '') . ($iMaxh > 0 ? 'max-height:' . $iMaxh . 'px;' : '') . '--pb-img-pos:50% ' . (int) ($d['focus'] ?? 50) . '%;';
            $noMedia = $d['image'] === '' && empty($GLOBALS['PB_PREVIEW']);   // live ohne Bild: nur der Text (Platzhalter nur in der Vorschau) ?>
<section class="panel pb-split is-<?= e($d['side']) ?> w-<?= e($d['width']) ?> v-<?= e($d['valign']) ?><?= $noMedia ? ' no-media' : '' ?>"<?= $attr ?>>
    <div class="pb-split-text">
        <?= pb_head($d) ?>
        <?php if (trim($d['body']) !== ''): ?><div class="prose pb-prose"><?= pb_md($d['body']) ?></div><?php endif; ?>
        <?php $btn = pb_button($d['btn_label'], $d['btn_url'], 'btn-primary'); if ($btn !== ''): ?><div class="btn-row"><?= $btn ?></div><?php endif; ?>
    </div>
    <?php if (!$noMedia): ?>
    <figure class="pb-split-media">
        <?php if ($d['image'] !== ''): ?>
            <button type="button" class="gallery-item pb-image-frame<?= $d['fit'] === 'contain' ? ' is-logo' : '' ?>" style="<?= e($frameCss) ?>" data-gallery="split-<?= e($b['id']) ?>" data-credit="<?= e($d['credit']) ?>" data-full="<?= e(pb_img_full($d['image'])) ?>">
                <?= pb_img($d['image'], 1280, '(max-width: 760px) 100vw, 640px', $d['alt']) ?>
            </button>
            <?php if ($d['credit'] !== ''): ?><figcaption class="meta"><span class="mono"><?= e($d['credit']) ?></span></figcaption><?php endif; ?>
        <?php else: ?>
            <div class="pb-empty" style="<?= e($ratio) ?>"><?= icon('image') ?><span>Noch kein Bild ausgewählt</span></div>
        <?php endif; ?>
    </figure>
    <?php endif; ?>
</section>
<?php       break;

        case 'splitvideo':
            $player = pb_video_embed($d['url'], $d['poster'], $d['ratio'], (bool) $d['loop']);
            $noMedia = $player === '' && empty($GLOBALS['PB_PREVIEW']); ?>
<section class="panel pb-split is-<?= e($d['side']) ?> w-<?= e($d['width']) ?> v-<?= e($d['valign']) ?><?= $noMedia ? ' no-media' : '' ?>"<?= $attr ?>>
    <div class="pb-split-text">
        <?= pb_head($d) ?>
        <?php if (trim($d['body']) !== ''): ?><div class="prose pb-prose"><?= pb_md($d['body']) ?></div><?php endif; ?>
        <?php $btn = pb_button($d['btn_label'], $d['btn_url'], 'btn-primary'); if ($btn !== ''): ?><div class="btn-row"><?= $btn ?></div><?php endif; ?>
    </div>
    <?php if (!$noMedia): ?>
    <figure class="pb-split-media pb-split-video">
        <?php if ($player !== ''): ?>
            <?= $player ?>
            <?php if ($d['caption'] !== ''): ?><figcaption class="meta"><span><?= e($d['caption']) ?></span></figcaption><?php endif; ?>
        <?php else: ?>
            <div class="pb-empty" style="aspect-ratio:<?= e(str_replace('x', '/', $d['ratio'])) ?>"><?= icon('video') ?><span>Video: bitte einen YouTube-, Vimeo- oder MP4-Link eintragen</span></div>
        <?php endif; ?>
    </figure>
    <?php endif; ?>
</section>
<?php       break;

        case 'image':
            if ($d['image'] === '' && empty($GLOBALS['PB_PREVIEW'])) break;   // live ohne Bild: nichts (Platzhalter nur in der Vorschau)
            $ratio = $d['ratio'] === 'auto' ? '' : 'aspect-ratio:' . $d['ratio'] . ';';
            // Größe/Ausrichtung/Ausschnitt/Höchsthöhe (ältere Bausteine ohne diese Felder: volle Breite wie bisher)
            $iSize = (int) ($d['size'] ?? 100); $iAlign = $d['align'] ?? 'center'; $iFocus = (int) ($d['focus'] ?? 50); $iMaxh = (int) ($d['maxh'] ?? 0);
            $frameCss = $ratio . ($iSize < 100 ? 'width:' . $iSize . '%;' : '') . ($iMaxh > 0 ? 'max-height:' . $iMaxh . 'px;' : '') . '--pb-img-pos:50% ' . $iFocus . '%;'; ?>
<figure class="panel pb-image pb-image--<?= e($iAlign) ?><?= $iSize < 100 ? ' is-sized' : '' ?><?= $d['hoverFx'] ? '' : ' no-hover' ?>"<?= $d['hoverFx'] ? '' : ' data-no-fx' ?><?= $attr ?>>
    <?php if ($d['image'] !== ''): ?>
        <button type="button" class="gallery-item pb-image-frame<?= $d['fit'] === 'contain' ? ' is-logo' : '' ?>" style="<?= e($frameCss) ?>" data-gallery="img-<?= e($b['id']) ?>" data-credit="<?= e($d['credit']) ?>" data-full="<?= e(pb_img_full($d['image'])) ?>">
            <?= pb_img($d['image'], 2048, '(max-width: 1100px) 100vw, 1100px', $d['alt']) ?>
        </button>
    <?php else: ?>
        <div class="pb-empty"><?= icon('image') ?><span>Noch kein Bild ausgewählt</span></div>
    <?php endif; ?>
    <?php $iCredit = $d['image'] !== '' ? $d['credit'] : '';   // Bildnachweis nur mit Bild ?>
    <?php if ($d['caption'] !== '' || $iCredit !== ''): ?>
        <figcaption class="meta"><span><?= e($d['caption']) ?></span><?php if ($iCredit !== ''): ?><span class="mono"><?= e($iCredit) ?></span><?php endif; ?></figcaption>
    <?php endif; ?>
</figure>
<?php       break;

        case 'gallery':
            $imgs = array_filter($d['images'], fn($x) => $x['image'] !== '');   // nur gefüllte Einträge – auch für den Zähler
            if (!$imgs && empty($GLOBALS['PB_PREVIEW'])) break;
            $gFold = in_array($d['fold'], ['open', 'peek', 'strip'], true) && count($imgs) > 1 ? $d['fold'] : '';
            // Pagebuilder-Vorschau: immer aufgeklappt starten (Bilder sehen und verschieben) – der Knopf zum Einklappen bleibt zum Ausprobieren
            if ($gFold !== '' && !empty($GLOBALS['PB_PREVIEW'])) $gFold = 'open'; ?>
<section class="panel"<?= $gFold !== '' ? ' data-spb="galfold" data-fold="' . $gFold . '" data-js="' . e(asset('assets/js/blocks.js')) . '"' : '' ?><?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div><span class="chip"><?= count($imgs) ?> <?= count($imgs) === 1 ? 'Bild' : 'Bilder' ?></span></div><?php endif; ?>
    <?php if ($imgs): ?>
        <?php $gLay = in_array($d['layout'], ['grid', 'masonry', 'rows'], true) ? $d['layout'] : 'grid';
            $gCap = in_array($d['captions'], ['over', 'below', 'none'], true) ? $d['captions'] : 'over'; ?>
        <div class="gallery pb-gal is-<?= $gLay ?> cap-<?= $gCap ?>">
            <?php foreach ($imgs as $im):
                $cap = $gCap !== 'none' ? trim($im['caption']) : '';
                $ar = $gLay === 'rows' ? pb_img_ratio($im['image']) : 0;   // Reihen: Breite je Bild aus dem Seitenverhältnis ?>
                <figure class="pb-gal-fig"<?= $ar ? ' style="--ar:' . $ar . '"' : '' ?>>
                    <button type="button" class="gallery-item" data-gallery="g-<?= e($b['id']) ?>" data-credit="<?= e($d['credit']) ?>" data-full="<?= e(pb_img_full($im['image'])) ?>">
                        <?php /* Alt-Text: eigener, sonst die Bildunterschrift – steht sie schon im Knopf, nicht doppelt vorlesen */
                        $alt = trim($im['alt']) !== '' ? $im['alt'] : ($cap !== '' && $gCap === 'over' ? '' : trim($im['caption'])); ?>
                        <?= pb_img($im['image'], 640, $gLay === 'rows' ? '(max-width: 560px) 100vw, 480px' : '(max-width: 560px) 100vw, (max-width: 760px) 50vw, 360px', $alt) ?>
                        <?php if ($cap !== '' && $gCap === 'over'): ?><span class="pb-gal-cap"><?= e($cap) ?></span><?php endif; ?>
                    </button>
                    <?php if ($cap !== '' && $gCap === 'below'): ?><figcaption class="pb-gal-below"><?= e($cap) ?></figcaption><?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="pb-empty"><?= icon('grid') ?><span>Noch keine Bilder in der Galerie</span></div>
    <?php endif; ?>
</section>
<?php       break;

        case 'cards': ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="grid grid-<?= e($d['columns']) ?>">
        <?php foreach ($d['items'] as $c):
            $tagName = $c['url'] !== '' ? 'a' : 'div';
            $ext = pb_is_external($c['url']); ?>
            <<?= $tagName ?> class="card"<?= $c['url'] !== '' ? ' href="' . e(pb_href($c['url'])) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') : '' ?>>
                <?php if ($c['image'] !== ''): ?>
                    <div class="card-media<?= $c['logo'] ? ' is-logo' : '' ?>"><?= pb_img($c['image'], 640, '(max-width: 760px) 100vw, 440px') ?></div>
                <?php endif; ?>
                <div class="card-body">
                    <?php if ($c['meta'] !== ''): ?><span class="kicker"><?= e($c['meta']) ?></span><?php endif; ?>
                    <?php if ($c['title'] !== ''): ?><h3 class="h3"><?= e($c['title']) ?></h3><?php endif; ?>
                    <?php if (trim($c['text']) !== ''): ?><div class="muted prose"><?= pb_md($c['text']) ?></div><?php endif; ?>
                    <?php if ($c['url'] !== ''): ?><span class="card-go"><?= $ext ? 'Öffnen' : 'Ansehen' ?> <?= icon($ext ? 'link' : 'arrow') ?></span><?php endif; ?>
                </div>
            </<?= $tagName ?>>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'features': ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="grid grid-<?= e($d['columns']) ?>">
        <?php foreach ($d['items'] as $f): ?>
            <div class="pb-feature">
                <?= icon($f['icon'], 'gear-icon') ?>
                <?php if ($f['title'] !== ''): ?><h3 class="h3"><?= e($f['title']) ?></h3><?php endif; ?>
                <?php if (trim($f['text']) !== ''): ?><div class="muted prose"><?= pb_md($f['text']) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'cta': ?>
<section class="panel pb-cta is-<?= e($d['style']) ?>"<?= $attr ?>>
    <div>
        <?= pb_head($d) ?>
        <?php if (trim($d['text']) !== ''): ?><div class="prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
    </div>
    <?= pb_button($d['btn_label'], $d['btn_url'], $d['style'] === 'dark' ? 'btn-silver' : 'btn-primary') ?>
</section>
<?php       break;

        case 'buttons':
            $bHtml = '';
            foreach (array_slice($d['items'], 0, 3) as $bt) {
                $st = in_array($bt['style'], ['primary', 'silver', 'ghost', 'accent'], true) ? $bt['style'] : 'primary';
                $bHtml .= pb_button(trim((string) $bt['label']), (string) $bt['url'], 'btn-' . $st);
            }
            if ($bHtml === '') {   // ohne Beschriftung oder Ziel: live nichts, in der Vorschau ein Hinweis
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('link') ?><span>Button: bitte Beschriftung und Ziel eintragen</span></div></section>
<?php           }
                break;
            }
            $al = in_array($d['align'], ['left', 'center', 'right'], true) ? $d['align'] : 'center'; ?>
<div class="pb-btns al-<?= $al ?><?= $d['size'] === 'l' ? ' sz-l' : '' ?><?= $d['full'] ? ' is-full' : '' ?><?= $d['frame'] === 'panel' ? ' panel' : '' ?>"<?= $attr ?>>
    <div class="btn-row"><?= $bHtml ?></div>
    <?php if (trim($d['note']) !== ''): ?><p class="pb-btns-note"><?= e(trim($d['note'])) ?></p><?php endif; ?>
</div>
<?php       break;

        case 'quote':
            if (trim($d['text']) === '' && empty($GLOBALS['PB_PREVIEW'])) break;   // ohne Zitat nichts (kein leeres <blockquote>) ?>
<figure class="panel pb-quote"<?= $attr ?>>
    <?= icon('quote', 'pb-quote-icon') ?>
    <blockquote><?= pb_md($d['text']) ?></blockquote>
    <?php if ($d['author'] !== ''): ?><figcaption><strong><?= e($d['author']) ?></strong><?php if ($d['role'] !== ''): ?><span><?= e($d['role']) ?></span><?php endif; ?></figcaption><?php endif; ?>
</figure>
<?php       break;

        case 'beforeafter':
            if ($d['before'] === '' || $d['after'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('split') ?><span>Vorher / Nachher: bitte beide Bilder wählen</span></div></section>
<?php           }
                break;
            } ?>
<section class="panel pb-ba-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php $baAlt = trim($d['alt']) !== '' ? trim($d['alt']) : trim($d['caption']);   // Bildbeschreibung (sonst Bildunterschrift) + „vorher/nachher“ ?>
    <figure class="pb-ba" style="--pos:<?= (int) $d['start'] ?>%">
        <?= pb_img($d['after'], 2048, '(max-width: 1100px) 100vw, 1100px', $baAlt !== '' ? $baAlt . ' – ' . ($d['lAfter'] ?: 'nachher') : $d['lAfter']) ?>
        <div class="pb-ba-before"><?= pb_img($d['before'], 2048, '(max-width: 1100px) 100vw, 1100px', $baAlt !== '' ? $baAlt . ' – ' . ($d['lBefore'] ?: 'vorher') : $d['lBefore']) ?></div>
        <span class="pb-ba-line" aria-hidden="true"><i></i></span>
        <?php if ($d['lBefore'] !== ''): ?><span class="pb-ba-tag is-l"><?= e($d['lBefore']) ?></span><?php endif; ?>
        <?php if ($d['lAfter'] !== ''): ?><span class="pb-ba-tag is-r"><?= e($d['lAfter']) ?></span><?php endif; ?>
        <input class="pb-ba-range" type="range" min="0" max="100" value="<?= (int) $d['start'] ?>" aria-label="Vorher/Nachher vergleichen">
    </figure>
    <?php if ($d['caption'] !== ''): ?><p class="muted pb-caption"><?= e($d['caption']) ?></p><?php endif; ?>
</section>
<?php       break;

        case 'slider':
            $imgs = array_values(array_filter($d['images'], fn($x) => $x['image'] !== ''));
            if (!$imgs) {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('image') ?><span>Bild-Slider: bitte Bilder hinzufügen</span></div></section>
<?php           }
                break;
            }
            $n = count($imgs); ?>
<section class="panel pb-sl-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div><span class="chip"><?= $n ?> <?= $n === 1 ? 'Bild' : 'Bilder' ?></span></div><?php endif; ?>
    <div class="pb-sl pb-sl-<?= e($d['ratio']) ?>" data-slider data-autoplay="<?= (int) $d['autoplay'] ?>" role="region" aria-roledescription="Karussell" aria-label="<?= e($d['title'] ?: 'Bilder') ?>">
        <div class="pb-sl-track" tabindex="0">
            <?php foreach ($imgs as $k => $im): ?>
                <figure class="pb-sl-slide" role="group" aria-roledescription="Folie" aria-label="<?= $k + 1 ?> von <?= $n ?>">
                    <button type="button" class="pb-sl-img" data-gallery="sl-<?= e($b['id']) ?>" data-credit="<?= e($d['credit']) ?>" data-full="<?= e(pb_img_full($im['image'])) ?>" aria-label="Bild <?= $k + 1 ?> groß anzeigen">
                        <?= pb_img($im['image'], 2048, '(max-width: 1100px) 100vw, 1100px', $im['alt'], $k === 0 ? 'fetchpriority="high"' : 'loading="lazy"') ?>
                    </button>
                    <?php if ($im['caption'] !== ''): ?><figcaption><?= e($im['caption']) ?></figcaption><?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php if ($n > 1): ?>
            <button type="button" class="pb-sl-nav is-prev" data-sl-prev aria-label="Vorheriges Bild"><?= icon('back') ?></button>
            <button type="button" class="pb-sl-nav is-next" data-sl-next aria-label="Nächstes Bild"><?= icon('arrow') ?></button>
            <div class="pb-sl-dots" role="tablist" aria-label="Bild wählen">
                <?php for ($k = 0; $k < $n; $k++): ?><button type="button" role="tab" data-sl-dot="<?= $k ?>" aria-label="Bild <?= $k + 1 ?>"<?= $k === 0 ? ' aria-selected="true" class="is-active"' : '' ?>></button><?php endfor; ?>
            </div>
            <?php if ((int) $d['autoplay'] > 0): ?><button type="button" class="pb-sl-pause" data-sl-pause aria-label="Automatisches Weiterblättern anhalten"><i></i></button><?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?php       break;

        case 'baslides':
            $pairs = array_values(array_filter($d['items'], fn($x) => $x['before'] !== '' && $x['after'] !== ''));
            if (!$pairs) {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('split') ?><span>Vorher / Nachher (Serie): bitte je Vergleich beide Bilder wählen</span></div></section>
<?php           }
                break;
            }
            $n = count($pairs); ?>
<section class="panel pb-ba-wrap pb-bas"<?= $attr ?> data-baslides>
    <div class="panel-head">
        <div><?= pb_head($d) ?></div>
        <?php if ($n > 1): ?><div class="pb-bas-nav">
            <button type="button" class="pb-ibtn" data-bas-prev aria-label="Vorheriger Vergleich"><?= icon('back') ?></button>
            <span class="pb-bas-count" aria-live="polite"><b data-bas-no>1</b> / <?= $n ?></span>
            <button type="button" class="pb-ibtn" data-bas-next aria-label="Nächster Vergleich"><?= icon('arrow') ?></button>
        </div><?php endif; ?>
    </div>
    <?php foreach ($pairs as $k => $p): ?>
        <div class="pb-bas-item" data-bas-item<?= $k ? ' hidden' : '' ?>>
            <figure class="pb-ba" style="--pos:<?= (int) $d['start'] ?>%">
                <?= pb_img($p['after'], 2048, '(max-width: 1100px) 100vw, 1100px', $d['lAfter'], $k ? 'loading="lazy"' : '') ?>
                <div class="pb-ba-before"><?= pb_img($p['before'], 2048, '(max-width: 1100px) 100vw, 1100px', $d['lBefore'], $k ? 'loading="lazy"' : '') ?></div>
                <span class="pb-ba-line" aria-hidden="true"><i></i></span>
                <?php if ($d['lBefore'] !== ''): ?><span class="pb-ba-tag is-l"><?= e($d['lBefore']) ?></span><?php endif; ?>
                <?php if ($d['lAfter'] !== ''): ?><span class="pb-ba-tag is-r"><?= e($d['lAfter']) ?></span><?php endif; ?>
                <input class="pb-ba-range" type="range" min="0" max="100" value="<?= (int) $d['start'] ?>" aria-label="Vorher/Nachher vergleichen (<?= $k + 1 ?> von <?= $n ?>)">
            </figure>
            <?php if ($p['caption'] !== ''): ?><p class="muted pb-caption"><?= e($p['caption']) ?></p><?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($n > 1): ?><div class="pb-bas-thumbs" role="tablist" aria-label="Vergleich wählen">
        <?php foreach ($pairs as $k => $p): ?><button type="button" role="tab" data-bas-go="<?= $k ?>" aria-label="Vergleich <?= $k + 1 ?><?= $p['caption'] !== '' ? ': ' . e($p['caption']) : '' ?>"<?= $k === 0 ? ' aria-selected="true" class="is-active"' : '' ?>><?= pb_img($p['after'], 640, '120px', '', 'loading="lazy"') ?></button><?php endforeach; ?>
    </div><?php endif; ?>
</section>
<?php       break;

        case 'countdown':
            $cdEv = null;
            if (($d['source'] ?? 'date') === 'next') {
                // nächster Termin aus den „Termine“-Bausteinen; bei „Link nach dem Termin“ bleibt ein gerade gelaufener 3 Tage stehen
                $nx = pb_next_event($d['after'] === 'link' ? 3 : 0);
                if (!$nx) {
                    if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('clock') ?><span>Countdown: Kein kommender Termin gefunden – lege Termine im Baustein „Termine“ an (auf dieser oder einer veröffentlichten Seite). Live bleibt der Countdown bis dahin ausgeblendet.</span></div></section>
<?php               }
                    break;
                }
                [$cdEv, $target] = $nx;
                $d['date'] = $cdEv['date'];
                $time = pb_ev_time($cdEv['time']);
                if (trim($d['title']) === '') $d['title'] = $cdEv['title'];
            } else {
                $time = preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim($d['time']), $tm) ? sprintf('%02d:%02d', $tm[1], $tm[2]) : '00:00';
                if ($d['date'] === '') {
                    if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('clock') ?><span>Countdown: bitte ein Datum wählen</span></div></section>
<?php               }
                    break;
                }
                try {
                    $target = new DateTimeImmutable($d['date'] . ' ' . $time . ':00');   // Zeitzone der Website (Europe/Berlin)
                } catch (Throwable $e) {
                    break;
                }
            }
            // Link nach dem Termin (Galerie/Bericht): eigener, sonst der des Termins
            $doneUrl = $d['after'] === 'link' ? ((string) ($d['doneUrl'] ?? '') !== '' ? $d['doneUrl'] : (string) ($cdEv['url'] ?? '')) : '';
            $left = $target->getTimestamp() - time();
            if ($left <= 0 && $d['after'] === 'hide' && empty($GLOBALS['PB_PREVIEW'])) {
                break;
            }
            $parts = $left > 0 ? [intdiv($left, 86400), intdiv($left % 86400, 3600), intdiv($left % 3600, 60), $left % 60] : [0, 0, 0, 0];
            $units = [['Tage', 'Tag'], ['Stunden', 'Stunde'], ['Minuten', 'Minute'], ['Sekunden', 'Sekunde']];
            if (!$d['seconds']) {
                array_pop($units);
            } ?>
<section class="panel pb-cd-wrap pb-cd-<?= $d['style'] === 'compact' ? 'compact' : 'big' ?>"<?= $attr ?>>
    <div class="pb-cd-head">
        <div><?= pb_head($d) ?></div>
        <span class="pb-cd-when"><?= icon('calendar') ?><?= e($cdEv ? pb_date_range($cdEv['date'], $cdEv['end']) : de_date($d['date'])) ?><?= $time !== '' ? ' · ' . e($time) . ' Uhr' : '' ?><?= $cdEv && $cdEv['place'] !== '' ? ' · ' . e($cdEv['place']) : '' ?></span>
    </div>
    <div class="pb-cd" data-countdown="<?= e($target->format(DATE_ATOM)) ?>" data-after="<?= e($d['after']) ?>"<?= $left <= 0 ? ' data-done' : '' ?> role="timer" aria-live="off">
        <div class="pb-cd-units">
            <?php foreach ($units as $k => [$pl, $sg]): ?>
                <div class="pb-cd-unit"><b data-cd="<?= $k ?>"><?= $k ? str_pad((string) $parts[$k], 2, '0', STR_PAD_LEFT) : $parts[0] ?></b><small data-pl="<?= e($pl) ?>" data-sg="<?= e($sg) ?>"><?= $parts[$k] === 1 ? $sg : $pl ?></small></div>
            <?php endforeach; ?>
        </div>
        <p class="pb-cd-done"><?= e($d['done']) ?></p>
    </div>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-cd-text"><?= pb_md($d['text']) ?></div><?php endif; ?>
    <?= pb_button($d['urlLabel'] ?: 'Mehr erfahren', $d['url'], 'btn-primary pb-cd-btn' . ($doneUrl !== '' ? ' pb-cd-pre' : '')) ?>
    <?= $doneUrl !== '' ? pb_button($d['doneLabel'] ?: 'Galerie & Bericht ansehen', $doneUrl, 'btn-primary pb-cd-btn pb-cd-post') : '' ?>
</section>
<?php       break;

        case 'row':
        case 'grid':
            if ($b['type'] === 'row' && $d['mode'] === 'blocks') {   // Gruppe: echte Bausteine nebeneinander
                echo pb_group_html($d, $attr);
                break;
            }
            $cols = max(2, min(4, (int) $d['columns']));
            $slots = $cols * ($b['type'] === 'grid' ? 2 : 1);
            $cells = array_slice($d['cells'], 0, $slots);
            // gefüllt = hat zur gewählten Art passenden Inhalt (reines Bild zählt keinen Text, reiner Text kein Bild)
            $filled = array_filter($cells, fn($x) => ($x['kind'] !== 'text' && $x['image'] !== '') || ($x['kind'] !== 'image' && trim($x['title'] . $x['text']) !== ''));
            if (!$filled && empty($GLOBALS['PB_PREVIEW'])) {
                break;
            }
            $imgOnly = !array_filter($cells, fn($x) => $x['kind'] !== 'image');
            $sizes = '(max-width: 520px) ' . ($imgOnly ? '50vw' : '100vw') . ', (max-width: 900px) 50vw, ' . (int) (1100 / $cols) . 'px'; ?>
<section class="panel pb-gr-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-gr pb-gr-<?= e($d['ratio']) ?> pb-gr-<?= $d['style'] === 'plain' ? 'plain' : 'card' ?> pb-gr-gap-<?= e($d['gap']) ?><?= $imgOnly ? ' pb-gr-imgonly' : '' ?>" style="--n:<?= $cols ?>">
        <?php for ($k = 0; $k < $slots; $k++):
            $x = $cells[$k] ?? null;
            if (!$x) {
                if (!empty($GLOBALS['PB_PREVIEW'])): ?><div class="pb-gr-cell is-empty"><span><?= icon('plus') ?>Feld <?= $k + 1 ?></span></div><?php endif;
                continue;
            }
            $showImg = $x['kind'] !== 'text';
            $showTxt = $x['kind'] !== 'image';
            $hasTxt = trim($x['title'] . $x['text']) !== '' || ($x['url'] !== '' && $x['urlLabel'] !== '');
            $href = $x['url'] !== '' ? e(pb_href($x['url'])) : '';
            $ext = $x['url'] !== '' && pb_is_external($x['url']) ? ' target="_blank" rel="noopener"' : ''; ?>
            <div class="pb-gr-cell is-<?= e($x['kind']) ?>">
                <?php if ($showImg): ?>
                    <?php if ($x['image'] === ''): ?>
                        <?php if (!empty($GLOBALS['PB_PREVIEW'])): ?><div class="pb-gr-media is-empty"><?= icon('image') ?><small>Bild wählen</small></div><?php endif; ?>
                    <?php elseif ($href !== '' && !$showTxt): ?>
                        <a class="pb-gr-media" href="<?= $href ?>"<?= $ext ?> aria-label="<?= e($x['alt'] ?: ($x['title'] ?: 'Link öffnen')) ?>"><?= pb_img($x['image'], 1280, $sizes, $x['alt']) ?></a>
                    <?php else: ?>
                        <button type="button" class="pb-gr-media" data-gallery="gr-<?= e($b['id']) ?>" data-credit="<?= e($d['credit']) ?>" data-full="<?= e(pb_img_full($x['image'])) ?>" aria-label="<?= e($x['alt'] ?: 'Bild groß anzeigen') ?>"><?= pb_img($x['image'], 1280, $sizes, $x['alt']) ?></button>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($showTxt && $hasTxt): ?>
                    <div class="pb-gr-text">
                        <?php if ($x['title'] !== ''): ?><h3 class="h3"><?= e($x['title']) ?></h3><?php endif; ?>
                        <?php if (trim($x['text']) !== ''): ?><div class="prose muted"><?= pb_md($x['text']) ?></div><?php endif; ?>
                        <?php if ($href !== '' && $x['urlLabel'] !== ''): ?><a class="pb-gr-link" href="<?= $href ?>"<?= $ext ?>><span><?= e($x['urlLabel']) ?></span><?= icon($ext ? 'link' : 'arrow') ?></a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
    <?php if (count($d['cells']) > $slots && !empty($GLOBALS['PB_PREVIEW'])): ?><p class="hint pb-gr-hint">Es <?= count($d['cells']) - $slots === 1 ? 'ist 1 Feld' : 'sind ' . (count($d['cells']) - $slots) . ' Felder' ?> mehr angelegt, als ins Raster passen – <?= count($d['cells']) - $slots === 1 ? 'es wird' : 'sie werden' ?> nicht angezeigt.</p><?php endif; ?>
</section>
<?php       break;

        case 'instagram':
            $limit = max(1, min(24, (int) $d['limit']));
            $handle = trim($d['handle']) !== '' ? trim($d['handle']) : (string) cfg('instaHandle');
            $handle = $handle !== '' && $handle[0] !== '@' ? '@' . $handle : $handle;
            $profile = $d['profileUrl'] !== '' ? $d['profileUrl'] : (string) cfg('instagram');
            $isIg = fn(string $u) => (bool) preg_match('~^https://(www\.)?instagram\.com/~i', $u);
            $items = [];
            if ($d['source'] === 'embed') {
                foreach ($d['posts'] as $p) {   // nur echte Beitrags-Links: /p/…, /reel/…, /tv/…
                    if (preg_match('~^https://(?:www\.)?instagram\.com/(?:[A-Za-z0-9_.]+/)?(p|reel|tv)/([A-Za-z0-9_-]{5,40})~', $p['url'], $m)) {
                        $items[] = ['code' => $m[2], 'kind' => $m[1], 'url' => 'https://www.instagram.com/' . $m[1] . '/' . $m[2] . '/'];
                    }
                }
            } else {
                $items = array_values(array_filter($d['posts'], fn($p) => $p['image'] !== ''));
            }
            $items = array_slice($items, 0, $limit);
            if (!$items && !$d['profile'] && empty($GLOBALS['PB_PREVIEW'])) {
                break;
            }
            $cols = max(2, min(4, (int) $d['columns'])); ?>
<section class="panel pb-ig-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== '' || ($d['source'] === 'embed' && count($items) > 1)): /* „Alle laden“ auch ohne Überschrift */ ?><div class="panel-head"><div><?= pb_head($d) ?></div><?php if ($d['source'] === 'embed' && count($items) > 1): ?><button type="button" class="btn btn-ghost pb-sm" data-ig-all><?= icon_instagram() ?><span>Alle Beiträge laden</span></button><?php endif; ?></div><?php endif; ?>
    <?php if ($d['profile'] && ($handle !== '' || $profile !== '')): ?>
        <div class="pb-ig-profile">
            <span class="pb-ig-avatar"><?php if ($d['avatar'] !== ''): ?><?= pb_img($d['avatar'], 640, '64px', '') ?><?php else: ?><img src="<?= e(asset(brand_logo())) ?>" alt="" width="96" height="42"><?php endif; ?></span>
            <div class="pb-ig-who"><b><?= e($handle ?: 'Instagram') ?></b><small><?= e((string) cfg('siteName')) ?> auf Instagram</small></div>
            <?php if ($profile !== '' && $isIg($profile)): ?><a class="btn btn-primary pb-ig-follow" href="<?= e($profile) ?>" target="_blank" rel="noopener"><?= icon_instagram() ?><span>Folgen</span></a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!$items): ?>
        <?php if (!empty($GLOBALS['PB_PREVIEW'])): ?><div class="pb-empty"><?= icon_instagram() ?><span><?= $d['source'] === 'embed' ? 'Bitte Links zu Instagram-Beiträgen eintragen (…/p/… oder …/reel/…).' : 'Bitte Beiträge mit Bild hinzufügen.' ?></span></div><?php endif; ?>
    <?php elseif ($d['source'] === 'embed'): ?>
        <div class="pb-ig-grid pb-ig-embeds" style="--n:<?= min($cols, 3) ?>">
            <?php foreach ($items as $it): ?>
                <div class="pb-ig-embed">
                    <button type="button" class="pb-ig-load" data-embed="https://www.instagram.com/<?= e($it['kind']) ?>/<?= e($it['code']) ?>/embed/captioned/">
                        <span class="pb-ig-load-ico"><?= icon_instagram() ?></span>
                        <b><?= $it['kind'] === 'p' ? 'Instagram-Beitrag' : 'Instagram-Reel' ?> laden</b>
                        <small>Beim Laden werden Daten an Instagram (Meta) übertragen.</small>
                    </button>
                    <a class="pb-ig-open" href="<?= e($it['url']) ?>" target="_blank" rel="noopener">Auf Instagram öffnen <?= icon('link') ?></a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="pb-ig-grid" style="--n:<?= $cols ?>">
            <?php foreach ($items as $it): $href = $it['url'] !== '' ? $it['url'] : $profile; $tag = $href !== '' ? 'a' : 'div';   // ohne Ziel kein toter Link (href="#") ?>
                <<?= $tag ?> class="pb-ig-post"<?php if ($href !== ''): ?> href="<?= e(pb_href($href)) ?>"<?= $isIg($href) ? ' target="_blank" rel="noopener"' : '' ?> aria-label="<?= e(trim(mb_substr($it['caption'], 0, 90)) ?: 'Beitrag auf Instagram') ?>"<?php endif; ?>>
                    <?= pb_img($it['image'], 640, '(max-width: 520px) 50vw, (max-width: 900px) 33vw, ' . (int) (1100 / $cols) . 'px', mb_substr($it['caption'], 0, 120)) ?>
                    <?php if ($it['kind'] !== 'post'): ?><span class="pb-ig-kind" title="<?= $it['kind'] === 'reel' ? 'Reel' : 'Mehrere Bilder' ?>"><?= icon($it['kind'] === 'reel' ? 'video' : 'layers') ?></span><?php endif; ?>
                    <span class="pb-ig-over"><?= icon_instagram() ?><?php if (trim($it['caption']) !== ''): ?><span><?= e($it['caption']) ?></span><?php endif; ?></span>
                </<?= $tag ?>>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php       break;

        case 'video':
            $player = pb_video_embed($d['url'], $d['poster'], $d['ratio'], (bool) $d['loop']);
            if ($player === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('video') ?><span>Video: bitte einen YouTube-, Vimeo- oder MP4-Link eintragen</span></div></section>
<?php           }
                break;
            } ?>
<section class="panel pb-video-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?= $player ?>
    <?php if ($d['caption'] !== ''): ?><p class="muted pb-caption"><?= e($d['caption']) ?></p><?php endif; ?>
</section>
<?php       break;

        case 'portfolio':
            $items = array_values(array_filter($d['items'], fn($p) => $p['title'] !== '' || $p['image'] !== ''));
            if (!$items && empty($GLOBALS['PB_PREVIEW'])) break;   // live ohne Projekte: nichts (Platzhalter nur in der Vorschau)
            $cats = array_values(array_unique(array_filter(array_map(fn($p) => trim($p['category']), $items))));
            $ratio = in_array($d['ratio'], ['4/3', '16/9', '1/1', '3/4'], true) ? $d['ratio'] : '4/3';
            $pid = 'pf-' . $b['id']; ?>
<section class="panel pb-pf" data-pf<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div><span class="chip" data-pf-count><?= count($items) ?> <?= count($items) === 1 ? 'Projekt' : 'Projekte' ?></span></div><?php endif; ?>
    <?php if ($d['filter'] && count($cats) > 1): ?>
        <div class="pb-pf-filter" role="group" aria-label="Nach Kategorie filtern">
            <button type="button" class="is-active" data-pf-filter="" aria-pressed="true">Alle</button>
            <?php foreach ($cats as $c): ?><button type="button" data-pf-filter="<?= e(mb_strtolower($c)) ?>" aria-pressed="false"><?= e($c) ?></button><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$items): ?>
        <div class="pb-empty"><?= icon('grid') ?><span>Noch keine Projekte im Portfolio</span></div>
    <?php else: ?>
    <div class="grid grid-<?= e($d['columns']) ?> pb-pf-grid">
        <?php foreach ($items as $n => $p): ?>
            <button type="button" class="pb-pf-item" data-cat="<?= e(mb_strtolower(trim($p['category']))) ?>" data-pf-open="<?= e($pid . '-' . $n) ?>" aria-haspopup="dialog">
                <span class="pb-pf-media" style="aspect-ratio:<?= e($ratio) ?>">
                    <?php if ($p['image'] !== ''): ?><?= pb_img($p['image'], 640, '(max-width: 760px) 100vw, (max-width: 1100px) 50vw, ' . ($d['columns'] === '2' ? '640px' : '440px')) ?><?php else: ?><span class="card-noimg"><?= icon('image') ?></span><?php endif; ?>
                    <?php if ($p['video'] !== ''): ?><span class="pb-pf-badge"><?= icon('video') ?>Video</span><?php endif; ?>
                </span>
                <span class="pb-pf-cap">
                    <?php if ($p['category'] . $p['meta'] !== ''): ?><span class="kicker"><?= e(implode(' · ', array_filter([$p['category'], $p['meta']]))) ?></span><?php endif; ?>
                    <span class="h3"><?= e($p['title']) ?></span>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
    <p class="muted pb-pf-none" data-pf-none hidden>In dieser Kategorie gibt es noch keine Projekte.</p>
    <?php foreach ($items as $n => $p):
        $gal = array_values(array_filter(array_merge([$p['image']], array_column($p['images'] ?? [], 'image'))));
        $player = $p['video'] !== '' ? pb_video_embed($p['video'], ($pv = pb_img_variants($p['image'])) ? ($pv[1280] ?? end($pv)) : $p['image']) : ''; ?>
        <div class="pb-pf-dialog" id="<?= e($pid . '-' . $n) ?>" role="dialog" aria-modal="true" aria-label="<?= e($p['title']) ?>" hidden>
            <div class="pb-pf-sheet panel">
                <button type="button" class="pb-pf-close" data-pf-close aria-label="Schließen"><?= icon('close') ?></button>
                <div class="pb-pf-head">
                    <?php if ($p['category'] . $p['meta'] !== ''): ?><span class="kicker"><?= e(implode(' · ', array_filter([$p['category'], $p['meta']]))) ?></span><?php endif; ?>
                    <h3 class="h2"><?= e($p['title']) ?></h3>
                </div>
                <?php if ($player !== ''): ?><?= $player ?><?php endif; ?>
                <?php if (trim($p['text']) !== ''): ?><div class="prose pb-prose"><?= pb_md($p['text']) ?></div><?php endif; ?>
                <?php if ($gal && ($player === '' || count($gal) > 1)): ?>
                    <div class="gallery pb-pf-gallery">
                        <?php foreach ($player !== '' ? array_slice($gal, 1) : $gal as $im): ?>
                            <button type="button" class="gallery-item" data-gallery="<?= e($pid . '-' . $n) ?>-g" data-credit="<?= e(CREDIT_E5) ?>" data-full="<?= e(pb_img_full($im)) ?>"><?= pb_img($im, 640, '(max-width: 760px) 50vw, 320px', $p['title']) ?></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?= ($btn = pb_button($p['urlLabel'] ?: 'Mehr erfahren', $p['url'], 'btn-primary')) !== '' ? '<div class="btn-row">' . $btn . '</div>' : '' ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php       break;

        case 'reel':
            $info = null;   // keine Fileserver-Freigaben in SimplePage
            $src = $info && $info['inline'] !== '' && $info['kind'] === 'video' ? $info['inline'] : ($d['video'] !== '' && preg_match('~\.(mp4|webm|m4v|mov)(\?.*)?$~i', $d['video']) ? pb_href($d['video']) : '');
            $hasText = $d['tag'] . $d['title'] . $d['accent'] . trim($d['text']) !== ''; ?>
<section class="panel pb-reel h-<?= e($d['height']) ?> sh-<?= e($d['shade']) ?> al-<?= e($d['align']) ?>" data-reel<?= $attr ?>>
    <div class="pb-reel-media" aria-hidden="true">
        <?php if ($d['poster'] !== ''): ?><?= pb_img($d['poster'], 2048, '100vw', '', 'class="pb-reel-poster" fetchpriority="high"') ?><?php endif; ?>
        <?php if ($src !== ''): ?><video class="pb-reel-video" src="<?= e($src) ?>" muted loop playsinline preload="metadata" data-autoplay></video><?php endif; ?>
    </div>
    <?php if ($src === '' && $d['poster'] === '' && !empty($GLOBALS['PB_PREVIEW'])): ?>
        <div class="pb-reel-hint"><?= icon('video') ?><span>Showreel: MP4-/WebM-Adresse eintragen</span></div>
    <?php endif; ?>
    <?php if ($hasText): ?>
    <div class="pb-reel-text">
        <?php if ($d['tag'] !== ''): ?><span class="tag"><?= e($d['tag']) ?></span><?php endif; ?>
        <?php if ($d['title'] . $d['accent'] !== ''): ?><h1 class="display"><?= e($d['title']) ?><?php if ($d['accent'] !== ''): ?> <em><?= e($d['accent']) ?></em><?php endif; ?></h1><?php endif; ?>
        <?php if (trim($d['text']) !== ''): ?><div class="hero-lead prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
        <?php $btns = pb_button($d['btn1_label'], $d['btn1_url'], 'btn-primary') . pb_button($d['btn2_label'], $d['btn2_url'], 'btn-silver');
        if ($btns !== ''): ?><div class="btn-row"><?= $btns ?></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($src !== ''): ?><button type="button" class="pb-reel-toggle" data-reel-toggle aria-label="Video anhalten" title="Video anhalten / abspielen"><span class="is-pause"></span></button><?php endif; ?>
</section>
<?php       break;

        case 'logos':
            $wall = $d['mode'] === 'wall';
            // Marken-Wand: auch Einträge nur mit Namen (Schriftzug statt Logo)
            $logos = array_values(array_filter($d['items'], fn($l) => $l['image'] !== '' || ($wall && trim($l['name']) !== '')));
            if ($wall && $logos) {
                $tile = function (array $l): string {
                    $c = preg_match('/^#[0-9a-f]{6}$/i', (string) $l['color']) ? $l['color'] : '#2f6bff';
                    $in = $l['image'] !== '' ? '<img src="' . e(pb_src($l['image'])) . '" alt="' . e($l['name']) . '" loading="lazy">' : '<span class="pb-wall-name">' . e($l['name']) . '</span>';
                    if ($l['url'] === '') return '<li class="pb-wall-tile" style="--b:' . $c . '">' . $in . '</li>';
                    $ext = pb_is_external($l['url']) ? ' target="_blank" rel="noopener"' : '';
                    return '<li class="pb-wall-tile" style="--b:' . $c . '"><a href="' . e(pb_href($l['url'])) . '"' . $ext . ' aria-label="' . e($l['name'] ?: (string) (parse_url($l['url'], PHP_URL_HOST) ?: $l['url'])) . '">' . $in . '</a></li>';
                }; ?>
<section class="panel pb-logos is-wall sz-<?= e($d['size']) ?><?= $d['gray'] ? ' is-gray' : '' ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="pb-logos-head"><?= pb_head($d) ?></div><?php endif; ?>
    <ul class="pb-wall"><?php foreach ($logos as $l) echo $tile($l); ?></ul>
</section>
<?php           break;
            }
            if (!$logos) {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('star') ?><span>Logo-Leiste: noch keine Logos hinzugefügt</span></div></section>
<?php           }
                break;
            }
            $one = function (array $l, bool $dup) {
                $img = '<img src="' . e(pb_src($l['image'])) . '" alt="' . ($dup ? '' : e($l['name'])) . '" loading="lazy">';
                if ($l['url'] === '') {
                    return '<li class="pb-logo"' . ($dup ? ' aria-hidden="true"' : '') . '>' . $img . '</li>';
                }
                $ext = pb_is_external($l['url']) ? ' target="_blank" rel="noopener"' : '';
                // Link braucht einen Namen: ohne „Name“ die Adresse (sonst liest der Screenreader nur „Link“)
                $lname = $l['name'] !== '' ? $l['name'] : (string) (parse_url($l['url'], PHP_URL_HOST) ?: $l['url']);
                return '<li class="pb-logo"' . ($dup ? ' aria-hidden="true"' : '') . '><a href="' . e(pb_href($l['url'])) . '"' . $ext . ($dup ? ' tabindex="-1"' : '') . (!$dup ? ' title="' . e($lname) . '" aria-label="' . e($lname) . '"' : '') . '>' . $img . '</a></li>';
            };
            $marquee = $d['mode'] === 'marquee'; ?>
<section class="panel pb-logos is-<?= $marquee ? 'marquee' : 'grid' ?> sz-<?= e($d['size']) ?> sp-<?= e($d['speed']) ?><?= $d['gray'] ? ' is-gray' : '' ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="pb-logos-head"><?= pb_head($d) ?></div><?php endif; ?>
    <?php if ($marquee): ?>
        <div class="pb-logos-track" style="--n:<?= count($logos) ?>">
            <ul class="pb-logos-row"><?php foreach ($logos as $l) echo $one($l, false); ?><?php foreach ($logos as $l) echo $one($l, true); ?></ul>
        </div>
    <?php else: ?>
        <ul class="pb-logos-grid"><?php foreach ($logos as $l) echo $one($l, false); ?></ul>
    <?php endif; ?>
</section>
<?php       break;

        case 'events':
            $today = date('Y-m-d');
            $up = [];
            $past = [];
            foreach ($d['items'] as $ev) {
                if (trim($ev['title']) === '') {
                    continue;
                }
                $last = $ev['end'] !== '' && $ev['end'] > $ev['date'] ? $ev['end'] : $ev['date'];
                if ($last !== '' && $last < $today) {
                    $past[] = $ev;
                } else {
                    $up[] = $ev;
                }
            }
            usort($up, fn($a, $c) => strcmp($a['date'] ?: '9999', $c['date'] ?: '9999'));   // ohne Datum („Termin folgt“) ans Ende
            usort($past, fn($a, $c) => strcmp($c['date'], $a['date']));
            if ((int) $d['limit'] > 0) {
                $up = array_slice($up, 0, (int) $d['limit']);
            }
            $ics = !empty($d['ics']);
            $row = function (array $ev, bool $isPast) use ($today, $ics) {
                $now = !$isPast && $ev['date'] !== '' && $ev['date'] <= $today;
                $mon = $ev['date'] !== '' ? ['', 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'][(int) substr($ev['date'], 5, 2)] : '';
                ob_start(); ?>
                <li class="pb-ev<?= $isPast ? ' is-past' : '' ?><?= $now ? ' is-now' : '' ?>">
                    <span class="pb-ev-cal" aria-hidden="true"><?php if ($ev['date'] !== ''): ?><b><?= (int) substr($ev['date'], 8, 2) ?></b><small><?= $mon ?> <?= substr($ev['date'], 2, 2) ?></small><?php else: ?><b>?</b><small>folgt</small><?php endif; ?></span>
                    <div class="pb-ev-body">
                        <span class="pb-ev-when"><?php if ($now): ?><em class="pb-ev-live">Läuft gerade</em> <?php endif; ?><?= e(pb_date_range($ev['date'], $ev['end'])) ?><?= $ev['time'] !== '' ? ' · ' . e($ev['time']) : '' ?></span>
                        <h3 class="h3"><?= e($ev['title']) ?></h3>
                        <?php if ($ev['place'] !== ''): ?><span class="pb-ev-place"><?= icon('pin') ?><?= e($ev['place']) ?></span><?php endif; ?>
                        <?php if (trim($ev['text']) !== ''): ?><div class="prose muted"><?= pb_md($ev['text']) ?></div><?php endif; ?>
                    </div>
                    <?php $evBtn = pb_button($ev['urlLabel'] ?: 'Mehr erfahren', $ev['url'], 'btn-ghost pb-ev-btn');
                    $evIcs = $ics && !$isPast && $ev['date'] !== '' ? pb_ics_href($ev, preg_match('~^https?://~i', $ev['url']) ? $ev['url'] : '') : '';
                    if ($evBtn . $evIcs !== ''): ?>
                    <div class="pb-ev-acts">
                        <?php if ($evIcs !== ''): ?><a class="btn btn-ghost pb-ev-ics" href="<?= e($evIcs) ?>" download="<?= e(trim(preg_replace('/[^A-Za-z0-9äöüÄÖÜß]+/u', '-', $ev['title']), '-') ?: 'termin') ?>.ics" aria-label="<?= e($ev['title']) ?> in den Kalender eintragen"><?= icon('calendar') ?><span>In Kalender</span></a><?php endif; ?>
                        <?= $evBtn ?>
                    </div>
                    <?php endif; ?>
                </li>
<?php           return (string) ob_get_clean();
            }; ?>
<section class="panel pb-events"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php if ($up): ?>
        <ol class="pb-ev-list"><?php foreach ($up as $ev) echo $row($ev, false); ?><?php if ($d['show'] === 'all') foreach ($past as $ev) echo $row($ev, true); ?></ol>
    <?php else: ?>
        <p class="muted pb-ev-empty"><?= icon('calendar') ?><span><?= e($d['empty']) ?></span></p>
        <?php if ($d['show'] === 'all' && $past): ?><ol class="pb-ev-list"><?php foreach ($past as $ev) echo $row($ev, true); ?></ol><?php endif; ?>
    <?php endif; ?>
    <?php if ($d['show'] === 'archive' && $past): ?>
        <details class="pb-ev-archive">
            <summary><span>Vergangene Termine (<?= count($past) ?>)</span><?= icon('down', 'ico pb-faq-ico') ?></summary>
            <ol class="pb-ev-list"><?php foreach ($past as $ev) echo $row($ev, true); ?></ol>
        </details>
    <?php endif; ?>
    <?php if (!empty($d['schema'])) echo pb_events_ld(array_merge($up, $d['show'] !== 'hide' ? $past : [])); /* Google: Schema.org Event */ ?>
</section>
<?php       break;

        case 'downloads':
            $files = [];
            foreach ($d['items'] as $it) {
                $info = null;   // keine Fileserver-Freigaben in SimplePage
                if ($info) {
                    $files[] = ['label' => $it['label'] ?: $info['name'], 'note' => $it['note'], 'href' => $info['download'], 'kind' => $info['kind'], 'ext' => $info['ext'],
                        'size' => $info['size'], 'dir' => $info['dir'], 'count' => $info['count'], 'password' => $info['password'], 'ext_link' => false];
                } elseif ($it['url'] !== '') {
                    $path = (string) parse_url($it['url'], PHP_URL_PATH);
                    $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION));
                    $files[] = ['label' => $it['label'] ?: (basename($path) ?: $it['url']), 'note' => $it['note'], 'href' => pb_href($it['url']), 'kind' => $ext === 'PDF' ? 'pdf' : 'file', 'ext' => strlen($ext) <= 5 ? $ext : '',
                        'size' => '', 'dir' => false, 'count' => 1, 'password' => false, 'ext_link' => pb_is_external($it['url'])];
                } elseif (!empty($GLOBALS['PB_PREVIEW'])) {
                    $files[] = ['missing' => true, 'label' => $it['label'] ?: 'Datei', 'note' => 'Noch kein Link eingetragen – erscheint nicht auf der Website.'];
                }
            }
            if (!$files && empty($GLOBALS['PB_PREVIEW'])) break;   // live ohne Dateien: nichts (Platzhalter nur in der Vorschau)
            $kindIco = ['image' => 'image', 'video' => 'video', 'audio' => 'mic', 'archive' => 'box', 'pdf' => 'doc', 'doc' => 'doc', 'raw' => 'camera']; ?>
<section class="panel pb-dl"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-dl-intro"><?= pb_md($d['text']) ?></div><?php endif; ?>
    <?php if (!$files): ?>
        <div class="pb-empty"><?= icon('download') ?><span>Noch keine Dateien zum Herunterladen</span></div>
    <?php else: ?>
    <ul class="pb-dl-list">
        <?php foreach ($files as $f): ?>
            <?php if (!empty($f['missing'])): ?>
                <li class="pb-dl-item is-missing"><span class="pb-dl-ico"><?= icon('press') ?></span><div class="pb-dl-text"><b><?= e($f['label']) ?></b><span class="muted"><?= e($f['note']) ?></span></div></li>
            <?php continue; endif; ?>
            <li class="pb-dl-item">
                <span class="pb-dl-ico"><?= icon($kindIco[$f['kind']] ?? 'doc') ?></span>
                <div class="pb-dl-text">
                    <b><?= e($f['label']) ?></b>
                    <span class="pb-dl-meta">
                        <?php if ($f['ext'] !== ''): ?><span class="chip"><?= e($f['ext']) ?></span><?php endif; ?>
                        <?php if ($f['size'] !== ''): ?><span><?= e($f['dir'] ? $f['count'] . ($f['count'] === 1 ? ' Datei' : ' Dateien') . ' · ' . $f['size'] : $f['size']) ?></span><?php endif; ?>
                        <?php if ($f['password']): ?><span class="pb-dl-lock"><?= icon('shield') ?>mit Passwort</span><?php endif; ?>
                        <?php if ($f['note'] !== ''): ?><span class="muted"><?= e($f['note']) ?></span><?php endif; ?>
                    </span>
                </div>
                <a class="btn <?= $f['password'] ? 'btn-silver' : 'btn-primary' ?> pb-dl-btn" href="<?= e($f['href']) ?>"<?= $f['ext_link'] || $f['password'] ? ' target="_blank" rel="noopener"' : '' ?>>
                    <span><?= $f['password'] ? 'Öffnen' : ($f['dir'] ? 'Als ZIP laden' : 'Herunterladen') ?></span><?= icon($f['password'] || $f['ext_link'] ? 'link' : 'download') ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<?php       break;

        case 'heading':
            $anchor = pb_anchor((string) $d['anchor']);
            $cls = 'pb-heading al-' . e($d['align']) . ' ln-' . e($d['line']) . ' sz-' . e($d['size']) . ($d['frame'] === 'panel' ? ' panel' : ''); ?>
<header class="<?= $cls ?>"<?= $anchor !== '' ? ' id="' . e($anchor) . '"' : '' ?><?= $attr ?>>
    <?php if ($d['kicker'] !== ''): ?><span class="kicker"><?= e($d['kicker']) ?></span><?php endif; ?>
    <?php $hl = ($d['level'] ?? 'h2') === 'h3' ? 'h3' : 'h2';   // Ebene nur für Gliederung – Optik über .pb-heading-title ?>
    <<?= $hl ?> class="pb-heading-title"><?= e($d['title']) ?></<?= $hl ?>>
    <?php if (trim($d['text']) !== ''): ?><p class="pb-heading-text"><?= nl2br(e(trim($d['text']))) ?></p><?php endif; ?>
    <?php if ($d['line'] !== 'none'): ?><span class="pb-heading-line" aria-hidden="true"></span><?php endif; ?>
</header>
<?php       break;

        case 'loupe':
            $js = ' data-spb="loupe" data-js="' . e(asset('assets/js/blocks.js')) . '"';
            if ($d['image'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('search') . '<span>Bild mit Lupe: noch kein Bild gewählt</span></div></section>';
                break;
            }
            $lpAr = $d['ratio'] === 'auto' ? (pb_img_ratio($d['image']) ?: 1.5) : ['16x9' => 16 / 9, '21x9' => 21 / 9, '3x2' => 1.5][$d['ratio']] ?? 1.5;
            $lpZ = in_array($d['zoom'], ['2', '2.5', '3', '4'], true) ? $d['zoom'] : '2.5'; ?>
<section class="panel pb-lp"<?= $js ?><?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <figure class="pb-lp-fig">
        <div class="pb-lp-box ln-<?= e($d['lens']) ?>" style="--lp-ar:<?= round($lpAr, 4) ?>" data-zoom="<?= e($lpZ) ?>" data-full="<?= e(pb_img_full($d['image'])) ?>">
            <?= pb_img($d['image'], 2048, '(max-width: 1100px) 100vw, 1100px', $d['alt'] ?: $d['caption'], 'loading="lazy" class="pb-lp-img" draggable="false"') ?>
            <span class="pb-lp-lens" aria-hidden="true"></span>
            <?php if ($d['tag']): ?><span class="pb-lp-tag" aria-hidden="true"><?= icon('search') ?>Lupe · <?= e(str_replace('.', ',', $lpZ)) ?>×</span><?php endif; ?>
        </div>
        <?php if ($d['caption'] !== ''): ?><figcaption class="meta pb-lp-cap"><?= e($d['caption']) ?></figcaption><?php endif; ?>
    </figure>
</section>
<?php       break;

        /* ---------- EXIF-Karte: Werte aus dem Bild (img_exif), einzelne Felder von Hand überschreibbar ---------- */
        case 'story':
            $st = array_values(array_filter($d['items'], fn($s) => $s['image'] !== '' || trim($s['title'] . $s['text']) !== ''));
            if (!$st) {
                if (!empty($GLOBALS['PB_PREVIEW'])) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('image') . '<span>Foto-Story: noch keine Kapitel</span></div></section>';
                break;
            } ?>
<section class="panel pb-st side-<?= e(in_array($d['side'], ['left', 'right', 'center'], true) ? $d['side'] : 'left') ?> h-<?= $d['height'] === 'l' ? 'l' : 'm' ?>" data-spb="story" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-st-wrap">
        <div class="pb-st-stage">
            <?php foreach ($st as $k => $s): ?>
                <?php if ($s['image'] !== ''): ?><?= pb_img($s['image'], 2048, '(max-width: 1100px) 100vw, 1100px', $s['alt'] ?: $s['title'], ($k ? 'loading="lazy" ' : '') . 'class="pb-st-img' . ($k === 0 ? ' is-on' : '') . '" data-st-img="' . $k . '"') ?>
                <?php else: ?><span class="pb-st-img pb-st-blank<?= $k === 0 ? ' is-on' : '' ?>" data-st-img="<?= $k ?>"></span><?php endif; ?>
            <?php endforeach; ?>
            <span class="pb-st-count mono" aria-hidden="true"><b data-st-no>01</b> / <?= sprintf('%02d', count($st)) ?></span>
        </div>
        <div class="pb-st-steps">
            <?php foreach ($st as $k => $s): ?>
            <div class="pb-st-card" data-st="<?= $k ?>">
                <?php if ($s['title'] !== ''): ?><b class="pb-st-title"><?= e($s['title']) ?></b><?php endif; ?>
                <?php if (trim($s['text']) !== ''): ?><div class="pb-st-text"><?= pb_md($s['text']) ?></div><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php       break;

        /* ---------- Parallax-Ebenen: drei Ebenen mit unterschiedlichem Tempo (data-speed × Stärke) ---------- */
        case 'parallax':
            if ($d['bg'] === '' && trim($d['text']) === '' && $d['front'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('layers') . '<span>Parallax: noch kein Bild gewählt</span></div></section>';
                break;
            }
            $pxK = ['s' => .5, 'm' => 1, 'l' => 1.6][$d['depth']] ?? 1; ?>
<section class="panel pb-px h-<?= e($d['height']) ?> sh-<?= e($d['shade']) ?>" data-spb="parallax" data-js="<?= e(asset('assets/js/blocks.js')) ?>" data-depth="<?= $pxK ?>"<?= $attr ?>>
    <?php if ($d['bg'] !== ''): ?><div class="pb-px-l pb-px-bg" data-speed="-.25"><?= pb_img($d['bg'], 2048, '100vw', '', 'loading="lazy" aria-hidden="true"') ?></div><?php endif; ?>
    <?php if (trim($d['text']) !== ''): ?><div class="pb-px-l pb-px-txt" data-speed=".3"><h2><?= e($d['text']) ?></h2></div><?php endif; ?>
    <?php if ($d['front'] !== ''): ?><div class="pb-px-l pb-px-front is-<?= $d['frontStyle'] === 'cut' ? 'cut' : 'card' ?>" data-speed=".1"><?= pb_img($d['front'], 1280, '(max-width: 760px) 90vw, 700px', trim($d['text'])) ?></div><?php endif; ?>
    <?php if ($d['sub'] !== ''): ?><span class="pb-px-sub mono"><?= e($d['sub']) ?></span><?php endif; ?>
</section>
<?php       break;

        /* ---------- Horizontales Scroll-Band: ohne Skript/bei „Weniger Bewegung“ seitlich wischbar, sonst an Scrollen gekoppelt ---------- */
        case 'hscroll':
            $hs = array_values(array_filter($d['images'], fn($s) => $s['image'] !== ''));
            if (!$hs) {
                if (!empty($GLOBALS['PB_PREVIEW'])) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('arrow') . '<span>Scroll-Band: noch keine Bilder</span></div></section>';
                break;
            } ?>
<section class="panel pb-hs r-<?= e($d['ratio']) ?>" data-spb="hscroll" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-hs-track">
        <div class="pb-hs-pin">
            <ul class="pb-hs-row">
                <?php foreach ($hs as $k => $s): ?>
                <li class="pb-hs-card">
                    <button type="button" class="gallery-item" data-gallery="hs-<?= $i ?>" data-full="<?= e(pb_img_full($s['image'])) ?>"<?= $s['caption'] !== '' ? ' data-caption="' . e($s['caption']) . '"' : '' ?>>
                        <?= pb_img($s['image'], 1280, '(max-width: 760px) 80vw, 560px', $s['alt'] ?: $s['caption']) ?>
                    </button>
                    <?php if ($d['count']): ?><span class="pb-hs-no mono" aria-hidden="true"><?= sprintf('%02d', $k + 1) ?> / <?= sprintf('%02d', count($hs)) ?></span><?php endif; ?>
                    <?php if ($s['caption'] !== ''): ?><span class="pb-hs-cap"><?= e($s['caption']) ?></span><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>
<?php       break;

        /* ---------- Termin-Anfrage: Kalender (belegte Tage vom Server), Absenden → booking_handle() in inc/contact.php ---------- */
        case 'booking':
            $bkId = (string) ($b['id'] ?? $i);
            $bk = booking_window($d);
            $bkSt = $GLOBALS['BOOKING'][$bkId] ?? ['errors' => [], 'old' => [], 'status' => null];
            $bkOld = ($bkSt['old'] ?? []) + ['name' => '', 'email' => '', 'datum' => '', 'art' => '', 'nachricht' => '', 'consent' => ''];
            $bkErr = $bkSt['errors'] ?? [];
            $bkPrev = !empty($GLOBALS['PB_PREVIEW']);
            $bkSelf = $GLOBALS['PB_SELF'] ?? '';
            $kinds = booking_kinds($d); ?>
<section class="panel pb-bk" id="termin-<?= e($bkId) ?>" data-spb="booking" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-bk-intro"><?= pb_md($d['text']) ?></div><?php endif; ?>
    <?php if (($bkSt['status'] ?? null) === 'ok'): ?>
        <div class="notice ok" role="status"><?= icon('check') ?><div><h3 class="h3">Anfrage erhalten</h3><p>Danke! Wir prüfen den Termin und melden uns so schnell wie möglich bei dir.</p></div></div>
    <?php else: ?>
    <?php if (isset($bkErr['form']) || ($bkSt['status'] ?? null) === 'fail'): ?>
        <div class="notice err" role="alert"><?= icon('press') ?><div><p><?= e($bkErr['form'] ?? 'Die Anfrage konnte nicht gesendet werden. Bitte versuche es erneut.') ?></p></div></div>
    <?php endif; ?>
    <form class="pb-bk-grid" method="post" action="<?= e($bkSelf) ?>#termin-<?= e($bkId) ?>" novalidate<?= $bkPrev ? ' onsubmit="return false"' : '' ?>>
        <div class="pb-bk-cal" data-busy="<?= e(json_encode($bk['busy'])) ?>" data-min="<?= e($bk['min']) ?>" data-max="<?= e($bk['max']) ?>" data-wd="<?= e($d['weekend']) ?>" data-sel="<?= e($bkOld['datum']) ?>">
            <div class="pb-bk-nav">
                <button type="button" class="pb-ibtn" data-bk-prev aria-label="Vorheriger Monat"><?= icon('back') ?></button>
                <b class="pb-bk-month mono" aria-live="polite"></b>
                <button type="button" class="pb-ibtn" data-bk-next aria-label="Nächster Monat"><?= icon('arrow') ?></button>
            </div>
            <div class="pb-bk-days" role="grid" aria-label="Kalender"></div>
            <div class="pb-bk-legend"><span><i class="is-free"></i>frei</span><span><i class="is-busy"></i>belegt</span><span><i class="is-sel"></i>gewählt</span></div>
        </div>
        <div class="pb-bk-form">
            <input type="hidden" name="bk" value="<?= e($bkId) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="ts" value="<?= e(contact_ts_sign(time())) ?>">
            <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="field<?= isset($bkErr['datum']) ? ' has-error' : '' ?>">
                <span class="label">Gewählter Tag <i>*</i></span>
                <input type="hidden" name="datum" value="<?= e($bkOld['datum']) ?>" data-bk-date>
                <div class="pb-bk-picked" data-bk-picked aria-live="polite"><?= $bkOld['datum'] !== '' ? e(de_date($bkOld['datum'])) : 'Bitte im Kalender einen freien Tag wählen' ?></div>
                <span class="field-error" role="alert"><?= e($bkErr['datum'] ?? '') ?></span>
            </div>
            <?php if ($kinds): ?>
            <div class="field<?= isset($bkErr['art']) ? ' has-error' : '' ?>">
                <label class="label" for="bk-art-<?= e($bkId) ?>">Art <i>*</i></label>
                <select class="select" id="bk-art-<?= e($bkId) ?>" name="art"><?php foreach ($kinds as $kd): ?><option<?= $bkOld['art'] === $kd ? ' selected' : '' ?>><?= e($kd) ?></option><?php endforeach; ?></select>
                <span class="field-error" role="alert"><?= e($bkErr['art'] ?? '') ?></span>
            </div>
            <?php endif; ?>
            <div class="pb-bk-two">
                <div class="field<?= isset($bkErr['name']) ? ' has-error' : '' ?>">
                    <label class="label" for="bk-name-<?= e($bkId) ?>">Name <i>*</i></label>
                    <input class="input" id="bk-name-<?= e($bkId) ?>" name="name" maxlength="100" autocomplete="name" value="<?= e($bkOld['name']) ?>" required>
                    <span class="field-error" role="alert"><?= e($bkErr['name'] ?? '') ?></span>
                </div>
                <div class="field<?= isset($bkErr['email']) ? ' has-error' : '' ?>">
                    <label class="label" for="bk-mail-<?= e($bkId) ?>">E-Mail <i>*</i></label>
                    <input class="input" id="bk-mail-<?= e($bkId) ?>" name="email" type="email" maxlength="190" autocomplete="email" value="<?= e($bkOld['email']) ?>" required>
                    <span class="field-error" role="alert"><?= e($bkErr['email'] ?? '') ?></span>
                </div>
            </div>
            <div class="field">
                <label class="label" for="bk-msg-<?= e($bkId) ?>">Nachricht (optional)</label>
                <textarea class="textarea" id="bk-msg-<?= e($bkId) ?>" name="nachricht" maxlength="3000" rows="3" placeholder="Ort, Uhrzeit, Wünsche …"><?= e($bkOld['nachricht']) ?></textarea>
            </div>
            <div class="field<?= isset($bkErr['consent']) ? ' has-error' : '' ?>">
                <label class="consent"><input type="checkbox" name="consent" value="1"<?= $bkOld['consent'] === '1' ? ' checked' : '' ?>>
                    <span>Ich bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage verarbeitet werden. Details in der <a class="link" href="<?= url('datenschutz') ?>" target="_blank">Datenschutzerklärung</a>.</span></label>
                <span class="field-error" role="alert"><?= e($bkErr['consent'] ?? '') ?></span>
            </div>
            <?php if (!$bkPrev) { require_once __DIR__ . '/captcha.php'; echo captcha_widget('contact', captcha_level('contact')); } ?>
            <button type="submit" class="btn btn-primary"><?= icon('calendar') ?><span><?= e($d['btn'] ?: 'Anfrage senden') ?></span></button>
        </div>
    </form>
    <?php endif; ?>
</section>
<?php       break;

        /* ---------- Presse-Download: Auswahl → ?sppress=<Baustein>&f0=1&f2=1 (press_handle() in pb_render_page streamt das ZIP) ---------- */
        case 'press':
            $pr = [];
            foreach ($d['images'] as $k => $s) {
                if ($s['image'] === '') continue;
                $abs = preg_match('~^uploads/[A-Za-z0-9._-]+$~', $s['image']) ? ROOT . '/' . $s['image'] : '';
                $dim = $abs !== '' && is_file($abs) ? @getimagesize($abs) : false;
                $pr[] = ['k' => $k, 'img' => $s['image'], 'alt' => $s['alt'], 'local' => $abs !== '' && is_file($abs),
                    'dim' => $dim ? $dim[0] . ' × ' . $dim[1] : '', 'size' => $abs !== '' && is_file($abs) ? pb_bytes((int) filesize($abs)) : '',
                    'ext' => strtoupper((string) pathinfo($s['image'], PATHINFO_EXTENSION))];
            }
            if (!$pr) {
                if (!empty($GLOBALS['PB_PREVIEW'])) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('download') . '<span>Presse-Download: noch keine Bilder</span></div></section>';
                break;
            }
            $prId = (string) ($b['id'] ?? $i); ?>
<section class="panel pb-pr" data-spb="press" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-pr-intro"><?= pb_md($d['text']) ?></div><?php endif; ?>
    <form class="pb-pr-form" method="get" action="<?= e($GLOBALS['PB_SELF'] ?? '') ?>"<?= !empty($GLOBALS['PB_PREVIEW']) ? ' onsubmit="return false"' : '' ?>>
        <input type="hidden" name="sppress" value="<?= e($prId) ?>">
        <ul class="pb-pr-grid" style="--cols:<?= (int) $d['columns'] ?: 4 ?>">
            <?php foreach ($pr as $p): ?>
            <li class="pb-pr-item<?= $p['local'] ? '' : ' is-ext' ?>">
                <label class="pb-pr-pick">
                    <?= pb_img($p['img'], 640, '(max-width: 560px) 50vw, 260px', $p['alt']) ?>
                    <input type="checkbox" name="f<?= $p['k'] ?>" value="1" data-pr-box<?= $p['local'] ? '' : ' disabled' ?> aria-label="<?= e(($p['alt'] ?: 'Bild ' . ($p['k'] + 1)) . ' auswählen') ?>">
                    <span class="pb-pr-check" aria-hidden="true"><?= icon('check') ?></span>
                </label>
                <span class="pb-pr-meta mono"><?= e(implode(' · ', array_filter([$p['ext'], $p['dim'], $p['size']]))) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="pb-pr-bar">
            <button type="button" class="btn btn-ghost" data-pr-all><?= icon('check') ?><span>Alle auswählen</span></button>
            <button type="submit" class="btn btn-primary" data-pr-zip disabled><?= icon('download') ?><span>Ausgewählte als ZIP (<b data-pr-n>0</b>)</span></button>
            <span class="hint" data-pr-size></span>
        </div>
    </form>
</section>
<?php       break;

        /* ---------- Live-Status: nur im Zeitraum / während eines Termins (Server), Ende wird im Browser nachgezogen ---------- */
        case 'live':
            $lv = live_state($d);
            $lvPrev = !empty($GLOBALS['PB_PREVIEW']);
            if (!$lv['on'] && !$lvPrev) break; ?>
<section class="panel pb-live c-<?= e($d['color']) ?><?= $lv['on'] ? '' : ' is-off' ?>"<?= $lv['until'] ? ' data-until="' . $lv['until'] . '"' : '' ?> data-spb="live" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <span class="pb-live-dot" aria-hidden="true"></span>
    <div class="pb-live-txt">
        <b><?php if ($d['label'] !== ''): ?><span class="pb-live-lab"><?= e($d['label']) ?>:</span> <?php endif; ?><?= e($lv['title']) ?></b>
        <?php $lvSub = implode(' – ', array_filter([trim($d['text']), $d['dates'] ? $lv['range'] : ''])); if ($lvSub !== ''): ?><small><?= e($lvSub) ?></small><?php endif; ?>
        <?php if (!$lv['on']): ?><small class="pb-live-note"><?= icon('eye') ?><?= e($lv['note']) ?></small><?php endif; ?>
    </div>
    <?= pb_button($d['urlLabel'] ?: 'Mehr', $lv['url'], 'btn-ghost pb-live-btn') ?>
</section>
<?php       break;

        case 'jumpnav':
            // Ziele: automatisch alle sichtbaren Bausteine mit Überschrift nach diesem, sonst die gewählten (fehlende/ausgeblendete fallen weg)
            $all = $GLOBALS['PB_PAGE_BLOCKS'] ?? [];
            $byId = [];
            foreach ($all as $ob) if (is_array($ob) && isset($ob['id'])) $byId[(string) $ob['id']] = $ob;
            $links = [];
            if ($d['mode'] === 'manual') {
                foreach ($d['items'] as $it) {
                    $t = $byId[$it['target']] ?? null;
                    if (!$t || !empty($t['hidden']) || ($t['type'] ?? '') === 'jumpnav') continue;
                    $lbl = trim($it['label']) !== '' ? trim($it['label']) : (pb_block_navlabel($t) ?: (BLOCKS[$t['type']]['label'] ?? 'Abschnitt'));
                    $links[] = [pb_block_anchor($t), $lbl];
                }
            } else {
                $after = false;
                foreach ($all as $ob) {
                    if (!is_array($ob)) continue;
                    if (($ob['id'] ?? null) === ($b['id'] ?? '')) { $after = true; continue; }
                    if (!$after || !empty($ob['hidden']) || in_array($ob['type'] ?? '', ['jumpnav', 'spacer', 'popup', 'marquee', 'html'], true)) continue;
                    if (($lbl = pb_block_navlabel($ob)) !== '') $links[] = [pb_block_anchor($ob), $lbl];
                }
            }
            if (!$links) {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<nav class="panel pb-jn st-bar"<?= $attr ?>><div class="pb-empty"><?= icon('menu') ?><span><?= $d['mode'] === 'manual' ? 'Bitte Einträge hinzufügen und je ein Ziel wählen.' : 'Unter diesem Baustein gibt es noch keine Bausteine mit Überschrift.' ?></span></div></nav>
<?php           }
                break;
            }
            $st = in_array($d['style'], ['bar', 'list', 'dots'], true) ? $d['style'] : 'bar';
            $cls = 'pb-jn st-' . $st . ($st === 'bar' && $d['sticky'] ? ' is-sticky' : '') . ($st === 'bar' ? ' al-' . e($d['align']) : '') . ($st !== 'dots' ? ' panel' : ''); ?>
<nav class="<?= $cls ?>" aria-label="<?= e($d['title'] !== '' ? $d['title'] : 'Auf dieser Seite') ?>" data-spb="jumpnav" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($st !== 'dots' && $d['kicker'] . $d['title'] !== ''): ?><div class="pb-jn-head"><?= pb_head($d, 'h2') ?></div><?php endif; ?>
    <<?= $st === 'list' ? 'ol' : 'ul' ?> class="pb-jn-list">
        <?php foreach ($links as $k => [$href, $lbl]): ?><li><a href="#<?= e($href) ?>" data-jn="<?= e($href) ?>"><?= $st === 'list' ? '<span class="pb-jn-no">' . sprintf('%02d', $k + 1) . '</span>' : '' ?><span class="pb-jn-t"><?= e($lbl) ?></span></a></li><?php endforeach; ?>
    </<?= $st === 'list' ? 'ol' : 'ul' ?>>
</nav>
<?php       break;

        case 'post':   // Blogbeitrag: Adresse aus dem Feld, sonst der Beitrag dieser Seite (blog/<adresse>)
            $ps = pb_slugify((string) $d['post']) ?: (string) ($GLOBALS['PB_CUR_POST'] ?? '');
            $pp = $ps !== '' ? post_get($ps, !empty($GLOBALS['PB_PREVIEW']) || pb_viewer('editor')) : null;
            if (!$pp) {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel pb-empty-page"<?= $attr ?>><div class="pb-empty"><?= icon('blog') ?><span><?= $ps === '' ? 'Baustein „Blogbeitrag“: Diese Seite gehört zu keinem Beitrag – trage die Adresse eines Beitrags ein oder lege die Seite unter blog/&lt;adresse&gt; an.' : 'Kein Blogbeitrag mit der Adresse „' . e($ps) . '“ gefunden.' ?></span></div></section>
<?php           }
                break;
            }
            echo post_parts_html($ps, $pp, $d, $attr, 'post-' . $b['id']);
            break;

        /* ---------- Neue Bausteine (Ergebnisliste … 360°-Panorama); Verhalten: assets/js/blocks.js über data-spb ---------- */
        case 'hotspots':
            $spots = array_values($d['items']);
            if ($d['image'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('cursor') ?><span>Bild mit Hotspots: bitte ein Bild wählen</span></div></section>
<?php           }
                break;
            }
            $num = $d['style'] === 'numbers'; ?>
<section class="panel pb-hs-wrap<?= $num ? ' is-num' : '' ?>" data-spb="hotspots" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-hs-grid">
        <div class="pb-hs">
            <?= pb_img($d['image'], 1280, '(max-width: 900px) 92vw, 900px', trim($d['alt']) !== '' ? $d['alt'] : strip_tags($d['title']), 'class="pb-hs-img" loading="lazy"') ?>
            <?php foreach ($spots as $k => $s): ?>
                <button type="button" class="pb-hs-spot" style="left:<?= (int) $s['x'] ?>%;top:<?= (int) $s['y'] ?>%" data-hs="<?= $k ?>" aria-label="<?= e($s['title']) ?>" aria-expanded="false"><?= $num ? $k + 1 : '+' ?></button>
                <div class="pb-hs-pop" data-hs-pop="<?= $k ?>" role="tooltip" hidden style="--x:<?= (int) $s['x'] ?>;--y:<?= (int) $s['y'] ?>"><b><?= e($s['title']) ?></b><?php if (trim($s['text']) !== ''): ?><div class="prose"><?= pb_md($s['text']) ?></div><?php endif; ?></div>
            <?php endforeach; ?>
        </div>
        <?php if ($num): ?>
        <ol class="pb-hs-list"><?php foreach ($spots as $k => $s): ?><li data-hs-li="<?= $k ?>" tabindex="0"><b><?= e($s['title']) ?></b><?php if (trim($s['text']) !== ''): ?><div class="prose muted"><?= pb_md($s['text']) ?></div><?php endif; ?></li><?php endforeach; ?></ol>
        <?php endif; ?>
    </div>
</section>
<?php       break;

        case 'team':
            $style = in_array($d['style'], ['grid', 'list', 'endfield'], true) ? $d['style'] : 'grid'; ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-team is-<?= $style ?>" style="--n:<?= (int) $d['columns'] ?>">
        <?php foreach ($d['items'] as $p): ?>
            <article class="pb-person">
                <div class="pb-person-img"><?php if ($p['image'] !== ''): ?><?= pb_img($p['image'], 640, '(max-width: 760px) 50vw, 300px', $p['name'], 'loading="lazy"') ?><?php else: ?><svg viewBox="0 0 100 110" aria-hidden="true"><circle cx="50" cy="34" r="22"/><path d="M8 110c4-30 22-46 42-46s38 16 42 46z"/></svg><?php endif; ?></div>
                <div class="pb-person-tx">
                    <b class="pb-person-name"><?= e($p['name']) ?></b>
                    <?php if ($p['role'] !== ''): ?><span class="pb-person-role"><?= e($p['role']) ?></span><?php endif; ?>
                    <?php if (trim($p['text']) !== ''): ?><div class="prose muted"><?= pb_md($p['text']) ?></div><?php endif; ?>
                    <?php if ($p['insta'] !== '' || $p['mail'] !== ''): ?><div class="pb-person-links">
                        <?php if ($p['insta'] !== ''): ?><a href="<?= e(pb_href($p['insta'])) ?>" target="_blank" rel="noopener" aria-label="Instagram von <?= e($p['name']) ?>"><?= icon_instagram() ?></a><?php endif; ?>
                        <?php if (filter_var(trim($p['mail']), FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?= e(trim($p['mail'])) ?>" aria-label="E-Mail an <?= e($p['name']) ?>"><?= icon('mail') ?></a><?php endif; ?>
                    </div><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'table':
            $cell = function (string $c): string {
                $t = trim($c); $l = mb_strtolower($t);
                if (in_array($l, ['✓', 'ja', 'yes', 'x', '✔'], true)) return '<span class="pb-tbl-y" aria-label="ja">' . icon('check') . '</span>';
                if (in_array($l, ['–', '-', 'nein', 'no', '—'], true)) return '<span class="pb-tbl-n" aria-label="nein">–</span>';
                return e($t);
            };
            $head = array_map('trim', explode('|', $d['head']));
            $rows = array_values(array_filter(array_map(fn($r) => array_map('trim', explode('|', $r)), explode("\n", str_replace("\r", '', $d['rows']))), fn($r) => implode('', $r) !== ''));
            $hl = (int) $d['hl']; ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-tbl-scroll">
        <table class="pb-tbl is-<?= $d['style'] === 'zebra' ? 'zebra' : 'compare' ?>">
            <?php if (implode('', $head) !== ''): ?><thead><tr><?php foreach ($head as $ci => $hc): [$h1, $h2] = array_pad(explode(';', $hc, 2), 2, ''); ?><th<?= $ci + 1 === $hl ? ' class="is-hl"' : '' ?>><?= e(trim($h1)) ?><?php if (trim($h2) !== ''): ?><small><?= e(trim($h2)) ?></small><?php endif; ?></th><?php endforeach; ?></tr></thead><?php endif; ?>
            <tbody><?php foreach ($rows as $r): ?><tr><?php foreach ($r as $ci => $c): ?><td<?= $ci + 1 === $hl ? ' class="is-hl"' : '' ?>><?= $cell($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-caption"><?= pb_md($d['text']) ?></div><?php endif; ?>
</section>
<?php       break;

        case 'tabs':
            $tabs = array_values(array_filter($d['items'], fn($t) => trim($t['label']) !== ''));
            if (!$tabs) break;
            $tid = 'tab' . preg_replace('/[^a-z0-9]/i', '', $b['id']); ?>
<section class="panel pb-tabs is-<?= in_array($d['style'], ['line', 'pill', 'side'], true) ? $d['style'] : 'line' ?>" data-spb="tabs" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-tabs-in">
        <div class="pb-tabs-h" role="tablist">
            <?php foreach ($tabs as $k => $t): ?><button type="button" role="tab" id="<?= $tid . '-t' . $k ?>" aria-controls="<?= $tid . '-p' . $k ?>" aria-selected="<?= $k ? 'false' : 'true' ?>"<?= $k ? ' tabindex="-1"' : '' ?>><?= e($t['label']) ?></button><?php endforeach; ?>
        </div>
        <div class="pb-tabs-b">
            <?php foreach ($tabs as $k => $t): ?>
            <div class="pb-tab-p<?= $t['image'] !== '' ? ' has-img' : '' ?>" role="tabpanel" id="<?= $tid . '-p' . $k ?>" aria-labelledby="<?= $tid . '-t' . $k ?>"<?= $k ? ' hidden' : '' ?>>
                <div><?php if ($t['title'] !== ''): ?><h3 class="h3"><?= e($t['title']) ?></h3><?php endif; ?><div class="prose muted"><?= pb_md($t['text']) ?></div></div>
                <?php if ($t['image'] !== ''): ?><?= pb_img($t['image'], 640, '(max-width: 760px) 92vw, 420px', trim($t['alt']) !== '' ? $t['alt'] : ($t['title'] ?: $t['label']), 'class="pb-tab-img" loading="lazy"') ?><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php       break;

        case 'notice':
            if ($d['until'] !== '' && $d['until'] < date('Y-m-d') && empty($GLOBALS['PB_PREVIEW'])) break;   // abgelaufen
            $kind = in_array($d['kind'], ['info', 'warn', 'alert', 'ok', 'accent', 'license', 'custom'], true) ? $d['kind'] : 'info';
            $sym = ($d['icon'] ?? 'auto') !== 'auto' ? $d['icon'] : ['info' => 'info', 'warn' => 'warn', 'alert' => 'alert', 'ok' => 'check', 'accent' => 'bolt', 'license' => 'shield', 'custom' => 'alert'][$kind];
            // eigene Kreis-/Dreieck-Symbole; die übrigen kommen aus ICONS
            $own = ['info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.01"/>', 'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6.5M12 16.5v.01"/>',
                    'warn' => '<path d="M12 3l9 16H3z"/><path d="M12 10v4M12 17v.01"/>', 'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>', 'bolt' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>'];
            $nc = $kind === 'custom' && preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $d['color'] ?? '', $m) ? ' style="--nc:' . hexdec($m[1]) . ' ' . hexdec($m[2]) . ' ' . hexdec($m[3]) . '"' : ''; ?>
<aside class="pb-note is-<?= $kind ?> st-<?= in_array($d['style'], ['box', 'glow', 'bar', 'hud'], true) ? $d['style'] : 'box' ?> bf-<?= in_array($d['bgFill'] ?? '', ['clear', 'glass', 'half', 'solid'], true) ? $d['bgFill'] : 'clear' ?>" role="<?= $kind === 'alert' ? 'alert' : 'note' ?>"<?= $nc ?><?= $d['close'] ? ' data-spb="notice" data-note-id="' . e($b['id'] . '-' . substr(md5($d['title'] . '|' . $d['text']), 0, 8)) . '"' /* geänderter Hinweis erscheint wieder, auch wenn der alte geschlossen wurde */ . ' data-js="' . e(asset('assets/js/blocks.js')) . '"' : '' ?><?= $attr ?>>
    <?php $svg = isset($own[$sym]) ? '<svg class="ico pb-note-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $own[$sym] . '</svg>'
        : ($sym !== 'none' && isset(ICONS[$sym]) ? icon($sym, 'ico pb-note-ico') : '');
    $popTo = pb_anchor((string) ($d['popup'] ?? ''));
    if ($svg !== '' && $popTo !== ''): /* Symbol als Knopf → öffnet das Pop-up mit diesem Namen */ ?><a class="pb-note-ibtn" href="#<?= e($popTo) ?>" aria-label="Mehr Informationen" title="Mehr Informationen"><?= $svg ?></a>
    <?php else: ?><?= $svg ?><?php endif; ?>
    <div class="pb-note-tx">
        <?php if ($d['title'] !== ''): ?><b><?= e($d['title']) ?></b><?php endif; ?>
        <?php if (trim($d['text']) !== ''): ?><div class="prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
        <?php if ($d['url'] !== '' && $d['urlLabel'] !== ''): ?><a class="pb-note-link" href="<?= e(pb_href($d['url'])) ?>"<?= pb_is_external($d['url']) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($d['urlLabel']) ?> →</a><?php endif; ?>
    </div>
    <?php if ($d['close']): ?><button type="button" class="pb-note-x" data-note-close aria-label="Hinweis schließen">×</button><?php endif; ?>
</aside>
<?php       break;

        case 'popup':
            $pv = !empty($GLOBALS['PB_PREVIEW']);
            if (!empty($GLOBALS['PB_POP_BARE'])) $attr = $pv ? ' data-pop-preview' : '';   // ausgeblendet: nicht anwählbar, kein Platzhalter
            $trig = in_array($d['trigger'], ['button', 'enter', 'link'], true) ? $d['trigger'] : 'button';
            $kind = in_array($d['kind'], ['info', 'warn', 'alert', 'ok', 'accent', 'plain'], true) ? $d['kind'] : 'info';
            $pid = pb_anchor((string) $d['name']); if ($pid === '') $pid = 'popup-' . pb_anchor((string) $b['id']);
            $tid = 'pt-' . pb_anchor((string) $b['id']);
            // geänderter Inhalt → „Nur einmal“ zeigt das Pop-up wieder
            $ver = substr(md5($d['title'] . '|' . $d['text'] . '|' . $d['image']), 0, 8);
            $sym = ['info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.01"/>', 'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6.5M12 16.5v.01"/>',
                    'warn' => '<path d="M12 3l9 16H3z"/><path d="M12 10v4M12 17v.01"/>', 'ok' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>', 'accent' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>'][$kind] ?? '';
            $iSvg = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.01"/></svg>';
            $bst = in_array($d['btnStyle'], ['info', 'chip', 'btn'], true) ? $d['btnStyle'] : 'info';
            $lbl = trim($d['btnLabel']) !== '' ? $d['btnLabel'] : 'Mehr Infos'; ?>
<div class="pb-popup is-<?= $trig ?><?= $trig === 'button' ? ' al-' . (in_array($d['btnAlign'], ['left', 'center', 'right'], true) ? $d['btnAlign'] : 'left') : '' ?>" data-spb="popup" data-js="<?= e(asset('assets/js/blocks.js')) ?>" data-pop="<?= e($pid) ?>" data-pop-trigger="<?= $trig ?>" data-pop-delay="<?= (int) $d['delay'] ?>" data-pop-freq="<?= e(in_array($d['freq'], ['always', 'session', 'once'], true) ? $d['freq'] : 'session') ?>" data-pop-ver="<?= $ver ?>"<?= $attr ?>>
    <?php if ($trig === 'button'): ?>
        <a class="pb-pop-open st-<?= $bst ?><?= $bst === 'btn' ? ' btn btn-silver' : '' ?>" href="#<?= e($pid) ?>" aria-haspopup="dialog"<?= $bst === 'info' ? ' aria-label="' . e($lbl) . '" title="' . e($lbl) . '"' : '' ?>><?= $bst !== 'btn' ? $iSvg : '' ?><?= $bst !== 'info' ? '<span>' . e($lbl) . '</span>' : '' ?></a>
    <?php elseif ($pv && empty($GLOBALS['PB_POP_BARE'])): /* nur in der Vorschau sichtbar, damit man das Pop-up anklicken und bearbeiten kann */ ?>
        <div class="pb-pop-ph"><?= icon('layers') ?><span><b>Pop-up „<?= e($d['title'] !== '' ? $d['title'] : $pid) ?>“</b> – <?= $trig === 'enter' ? 'öffnet sich beim Betreten der Seite' . ((int) $d['delay'] ? ' nach ' . (int) $d['delay'] . ' s' : '') : 'öffnet sich über Links auf #' . e($pid) ?> (nur in der Vorschau sichtbar)</span>
            <a class="pb-pop-open st-chip" href="#<?= e($pid) ?>"><?= $iSvg ?><span>Ansehen</span></a></div>
    <?php endif; ?>
    <dialog class="pb-pop-dlg is-<?= $kind ?> sz-<?= in_array($d['size'], ['s', 'm', 'l'], true) ? $d['size'] : 'm' ?>" id="<?= e($pid) ?>" aria-labelledby="<?= e($tid) ?>">
        <button type="button" class="pb-pop-x" data-pop-close aria-label="Schließen"><?= icon('close') ?></button>
        <?php if ($d['image'] !== ''): ?><div class="pb-pop-img"><?= pb_img($d['image'], 1280, '(max-width: 760px) 100vw, 720px', '') ?></div><?php endif; ?>
        <div class="pb-pop-body">
            <?php if ($d['title'] !== '' || $sym !== ''): ?><div class="pb-pop-head"><?php if ($sym !== ''): ?><svg class="ico pb-pop-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $sym ?></svg><?php endif; ?>
                <h2 class="h3" id="<?= e($tid) ?>"><?= e($d['title']) ?></h2></div><?php endif; ?>
            <?php if (trim($d['text']) !== ''): ?><div class="prose pb-prose"><?= pb_md($d['text']) ?></div><?php endif; ?>
            <?php $btn = pb_button($d['btn_label'], $d['btn_url'], 'btn-primary');
            if ($btn !== '' || $d['closeLabel'] !== ''): ?><div class="btn-row pb-pop-btns"><?= $btn ?><?php if ($d['closeLabel'] !== ''): ?><button type="button" class="btn btn-silver" data-pop-close><span><?= e($d['closeLabel']) ?></span></button><?php endif; ?></div><?php endif; ?>
        </div>
    </dialog>
</div>
<?php       break;

        case 'map':
            $addr = trim(str_replace("\r", '', $d['address']));
            $q = trim($d['query']) !== '' ? trim($d['query']) : trim(preg_replace('/\s+/', ' ', $d['name'] . ' ' . $addr));
            $lat = is_numeric(str_replace(',', '.', $d['lat'])) ? (float) str_replace(',', '.', $d['lat']) : null;
            $lon = is_numeric(str_replace(',', '.', $d['lon'])) ? (float) str_replace(',', '.', $d['lon']) : null;
            $osm = $lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180;
            $embed = $osm
                ? 'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode(sprintf('%.5f,%.5f,%.5f,%.5f', $lon - .012, $lat - .007, $lon + .012, $lat + .007)) . '&layer=mapnik&marker=' . rawurlencode(sprintf('%.5f,%.5f', $lat, $lon))
                : 'https://maps.google.com/maps?q=' . rawurlencode($q) . '&z=14&output=embed';
            $route = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($osm ? sprintf('%.5f,%.5f', $lat, $lon) : $q);
            $side = $d['style'] === 'side'; ?>
<section class="panel pb-map-wrap<?= $side ? ' is-side' : '' ?>" data-spb="map" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== '' && !$side): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-map-grid">
        <div class="pb-map is-<?= in_array($d['height'], ['s', 'm', 'l'], true) ? $d['height'] : 'm' ?>">
            <svg class="pb-map-art" viewBox="0 0 800 350" preserveAspectRatio="none" aria-hidden="true"><path d="M0 230 C 200 210, 300 120, 800 140"/><path d="M420 0 L 470 350"/><path d="M0 60 C 160 90, 260 40, 380 80" class="is-thin"/><path d="M560 350 C 600 260, 700 230, 800 240" class="is-thin"/></svg>
            <span class="pb-map-pin" aria-hidden="true"><?= icon('pin') ?></span>
            <button type="button" class="pb-map-load" data-map-embed="<?= e($embed) ?>" data-map-title="Karte: <?= e($d['name'] !== '' ? $d['name'] : $q) ?>">
                <b>Karte laden</b>
                <small>Beim Laden werden Daten an <?= $osm ? 'OpenStreetMap' : 'Google' ?> übertragen. Ohne Klick wird nichts geladen.</small>
            </button>
        </div>
        <?php if ($side): ?>
        <div class="pb-map-addr">
            <?= pb_head($d) ?>
            <?php if ($d['name'] !== ''): ?><b class="pb-map-name"><?= e($d['name']) ?></b><?php endif; ?>
            <?php if ($addr !== ''): ?><p class="muted"><?= nl2br(e($addr)) ?></p><?php endif; ?>
            <?php if ($d['route']): ?><a class="btn btn-silver" href="<?= e($route) ?>" target="_blank" rel="noopener"><span>Route planen</span><?= icon('arrow') ?></a><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php $mapLine = trim($d['name'] . ($addr !== '' ? ' · ' . preg_replace('/\s*\n\s*/', ', ', $addr) : ''), ' ·');   // Name/Adresse auch ohne Routen-Knopf ?>
    <?php if (!$side && ($d['route'] || $mapLine !== '')): ?><div class="pb-map-foot"><span class="muted"><?= e($mapLine) ?></span><?php if ($d['route']): ?><a class="btn btn-silver" href="<?= e($route) ?>" target="_blank" rel="noopener"><span>Route planen</span><?= icon('arrow') ?></a><?php endif; ?></div><?php endif; ?>
</section>
<?php       break;

        case 'marquee':
            $words = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $d['text']))), fn($w) => $w !== ''));
            if (!$words) break;
            while (count($words) < 6) $words = array_merge($words, $words);   // genug Text für ein lückenloses Band
            $run = implode('', array_map(fn($w) => '<span>' . e($w) . '</span>', $words));
            $cls = 'pb-mq st-' . (in_array($d['style'], ['full', 'outline', 'band'], true) ? $d['style'] : 'full') . ' sz-' . (in_array($d['size'], ['m', 'l', 'xl'], true) ? $d['size'] : 'l')
                . ' sp-' . (in_array($d['speed'], ['slow', 'normal', 'fast'], true) ? $d['speed'] : 'normal') . ($d['dir'] === 'right' ? ' is-rev' : '') . ($d['frame'] ? ' panel' : ''); ?>
<div class="<?= $cls ?>" role="marquee" aria-label="<?= e(implode(' · ', array_unique($words))) ?>"<?= $attr ?>>
    <div class="pb-mq-in" aria-hidden="true"><div class="pb-mq-t"><?= $run ?><?= $run ?></div></div>
</div>
<?php       break;

        case 'social':
            $nets = array_values(array_filter($d['items'], fn($s) => isset(PB_SOCIAL[$s['net']])));
            if (!$nets) break;
            // Anzahl sichtbarer Kanäle (live ohne Link ausgeblendet) – für „ganze Breite“ bei Kacheln
            $nVis = count(array_filter($nets, fn($s) => !empty($GLOBALS['PB_PREVIEW']) || $s['url'] !== '' || $s['net'] === 'instagram' && (string) cfg('instagram') !== '')); ?>
<section class="panel pb-soc-wrap al-<?= $d['align'] === 'left' ? 'left' : 'center' ?> sz-<?= in_array($d['size'], ['xs', 's', 'm', 'l', 'xl'], true) ? $d['size'] : 'm' ?><?= ($d['layout'] ?? '') === 'inline' ? ' is-inline' : '' ?>"<?= $attr ?>>
    <?php if (!empty($d['showHead']) && $d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-soc is-<?= in_array($d['style'], ['buttons', 'icons', 'tiles'], true) ? $d['style'] : 'buttons' ?><?= !empty($d['fill']) ? ' is-fill' : '' ?>" style="--n:<?= max(1, $nVis) ?>">
        <?php foreach ($nets as $s):
            $u = $s['url'] !== '' ? $s['url'] : ($s['net'] === 'instagram' ? (string) cfg('instagram') : '');
            // E-Mail-Adresse ohne „mailto:“, Telefonnummer ohne „tel:“ und Instagram-Name „@name“ wären sonst relative (kaputte) Links
            if ($u !== '' && filter_var($u, FILTER_VALIDATE_EMAIL)) $u = 'mailto:' . $u;
            elseif ($u !== '' && preg_match('/^\+?[\d\s\/()-]{6,}$/', $u)) $u = 'tel:' . preg_replace('/[^\d+]/', '', $u);
            elseif ($s['net'] === 'instagram' && preg_match('/^@?([A-Za-z0-9._]{1,30})$/', $u, $ig)) $u = 'https://www.instagram.com/' . $ig[1] . '/';
            // „Website“ und „Eigener Kanal“: bekanntes Netzwerk am Link erkennen (z. B. discord.gg → Discord-Symbol und -Name)
            $net = $s['net'];
            $own = $net === 'custom' ? ($s['icon'] ?? 'link') : 'link';
            if (($net === 'web' || ($net === 'custom' && $own === 'link')) && $u !== '' && ($det = pb_social_detect($u)) !== '') $net = $det;
            [$nm, $svg] = PB_SOCIAL[$net];
            if ($s['net'] === 'custom' && $net === 'custom') $nm = (string) (parse_url($u, PHP_URL_HOST) ?: 'Link');
            $label = $s['label'] !== '' ? $s['label'] : $nm;
            $iconImg = $s['net'] === 'custom' ? (string) ($s['iconImg'] ?? '') : '';
            $siteIcon = $s['net'] === 'custom' && $own !== 'link' && $iconImg === '' ? $own : '';
            if ($u === '' && empty($GLOBALS['PB_PREVIEW'])) continue;   // live: Kanal ohne Link nicht als toten Knopf zeigen
            $tag = $u !== '' ? 'a' : 'span'; ?>
            <<?= $tag ?> class="pb-soc-btn"<?= $u !== '' ? ' href="' . e(pb_href($u)) . '"' . (preg_match('~^https?://~', $u) ? ' target="_blank" rel="noopener"' : '') : '' ?> aria-label="<?= e($label . ($s['note'] !== '' ? ' – ' . $s['note'] : '')) ?>" title="<?= e($label) ?>">
                <?php if ($iconImg !== ''): ?><img class="ico pb-soc-img" src="<?= e(pb_src($iconImg)) ?>" alt="" loading="lazy">
                <?php elseif ($siteIcon !== ''): ?><?= icon($siteIcon) ?>
                <?php else: ?><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $svg ?></svg><?php endif; ?>
                <span class="pb-soc-tx"><b><?= e($label) ?></b><?php if ($s['note'] !== ''): ?><small><?= e($s['note']) ?></small><?php endif; ?></span>
            </<?= $tag ?>>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'pano':
            if ($d['image'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('globe') ?><span>360°-Panorama: bitte ein Panorama-Bild wählen</span></div></section>
<?php           }
                break;
            } ?>
<section class="panel pb-pano-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-pano is-<?= in_array($d['height'], ['s', 'm', 'l'], true) ? $d['height'] : 'm' ?>" data-spb="pano" data-js="<?= e(asset('assets/js/blocks.js')) ?>" data-src="<?= e(pb_img_full($d['image'])) ?>"
        data-auto="<?= $d['auto'] ? '1' : '0' ?>" data-loop="<?= $d['loop'] ? '1' : '0' ?>" tabindex="0" role="img" aria-label="360°-Panorama<?= $d['caption'] !== '' ? ': ' . e($d['caption']) : '' ?> – ziehen oder Pfeiltasten zum Drehen">
        <div class="pb-pano-img"></div>
        <span class="pb-pano-hud" aria-hidden="true"><?= icon('split') ?> Ziehen zum Drehen · <b data-pano-deg>0°</b></span>
        <span class="pb-pano-cmp" aria-hidden="true"><i></i></span>
    </div>
    <?php if ($d['caption'] !== ''): ?><p class="muted pb-caption"><?= e($d['caption']) ?></p><?php endif; ?>
</section>
<?php       break;

        case 'xpano':   // Erweitertes Bild (assets/js/xpano.js)
            if ($d['image'] === '') {
                if (!empty($GLOBALS['PB_PREVIEW'])) { ?>
<section class="panel"<?= $attr ?>><div class="pb-empty"><?= icon('camera') ?><span>Erweitertes Bild: bitte ein Panorama- oder Kugel-Bild wählen</span></div></section>
<?php           }
                break;
            }
            $xMode = in_array($d['mode'], ['auto', 'sphere', 'planet', 'p180', 'wide', 'vertical'], true) ? $d['mode'] : 'auto';
            $xH = in_array($d['height'], ['s', 'm', 'l', 'xl'], true) ? $d['height'] : 'm';
            $xAlt = trim($d['alt']) !== '' ? $d['alt'] : ($d['caption'] !== '' ? $d['caption'] : 'Panorama'); ?>
<section class="panel pb-xp-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <?php /* data-lo: größte verkleinerte Fassung (schneller Start), data-src: Original (volle Schärfe beim Umsehen/Zoomen) */ ?>
    <div class="pb-xp is-h-<?= $xH ?>" data-xpano data-js="<?= e(asset('assets/js/xpano.js')) ?>" data-lo="<?= e(pb_img_full($d['image'])) ?>" data-src="<?= e(pb_src($d['image'])) ?>"
        data-mode="<?= $xMode ?>" data-auto="<?= $d['auto'] ? '1' : '0' ?>" data-intro="<?= $d['intro'] ? '1' : '0' ?>" data-yaw="<?= e((string) ($d['yaw'] === '' ? 0 : (int) $d['yaw'])) ?>"
        tabindex="0" role="img" aria-label="<?= e($xAlt) ?> – ziehen oder Pfeiltasten zum Umsehen">
        <?= pb_img($d['image'], 1280, '(max-width: 1100px) 100vw, 1100px', '', 'class="pb-xp-prev" aria-hidden="true" loading="lazy" draggable="false"') ?>
        <div class="pb-xp-stage" aria-hidden="true"></div>
        <span class="pb-xp-load" aria-hidden="true"><i></i></span>
        <span class="pb-xp-hud" aria-hidden="true"><span class="pb-xp-hint"><?= icon('split') ?> <span data-xp-hint>Ziehen zum Umsehen</span></span></span>
        <span class="pb-xp-tools">
            <button type="button" class="pb-xp-btn" data-xp-planet hidden title="Little Planet ⇄ Umsehen" aria-label="Zwischen Little Planet und Umsehen wechseln"><?= icon('globe') ?></button>
            <button type="button" class="pb-xp-btn" data-xp-full title="Vollbild" aria-label="Vollbild"><?= icon('desktop') ?></button>
        </span>
        <button type="button" class="pb-xp-close" data-xp-close hidden aria-label="Vollbild schließen"><?= icon('close') ?></button>
    </div>
    <?php if ($d['caption'] !== '' || $d['credit'] !== ''): ?><p class="meta pb-xp-cap"><span><?= e($d['caption']) ?></span><?php if ($d['credit'] !== ''): ?><span class="mono"><?= e($d['credit']) ?></span><?php endif; ?></p><?php endif; ?>
</section>
<?php       break;

        case 'bento':
            // ohne Bild: auf der Website weglassen, in der Vorschau als Platzhalter (damit man die Anordnung sieht)
            $pv = !empty($GLOBALS['PB_PREVIEW']);
            $tiles = array_values(array_filter($d['items'], fn($t) => $t['image'] !== '' || $pv));
            if (!$tiles) break;
            $gid = 'bento-' . preg_replace('/[^a-z0-9]/i', '', $b['id']); ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-bento is-<?= $d['style'] === 'mosaic' ? 'mosaic' : 'bento' ?> h-<?= in_array($d['height'], ['s', 'm', 'l'], true) ? $d['height'] : 'm' ?>">
        <?php foreach ($tiles as $k => $t):
            // Titel steht schon als Text auf der Kachel → als Alt-Text nur eine eigene Beschreibung (sonst leer, nicht doppelt vorlesen)
            $inner = ($t['image'] !== '' ? pb_img($t['image'], 1280, '(max-width: 760px) 92vw, 50vw', trim($t['alt']) !== '' ? $t['alt'] : ($t['title'] !== '' ? '' : 'Bild'), 'loading="lazy"') : '<span class="pb-bento-ph" aria-hidden="true"></span>')
                . ($t['title'] !== '' ? '<span class="pb-bento-t">' . e($t['title']) . '</span>' : '');
            $cls = 'pb-bento-it t' . ($k % 6 + 1); ?>
            <?php if ($t['url'] !== ''): ?><a class="<?= $cls ?>" href="<?= e(pb_href($t['url'])) ?>"<?= pb_is_external($t['url']) ? ' target="_blank" rel="noopener"' : '' ?>><?= $inner ?></a>
            <?php elseif ($t['image'] !== ''): ?><button type="button" class="<?= $cls ?>" data-gallery="<?= $gid ?>" data-full="<?= e(pb_img_full($t['image'])) ?>" aria-label="<?= e($t['title'] !== '' ? $t['title'] : 'Bild') ?> – Großansicht"><?= $inner ?></button>
            <?php else: ?><div class="<?= $cls ?>"><?= $inner ?></div><?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'polaroid':
            $pv = !empty($GLOBALS['PB_PREVIEW']);
            $pics = array_values(array_filter($d['items'], fn($p) => $p['image'] !== '' || $pv));
            if (!$pics) break;
            $stack = $d['style'] !== 'scatter';
            $hasText = trim($d['text']) !== '';
            $gid = 'pol-' . preg_replace('/[^a-z0-9]/i', '', $b['id']); ?>
<section class="panel pb-pol-wrap<?= $hasText ? ' has-text' : '' ?>"<?= $attr ?>>
    <?php if (!$hasText && $d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-pol is-<?= $stack ? 'stack' : 'scatter' ?>" style="--n:<?= count($pics) ?>"<?= $stack ? ' data-spb="polaroid" data-js="' . e(asset('assets/js/blocks.js')) . '"' : '' ?>>
        <?php foreach ($pics as $k => $p): $tilt = [-6, 4, -3, 7, -5, 3, -7, 5, -2, 6, -4, 2][$k % 12];
            $pAlt = trim($p['alt']) !== '' ? $p['alt'] : $p['caption']; ?>
            <figure class="pb-pol-card" style="--k:<?= $k ?>;--r:<?= $tilt ?>deg"<?= $stack ? ' tabindex="0" role="button" aria-label="' . e($p['caption'] !== '' ? $p['caption'] : 'Foto ' . ($k + 1)) . ' – nächstes Foto"' : '' ?>>
                <?php if ($p['image'] === ''): ?><span class="pb-pol-ph" aria-hidden="true"></span>
                <?php elseif ($stack): ?><?= pb_img($p['image'], 640, '280px', $pAlt, 'loading="lazy" draggable="false"') ?>
                <?php else: ?><button type="button" class="pb-pol-open" data-gallery="<?= $gid ?>" data-full="<?= e(pb_img_full($p['image'])) ?>" aria-label="<?= e($pAlt !== '' ? $pAlt : 'Foto') ?> – Großansicht"><?= pb_img($p['image'], 640, '280px', $pAlt, 'loading="lazy"') ?></button><?php endif; ?>
                <?php if ($p['caption'] !== ''): ?><figcaption><?= e($p['caption']) ?></figcaption><?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>
    <?php if ($hasText): ?><div class="pb-pol-text"><?= pb_head($d) ?><div class="prose muted"><?= pb_md($d['text']) ?></div></div><?php endif; ?>
    <?php if ($stack && count($pics) > 1): ?><p class="pb-pol-hint muted">Klick auf das oberste Foto zeigt das nächste</p><?php endif; ?>
</section>
<?php       break;

        case 'steps':
            $steps = array_values(array_filter($d['items'], fn($s) => trim($s['title'] . $s['text']) !== ''));
            if (!$steps) break; ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <ol class="pb-steps is-<?= $d['style'] === 'line' ? 'line' : 'cards' ?>" style="--n:<?= count($steps) ?>">
        <?php foreach ($steps as $k => $s): ?>
            <li class="pb-step">
                <span class="pb-step-no" aria-hidden="true"><?= $d['icons'] ? icon($s['icon']) : sprintf('%02d', $k + 1) ?></span>
                <h3 class="h3"><?= e($s['title']) ?></h3>
                <?php if (trim($s['text']) !== ''): ?><div class="prose muted"><?= pb_md($s['text']) ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if (($btn = pb_button($d['btn_label'], $d['btn_url'], 'btn-primary')) !== ''): ?><div class="btn-row pb-steps-btn"><?= $btn ?></div><?php endif; ?>
</section>
<?php       break;

        case 'faq':
            $faq = array_values(array_filter($d['items'], fn($q) => trim($q['q']) !== '')); ?>
<section class="panel pb-faq-wrap"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-faq">
        <?php foreach ($faq as $i => $q): ?>
            <details class="pb-faq-item"<?= $i === 0 && $d['first'] ? ' open' : '' ?>>
                <summary><span><?= e($q['q']) ?></span><?= icon('down', 'ico pb-faq-ico') ?></summary>
                <div class="prose muted"><?= pb_md($q['a']) ?></div>
            </details>
        <?php endforeach; ?>
    </div>
    <?php
    // Google-Markierung: nur Fragen mit Antwort, und nur einmal je Seite (Google erwartet eine FAQPage)
    $faqLd = array_values(array_filter($faq, fn($q) => trim((string) $q['a']) !== ''));
    if ($faqLd && empty($GLOBALS['PB_PREVIEW']) && empty($GLOBALS['PB_FAQ_LD'])): $GLOBALS['PB_FAQ_LD'] = true; ?>
    <script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => [
        '@type' => 'Question', 'name' => $q['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags(pb_md($q['a'])))]], $faqLd)],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <?php endif; ?>
</section>
<?php       break;

        case 'pricing':
            $prices = array_values(array_filter($d['items'], fn($p) => trim($p['name'] . $p['price']) !== ''));   // leere Pakete nicht als leere Karten ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-prices" style="--n:<?= count($prices) === 5 || count($prices) === 6 ? 3 : max(1, min(4, count($prices))) ?>">
        <?php foreach ($prices as $p): ?>
            <div class="pb-price<?= $p['highlight'] ? ' is-hl' : '' ?>">
                <?php if ($p['highlight'] && $p['badge'] !== ''): ?><span class="pb-price-badge"><?= e($p['badge']) ?></span><?php endif; ?>
                <span class="kicker"><?= e($p['name']) ?></span>
                <?php $pre = preg_match('/^(ab|from)\b/iu', trim($p['period'])) === 1;   // „ab“ vor dem Preis, alles andere („pro Event“) dahinter ?>
                <div class="pb-price-val"><?php if ($p['period'] !== '' && $pre): ?><small><?= e($p['period']) ?></small> <?php endif; ?><b><?= e($p['price']) ?></b><?php if ($p['period'] !== '' && !$pre): ?> <small><?= e($p['period']) ?></small><?php endif; ?></div>
                <?php $feat = array_values(array_filter(array_map('trim', explode("\n", $p['features'])), fn($l) => $l !== ''));
                if ($feat): ?>
                <ul class="pb-price-list"><?php foreach ($feat as $l): ?><li><?= icon('check') ?><span><?= e(ltrim($l, '-• ')) ?></span></li><?php endforeach; ?></ul>
                <?php endif; ?>
                <?php // Link aufs Kontaktformular mit Kategorie → Paketname automatisch mitgeben (Nachricht ist dann vorbelegt)
                $pUrl = $p['btn_url'];
                if (str_contains($pUrl, 'kategorie=') && !str_contains($pUrl, 'paket=') && trim($p['name']) !== '' && !preg_match('~^[a-z]+:~i', $pUrl)) $pUrl .= '&paket=' . rawurlencode(trim($p['name'])); ?>
                <?= pb_button($p['btn_label'], $pUrl, $p['highlight'] ? 'btn-primary' : 'btn-silver') ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (trim($d['text']) !== ''): ?><div class="prose muted pb-caption"><?= pb_md($d['text']) ?></div><?php endif; ?>
</section>
<?php       break;

        case 'timeline': ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <ol class="pb-timeline">
        <?php foreach ($d['items'] as $t): ?>
            <li class="pb-tl-item">
                <span class="pb-tl-dot" aria-hidden="true"></span>
                <?php if ($t['date'] !== ''): ?><span class="pb-tl-date"><?= e($t['date']) ?></span><?php endif; ?>
                <div class="pb-tl-body">
                    <h3 class="h3"><?= e($t['title']) ?></h3>
                    <?php if (trim($t['text']) !== ''): ?><div class="prose muted"><?= pb_md($t['text']) ?></div><?php endif; ?>
                    <?php if ($t['image'] !== ''): ?><?= pb_img($t['image'], 640, '420px', trim($t['alt']) !== '' ? $t['alt'] : $t['title'], 'class="pb-tl-img" loading="lazy"') ?><?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
<?php       break;

        case 'counter': ?>
<section class="panel"<?= $attr ?>>
    <?php if ($d['kicker'] . $d['title'] !== ''): ?><div class="panel-head"><div><?= pb_head($d) ?></div></div><?php endif; ?>
    <div class="pb-counters" style="--n:<?= max(1, min(4, count($d['items']))) ?>">
        <?php foreach ($d['items'] as $c):
            $num = (float) str_replace(['.', ','], ['', '.'], preg_replace('/[^\d.,]/', '', $c['value'])); ?>
            <div class="pb-counter">
                <b><span class="pb-count" data-to="<?= e((string) $num) ?>" data-fmt="<?= str_contains($c['value'], '.') ? 'de' : '' ?>"><?= e($c['value']) ?></span><?= e($c['suffix']) ?></b>
                <span class="kicker"><?= e($c['label']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php       break;

        case 'empty':   // live: nichts (in einer Gruppe entscheidet pb_group_html) · Vorschau: gestrichelter Platzhalter
            if (!empty($GLOBALS['PB_PREVIEW'])) {
                echo '<div class="pb-empty-slot' . ($d['mode'] === 'hide' ? ' is-hide' : '') . '"' . $attr . '>' . icon($d['mode'] === 'hide' ? 'eye' : 'layers')
                    . '<span><b>Leerer Platz</b><small>' . ($d['mode'] === 'hide' ? 'Auf der Website ausgeblendet – die anderen Bausteine werden breiter'
                        : (!empty($d['clear']) ? 'Bleibt auf der Website leer – durchsichtig, der Seitenhintergrund ist zu sehen' : 'Bleibt auf der Website leer – mit der Fläche der Gruppe')) . '</small></span></div>';
            }
            break;

        case 'apifeed':   // API-Daten: fremdes JSON (Abruf auf dem Server, inc/extapi.php)
            require_once __DIR__ . '/extapi.php';
            $axPrev = !empty($GLOBALS['PB_PREVIEW']);
            $axHint = function (string $msg) use ($axPrev, $attr, $d) {   // Vorschau: Hinweis · live: Ersatztext oder nichts
                if ($axPrev) echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('link') . '<span>API-Daten: ' . e($msg) . '</span></div></section>';
                elseif (trim((string) $d['empty']) !== '') echo '<section class="panel pb-ax"' . $attr . '>' . pb_head($d) . '<p class="pb-ax-empty">' . e($d['empty']) . '</p></section>';
            };
            if (trim((string) $d['url']) === '') { $axHint('Bitte die Adresse der API eintragen.'); break; }
            [$axData, $axErr, $axAt] = ext_get((string) $d['url'], (string) $d['auth'], max(5, (int) $d['cache']));
            if ($axData === null) { $axHint($axErr ?: 'Keine Daten.'); break; }
            $axRoot = ext_path($axData, (string) $d['path']);
            $axLayout = in_array($d['layout'], ['cards', 'list', 'table', 'stats'], true) ? $d['layout'] : 'cards';
            // Liste der Einträge: eine JSON-Liste – oder ein einzelnes Objekt (dann ein Eintrag)
            $axRows = is_array($axRoot) ? (array_keys($axRoot) === range(0, count($axRoot) - 1) ? $axRoot : [$axRoot]) : [];
            $axRows = array_values(array_filter($axRows, 'is_array'));
            if (!$axRows) { $axHint($d['path'] !== '' ? 'Unter „' . $d['path'] . '“ steht keine Liste und kein Eintrag.' : 'Die Antwort enthält keine Einträge.'); break; }
            $axRows = array_slice($axRows, 0, max(1, (int) $d['limit']));
            $axV = fn(array $r, string $k) => $k === '' ? '' : ext_text(ext_path($r, $k));
            $axLink = fn(string $u) => preg_match('~^https?://~i', $u) ? $u : '';
            $axCols = array_values(array_filter((array) $d['cols'], fn($c) => trim((string) ($c['key'] ?? '')) !== '')); ?>
<section class="panel pb-ax is-<?= $axLayout ?>"<?= $attr ?>>
    <?= pb_head($d) ?>
    <?php if ($axPrev && $axErr !== ''): ?><p class="pb-ax-warn"><?= icon('link') ?> Letzter Abruf fehlgeschlagen (<?= e($axErr) ?>) – gezeigt wird der Stand vom <?= date('d.m.Y H:i', $axAt) ?>.</p><?php endif; ?>
    <?php if ($axLayout === 'cards'): ?>
    <div class="pb-ax-cards">
        <?php foreach ($axRows as $r): $t = $axV($r, $d['fTitle']); $u = $axLink($axV($r, $d['fLink'])); $im = !empty($d['images']) ? $axLink($axV($r, $d['fImage'])) : ''; ?>
        <article class="pb-ax-card">
            <?php if ($im !== ''): ?><img src="<?= e($im) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
            <div class="pb-ax-body">
                <?php if (($m = $axV($r, $d['fMeta'])) !== ''): ?><small class="pb-ax-meta"><?= e($m) ?></small><?php endif; ?>
                <?php if ($t !== ''): ?><b class="pb-ax-t"><?= $u !== '' ? '<a href="' . e($u) . '" target="_blank" rel="noopener nofollow">' . e($t) . '</a>' : e($t) ?></b><?php endif; ?>
                <?php if (($x = $axV($r, $d['fText'])) !== ''): ?><p><?= e(mb_strimwidth($x, 0, 280, '…')) ?></p><?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php elseif ($axLayout === 'list'): ?>
    <ul class="pb-ax-list">
        <?php foreach ($axRows as $r): $t = $axV($r, $d['fTitle']); $u = $axLink($axV($r, $d['fLink'])); ?>
        <li><span class="pb-ax-t"><?= $u !== '' ? '<a href="' . e($u) . '" target="_blank" rel="noopener nofollow">' . e($t) . '</a>' : e($t) ?><?php if (($x = $axV($r, $d['fText'])) !== ''): ?><small><?= e(mb_strimwidth($x, 0, 160, '…')) ?></small><?php endif; ?></span>
            <?php if (($m = $axV($r, $d['fMeta'])) !== ''): ?><span class="pb-ax-meta mono"><?= e($m) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
    </ul>
    <?php elseif ($axLayout === 'table'): ?>
    <div class="pb-ax-scroll"><table class="pb-ax-table">
        <thead><tr><?php foreach ($axCols as $c): ?><th><?= e($c['label']) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($axRows as $r): ?><tr><?php foreach ($axCols as $c): ?><td><?= e($axV($r, (string) $c['key'])) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (!$axCols && $axPrev): ?><p class="pb-ax-warn">Bitte unter „Spalten“ mindestens eine Spalte mit Feldnamen anlegen.</p><?php endif; ?>
    <?php else: $r = $axRows[0]; ?>
    <div class="pb-ax-stats">
        <?php foreach ($axCols as $c): ?><div class="pb-ax-stat"><b><?= e($axV($r, (string) $c['key']) ?: '–') ?></b><span><?= e($c['label']) ?></span></div><?php endforeach; ?>
    </div>
    <?php if (!$axCols && $axPrev): ?><p class="pb-ax-warn">Bitte unter „Spalten bzw. Kennzahlen“ mindestens einen Wert mit Feldnamen anlegen.</p><?php endif; ?>
    <?php endif; ?>
    <?php if (trim((string) $d['source']) !== ''): ?><p class="pb-ax-src mono"><?= e($d['source']) ?></p><?php endif; ?>
    <?php if ($axPrev): /* Vorschau: Felder des ersten Eintrags zeigen – hilft beim Eintragen der Feldnamen */ ?>
    <details class="pb-ax-help"><summary>Felder im ersten Eintrag (nur in der Vorschau)</summary><code><?= e(implode(' · ', array_slice(ext_keys($axRows[0]), 0, 60))) ?></code></details>
    <?php endif; ?>
</section>
<?php       break;

        case 'cover':   // Cover-Regal: Raster aus 2:3-Covern im Ticket-Rahmen (Verhalten: INIT.cover)
            $cvItems = [];
            foreach ($d['items'] as $n => $it) {
                if (($it['image'] ?? '') === '' && empty($GLOBALS['PB_PREVIEW'])) continue;   // live ohne Bild: weglassen
                $cvItems[] = $it + ['_i' => $n];
            }
            if (!$cvItems) {
                if (!empty($GLOBALS['PB_PREVIEW'])) {
                    echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('grid') . '<span>Cover-Regal: Noch keine Cover – links unter „Cover“ hinzufügen.</span></div></section>';
                }
                break;
            }
            $cvSort = in_array($d['sort'], ['az', 'new', 'old', 'cat', 'list'], true) ? $d['sort'] : 'az';
            // deutsche Sortierung (Ä bei A) mit intl, sonst Umlaute umschreiben und ohne Groß/Klein vergleichen
            $cvColl = class_exists('Collator') ? new Collator('de_DE') : null;
            $cvNorm = fn(string $s): string => strtr(mb_strtolower($s), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e', 'è' => 'e']);
            $cvCmp = fn(string $x, string $y): int => $cvColl ? (int) $cvColl->compare($x, $y) : strcmp($cvNorm($x), $cvNorm($y));
            usort($cvItems, match ($cvSort) {
                'new'  => fn($a, $b) => strcmp((string) $b['date'], (string) $a['date']) ?: $a['_i'] <=> $b['_i'],
                'old'  => fn($a, $b) => strcmp((string) $a['date'], (string) $b['date']) ?: $a['_i'] <=> $b['_i'],
                'cat'  => fn($a, $b) => $cvCmp((string) $a['cat'], (string) $b['cat']) ?: $cvCmp((string) $a['title'], (string) $b['title']),
                'list' => fn($a, $b) => $a['_i'] <=> $b['_i'],
                default => fn($a, $b) => $cvCmp((string) $a['title'], (string) $b['title']) ?: $a['_i'] <=> $b['_i'],
            });
            $cvSize = in_array($d['size'], ['s', 'm', 'l'], true) ? $d['size'] : 'm';
            $cvSorts = ($cvSort === 'list' ? ['list' => 'Standard'] : []) + ['az' => 'Alphabetisch', 'new' => 'Neueste zuerst', 'old' => 'Älteste zuerst', 'cat' => 'Kategorie'];
            $cvGal = 'cover-' . preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? $i)); ?>
<section class="panel pb-cv sz-<?= $cvSize ?><?= !empty($d['ticket']) ? ' is-ticket' : '' ?>" data-spb="cover" data-js="<?= e(asset('assets/js/blocks.js')) ?>"<?= $attr ?>>
    <?php if ($d['title'] !== '' || !empty($d['sorter']) || !empty($d['search'])): ?>
    <div class="pb-cv-head">
        <?php if ($d['title'] !== ''): ?><h2 class="pb-cv-title"><?= e($d['title']) ?><?php if (!empty($d['count'])): ?> <span class="pb-cv-count" data-cv-count>(<?= count($cvItems) ?>)</span><?php endif; ?></h2><?php endif; ?>
        <?php if (!empty($d['sorter']) || !empty($d['search'])): ?>
        <div class="pb-cv-tools">
            <?php if (!empty($d['search'])): ?><input class="pb-cv-search" type="search" placeholder="Suchen …" aria-label="Cover durchsuchen" data-cv-q><?php endif; ?>
            <?php if (!empty($d['sorter'])): ?>
            <label class="pb-cv-sort">Sortieren nach
                <select data-cv-sort aria-label="Sortieren nach">
                    <?php foreach ($cvSorts as $k => $l): ?><option value="<?= $k ?>"<?= $k === $cvSort ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="pb-cv-list" data-cv-list>
        <?php foreach ($cvItems as $it):
            $dt  = $it['date'] !== '' ? date('d.m.Y', strtotime($it['date'])) : '';
            // Infozeile: mit Ticket Datum · Ort (Kategorie steht auf dem Abriss-Teil), ohne Ticket zusätzlich die Kategorie vorn
            $sub = implode(' · ', array_filter([empty($d['ticket']) ? $it['cat'] : '', $dt, $it['place']], fn($x) => $x !== ''));
            $stub = implode(' · ', array_filter([$it['cat'], $dt], fn($x) => $x !== '')) ?: $it['title'];
            $link = $it['url'] !== '' ? pb_href($it['url']) : '';
            $tag = $link !== '' ? 'a' : 'button';
            $open = $link !== '' ? 'a class="pb-cv-card" href="' . e($link) . '"' . (pb_is_external($it['url']) ? ' target="_blank" rel="noopener"' : '')
                : 'button type="button" class="pb-cv-card" data-gallery="' . e($cvGal) . '" data-full="' . e($it['image'] !== '' ? pb_img_full($it['image']) : '') . '" data-credit="' . e($d['credit']) . '"'; ?>
        <figure class="pb-cv-item" data-t="<?= e(mb_strtolower($it['title'])) ?>" data-date="<?= e($it['date']) ?>" data-cat="<?= e(mb_strtolower($it['cat'])) ?>" data-place="<?= e(mb_strtolower($it['place'])) ?>" data-i="<?= (int) $it['_i'] ?>">
            <<?= $open ?> aria-label="<?= e($it['title']) ?>">
                <?= $it['image'] !== '' ? pb_img($it['image'], 640, '(max-width: 560px) 50vw, 240px', $it['alt'] !== '' ? $it['alt'] : $it['title']) : '<span class="pb-cv-noimg">' . icon('image') . '</span>' ?>
                <?php if (in_array($it['flag'], ['new', 'fav'], true)): ?><span class="pb-cv-flag is-<?= $it['flag'] ?>"><?= $it['flag'] === 'new' ? 'Neu' : '★ Favorit' ?></span><?php endif; ?>
                <span class="pb-cv-info"><b><?= e($it['title']) ?></b><?php if ($sub !== ''): ?><small><?= e($sub) ?></small><?php endif; ?></span>
                <?php if (!empty($d['ticket'])): ?><span class="pb-cv-stub" aria-hidden="true"><b><?= e($stub) ?></b><i></i></span><?php endif; ?>
            </<?= $tag ?>>
        </figure>
        <?php endforeach; ?>
    </div>
    <p class="pb-cv-empty" data-cv-empty hidden>Keine Cover gefunden.</p>
</section>
<?php       break;

        case 'wave':   // Musik als Waveform: nur mit eingestellter Musik (live sonst nichts, Vorschau mit Hinweis)
            $wTrack = pb_wave_track();
            if ($wTrack === null) {
                if (!empty($GLOBALS['PB_PREVIEW'])) {
                    echo '<section class="panel"' . $attr . '><div class="pb-empty">' . icon('music') . '<span>Musik: Unter Einstellungen → Musik ist keine Musik an. Auf der Website bleibt dieser Baustein ausgeblendet, bis dort eine Musik eingestellt und eingeschaltet ist.</span></div></section>';
                }
                break;
            }
            $wName = trim((string) $d['track']);   // frei wählbar, leer = kein Name (nie der Dateiname)
            $wStyle = $d['style'] === 'live' ? 'live' : 'wave';
            $wH = in_array($d['height'], ['s', 'm', 'l'], true) ? $d['height'] : 'm'; ?>
<section class="panel pb-wave h-<?= $wH ?>" data-spb="wave" data-js="<?= e(asset('assets/js/blocks.js')) ?>" data-src="<?= e($wTrack['src']) ?>" data-style="<?= $wStyle ?>" data-mirror="<?= !empty($d['mirror']) ? '1' : '0' ?>" data-mobile="<?= cfg('bgmMobile') ? '1' : '0' ?>"<?= $attr ?>>
    <?= pb_head($d) ?>
    <div class="pb-wave-bar">
        <span class="pb-wave-ico" aria-hidden="true"><?= icon('music') ?></span>
        <span class="pb-wave-name"><?php if ($wName !== ''): ?><b><?= e($wName) ?></b><?php endif; ?><small data-wave-state><?= !empty($GLOBALS['PB_PREVIEW']) ? 'Vorschau – auf der Website läuft hier die Musik mit' : 'Startet mit dem ersten Klick auf der Seite' ?></small></span>
        <?php if (!empty($d['time'])): ?><span class="pb-wave-time mono" data-wave-time>0:00</span><?php endif; ?>
    </div>
    <canvas class="pb-wave-cv" aria-hidden="true"></canvas>
</section>
<?php       break;

        case 'spacer':
            $hD = (int) ($d['height'] ?? 80);
            $hM = ($d['heightMobile'] ?? '') === '' ? $hD : (int) $d['heightMobile'];
            $ln = in_array($d['line'] ?? 'none', ['line', 'dots', 'accent'], true) ? $d['line'] : 'none'; ?>
<div class="pb-spacer ln-<?= $ln ?>" style="--h:<?= $hD ?>px;--hm:<?= $hM ?>px" data-label="Abstand <?= $hD ?> px<?= $hM !== $hD ? ' · Handy ' . $hM . ' px' : '' ?>"<?= $ln === 'none' ? ' aria-hidden="true"' : ' role="separator"' ?><?= $attr ?>></div>
<?php       break;

        case 'html':
            if (trim($d['html']) === '') {
                break;
            }
            if ($d['frame'] === 'plain'): ?>
<div class="pb-html"<?= $attr ?>><?= $d['html'] ?></div>
<?php       else: ?>
<section class="panel pb-html"<?= $attr ?>><?= $d['html'] ?></section>
<?php       endif;
            break;

        case 'latest':
            $n = (int) $d['count']; ?>
<section class="panel"<?= $attr ?>>
    <div class="panel-head">
        <div><?= pb_head($d) ?></div>
        <a class="btn btn-ghost" href="<?= url($d['source'] === 'blog' ? 'blog' : (COLLECTIONS_ALL['press']['view'] ?? 'pressefotos')) ?>"><span>Alle anzeigen</span><?= icon('arrow') ?></a>
    </div>
    <div class="grid grid-<?= $n === 4 || $n >= 8 ? '4' : ($n === 2 ? '2' : '3') ?>"><?php /* 6 → 2 × 3 statt 4 + 2 */ ?>
    <?php if ($d['source'] === 'blog'):
        $posts = $GLOBALS['POSTS'] ?? [];
        uasort($posts, fn($a, $c) => strcmp($c['published'], $a['published']));
        foreach (array_slice($posts, 0, $n, true) as $slug => $p): ?>
            <a class="card" href="<?= e(post_url($slug)) ?>">
                <div class="card-media<?= in_array($p['cover'], $p['logos'] ?? [], true) ? ' is-logo' : '' ?>"><img src="<?= e(img($p['cover'])) ?>" alt="" loading="lazy"></div>
                <div class="card-body"><span class="kicker"><?= e(de_date($p['shot'])) ?></span><h3 class="h3"><?= e($p['title']) ?></h3><span class="card-go">Lesen <?= icon('arrow') ?></span></div>
            </a>
    <?php endforeach;
    else:
        foreach (array_slice($GLOBALS['PRESS'] ?? [], 0, $n) as $p): ?>
            <a class="card" href="<?= url(COLLECTIONS_ALL['press']['view'] ?? 'pressefotos') ?>">
                <div class="card-media"><?php if (!empty($p['images'][0])): ?><img src="<?= e(img((string) $p['images'][0])) ?>" alt="<?= e($p['title']) ?>" loading="lazy"><?php else: ?><span class="card-noimg"><?= icon('image') ?></span><?php endif; ?><span class="tag"><?= e(de_date($p['date'])) ?></span></div>
                <div class="card-body"><span class="kicker"><?= e($p['place']) ?></span><h3 class="h3"><?= e($p['title']) ?></h3><span class="card-go">Ansehen <?= icon('arrow') ?></span></div>
            </a>
    <?php endforeach;
    endif; ?>
    </div>
</section>
<?php       break;
    }
    return (string) ob_get_clean();
}

/**
 * Teile eines Blogbeitrags: Kopfzeile (Autor, Datum, Ausrüstung), Bilder, Fahrzeug-Steckbriefe, Teilen, Weitere Beiträge.
 * Genutzt von der normalen Beitragsseite (pages/beitrag.php) und vom Baustein „Blogbeitrag“ auf einer Beitragsseite aus Bausteinen.
 * Aufeinanderfolgende Teile (Kopf, Bilder, Teilen) teilen sich einen Kasten; Fahrzeuge und „Weitere Beiträge“ stehen für sich.
 */
function post_parts_html(string $slug, array $p, array $show, string $attr = '', string $uid = 'post'): string
{
    $postUrl   = site_url() . '/blog/' . $slug;
    $shareText = 'Schau dir diesen Beitrag von ' . site_name() . ' an: ' . $p['title'] . ' – ' . $postUrl;
    $out = '';
    $box = '';   // gesammelter Inhalt des aktuellen Kastens
    $flush = function () use (&$out, &$box, $attr) {
        if ($box !== '') {
            $out .= '<article class="panel post-hero"' . $attr . '><div class="post-body">' . $box . '</div></article>';
            $box = '';
        }
    };
    foreach (['meta', 'gallery', 'share', 'more'] as $part) {
        if (empty($show[$part])) {
            continue;
        }
        ob_start();
        switch ($part) {
            case 'meta': ?>
        <div class="meta">
            <?php if ($p['author'] !== ''): ?><span><?= icon('user') ?>von <?= e($p['author']) ?></span><?php endif; ?>
            <span><?= icon('calendar') ?>veröffentlicht am <?= e(de_date_long($p['published'])) ?></span>
        </div>
        <div class="chips" aria-label="Ausrüstung">
            <?php foreach ($p['gear'] as $i => $g): ?>
                <span class="chip<?= $i === 0 ? ' chip-accent' : '' ?>"><?= icon($i === 0 ? 'camera' : 'lens') ?><?= e($g) ?></span>
            <?php endforeach; ?>
            <span class="chip"><?= icon('calendar') ?><?= e(de_date($p['shot'])) ?></span>
            <?php foreach ($p['tags'] ?? [] as $t): /* Kategorie → Blog-Übersicht mit diesem Filter */ ?>
                <a class="chip chip-tag" href="<?= e(url('blog')) ?>#<?= e(rawurlencode(mb_strtolower($t))) ?>"><?= e($t) ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($p['keywords'])): /* Schlagwörter → Blog-Übersicht gefiltert (…/blog#tag:porsche) */ ?>
        <div class="chips post-keywords" aria-label="Schlagwörter">
            <?php foreach ($p['keywords'] as $k): ?><a class="chip chip-kw" href="<?= e(url('blog')) ?>#tag:<?= e(rawurlencode(post_tag_key($k))) ?>">#<?= e($k) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
<?php           break;
            case 'gallery':
                if (!$p['images']) {
                    break;
                } ?>
        <div class="gallery">
            <?php foreach ($p['images'] as $i => $im): ?>
                <?php $up = str_starts_with($im, 'uploads/'); /* hochgeladene Fotos: verkleinerte Fassung im Raster, große in der Lightbox */ ?>
                <button type="button" class="gallery-item<?= in_array($im, $p['logos'] ?? [], true) ? ' is-logo' : '' ?>" data-gallery="<?= e($uid) ?>" data-credit="<?= e($p['credit']) ?>"<?= $up ? ' data-full="' . e(pb_img_full($im)) . '"' : '' ?>>
                    <?php if ($up): ?><?= pb_img($im, 640, '(max-width: 560px) 100vw, (max-width: 760px) 50vw, 360px', $p['title'] . ' – Bild ' . ($i + 1), 'loading="' . ($i < 2 ? 'eager' : 'lazy') . '"') ?>
                    <?php else: ?><img src="<?= e(img($im)) ?>" alt="<?= e($p['title'] . ' – Bild ' . ($i + 1)) ?>" loading="<?= $i < 2 ? 'eager' : 'lazy' ?>"><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
<?php           break;
            case 'share': ?>
        <div class="share">
            <span class="kicker"><?= icon('share', 'ico') ?> Beitrag teilen</span>
            <a class="chip" href="https://api.whatsapp.com/send?text=<?= rawurlencode($shareText) ?>" target="_blank" rel="noopener">WhatsApp</a>
            <a class="chip" href="mailto:?subject=<?= rawurlencode($p['title']) ?>&amp;body=<?= rawurlencode($shareText) ?>">E-Mail</a>
            <button type="button" class="chip" data-copy="<?= e($postUrl) ?>"><?= icon('copy') ?><span>Link kopieren</span></button>
            <button type="button" class="chip" data-share="<?= e($postUrl) ?>"><?= icon('share') ?><span>Teilen …</span></button>
        </div>
<?php           break;
        }
        $html = (string) ob_get_clean();
        if (in_array($part, ['meta', 'gallery', 'share'], true)) {
            $box .= $html;
            continue;
        }
        $flush();
        if ($part === 'more') {
            $others = array_slice(array_filter($GLOBALS['POSTS'] ?? [], fn($k) => $k !== $slug, ARRAY_FILTER_USE_KEY), 0, 3, true);
            if ($others) {
                $out .= '<section class="panel"' . $attr . '><span class="kicker">Weitere Beiträge</span><div class="grid grid-3" style="margin-top:12px">';
                foreach ($others as $os => $o) {
                    $out .= '<a class="card" href="' . e(post_url($os)) . '"><div class="card-media' . (in_array($o['cover'], $o['logos'] ?? [], true) ? ' is-logo' : '') . '">'
                        . '<img src="' . e(img($o['cover'])) . '" alt="" loading="lazy"></div><div class="card-body"><h3 class="h3">' . e($o['title']) . '</h3>'
                        . '<span class="card-go">Lesen ' . icon('arrow') . '</span></div></a>';
                }
                $out .= '</div></section>';
            }
        }
    }
    $flush();
    return $out;
}

function pb_render_blocks(array $blocks): string
{
    $html = '';
    static $depth = 0;
    $depth++;
    if ($depth === 1) $GLOBALS['PB_PAGE_BLOCKS'] = $blocks;   // für den Countdown „Nächster Termin“ (auch ungespeicherte Termine in der Vorschau)
    $ga = '';   // keine globale Scroll-Einblendung (je Baustein unter Design → Animation wählbar)
    $bare = '';
    foreach ($blocks as $i => $b) {
        if (empty($b['hidden'])) {
            $ds = is_array($b['design'] ?? null) ? $b['design'] : [];
            if ($ga !== '' && !isset($ds['anim'])) $ds['anim'] = $ga;
            $out = pb_design_wrap(pb_render_block($b, $i), $ds);
            // Sprungziel für die Navigation (jumpnav): id „b-<id>“ am ersten Element – Bausteine mit eigener Sprungmarke setzen sie selbst
            if ($depth === 1 && $out !== '' && pb_anchor((string) ($b['data']['anchor'] ?? '')) === '') {
                $out = (string) preg_replace('/^(\s*<(?!(?:style|script|link|template|dialog)\b)[a-z][a-z0-9]*)(?![^>]*\sid=)/i', '$1 id="' . e(pb_block_anchor($b)) . '"', $out, 1);
            }
            $html .= $out;
        } elseif (($b['type'] ?? '') === 'popup' && in_array($b['data']['trigger'] ?? '', ['enter', 'link'], true)) {
            // ausgeblendetes Pop-up „beim Betreten“/„über Links“: wirkt weiter, nur ohne Platzhalter in der Vorschau
            $GLOBALS['PB_POP_BARE'] = true;
            $bare .= pb_render_block($b, $i);
            $GLOBALS['PB_POP_BARE'] = false;
        }
    }
    $depth--;
    if ($html === '' && $bare !== '' && !empty($GLOBALS['PB_PREVIEW'])) $html = '<section class="panel pb-empty-page"><div class="pb-empty">' . icon('layers') . '<span>Diese Seite hat noch keine sichtbaren Inhalte.</span></div></section>';
    $html .= $bare;
    // Hinweis nur in der Pagebuilder-Vorschau – auf der Website bleibt eine Seite ohne Bausteine einfach leer
    if ($html === '' && !empty($GLOBALS['PB_PREVIEW'])) {
        $html = '<section class="panel pb-empty-page"><div class="pb-empty">' . icon('layers') . '<span>Diese Seite hat noch keine Inhalte.</span></div></section>';
    }
    return $html;
}
