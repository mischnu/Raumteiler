<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_test/ip', fn (Request $r) => ['ip' => $r->ip(), 'secure' => $r->isSecure()]);
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        parent::tearDown();
    }

    public function test_without_configuration_forwarded_headers_are_ignored(): void
    {
        config(['app.trusted_proxies' => null]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/_test/ip', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->assertJson(['ip' => '10.0.0.1', 'secure' => false]);
    }

    public function test_trusted_proxy_passes_real_client_ip_and_https(): void
    {
        config(['app.trusted_proxies' => '*']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/_test/ip', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->assertJson(['ip' => '203.0.113.7', 'secure' => true]);
    }
}
