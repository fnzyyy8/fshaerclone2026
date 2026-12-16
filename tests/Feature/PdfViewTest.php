<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /pdf-view: a PDF of this app in a new tab, with the JARS icon. */
class PdfViewTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_it_wraps_a_pdf_of_this_site_with_the_jars_icon(): void
    {
        $this->actingAs($this->user())
            ->get('/pdf-view?src='.urlencode('/projects/1/spk/1?x=1&y=2').'&title=SPK+Pertama')
            ->assertOk()
            ->assertSee('assets/JARS_ICON.png', false)
            ->assertSee('<title>SPK Pertama | JARS</title>', false)
            ->assertSee('src="/projects/1/spk/1?x=1&amp;y=2"', false);
    }

    public function test_the_title_defaults_to_the_file_name(): void
    {
        $this->actingAs($this->user())
            ->get('/pdf-view?src='.urlencode('/storage/BA%20SK.pdf'))
            ->assertSee('<title>BA SK.pdf | JARS</title>', false);
    }

    public function test_it_refuses_another_host(): void
    {
        foreach (['https://evil.test/a.pdf', '//evil.test/a.pdf', '/\\evil.test/a.pdf', 'javascript:alert(1)'] as $src) {
            $this->actingAs($this->user())
                ->getJson('/pdf-view?src='.urlencode($src))
                ->assertStatus(422);
        }
    }

    public function test_it_needs_a_login(): void
    {
        $this->get('/pdf-view?src=/a.pdf')->assertRedirect('/login');
    }
}
