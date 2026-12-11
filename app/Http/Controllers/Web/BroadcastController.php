<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Broadcast\StoreBroadcastRequest;
use App\Http\Resources\Broadcast\BroadcastAdminResource;
use App\Http\Resources\User\UserOptionResource;
use App\Models\Broadcast;
use App\Services\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class BroadcastController extends WebController
{
    public function __construct(
        private readonly BroadcastService $broadcasts
    ) {}

    public function index(): InertiaResponse
    {
        $broadcasts = $this->broadcasts->adminList()->map(
            fn (Broadcast $broadcast) => new BroadcastAdminResource($broadcast, $this->broadcasts->progress($broadcast))->resolve()
        );

        return $this->render('admin/Broadcasts', [
            'broadcasts' => $broadcasts,
            'users' => UserOptionResource::collection($this->broadcasts->recipientOptions()),
            'durations' => Broadcast::durationOptions(),
        ]);
    }

    public function store(StoreBroadcastRequest $request): RedirectResponse
    {
        $this->broadcasts->create($request->validated(), $request->file('image'), $request->user());

        return $this->success('Broadcast has been created.', 'admin.broadcasts.index');
    }

    public function destroy(Broadcast $broadcast): RedirectResponse
    {
        $this->broadcasts->delete($broadcast);

        return $this->success('Broadcast has been deleted.', 'admin.broadcasts.index');
    }

    /** Called by the web popup (BroadcastPopup.vue) when a user closes it. */
    public function seen(Request $request, Broadcast $broadcast): JsonResponse
    {
        return response()->json(['recorded' => $this->broadcasts->markSeen($broadcast, $request->user())]);
    }

    /** Images are served through this route so only addressed users (and super admins) can load them. */
    public function image(Request $request, Broadcast $broadcast): Response
    {
        $path = $this->broadcasts->imagePathFor($broadcast, $request->user());
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }
}
