<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\User;
use App\Services\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class BroadcastController extends Controller
{
    /** Display durations offered in the form, counted from the moment the broadcast is created. */
    public const DURATIONS = [
        '1h' => ['label' => '1 jam', 'minutes' => 60],
        '6h' => ['label' => '6 jam', 'minutes' => 360],
        '1d' => ['label' => '1 hari', 'minutes' => 1440],
        '3d' => ['label' => '3 hari', 'minutes' => 4320],
        '7d' => ['label' => '7 hari', 'minutes' => 10080],
        '14d' => ['label' => '14 hari', 'minutes' => 20160],
        '30d' => ['label' => '30 hari', 'minutes' => 43200],
        'custom' => ['label' => 'Sampai tanggal tertentu', 'minutes' => null],
    ];

    /** Times are entered and shown in WIB; the app itself stores UTC. */
    public const DISPLAY_TZ = 'Asia/Jakarta';

    public function __construct(private BroadcastService $broadcasts) {}

    public function index(): InertiaResponse
    {
        $broadcasts = Broadcast::query()
            ->with('creator:id,name,full_name')
            ->withCount('recipients')
            ->latest()
            ->get()
            ->map(fn (Broadcast $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'message' => $b->message,
                'image' => $b->image_path ? route('broadcasts.image', $b) : null,
                'is_once' => $b->isOnce(),
                'expired' => $b->expires_at->isPast(),
                'audience_label' => $b->audience === Broadcast::AUDIENCE_ALL ? 'Semua akun aktif' : $b->recipients_count.' akun dipilih',
                'progress' => $this->broadcasts->progress($b),
                'expires_at' => $b->expires_at->copy()->setTimezone(self::DISPLAY_TZ)->translatedFormat('d M Y H:i'),
                'creator' => $b->creator?->full_name ?: $b->creator?->name ?: '-',
            ]);

        $users = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'full_name', 'username'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->full_name ?: $u->name, 'username' => $u->username]);

        return Inertia::render('admin/Broadcasts', [
            'broadcasts' => $broadcasts,
            'users' => $users,
            'durations' => collect(self::DURATIONS)->map(fn ($d, $key) => ['value' => $key, 'label' => $d['label']])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000', 'required_without:image'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'required_without:message'],
            'display_mode' => ['required', Rule::in([Broadcast::MODE_ONCE, Broadcast::MODE_EVERY_LOGIN])],
            'duration' => ['required', Rule::in(array_keys(self::DURATIONS))],
            'expires_at' => ['nullable', 'required_if:duration,custom', 'date_format:Y-m-d\TH:i'],
            'audience' => ['required', Rule::in([Broadcast::AUDIENCE_ALL, Broadcast::AUDIENCE_SELECTED])],
            'recipients' => ['nullable', 'required_if:audience,selected', 'array', 'min:1'],
            'recipients.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
        ], [
            'message.required_without' => 'Isi pesan atau unggah gambar (minimal salah satu).',
            'image.required_without' => 'Isi pesan atau unggah gambar (minimal salah satu).',
            'expires_at.required_if' => 'Pilih tanggal berakhir.',
            'recipients.required_if' => 'Pilih minimal satu akun penerima.',
            'recipients.min' => 'Pilih minimal satu akun penerima.',
        ]);

        $minutes = self::DURATIONS[$validated['duration']]['minutes'];
        if ($minutes === null) {
            $expiresAt = Carbon::createFromFormat('Y-m-d\TH:i', $validated['expires_at'], self::DISPLAY_TZ)->utc();

            if ($expiresAt->lte(now()) || $expiresAt->gt(now()->addYear())) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Tanggal berakhir harus setelah sekarang dan maksimal 1 tahun ke depan.',
                ]);
            }
        } else {
            $expiresAt = now()->addMinutes($minutes);
        }
        $validated['expires_at'] = $expiresAt;

        $this->broadcasts->create($validated, $request->file('image'), $request->user());

        return redirect()->route('admin.broadcasts.index')->with('success', 'Broadcast dibuat dan akan tampil saat pengguna membuka aplikasi.');
    }

    public function destroy(Broadcast $broadcast): RedirectResponse
    {
        $this->broadcasts->delete($broadcast);

        return redirect()->route('admin.broadcasts.index')->with('success', 'Broadcast dihapus beserta gambar dan riwayat tampilnya.');
    }

    /** Called when a user closes the popup. */
    public function seen(Request $request, Broadcast $broadcast): JsonResponse
    {
        $recorded = $this->broadcasts->markSeen($broadcast, $request->user());

        return response()->json(['recorded' => $recorded]);
    }

    /** Images are served through this route so only addressed users (and super admins) can load them. */
    public function image(Request $request, Broadcast $broadcast): Response
    {
        $user = $request->user();
        $allowed = $user->isSuperAdmin()
            || Broadcast::query()->whereKey($broadcast->id)->active()->forUser($user)->exists();

        abort_unless($allowed && $broadcast->image_path, 404);

        $disk = Storage::disk(Broadcast::IMAGE_DISK);
        abort_unless($disk->exists($broadcast->image_path), 404);

        return response()->file($disk->path($broadcast->image_path), [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
