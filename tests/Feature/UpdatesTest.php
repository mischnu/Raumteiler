<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UpdateController;
use App\Installation\Updater;
use App\Installation\Updates;
use App\Installation\Webspace;
use App\Models\User;
use App\Support\About;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdatesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $secret;

    private Webspace $space;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        config(['updates.public_key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'updates.url' => 'https://updates.test/update.json']);

        $this->dir = sys_get_temp_dir().'/updates-'.bin2hex(random_bytes(6));
        mkdir("{$this->dir}/html", recursive: true);
        $this->space = Webspace::create("{$this->dir}/app", "{$this->dir}/html");
        $this->app->bind(Updates::class, fn () => new Updates($this->space));
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => User::ROLE_ADMIN])->save();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_other_installations_do_not_offer_updates(): void
    {
        $this->app->bind(Updates::class, fn () => new Updates(null));

        $this->actingAs($this->admin)->get('/admin/updates')->assertNotFound();
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('updates', null));
        $this->artisan('raumteiler:check-updates')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_only_admins(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/updates')->assertForbidden();
        $this->post('/admin/updates')->assertForbidden();
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('updates', null));
    }

    public function test_shows_news_of_all_versions_in_between(): void
    {
        Http::fake(['updates.test/*' => Http::response($this->signed(['news' => [
            '99.0.0' => ['Neu'], '98.0.0' => ['Auch neu'], About::version() => ['Bekannt'], '100.0.0' => ['Zukunft'],
        ]]))]);

        $this->actingAs($this->admin)->from('/admin/updates')->post('/admin/updates/suchen')->assertRedirect('/admin/updates');

        $this->get('/admin/updates')->assertInertia(fn ($p) => $p->component('admin/Updates')
            ->where('updates.available', '99.0.0')
            ->where('available.version', '99.0.0')
            ->where('available.news', [['version' => '99.0.0', 'items' => ['Neu']], ['version' => '98.0.0', 'items' => ['Auch neu']]])
            ->where('available.problems', [])
            ->where('error', null));
    }

    /** @return array<string, array{callable(string): string}> */
    public static function forgeries(): array
    {
        return [
            'changed manifest' => [fn (string $signed) => str_replace('99.0.0', '99.0.1', $signed)],
            'other key' => [function (string $signed) {
                $data = json_decode($signed, true);
                $secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());

                return json_encode([...$data, 'signature' => base64_encode(sodium_crypto_sign_detached($data['manifest'], $secret))]);
            }],
            'no signature' => [fn (string $signed) => json_encode(['manifest' => json_decode($signed, true)['manifest']])],
            'not even JSON' => [fn () => '<html>'],
        ];
    }

    #[DataProvider('forgeries')]
    public function test_forged_updates_are_refused(callable $forge): void
    {
        Http::fake(['updates.test/*' => Http::response($forge($this->signed()))]);

        app(Updates::class)->check();

        $this->assertNull(app(Updates::class)->available());
        $this->assertSame('Die Signatur des Updates ist ungültig.', app(Updates::class)->status()['error']);
        $this->actingAs($this->admin)->post('/admin/updates')->assertSessionHasErrors('update');
        $this->assertFalse(app(Updates::class)->running());
    }

    public function test_without_a_key_nothing_is_accepted(): void
    {
        config(['updates.public_key' => '']);
        Http::fake(['updates.test/*' => Http::response($this->signed())]);

        app(Updates::class)->check();

        $this->assertNull(app(Updates::class)->available());
    }

    public function test_a_failed_check_keeps_what_is_known(): void
    {
        Http::fakeSequence()->push($this->signed())->pushStatus(500);

        app(Updates::class)->check();
        app(Updates::class)->check();

        $this->assertSame('99.0.0', app(Updates::class)->available()['version']);
        $this->assertNotNull(app(Updates::class)->status()['error']);
    }

    public function test_older_versions_and_missing_requirements_are_refused(): void
    {
        $this->actingAs($this->admin);
        foreach ([['version' => About::version()], ['version' => '0.9.0'], ['php' => '99.0'], ['extensions' => ['does_not_exist']]] as $manifest) {
            $this->upload('zip', $manifest)->assertSessionHasErrors('update');
        }
        $this->assertFalse(app(Updates::class)->running());
    }

    public function test_starting_hands_over_to_the_updater(): void
    {
        Http::fake(['updates.test/*' => Http::response($this->signed())]);
        app(Updates::class)->check();

        $response = $this->actingAs($this->admin)->post('/admin/updates')->assertRedirect('/raumteiler-update.php');

        $updater = Updater::load($this->space->home);
        // The updater runs without Laravel and couldn't decrypt it
        $this->assertSame($updater->token(), $response->getCookie(UpdateController::COOKIE, false)->getValue());
        $this->assertSame('download', $updater->status()['step']);
        $this->assertSame(0600, fileperms(Updater::stateFile($this->space->home)) & 0777);
        $this->assertFileExists("{$this->dir}/html/raumteiler-update.php");
        $this->post('/admin/updates')->assertSessionHasErrors('update');
        $this->get('/admin/updates')->assertInertia(fn ($p) => $p->where('running', '/raumteiler-update.php'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'update.started']);
    }

    public function test_upload(): void
    {
        $this->actingAs($this->admin);
        $this->upload('other content', ['sha256' => hash('sha256', 'zip')])->assertSessionHasErrors('update');
        $this->assertFalse(app(Updates::class)->running());

        $this->upload('zip')->assertRedirect('/raumteiler-update.php');
        $this->assertSame('zip', file_get_contents("{$this->space->home}/releases/.package.zip"));
    }

    public function test_demo_admins_cannot_update(): void
    {
        $this->admin->forceFill(['is_demo' => true])->save();

        $this->actingAs($this->admin);
        $this->upload('zip')->assertSessionHasErrors('update');
    }

    public function test_old_backups_are_deleted(): void
    {
        Http::fake(['updates.test/*' => Http::response($this->signed())]);
        mkdir($dir = "{$this->space->home}/shared/backups");
        touch("{$dir}/old.sql.gz", now()->subDays(31)->getTimestamp());
        touch("{$dir}/new.sql.gz", now()->subDays(29)->getTimestamp());

        $this->artisan('raumteiler:check-updates')->assertSuccessful();

        $this->assertSame(["{$dir}/new.sql.gz"], glob("{$dir}/*"));
    }

    /** @param  array<string, mixed>  $manifest */
    private function upload(string $zip, array $manifest = [])
    {
        return $this->post('/admin/updates', [
            'package' => UploadedFile::fake()->createWithContent('raumteiler.zip', $zip),
            'manifest' => UploadedFile::fake()->createWithContent('update.json', $this->signed($manifest + ['sha256' => hash('sha256', $zip)])),
        ]);
    }

    /** @param  array<string, mixed>  $manifest */
    private function signed(array $manifest = []): string
    {
        $json = json_encode($manifest + [
            'version' => '99.0.0', 'url' => 'https://updates.test/raumteiler.zip', 'size' => 3, 'sha256' => hash('sha256', 'zip'),
            'php' => '8.2', 'extensions' => ['json'], 'news' => [],
        ]);

        return json_encode(['manifest' => $json, 'signature' => base64_encode(sodium_crypto_sign_detached($json, $this->secret))]);
    }
}
