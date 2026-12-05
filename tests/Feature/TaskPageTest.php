<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_renders_the_vue_component(): void
    {
        $user = User::factory()->create();
        $user->assignRole('sk');

        $this->actingAs($user)
            ->get('/tugas-anda')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tasks/Index', false)
                ->where('tasks', [])
                ->where('hasSignature', false)
                ->where('canCancelSignature', false)
            );
    }

    public function test_json_requests_still_get_json(): void
    {
        $user = User::factory()->create();
        $user->assignRole('sk');

        $this->actingAs($user)
            ->getJson('/tugas-anda')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pending_count', 0);
    }
}
