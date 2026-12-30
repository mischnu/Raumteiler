<?php

namespace App\Installation;

use App\Support\About;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Looks for new versions and hands over to the Updater, which runs without the app.
 *
 * update.json: {"manifest": "<json>", "signature": "<base64>"}. The manifest has version, url, size and
 * sha256 of the package, its requirements (php, extensions) and the news by version.
 */
class Updates
{
    private const CACHE = 'updates';

    public function __construct(private ?Webspace $webspace) {}

    /** Other installations, e.g. those deployed by SSH, are not updated by the app. */
    public function supported(): bool
    {
        return $this->webspace !== null;
    }

    /** @return array{checked_at: string|null, error: string|null, manifest: array<string, mixed>|null} */
    public function status(): array
    {
        return Cache::get(self::CACHE) ?? ['checked_at' => null, 'error' => null, 'manifest' => null];
    }

    /** @return array<string, mixed>|null manifest of a newer version */
    public function available(): ?array
    {
        $manifest = $this->status()['manifest'];

        return $this->supported() && $manifest && $this->isNewer($manifest) ? $manifest : null;
    }

    /** Asks for the latest version. A failure keeps what is already known. */
    public function check(): void
    {
        $status = $this->status();
        try {
            $response = Http::timeout(10)->withUserAgent('Raumteiler')->get(config('updates.url'))->throw();
            $status = ['manifest' => $this->verify($response->body()), 'error' => null];
        } catch (UpdateProblem $e) {
            $status['error'] = $e->getMessage();
        } catch (Throwable $e) {
            $status['error'] = 'Die Update-Adresse ist gerade nicht erreichbar.';
        }
        Cache::forever(self::CACHE, [...$status, 'checked_at' => now()->toIso8601String()]);
    }

    /** @return array<string, mixed> */
    public function verify(string $signed): array
    {
        $key = base64_decode((string) config('updates.public_key'), true);
        if (! $key || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new UpdateProblem('In dieser Version ist kein Schlüssel für Updates hinterlegt.');
        }
        $data = json_decode($signed, true);
        $signature = is_string($data['signature'] ?? null) ? base64_decode($data['signature'], true) : false;
        if (! $signature || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! is_string($data['manifest'] ?? null)
            || ! sodium_crypto_sign_verify_detached($signature, $data['manifest'], $key)) {
            throw new UpdateProblem('Die Signatur des Updates ist ungültig.');
        }

        return json_decode($data['manifest'], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * News of all versions since the installed one, latest first.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<array{version: string, items: list<string>}>
     */
    public function news(array $manifest): array
    {
        return collect($manifest['news'] ?? [])
            ->filter(fn ($items, $version) => version_compare($version, About::version(), '>') && version_compare($version, $manifest['version'], '<='))
            ->map(fn ($items, $version) => ['version' => (string) $version, 'items' => $items])
            ->sort(fn ($a, $b) => version_compare($b['version'], $a['version']))
            ->values()->all();
    }

    /**
     * What speaks against installing this version here.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    public function problems(array $manifest): array
    {
        $problems = [];
        if (version_compare(PHP_VERSION, $manifest['php'], '<')) {
            $problems[] = "Diese Version braucht mindestens PHP {$manifest['php']}, bei dir läuft ".PHP_VERSION.'. Stell es in der Verwaltung deines Hosters um.';
        }
        if ($missing = array_filter($manifest['extensions'], fn (string $name) => ! extension_loaded($name))) {
            $problems[] = 'Es fehlen PHP-Erweiterungen: '.implode(', ', $missing).'. Aktiviere sie bei deinem Hoster.';
        }

        return $problems;
    }

    /** An update that has been started and is not finished yet */
    public function running(): bool
    {
        return $this->webspace !== null && is_file(Updater::stateFile($this->webspace->home));
    }

    /**
     * Prepares the Updater and returns the value of its cookie.
     *
     * @param  array<string, mixed>  $manifest  verified
     * @param  string|null  $package  uploaded ZIP, null = download it
     */
    public function start(array $manifest, ?string $package = null): string
    {
        $space = $this->webspace ?? throw new RuntimeException('Not supported');
        if (! $this->isNewer($manifest)) {
            throw new UpdateProblem("Version {$manifest['version']} ist nicht neuer als die installierte.");
        }
        if ($problems = $this->problems($manifest)) {
            throw new UpdateProblem(implode(' ', $problems));
        }
        if ($package !== null) {
            if (! hash_equals($manifest['sha256'], (string) hash_file('sha256', $package))) {
                throw new UpdateProblem('Das ZIP ist unvollständig oder gehört zu einer anderen Version.');
            }
            if (! copy($package, "{$space->home}/releases/.package.zip")) {
                throw new UpdateProblem('Das ZIP konnte nicht gespeichert werden. Ist noch genug Speicherplatz frei?');
            }
        }

        return Updater::prepare($space, $space->current() ?? About::version(), $manifest, Str::upper(Str::random(16)));
    }

    /** Backups contain personal data, so they must not outlive the retention periods for long. */
    public function pruneBackups(): void
    {
        foreach ($this->webspace ? glob("{$this->webspace->home}/shared/backups/*") ?: [] : [] as $file) {
            if (filemtime($file) < Carbon::now()->subDays(30)->getTimestamp()) {
                unlink($file);
            }
        }
    }

    /** @param  array<string, mixed>  $manifest */
    private function isNewer(array $manifest): bool
    {
        return version_compare($manifest['version'], About::version(), '>');
    }
}
