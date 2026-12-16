<?php

namespace Tests\Feature;

use App\Models\DriveConnection;
use App\Models\Project;
use App\Models\User;
use App\Services\DriveConnectionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Stakeholder Google Drive connections: create with an approved email (token made on save),
 * Web App URL + signed ping, approved-account check, disconnect / connect, new token, access.
 */
class DriveConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://script.google.com/macros/s/AKfycbTEST_123/exec';

    private Project $project;

    private User $admin;

    /** The token pasted in the (fake) Apps Script. */
    private string $scriptToken = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['nama_proyek' => 'Proyek A', 'kode_proyek' => 'PA']);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->admin->projects()->attach($this->project->id);
    }

    private function connection(): DriveConnection
    {
        $this->actingAs($this->admin)->post('/admin/drive-connections', [
            'name' => 'PGN Area',
            'approved_email' => 'Stakeholder@Gmail.com',
            'project_ids' => [$this->project->id],
            'contents' => ['documents', 'spreadsheet'],
        ])->assertRedirect();

        return DriveConnection::sole();
    }

    /**
     * The Web App answers a ping as $email, checking the signature like the script does, with
     * the token the connection has now (pasted in the script).
     */
    private function fakeScript(string $email): void
    {
        $this->scriptToken = DriveConnection::sole()->token;
        Http::fake([self::URL => function (HttpRequest $request) use ($email) {
            $data = $request->data();
            $expected = hash_hmac('sha256', "{$data['ts']}.{$data['action']}.{$data['payload']}", $this->scriptToken);
            if (! hash_equals($expected, $data['sig'])) {
                return Http::response(['ok' => false, 'error' => 'Token tidak cocok']);
            }

            return Http::response(['ok' => true, 'email' => $email, 'folder_id' => 'F1', 'folder_url' => 'https://drive.google.com/drive/folders/F1']);
        }]);
    }

    public function test_create_saves_a_token_and_the_page_shows_the_script_with_it(): void
    {
        $connection = $this->connection();

        $this->assertSame('stakeholder@gmail.com', $connection->approved_email);
        $this->assertSame(48, strlen($connection->token));
        $this->assertNotSame($connection->token, $connection->getRawOriginal('token'));   // encrypted at rest
        $this->assertSame(DriveConnection::STATUS_PENDING, $connection->status);

        $this->actingAs($this->admin)->get("/admin/drive-connections/{$connection->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/DriveConnectionShow', false)
                ->where('connection.token', $connection->token)
                ->where('script', fn ($script) => str_contains($script, "const TOKEN = '{$connection->token}';")
                    && str_contains($script, "const ROOT_NAME = 'JARS - PGN Area';")));
    }

    /**
     * Apps Script signs the payload text in its own charset, not UTF-8: a "¶" or "é" in an address
     * gave "Token tidak cocok" for the whole spreadsheet. The payload must travel as plain ASCII
     * (\uXXXX escapes), which both sides sign alike and JSON.parse turns back into the same text.
     */
    public function test_a_payload_with_non_ascii_text_is_sent_as_ascii(): void
    {
        $connection = $this->connection();
        $connection->update(['webapp_url' => self::URL]);
        $this->fakeScript('stakeholder@gmail.com');

        app(DriveConnectionService::class)->send($connection->fresh(), 'sheet', ['alamat' => 'Jl. Kasuari¶ Café']);

        Http::assertSent(function (HttpRequest $request) {
            $payload = $request->data()['payload'];

            return mb_check_encoding($payload, 'ASCII')
                && json_decode($payload, true) === ['alamat' => 'Jl. Kasuari¶ Café'];
        });
    }

    public function test_the_web_app_of_the_approved_account_connects(): void
    {
        $connection = $this->connection();
        $this->fakeScript('stakeholder@gmail.com');

        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/connect", ['webapp_url' => self::URL])
            ->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame(DriveConnection::STATUS_ACTIVE, $connection->status);
        $this->assertSame('stakeholder@gmail.com', $connection->connected_email);
        $this->assertSame('https://drive.google.com/drive/folders/F1', $connection->folder_url);
    }

    public function test_another_google_account_is_refused(): void
    {
        $connection = $this->connection();
        $this->fakeScript('orang.lain@gmail.com');

        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/connect", ['webapp_url' => self::URL])
            ->assertSessionHas('error');

        $connection->refresh();
        $this->assertSame(DriveConnection::STATUS_ERROR, $connection->status);
        $this->assertStringContainsString('orang.lain@gmail.com', $connection->last_error);
    }

    public function test_a_url_that_is_not_an_apps_script_web_app_is_refused(): void
    {
        $connection = $this->connection();

        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/connect", ['webapp_url' => 'https://evil.example.com/exec'])
            ->assertSessionHasErrors('webapp_url');
    }

    public function test_disconnect_connect_and_a_new_token(): void
    {
        $connection = $this->connection();
        $this->fakeScript('stakeholder@gmail.com');
        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/connect", ['webapp_url' => self::URL]);

        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/disconnect")->assertSessionHas('success');
        $this->assertSame(DriveConnection::STATUS_DISCONNECTED, $connection->refresh()->status);

        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/test")->assertSessionHas('success');
        $this->assertSame(DriveConnection::STATUS_ACTIVE, $connection->refresh()->status);

        $old = $connection->token;
        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/token");
        $connection->refresh();
        $this->assertNotSame($old, $connection->token);
        $this->assertSame(DriveConnection::STATUS_PENDING, $connection->status);

        // The script still has the old token: the test fails until its code is replaced.
        $this->actingAs($this->admin)->post("/admin/drive-connections/{$connection->id}/test")->assertSessionHas('error');
        $this->assertSame(DriveConnection::STATUS_ERROR, $connection->refresh()->status);
    }

    public function test_access_is_limited_to_admins_of_the_project(): void
    {
        $connection = $this->connection();

        $otherAdmin = User::factory()->create(['is_active' => true]);
        $otherAdmin->assignRole('admin');
        $this->actingAs($otherAdmin)->get("/admin/drive-connections/{$connection->id}")->assertNotFound();
        $this->actingAs($otherAdmin)->get('/admin/drive-connections')
            ->assertInertia(fn (Assert $page) => $page->component('admin/DriveConnections', false)->has('connections', 0));

        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin)->get('/admin/drive-connections')
            ->assertInertia(fn (Assert $page) => $page->has('connections', 1));

        $tracer = User::factory()->create(['is_active' => true]);
        $tracer->assignRole('tracer');
        $this->actingAs($tracer)->getJson('/admin/drive-connections')->assertForbidden();

        // A project the admin cannot access is refused.
        $other = Project::create(['nama_proyek' => 'Proyek B', 'kode_proyek' => 'PB']);
        $this->actingAs($this->admin)->post('/admin/drive-connections', [
            'name' => 'X', 'approved_email' => 'x@gmail.com', 'project_ids' => [$other->id], 'contents' => ['photos'],
        ])->assertSessionHasErrors('project_ids.0');
    }

    public function test_customer_folder_name(): void
    {
        $this->assertSame('Budi Santoso_00442142', DriveConnection::customerFolder('Budi / Santoso', '00442142'));
        $this->assertSame('151226_Dwi Ayu_00023456', DriveConnection::customerFolder('Dwi Ayu', '00023456', Carbon::parse('2026-12-15 20:00:00', 'UTC')->subHours(10)));
        $this->assertSame('161226_Dwi Ayu_00023456', DriveConnection::customerFolder('Dwi Ayu', '00023456', Carbon::parse('2026-12-15 18:00:00', 'UTC')));
        $this->assertSame('01. SK', DriveConnection::FOLDERS['sk']);
    }
}
