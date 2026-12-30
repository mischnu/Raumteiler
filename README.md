# Raumteiler

Raumbuchung für das Vereinsheim – Laravel 12 · Vue 3 (Inertia) · Tailwind · MySQL/MariaDB.

## Funktionen

| Bereich | Inhalt |
|---|---|
| **Öffentlich** | Startseite mit Vorstellung des Heims, eigene Seiten je Raum und Verein sowie freie Seiten (Text, Bilder, Galerie), Belegungsplan (nur „frei/belegt“, optional mit freigegebenem Titel), Raumübersicht mit Preisen, Anfrageformular mit Richtpreis, Impressum/Datenschutz, Kalender-Abo (iCal) der Belegung |
| **Mitglieder** | Kalender (Monat/Woche/Tag/Liste), Buchungsliste mit Filtern, Einzel- und Serienbuchungen (täglich / wöchentlich an Wochentagen / monatlich nach Datum oder „2. Dienstag“, alle *n* Intervalle), Live-Konfliktprüfung, Kalender-Abo ihres Vereins |
| **Genehmiger** | wie Mitglieder, zusätzlich: Buchungen und Gast-Anfragen ihres Vereins genehmigen, bearbeiten und stornieren |
| **Admins** | Alles: Freigaben, Vereine, Räume & Preise, Benutzer einladen/sperren/Rollen, Einstellungen, Rechtstexte, Aktivitätsprotokoll |
| **Anmeldung** | E-Mail + Passwort, Passkeys (Face ID/Touch ID/Windows Hello), optional Apple / Google / Microsoft |

**Mehrere Vereine:** Jeder Benutzer gehört genau einem Verein an (Admins optional). Jeder Raum gehört entweder einem Verein oder ist *gemeinsam genutzt*.

**Freigabe-Logik:**
- Buchungen von Admins sind sofort bestätigt. Alle anderen Buchungen sind „vorgemerkt“ und blockieren den Zeitraum bereits.
- Zustimmen muss: bei einem Vereinsraum der Genehmiger dieses Vereins; bei gemeinsam genutzten Räumen und „Ganzes Vereinsheim“ je ein Genehmiger **jedes** Vereins. Admins können jederzeit allein freigeben; gehört ein Admin einem Verein an, stimmt er standardmäßig nur für diesen zu und gibt erst mit dem Haken „Als Admin für alle Vereine freigeben“ komplett frei. (Gibt es nur einen Verein, entfällt der Haken: Die Freigabe eines Admins gilt dann immer.) Muss sein Verein nicht (mehr) zustimmen, bleibt der Freigabe-Button gesperrt, bis der Haken gesetzt ist. Dasselbe gilt beim Anlegen eigener Buchungen: ohne Haken zählt nur die Zustimmung seines Vereins.
- Bucht ein Genehmiger selbst, gilt die Zustimmung seines Vereins automatisch.
- Jeder betroffene Verein kann ablehnen. Ändern sich Zeit oder Räume einer Buchung, müssen die Vereine erneut zustimmen.
- Benachrichtigt werden die Genehmiger der Vereine, deren Zustimmung fehlt; hat ein Verein keinen aktiven Genehmiger, die Admins.
- **Gast-Anfragen** aus dem öffentlichen Formular werden direkt zu vorgemerkten Buchungen mit Kennzeichen „Extern“ und landen bei den Genehmigern der betroffenen Vereine (Freigaben → Abschnitt „Extern (Gäste)“). Mitglieder sind nicht beteiligt.
- Gast-Anfragen blockieren keinen Zeitraum – **Mitglieder haben Vorrang**. Überschneidet sich eine Gast-Anfrage später mit einer Buchung, wird das angezeigt und sie kann nur noch abgelehnt werden. Öffentlich und für Mitglieder sind offene Gast-Anfragen unsichtbar.
- Beim Freigeben können Genehmiger eine Nachricht an den Gast und den Preis festlegen; Zeit und Räume lassen sich über „Bearbeiten“ ändern. Der Gast erhält seine Bestätigung, wenn alle Vereine zugestimmt haben, und eine Absage (mit Begründung), sobald ein Verein ablehnt.

**„Ganzes Vereinsheim“** belegt automatisch alle (auch später angelegte) Räume.

**Wer darf einen Raum buchen?** Pro Raum gibt es unter *Verwaltung → Räume* zwei Schalter, beide standardmäßig an:
- **Für Gäste buchbar:** Ohne Haken erscheint der Raum nicht öffentlich – weder in der Raumübersicht noch im Anfrageformular; die Raumseite sehen nur angemeldete Mitglieder. Termine in dem Raum bleiben im öffentlichen Belegungsplan und im Kalender-Abo sichtbar.
- **Für andere Vereine buchbar** (nur bei Vereinsräumen): Ohne Haken können nur Mitglieder des zugeordneten Vereins und Admins den Raum buchen. Bestehende Buchungen behalten ihren Raum.
- „Ganzes Vereinsheim“ bleibt für alle buchbar bzw. anfragbar – dort müssen ohnehin alle Vereine zustimmen.

**E-Mail-Vorlagen:** Alle ausgehenden E-Mails (an Gäste, Mitglieder, Genehmiger sowie Einladung, Passwort-Reset und E-Mail-Bestätigung) bearbeiten Admins unter *Verwaltung → E-Mail-Vorlagen* – mit Platzhaltern wie `{name}` oder `{zeitraum}`, Live-Vorschau und Test-Versand. Zeilen, deren Platzhalter leer sind, entfallen automatisch; „Auf Standard zurücksetzen“ stellt den Originaltext wieder her.

**Feiertage & Schulferien:** Werden im Kalender als Hinweis angezeigt (Einstellungen → Feiertage). Quelle wählbar: OpenHolidays API (Standard, inkl. Schulferien), feiertage-api.de, Offline-Berechnung (Bibliothek Yasumi, ohne Internet) oder aus; dazu das Bundesland. Der Server lädt die Daten und speichert sie 30 Tage zwischen – Besucher kontaktieren keinen fremden Dienst. Ist eine Online-Quelle nicht erreichbar, rechnet die App die Feiertage selbst aus.

**Seiten & Bilder:** Unter *Verwaltung → Seiten* gestalten Admins die Startseite (Vorstellung oberhalb des Belegungsplans), je eine automatisch angelegte Seite pro Raum (`/raum/…`) und pro Verein (`/verein/…`) sowie freie Seiten (`/seite/…`, optional im Menü). Seiten bestehen aus Bausteinen: Text (Markdown mit Symbolleiste), Bild mit Unterschrift und Galerie mit Großansicht. Hochgeladene Bilder werden auf max. 1920 px verkleinert, als WebP gespeichert und dabei von Kameradaten und GPS-Position befreit.

**Kalender-Abos (iCal):** Unter *Einstellungen → Kalender-Abo* gibt es zwei Arten von Feeds für Apple Kalender, Google Kalender, Outlook & Co.
- **Gesamtfeed** (`/kalender.ics`, öffentlich, auch auf der Startseite verlinkt): genau wie der öffentliche Belegungsplan – „Belegt“ bzw. freigegebener Titel, der Raum steht im Titel und als Ort.
- **Vereinsfeed** (geheimer Link je Verein, für alle Mitglieder des Vereins sichtbar): alle Termine in Räumen des Vereins, in gemeinsam genutzten Räumen und im ganzen Haus, mit allen Details (Ersteller, Personen, Preis, Beschreibung, interne Notiz). Vorgemerkte Termine sind mit „[Vorgemerkt]“ und als vorläufig gekennzeichnet. Bei Gast-Buchungen steht nur der Name des Gastes darin, z. B. „Gebucht von: Ellen Extern (extern)“ – E-Mail und Telefon bewusst nicht. Genehmiger des Vereins und Admins können den Link zurücksetzen, falls er weitergegeben wurde.
- Feeds umfassen 3 Monate Vergangenheit und 18 Monate Zukunft; Kalender-Apps aktualisieren sie selbst (meist stündlich, Google teils seltener).

**Demo-Daten:** Unter *Einstellungen → Demo-Daten* laden Admins Beispieltermine zum Ausprobieren, auf Wunsch samt drei Räumen, zwei Vereinen und Benutzern. Ohne diese kommen die Termine in die vorhandenen Räume; belegte Zeiten werden ausgelassen. „Demo-Daten löschen“ entfernt nur die Demo-Einträge. Demo-Räume und -Vereine, die inzwischen für echte Daten benutzt werden, bleiben erhalten.

**Demo-Benutzer:** Angelegt werden je Verein ein Genehmiger und ein Mitglied, auf Wunsch auch je ein Admin (Achtung: voller Zugriff auf echte Daten). Die Adressen enden auf `@raumteiler.test` (siehe Tabelle unten), das gemeinsame Passwort legst du beim Laden fest. Vorhandene Konten mit diesen Adressen bleiben unverändert. Demo-Benutzer bekommen keine E-Mails; beim Löschen verschwinden sie samt allen Buchungen, die mit ihnen angelegt wurden.

**Demo-Modus:** Solange Demo-Daten geladen sind, zeigt die App überall ein „Demo“-Badge und verschickt E-Mails nur an registrierte Benutzer und an Adressen der eigenen Domain (Host aus `APP_URL` sowie die Domain von `MAIL_FROM_ADDRESS`, wenn der Host dazugehört). Alle anderen Mails werden unterdrückt, auch an Gäste und an eine fremde Benachrichtigungs-Adresse aus den Einstellungen. Ausnahme: Einladungen gehen weiterhin an jede Adresse, damit Admins andere zur Demo einladen können.

**Anrede:** Die gesamte Anwendung duzt ihre Nutzer. Technisch läuft sie mit der Sprache `de-informal` (eigene du-Texte in `lang/de-informal*`) und fällt für alles andere auf `de` aus dem Paket laravel-lang zurück. `php artisan lang:update` ist deshalb unbedenklich; der Test `InformalGermanTest` meldet neu hinzugekommene gesiezte Texte. In der `.env` müssen `APP_LOCALE=de-informal` und `APP_FALLBACK_LOCALE=de` stehen.

## Lokale Entwicklung

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
composer run dev
```

Die App läuft dann unter **http://localhost:8080**. Nur den Server starten: `php artisan serve --port=8080`. `APP_URL` in der `.env` muss zum Port passen, sonst funktionieren Passkeys nicht. Port 8000 ist hier bewusst nicht gewählt, weil ihn oft andere Dienste (z. B. Docker-Container) belegen.

Demo-Daten (`php artisan migrate:fresh --seed`, **löscht alle lokalen Daten**) – alle Termine relativ zur aktuellen Woche:

- **Vereine:** Schützenverein (Schützen) und Musikverein (Musikanten)
- **Räume:** Sportraum mit Schießständen (Schützen, 25 Personen), Saal mit Bühne (Musikanten, 80), Bar und Küche (gemeinsam genutzt, 40)
- **Termine:** Übungsschießen jeden Dienstag 19–22 Uhr und Probe jeden Freitag 18–22 Uhr (Titel öffentlich), Geburtstagsfeier eines Gastes in der Bar (Donnerstag), Vereinsfest der Musikanten im ganzen Haus (Samstag), Generalversammlung der Schützen (Montag in einer Woche, Titel nicht öffentlich)
- **Für die Freigaben:** ein Spieleabend in der Bar (Schützen haben schon zugestimmt, Musikanten noch nicht), eine Registerprobe im Saal und eine offene Gast-Anfrage fürs ganze Haus
- **Seiten:** Startseite, Raum- und Vereinsseiten mit Platzhalterbildern sowie die Seite „Anfahrt“

Zugänge (Passwort jeweils `password`, auf einem Server `DEMO_PASSWORD` – siehe *Demo-Daten auf dem Server*):

| E-Mail | Person | Rolle |
|---|---|---|
| `as@raumteiler.test` | Anna Schütz | Admin, Schützen |
| `gs@raumteiler.test` | Georg Schmitz | Genehmiger, Schützen |
| `ms@raumteiler.test` | Miriam Schulz | Mitglied, Schützen |
| `am@raumteiler.test` | Anton Muski | Admin, Musikanten |
| `gm@raumteiler.test` | Gerda Munz | Genehmigerin, Musikanten |
| `mm@raumteiler.test` | Manfred Mukke | Mitglied, Musikanten |

Lokal werden E-Mails nicht verschickt, sondern in `storage/logs/laravel.log` geschrieben (z. B. Links zum Zurücksetzen von Passwörtern oder Einladungen).

Tests: `php artisan test`

## Installation und Betrieb

Es gibt zwei Wege: mit dem **Installer** auf normalem Webspace (siehe unten) oder von Hand auf einem **Server mit SSH**.

### Server mit SSH

Gebraucht werden PHP ≥ 8.2 (mit `gd`, `intl`, `pdo_mysql`, `sodium`) und MySQL oder MariaDB, zum Bauen außerdem Composer und Node.js.

1. Quellcode einer Version holen, dann `composer install --no-dev --optimize-autoloader`, `npm ci` und `npm run build`.
2. `.env` nach der Vorlage `.env.example` (Abschnitt „Produktion“) anlegen und `php artisan key:generate` ausführen.
3. `php artisan migrate --force`, `php artisan storage:link` und `php artisan optimize` ausführen.
4. Den Webordner der Domain auf `public/` zeigen lassen. `.env` und der übrige Code dürfen nicht über das Web erreichbar sein.
5. Ersten Admin anlegen: `php artisan raumteiler:admin name@verein.de --name="Dein Name"`
6. Cronjob für die nächtlichen Aufräumarbeiten: `* * * * * php /pfad/zu/raumteiler/artisan schedule:run > /dev/null 2>&1`

Steht ein Proxy vor dem Webserver, `TRUSTED_PROXIES` setzen, sonst leer lassen. Für Bilder sollte PHP Uploads bis 16 MB erlauben (`upload_max_filesize`, `post_max_size`).

Passwort vergessen und E-Mail funktioniert nicht? `php artisan raumteiler:password name@verein.de`

### Suchmaschinen

Standardmäßig schickt die App bei jeder Seite `X-Robots-Tag: noindex, nofollow` – eine Demo- oder Testinstallation landet so nicht bei Google & Co. Für den echten Betrieb `SEARCH_INDEXING=true` in der `.env` setzen (danach `php artisan config:cache`): Dann dürfen Startseite, Raum-, Vereins- und eigene Seiten, Anfrageformular, Impressum und Datenschutz in die Suche; Login, Adminbereich und alle internen Seiten bleiben immer `noindex`. Die `robots.txt` bleibt bewusst offen, damit Crawler das `noindex` überhaupt lesen können.

### Demo-Daten auf dem Server (optional)

Für Termine, Räume, Vereine und Benutzer genügt *Einstellungen → Demo-Daten*. Der folgende Weg legt zusätzlich Seiten und Einstellungen an und ist für eine leere Installation gedacht.

Zum Ausprobieren kannst du die Demo-Daten (Vereine, Räume, Personen, Termine) auch online laden. Online brauchen die Demo-Konten ein eigenes Passwort – ohne `DEMO_PASSWORD` in der `.env` bricht der Seeder ab:

```bash
nano .env                       # Zeile DEMO_PASSWORD=… ergänzen
php artisan config:cache        # .env-Änderung übernehmen
php artisan db:seed --force
```

Der Seeder ergänzt Daten und löscht nichts – eigene Vereine oder Räume gäbe es danach doppelt. Es werden keine E-Mails verschickt.

### Neue Version veröffentlichen

1. Nummer in `VERSION` erhöhen und einen Abschnitt dafür in `CHANGELOG.md` und `NEWS.md` anlegen, committen und pushen.
2. Tag mit derselben Nummer pushen, z. B. `git tag v1.3.0 && git push origin v1.3.0`.

GitHub prüft die Nummer, testet, baut das Paket und legt das Release mit dem Text aus dem Änderungsprotokoll an. Schlagen die Tests fehl, entsteht kein Release.

Nummern: letzte Stelle für Fehlerbehebungen, mittlere für neue Funktionen, erste für Änderungen, bei denen Betreiber etwas anpassen müssen. Angemeldete sehen die Version unter *Über Raumteiler* (`/ueber`).

### Webhoster ohne SSH: der Installer

Für Nutzer:
1. Bei einem Release auf GitHub die `installer.php` herunterladen und per FTP in den leeren Webordner der Domain laden.
2. `https://<domain>/installer.php` öffnen und dem Assistenten folgen. Er lädt und entpackt die App selbst. Darf der Server nichts herunterladen, das ZIP des Releases neben die `installer.php` legen.

Gebraucht werden PHP ≥ 8.2, eine leere Datenbank (MySQL ≥ 5.7 oder MariaDB ≥ 10.3) und eine eigene Domain oder Subdomain, kein Unterordner. Ein Cronjob ist nicht nötig: Die nächtlichen Aufgaben laufen beim ersten Besuch des Tages (`DAILY_TASKS_ON_VISIT=true`). Am Ende löscht sich der Installer selbst.

Für Entwickler:
- `installer/installer.php` ist die Vorlage, `deploy/package.sh` baut daraus unter `dist/` das Paket samt passender `installer.php` (vorher `npm ci`; neue Dateien müssen in Git vorgemerkt sein). Beides hängt an jedem Release.
- Den Ordneraufbau beschreibt `app/Installation/Webspace.php`: Er kommt ohne Symlinks aus und trennt Code und Daten, damit Updates nur den Code tauschen.
- `tests/webspace/test.sh` spielt den Installer mit Docker auf zwei nachgebauten Webspaces durch, danach ein gutes und drei absichtlich kaputte Updates (`variants.sh`). Mit `ONLY_START=1` starten nur die Webspaces, um den Installer selbst im Browser zu bedienen.

### Updates per Klick (nur Webhoster)

Mit dem Installer eingerichtete Installationen suchen einmal am Tag nach einer neuen Version. Admins sehen sie unter *Verwaltung → Updates* samt Neuigkeiten und installieren sie dort. Darf der Server nichts herunterladen, lassen sich ZIP und `update.json` des Releases hochladen.

Der Updater sichert die Datenbank, entpackt die neue Version, aktualisiert die Datenbank und schaltet erst dann um. Klappt etwas nicht, stellt er Code und Datenbank wieder her. Sicherungen liegen unter `shared/backups/` (höchstens drei, höchstens 30 Tage), Meldungen in `shared/storage/logs/update.log`.

**Einmalig vor dem ersten Release einrichten:** Die App nimmt nur signierte Updates an.
1. `php deploy/sign.php key` erzeugt ein Schlüsselpaar.
2. Den öffentlichen Schlüssel in `config/updates.php` als Standardwert von `public_key` eintragen und committen.
3. Den privaten Schlüssel auf GitHub als Secret `UPDATE_SIGNING_KEY` anlegen und im Passwort-Manager sichern. **Geht er verloren, können bestehende Installationen keine Updates mehr per Klick bekommen.**

**Update-Adresse:** Installationen fragen die Adresse aus `config/updates.php` an. Sie leitet zu den Releases auf GitHub weiter und muss dauerhaft erreichbar bleiben. Wer Raumteiler verändert weitergibt, trägt dort eine eigene Adresse und einen eigenen Schlüssel ein.

Jede Version braucht neben `CHANGELOG.md` einen Abschnitt in `NEWS.md`: die Neuigkeiten für Admins, auf Deutsch und in Du-Form.

## Social Login einrichten (optional)

Ein Dienst erscheint nur, wenn seine `*_CLIENT_ID` in der `.env` gesetzt ist. Callback-URL jeweils `https://<domain>/auth/<dienst>/callback`.

- **Google:** Google Cloud Console → OAuth-Client „Webanwendung“ → `GOOGLE_CLIENT_ID/SECRET`.
- **Microsoft:** Entra ID → App-Registrierung → `MICROSOFT_CLIENT_ID/SECRET`, `MICROSOFT_TENANT=common`.
- **Apple:** Apple Developer Program (kostenpflichtig) → Services ID + Key (.p8) → `APPLE_CLIENT_ID` (Services ID), `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` (absoluter Pfad zur .p8-Datei, außerhalb von `public/`).

Neue Konten entstehen nur per **Einladung**. Auf der Einladungsseite wählt man den Anmeldeweg: **Passkey** (empfohlen), **Apple/Google** oder **Passwort** – ein Passwort ist also nicht nötig. Bei Apple/Google bleibt die Einladungsadresse die E-Mail des Kontos, auch wenn der Anbieter eine andere liefert (z. B. „E-Mail-Adresse verbergen“). Weitere Wege lassen sich jederzeit unter *Einstellungen → Sicherheit* verknüpfen; bei Google und Apple wird eine bestätigte, identische E-Mail-Adresse auch beim Login automatisch zugeordnet.

**Anmeldewege verwalten:** Unter *Einstellungen → Sicherheit & Passkeys* stehen Passwort, Passkeys und verknüpfte Konten zusammen. Die Seite bestätigt man per Passwort, Passkey oder neuer Anmeldung über Apple/Google. Ein Passwort lässt sich dort festlegen, ändern oder – wenn noch ein anderer Weg bleibt – entfernen. Der **letzte Anmeldeweg** lässt sich nie löschen (Passwort, letzter Passkey oder letzte Verknüpfung); Verknüpfungen zu nicht eingerichteten Anbietern zählen dabei nicht. *Konto löschen* bestätigt man mit dem Passwort; ohne Passwort nach der Sicherheitsabfrage durch Eintippen von „LÖSCHEN“ (auch „LOESCHEN“/„LOSCHEN“). Notausgang bei verlorenem Gerät: „Passwort vergessen?“ auf der Anmeldeseite – darüber lässt sich auch nach dem Entfernen jederzeit wieder ein Passwort setzen.

## Sicherheit & Datenschutz

- Keine Selbstregistrierung; Einladungs-Tokens werden nur gehasht gespeichert und sind 7 Tage gültig.
- Passwort-Hashing (bcrypt), Rate-Limits für Login, Passwort-Reset, Einladungen und Anfrageformular.
- Content-Security-Policy mit Nonces, `X-Frame-Options: DENY`, HSTS (bei HTTPS), verschlüsselte Sessions.
- Spam-Schutz ohne Drittanbieter (Honeypot + Mindestausfüllzeit + Rate-Limit), keine externen CDNs/Fonts.
- Öffentliche Endpunkte liefern keine Namen, Kontaktdaten oder IDs.
- Gesperrte Benutzer werden sofort abgemeldet; es bleibt immer mindestens ein aktiver Admin.
- Automatische Anonymisierung von Gastdaten nach einstellbarer Frist, Protokoll wird nach 2 Jahren gelöscht.

## Lizenz

Copyright © 2026 Michael Schnuerer

Raumteiler ist freie Software unter der [GNU Affero General Public License](LICENSE), Version 3 oder (nach deiner Wahl) jeder späteren Version (`AGPL-3.0-or-later`). Du darfst die App nutzen, verändern und weitergeben. Gibst du sie weiter oder bietest du eine veränderte Version über das Internet an, musst du den Nutzern auch deren Quellcode unter derselben Lizenz anbieten. Die Seite „Über Raumteiler“ verlinkt ihn; die Adresse einer veränderten Version trägst du als `SOURCE_URL` in die `.env` ein. Raumteiler kommt ohne jede Gewährleistung.

Die Lizenzen der enthaltenen Pakete zeigt die Seite „Über Raumteiler“ (`/ueber`).
