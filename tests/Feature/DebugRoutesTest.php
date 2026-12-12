<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Debug helpers must not come back: the repository is public. */
class DebugRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_reports_test_route_no_longer_logs_in_as_another_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('sk');
        $testUser = User::factory()->create(['email' => 'test@test.com', 'is_active' => true]);
        $testUser->assignRole('admin');

        $this->actingAs($user)->get('/reports/test')->assertNotFound();

        $this->assertAuthenticatedAs($user);
    }
}
