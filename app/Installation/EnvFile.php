<?php

namespace App\Installation;

use InvalidArgumentException;

/** Writes .env files. Plain PHP without Laravel, like Webspace. */
final class EnvFile
{
    /** @param  array<string, string>  $values */
    public static function render(array $values): string
    {
        $lines = ["# Raumteiler: written by the installer. Changes take effect immediately.\n"];
        foreach ($values as $key => $value) {
            if (preg_match('/[\r\n\0]/', $value)) {
                throw new InvalidArgumentException("{$key} must not contain line breaks.");
            }
            $lines[] = $key.'="'.addcslashes($value, '\\"$')."\"\n";
        }

        return implode('', $lines);
    }
}
