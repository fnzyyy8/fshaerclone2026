<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('profile/Show', false)
                ->where('user.username', $user->username)
                ->where('user.roles', ['admin'])
                ->where('user.signature.has_signature', false)
            );
    }

    public function test_me_still_returns_json_for_api_clients(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)
            ->getJson('/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.username', $user->username);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->putJson('/profile', [
            'name' => 'Test User',
            'full_name' => 'Test User Full',
            'email' => 'test@example.com',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('Test User Full', $user->full_name);
        $this->assertSame('test@example.com', $user->email);
    }
}
