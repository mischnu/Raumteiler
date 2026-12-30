<?php

namespace App\Support;

class SocialProviders
{
    public const LABELS = [
        'apple' => 'Apple',
        'google' => 'Google',
        'microsoft' => 'Microsoft',
    ];

    /**
     * Nur Dienste mit hinterlegter Client-ID werden angeboten.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function enabled(): array
    {
        return collect(self::LABELS)
            ->filter(fn ($label, $id) => filled(config("services.{$id}.client_id")))
            ->map(fn ($label, $id) => ['id' => $id, 'name' => $label])
            ->values()
            ->all();
    }

    public static function isEnabled(string $provider): bool
    {
        return array_key_exists($provider, self::LABELS) && filled(config("services.{$provider}.client_id"));
    }
}
