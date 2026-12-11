<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Base for web (Inertia) Controllers: the web twin of Api\ApiController. */
abstract class WebController extends Controller
{
    /** @param array<string, mixed> $props */
    protected function render(string $page, array $props = []): InertiaResponse
    {
        $props = array_map(fn (mixed $value) => $value instanceof JsonResource ? $value->resolve() : $value, $props);

        return Inertia::render($page, $props);
    }

    /** @param class-string<JsonResource> $resource */
    protected function paginated(LengthAwarePaginator $page, string $resource): LengthAwarePaginator
    {
        return $page->through(fn (mixed $item) => new $resource($item)->resolve());

    }

    /** Redirects to the named route (or back when none is given) with a success flash message. */
    protected function success(string $message, ?string $route = null, mixed $parameters = []): RedirectResponse
    {
        $redirect = $route ? redirect()->route($route, $parameters) : back();

        return $redirect->with('success', $message);
    }

    /** Goes back to the previous page with an error flash message and the submitted input kept. */
    protected function failure(string $message): RedirectResponse
    {
        return back()->with('error', $message)->withInput();
    }
}
