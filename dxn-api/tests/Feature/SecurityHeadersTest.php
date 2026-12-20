<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_response_has_nosniff_and_frame_deny(): void
    {
        $response = $this->getJson('/api/app/config');

        $response->assertOk();
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame('camera=(), microphone=(), geolocation=()', $response->headers->get('Permissions-Policy'));
    }

    public function test_admin_spa_has_csp(): void
    {
        $index = public_path('admin/index.html');
        $createdIndex = false;
        $createdDirectory = false;

        if (! is_file($index)) {
            if (! is_dir(dirname($index))) {
                mkdir(dirname($index), 0755, true);
                $createdDirectory = true;
            }
            file_put_contents($index, '<!doctype html><html><body></body></html>');
            $createdIndex = true;
        }

        try {
            $response = $this->get('/admin/');

            $response->assertOk();
            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
            $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
            $this->assertStringContainsString("object-src 'none'", $csp);
            $this->assertStringContainsString("frame-src 'none'", $csp);
            $this->assertStringContainsString("form-action 'self'", $csp);
            // The test request is plain HTTP, so no upgrade directive.
            $this->assertStringNotContainsString('upgrade-insecure-requests', $csp);
        } finally {
            if ($createdIndex) {
                unlink($index);
            }
            if ($createdDirectory) {
                rmdir(dirname($index));
            }
        }
    }

    public function test_admin_csp_adds_upgrade_directive_over_https(): void
    {
        $request = Request::create('https://example.test/admin/', 'GET');
        $request->server->set('HTTPS', 'on');

        $response = app(SecurityHeaders::class)->handle($request, fn ($r) => response('ok'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('upgrade-insecure-requests', $csp);
    }

    public function test_hsts_absent_outside_production(): void
    {
        $response = $this->getJson('/api/app/config');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function test_hsts_present_in_production_over_https(): void
    {
        app()->instance('env', 'production');

        $request = Request::create('https://example.test/api/app/config', 'GET');
        $request->server->set('HTTPS', 'on');

        $response = app(SecurityHeaders::class)->handle($request, fn ($r) => response('ok'));

        $this->assertSame('max-age=31536000; includeSubDomains', $response->headers->get('Strict-Transport-Security'));

        app()->instance('env', 'testing');
    }
}
