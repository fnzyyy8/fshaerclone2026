<?php

namespace Database\Seeders;

use App\Models\PhotoApproval;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PhotoApprovalSeeder extends Seeder
{
    public function run()
    {
        $tracer = User::where('role', 'tracer')->first();
        $admin = User::where('role', 'admin')->first();

        $photoApprovals = [
            // SK Data AER001 - Pending Tracer Review
            [
                'reff_id_pelanggan' => 'AER001',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_berita_acara_url',
                'photo_url' => '/storage/sk/AER001/foto_berita_acara.jpg',
                'photo_status' => 'tracer_pending',
            ],
            [
                'reff_id_pelanggan' => 'AER001',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_pneumatic_sk_url',
                'photo_url' => '/storage/sk/AER001/foto_pneumatic_sk.jpg',
                'photo_status' => 'tracer_pending',
            ],
            [
                'reff_id_pelanggan' => 'AER001',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_valve_krunchis_url',
                'photo_url' => '/storage/sk/AER001/foto_valve_krunchis.jpg',
                'photo_status' => 'tracer_pending',
            ],
            [
                'reff_id_pelanggan' => 'AER001',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_isometrik_sk_url',
                'photo_url' => '/storage/sk/AER001/foto_isometrik_sk.jpg',
                'photo_status' => 'tracer_pending',
            ],

            // SK Data AER002 - Completed (CGP Approved)
            [
                'reff_id_pelanggan' => 'AER002',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_berita_acara_url',
                'photo_url' => '/storage/sk/AER002/foto_berita_acara.jpg',
                'tracer_user_id' => $tracer->id,
                'tracer_approved_at' => Carbon::now()->subDays(6),
                'tracer_notes' => 'Foto dokumen jelas dan lengkap',
                'cgp_user_id' => $admin->id,
                'cgp_approved_at' => Carbon::now()->subDays(5),
                'cgp_notes' => 'Approved - sesuai standar',
                'photo_status' => 'cgp_approved',
            ],
            [
                'reff_id_pelanggan' => 'AER002',
                'module_name' => 'sk',
                'photo_field_name' => 'foto_pneumatic_sk_url',
                'photo_url' => '/storage/sk/AER002/foto_pneumatic_sk.jpg',
                'tracer_user_id' => $tracer->id,
                'tracer_approved_at' => Carbon::now()->subDays(6),
                'tracer_notes' => 'Proses pneumatic terlihat professional',
                'cgp_user_id' => $admin->id,
                'cgp_approved_at' => Carbon::now()->subDays(5),
                'cgp_notes' => 'Good quality work',
                'photo_status' => 'cgp_approved',
            ],

            // SR Data AER002 - Completed
            [
                'reff_id_pelanggan' => 'AER002',
                'module_name' => 'sr',
                'photo_field_name' => 'foto_pneumatic_start_sr_url',
                'photo_url' => '/storage/sr/AER002/foto_pneumatic_start.jpg',
                'tracer_user_id' => $tracer->id,
                'tracer_approved_at' => Carbon::now()->subDays(5),
                'tracer_notes' => 'Starting point SR terlihat baik',
                'cgp_user_id' => $admin->id,
                'cgp_approved_at' => Carbon::now()->subDays(4),
                'cgp_notes' => 'Perfect execution',
                'photo_status' => 'cgp_approved',
            ],

            // Photo with rejection example
            [
                'reff_id_pelanggan' => 'AER005',
                'module_name' => 'mgrt',
                'photo_field_name' => 'foto_mgrt_url',
                'photo_url' => '/storage/mgrt/AER005/foto_mgrt_rejected.jpg',
                'photo_status' => 'tracer_rejected',
                'rejection_reason' => 'Image quality too low, MGRT device not clearly identifiable',
            ],
        ];

        foreach ($photoApprovals as $data) {
            PhotoApproval::create($data);
        }

        $this->command->info('Created '.count($photoApprovals).' photo approval records successfully.');
    }
}
