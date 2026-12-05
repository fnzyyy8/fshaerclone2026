<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImportPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_simple_import_pages_render_with_flashed_results(): void
    {
        $this->actingAs($this->admin())
            ->withSession(['coordinate_import_results' => ['success' => 2, 'updated' => 1, 'not_found' => 3, 'failed' => [['row' => 4]]]])
            ->get('/imports/coordinates')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('imports/SimpleImport', false)
                ->where('title', 'Import Koordinat Pelanggan')
                ->where('results.2.value', 3)
                ->where('results.3.value', 1)
                ->where('reportUrl', null)
            );

        $this->actingAs($this->admin())
            ->get('/imports/calon-pelanggan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('imports/SimpleImport', false)->where('results', null));
    }

    public function test_evidence_page_renders(): void
    {
        $this->actingAs($this->admin())
            ->get('/imports/evidence')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('imports/Evidence', false)
                ->where('importUrl', route('imports.evidence.import'))
            );
    }

    public function test_old_berita_acara_form_redirects_to_evidence(): void
    {
        $this->actingAs($this->admin())->get('/imports/sk-berita-acara')->assertRedirect(route('imports.evidence.form'));
    }

    public function test_evidence_import_validation_answers_json(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/imports/evidence', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file', 'drive_folder_link', 'module']);
    }

    public function test_customer_bulk_page_renders_columns_and_preview(): void
    {
        $this->actingAs($this->admin())
            ->withSession(['import_preview' => ['message' => 'Preview: 1 data', 'temp_file' => 'temp-imports/x.xlsx', 'force_update' => false]])
            ->get(route('customers.import-bulk-data.form'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('imports/CustomerBulk', false)
                ->has('allowedColumns')
                ->where('preview.temp_file', 'temp-imports/x.xlsx')
                ->where('results', null)
            );
    }
}
