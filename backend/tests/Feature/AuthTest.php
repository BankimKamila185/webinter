<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_fetch_profile(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Priya Sharma',
            'email' => 'priya@example.com',
            'password' => 'StrongPass#2026!',
            'password_confirmation' => 'StrongPass#2026!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'priya@example.com')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('users', [
            'email' => 'priya@example.com',
        ]);

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.name', 'Priya Sharma');
    }

    public function test_registration_rejects_weak_passwords(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Priya Sharma',
            'email' => 'priya@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_user_can_login_and_logout(): void
    {
        User::factory()->create([
            'email' => 'owner@cafe.in',
            'password' => 'StrongPass#2026!',
        ]);

        $this->postJson('/api/login', [
            'email' => 'owner@cafe.in',
            'password' => 'StrongPass#2026!',
        ])->assertOk()
            ->assertJsonPath('user.email', 'owner@cafe.in');

        $this->postJson('/api/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'owner@cafe.in',
            'password' => 'StrongPass#2026!',
        ]);

        $this->postJson('/api/login', [
            'email' => 'owner@cafe.in',
            'password' => 'WrongPassword123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_unauthenticated_user_cannot_access_protected_routes(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->putJson('/api/user/profile', ['name' => 'Hacker'])->assertUnauthorized();
    }

    public function test_legacy_bcrypt_user_can_login_under_argon2id_and_hash_upgrades(): void
    {
        config(['hashing.driver' => 'argon2id']);

        $user = User::factory()->create([
            'email' => 'legacy@cafe.in',
        ]);
        \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->update(['password' => password_hash('StrongPass#2026!', PASSWORD_BCRYPT)]);

        $this->postJson('/api/login', [
            'email' => 'legacy@cafe.in',
            'password' => 'StrongPass#2026!',
        ])->assertOk()
            ->assertJsonPath('user.email', 'legacy@cafe.in');

        $this->assertStringStartsWith('$argon2id$', (string) $user->fresh()->password);
    }
}
