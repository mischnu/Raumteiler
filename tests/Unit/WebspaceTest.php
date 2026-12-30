<?php

namespace Tests\Unit;

use App\Installation\Webspace;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class WebspaceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/webspace-'.bin2hex(random_bytes(6));
        mkdir("{$this->dir}/html", recursive: true);
        $this->dir = realpath($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function homes(): array
    {
        return ['next to the web folder' => ['raumteiler'], 'inside the web folder' => ['html/raumteiler']];
    }

    #[DataProvider('homes')]
    public function test_entry_points_start_the_active_version(string $home): void
    {
        $space = $this->space($home);
        $this->release($space, '1.0.0');
        $this->release($space, '1.10.0');

        $space->activate('1.0.0');
        $this->assertSame('web 1.0.0', $this->execute("{$this->dir}/html/index.php"));

        $space->activate('1.10.0');
        $this->assertSame('web 1.10.0', $this->execute("{$this->dir}/html/index.php"));
        $this->assertSame('cli 1.10.0', $this->execute("{$space->home}/artisan"));

        $space->activate('1.0.0');
        $this->assertSame('web 1.0.0', $this->execute("{$this->dir}/html/index.php"));
        $this->assertStringContainsString('denied', file_get_contents("{$space->home}/.htaccess"));
    }

    #[DataProvider('homes')]
    public function test_a_release_finds_its_layout_even_after_moving(string $home): void
    {
        $space = $this->space($home);
        $this->release($space, '1.0.0');
        rename($this->dir, "{$this->dir}-moved");
        $this->dir .= '-moved';

        $found = Webspace::ofRelease("{$this->dir}/{$home}/releases/1.0.0");

        $this->assertSame("{$this->dir}/html", $found->webRoot);
        $this->assertSame("{$this->dir}/{$home}/shared/storage", $found->storagePath());
        $this->assertNull(Webspace::ofRelease(dirname(__DIR__, 2)));
    }

    public function test_updates_keep_data_and_settings_of_the_host(): void
    {
        file_put_contents("{$this->dir}/html/.htaccess", "AddHandler php84 .php\n");
        $space = $this->space();
        file_put_contents("{$space->home}/shared/.env", 'APP_KEY=secret');
        file_put_contents("{$this->dir}/html/storage/image.webp", 'image');

        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->release($space, $version);
            $this->space();
            $space->activate($version);
        }

        $htaccess = file_get_contents("{$this->dir}/html/.htaccess");
        $this->assertStringContainsString('AddHandler php84 .php', $htaccess);
        $this->assertStringContainsString('rules 1.1.0', $htaccess);
        $this->assertStringNotContainsString('rules 1.0.0', $htaccess);
        $this->assertSame('APP_KEY=secret', file_get_contents("{$space->home}/shared/.env"));
        $this->assertSame('image', file_get_contents("{$this->dir}/html/storage/image.webp"));
    }

    public function test_pruning_keeps_the_active_and_the_previous_version(): void
    {
        $space = $this->space();
        foreach (['1.0.0', '1.9.0', '1.10.0'] as $version) {
            $this->release($space, $version);
            $space->activate($version);
        }

        $space->prune();

        $this->assertSame(['1.9.0', '1.10.0'], $space->versions());
        $this->assertFileDoesNotExist("{$this->dir}/html/build/app-1.0.0.js");
        $this->assertFileExists("{$this->dir}/html/build/app-1.9.0.js");
        $this->assertFileExists("{$this->dir}/html/build/app-1.10.0.js");
    }

    public function test_an_incomplete_version_is_not_activated(): void
    {
        $space = $this->space();
        $this->release($space, '1.0.0');
        $space->activate('1.0.0');
        mkdir($space->releasePath('1.1.0'));

        try {
            $space->activate('1.1.0');
            $this->fail('Activated an incomplete version');
        } catch (RuntimeException) {
            $this->assertSame('1.0.0', $space->current());
        }
    }

    public function test_another_website_is_not_overwritten(): void
    {
        file_put_contents("{$this->dir}/html/index.php", '<?php // other site');

        $this->expectException(RuntimeException::class);
        $this->space();
    }

    public function test_versions_cannot_leave_the_folder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->space()->releasePath('../../html');
    }

    private function space(string $home = 'raumteiler'): Webspace
    {
        return Webspace::create("{$this->dir}/{$home}", "{$this->dir}/html");
    }

    private function release(Webspace $space, string $version): void
    {
        $dir = $space->releasePath($version);
        mkdir("{$dir}/public/build", recursive: true);
        mkdir("{$dir}/vendor");
        file_put_contents("{$dir}/vendor/autoload.php", '<?php');
        file_put_contents("{$dir}/artisan", "<?php echo 'cli {$version}';");
        file_put_contents("{$dir}/public/index.php", "<?php echo 'web {$version}';");
        file_put_contents("{$dir}/public/.htaccess", "# rules {$version}\n");
        file_put_contents("{$dir}/public/build/manifest.json", '{}');
        file_put_contents("{$dir}/public/build/app-{$version}.js", '');
    }

    private function execute(string $script): string
    {
        return (string) shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script));
    }
}
