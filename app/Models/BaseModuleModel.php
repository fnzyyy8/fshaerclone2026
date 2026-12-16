<?php

namespace App\Models;

use App\Events\ModuleDataChanged;
use App\Services\BaReviewService;
use App\Services\BaSignatureService;
use App\Services\CustomerProgressService;
use App\Services\NotificationService;
use App\Support\Modules\InputModuleRegistry;
use App\Support\ProjectScope;
use App\Support\Realtime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

/**
 * Base untuk semua modul lapangan (SK, SR, MGRT, GasIn, JalurPipa, Penyambungan).
 * - Relasi standar: pelanggan, approver, photoApprovals
 * - Scopes umum: byReff, completed, pendingApproval, status, overallStatus
 * - Agregasi status foto → overall_photo_status → sync ke module_status
 *
 * Catatan:
 * - Child WAJIB implement getModuleName() & getRequiredPhotos() (nama kanonik TANPA suffix _url)
 * - Jika masih ada field lama pakai *_url, override photoFieldAliases() di child
 */
abstract class BaseModuleModel extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        parent::booted();

        // Realtime: open SK / SR / Gas In lists reload (see App\Events\ModuleDataChanged).
        foreach (['created', 'updated', 'deleted'] as $action) {
            static::$action(function (BaseModuleModel $record) use ($action) {
                $module = $record->getModuleName();
                if (isset(ModuleDataChanged::CHANNELS[$module])) {
                    Realtime::send(fn () => ModuleDataChanged::dispatch($module, (string) $record->reff_id_pelanggan, $action));
                }
            });
        }

        static::addGlobalScope('project', function (Builder $builder) {
            if (! ProjectScope::shouldRestrict()) {
                return;
            }

            $module = $builder->getModel()->getModuleName();
            if (! in_array($module, ['sk', 'sr', 'gas_in', 'validasi'], true)) {
                return;
            }

            $ids = ProjectScope::allowedProjectIds();
            if (empty($ids)) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->whereIn($builder->qualifyColumn('reff_id_pelanggan'), function ($sub) use ($ids) {
                $sub->select('reff_id_pelanggan')
                    ->from('calon_pelanggan')
                    ->whereIn('project_id', $ids);
            });
        });
    }

    public const MODULE_STATUSES = [
        'not_started', 'draft', 'tracer_review', 'cgp_review', 'completed', 'rejected',
    ];

    public const OVERALL_PHOTO_STATUSES = [
        'draft', 'tracer_review', 'cgp_review', 'completed', 'rejected',
    ];

    protected array $approvalCasts = [
        'tracer_approved_at' => 'datetime',
        'cgp_approved_at' => 'datetime',
    ];

    public function getCasts(): array
    {
        return array_merge(parent::getCasts(), $this->approvalCasts, [
            'module_status' => 'string',
            'overall_photo_status' => 'string',
        ]);
    }

    // -------------------- Relations --------------------

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(CalonPelanggan::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function tracerApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tracer_approved_by');
    }

    public function cgpApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cgp_approved_by');
    }

    /**
     * Relasi ke detail approval foto untuk modul ini.
     * Dibatasi oleh module_name sesuai implementasi child::getModuleName().
     */
    public function photoApprovals(): HasMany
    {
        return $this->hasMany(PhotoApproval::class, 'reff_id_pelanggan', 'reff_id_pelanggan')
            ->where('module_name', $this->getModuleName());
    }

    /**
     * Relasi ke review Berita Acara (generated BA) untuk modul ini.
     */
    public function baReviews(): HasMany
    {
        return $this->hasMany(BaReview::class, 'reff_id_pelanggan', 'reff_id_pelanggan')
            ->where('module_name', $this->getModuleName());
    }

    // -------------------- Scopes --------------------

    public function scopeByReff($q, string $reff)
    {
        return $q->where('reff_id_pelanggan', $reff);
    }

    public function scopeCompleted($q)
    {
        return $q->where('module_status', 'completed');
    }

    public function scopePendingApproval($q)
    {
        return $q->whereIn('module_status', ['tracer_review', 'cgp_review']);
    }

    public function scopeStatus($q, string $status)
    {
        return $q->where('module_status', $status);
    }

    public function scopeOverallStatus($q, string $status)
    {
        return $q->where('overall_photo_status', $status);
    }

    // -------------------- Foto helpers --------------------

    /**
     * Map alias nama foto lama → nama kanonik (override di child jika perlu).
     * Contoh di SK: ['foto_berita_acara_url' => 'foto_berita_acara', ...]
     */
    protected function photoFieldAliases(): array
    {
        return [];
    }

    /**
     * Hitung ulang overall_photo_status dari tabel photo_approvals sesuai required photos.
     */
    public function recalcOverallPhotoStatus(): string
    {
        $required = collect($this->getRequiredPhotos())->filter()->values();
        if ($required->isEmpty()) {
            return 'completed';
        }

        $aliases = $this->photoFieldAliases();

        $rows = $this->photoApprovals()
            ->get(['photo_field_name', 'photo_status'])
            ->mapWithKeys(function ($r) use ($aliases) {
                $key = $aliases[$r->photo_field_name] ?? $r->photo_field_name;

                return [$key => $r->photo_status];
            });

        $statuses = $rows->only(...$required)->values();

        // Gabungkan status review Berita Acara (generated BA) milik modul ini agar wajib direview Tracer & CGP
        $baStatuses = collect();
        if (BaReviewService::tableExists() && in_array($this->getModuleName(), ['sk', 'sr', 'gas_in'], true)) {
            $baStatuses = $this->baReviews()->pluck('review_status');
        }

        // Check for rejections first (highest priority) - including generated BA rejections
        if (
            $statuses->contains('tracer_rejected') || $statuses->contains('cgp_rejected')
            || $baStatuses->contains('tracer_rejected') || $baStatuses->contains('cgp_rejected')
        ) {
            return 'rejected';
        }

        // ada foto wajib yang belum pernah diupload. Checked after the rejections, so a module
        // rejected by the tracer for missing photos stays rejected (rejectModuleByTracer).
        if ($required->some(fn ($f) => ! isset($rows[$f]))) {
            return 'draft';
        }

        // Photos uploaded but not sent by the field team yet: nothing to review, even when the
        // customer already signed the BA (its review is created at signing, as tracer_pending).
        if ($statuses->contains('draft')) {
            return 'draft';
        }

        // All photos AND all generated BAs CGP approved = completed.
        // BA review is optional: with no generated BA, $baStatuses is empty and every() is true.
        $allPhotosCgpApproved = $statuses->every(fn ($s) => $s === 'cgp_approved');
        $allBaCgpApproved = $baStatuses->every(fn ($s) => $s === 'cgp_approved');
        if ($allPhotosCgpApproved && $allBaCgpApproved) {
            return 'completed';
        }

        // CGP review: ONLY if ALL required photos AND ALL generated BAs are at least cgp_pending
        // (i.e. ALL have been approved by tracer)
        $allTracerApproved = $statuses->every(fn ($s) => in_array($s, ['cgp_pending', 'cgp_approved']))
            && $baStatuses->every(fn ($s) => in_array($s, ['cgp_pending', 'cgp_approved']));
        if ($allTracerApproved && ($statuses->contains('cgp_pending') || $baStatuses->contains('cgp_pending'))) {
            return 'cgp_review';
        }

        // Tracer review: if any photo or generated BA is still waiting for tracer approval
        if (
            $statuses->contains('tracer_pending') || $statuses->contains('tracer_approved')
            || $baStatuses->contains('tracer_pending')
        ) {
            return 'tracer_review';
        }

        return 'draft';
    }

    /**
     * Semua required foto boleh submit jika sudah masuk review tracer (atau lebih).
     */
    public function canSubmit(): bool
    {
        $statuses = collect($this->getAllPhotosStatus())->values();
        if ($statuses->isEmpty()) {
            return true;
        }

        $ok = ['tracer_pending', 'tracer_approved', 'cgp_pending', 'cgp_approved'];

        return $statuses->every(fn ($s) => in_array($s, $ok, true));
    }

    /**
     * Sinkron module_status dari overall_photo_status (1:1 mapping).
     * Also auto-sets tracer_approved_at when all photos are tracer-approved.
     */
    public function syncModuleStatusFromPhotos(bool $save = true): string
    {
        $overall = $this->recalcOverallPhotoStatus();

        $map = [
            'draft' => 'draft',
            'tracer_review' => 'tracer_review',
            'cgp_review' => 'cgp_review',
            'completed' => 'completed',
            'rejected' => 'rejected',
        ];

        $this->overall_photo_status = $overall;
        $this->module_status = $map[$overall] ?? 'draft';

        // Auto-set tracer_approved_at when status becomes cgp_review (all photos tracer-approved)
        // Only set if currently NULL (don't overwrite existing approval)
        if ($overall === 'cgp_review' && is_null($this->tracer_approved_at)) {
            // Get the most recent tracer approval timestamp from photos
            $latestTracerApproval = $this->photoApprovals()
                ->whereNotNull('tracer_approved_at')
                ->orderBy('tracer_approved_at', 'desc')
                ->value('tracer_approved_at');

            if ($latestTracerApproval) {
                $this->tracer_approved_at = $latestTracerApproval;
                // Note: tracer_approved_by is not set here as it could be different users approving different photos
            }
        }

        // Module-level CGP approval once everything is approved, whatever the path (one photo,
        // one BA or the whole module): DriveSyncObserver sends the module to Google Drive on it.
        if ($overall === 'completed' && is_null($this->cgp_approved_at)) {
            $this->tracer_approved_at ??= $this->photoApprovals()->max('tracer_approved_at') ?? now();
            $latestCgp = $this->photoApprovals()->whereNotNull('cgp_approved_at')->latest('cgp_approved_at')->first(['cgp_approved_at', 'cgp_user_id']);
            $this->cgp_approved_at = $latestCgp?->cgp_approved_at ?? now();
            $this->cgp_approved_by ??= $latestCgp?->cgp_user_id;
        }

        if ($save) {
            $this->save();

            // Customer progress follows every module status change (approve, reject, re-upload).
            if (in_array($this->getModuleName(), ['sk', 'sr', 'gas_in'], true)) {
                app(CustomerProgressService::class)->recalc((string) $this->reff_id_pelanggan);
                $this->notifyStatusChange();
            }
        }

        return $this->module_status;
    }

    /**
     * Tells the next actor once the module status has just changed, whatever the path (one photo,
     * one BA or the whole module): in CGP review the CGP of the project, completed the workers of
     * the next module. Never fails the approval.
     */
    private function notifyStatusChange(): void
    {
        if (! $this->wasChanged('module_status')) {
            return;
        }

        try {
            $notifications = app(NotificationService::class);
            $reffId = (string) $this->reff_id_pelanggan;
            match ($this->module_status) {
                'cgp_review' => $notifications->notifyAdminCgpReview($reffId, $this->getModuleName()),
                'completed' => $notifications->notifyModuleCompletion($reffId, $this->getModuleName()),
                default => null,
            };
        } catch (\Throwable $e) {
            Log::warning('Module status notification failed', ['reff' => $this->reff_id_pelanggan, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Latest allowed work date (date rule before_or_equal): today in the easternmost Indonesian
     * time zone, since the app runs in UTC and a field user in WIB/WITA/WIT is ahead of it.
     */
    public static function latestWorkDate(): string
    {
        return now('Asia/Jayapura')->toDateString();
    }

    /**
     * Why the current user may not change this record now, or null when they may.
     * Data (update): the module status (canEdit) and the signed BA of the module's material_lock
     * (InputModuleRegistry). Photos: the status too; a signed BA locks only Gas In photos, since
     * SK / SR still take the signed isometric scan after the customer signed.
     */
    public function editBlockReason(bool $forPhotos = false): ?string
    {
        if (method_exists($this, 'canEdit') && ! $this->canEdit()) {
            return 'Tidak diizinkan untuk mengubah data ini. Status: '.($this->module_status ?? $this->status);
        }

        $module = $this->getModuleName();
        if (! in_array($module, ['sk', 'sr', 'gas_in'], true) || ($forPhotos && $module !== 'gas_in')) {
            return null;
        }

        $lock = app(BaSignatureService::class)->getEditLockStatus(
            (string) $this->reff_id_pelanggan,
            InputModuleRegistry::form($module)['material_lock']
        );

        return $lock['locked'] ? $lock['message'] : null;
    }

    /**
     * Clear module-level approval timestamps when any photo is re-uploaded.
     * This resets the approval progress so tracer/cgp need to re-approve.
     */
    public function clearModuleApprovals(bool $save = true): void
    {
        $this->tracer_approved_at = null;
        $this->tracer_approved_by = null;
        $this->tracer_notes = null;
        $this->cgp_approved_at = null;
        $this->cgp_approved_by = null;
        $this->cgp_notes = null;

        if ($save) {
            $this->save();
        }
    }

    public function getModuleStatusLabelAttribute(): string
    {
        return match ($this->module_status) {
            'not_started' => 'Belum Mulai',
            'draft' => 'Draft',
            'tracer_review' => 'Menunggu Tracer',
            'cgp_review' => 'Menunggu CGP',
            'completed' => 'Selesai',
            'rejected' => 'Ditolak',
            default => ucfirst(str_replace('_', ' ', (string) $this->module_status)),
        };
    }

    public function getOverallPhotoStatusLabelAttribute(): string
    {
        return match ($this->overall_photo_status) {
            'draft' => 'Draft',
            'tracer_review' => 'Menunggu Tracer',
            'cgp_review' => 'Menunggu CGP',
            'completed' => 'Selesai',
            'rejected' => 'Ditolak',
            default => ucfirst(str_replace('_', ' ', (string) $this->overall_photo_status)),
        };
    }

    /**
     * Ambil status tiap foto wajib (key = nama kanonik).
     */
    public function getAllPhotosStatus(): array
    {
        $required = collect($this->getRequiredPhotos())->filter()->values();
        if ($required->isEmpty()) {
            return [];
        }

        $aliases = $this->photoFieldAliases();

        $rows = $this->photoApprovals()
            ->get(['photo_field_name', 'photo_status'])
            ->mapWithKeys(function ($r) use ($aliases) {
                $key = $aliases[$r->photo_field_name] ?? $r->photo_field_name;

                return [$key => $r->photo_status];
            });

        $out = [];
        foreach ($required as $name) {
            $out[$name] = $rows[$name] ?? 'draft';
        }

        return $out;
    }

    /**
     * Get missing required slots for this module instance
     */
    public function getMissingRequiredSlots(): array
    {
        $moduleUpper = strtoupper($this->getModuleName());
        $configSlots = config("aergas_photos.modules.{$moduleUpper}.slots", []);
        $requiredSlots = collect($configSlots)->filter(fn ($slot, $key) => $this->isSlotRequired($key, $slot))->keys();

        $existingSlots = $this->photoApprovals()
            ->pluck('photo_field_name');

        return $requiredSlots->diff($existingSlots)->values()->toArray();
    }

    /**
     * Get completion status for all slots (required + optional)
     */
    public function getSlotCompletionStatus(): array
    {
        $moduleUpper = strtoupper($this->getModuleName());
        $configSlots = config("aergas_photos.modules.{$moduleUpper}.slots", []);

        $existingPhotos = $this->photoApprovals()
            ->get()
            ->keyBy('photo_field_name');

        $result = [];
        foreach ($configSlots as $slotKey => $slotConfig) {
            $photo = $existingPhotos->get($slotKey);

            $result[$slotKey] = [
                'label' => $slotConfig['label'],
                'required' => $this->isSlotRequired($slotKey, $slotConfig),
                'uploaded' => ! is_null($photo),
                'status' => $photo?->photo_status ?? 'missing',
                'photo_id' => $photo?->id,
                'photo_url' => $photo?->photo_url,
                'uploaded_at' => $photo?->uploaded_at?->format('d/m/Y H:i'),
                'approved_by_tracer' => ! is_null($photo?->tracer_approved_at),
                'approved_by_cgp' => ! is_null($photo?->cgp_approved_at),
            ];
        }

        return $result;
    }

    /**
     * Check if all required slots are uploaded
     */
    public function isRequiredSlotsComplete(): bool
    {
        return empty($this->getMissingRequiredSlots());
    }

    /**
     * Get summary completion info
     */
    public function getCompletionSummary(): array
    {
        $moduleUpper = strtoupper($this->getModuleName());
        $configSlots = config("aergas_photos.modules.{$moduleUpper}.slots", []);
        $requiredSlots = collect($configSlots)->filter(fn ($slot, $key) => $this->isSlotRequired($key, $slot));
        $uploadedSlots = $this->photoApprovals()->count();
        $approvedSlots = $this->photoApprovals()->whereNotNull('cgp_approved_at')->count();
        $missingRequired = $this->getMissingRequiredSlots();

        return [
            'total_slots' => count($configSlots),
            'required_slots' => $requiredSlots->count(),
            'optional_slots' => count($configSlots) - $requiredSlots->count(),
            'uploaded_slots' => $uploadedSlots,
            'approved_slots' => $approvedSlots,
            'missing_required' => $missingRequired,
            'is_complete' => empty($missingRequired),
            'completion_percentage' => $requiredSlots->count() > 0
                ? round((($requiredSlots->count() - count($missingRequired)) / $requiredSlots->count()) * 100, 1)
                : 100,
        ];
    }

    /**
     * Slots required in config('aergas_photos') that this record does not need
     * (e.g. the isometric scan when the isometric is drawn in the editor).
     *
     * @return list<string>
     */
    protected function optionalSlots(): array
    {
        return [];
    }

    /** @param  array<string, mixed>  $slot  the slot's config('aergas_photos') entry */
    public function isSlotRequired(string $key, array $slot): bool
    {
        return ($slot['required'] ?? false) && ! in_array($key, $this->optionalSlots(), true);
    }

    // Kontrak yang wajib diimplement oleh child:
    abstract public function getModuleName(): string;

    abstract public function getRequiredPhotos(): array;
}
