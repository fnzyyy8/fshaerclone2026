<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

/** POST /api/v1/client-errors writes the app's error reports to the `mobile` log. */
class ClientErrorApiTest extends TestCase
{
    use RefreshDatabase;

    private LoggerInterface&MockInterface $mobileLog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mobileLog = Mockery::spy(LoggerInterface::class);
        Log::shouldReceive('channel')->with('mobile')->andReturn($this->mobileLog);
    }

    private function report(array $overrides = []): array
    {
        return array_merge([
            'context' => 'login',
            'name' => 'TypeError',
            'message' => "Cannot read property 'id' of undefined",
            'stack' => 'at signIn (auth.ts:127)',
            'platform' => 'android',
            'app_version' => '1.0.0',
            'update_id' => '01a2510b-7b17-79a8-a07d-3196223d2fcb',
        ], $overrides);
    }

    public function test_guest_report_is_logged_without_a_user(): void
    {
        $this->postJson('/api/v1/client-errors', $this->report())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Laporan error tercatat.');

        $this->mobileLog->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $message === "[login] Cannot read property 'id' of undefined"
                && $context['name'] === 'TypeError'
                && $context['user_id'] === null
                && $context['platform'] === 'android'
                && $context['update_id'] === '01a2510b-7b17-79a8-a07d-3196223d2fcb'
        );
    }

    public function test_report_with_a_valid_token_names_the_user(): void
    {
        $user = User::factory()->create(['username' => 'sk001', 'is_active' => true]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/client-errors', $this->report())->assertCreated();

        $this->mobileLog->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['user_id'] === $user->id && $context['username'] === 'sk001'
        );
    }

    public function test_invalid_report_is_rejected_and_not_logged(): void
    {
        $this->postJson('/api/v1/client-errors', $this->report(['context' => '', 'message' => str_repeat('x', 1001)]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['context', 'message']);

        $this->mobileLog->shouldNotHaveReceived('error');
    }

    public function test_reports_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/client-errors', $this->report())->assertCreated();
        }

        $this->postJson('/api/v1/client-errors', $this->report())->assertStatus(429);
    }
}
