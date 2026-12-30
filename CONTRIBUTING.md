# Mitentwickeln

Raumteiler besteht aus Laravel 12, Vue 3 mit Inertia und Tailwind CSS. Gebraucht werden PHP ab 8.2, Composer und Node.js.

## Starten

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
composer run dev
```

Die App läuft dann unter **http://localhost:8080**. `APP_URL` in der `.env` muss zum Port passen, sonst funktionieren Passkeys nicht. E-Mails landen lokal in `storage/logs/laravel.log`.

## Demo-Daten

`--seed` legt zwei Vereine, drei Räume, Seiten und Termine an. `php artisan migrate:fresh --seed` beginnt von vorn und **löscht dabei alle lokalen Daten**.

| E-Mail (Passwort `password`) | Rolle |
|---|---|
| `as@raumteiler.test`, `am@raumteiler.test` | Admin |
| `gs@raumteiler.test`, `gm@raumteiler.test` | Genehmiger |
| `ms@raumteiler.test`, `mm@raumteiler.test` | Mitglied |

Die ersten Adressen gehören zum Schützenverein, die zweiten zum Musikverein.

## Testen

```bash
php artisan test
vendor/bin/pint --test
npm run lint
npm run format:check
```

`tests/webspace/test.sh` spielt Installer und Updates mit Docker auf nachgebauten Webspaces durch. Mit `ONLY_START=1` starten nur die Webspaces, um den Installer im Browser zu bedienen.

## Gut zu wissen

- **Sprache:** Texte für Nutzer sind Deutsch und duzen. Eigene Texte stehen in `lang/de-informal*`, alles andere kommt aus dem Paket laravel-lang. Der Test `InformalGermanTest` meldet gesiezte Texte.
- **Installer und Updates:** Den Ordneraufbau beschreibt `app/Installation/Webspace.php`. `deploy/package.sh` baut das Paket und die passende `installer.php` in den Ordner `dist/`.
- **Veränderte Versionen weitergeben:** Trage in `config/updates.php` eine eigene Update-Adresse und einen eigenen Schlüssel ein (`php deploy/sign.php key`), in `config/app.php` die Adresse deines Quellcodes.
- **Lizenz:** Beiträge stehen wie Raumteiler unter der `AGPL-3.0-or-later`. Neue Abhängigkeiten müssen damit vereinbar sein.
