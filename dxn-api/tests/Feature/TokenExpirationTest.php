<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenExpirationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_token_expires_after_sixty_days(): void
    {
        $user = User::factory()->create(['role' => 'trainee']);
        $token = $user->createToken('mobile')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->getJson('/api/auth/me')->assertOk();

        $this->travel(59)->days();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/auth/me')->assertOk();

        $this->travel(2)->days();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/auth/me')->assertUnauthorized();
    }
}
