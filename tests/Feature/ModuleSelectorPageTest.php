<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleSelectorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_selector_renders_the_vue_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('jalur'); // jalur skips the signature-setup redirect

        $this->actingAs($user)
            ->get(route('module.selector'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('modules/Selector', false)
                ->has('modules')
                ->has('jalurExtras')
            );
    }
}
