<?php

namespace App\Services;

use App\Models\CalonPelanggan;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Arr;
// <— TAMBAH INI
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /** Types whose data points at one module's photos of a customer (reff_id_pelanggan + module). */
    public const MODULE_PHOTO_TYPES = [
        'photo_tracer_pending',
        'photo_cgp_pending',
        'photo_approved',
        'photo_rejected',
        'module_completed',
    ];

    /**
     * Buat satu notifikasi untuk user.
     *
     * Wajib: user_id, type, title, message
     * Opsional: priority (low|medium|high|urgent), data (array), is_read (bool), read_at (datetime)
     */

    /**
     * Kirim notifikasi ke admin/role terkait saat ada pendaftaran pelanggan baru.
     *
     * @param  CalonPelanggan  $customer
     * @param array{
     *   roles?: string[],        // default: ['super_admin','admin','tracer'] of the customer's project
     *   user_ids?: int[],        // override penerima spesifik (opsional)
     *   priority?: string,       // low|medium|high|urgent
     *   type?: string,           // default: 'customer_registered'
     *   title?: string|null,     // default: otomatis
     *   message?: string|null,   // default: otomatis
     *   extra?: array            // tambahan data untuk kolom 'data'
     * } $options
     * @return int jumlah notifikasi yang dibuat
     */
    public function createNotification(array $payload): Notification
    {
        // Sanitasi & default
        $data = [
            'user_id' => Arr::get($payload, 'user_id'),
            'type' => trim((string) Arr::get($payload, 'type', 'general')),
            'title' => trim((string) Arr::get($payload, 'title', '')),
            'message' => trim((string) Arr::get($payload, 'message', '')),
            'priority' => $this->normalizePriority(Arr::get($payload, 'priority', 'medium')),
            'data' => Arr::get($payload, 'data', []),
            'is_read' => (bool) Arr::get($payload, 'is_read', false),
            'read_at' => Arr::get($payload, 'read_at'),
        ];

        if (empty($data['user_id'])) {
            throw new \InvalidArgumentException('user_id wajib diisi untuk membuat notifikasi.');
        }
        if ($data['title'] === '' || $data['message'] === '') {
            throw new \InvalidArgumentException('title dan message wajib diisi untuk membuat notifikasi.');
        }

        // Normalisasi read_at
        if ($data['is_read'] && empty($data['read_at'])) {
            $data['read_at'] = now();
        }
        if (! $data['is_read']) {
            $data['read_at'] = null;
        }

        /** @var Notification $notification */
        $notification = DB::transaction(function () use ($data) {
            return Notification::create($data);
        });

        // Optional: kirim ke channel lain (broadcast/telegram/email) di sini jika diperlukan

        return $notification->refresh();
    }

    /**
     * Shorthand method for backward compatibility
     */
    public function create(string $type, string $title, string $message, array $data = [], string $priority = 'medium'): int
    {
        // Send to all admins and tracers by default
        return $this->sendToRoles(
            ['admin', 'super_admin', 'tracer'],
            $type,
            $title,
            $message,
            $priority,
            $data
        );
    }

    public function notifyNewCustomerRegistration(CalonPelanggan $customer, array $options = []): int
    {
        $type = $options['type'] ?? 'customer_registered';
        $priority = $this->normalizePriority($options['priority'] ?? 'medium');

        $title = $options['title'] ?? 'Pendaftaran Calon Pelanggan Baru';
        $message = $options['message'] ?? sprintf(
            'Pelanggan %s (%s) terdaftar dan menunggu proses validasi.',
            $customer->nama_pelanggan ?? '-',
            $customer->reff_id_pelanggan ?? '-'
        );

        // Tentukan penerima
        $recipients = collect();

        if (! empty($options['user_ids']) && is_array($options['user_ids'])) {
            $recipients = User::query()
                ->whereIn('id', $options['user_ids'])
                ->get(['id']);
        } else {
            $roles = $options['roles'] ?? ['super_admin', 'admin', 'tracer'];
            $recipients = $this->getUsersByRoles($roles, $customer->reff_id_pelanggan);
        }

        if ($recipients->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $recipients->map(function ($u) use ($customer, $type, $title, $message, $priority, $options, $now) {
            return [
                'user_id' => $u->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'priority' => $priority,
                'data' => json_encode([
                    'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                    'nama_pelanggan' => $customer->nama_pelanggan,
                    'wilayah_area' => $customer->wilayah_area ?? null,
                    'progress_status' => $customer->progress_status ?? null,
                    'status' => $customer->status ?? null,
                    'link' => $this->customerLink($customer->reff_id_pelanggan),
                    'extra' => $options['extra'] ?? [],
                ]),
                'is_read' => false,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->all();

        // Bulk insert untuk efisiensi
        Notification::insert($rows);

        return count($rows);
    }

    /**
     * Tandai 1 notifikasi user sebagai dibaca.
     *
     * @return bool true jika sukses/perubahan terjadi, false jika notifikasi tidak ditemukan (milik user tsb).
     */
    public function markAsRead(int $notificationId, int $userId): bool
    {
        /** @var Notification|null $n */
        $n = Notification::where('user_id', $userId)->find($notificationId);
        if (! $n) {
            return false;
        }

        if ($n->is_read) {
            return true; // sudah dibaca, anggap sukses
        }

        $n->is_read = true;
        $n->read_at = now();
        $n->save();

        return true;
    }

    // Tambahan di NotificationService (DI DALAM class)

    public function notifyTracerPhotoPending(string $reffId, string $module): int
    {
        $cust = CalonPelanggan::find($reffId);
        $title = 'Foto menunggu review Tracer';
        $message = sprintf(
            'Modul %s untuk %s (%s) siap ditinjau Tracer.',
            strtoupper($module),
            $cust->nama_pelanggan ?? '-',
            $reffId
        );

        return $this->sendToRoles(
            ['tracer', 'admin', 'super_admin'],
            'photo_tracer_pending',
            $title,
            $message,
            'medium',
            [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'link' => $this->customerLink($reffId),
            ]
        );
    }

    /**
     * A customer's position was changed from the app (GPS): admin and super admin are told, with
     * who moved it and how far, so a wrong position can be fixed.
     */
    public function notifyCustomerLocationUpdated(CalonPelanggan $customer, User $by, ?float $movedMeters): int
    {
        $moved = $movedMeters === null
            ? 'lokasi baru'
            : 'berpindah '.($movedMeters >= 1000
                ? number_format($movedMeters / 1000, 1, ',', '.').' km'
                : round($movedMeters).' m');

        return $this->sendToRoles(
            ['admin', 'super_admin'],
            'customer_location_updated',
            'Lokasi pelanggan diperbarui',
            sprintf(
                'Lokasi %s (%s) diperbarui oleh %s dari GPS (%s).',
                $customer->nama_pelanggan ?? '-',
                $customer->reff_id_pelanggan,
                $by->full_name ?: $by->name,
                $moved
            ),
            $movedMeters !== null && $movedMeters > 1000 ? 'high' : 'medium',
            [
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'latitude' => (float) $customer->latitude,
                'longitude' => (float) $customer->longitude,
                'moved_meters' => $movedMeters,
                'link' => $this->customerLink($customer->reff_id_pelanggan),
            ]
        );
    }

    public function notifyAdminCgpReview(string $reffId, string $module): int
    {
        $cust = CalonPelanggan::find($reffId);
        $title = 'Foto menunggu review CGP';
        $message = sprintf(
            'Modul %s untuk %s (%s) menunggu persetujuan CGP.',
            strtoupper($module),
            $cust->nama_pelanggan ?? '-',
            $reffId
        );

        return $this->sendToRoles(
            ['cgp', 'admin', 'super_admin'],
            'photo_cgp_pending',
            $title,
            $message,
            'high',
            [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'link' => $this->customerLink($reffId),
            ]
        );
    }

    public function notifyPhotoApproved(string $reffId, string $module, string $photoField): int
    {
        $cust = CalonPelanggan::find($reffId);
        $title = 'Foto disetujui';
        $message = sprintf(
            'Foto "%s" pada modul %s untuk %s (%s) telah disetujui.',
            $photoField,
            strtoupper($module),
            $cust->nama_pelanggan ?? '-',
            $reffId
        );

        // kirim ke tracer & admin
        return $this->sendToRoles(
            ['tracer', 'admin', 'super_admin'],
            'photo_approved',
            $title,
            $message,
            'medium',
            [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'photo_field' => $photoField,
                'link' => $this->customerLink($reffId),
            ]
        );
    }

    public function notifyPhotoRejection(string $reffId, string $module, string $photoField, string $reason): int
    {
        $cust = CalonPelanggan::find($reffId);
        $title = 'Foto ditolak';
        $message = sprintf(
            'Foto "%s" pada modul %s untuk %s (%s) ditolak. Alasan: %s',
            $photoField,
            strtoupper($module),
            $cust->nama_pelanggan ?? '-',
            $reffId,
            $reason
        );

        // The field workers of this module must re-upload, so they are told first (the module
        // slug is also the worker role: sk, sr, gas_in); the tracer rejected it and knows.
        return $this->sendToRoles(
            [$module, 'admin', 'super_admin'],
            'photo_rejected',
            $title,
            $message,
            'high',
            [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'photo_field' => $photoField,
                'reason' => $reason,
                'link' => $this->customerLink($reffId),
            ]
        );
    }

    /**
     * Batch proses approve/reject berdasarkan action.
     *
     * @param  int[]  $photoIds
     * @param  'tracer_approve'|'tracer_reject'|'cgp_approve'|'cgp_reject'  $action
     * @param  int  $actorUserId
     * @param  array{notes?:?string,reason?:?string}  $payload
     * @return array{total:int,successful:int,failed:int,results:array<int,array{id:int,success:bool,message:string}>}
     */
    public function notifyModuleCompletion(string $reffId, string $module): int
    {
        $cust = CalonPelanggan::find($reffId);
        $title = 'Modul selesai';
        $message = sprintf(
            'Modul %s untuk %s (%s) selesai. Lanjutkan ke tahap berikutnya.',
            strtoupper($module),
            $cust->nama_pelanggan ?? '-',
            $reffId
        );

        // The workers of the next module can start now (SK done: SR, SR done: Gas In).
        $next = ['sk' => ['sr'], 'sr' => ['gas_in']][$module] ?? [];

        return $this->sendToRoles(
            array_merge($next, ['admin', 'super_admin']),
            'module_completed',
            $title,
            $message,
            'medium',
            [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'link' => $this->customerLink($reffId),
            ]
        );
    }

    /**
     * Deletes every notification (read or not) about one module's photos of a customer: pending
     * review, approved, rejected and module completed. Called once those photos are gone
     * ("Batalkan Dokumentasi" or the record deleted), so tracers and admins are no longer
     * pointed at photos that no longer exist.
     *
     * @return int notifications deleted
     */
    public function forgetModulePhotoNotifications(string $reffId, string $module): int
    {
        return Notification::query()
            ->whereIn('type', self::MODULE_PHOTO_TYPES)
            ->where('data->reff_id_pelanggan', $reffId)
            ->where('data->module', $module)
            ->delete();
    }

    /**
     * Active users with one of the roles. With a customer: only those assigned to the customer's
     * project (super admins see every project), so a tracer of another area is not told.
     */
    protected function getUsersByRoles(array $roles, ?string $reffId = null): Collection
    {
        $projectId = $reffId !== null
            ? CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)->value('project_id')
            : null;

        return User::query()
            ->where('is_active', true)
            ->whereHas('userRoles', function ($q) use ($roles) {
                $q->whereIn('role', $roles);
            })
            ->when($projectId !== null, fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('userRoles', fn ($r) => $r->where('role', 'super_admin'))
                ->orWhereHas('projects', fn ($p) => $p->where('projects.id', $projectId))))
            ->get(['id']);
    }

    /**
     * A customer was validated: the SK workers of its project can start, admins are informed.
     */
    public function notifyCustomerValidated(CalonPelanggan $customer): int
    {
        return $this->sendToRoles(
            ['sk', 'admin', 'super_admin'],
            'customer_validated',
            'Pelanggan Divalidasi',
            "Pelanggan {$customer->nama_pelanggan} (ID: {$customer->reff_id_pelanggan}) telah divalidasi. SK bisa dimulai.",
            'medium',
            [
                'reff_id_pelanggan' => $customer->reff_id_pelanggan,
                'customer_id' => $customer->reff_id_pelanggan,
                'link' => $this->customerLink($customer->reff_id_pelanggan),
            ]
        );
    }

    /**
     * Tandai semua notifikasi user sebagai dibaca.
     *
     * @return int jumlah notifikasi yang ditandai dibaca
     */
    public function markAllAsRead(int $userId): int
    {
        return Notification::where('user_id', $userId)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Tandai semua notifikasi belum dibaca yang terkait dengan pelanggan tertentu sebagai dibaca
     * (misalnya saat aplikasi pelanggan dibatalkan agar notif review tidak menggantung).
     */
    public function markCustomerNotificationsAsRead(string $reffId): int
    {
        return Notification::where('is_read', false)
            ->where(function ($q) use ($reffId) {
                $q->where('data->reff_id_pelanggan', $reffId)
                    ->orWhere('data->customer_id', $reffId);
            })
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Statistik ringkas notifikasi user.
     *
     * @return array{
     *   total:int,
     *   unread:int,
     *   read:int,
     *   last_7_days:int,
     *   latest_at:?Carbon,
     *   latest_unread_at:?Carbon
     * }
     */
    public function getUserNotificationStats(int $userId): array
    {
        $base = Notification::where('user_id', $userId);

        $total = (clone $base)->count();
        $unread = (clone $base)->where('is_read', false)->count();
        $read = $total - $unread;
        $last7 = (clone $base)->where('created_at', '>=', now()->subDays(7))->count();
        $latest = (clone $base)->max('created_at');
        $latestUnread = (clone $base)->where('is_read', false)->max('created_at');

        return [
            'total' => (int) $total,
            'unread' => (int) $unread,
            'read' => (int) $read,
            'last_7_days' => (int) $last7,
            'latest_at' => $latest ? Carbon::parse($latest) : null,
            'latest_unread_at' => $latestUnread ? Carbon::parse($latestUnread) : null,
        ];
    }

    /* ========================= Helpers ========================= */

    private function normalizePriority(?string $priority): string
    {
        $allowed = ['low', 'medium', 'high', 'urgent'];
        $p = strtolower((string) $priority);

        return in_array($p, $allowed, true) ? $p : 'medium';
    }

    private function sendToRoles(array $roles, string $type, string $title, string $message, string $priority = 'medium', array $data = []): int
    {
        $recipients = $this->getUsersByRoles($roles, $data['reff_id_pelanggan'] ?? null);
        if ($recipients->isEmpty()) {
            return 0;
        }

        // One insert for every recipient instead of one query each: approvals wait on this.
        $now = now();
        $row = [
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'priority' => $this->normalizePriority($priority),
            'data' => json_encode($data),
            'is_read' => false,
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        try {
            Notification::insert($recipients->map(fn ($user) => ['user_id' => $user->id] + $row)->all());
        } catch (\Exception $e) {
            Log::error('Failed to create notifications', ['type' => $type, 'recipients' => $recipients->count(), 'error' => $e->getMessage()]);

            return 0;
        }

        return $recipients->count();
    }

    private function customerLink(?string $reff): string
    {
        try {
            if ($reff && app('router')->has('customers.show')) {
                return route('customers.show', $reff);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return $reff ? url('/customers/'.$reff) : url('/customers');
    }
}
