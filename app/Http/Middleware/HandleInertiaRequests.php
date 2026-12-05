<?php

namespace App\Http\Middleware;

use App\Models\Notification;
use App\Services\BaSignatureService;
use App\Services\BroadcastService;
use App\Support\Navigation\SidebarNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Lazy closures: only evaluated when an Inertia page is rendered,
            // so Blade pages pay nothing for this.
            'auth' => [
                'user' => fn () => $request->user()
                    ? [
                        ...$request->user()->only(['id', 'name', 'full_name', 'role']),
                        'roles' => $request->user()->getAllActiveRoles(),
                    ]
                    : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            // Sidebar + header data of shared/layouts/AppLayout.vue, the same
            // data layouts/app.blade.php and layouts/sidebar.blade.php query.
            'layout' => fn () => $request->user() ? $this->layout($request) : null,
            // Pending popups of shared/layouts/components/BroadcastPopup.vue
            // (was components/broadcast-popup.blade.php).
            'broadcasts' => fn () => $request->user()
                ? app(BroadcastService::class)->pendingFor($request->user())->map(fn ($broadcast) => [
                    'id' => $broadcast->id,
                    'title' => $broadcast->title,
                    'message' => $broadcast->message,
                    'image' => $broadcast->image_path ? route('broadcasts.image', $broadcast) : null,
                    'seenUrl' => route('broadcasts.seen', $broadcast),
                ])->values()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function layout(Request $request): array
    {
        $userId = $request->user()->id;
        $navigation = new SidebarNavigation($request->user(), $request);
        $pendingOfficerTasks = app(BaSignatureService::class)->countPendingOfficerTasks($userId);

        return [
            'navigation' => $navigation->items(),
            'footerNavigation' => $navigation->footer($pendingOfficerTasks),
            'unreadNotifications' => Notification::where('user_id', $userId)->where('is_read', false)->count(),
            'recentNotifications' => Notification::where('user_id', $userId)
                ->latest()
                ->take(5)
                ->get(['id', 'title', 'message', 'is_read', 'created_at'])
                ->map(fn (Notification $notification) => [
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => Str::limit($notification->message, 60),
                    'is_read' => (bool) $notification->is_read,
                    'created_at_human' => $notification->created_at?->diffForHumans(),
                ]),
            'pendingOfficerTasks' => $pendingOfficerTasks,
        ];
    }
}
