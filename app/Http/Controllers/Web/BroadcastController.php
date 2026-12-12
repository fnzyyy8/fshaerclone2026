<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Broadcast\StoreBroadcastRequest;
use App\Http\Resources\Broadcast\BroadcastAdminResource;
use App\Http\Resources\Broadcast\BroadcastRecipientOptionResource;
use App\Models\Broadcast;
use App\Models\Project;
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

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $broadcasts = $this->broadcasts->adminList($user)->map(
            fn (Broadcast $broadcast) => new BroadcastAdminResource($broadcast, $this->broadcasts->progress($broadcast))->resolve()
        );

        return $this->render('admin/Broadcasts', [
            // Not "broadcasts": that name is the shared prop of the popups (HandleInertiaRequests).
            'broadcastList' => $broadcasts,
            'users' => BroadcastRecipientOptionResource::collection($this->broadcasts->recipientOptions($user)),
            'projects' => $this->broadcasts->projectOptions($user)->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->nama_proyek,
            ])->values(),
            // Only a super admin may address every active account.
            'canTargetAll' => $user->isSuperAdmin(),
            'durations' => Broadcast::durationOptions(),
        ]);
    }

    public function store(StoreBroadcastRequest $request): RedirectResponse
    {
        $this->broadcasts->create($request->validated(), $request->file('image'), $request->user());

        return $this->success('Broadcast has been created.', 'admin.broadcasts.index');
    }

    public function destroy(Request $request, Broadcast $broadcast): RedirectResponse
    {
        // An admin deletes only broadcasts of their projects, never a super admin's.
        abort_unless($this->broadcasts->canManage($broadcast, $request->user()), 403);

        $this->broadcasts->delete($broadcast);

        return $this->success('Broadcast has been deleted.', 'admin.broadcasts.index');
    }

    /** Called by the web popup (BroadcastPopup.vue) when a user closes it. */
    public function seen(Request $request, Broadcast $broadcast): JsonResponse
    {
        return response()->json(['recorded' => $this->broadcasts->markSeen($broadcast, $request->user())]);
    }

    /** Images are served through this route so only addressed users (and whoever manages the broadcast) can load them. */
    public function image(Request $request, Broadcast $broadcast): Response
    {
        $path = $this->broadcasts->imagePathFor($broadcast, $request->user());
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }
}
