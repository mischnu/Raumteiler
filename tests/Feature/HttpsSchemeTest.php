<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class HttpsSchemeTest extends TestCase
{
    private function bootWithUrl(string $url): string
    {
        config(['app.url' => $url]);
        URL::forceScheme(null);
        (new AppServiceProvider($this->app))->boot();

        return url('/anfrage');
    }

    public function test_https_app_url_forces_https_links(): void
    {
        $this->assertStringStartsWith('https://', $this->bootWithUrl('https://raumteiler.example'));
    }

    public function test_http_app_url_keeps_http_links_even_in_production(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->assertStringStartsWith('http://', $this->bootWithUrl('http://staging.example'));
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    protected function tearDown(): void
    {
        URL::forceScheme(null);
        parent::tearDown();
    }
}
