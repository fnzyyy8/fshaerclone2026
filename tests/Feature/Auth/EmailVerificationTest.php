<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_user_cannot_authenticate(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole('admin');

        $response = $this->postJson('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $response->assertStatus(403);
        $this->assertGuest();
    }
}
