<?php

namespace App\Installation;

use Dotenv\Dotenv;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Installs an update step by step, one short request each (installer/updater.php).
 *
 * This is always the class of the old version, and it runs without Laravel: the way back has to work even if the
 * new version doesn't start at all. Old and new code are never loaded in the same request, therefore other
 * classes are only loaded by the step that needs them.
 *
 *   download → unpack → backup → migrate → activate → check → done
 *                                   └──────── rollback ┴──→ failed
 *
 * Visitors keep using the old version until "backup", then they see a maintenance page.
 */
final class Updater
{
    private const TEXTS = [
        'download' => ['Das Paket wird geladen …', 5],
        'unpack' => ['Die neue Version wird entpackt …', 10],
        'backup' => ['Die Datenbank wird gesichert …', 70],
        'migrate' => ['Die Datenbank wird aktualisiert …', 80],
        'migrating' => ['Die Datenbank wird aktualisiert …', 80],
        'activate' => ['Die neue Version wird aktiviert …', 90],
        'check' => ['Die neue Version wird geprüft …', 95],
        'rollback' => ['Die alte Version wird wiederhergestellt …', 50],
        'done' => ['Fertig', 100],
        'failed' => ['Das Update hat nicht geklappt', 100],
    ];

    /** @param  array<string, mixed>  $state */
    private function __construct(private readonly string $home, private array $state) {}

    public static function stateFile(string $home): string
    {
        return "{$home}/shared/update.json";
    }

    /**
     * Called by the app: writes down what to do and opens the page that does it.
     *
     * @param  array<string, mixed>  $manifest
     * @return string value of the cookie
     */
    public static function prepare(Webspace $space, string $from, array $manifest, string $code): string
    {
        $space->releasePath($manifest['version']); // refuses anything but a version number
        $updater = new self($space->home, [
            'code' => $code, 'step' => 'download', 'from' => $from, 'to' => $manifest['version'],
            'url' => $manifest['url'], 'sha256' => $manifest['sha256'], 'position' => 0, 'backup' => null, 'error' => null,
        ]);
        $updater->save();
        $space->publishUpdater($from);

        return $updater->token();
    }

    public static function load(string $home): ?self
    {
        $state = json_decode((string) @file_get_contents(self::stateFile($home)), true);

        return is_array($state) ? new self($home, $state) : null;
    }

    public function token(): string
    {
        return hash_hmac('sha256', 'raumteiler-update', $this->state['code']);
    }

    public function isCode(string $code): bool
    {
        return hash_equals($this->state['code'], strtoupper(trim($code)));
    }

    /** @return array{step: string, text: string, percent: int, from: string, to: string, error: string|null} */
    public function status(): array
    {
        [$text, $percent] = self::TEXTS[$this->state['step']];
        if ($this->state['step'] === 'unpack') {
            $percent += (int) (60 * ($this->state['progress'] ?? 0));
        }

        return ['step' => $this->state['step'], 'text' => $text, 'percent' => $percent,
            'from' => $this->state['from'], 'to' => $this->state['to'], 'error' => $this->state['error']];
    }

    /**
     * Does the next bit of work.
     *
     * @param  bool|null  $works  answer of the browser for the step "check"
     */
    public function run(?bool $works = null): void
    {
        $step = $this->state['step'];
        try {
            match ($step) {
                'download' => $this->download(),
                'unpack' => $this->unpack(),
                'backup' => $this->backup(),
                'migrate' => $this->migrate(),
                // A former request died in the middle of it, e.g. by a fatal error or a time limit
                'migrating' => throw new RuntimeException('Die Aktualisierung der Datenbank wurde abgebrochen.'),
                'activate' => $this->activate(),
                'check' => $works === null ? null : $this->finish($works),
                'rollback' => $this->rollback(),
                default => null,
            };
        } catch (Throwable $e) {
            $this->log("{$step}: {$e->getMessage()}");
            if ($step === 'rollback') {
                // Stays in this step, so it can be tried again
                throw new RuntimeException("{$e->getMessage()} – Die Sicherung der Datenbank liegt hier: {$this->state['backup']}");
            }
            $this->state['error'] ??= $e->getMessage();
            // Nothing has been changed before the backup
            $this->next(in_array($step, ['download', 'unpack'], true) ? 'failed' : 'rollback');
            if ($this->state['step'] === 'failed') {
                $this->removeNewVersion();
            }
        }
    }

    /** The result has been shown, so nothing is needed any more. */
    public function close(): void
    {
        if (! in_array($this->state['step'], ['done', 'failed'], true)) {
            return;
        }
        $this->webspace($this->state['step'] === 'done' ? 'to' : 'from')->removeUpdater();
        @unlink("{$this->home}/releases/.package.zip");
        @unlink(self::stateFile($this->home));
    }

    private function download(): void
    {
        $file = "{$this->home}/releases/.package.zip";
        // Uploaded by the admin
        if (is_file($file) && hash_equals($this->state['sha256'], (string) hash_file('sha256', $file))) {
            $this->next('unpack');

            return;
        }

        $ok = false;
        if (function_exists('curl_init')) {
            $out = fopen($file, 'wb');
            $curl = curl_init($this->state['url']);
            curl_setopt_array($curl, [
                CURLOPT_FILE => $out, CURLOPT_FOLLOWLOCATION => true, CURLOPT_FAILONERROR => true,
                CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 240, CURLOPT_USERAGENT => 'Raumteiler',
            ]);
            $ok = curl_exec($curl);
            unset($curl);
            fclose($out);
        } elseif (ini_get('allow_url_fopen')) {
            $ok = @copy($this->state['url'], $file);
        }
        if (! $ok || ! hash_equals($this->state['sha256'], (string) hash_file('sha256', $file))) {
            @unlink($file);
            throw new RuntimeException('Der Server konnte das Paket nicht vollständig herunterladen. Du kannst das Update stattdessen selbst hochladen.');
        }
        $this->next('unpack');
    }

    private function unpack(): void
    {
        $temporary = "{$this->home}/releases/.unpack-{$this->state['to']}";
        $target = "{$this->home}/releases/{$this->state['to']}";
        $zip = new ZipArchive;
        if ($zip->open("{$this->home}/releases/.package.zip") !== true) {
            throw new RuntimeException('Das Paket lässt sich nicht öffnen.');
        }
        $total = $zip->numFiles;
        $position = $this->state['position'];
        $end = microtime(true) + 5;
        while ($position < $total && microtime(true) < $end) {
            $names = [];
            for ($i = $position; $i < min($position + 100, $total); $i++) {
                $names[] = $zip->getNameIndex($i);
            }
            if (! @$zip->extractTo($temporary, $names)) {
                throw new RuntimeException('Beim Entpacken konnte nicht alles gespeichert werden. Ist noch genug Speicherplatz frei?');
            }
            $position += count($names);
        }
        $zip->close();
        $this->state['position'] = $position;
        $this->state['progress'] = $position / max(1, $total);
        if ($position < $total) {
            $this->save();

            return;
        }

        // Left over from an earlier attempt
        if (is_dir($target)) {
            $this->webspace('from')->delete($this->state['to']);
        }
        if (! rename($temporary, $target)) {
            throw new RuntimeException("Der Ordner {$target} konnte nicht angelegt werden.");
        }
        $this->next('backup');
    }

    private function backup(): void
    {
        $this->maintenance(true);
        $dir = "{$this->home}/shared/backups";
        if (! is_dir($dir) && ! mkdir($dir, 0700)) {
            throw new RuntimeException("Der Ordner {$dir} konnte nicht angelegt werden.");
        }
        $file = "{$dir}/{$this->state['from']}-".gmdate('Ymd-His').'.sql.gz';
        $this->database()->save($file, DatabaseBackup::tablesOf($this->release('from')));
        $this->state['backup'] = $file;
        $this->next('migrate');

        $old = glob("{$dir}/*.sql.gz") ?: [];
        usort($old, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
        array_map('unlink', array_slice($old, 3));
    }

    private function migrate(): void
    {
        // Saved before, so that the next request notices if this one dies
        $this->next('migrating');
        (require $this->release('to').'/installer/migrate.php')();
        $this->next('activate');
    }

    private function activate(): void
    {
        // Of the new version, which knows best what it needs in the web folder
        $this->webspace('to')->activate($this->state['to']);
        $this->maintenance(false);
        $this->next('check');
    }

    private function finish(bool $works): void
    {
        if (! $works) {
            throw new RuntimeException('Die neue Version startet auf diesem Server nicht.');
        }
        $this->next('done');
        $this->log("updated from {$this->state['from']} to {$this->state['to']}");
        try {
            $this->webspace('to')->prune();
        } catch (Throwable $e) {
            // The update itself worked
            $this->log("clean up: {$e->getMessage()}");
        }
    }

    private function rollback(): void
    {
        $this->maintenance(true);
        if ($this->state['backup'] !== null) {
            $database = $this->database(); // also makes DatabaseBackup available
            $tables = [...DatabaseBackup::tablesOf($this->release('from')), ...DatabaseBackup::tablesOf($this->release('to'))];
            $database->restore($this->state['backup'], $tables);
        }
        $space = $this->webspace('from');
        if ($space->current() !== $this->state['from']) {
            $space->activate($this->state['from']);
        }
        $this->maintenance(false);
        $this->next('failed');
        $this->removeNewVersion();
    }

    private function removeNewVersion(): void
    {
        try {
            $this->webspace('from')->delete($this->state['to']);
        } catch (Throwable $e) {
            // Only costs space
            $this->log("clean up: {$e->getMessage()}");
        }
    }

    private function release(string $which): string
    {
        return "{$this->home}/releases/{$this->state[$which]}";
    }

    private function webspace(string $which): Webspace
    {
        if (! class_exists(Webspace::class, false)) {
            require_once $this->release($which).'/app/Installation/Webspace.php';
        }

        return Webspace::ofRelease($this->release($which)) ?? throw new RuntimeException('The folder layout is missing.');
    }

    private function database(): DatabaseBackup
    {
        // Vendor of the old version, for reading .env the same way as the app
        require_once $this->release('from').'/vendor/autoload.php';

        return DatabaseBackup::connect(Dotenv::parse((string) file_get_contents("{$this->home}/shared/.env")));
    }

    /** The index.php in the web folder looks for this file, see Webspace. */
    private function maintenance(bool $on): void
    {
        $file = "{$this->home}/shared/storage/framework/maintenance.php";
        if (! $on) {
            @unlink($file);

            return;
        }
        file_put_contents($file, <<<'PHP'
        <?php

        http_response_code(503);
        header('Retry-After: 60');
        header('Content-Type: text/html; charset=utf-8');
        exit('<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta http-equiv="refresh" content="20"><title>Raumteiler</title><body style="font:1.1rem system-ui;max-width:30rem;margin:20vh auto;padding:0 1rem"><h1>Gleich geht es weiter</h1><p>Raumteiler wird gerade aktualisiert. Diese Seite lädt sich von selbst neu.</p>');

        PHP);
    }

    private function next(string $step): void
    {
        $this->state['step'] = $step;
        $this->save();
    }

    private function save(): void
    {
        $file = self::stateFile($this->home);
        $temporary = $file.'.part';
        if (@file_put_contents($temporary, json_encode($this->state, JSON_THROW_ON_ERROR)) === false
            || ! chmod($temporary, 0600) || ! rename($temporary, $file)) {
            throw new RuntimeException("{$file} konnte nicht geschrieben werden.");
        }
    }

    private function log(string $message): void
    {
        @file_put_contents("{$this->home}/shared/storage/logs/update.log", gmdate('c')." {$message}\n", FILE_APPEND);
    }
}
