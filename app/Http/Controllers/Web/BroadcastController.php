<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Broadcast\StoreBroadcastRequest;
use App\Http\Resources\Broadcast\BroadcastAdminResource;
use App\Http\Resources\User\UserOptionResource;
use App\Models\Broadcast;
use App\Services\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class BroadcastController extends Controller
{
    public function __construct(private readonly BroadcastService $broadcasts) {}

    public function index(): InertiaResponse
    {
        $broadcasts = $this->broadcasts->adminList()->map(
            fn (Broadcast $broadcast) => (new BroadcastAdminResource($broadcast, $this->broadcasts->progress($broadcast)))->resolve()
        );

        return Inertia::render('admin/Broadcasts', [
            'broadcasts' => $broadcasts,
            'users' => UserOptionResource::collection($this->broadcasts->recipientOptions())->resolve(),
            'durations' => Broadcast::durationOptions(),
        ]);
    }

    public function store(StoreBroadcastRequest $request): RedirectResponse
    {
        $this->broadcasts->create($request->validated(), $request->file('image'), $request->user());

        return redirect()->route('admin.broadcasts.index')->with('success', 'Broadcast dibuat dan akan tampil saat pengguna membuka aplikasi.');
    }

    public function destroy(Broadcast $broadcast): RedirectResponse
    {
        $this->broadcasts->delete($broadcast);

        return redirect()->route('admin.broadcasts.index')->with('success', 'Broadcast dihapus beserta gambar dan riwayat tampilnya.');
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
