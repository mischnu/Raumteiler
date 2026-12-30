<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchIndexingTest extends TestCase
{
    use RefreshDatabase;

    public function test_everything_is_noindex_by_default(): void
    {
        config(['app.search_indexing' => false]);

        foreach (['/', '/anfrage', '/impressum', '/login'] as $url) {
            $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_public_pages_are_indexable_when_enabled(): void
    {
        config(['app.search_indexing' => true]);

        foreach (['/', '/anfrage', '/impressum', '/datenschutz'] as $url) {
            $this->get($url)->assertOk()->assertHeaderMissing('X-Robots-Tag');
        }
    }

    public function test_internal_pages_stay_noindex_when_enabled(): void
    {
        config(['app.search_indexing' => true]);

        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/anfrage/danke')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/raum/gibt-es-nicht')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_robots_txt_does_not_block_crawlers(): void
    {
        // Sonst könnten Crawler das „noindex“ gar nicht lesen
        $this->assertDoesNotMatchRegularExpression('/^Disallow:\s*\/\s*$/m', (string) file_get_contents(public_path('robots.txt')));
    }
}
