<?php

namespace Tests\Feature\Middleware;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_baseline_headers_are_sent(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_csp_is_report_only_by_default(): void
    {
        $response = $this->get('/');

        $response->assertHeader('Content-Security-Policy-Report-Only');
        $response->assertHeaderMissing('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_csp_can_be_enforced(): void
    {
        config(['security.headers.csp.report_only' => false]);

        $this->get('/')->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_hsts_is_sent_over_https_only(): void
    {
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_headers_can_be_disabled(): void
    {
        config(['security.headers.enabled' => false]);

        $this->get('/')->assertHeaderMissing('X-Frame-Options');
    }
}
