# SimplePage

**SimplePage** ist ein schlankes, selbst gehostetes CMS mit visuellem **Pagebuilder** – geschrieben in reinem PHP, ohne Framework, ohne Build-Schritt und ohne Skripte, Schriften oder Tracker von Dritten.

Seiten entstehen aus über 50 Bausteinen (Titelbereich, Text & Bild, Galerie, Slider, Preise, FAQ, Zeitleiste, Kontaktformular, Karten, Pop-ups, Countdown …) mit Live-Vorschau, Rückgängig/Wiederholen, Versionen und Vorlagen. Dazu gibt es Blog und eigene Inhaltsarten, Mediathek, SEO-Werkzeuge, Benutzer mit fein einstellbaren Rechten und eine optionale Hintergrund-Animation aus Punkten, für die du auch **eigene 3D-Modelle (.glb)** hochladen kannst.

> Die Oberfläche ist deutschsprachig.

---

## Funktionen

- **Pagebuilder**: Bausteine per Ziehen anordnen, Gruppen und Raster, Live-Vorschau (Desktop/Tablet/Handy), Entwürfe, geplante Veröffentlichung, Ablaufdatum, Passwortschutz je Seite, Vorschau-Links, Versionen, eigene Vorlagen
- **Inhalte**: Blog mit Kategorien und Schlagwörtern, eigene Inhaltsarten (z. B. „Projekte“), optionale Bereiche Pressefotos, Equipment, Aktivitäten und Marken
- **Mediathek**: automatische Bildgrößen, Ordner und Schlagwörter, Dubletten-Erkennung, Aufräumen ungenutzter Bilder, optionaler Bildschutz
- **Design**: schlichtes, modernes Standard-Theme (Inter, Akzentfarbe frei wählbar, Hell/Dunkel), ruhige Hintergrund-Muster, optionale Punkt-Animation mit eingebauten Motiven (Kamera, Drohne, Objektiv, Tastatur), Länderumrissen, eigenen Bildern und **eigenen 3D-Modellen**
- **SEO**: Titel und Beschreibung je Seite, automatische Teilen-Vorschaubilder, sitemap.xml und robots.txt, strukturierte Daten, Bestätigung der Google Search Console per Meta-Tag oder hochgeladener HTML-Datei (Einstellungen → Sitemap)
- **Kontaktformular** mit eigenem Bot-Schutz (ohne Google), Anfragen in der Verwaltung, E-Mail-Versand per SMTP mit Warteschlange
- **Sicherheit**: Inhalte verschlüsselt in der Datenbank (AES-256-GCM), Anmeldung mit Bremse gegen Passwort-Raten, optional Sicherheitsschlüssel/Passkeys (WebAuthn), CSRF-Schutz, Rechte je Bereich, Änderungsprotokoll, Sitzungsverwaltung
- **Betrieb**: Backups (auch automatisch), Wiederherstellung, Live-Zugriffe, Wartungsmodus, eigene Fehlerseiten
- **Schnittstellen**: eigene, nur lesende JSON-API mit Schlüsseln, Webhooks an Discord oder als signiertes JSON (Make, Zapier, n8n …), Baustein „API-Daten“ für fremde JSON-APIs

## Voraussetzungen

- PHP **8.1** oder neuer mit `pdo_mysql`, `openssl`, `mbstring` (empfohlen: `gd`)
- MySQL 5.7+ oder MariaDB 10.3+
- Apache mit `mod_rewrite` (die mitgelieferte `.htaccess` regelt Adressen und sperrt interne Ordner)

Andere Webserver (nginx, Caddy) funktionieren, wenn du die Regeln der `.htaccess` nachbildest – vor allem: `inc/`, `storage/`, `pages/` und versteckte Dateien sperren und alle anderen Anfragen an `index.php` leiten.

## Installation

1. Dateien auf den Webspace kopieren (Hauptordner oder Unterordner).
2. Schreibrechte für `uploads/` und `storage/` vergeben (bei den meisten Hostern 755/775).
3. Die Website im Browser öffnen – der **Einrichtungsassistent** (`/install/`) startet automatisch:
   Voraussetzungen → Datenbank → Website → Administrator → E-Mail (optional) → fertig.
4. Der Assistent schreibt die Konfiguration in eine `.env` (bevorzugt eine Ebene **über** dem Webordner), legt die Tabellen, deinen Administrator-Zugang und die Startseiten (Startseite, Kontakt, Impressum, Datenschutz) an und sperrt sich danach selbst.
5. **Impressum und Datenschutz ausfüllen** – die angelegten Seiten enthalten nur Platzhalter.

> **Wichtig:** In der `.env` steht `ENC_KEY`, der Schlüssel, mit dem alle Inhalte in der Datenbank verschlüsselt sind. Bewahre eine Kopie sicher auf. Ohne ihn lässt sich keine Sicherung der Datenbank mehr lesen.

Kann der Assistent die `.env` nicht schreiben, zeigt er den Inhalt an – dann die Datei von Hand hochladen und „Einrichtung abschließen“ klicken. Eine Vorlage liegt in [`.env.example`](.env.example).

Lokal (z. B. XAMPP) läuft alles unter `http://localhost/<ordner>/`; HTTPS wird dort nicht erzwungen. Auf Servern ohne SSL-Zertifikat kannst du den HTTPS-Zwang mit `FORCE_HTTPS=0` in der `.env` abschalten (nicht empfohlen).

## Erste Schritte

- **Verwaltung**: `/verwaltung/` – Übersicht, Inhalte, Anfragen, Gestaltung, Einstellungen, Benutzer
- **Pagebuilder**: aus der Verwaltung oder direkt `/pagebuilder/`
- **Einstellungen → Allgemein**: Name, Slogan, Adresse, Social Media
- **Gestaltung → Design**: Akzentfarbe, Hintergrund-Animation, Fußbereich

## Eigene 3D-Modelle

Unter **Verwaltung → Gestaltung → 3D-Modelle** lädst du eine `.glb`-Datei (glTF Binary) hoch. Sie erscheint als ruhige Punktwolke, die sich mit der Maus dreht.

Die Umwandlung in eine Punktwolke passiert **komplett in deinem Browser**: Die `.glb` wird nie auf den Server übertragen, gespeichert wird nur die errechnete Punktwolke (`uploads/models/<name>.js`). Danach erscheint das Modell in jeder Motiv-Auswahl (Design und je Seite im Pagebuilder).

- Komprimierte Modelle (Draco, Meshopt) werden nicht unterstützt. Exportiere sie unkomprimiert, z. B. mit Blender → *glTF 2.0 (.glb)* ohne Kompression.
- **Lizenz:** Lade nur eigene Modelle oder solche, deren Lizenz die Nutzung erlaubt (z. B. CC BY). Der Bildnachweis ist ein Pflichtfeld und erscheint in der Animation. Für die hochgeladenen Inhalte ist der jeweilige Betreiber der Website verantwortlich.
- Große Modelle (> 50 MB) brauchen etwas Arbeitsspeicher im Browser. Die Punktdatei wird je nach Punktzahl etwa 100–800 KB groß; der Server muss sie annehmen können (`post_max_size` ≥ 8 MB).

Mit SimplePage werden **keine** 3D-Modelle Dritter ausgeliefert.

## Schnittstellen

Alle drei richtet ein Administrator unter **Einstellungen → Schnittstellen** bzw. im Pagebuilder ein.

**API** – nur lesend, JSON, unter `/api/v1`:

| Endpunkt | Inhalt |
|---|---|
| `GET /api/v1` | Übersicht der Endpunkte, die der Schlüssel darf |
| `GET /api/v1/posts` | Blogbeiträge (`?limit=20&offset=0&tag=…`) |
| `GET /api/v1/posts/{adresse}` | ein Beitrag mit Bildern |
| `GET /api/v1/events` | Termine (`?upcoming=1&limit=50`) |
| `GET /api/v1/pages` | veröffentlichte Seiten ohne Passwort |
| `GET /api/v1/equipment`, `/press` | Ausrüstung, Pressefotos |

```
curl -H "Authorization: Bearer sp_…" https://example.com/api/v1/posts
```

Der Schlüssel erscheint nur einmal beim Anlegen; gespeichert wird nur seine SHA-256-Prüfsumme. Rechte gibt es je Bereich, höchstens 1000 Abrufe pro Stunde und Schlüssel. Ausgegeben wird nur, was ohnehin öffentlich auf der Website steht.

**Webhooks** – melden Ereignisse aus drei Bereichen:

- **Blog**: online gegangen (auch geplante zum Zeitpunkt), als Entwurf gespeichert (einmal, nicht bei jedem Speichern), geplant (erneut nur bei neuem Datum), Online-Beitrag geändert (höchstens alle 15 Minuten je Beitrag)
- **Seiten**: Seite online gegangen (ohne Passwort-Seiten)
- **Anfragen**: neue Kontaktanfrage, neue Terminanfrage

Formate:

- **Discord**: Nachricht in der Akzentfarbe mit Bild und Firmenlogo. Bilder der eigenen Website gehen als Datei-Anhang mit (bis 8 MB) – Discord muss sie nicht selbst abholen, das klappt auch mit Bildschutz oder lokal. Die Adresse muss genau `https://discord.com/api/webhooks/<Zahl>/<Schlüssel>` sein; doppelt eingefügte Adressen werden abgelehnt.
- **JSON**: `{event, label, time, site, data}` mit den Kopfzeilen `X-SP-Event`, `X-SP-Delivery` und `X-SP-Signature: sha256=<HMAC-SHA256 des Inhalts mit dem Geheimnis>`

Personenbezogene Inhalte (Name, E-Mail, Nachricht) gehen nur mit, wenn das beim Webhook eingeschaltet ist. Gesendet wird im Hintergrund; schlägt es fehl, folgen neue Versuche nach 1, 5, 15, 60 Minuten und 6 Stunden. Fehlgeschlagene Zustellungen lassen sich im Protokoll auch von Hand erneut senden (mit der aktuellen Adresse des Webhooks); das Protokoll zeigt außerdem, ob eine Meldung ein Bild enthielt. Ziele nur über `https://`.

**Baustein „API-Daten“** – zeigt JSON einer fremden API als Karten, Liste, Tabelle oder Kennzahlen. Der Server ruft ab (eine Anmelde-Kopfzeile bleibt geheim), nur `http/https` auf Port 80/443, keine internen Netzadressen, keine Weiterleitungen, höchstens 2 MB; Zwischenspeicher in `storage/apicache/`.

## Aufbau

```
index.php            Router der Website
install/             Einrichtungsassistent (sperrt sich nach der Einrichtung)
verwaltung/          Verwaltung (Oberfläche: assets/panel.js), JSON-API (api.php)
pagebuilder/         Pagebuilder und Live-Vorschau
inc/                 PHP-Kern: Datenbank, Seiten, Bausteine, Layout, Einstellungen, 3D-Modelle …
assets/              CSS, JavaScript und Schriften der Website
error/               Fehlerseiten
pages/               Vorlagen für Blogbeitrag und eigene Inhaltsarten
uploads/             hochgeladene Bilder und 3D-Punktwolken (nicht im Repository)
storage/             Backups und interne Daten (per .htaccess gesperrt, nicht im Repository)
```

Datenbank-Tabellen tragen das Präfix `sp_`; so kann die Datenbank mit anderen Anwendungen geteilt werden.

## Sicherheit

Hinweise zum Melden von Sicherheitslücken stehen in [SECURITY.md](SECURITY.md).

## Lizenz

SimplePage steht unter der [MIT-Lizenz](LICENSE). Mitgelieferte Schriften und Kartendaten haben eigene Lizenzen, siehe [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
