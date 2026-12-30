# Raumteiler

Raumteiler hilft Vereinen und Hausgemeinschaften, ihre Räume gemeinsam zu nutzen: Alle sehen, welche Räume wann frei sind, Mitglieder können Räume vormerken, und Gäste können über ein Webformular anfragen. Die App läuft auf eurem eigenen Webspace und ist kostenlos.

- **Öffentlicher Belegungsplan** mit „frei/belegt“, Raumübersicht, Preisen und Anfrageformular für Gäste
- **Buchungen** einzeln oder als Serie, mit sofortiger Prüfung auf Überschneidungen
- **Freigaben** durch die Vereine, denen ein Raum gehört
- **Eigene Seiten** mit Texten, Bildern und Galerien für Haus, Räume und Vereine
- **Kalender-Abos** für Apple Kalender, Google Kalender, Outlook und andere
- **Feiertage und Schulferien** im Kalender
- **Anmeldung ohne Passwort** per Passkey, auf Wunsch auch mit Apple, Google oder Microsoft

**Inhalt:** [Installieren](#installieren) · [Aktualisieren](#aktualisieren) · [Erste Schritte](#erste-schritte) · [So funktioniert’s](#so-funktionierts) · [Weitere Einstellungen](#weitere-einstellungen) · [Server mit SSH](#server-mit-ssh) · [Sicherheit und Datenschutz](#sicherheit-und-datenschutz) · [Lizenz](#lizenz)

## Installieren

Du brauchst normalen Webspace mit:
- PHP ab Version 8.2
- einer leeren Datenbank (MySQL ab 5.7 oder MariaDB ab 10.3)
- einer eigenen Domain oder Subdomain, zum Beispiel `raum.dein-verein.de`. Ein Unterordner genügt nicht.

So geht’s:
1. Lade beim [neuesten Release](https://github.com/mischnu/Raumteiler/releases/latest) die Datei `installer.php` herunter.
2. Lade sie per FTP in den leeren Webordner deiner Domain.
3. Öffne `https://deine-domain.de/installer.php` und folge dem Assistenten.

Der Installer prüft den Server, holt die App und fragt nach Datenbank, Adresse, E-Mail-Zugang und deinem Konto. Auf Wunsch lädt er Demo-Daten zum Ausprobieren. Am Ende löscht er sich selbst.

- **Zugangscode:** Zu Beginn fragt der Installer nach einem Code. Er steht in der Datei `raumteiler-code.php`, die beim ersten Öffnen im Webordner entsteht und die du per FTP ansehen kannst. So kann niemand anderes deine Installation übernehmen.
- **Kein Download möglich?** Lade zusätzlich das ZIP des Releases neben die `installer.php`.
- **Cronjob:** Du brauchst keinen. Tägliche Aufräumarbeiten laufen im Hintergrund beim ersten Besuch des Tages.

Hast du einen Server mit SSH, kannst du Raumteiler auch [von Hand einrichten](#server-mit-ssh).

## Aktualisieren

Raumteiler sucht einmal am Tag nach einer neuen Version. Unter *Verwaltung → Updates* sehen Admins, was sich ändert, und installieren sie mit einem Klick.

Vorher sichert Raumteiler die Datenbank. Klappt etwas nicht, stellt es den alten Stand von selbst wieder her. Während des Updates sehen Besucher kurz eine Wartungsseite. Hochgeladene Bilder bleiben unberührt, sind aber nicht Teil der Sicherung.

Darf dein Server nichts herunterladen, lade auf derselben Seite das ZIP und die `update.json` des Releases hoch.

Was sich in jeder Version geändert hat, steht in den [Neuigkeiten](NEWS.md) und ausführlicher, auf Englisch, im [Änderungsprotokoll](CHANGELOG.md).

## Erste Schritte

Melde dich mit dem Konto an, das du bei der Installation angelegt hast. Dann:

1. **Einstellungen:** Name des Hauses, Adresse, Impressum und Datenschutzerklärung eintragen.
2. **Vereine** anlegen, denen Räume gehören oder die sie mitnutzen.
3. **Räume** mit Größe und Preisen anlegen und festlegen, wer sie buchen darf.
4. **Benutzer** einladen und ihnen eine Rolle geben.
5. **Seiten** mit Texten und Bildern gestalten.

Alles findest du links im Menü unter *Verwaltung*.

**Erst ausprobieren?** Unter *Einstellungen → Demo-Daten* lädst du Beispieltermine, auf Wunsch samt Räumen, Vereinen und Benutzern. Solange sie geladen sind, zeigt die App ein „Demo“-Badge und verschickt E-Mails nur eingeschränkt, zum Beispiel _nicht_ an Gäste. „Demo-Daten löschen“ entfernt nur die Demo-Einträge. Räume und Vereine, die ihr inzwischen für echte Termine benutzt, bleiben erhalten.

## So funktioniert’s

### Rollen

| Rolle | darf |
|---|---|
| **Gäste** (ohne Konto) | Belegungsplan, Räume und Seiten ansehen, einen Termin anfragen |
| **Mitglieder** | zusätzlich buchen, die Buchungsliste nutzen und den Kalender ihres Vereins abonnieren |
| **Genehmiger** | zusätzlich Buchungen und Gast-Anfragen ihres Vereins freigeben, bearbeiten und stornieren |
| **Admins** | alles, auch Vereine, Räume, Preise, Benutzer, Seiten und Einstellungen |

Jeder Benutzer gehört zu genau einem Verein, bei Admins ist das optional. Jeder Raum gehört einem Verein oder wird gemeinsam genutzt.

### Freigaben

- **Mitglieder** merken Termine vor. Der Zeitraum ist damit schon belegt, bis die Vereine zustimmen oder ablehnen.
- **Zustimmen** muss der Verein, dem der Raum gehört. Bei gemeinsam genutzten Räumen und beim ganzen Vereinsheim müssen es alle Vereine.
- **Genehmiger**, die selbst buchen, haben die Zustimmung ihres Vereins automatisch.
- **Admins** können allein freigeben. Gehört ein Admin zu einem Verein, stimmt er primär nur für diesen zu, kann aber optional mit dem Haken „Als Admin für alle Vereine freigeben“ vollständig genehmigen. Gibt es nur einen Verein, entfällt der Haken.
- **Änderungen** an Zeit oder Räumen brauchen eine neue Zustimmung.

Wer noch zustimmen muss, bekommt eine E-Mail. Hat ein Verein keinen Genehmiger, geht sie an die Admins.

### Anfragen von Gästen

Anfragen aus dem Formular erscheinen unter *Freigaben* mit dem Kennzeichen „Extern“. **Mitglieder haben Vorrang:** Eine offene Anfrage belegt den Zeitraum nicht. Bucht in der Zwischenzeit ein Mitglied, lässt sich die Anfrage nur noch ablehnen.

Beim Freigeben kannst du den Preis festlegen und eine Nachricht mitschicken. Der Gast bekommt die Zusage, sobald alle Vereine zugestimmt haben, und eine Absage, sobald einer ablehnt.

### Räume

- **Für Gäste buchbar:** Bei deaktiviertem Schalter erscheint der Raum weder in der öffentlichen Raumübersicht noch im Anfrageformular.
- **Für andere Vereine buchbar:** Bei deaktiviertem Schalter buchen nur Mitglieder des eigenen Vereins und Admins den Raum.

Belegte Zeiten bleiben in beiden Fällen im Kalender sichtbar. „Ganzes Vereinsheim“ belegt immer alle Räume.

### Seiten und Bilder

Die Startseite sowie je eine Seite pro Raum und Verein gibt es von Anfang an. Dazu kannst du eigene Seiten anlegen, zum Beispiel für die Anfahrt. Bilder verkleinert die App automatisch und entfernt dabei Kameradaten und Standort.

### E-Mails

Alle E-Mails der App lassen sich unter *Verwaltung → E-Mail-Vorlagen* anpassen, mit Platzhaltern wie `{name}`, Vorschau und Testversand. „Auf Standard zurücksetzen“ holt den ursprünglichen Text zurück.

### Kalender-Abos

Du findest sie unter *Einstellungen → Kalender-Abo*:
- **Gesamtkalender:** öffentlich, zeigt nur, was auch im Belegungsplan steht.
- **Vereinskalender:** „geheimer“ Link, der nur für die Mitglieder eines Vereins vorgesehen ist. Dieser Feed enthält alle Einzelheiten. Von Gästen steht nur der Name darin, keine Kontaktdaten. Bei Bedarf, beispielsweise bei unerwünschter Weitergabe des Links, können Genehmiger und Admins einen neuen Link generieren.

### Anmeldung

Neue Konten entstehen nur per Einladung durch einen Admin. Eingeladene wählen selbst, ob sie sich mit Passkey (Fingerabdruck oder Gesicht), Passwort oder einem verknüpften Konto anmelden. Unter *Einstellungen → Sicherheit & Passkeys* lässt sich das jederzeit ändern. Der letzte Anmeldeweg ist geschützt und kann nicht gelöscht werden.

Gerät verloren? „Passwort vergessen?“ auf der Anmeldeseite hilft auch dann, wenn du bisher kein Passwort hattest.

## Weitere Einstellungen

Einige Einstellungen stehen in der Datei `.env`. Nach der Installation mit dem Installer liegt sie im Ordner `raumteiler-app/shared/`, sonst im Hauptordner der App.

### In Suchmaschinen erscheinen

Zunächst bittet Raumteiler Suchmaschinen, keine Seite aufzunehmen. Soll man euer Haus finden, trage `SEARCH_INDEXING=true` ein. Anmeldung und interne Seiten bleiben auch dann außen vor.

### Mit Apple, Google oder Microsoft anmelden

Ein Dienst erscheint auf der Anmeldeseite, sobald seine Zugangsdaten eingetragen sind. Als Rückgabeadresse (Callback-URL) gibst du beim Anbieter `https://deine-domain.de/auth/<dienst>/callback` an, mit `apple`, `google` oder `microsoft`.

| Dienst | Wo du die Zugangsdaten bekommst | In der `.env` |
|---|---|---|
| Google | Google Cloud Console, OAuth-Client „Webanwendung“ | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` |
| Microsoft | Entra ID, App-Registrierung | `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET` |
| Apple | Apple Developer Program (kostenpflichtig), Services ID und Schlüssel | `APPLE_CLIENT_ID` (Services ID), `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` (Pfad zur `.p8`-Datei, außerhalb des Webordners) |

## Server mit SSH

Für alle, die sich mit Servern auskennen. Updates per Klick gibt es bei diesem Weg nicht.

Benötigt werden PHP ab 8.2 (mit `gd`, `intl`, `pdo_mysql`, `sodium` und `zip`) und MySQL oder MariaDB, zum Bauen außerdem Composer und Node.js.

1. Quellcode eines Releases holen, dann `composer install --no-dev --optimize-autoloader`, `npm ci` und `npm run build` ausführen.
2. `.env` nach der Vorlage `.env.example` (Abschnitt „Produktion“) anlegen und `php artisan key:generate` ausführen.
3. `php artisan migrate --force`, `php artisan storage:link` und `php artisan optimize` ausführen.
4. Den Webordner der Domain auf `public/` zeigen lassen. `.env` und der übrige Code dürfen nicht über das Web erreichbar sein.
5. Erstes Admin-Konto anlegen: `php artisan raumteiler:admin name@verein.de --name="Dein Name"`
6. Cronjob einrichten: `* * * * * php /pfad/zu/raumteiler/artisan schedule:run > /dev/null 2>&1`

Für ein Update holst du den neuen Quellcode und wiederholst die Schritte 1 und 3, `storage:link` ist dabei nicht mehr nötig. Sichere vorher die Datenbank.

- Nach jeder Änderung an der `.env`: `php artisan config:cache`
- Steht ein Proxy vor dem Webserver, trage ihn als `TRUSTED_PROXIES` ein.
- Für Bilder sollte PHP Uploads bis 16 MB erlauben (`upload_max_filesize`, `post_max_size`).
- Passwort vergessen und E-Mail funktioniert nicht? `php artisan raumteiler:password name@verein.de`

## Sicherheit und Datenschutz

- **Eure Daten bleiben bei euch.** Die App lädt im Browser nichts von fremden Servern nach, auch keine Schriften. Feiertage holt der Server, nicht der Browser der Besucher.
- **Nichts Persönliches öffentlich:** Belegungsplan und öffentlicher Kalender zeigen keine Namen oder Kontaktdaten.
- **Daten von Gästen** werden nach einer einstellbaren Frist automatisch anonymisiert. Das Protokoll wird nach zwei Jahren gelöscht.
- **Kein offenes Registrieren:** Benutzerkonten entstehen nur durch Einladung von einem Admin, die Einladungen sind sieben Tage gültig.
- **Schutz vor Spam und Angriffen** ohne fremde Dienste, unter anderem mit begrenzten Anmeldeversuchen und verschlüsselten Sitzungen.

## Mitmachen

Fehler gefunden oder eine Idee? Schreib ein [Issue](https://github.com/mischnu/Raumteiler/issues). Wie du Raumteiler auf deinem Rechner startest und testest, steht in [CONTRIBUTING.md](CONTRIBUTING.md).

## Lizenz

Copyright © 2026 Michael Schnürer

Raumteiler ist freie Software unter der [GNU Affero General Public License](LICENSE), Version 3 oder (nach deiner Wahl) jeder späteren Version (`AGPL-3.0-or-later`). Du darfst die App nutzen, verändern und weitergeben. Gibst du sie weiter oder bietest du eine veränderte Version über das Internet an, musst du den Nutzern auch deren Quellcode unter derselben Lizenz anbieten. Die Seite „Über Raumteiler“ verlinkt ihn; die Adresse einer veränderten Version trägst du als `SOURCE_URL` in die `.env` ein. Raumteiler kommt ohne jede Gewährleistung.

Die Lizenzen der enthaltenen Pakete zeigt die Seite „Über Raumteiler“ (`/ueber`).
