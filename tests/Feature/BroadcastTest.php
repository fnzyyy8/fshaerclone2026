<?php

namespace Tests\Feature;

use App\Jobs\SendBroadcastPush;
use App\Models\Broadcast;
use App\Models\BroadcastView;
use App\Models\Project;
use App\Models\User;
use App\Services\BroadcastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Broadcast::IMAGE_DISK);
        $this->superAdmin = $this->userWithRole('super_admin');
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function service(): BroadcastService
    {
        return app(BroadcastService::class);
    }

    private function makeBroadcast(array $attributes = [], array $recipients = []): Broadcast
    {
        $broadcast = Broadcast::create(array_merge([
            'title' => 'Info',
            'message' => 'Halo semua',
            'display_mode' => Broadcast::MODE_ONCE,
            'audience' => Broadcast::AUDIENCE_ALL,
            'expires_at' => now()->addDay(),
            'created_by' => $this->superAdmin->id,
        ], $attributes));

        if ($recipients) {
            $broadcast->recipients()->sync(collect($recipients)->pluck('id'));
        }

        return $broadcast;
    }

    private function project(string $code): Project
    {
        return Project::create(['nama_proyek' => 'Proyek '.$code, 'kode_proyek' => $code]);
    }

    private function member(string $role, Project ...$projects): User
    {
        $user = $this->userWithRole($role);
        $user->projects()->attach(collect($projects)->pluck('id'));

        return $user;
    }

    // ---------------------------------------------------------------- access

    public function test_only_admins_can_open_the_broadcasting_page(): void
    {
        $this->actingAs($this->userWithRole('sk'))
            ->get(route('admin.broadcasts.index'))
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.broadcasts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Broadcasts', false)
                ->has('broadcastList', 0)
                ->has('users', 2) // the super admin and the sk account: every active account
                ->where('canTargetAll', true)
                ->has('durations', count(Broadcast::DURATIONS))
            );
    }

    public function test_admin_sees_only_their_projects_and_members_on_the_page(): void
    {
        [$mine, $other] = [$this->project('A'), $this->project('B')];
        $admin = $this->member('admin', $mine);
        $member = $this->member('sk', $mine);
        $this->member('sk', $other);

        $this->actingAs($admin)
            ->get(route('admin.broadcasts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canTargetAll', false)
                ->has('projects', 1)
                ->where('projects.0.id', $mine->id)
                ->has('users', 2)
                ->where('users', fn ($users) => collect($users)->pluck('id')->sort()->values()->all()
                    === collect([$admin->id, $member->id])->sort()->values()->all())
            );
    }

    public function test_the_broadcasting_page_does_not_turn_its_list_into_popups(): void
    {
        $project = $this->project('A');
        $broadcast = $this->makeBroadcast(['audience' => Broadcast::AUDIENCE_PROJECTS]);
        $broadcast->projects()->attach($project->id);

        // The super admin is not a member: the list shows it, the popups do not.
        $this->actingAs($this->superAdmin)
            ->get(route('admin.broadcasts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('broadcastList', 1)
                ->has('broadcasts', 0)
            );
    }

    public function test_sidebar_shows_broadcasting_to_admins(): void
    {
        $this->assertContains(route('admin.broadcasts.index'), $this->sidebarHrefs($this->superAdmin));
        $this->assertContains(route('admin.broadcasts.index'), $this->sidebarHrefs($this->userWithRole('admin')));
    }

    /** Every link href in the sidebar the user sees on an Inertia page. */
    private function sidebarHrefs(User $user): array
    {
        $hrefs = [];
        $this->actingAs($user)->get(route('admin.users'))->assertOk()
            ->assertInertia(function (Assert $page) use (&$hrefs) {
                foreach ($page->toArray()['props']['layout']['navigation'] as $item) {
                    foreach ($item['children'] ?? [$item] as $link) {
                        if (! empty($link['href'])) {
                            $hrefs[] = $link['href'];
                        }
                    }
                }
            });

        return $hrefs;
    }

    // ---------------------------------------------------------------- projects

    public function test_project_broadcast_reaches_current_and_later_members_only(): void
    {
        [$mine, $other] = [$this->project('A'), $this->project('B')];
        $admin = $this->member('admin', $mine);
        $member = $this->member('sk', $mine);
        $outsider = $this->member('sk', $other);

        $this->actingAs($admin)
            ->post(route('admin.broadcasts.store'), [
                'message' => 'Apel proyek A',
                'display_mode' => Broadcast::MODE_ONCE,
                'duration' => '1d',
                'audience' => Broadcast::AUDIENCE_PROJECTS,
                'project_ids' => [$mine->id],
            ])
            ->assertSessionHasNoErrors();

        $broadcast = Broadcast::sole();
        $this->assertSame([$mine->id], $broadcast->projects()->pluck('projects.id')->all());
        $this->assertCount(1, $this->service()->pendingFor($member));
        $this->assertCount(0, $this->service()->pendingFor($outsider));

        // Joining the project later is enough to see it while it is active.
        $outsider->projects()->attach($mine->id);
        $this->assertCount(1, $this->service()->pendingFor($outsider));
        $this->assertSame(3, $this->service()->progress($broadcast)['target']);
    }

    public function test_admin_cannot_address_everyone_or_another_project(): void
    {
        [$mine, $other] = [$this->project('A'), $this->project('B')];
        $admin = $this->member('admin', $mine);
        $outsider = $this->member('sk', $other);
        $fields = ['message' => 'x', 'display_mode' => 'once', 'duration' => '1d'];

        $this->actingAs($admin);
        $this->postJson(route('admin.broadcasts.store'), [...$fields, 'audience' => 'all'])
            ->assertJsonValidationErrors('audience');
        $this->postJson(route('admin.broadcasts.store'), [...$fields, 'audience' => 'projects', 'project_ids' => [$other->id]])
            ->assertJsonValidationErrors('project_ids.0');
        $this->postJson(route('admin.broadcasts.store'), [...$fields, 'audience' => 'projects'])
            ->assertJsonValidationErrors('project_ids');
        $this->postJson(route('admin.broadcasts.store'), [...$fields, 'audience' => 'selected', 'recipients' => [$outsider->id]])
            ->assertJsonValidationErrors('project_ids');
        $this->postJson(route('admin.broadcasts.store'), [
            ...$fields, 'audience' => 'selected', 'project_ids' => [$mine->id], 'recipients' => [$outsider->id],
        ])->assertJsonValidationErrors('recipients');

        $this->assertSame(0, Broadcast::count());
    }

    public function test_admin_picks_accounts_of_their_project(): void
    {
        $mine = $this->project('A');
        $admin = $this->member('admin', $mine);
        $member = $this->member('sk', $mine);

        $this->actingAs($admin)
            ->post(route('admin.broadcasts.store'), [
                'message' => 'Khusus Anda',
                'display_mode' => 'once',
                'duration' => '1d',
                'audience' => Broadcast::AUDIENCE_SELECTED,
                'project_ids' => [$mine->id],
                'recipients' => [$member->id],
            ])
            ->assertSessionHasNoErrors();

        $broadcast = Broadcast::sole();
        $this->assertSame([$member->id], $broadcast->recipients()->pluck('users.id')->all());
        $this->assertSame([$mine->id], $broadcast->projects()->pluck('projects.id')->all());
    }

    public function test_admin_manages_other_admins_broadcasts_of_their_project_but_not_super_admin_ones(): void
    {
        [$mine, $other] = [$this->project('A'), $this->project('B')];
        $admin = $this->member('admin', $mine);
        $colleague = $this->member('admin', $mine, $other);

        $fromColleague = $this->makeBroadcast(['audience' => Broadcast::AUDIENCE_PROJECTS, 'created_by' => $colleague->id]);
        $fromColleague->projects()->attach($mine->id);
        $otherProject = $this->makeBroadcast(['audience' => Broadcast::AUDIENCE_PROJECTS, 'created_by' => $colleague->id]);
        $otherProject->projects()->attach($other->id);
        $fromSuperAdmin = $this->makeBroadcast(['audience' => Broadcast::AUDIENCE_PROJECTS]);
        $fromSuperAdmin->projects()->attach($mine->id);
        $this->makeBroadcast(); // super admin, everyone

        $this->actingAs($admin)
            ->get(route('admin.broadcasts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('broadcastList', 1)
                ->where('broadcastList.0.id', $fromColleague->id)
                ->where('broadcastList.0.projects', ['Proyek A'])
            );

        $this->deleteJson(route('admin.broadcasts.destroy', $fromSuperAdmin))->assertForbidden();
        $this->deleteJson(route('admin.broadcasts.destroy', $otherProject))->assertForbidden();
        $this->delete(route('admin.broadcasts.destroy', $fromColleague))->assertRedirect(route('admin.broadcasts.index'));

        $this->assertModelMissing($fromColleague);
        $this->assertSame(3, Broadcast::count());

        // The super admin still sees everything.
        $this->actingAs($this->superAdmin)
            ->get(route('admin.broadcasts.index'))
            ->assertInertia(fn (Assert $page) => $page->has('broadcastList', 3));
    }

    // ---------------------------------------------------------------- create

    public function test_super_admin_creates_text_broadcast_for_everyone(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.broadcasts.store'), [
                'title' => 'Libur',
                'message' => 'Kantor libur besok',
                'display_mode' => Broadcast::MODE_EVERY_LOGIN,
                'duration' => '3d',
                'audience' => Broadcast::AUDIENCE_ALL,
            ])
            ->assertRedirect(route('admin.broadcasts.index'))
            ->assertSessionHasNoErrors();

        $broadcast = Broadcast::sole();
        $this->assertSame('Kantor libur besok', $broadcast->message);
        $this->assertNull($broadcast->image_path);
        $this->assertSame(Broadcast::MODE_EVERY_LOGIN, $broadcast->display_mode);
        $this->assertEqualsWithDelta(now()->addDays(3)->getTimestamp(), $broadcast->expires_at->getTimestamp(), 5);
        $this->assertSame($this->superAdmin->id, $broadcast->created_by);
    }

    public function test_push_notification_is_sent_only_when_the_super_admin_asks_for_it(): void
    {
        Queue::fake();
        $fields = [
            'message' => 'Apel pagi jam 7',
            'display_mode' => Broadcast::MODE_ONCE,
            'duration' => '1d',
            'audience' => Broadcast::AUDIENCE_ALL,
        ];

        // Multipart form data sends booleans as "1" / "0".
        $this->actingAs($this->superAdmin)
            ->post(route('admin.broadcasts.store'), [...$fields, 'send_push' => '0'])
            ->assertSessionHasNoErrors();
        Queue::assertNotPushed(SendBroadcastPush::class);

        $this->post(route('admin.broadcasts.store'), [...$fields, 'send_push' => '1'])
            ->assertSessionHasNoErrors();
        Queue::assertPushed(SendBroadcastPush::class, 1);
    }

    public function test_super_admin_creates_image_only_broadcast_for_selected_accounts(): void
    {
        $alice = $this->userWithRole('sk');
        $bob = $this->userWithRole('sr');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.broadcasts.store'), [
                'image' => UploadedFile::fake()->image('poster.png', 800, 600),
                'display_mode' => Broadcast::MODE_ONCE,
                'duration' => '1h',
                'audience' => Broadcast::AUDIENCE_SELECTED,
                'recipients' => [$alice->id, $bob->id],
            ])
            ->assertSessionHasNoErrors();

        $broadcast = Broadcast::sole();
        $this->assertNull($broadcast->message);
        Storage::disk(Broadcast::IMAGE_DISK)->assertExists($broadcast->image_path);
        $this->assertStringStartsWith(Broadcast::IMAGE_DIR.'/', $broadcast->image_path);
        $this->assertEqualsCanonicalizing([$alice->id, $bob->id], $broadcast->recipients()->pluck('users.id')->all());
    }

    public function test_custom_end_date_is_read_as_wib(): void
    {
        $this->travelTo(now()->setTimezone('UTC')->setDateTime(2026, 12, 4, 1, 0));

        $this->actingAs($this->superAdmin)
            ->post(route('admin.broadcasts.store'), [
                'message' => 'Rapat',
                'display_mode' => Broadcast::MODE_ONCE,
                'duration' => 'custom',
                'expires_at' => '2026-12-05T17:00',
                'audience' => Broadcast::AUDIENCE_ALL,
            ])
            ->assertSessionHasNoErrors();

        // 17:00 WIB = 10:00 UTC
        $this->assertSame('2026-12-05 10:00:00', Broadcast::sole()->expires_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_create_rejects_invalid_input(): void
    {
        $this->actingAs($this->superAdmin);

        // Neither message nor image
        $this->post(route('admin.broadcasts.store'), [
            'display_mode' => 'once', 'duration' => '1d', 'audience' => 'all',
        ])->assertSessionHasErrors(['message', 'image']);

        // Selected audience without recipients
        $this->post(route('admin.broadcasts.store'), [
            'message' => 'x', 'display_mode' => 'once', 'duration' => '1d', 'audience' => 'selected',
        ])->assertSessionHasErrors('recipients');

        // Custom end date in the past
        $this->post(route('admin.broadcasts.store'), [
            'message' => 'x', 'display_mode' => 'once', 'duration' => 'custom', 'audience' => 'all',
            'expires_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('expires_at');

        // Not an image
        $this->post(route('admin.broadcasts.store'), [
            'image' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
            'display_mode' => 'once', 'duration' => '1d', 'audience' => 'all',
        ])->assertSessionHasErrors('image');

        // Inactive user as recipient
        $inactive = $this->userWithRole('sk', ['is_active' => false]);
        $this->post(route('admin.broadcasts.store'), [
            'message' => 'x', 'display_mode' => 'once', 'duration' => '1d', 'audience' => 'selected',
            'recipients' => [$inactive->id],
        ])->assertSessionHasErrors('recipients.0');

        $this->assertSame(0, Broadcast::count());
        $this->assertSame([], Storage::disk(Broadcast::IMAGE_DISK)->allFiles());
    }

    // ---------------------------------------------------------------- display

    public function test_popup_is_rendered_until_a_show_once_broadcast_is_closed(): void
    {
        $user = $this->userWithRole('sk');
        $other = $this->userWithRole('sr');
        $broadcast = $this->makeBroadcast(['message' => 'Pesan penting untuk semua']);

        $this->actingAs($user)->get(route('auth.me'))->assertInertia(fn (Assert $page) => $page
            ->has('broadcasts', 1)
            ->where('broadcasts.0.message', 'Pesan penting untuk semua')
            ->where('broadcasts.0.seenUrl', route('broadcasts.seen', $broadcast))
        );

        $this->actingAs($user)->postJson(route('broadcasts.seen', $broadcast))->assertOk()->assertJson(['recorded' => true]);

        $this->actingAs($user)->get(route('auth.me'))->assertInertia(fn (Assert $page) => $page->has('broadcasts', 0));
        // Others have not seen it yet, so it stays.
        $this->assertTrue($this->service()->pendingFor($other)->contains($broadcast));
    }

    public function test_every_login_broadcast_comes_back_after_the_next_login(): void
    {
        $user = $this->userWithRole('sk', ['last_login' => now()->subHour()]);
        $broadcast = $this->makeBroadcast(['display_mode' => Broadcast::MODE_EVERY_LOGIN]);

        $this->service()->markSeen($broadcast, $user);
        $this->assertCount(0, $this->service()->pendingFor($user->fresh()));

        $this->travel(5)->minutes();
        $user->forceFill(['last_login' => now()])->save();

        $this->assertCount(1, $this->service()->pendingFor($user->fresh()));

        $this->service()->markSeen($broadcast, $user);
        $this->assertSame(2, BroadcastView::where('user_id', $user->id)->value('view_count'));
        $this->assertCount(0, $this->service()->pendingFor($user->fresh()));
    }

    public function test_selected_broadcast_is_hidden_from_other_accounts(): void
    {
        $recipient = $this->userWithRole('sk');
        $outsider = $this->userWithRole('sr');
        $broadcast = $this->makeBroadcast([
            'audience' => Broadcast::AUDIENCE_SELECTED,
            'image_path' => UploadedFile::fake()->image('a.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK),
        ], [$recipient]);

        $this->assertCount(1, $this->service()->pendingFor($recipient));
        $this->assertCount(0, $this->service()->pendingFor($outsider));

        $this->actingAs($outsider)->postJson(route('broadcasts.seen', $broadcast))->assertJson(['recorded' => false]);
        $this->actingAs($outsider)->get(route('broadcasts.image', $broadcast))->assertNotFound();

        $this->actingAs($recipient)->get(route('broadcasts.image', $broadcast))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('broadcasts.image', $broadcast))->assertOk();
        $this->assertSame(0, BroadcastView::count());
    }

    public function test_expired_broadcast_is_not_shown(): void
    {
        $user = $this->userWithRole('sk');
        $this->makeBroadcast(['expires_at' => now()->subMinute()]);

        $this->assertCount(0, $this->service()->pendingFor($user));
    }

    // ---------------------------------------------------------------- cleanup

    public function test_show_once_broadcast_is_deleted_when_every_recipient_has_seen_it(): void
    {
        $alice = $this->userWithRole('sk');
        $bob = $this->userWithRole('sr');
        $this->userWithRole('gas_in', ['is_active' => false]); // inactive accounts do not count
        $path = UploadedFile::fake()->image('a.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);
        $broadcast = $this->makeBroadcast([
            'audience' => Broadcast::AUDIENCE_SELECTED,
            'image_path' => $path,
        ], [$alice, $bob]);

        $this->actingAs($alice)->postJson(route('broadcasts.seen', $broadcast));
        $this->assertModelExists($broadcast);

        $this->actingAs($bob)->postJson(route('broadcasts.seen', $broadcast));

        $this->assertModelMissing($broadcast);
        $this->assertDatabaseCount('broadcast_views', 0);
        $this->assertDatabaseCount('broadcast_recipients', 0);
        Storage::disk(Broadcast::IMAGE_DISK)->assertMissing($path);
    }

    public function test_every_login_broadcast_stays_until_it_expires_even_if_everyone_saw_it(): void
    {
        $user = $this->userWithRole('sk');
        $broadcast = $this->makeBroadcast([
            'audience' => Broadcast::AUDIENCE_SELECTED,
            'display_mode' => Broadcast::MODE_EVERY_LOGIN,
        ], [$user]);

        $this->service()->markSeen($broadcast, $user);
        $this->artisan('broadcasts:prune')->assertSuccessful();

        $this->assertModelExists($broadcast);
    }

    public function test_prune_command_removes_expired_broadcasts_and_orphan_images(): void
    {
        $user = $this->userWithRole('sk');
        $disk = Storage::disk(Broadcast::IMAGE_DISK);

        $expiredPath = UploadedFile::fake()->image('old.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);
        $expired = $this->makeBroadcast(['image_path' => $expiredPath, 'display_mode' => Broadcast::MODE_EVERY_LOGIN]);
        $this->service()->markSeen($expired, $user);

        $activePath = UploadedFile::fake()->image('new.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);
        $active = $this->makeBroadcast(['image_path' => $activePath, 'expires_at' => now()->addDays(10)]);

        $disk->put(Broadcast::IMAGE_DIR.'/orphan-old.png', 'x');
        $disk->put(Broadcast::IMAGE_DIR.'/orphan-new.png', 'x');
        touch($disk->path(Broadcast::IMAGE_DIR.'/orphan-old.png'), now()->subHours(2)->getTimestamp());

        $this->travel(2)->days();
        touch($disk->path(Broadcast::IMAGE_DIR.'/orphan-new.png'), now()->getTimestamp());
        touch($disk->path($activePath), now()->subDays(2)->getTimestamp());

        $this->artisan('broadcasts:prune')
            ->expectsOutputToContain('Deleted 1 broadcast(s) and 1 orphaned image file(s).')
            ->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($active);
        $this->assertDatabaseCount('broadcast_views', 0);
        $disk->assertMissing($expiredPath);
        $disk->assertMissing(Broadcast::IMAGE_DIR.'/orphan-old.png');
        $disk->assertExists($activePath);
        $disk->assertExists(Broadcast::IMAGE_DIR.'/orphan-new.png');
    }

    public function test_super_admin_delete_removes_rows_and_image(): void
    {
        $user = $this->userWithRole('sk');
        $path = UploadedFile::fake()->image('a.png')->store(Broadcast::IMAGE_DIR, Broadcast::IMAGE_DISK);
        $broadcast = $this->makeBroadcast([
            'image_path' => $path,
            'audience' => Broadcast::AUDIENCE_SELECTED,
            'display_mode' => Broadcast::MODE_EVERY_LOGIN,
        ], [$user]);
        $this->service()->markSeen($broadcast, $user);
        $this->assertDatabaseCount('broadcast_views', 1);

        $this->actingAs($this->superAdmin)
            ->delete(route('admin.broadcasts.destroy', $broadcast))
            ->assertRedirect(route('admin.broadcasts.index'));

        $this->assertDatabaseCount('broadcasts', 0);
        $this->assertDatabaseCount('broadcast_views', 0);
        $this->assertDatabaseCount('broadcast_recipients', 0);
        $this->assertSame([], Storage::disk(Broadcast::IMAGE_DISK)->allFiles());
    }
}
