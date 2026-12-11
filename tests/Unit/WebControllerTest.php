<?php

namespace Tests\Unit;

use App\Http\Controllers\Web\WebController;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WebControllerTest extends TestCase
{
    /** Exposes the protected helpers of WebController so the test can call them. */
    private WebController $controller;

    /** @var class-string<JsonResource> */
    private string $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->controller = new class extends WebController
        {
            public function __call(string $method, array $arguments): mixed
            {
                return $this->{$method}(...$arguments);
            }
        };

        // A tiny Resource: turns ['name' => 'budi'] into ['label' => 'BUDI'].
        $this->resource = get_class(new class(null) extends JsonResource
        {
            public function toArray($request): array
            {
                return ['label' => strtoupper($this->resource['name'])];
            }
        });

        Route::middleware(StartSession::class)->group(function () {
            Route::get('/__web-controller/render', fn () => $this->controller->render('test/Page', [
                'user' => new $this->resource(['name' => 'budi']),
                'count' => 3,
            ]));
            Route::post('/__web-controller/save', fn () => $this->controller->success('Tersimpan', 'test.target'));
            Route::post('/__web-controller/save-back', fn () => $this->controller->success('Tersimpan'));
            Route::post('/__web-controller/fail', fn () => $this->controller->failure('Gagal menyimpan'));
            Route::get('/__web-controller/target', fn () => 'ok')->name('test.target');
        });

        // Routes added after boot need this so route('test.target') can find the name.
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_render_resolves_resources_and_keeps_other_props(): void
    {
        $this->withHeaders(['X-Inertia' => 'true'])
            ->get('/__web-controller/render')
            ->assertOk()
            ->assertJsonPath('component', 'test/Page')
            // Resolved to a plain array: no {"data": ...} wrapper around the Resource.
            ->assertJsonPath('props.user', ['label' => 'BUDI'])
            ->assertJsonPath('props.count', 3);
    }

    public function test_paginated_resolves_each_item_and_keeps_the_paginator(): void
    {
        $page = new LengthAwarePaginator([['name' => 'budi'], ['name' => 'sari']], total: 12, perPage: 2, currentPage: 3);

        $result = $this->controller->paginated($page, $this->resource);

        $this->assertInstanceOf(LengthAwarePaginator::class, $result);
        $this->assertSame([['label' => 'BUDI'], ['label' => 'SARI']], $result->items());
        $this->assertSame(12, $result->total());
        $this->assertSame(3, $result->currentPage());
    }

    public function test_success_redirects_to_the_named_route_with_a_flash_message(): void
    {
        $this->post('/__web-controller/save')
            ->assertRedirect(route('test.target'))
            ->assertSessionHas('success', 'Tersimpan');
    }

    public function test_success_without_a_route_goes_back(): void
    {
        $this->from('/__web-controller/form')
            ->post('/__web-controller/save-back')
            ->assertRedirect('/__web-controller/form')
            ->assertSessionHas('success', 'Tersimpan');
    }

    public function test_failure_goes_back_with_an_error_and_the_input(): void
    {
        $this->from('/__web-controller/form')
            ->post('/__web-controller/fail', ['title' => 'Halo'])
            ->assertRedirect('/__web-controller/form')
            ->assertSessionHas('error', 'Gagal menyimpan')
            ->assertSessionHasInput('title', 'Halo');
    }
}
