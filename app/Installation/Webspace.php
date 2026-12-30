<?php

namespace App\Installation;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Folder layout on web hosts without SSH and symlinks:
 *
 *   <home>/current              text file with the active version, e.g. "1.3.0"
 *   <home>/artisan              stable entry point for cron jobs
 *   <home>/releases/<version>/  code of each version, replaced as a whole
 *   <home>/shared/.env          kept on every update
 *   <home>/shared/storage/      kept on every update (logs, cache, sessions)
 *   <web folder>/index.php      starts the active version
 *   <web folder>/build/         copy of the built frontend
 *   <web folder>/storage/       uploaded images, kept on every update
 *
 * <home> should be outside the web folder. If that is not possible, it may be inside and is
 * blocked by .htaccess.
 *
 * Plain PHP without Laravel or Composer: the installer uses this class before the app can start.
 */
final class Webspace
{
    private const LAYOUT = 'shared/webspace.json';

    public const UPDATER = 'raumteiler-update.php';

    private const MARKER = 'Raumteiler';

    /** Never copied to the web folder: entry point and .htaccess are written separately. */
    private const NOT_PUBLISHED = ['index.php', '.htaccess', 'storage', 'hot'];

    private function __construct(public readonly string $home, public readonly string $webRoot) {}

    /** Create the folders and entry points. Existing data is kept. */
    public static function create(string $home, string $webRoot): self
    {
        foreach (['releases', 'shared/storage/app/private', 'shared/storage/framework/cache/data',
            'shared/storage/framework/sessions', 'shared/storage/framework/views', 'shared/storage/logs'] as $dir) {
            self::makeDirectory("{$home}/{$dir}");
        }
        self::makeDirectory("{$webRoot}/storage");

        $space = new self(self::real($home), self::real($webRoot));
        if ($space->home === $space->webRoot || str_starts_with($space->webRoot.'/', $space->home.'/')) {
            throw new InvalidArgumentException('The web folder must not be inside the app folder.');
        }

        $index = "{$space->webRoot}/index.php";
        if (is_file($index) && ! str_contains((string) file_get_contents($index), self::MARKER)) {
            throw new RuntimeException("{$index} belongs to another website.");
        }

        self::write("{$space->home}/.htaccess", self::denyAll());
        self::write("{$space->home}/".self::LAYOUT, json_encode(
            ['public' => self::relative($space->home, $space->webRoot)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        )."\n");
        self::write("{$space->home}/artisan", $space->artisan());
        self::write($index, $space->index());

        return $space;
    }

    /** The layout a release is part of, null for any other kind of installation. */
    public static function ofRelease(string $basePath): ?self
    {
        $home = dirname($basePath, 2);
        $file = "{$home}/".self::LAYOUT;
        if (basename(dirname($basePath)) !== 'releases' || ! is_file($file)) {
            return null;
        }
        $layout = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return new self($home, self::real("{$home}/{$layout['public']}"));
    }

    public function envPath(): string
    {
        return "{$this->home}/shared";
    }

    public function storagePath(): string
    {
        return "{$this->home}/shared/storage";
    }

    public function releasePath(string $version): string
    {
        // The version ends up in a path, so nothing but a version number is allowed
        if (! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/D', $version)) {
            throw new InvalidArgumentException("Invalid version: {$version}");
        }

        return "{$this->home}/releases/{$version}";
    }

    public function current(): ?string
    {
        $file = "{$this->home}/current";

        return is_file($file) ? trim((string) file_get_contents($file)) : null;
    }

    /** @return list<string> installed versions, oldest first */
    public function versions(): array
    {
        $versions = array_map('basename', glob("{$this->home}/releases/*", GLOB_ONLYDIR) ?: []);
        usort($versions, 'version_compare');

        return $versions;
    }

    /**
     * Switch to an unpacked version, also used to go back to an older one. Assets are copied first;
     * their names contain a hash, so the version still running is not affected.
     */
    public function activate(string $version): void
    {
        $release = $this->releasePath($version);
        if (! is_file("{$release}/vendor/autoload.php") || ! is_file("{$release}/public/build/manifest.json")) {
            throw new RuntimeException("Version {$version} is incomplete.");
        }

        $files = self::publicFiles($release);
        // The manifest names the assets, so it has to come last
        usort($files, fn (string $a, string $b) => ($a === 'build/manifest.json') <=> ($b === 'build/manifest.json'));
        foreach ($files as $file) {
            self::makeDirectory(dirname("{$this->webRoot}/{$file}"));
            self::write("{$this->webRoot}/{$file}", (string) file_get_contents("{$release}/public/{$file}"));
        }
        $this->updateHtaccess((string) file_get_contents("{$release}/public/.htaccess"));

        self::write("{$this->home}/current", $version."\n");
    }

    /** Remove a version that is not in use, also one that has only been unpacked halfway. */
    public function delete(string $version): void
    {
        if ($version === $this->current()) {
            throw new RuntimeException("Version {$version} is in use.");
        }
        $release = $this->releasePath($version);
        foreach ([$release, dirname($release)."/.unpack-{$version}"] as $dir) {
            if (is_dir($dir)) {
                self::deleteDirectory($dir);
            }
        }
    }

    /** Page in the web folder that installs an update, run by the version that is installed now. */
    public function publishUpdater(string $version): void
    {
        $home = self::relative($this->webRoot, $this->home);
        $updater = "/{$home}/releases/{$version}/installer/updater.php";
        self::write($this->webRoot.'/'.self::UPDATER, <<<PHP
        <?php

        // Raumteiler: installs an update and is deleted afterwards.
        \$home = __DIR__.'/{$home}';
        require __DIR__.'{$updater}';

        PHP);
    }

    public function removeUpdater(): void
    {
        @unlink($this->webRoot.'/'.self::UPDATER);
    }

    /** Delete old versions and their assets. The active version always stays. */
    public function prune(int $keep = 2): void
    {
        $current = $this->current();
        $old = array_values(array_filter($this->versions(), fn (string $v) => $v !== $current));
        foreach (array_slice($old, 0, max(0, count($old) - max(0, $keep - 1))) as $version) {
            self::deleteDirectory($this->releasePath($version));
        }

        $used = [];
        foreach ($this->versions() as $version) {
            $used += array_flip(self::publicFiles($this->releasePath($version)));
        }
        foreach (self::files("{$this->webRoot}/build") as $file) {
            if (! isset($used["build/{$file}"])) {
                unlink("{$this->webRoot}/build/{$file}");
            }
        }
    }

    /** Only replaces our own block: some hosts keep settings such as the PHP version in this file. */
    private function updateHtaccess(string $rules): void
    {
        $file = "{$this->webRoot}/.htaccess";
        $begin = '# BEGIN '.self::MARKER;
        $end = '# END '.self::MARKER;
        $existing = is_file($file) ? (string) file_get_contents($file) : '';
        $others = preg_replace('/^'.preg_quote($begin, '/').'$.*?^'.preg_quote($end, '/').'$\R*/ms', '', $existing);
        if ($others === null) {
            throw new RuntimeException("{$file} could not be read.");
        }

        // Hosts often place an index.html in new web folders, which would win over index.php
        $block = "{$begin}\nDirectoryIndex index.php\n\n".trim($rules)."\n{$end}\n";
        self::write($file, $block.(trim($others) === '' ? '' : "\n".ltrim($others)));
    }

    private function index(): string
    {
        $home = self::relative($this->webRoot, $this->home);

        return <<<PHP
        <?php

        // Raumteiler: starts the active version. Written by the installer, please don't edit.
        \$home = __DIR__.'/{$home}';

        if (is_file(\$maintenance = \$home.'/shared/storage/framework/maintenance.php')) {
            require \$maintenance;
        }

        if (! is_file(\$home.'/current')) {
            http_response_code(503);
            exit('Raumteiler wird gerade eingerichtet.');
        }

        require \$home.'/releases/'.trim((string) file_get_contents(\$home.'/current')).'/public/index.php';

        PHP;
    }

    private function artisan(): string
    {
        return <<<'PHP'
        <?php

        // Raumteiler: runs commands of the active version, e.g. for cron jobs. Please don't edit.
        if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi') {
            exit(1);
        }

        require __DIR__.'/releases/'.trim((string) file_get_contents(__DIR__.'/current')).'/artisan';

        PHP;
    }

    private static function denyAll(): string
    {
        return <<<'HTACCESS'
        # Nothing in this folder may be opened in a browser
        <IfModule mod_authz_core.c>
            Require all denied
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>

        HTACCESS;
    }

    /** @return list<string> */
    private static function publicFiles(string $release): array
    {
        return array_values(array_filter(
            self::files("{$release}/public"),
            fn (string $file) => ! in_array(explode('/', $file)[0], self::NOT_PUBLISHED, true),
        ));
    }

    /** @return list<string> paths relative to $dir */
    private static function files(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
        }

        return $files;
    }

    private static function relative(string $from, string $to): string
    {
        $from = explode('/', trim($from, '/'));
        $to = explode('/', trim($to, '/'));
        while ($from && $to && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return implode('/', [...array_fill(0, count($from), '..'), ...$to]);
    }

    private static function real(string $path): string
    {
        return realpath($path) ?: throw new RuntimeException("{$path} does not exist.");
    }

    private static function makeDirectory(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("{$dir} could not be created.");
        }
    }

    /** Replace the file in one step, so that no request ever sees half of it. */
    private static function write(string $file, string $content): void
    {
        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($temporary, $content) !== strlen($content) || ! @rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException("{$file} could not be written.");
        }
    }

    private static function deleteDirectory(string $dir): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
