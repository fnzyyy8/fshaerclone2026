<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiPhotoColumnsDroppedTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_columns_are_gone(): void
    {
        $columns = [
            'photo_approvals' => ['ai_status', 'ai_score', 'ai_checks', 'ai_notes', 'ai_last_checked_at',
                'ai_confidence_score', 'ai_validation_result', 'ai_approved_at'],
            'sk_data' => ['ai_overall_status', 'ai_checked_at'],
            'sr_data' => ['ai_overall_status', 'ai_checked_at'],
            'gas_in_data' => ['ai_overall_status', 'ai_checked_at'],
            'file_storages' => ['ai_status'],
        ];

        foreach ($columns as $table => $names) {
            foreach ($names as $name) {
                $this->assertFalse(Schema::hasColumn($table, $name), "{$table}.{$name} still exists");
            }
        }
    }

    public function test_photo_status_rejects_ai_values(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('photo_status is only an enum on MySQL.');
        }

        $this->expectException(QueryException::class);

        DB::table('photo_approvals')->insert([
            'reff_id_pelanggan' => '920001',
            'module_name' => 'sk',
            'photo_field_name' => 'valve',
            'photo_status' => 'ai_rejected',
        ]);
    }
}
