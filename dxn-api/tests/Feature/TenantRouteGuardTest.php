<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantRouteGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_sanctum_route_is_tenant_scoped(): void
    {
        $exempt = ['api/auth/me', 'api/auth/logout'];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            if (! in_array('auth:sanctum', $middleware, true)) {
                continue;
            }
            if (in_array($uri, $exempt, true)) {
                continue;
            }
            $this->assertTrue(
                in_array('tenant', $middleware, true) || in_array('role:super_admin', $middleware, true),
                "Route {$uri} is sanctum-authenticated but misses the tenant middleware"
            );
        }
    }
}
