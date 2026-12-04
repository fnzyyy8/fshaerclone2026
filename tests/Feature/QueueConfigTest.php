<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Production runs jobs on the database queue (aergas-prod-queue container).
 * These settings keep jobs from running twice or on unsaved rows.
 */
class QueueConfigTest extends TestCase
{
    private const JOBS_DIR = __DIR__.'/../../app/Jobs';

    public function test_database_queue_waits_for_the_transaction_to_commit(): void
    {
        $this->assertTrue(config('queue.connections.database.after_commit'));
    }

    public function test_retry_after_is_longer_than_every_job_timeout(): void
    {
        $retryAfter = config('queue.connections.database.retry_after');

        foreach (glob(self::JOBS_DIR.'/*.php') as $file) {
            $class = 'App\\Jobs\\'.basename($file, '.php');
            $timeout = (new \ReflectionClass($class))->getDefaultProperties()['timeout'] ?? null;

            if ($timeout !== null) {
                $this->assertGreaterThan($timeout, $retryAfter, "retry_after must exceed {$class}::\$timeout");
            }
        }
    }
}
