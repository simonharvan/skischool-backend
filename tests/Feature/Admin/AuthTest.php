<?php

namespace Tests\Feature\Admin;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_access_token()
    {
        User::factory()->create(['email' => 'a@b.sk', 'password' => 'secret12']);

        $this->postJson('/api/admin/auth/login', ['user' => ['email' => 'a@b.sk', 'password' => 'secret12']])
            ->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in']);
    }

    public function test_login_with_wrong_password_fails()
    {
        User::factory()->create(['email' => 'a@b.sk', 'password' => 'secret12']);

        $this->postJson('/api/admin/auth/login', ['user' => ['email' => 'a@b.sk', 'password' => 'nope']])
            ->assertStatus(422);
    }

    public function test_me_requires_token()
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_me_returns_name_and_email()
    {
        $user = User::factory()->create();

        $this->getJson('/api/admin/me', $this->adminHeaders($user))
            ->assertOk()
            ->assertJsonFragment(['name' => $user->name, 'email' => $user->email]);
    }

    public function test_logout()
    {
        $this->postJson('/api/admin/auth/logout', [], $this->adminHeaders())
            ->assertOk();
    }

    public function test_run_migrations_route_is_gone()
    {
        $this->getJson('/api/admin/run-migrations', $this->adminHeaders())->assertNotFound();
    }
}
