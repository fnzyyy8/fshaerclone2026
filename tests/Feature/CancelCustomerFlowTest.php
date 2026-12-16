<?php

namespace Tests\Feature;

use App\Models\CalonPelanggan;
use App\Models\Notification;
use App\Models\PhotoApproval;
use App\Models\Project;
use App\Models\SkData;
use App\Models\User;
use App\Services\PhotoApprovalService;
use App\Support\Navigation\SidebarNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CancelCustomerFlowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek Uji', 'kode_proyek' => 'CCF-001']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['username' => "user_{$role}", 'name' => "User {$role}", 'is_active' => true]);
        $user->assignRole($role);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function customerWithPendingTracerPhoto(string $reff, string $status = 'lanjut', string $progress = 'sk'): CalonPelanggan
    {
        $customer = CalonPelanggan::create([
            'project_id' => $this->project->id,
            'reff_id_pelanggan' => $reff,
            'nama_pelanggan' => "Pelanggan {$reff}",
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000000',
            'status' => $status,
            'progress_status' => $progress,
            'tanggal_registrasi' => now(),
        ]);

        SkData::create([
            'reff_id_pelanggan' => $reff,
            'tanggal_instalasi' => '2026-12-01',
            'status' => SkData::STATUS_DRAFT,
            'module_status' => 'tracer_review',
        ]);

        PhotoApproval::create([
            'reff_id_pelanggan' => $reff,
            'module_name' => 'sk',
            'photo_field_name' => 'pneumatic_start',
            'photo_url' => "https://example.test/{$reff}/pneumatic_start.jpg",
            'photo_status' => 'tracer_pending',
            'uploaded_at' => now(),
        ]);

        return $customer;
    }

    private function tracerBadge(User $tracer): int
    {
        $this->actingAs($tracer);
        $nav = new SidebarNavigation($tracer, Request::create('/approvals/tracer/customers'));
        $items = $nav->items();
        $tracerGroup = collect($items)->firstWhere('label', 'Tracer Review');

        return (int) ($tracerGroup['badge'] ?? 0);
    }

    public function test_rejecting_customer_cancels_progress_clears_notifications_and_hides_from_tracer_review(): void
    {
        $admin = $this->user('admin');
        $tracer = $this->user('tracer');
        $customer = $this->customerWithPendingTracerPhoto('970001', 'pending', 'validasi');

        Notification::create([
            'user_id' => $tracer->id,
            'type' => 'photo_tracer_pending',
            'title' => 'Foto menunggu review Tracer',
            'message' => 'Modul SK siap ditinjau Tracer.',
            'priority' => 'medium',
            'data' => ['reff_id_pelanggan' => '970001', 'module' => 'sk'],
            'is_read' => false,
        ]);

        $this->assertSame(1, $this->tracerBadge($tracer));

        $this->actingAs($admin)
            ->postJson("/customers/{$customer->reff_id_pelanggan}/reject", [
                'notes' => 'Pelanggan membatalkan pengajuan',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $customer->refresh();
        $this->assertSame('batal', $customer->status);
        $this->assertSame('batal', $customer->progress_status);
        $this->assertTrue($customer->isCancelled());

        $this->assertSame(
            0,
            Notification::where('user_id', $tracer->id)
                ->where('type', 'photo_tracer_pending')
                ->where('is_read', false)
                ->count()
        );

        $this->assertSame(0, $this->tracerBadge($tracer));

        $this->actingAs($tracer)
            ->withSession(['signature_setup_skipped' => true])
            ->get('/approvals/tracer/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewCustomers', false)
                ->has('customers.data', 0)
            );

        $stats = app(PhotoApprovalService::class)->getDashboardStats('tracer');
        $this->assertSame(0, $stats['photos_ready']['total']);
        $this->assertSame(0, $stats['customers_ready']['total']);
    }

    /** Draft photos are not sent for review yet ("Draft - belum disubmit petugas"), so the badge must not count them. */
    public function test_draft_photos_are_not_counted_in_the_tracer_badge(): void
    {
        $tracer = $this->user('tracer');
        $this->customerWithPendingTracerPhoto('970004');
        PhotoApproval::where('reff_id_pelanggan', '970004')->update(['photo_status' => 'draft']);
        PhotoApproval::create([
            'reff_id_pelanggan' => '970004',
            'module_name' => 'sk',
            'photo_field_name' => 'valve',
            'photo_url' => 'https://example.test/970004/valve.jpg',
            'photo_status' => 'draft',
            'uploaded_at' => now(),
        ]);

        $this->assertSame(0, $this->tracerBadge($tracer));

        // Once sent for review the badge counts it.
        PhotoApproval::where('reff_id_pelanggan', '970004')->where('photo_field_name', 'valve')->update(['photo_status' => 'tracer_pending']);
        $this->assertSame(1, $this->tracerBadge($tracer));
    }

    public function test_updating_active_customer_to_batal_syncs_progress_and_excludes_from_tracer_and_cgp_review(): void
    {
        $admin = $this->user('admin');
        $tracer = $this->user('tracer');
        $cgp = $this->user('cgp');

        $cancelled = $this->customerWithPendingTracerPhoto('970002');
        $active = $this->customerWithPendingTracerPhoto('970003');

        PhotoApproval::create([
            'reff_id_pelanggan' => '970002',
            'module_name' => 'sr',
            'photo_field_name' => 'meter_regulator',
            'photo_url' => 'https://example.test/970002/meter.jpg',
            'photo_status' => 'cgp_pending',
            'uploaded_at' => now(),
        ]);

        Notification::create([
            'user_id' => $tracer->id,
            'type' => 'photo_tracer_pending',
            'title' => 'Foto menunggu review Tracer',
            'message' => 'Modul SK siap ditinjau Tracer.',
            'priority' => 'medium',
            'data' => ['reff_id_pelanggan' => '970002', 'module' => 'sk'],
            'is_read' => false,
        ]);

        $this->assertSame(2, $this->tracerBadge($tracer));

        $this->actingAs($admin)
            ->putJson("/customers/{$cancelled->reff_id_pelanggan}", [
                'status' => 'batal',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $cancelled->refresh();
        $this->assertSame('batal', $cancelled->status);
        $this->assertSame('batal', $cancelled->progress_status);

        $this->assertSame(
            0,
            Notification::where('user_id', $tracer->id)
                ->where('type', 'photo_tracer_pending')
                ->where('is_read', false)
                ->count()
        );

        // Only the active customer (970003) remains in tracer badge and list.
        $this->assertSame(1, $this->tracerBadge($tracer));

        $this->actingAs($tracer)
            ->withSession(['signature_setup_skipped' => true])
            ->get('/approvals/tracer/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewCustomers', false)
                ->has('customers.data', 1)
                ->where('customers.data.0.reff_id_pelanggan', $active->reff_id_pelanggan)
            );

        // Cancelled customer with cgp_pending photo is also excluded from CGP review list & stats.
        $this->actingAs($cgp)
            ->withSession(['signature_setup_skipped' => true])
            ->get('/approvals/cgp/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('approvals/ReviewCustomers', false)
                ->has('customers.data', 0)
            );

        $cgpStats = app(PhotoApprovalService::class)->getDashboardStats('cgp');
        $this->assertSame(0, $cgpStats['photos_ready']['total']);
        $this->assertSame(0, $cgpStats['customers_ready']['total']);
    }
}
