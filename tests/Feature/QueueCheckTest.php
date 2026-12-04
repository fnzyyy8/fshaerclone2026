<?php

namespace Tests\Feature;

use App\Health\QueueCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Health\Enums\Status;
use Spatie\Health\Facades\Health;
use Tests\TestCase;

class QueueCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
    }

    private function failedJob(string $job, Carbon $at): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $job]),
            'exception' => 'RuntimeException: boom',
            'failed_at' => $at,
        ]);
    }

    private function pendingJob(Carbon $availableAt, ?Carbon $reservedAt = null): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => $reservedAt?->getTimestamp(),
            'available_at' => $availableAt->getTimestamp(),
            'created_at' => $availableAt->getTimestamp(),
        ]);
    }

    public function test_ok_when_nothing_failed_and_nothing_waits(): void
    {
        $this->pendingJob(now()->subMinutes(2));

        $this->assertSame(Status::ok()->value, QueueCheck::new()->run()->status->value);
    }

    public function test_fails_on_a_recent_failed_job_and_names_it(): void
    {
        $this->failedJob('App\\Jobs\\SyncJointToGoogleSheets', now()->subMinutes(5));
        $this->failedJob('App\\Jobs\\SyncJointToGoogleSheets', now()->subMinutes(3));

        $result = QueueCheck::new()->run();

        $this->assertSame(Status::failed()->value, $result->status->value);
        $this->assertStringContainsString('2 job gagal', $result->notificationMessage);
        $this->assertStringContainsString('SyncJointToGoogleSheets ×2', $result->notificationMessage);
        $this->assertStringContainsString('queue:failed', $result->notificationMessage);
    }

    public function test_old_failures_do_not_keep_alerting(): void
    {
        $this->failedJob('App\\Jobs\\SyncJointToGoogleSheets', now()->subHours(2));

        $this->assertSame(Status::ok()->value, QueueCheck::new()->run()->status->value);
    }

    public function test_fails_when_jobs_wait_too_long(): void
    {
        $this->pendingJob(now()->subMinutes(15));

        $result = QueueCheck::new()->run();

        $this->assertSame(Status::failed()->value, $result->status->value);
        $this->assertStringContainsString('queue worker mungkin berhenti', $result->notificationMessage);
    }

    public function test_a_job_being_processed_is_not_waiting(): void
    {
        $this->pendingJob(now()->subMinutes(15), reservedAt: now()->subMinute());

        $this->assertSame(Status::ok()->value, QueueCheck::new()->run()->status->value);
    }

    public function test_the_check_is_registered(): void
    {
        $names = collect(Health::registeredChecks())->map->getName();

        $this->assertContains('Queue', $names);
    }
}
