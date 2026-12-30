# de-informal – Raumteiler duzt seine Nutzer

Die App läuft mit der Sprache `de-informal` und der Ausweichsprache `de`
(`APP_LOCALE=de-informal`, `APP_FALLBACK_LOCALE=de`).

- `lang/de` und `lang/de.json` gehören dem Paket laravel-lang und dürfen mit
  `php artisan lang:update` aktualisiert werden (Sie-Form).
- Hier in `lang/de-informal/` und `lang/de-informal.json` stehen nur die Texte,
  die in der du-Form abweichen. Sie haben immer Vorrang; alles andere kommt aus `de`.
- Der Test `InformalGermanTest` meldet gesiezte Texte, die nach einem Update neu
  dazugekommen sind. Diese hier in du-Form ergänzen.
