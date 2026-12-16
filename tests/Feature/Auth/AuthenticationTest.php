<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function attendee_can_register_login_view_profile_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/register', [
            'name' => 'Abin Attendee',
            'email' => 'abin.attendee@example.com',
            'role' => UserRole::Attendee->value,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'device_name' => 'PHPUnit',
        ]);

        $registerResponse->assertCreated()
            ->assertJsonPath('data.email', 'abin.attendee@example.com')
            ->assertJsonPath('data.role', UserRole::Attendee->value)
            ->assertJsonStructure(['token', 'data' => ['id', 'name', 'email', 'role']]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'abin.attendee@example.com',
            'password' => 'Password123!',
            'device_name' => 'PHPUnit-Login',
        ]);

        $loginResponse->assertOk();

        /** @var string $token */
        $token = $loginResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'abin.attendee@example.com');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();
    }

    #[Test]
    public function user_cannot_self_register_as_admin(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Fake Admin',
            'email' => 'fake.admin@example.com',
            'role' => UserRole::Admin->value,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    #[Test]
    public function login_rejects_invalid_credentials(): void
    {
        User::factory()->attendee()->create([
            'email' => 'valid@example.com',
        ]);

        $this->postJson('/api/login', [
            'email' => 'valid@example.com',
            'password' => 'WrongPassword123!',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');
    }
}
