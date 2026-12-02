<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->get('/me');

        $response->assertOk();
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
