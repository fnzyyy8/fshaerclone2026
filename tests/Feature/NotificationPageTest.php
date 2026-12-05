<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationPageTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, array $attributes = []): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'type' => 'photo_rejected',
            'title' => 'Foto ditolak',
            'message' => 'Mohon upload ulang.',
            'priority' => 'high',
            'is_read' => false,
            ...$attributes,
        ]);
    }

    public function test_page_renders_the_vue_component_with_the_users_notifications(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->notify($admin);
        $this->notify($admin, ['type' => 'sync_done', 'is_read' => true]);
        $this->notify(User::factory()->create()); // someone else's

        $this->actingAs($admin)
            ->get('/notifications?type=photo_rejected')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Pages live in resources/js/domains/*/pages, not the default js/pages path.
                ->component('notifications/Index', false)
                ->has('notifications.data', 1)
                ->where('notifications.data.0.type', 'photo_rejected')
                ->where('stats.total', 2)
                ->where('stats.unread', 1)
                ->where('filters.type', 'photo_rejected')
                ->has('types', 2)
                ->has('layout.navigation')
                ->where('layout.unreadNotifications', 1)
            );
    }

    public function test_json_requests_still_get_json(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->notify($admin);

        $this->actingAs($admin)
            ->getJson('/notifications')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.total', 1);
    }

    public function test_sidebar_follows_the_users_roles(): void
    {
        $sk = User::factory()->create();
        $sk->assignRole('sk');

        $this->actingAs($sk)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $labels = collect($page->toArray()['props']['layout']['navigation'])->pluck('label');

                $this->assertContains('SK Form', $labels);
                $this->assertContains('Pilih Modul', $labels);
                $this->assertNotContains('SR Form', $labels);
                $this->assertNotContains('SYSTEM', $labels);
            });
    }
}
