<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Tests\TestCase;

// Vue pages follow every internal link with an Inertia visit (resources/js/shared/navigation/interceptLinks.ts).
// HandleInertiaRequests::handle sends the browser to a normal page load when the link lands on
// something that is not an Inertia page (a Blade view, a file), instead of the client showing it in a modal.
class InertiaLinkFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__test/blade-page', fn () => response('<html><body>Blade</body></html>'));
        Route::middleware('web')->get('/__test/inertia-page', fn () => Inertia::render('dashboard/Index'));
        Route::middleware('web')->get('/__test/redirect', fn () => redirect('/__test/inertia-page'));
    }

    private function inertiaHeaders(): array
    {
        // The current asset version, so the visit is not answered with a version-change reload.
        $version = (string) app(HandleInertiaRequests::class)->version(request());

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Requested-With' => 'XMLHttpRequest'];
    }

    public function test_an_inertia_visit_to_a_non_inertia_page_becomes_a_full_page_load(): void
    {
        $this->get('/__test/blade-page?tab=1', $this->inertiaHeaders())
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/__test/blade-page?tab=1'));
    }

    public function test_an_inertia_page_is_answered_as_usual(): void
    {
        $this->get('/__test/inertia-page', $this->inertiaHeaders())
            ->assertOk()
            ->assertHeader('X-Inertia', 'true');
    }

    public function test_a_normal_browser_request_to_a_non_inertia_page_is_untouched(): void
    {
        $this->get('/__test/blade-page')
            ->assertOk()
            ->assertSee('Blade');
    }

    public function test_redirects_are_left_to_inertia(): void
    {
        $this->get('/__test/redirect', $this->inertiaHeaders())
            ->assertRedirect('/__test/inertia-page');
    }
}
