<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DriveConnection;
use App\Models\Project;
use App\Models\User;
use App\Services\DriveConnectionService;
use App\Services\DriveSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /admin/drive-connections: stakeholder Google Drive connections (admin, super admin).
 * An admin sees and manages the connections of their own projects; super admin all of them.
 */
class DriveConnectionController extends Controller
{
    public function __construct(
        private readonly DriveConnectionService $drive,
        private readonly DriveSyncService $sync,
    ) {}

    public function index(Request $request): Response
    {
        $connections = $this->visible($request->user())->with('projects:id,nama_proyek')->latest()->get();

        return Inertia::render('admin/DriveConnections', [
            'connections' => $connections->map(fn (DriveConnection $c) => $this->summary($c))->values(),
            'contents' => DriveConnection::CONTENTS,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/DriveConnectionForm', [
            'connection' => null,
            ...$this->formOptions($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $connection = $this->drive->create($this->validated($request), $request->user());

        return redirect()->route('admin.drive-connections.show', $connection)
            ->with('success', 'Koneksi dibuat. Ikuti panduan di bawah untuk memasang Apps Script.');
    }

    /** The connection with its token, the guide and the script to paste. */
    public function show(Request $request, DriveConnection $driveConnection): Response
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $driveConnection->load('projects:id,nama_proyek');

        return Inertia::render('admin/DriveConnectionShow', [
            'connection' => [...$this->summary($driveConnection), 'token' => $driveConnection->token],
            'script' => $this->drive->scriptCode($driveConnection),
            'uploads' => $this->sync->summary($driveConnection),
            'contents' => DriveConnection::CONTENTS,
        ]);
    }

    public function edit(Request $request, DriveConnection $driveConnection): Response
    {
        $this->authorizeConnection($request->user(), $driveConnection);

        return Inertia::render('admin/DriveConnectionForm', [
            'connection' => [
                'id' => $driveConnection->id,
                'name' => $driveConnection->name,
                'approved_email' => $driveConnection->approved_email,
                'contents' => $driveConnection->contents,
                'project_ids' => $driveConnection->projects()->pluck('projects.id'),
            ],
            ...$this->formOptions($request->user()),
        ]);
    }

    public function update(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $this->drive->update($driveConnection, $this->validated($request));

        return redirect()->route('admin.drive-connections.show', $driveConnection)->with('success', 'Koneksi diperbarui.');
    }

    /** Saves the Web App URL and tests it. */
    public function connect(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $data = $request->validate(
            ['webapp_url' => ['required', 'string', 'max:500', 'regex:'.DriveConnectionService::URL_PATTERN]],
            ['webapp_url.regex' => 'URL harus URL Web App Apps Script: https://script.google.com/macros/s/.../exec'],
        );

        $wasActive = $driveConnection->isActive();

        return $this->result($this->drive->connect($driveConnection, $data['webapp_url']), $wasActive);
    }

    /** Tests again and switches it on (also "Sambungkan" after a disconnect). */
    public function test(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $wasActive = $driveConnection->isActive();

        return $this->result($this->drive->test($driveConnection), $wasActive);
    }

    /** Sends every approved document not sent yet (also the ones missed while disconnected). */
    public function sync(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        if (! $driveConnection->isActive()) {
            return back()->with('error', 'Koneksi belum terhubung. Tes atau sambungkan dulu.');
        }
        $count = $this->sync->queueConnection($driveConnection);

        return back()->with('success', "Sinkron {$count} pelanggan masuk antrean. File yang sudah terkirim dilewati.");
    }

    public function retryFailed(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        if (! $driveConnection->isActive()) {
            return back()->with('error', 'Koneksi belum terhubung. Tes atau sambungkan dulu.');
        }
        $count = $this->sync->retryFailed($driveConnection);

        return back()->with('success', $count ? "{$count} kiriman gagal masuk antrean kirim ulang." : 'Tidak ada kiriman yang gagal.');
    }

    public function disconnect(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $this->drive->disconnect($driveConnection);

        return back()->with('success', "Koneksi {$driveConnection->name} diputus. Tidak ada file yang dikirim sampai disambungkan lagi.");
    }

    public function regenerateToken(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $this->drive->regenerateToken($driveConnection);

        return back()->with('success', 'Token baru dibuat; token lama tidak berlaku lagi. Ganti kode Apps Script lalu tes koneksi.');
    }

    public function destroy(Request $request, DriveConnection $driveConnection): RedirectResponse
    {
        $this->authorizeConnection($request->user(), $driveConnection);
        $driveConnection->delete();

        return redirect()->route('admin.drive-connections.index')
            ->with('success', "Koneksi {$driveConnection->name} dihapus. File di Drive stakeholder tidak ikut terhapus.");
    }

    /** Flash of a test; a connection that just became active gets the missing files queued. */
    private function result(DriveConnection $connection, bool $wasActive): RedirectResponse
    {
        if (! $connection->isActive()) {
            return back()->with('error', 'Koneksi gagal: '.$connection->last_error);
        }
        $queued = $wasActive ? 0 : $this->sync->queueConnection($connection);

        return back()->with('success', "Terhubung ke Drive {$connection->connected_email}."
            .($queued ? " {$queued} pelanggan yang sudah di-approve CGP masuk antrean kirim." : ''));
    }

    private function validated(Request $request): array
    {
        $projectIds = $request->user()->accessibleProjects()->pluck('id')->all();

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'approved_email' => ['required', 'email', 'max:255'],
            'contents' => ['required', 'array', 'min:1'],
            'contents.*' => [Rule::in(array_keys(DriveConnection::CONTENTS))],
            'project_ids' => ['required', 'array', 'min:1'],
            'project_ids.*' => ['integer', Rule::in($projectIds)],
        ], [
            'project_ids.required' => 'Pilih minimal satu proyek.',
            'contents.required' => 'Pilih minimal satu isi yang dikirim.',
        ]);
    }

    private function formOptions(User $user): array
    {
        return [
            'projects' => $user->accessibleProjects()->map(fn (Project $p) => ['id' => $p->id, 'nama_proyek' => $p->nama_proyek])->values(),
            'contents' => DriveConnection::CONTENTS,
        ];
    }

    private function summary(DriveConnection $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'approved_email' => $c->approved_email,
            'connected_email' => $c->connected_email,
            'webapp_url' => $c->webapp_url,
            'folder_url' => $c->folder_url,
            'folder_name' => $c->folderName(),
            'contents' => $c->contents,
            'status' => $c->status,
            'projects' => $c->projects->map(fn (Project $p) => ['id' => $p->id, 'nama_proyek' => $p->nama_proyek])->values(),
            'connected_at' => $c->connected_at?->toIso8601String(),
            'last_checked_at' => $c->last_checked_at?->toIso8601String(),
            'last_error' => $c->last_error,
        ];
    }

    /** Super admin: all; admin: connections with at least one of their projects. */
    private function visible(User $user)
    {
        $query = DriveConnection::query();
        if (! $user->isSuperAdmin()) {
            $ids = $user->accessibleProjects()->pluck('id');
            $query->whereHas('projects', fn ($q) => $q->whereIn('projects.id', $ids));
        }

        return $query;
    }

    private function authorizeConnection(User $user, DriveConnection $connection): void
    {
        abort_unless($this->visible($user)->whereKey($connection->id)->exists(), 404);
    }
}
