<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Version of the app and licenses of the packages it is built with. */
class About
{
    /** Version number from the VERSION file, e.g. "1.3.0". */
    public static function version(): string
    {
        return self::read(base_path('VERSION')) ?? '?';
    }

    /** Short commit of the deployed build, null in local development (written by deploy.yml). */
    public static function revision(): ?string
    {
        $commit = self::read(base_path('REVISION'));

        return $commit ? substr($commit, 0, 7) : null;
    }

    /**
     * Written by the frontend build (vite/licenses.ts), so empty before the first build.
     *
     * @return Collection<int, array{name: string, kind: string, license: string, url: string|null, text: string}>
     */
    public static function packages(): Collection
    {
        return collect(json_decode(self::read(config('app.licenses_file')) ?? '[]', true));
    }

    private static function read(string $file): ?string
    {
        return is_file($file) ? trim((string) file_get_contents($file)) : null;
    }
}
