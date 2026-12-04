<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * /up is what the deploy script and uptime monitors poll, so it has to report
 * a lost database connection instead of answering 200 while every page fails.
 */
class HealthCheckTest extends TestCase
{
    public function test_up_returns_200_when_the_database_is_reachable(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_up_returns_500_when_the_database_is_unreachable(): void
    {
        // Debug mode rethrows the exception instead of rendering the 500 page.
        config(['app.debug' => false]);

        // Same failure as the 2026-12-04 outage: the MySQL socket is gone.
        $connection = config('database.default');
        config(["database.connections.{$connection}.unix_socket" => '/nonexistent/mysqld.sock']);
        DB::purge($connection);

        $this->get('/up')->assertStatus(500);
        $this->getJson('/up')->assertStatus(500)->assertJson(['status' => 'down']);
    }
}
