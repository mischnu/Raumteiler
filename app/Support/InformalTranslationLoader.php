<?php

namespace App\Support;

use Illuminate\Translation\FileLoader;

/**
 * Lädt Übersetzungen für eine Sprachvariante wie „de-informal“ und legt die
 * JSON-Texte der Basissprache („de“) darunter.
 *
 * Hintergrund: Laravel greift für PHP-Dateien (lang/de/*.php) automatisch auf die
 * Ausweichsprache zurück, für JSON-Texte (lang/de.json) aber nicht. Ohne diesen
 * Lader wären alle Texte, die nicht in lang/de-informal.json stehen, englisch.
 */
class InformalTranslationLoader extends FileLoader
{
    protected function loadJsonPaths($locale)
    {
        $base = str_contains($locale, '-') ? parent::loadJsonPaths(strstr($locale, '-', true)) : [];

        return array_merge($base, parent::loadJsonPaths($locale));
    }
}
