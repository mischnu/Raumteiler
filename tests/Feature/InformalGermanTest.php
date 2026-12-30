<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Raumteiler duzt ihre Nutzer. Die App läuft mit „de-informal“ (du-Texte) und
 * fällt für alles Übrige auf „de“ (laravel-lang, Sie-Form) zurück.
 *
 * Schlägt dieser Test nach `php artisan lang:update` fehl, sind gesiezte Texte
 * dazugekommen: die genannten Schlüssel in du-Form in lang/de-informal(.json) ergänzen.
 */
class InformalGermanTest extends TestCase
{
    private const FORMAL = '/\b(Sie|Ihre?|Ihren|Ihrem|Ihrer|Ihres|Ihnen)\b/u';

    public function test_app_uses_informal_locale_with_german_fallback(): void
    {
        $this->assertSame('de-informal', app()->getLocale());
        $this->assertSame('de', config('app.fallback_locale'));
    }

    public function test_no_translation_uses_formal_address(): void
    {
        $formal = [];

        $json = json_decode(file_get_contents(lang_path('de.json')), true);
        foreach (array_keys($json) as $key) {
            $text = __($key);
            if (is_string($text) && preg_match(self::FORMAL, $text)) {
                $formal[] = "de.json: {$key} → {$text}";
            }
        }

        foreach (glob(lang_path('de/*.php')) as $file) {
            $group = basename($file, '.php');
            foreach (array_keys(Arr::dot(require $file)) as $key) {
                $text = __("{$group}.{$key}");
                if (is_string($text) && preg_match(self::FORMAL, $text)) {
                    $formal[] = "{$group}.{$key} → {$text}";
                }
            }
        }

        $this->assertSame([], $formal, "Gesiezte Übersetzungen gefunden – bitte in lang/de-informal ergänzen:\n".implode("\n", $formal));
    }

    public function test_json_texts_fall_back_to_german_instead_of_english(): void
    {
        $json = json_decode(file_get_contents(lang_path('de.json')), true);
        $english = [];
        foreach ($json as $key => $german) {
            if (__($key) !== (json_decode(file_get_contents(lang_path('de-informal.json')), true)[$key] ?? $german)) {
                $english[] = $key;
            }
        }

        $this->assertSame([], $english, 'Diese Texte werden nicht deutsch angezeigt: '.implode(', ', array_slice($english, 0, 10)));
        $this->assertSame('Alle Rechte vorbehalten.', __('All rights reserved.'));
    }

    public function test_informal_layer_overrides_package_texts(): void
    {
        $this->assertSame('Viele Grüße', __('Regards,'));
        $this->assertSame('Bitte warte kurz, bevor du es erneut versuchst.', __('passwords.throttled'));
        $this->assertStringContainsString('wähle', __('validation.password.uncompromised', ['attribute' => 'Passwort']));
        // Nicht überschriebene Texte kommen weiter aus „de“
        $this->assertSame((require lang_path('de/passwords.php'))['reset'], __('passwords.reset'));
        $this->assertStringContainsString('muss', __('validation.required', ['attribute' => 'Name']));
    }
}
