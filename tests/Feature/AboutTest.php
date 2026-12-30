<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\About;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AboutTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->file = tempnam(sys_get_temp_dir(), 'licenses');
        file_put_contents($this->file, json_encode([
            ['name' => 'inter', 'kind' => 'font', 'license' => 'OFL-1.1', 'url' => 'https://example.org', 'text' => 'Copyright The Inter Project Authors'],
        ]));
        config(['app.licenses_file' => $this->file]);
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    public function test_guests_see_licenses_but_not_the_version(): void
    {
        $this->get('/ueber')->assertOk()->assertInertia(fn ($p) => $p
            ->component('public/About')
            ->where('version', null)
            ->where('packages', [['name' => 'inter', 'kind' => 'font', 'license' => 'OFL-1.1', 'url' => 'https://example.org']]));
    }

    public function test_signed_in_users_see_the_version(): void
    {
        $this->actingAs(User::factory()->create())->get('/ueber')
            ->assertInertia(fn ($p) => $p->where('version.number', About::version()));
    }

    public function test_links_the_source_code(): void
    {
        $this->get('/ueber')->assertInertia(fn ($p) => $p->where('sourceUrl', 'https://github.com/mischnu/Raumteiler'));

        config(['app.source_url' => 'https://example.org/fork']);
        $this->get('/ueber')->assertInertia(fn ($p) => $p->where('sourceUrl', 'https://example.org/fork'));
    }

    public function test_full_license_texts(): void
    {
        $response = $this->get('/ueber/lizenzen.txt')->assertOk()->assertSee('Copyright The Inter Project Authors');
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_works_before_the_first_build(): void
    {
        config(['app.licenses_file' => '/does/not/exist.json']);

        $this->get('/ueber')->assertOk();
        $this->get('/ueber/lizenzen.txt')->assertOk();
    }

    public function test_version_has_a_changelog_entry(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', About::version());

        $check = fn (string $tag) => Process::path(base_path())->run(['bash', 'deploy/check-version.sh', $tag]);
        $this->assertTrue($check('v'.About::version())->successful(), 'VERSION has no entry in CHANGELOG.md');
        $this->assertFalse($check('main')->successful());
        $this->assertFalse($check('v0.0.1')->successful());
    }
}
