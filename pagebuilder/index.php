<?php
/* =====================================================================
   SimplePage – Pagebuilder
   Werkzeug unterhalb der Verwaltung: eigene Seiten aus Bausteinen bauen.
   Anmeldung, Schnittstelle und Oberfläche kommen aus /verwaltung/.
   ===================================================================== */
declare(strict_types=1);
require __DIR__ . '/../verwaltung/inc/bootstrap.php';

if (!db_ok() || !pb_authed()) {
    $slug = preg_replace('~[^a-z0-9/-]~', '', (string) ($_GET['seite'] ?? ''));   // mit Unterordner (z. B. blog/<adresse>)
    header('Location: ' . url('verwaltung/') . '?weiter=pagebuilder' . ($slug !== '' ? '&seite=' . rawurlencode($slug) : ''), true, 303);
    exit;
}
if (!pb_can('pages')) {   // Recht „Pagebuilder“ (Einstellungen → Konto)
    pb_deny_page('Pagebuilder');
}

panel_shell('pagebuilder');
