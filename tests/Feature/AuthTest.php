<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Check that registration creates a user and returns a token.
     */
    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'jane@example.com')
            ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email'], 'token']]);

        $this->assertDatabaseHas('users', ['email' => 'jane@example.com', 'role' => 'user']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /**
     * Check that a registered user can log in with the correct password.
     */
    public function test_user_can_log_in(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['user', 'token']]);
    }

    /**
     * Check that a wrong password does not return a token.
     */
    public function test_user_cannot_log_in_with_a_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
            // Fix (MED-02): was 422. The assessment asks for 401/403 on
            // authentication errors, and the credentials were well-formed.
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('type', 'error');
    }

    /**
     * Fix (HIGH-02): login had no rate limiting at all, which made it an
     * unmetered password oracle. The auth bucket allows 5 attempts per minute.
     */
    public function test_login_attempts_are_rate_limited(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(429)->assertJsonPath('success', false);
    }

    /**
     * Fix (HIGH-03): an unauthenticated request used to return Laravel's bare
     * {"message": "Unauthenticated."} while every success used the ApiResponse
     * envelope. Both shapes now match.
     */
    public function test_unauthenticated_errors_use_the_standard_envelope(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('type', 'error')
            ->assertJsonStructure(['success', 'type', 'message', 'data']);
    }

    /**
     * Check that only an authenticated user can view their own profile.
     */
    public function test_user_can_view_their_profile(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    /**
     * Check that a guest cannot view the profile route.
     */
    public function test_guest_cannot_view_a_profile(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * Check that logout deletes the current token.
     */
    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
