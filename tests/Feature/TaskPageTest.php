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
                ->where('officerSignatures', [])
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

    public function test_a_cgp_account_has_no_tugas_anda(): void
    {
        $cgp = User::factory()->create();
        $cgp->assignRole('cgp');

        $this->actingAs($cgp)->get('/tugas-anda')->assertForbidden();
        $this->actingAs($cgp)->getJson('/api/v1/tasks')->assertForbidden();
        $this->actingAs($cgp)->get('/me')->assertInertia(fn (Assert $page) => $page
            ->where('layout.footerNavigation', fn ($items) => collect($items)->pluck('label')->doesntContain('Tugas Anda')));
    }
}
