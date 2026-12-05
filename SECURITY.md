# Sicherheit

## Sicherheitslücke melden

Bitte melde Sicherheitslücken **nicht** als öffentliches Issue, sondern vertraulich über die Funktion **„Report a vulnerability“** (GitHub Security Advisories) dieses Repositorys. Beschreibe kurz, wie sich die Lücke nachvollziehen lässt und welche Version betroffen ist.

## Hinweise für den Betrieb

- Die `.env` enthält Datenbank-Zugang und den Schlüssel `ENC_KEY`. Lege sie möglichst **eine Ebene über dem Webordner** ab, veröffentliche sie nie und sichere sie getrennt von Datenbank-Backups.
- Die mitgelieferte `.htaccess` sperrt `inc/`, `storage/`, `pages/` und versteckte Dateien. Auf anderen Webservern müssen diese Sperren nachgebildet werden.
- Der Einrichtungsassistent (`/install/`) ist nur erreichbar, solange keine `.env` existiert. Richte eine frisch hochgeladene Installation deshalb zügig ein.
- Hochgeladene 3D-Modelle werden auf dem Server streng geprüft (nur Zahlen und Base64) und als JavaScript neu erzeugt – vom Browser kommt kein ausführbarer Code.
- Der Baustein „Eigenes HTML“ darf nur von Administratoren geändert werden.
