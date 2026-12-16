<?php

namespace App\Services\Review;

use App\Models\BaseModuleModel;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\User;
use App\Services\BaReviewService;
use App\Services\PhotoThumbnailService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Props of the Vue page approvals/PhotoReview: the photo review of one customer by the
 * tracer (/approvals/tracer/customers/{reff}/photos) or the CGP
 * (/approvals/cgp/customers/{reff}/photos). Was approvals/{tracer,cgp}/photos.blade.php;
 * the rules of what can be approved, rejected or reverted are the ones those pages had.
 */
class PhotoReviewPageService
{
    private const MODULES = ['sk' => 'SK', 'sr' => 'SR', 'gas_in' => 'Gas In'];

    /** Slot order on the CGP page; other slots follow in config order. */
    private const CGP_SLOT_ORDER = ['isometrik_scan', 'pneumatic_start', 'pneumatic_finish', 'valve', 'berita_acara'];

    public function __construct(
        private readonly TracerCustomerReviewService $tracerStatus,
        private readonly CgpCustomerReviewService $cgpStatus,
        private readonly BaReviewService $baReviews,
    ) {}

    /** @return array<string, mixed> */
    public function tracer(CalonPelanggan $customer, User $user): array
    {
        $sequential = $this->tracerStatus->sequentialStatus($customer);
        $baReviews = $this->baReviews->getReviewsByModuleForCustomer($customer);
        $canReplace = $user->hasAnyRole(['admin', 'super_admin']);

        $modules = [];
        foreach (self::MODULES as $key => $label) {
            $available = $key === 'sk' || (bool) ($sequential["{$key}_available"] ?? false);
            $completed = (bool) ($sequential["{$key}_completed"] ?? false);
            $moduleBa = $baReviews[$key] ?? [];

            $photos = $this->tracerPhotos($customer, $key, $available, $canReplace);
            $hasPendingBa = collect($moduleBa)->contains(fn (array $ba) => ! empty($ba['is_generated'])
                && in_array($ba['review_status'] ?? '', ['tracer_pending', 'tracer_rejected', 'cgp_rejected'], true));
            $hasPhotosToApprove = collect($photos)->contains(fn (array $photo) => $photo['can_review']);
            // Only draft photos: the officer has not submitted the module yet.
            $draft = $this->onlyDrafts($customer, $key);

            $modules[] = [
                'key' => $key,
                'label' => $label,
                'title' => strtoupper($key).' Photos',
                'subtitle' => null,
                'photos_title' => null,
                'available' => $available,
                'badge' => match (true) {
                    $completed => ['text' => '✅ Tracer Approved', 'color' => 'success'],
                    ! $available => ['text' => '🔒 Locked - Complete previous steps first', 'color' => 'neutral'],
                    $draft => ['text' => '📝 Draft - belum disubmit petugas', 'color' => 'neutral'],
                    $this->record($customer, $key) === null => ['text' => 'Belum ada data', 'color' => 'neutral'],
                    default => ['text' => '⏳ Pending Review', 'color' => 'warning'],
                },
                'can_approve_all' => $available && ! $completed && ($hasPhotosToApprove || $hasPendingBa),
                'ba_reviews' => $moduleBa,
                'info' => null,
                'materials' => null,
                'photos' => $photos,
                'empty_text' => $draft ? 'Petugas belum submit modul ini; foto muncul setelah disubmit.' : 'Foto akan muncul setelah petugas mengupload',
            ];
        }

        return [
            'review' => $this->review('tracer', $customer, 'Photo Review', [
                'approve_photo' => route('approvals.tracer.approve-photo'),
                'approve_module' => route('approvals.tracer.approve-module'),
                'reject_module' => route('approvals.tracer.reject-module'),
                'approve_ba' => route('approvals.tracer.approve-ba'),
                'replace_photo' => $canReplace ? route('approvals.tracer.replace-photo') : null,
            ]),
            'customer' => $this->customer($customer),
            'progress' => $this->tracerProgress($sequential),
            'completion' => [],
            'modules' => $modules,
        ];
    }

    /** @return array<string, mixed> */
    public function cgp(CalonPelanggan $customer): array
    {
        $status = $this->cgpStatus->cgpStatus($customer);
        $baReviews = $this->baReviews->getReviewsByModuleForCustomer($customer);

        $modules = [];
        $completion = [];
        foreach (self::MODULES as $key => $label) {
            $record = $this->record($customer, $key);
            if (! $record) {
                continue;
            }

            $completion[] = $this->completion($record, $key, $label);

            $ready = (bool) ($status["{$key}_ready"] ?? false);
            $completed = (bool) ($status["{$key}_completed"] ?? false);
            $moduleBa = $baReviews[$key] ?? [];

            $photos = $this->cgpPhotos($customer, $record, $key);
            $hasPendingBa = collect($moduleBa)->contains(fn (array $ba) => ! empty($ba['is_generated']) && ($ba['review_status'] ?? '') === 'cgp_pending');
            $hasPhotosToApprove = collect($photos)->contains(fn (array $photo) => ! $photo['placeholder'] && in_array($photo['status'], ['tracer_approved', 'cgp_pending'], true));

            $modules[] = [
                'key' => $key,
                'label' => $label,
                'title' => $key === 'gas_in' ? 'Gas In Photos' : "{$label} Material & Photos",
                'subtitle' => $key === 'gas_in' ? 'Foto tracer-approved' : 'Ringkasan material dan foto tracer-approved',
                'photos_title' => "{$label} Photos (Tracer Approved)",
                'available' => true,
                'badge' => match (true) {
                    $completed => ['text' => '✅ CGP Approved', 'color' => 'success'],
                    $ready => ['text' => '⏳ Pending CGP Review', 'color' => 'warning'],
                    default => null,
                },
                'can_approve_all' => $ready && ! $completed && ($hasPhotosToApprove || $hasPendingBa),
                'ba_reviews' => $moduleBa,
                'info' => $this->info($record, $key),
                'materials' => $this->materials($record),
                'photos' => $photos,
                'empty_text' => 'Foto akan muncul setelah di-approve oleh Tracer',
            ];
        }

        return [
            'review' => $this->review('cgp', $customer, 'CGP Photo Review', [
                'approve_photo' => route('approvals.cgp.approve-photo'),
                'approve_module' => route('approvals.cgp.approve-module'),
                'reject_module' => null,
                'approve_ba' => route('approvals.cgp.approve-ba'),
                'revert_ba' => route('approvals.cgp.revert-ba'),
                'revert_photo' => route('approvals.cgp.revert-approval'),
                'replace_photo' => null,
            ]),
            'customer' => $this->customer($customer),
            'progress' => $this->cgpProgress($status),
            'completion' => $completion,
            'modules' => $modules,
        ];
    }

    /**
     * "Recent Approved Photos" of the tracer / CGP dashboard (approvals/ReviewDashboard).
     *
     * @param  iterable<PhotoApproval>  $photos
     * @return list<array{id: int, title: string, subtitle: string, approved_ago: string|null}>
     */
    public function activities(iterable $photos, string $reviewer): array
    {
        $rows = [];
        foreach ($photos as $photo) {
            $module = (string) $photo->module_name;
            $isCustomer = (bool) $photo->reff_id_pelanggan;

            $rows[] = [
                'id' => $photo->id,
                'title' => $isCustomer ? $photo->reff_id_pelanggan : 'Jalur Photo',
                'subtitle' => $isCustomer
                    ? implode(' - ', [
                        $photo->pelanggan?->nama_pelanggan ?? 'N/A',
                        self::MODULES[$module] ?? Str::headline($module),
                        config('aergas_photos.modules.'.strtoupper($module).".slots.{$photo->photo_field_name}.label") ?? Str::headline((string) $photo->photo_field_name),
                    ])
                    : Str::headline($module).' - '.str_replace(['foto_', '_'], ['', ' '], (string) $photo->photo_field_name),
                'approved_ago' => $photo->{"{$reviewer}_approved_at"}?->diffForHumans(),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, string|null>  $urls
     * @return array<string, mixed>
     */
    private function review(string $reviewer, CalonPelanggan $customer, string $title, array $urls): array
    {
        return [
            'reviewer' => $reviewer,
            'title' => "{$title} - {$customer->reff_id_pelanggan}",
            'list_url' => route("approvals.{$reviewer}.customers"),
            'urls' => [
                'approve_photo' => null,
                'approve_module' => null,
                'reject_module' => null,
                'approve_ba' => null,
                'revert_ba' => null,
                'revert_photo' => null,
                'replace_photo' => null,
                ...$urls,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function customer(CalonPelanggan $customer): array
    {
        return [
            'reff_id_pelanggan' => $customer->reff_id_pelanggan,
            'nama_pelanggan' => $customer->nama_pelanggan,
            'alamat' => $customer->alamat,
            'no_telepon' => $customer->no_telepon,
            'kelurahan' => $customer->kelurahan,
            'padukuhan' => $customer->padukuhan,
            'tanggal_registrasi' => $customer->tanggal_registrasi?->translatedFormat('d F Y'),
            'status' => $customer->status,
            'progress_status' => $customer->progress_status,
        ];
    }

    /**
     * @param  array<string, mixed>  $sequential  TracerCustomerReviewService::sequentialStatus()
     * @return list<array{key: string, label: string, state: string, text: string}>
     */
    private function tracerProgress(array $sequential): array
    {
        $steps = [];
        foreach (self::MODULES as $key => $label) {
            [$state, $text] = match (true) {
                (bool) ($sequential["{$key}_completed"] ?? false) => ['approved', "{$label} Completed"],
                $key === 'sk' => ['ready', 'SK Pending'],
                (bool) ($sequential["{$key}_available"] ?? false) => ['available', "{$label} Available"],
                default => ['locked', "{$label} Locked"],
            };
            $steps[] = ['key' => $key, 'label' => $label, 'state' => $state, 'text' => $text];
        }

        return $steps;
    }

    /**
     * @param  array<string, mixed>  $status  CgpCustomerReviewService::cgpStatus()
     * @return list<array{key: string, label: string, state: string, text: string}>
     */
    private function cgpProgress(array $status): array
    {
        $steps = [];
        foreach (self::MODULES as $key => $label) {
            [$state, $text] = match (true) {
                (bool) ($status["{$key}_completed"] ?? false) => ['approved', "{$label} Approved by CGP"],
                (bool) ($status["{$key}_ready"] ?? false) => ['ready', "{$label} Ready for CGP"],
                (bool) ($status["{$key}_in_progress"] ?? false) => ['in_progress', "{$label} In Progress"],
                (bool) ($status["{$key}_waiting_tracer"] ?? false) => ['waiting', "{$label} Waiting Tracer"],
                default => ['none', "{$label} Not Ready"],
            };
            $steps[] = ['key' => $key, 'label' => $label, 'state' => $state, 'text' => $text];
        }

        return $steps;
    }

    /**
     * Tracer: every uploaded photo, plus a placeholder for each required slot not uploaded.
     * Without SK/SR/Gas In data only the uploaded photos are listed.
     *
     * @return list<array<string, mixed>>
     */
    private function tracerPhotos(CalonPelanggan $customer, string $module, bool $available, bool $canReplace): array
    {
        // Draft photos are not submitted yet (the officer has not sent the module): not shown,
        // and a module with only drafts shows no slots at all (nothing to review or reject).
        if ($this->onlyDrafts($customer, $module)) {
            return [];
        }
        $uploaded = PhotoApproval::where('module_name', $module)
            ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('photo_status', '!=', 'draft')
            ->with(['tracerUser', 'cgpUser'])
            ->orderBy('photo_field_name')
            ->get();

        $record = $this->record($customer, $module);
        if ($record) {
            $byField = $uploaded->keyBy('photo_field_name');
            $rows = [];
            foreach ($record->getSlotCompletionStatus() as $field => $slot) {
                $photo = $byField->get($field);
                if ($photo || $slot['required']) {
                    $rows[] = $this->photo($photo, $module, $field, $slot);
                }
            }
        } else {
            $rows = $uploaded->map(fn (PhotoApproval $photo) => $this->photo($photo, $module, $photo->photo_field_name))->all();
        }

        return array_map(function (array $row) use ($available, $canReplace) {
            $approved = $row['tracer']['approved_at'] !== null;
            $rejectedNotUpdated = $row['tracer']['rejected_at'] !== null && ! $row['updated_after_rejection'];
            // A draft photo is not submitted yet (the officer has not sent the module): not reviewable.

            return [
                ...$row,
                'can_review' => ! $row['placeholder'] && $available && ! $approved && ! $rejectedNotUpdated,
                'waiting_reupload' => ! $row['placeholder'] && $available && ! $approved && $rejectedNotUpdated,
                'can_reject_module' => $row['placeholder'] && $available,
                'can_revert' => false,
                'can_replace' => ! $row['placeholder'] && $canReplace,
            ];
        }, $rows);
    }

    /**
     * CGP: every configured slot, in CGP_SLOT_ORDER; the latest photo of a slot once the
     * tracer approved it, otherwise a placeholder.
     *
     * @return list<array<string, mixed>>
     */
    private function cgpPhotos(CalonPelanggan $customer, BaseModuleModel $record, string $module): array
    {
        $ready = PhotoApproval::where('module_name', $module)
            ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->whereIn('photo_status', ['tracer_approved', 'cgp_pending', 'cgp_approved', 'cgp_rejected'])
            ->with(['tracerUser', 'cgpUser'])
            ->get()
            ->groupBy('photo_field_name')
            ->map(fn (Collection $photos) => $photos->sortByDesc('id')->first());

        $order = array_flip(self::CGP_SLOT_ORDER);
        $rows = collect($record->getSlotCompletionStatus())
            ->map(fn (array $slot, string $field) => $this->photo($ready->get($field), $module, $field, $slot))
            ->sortBy(fn (array $row) => $order[Str::slug($row['field'], '_')] ?? PHP_INT_MAX)
            ->values()
            ->all();

        return array_map(fn (array $row) => [
            ...$row,
            'can_review' => ! $row['placeholder'] && $row['cgp']['approved_at'] === null && $row['cgp']['rejected_at'] === null
                && in_array($row['status'], ['tracer_approved', 'cgp_pending'], true),
            'waiting_reupload' => false,
            'can_reject_module' => false,
            'can_revert' => ! $row['placeholder'] && $row['cgp']['approved_at'] !== null,
            'can_replace' => false,
        ], $rows);
    }

    /**
     * @param  array{label?: string, required?: bool}  $slot
     * @return array<string, mixed>
     */
    private function photo(?PhotoApproval $photo, string $module, string $field, array $slot = []): array
    {
        $label = $slot['label'] ?? config('aergas_photos.modules.'.strtoupper($module).".slots.{$field}.label") ?? Str::headline($field);
        $url = $photo ? (trim((string) $photo->photo_url) ?: null) : null;
        $mime = strtolower((string) $photo?->getAttribute('mime_type'));
        $isPdf = $url !== null && (str_contains($mime, 'pdf') || str_contains(strtolower($url), '.pdf'));
        $thumb = $url !== null ? app(PhotoThumbnailService::class)->url($photo) : null;

        return [
            'id' => $photo?->id,
            'module' => $module,
            'field' => $field,
            'label' => $label,
            'required' => (bool) ($slot['required'] ?? false),
            'placeholder' => $photo === null,
            'url' => $url,
            // A PDF has an image thumbnail only when one was made; the PDF itself is no thumbnail.
            'thumb_url' => $isPdf && $thumb === $url ? null : $thumb,
            'is_pdf' => $isPdf,
            'status' => $photo?->photo_status,
            'tracer' => $this->decision($photo?->tracer_approved_at, $photo?->tracer_rejected_at, $photo?->tracerUser, $photo?->tracer_notes),
            'cgp' => $this->decision($photo?->cgp_approved_at, $photo?->cgp_rejected_at, $photo?->cgpUser, $photo?->cgp_notes),
            'updated_after_rejection' => $photo?->tracer_rejected_at !== null && $photo->updated_at !== null && $photo->updated_at->gt($photo->tracer_rejected_at),
        ];
    }

    /** @return array{approved_at: string|null, rejected_at: string|null, user: string|null, notes: string|null} */
    private function decision(?CarbonInterface $approvedAt, ?CarbonInterface $rejectedAt, ?User $user, ?string $notes): array
    {
        return [
            'approved_at' => $approvedAt?->format('d/m/Y H:i'),
            'rejected_at' => $rejectedAt?->format('d/m/Y H:i'),
            'user' => $user?->name,
            'notes' => $notes ?: null,
        ];
    }

    /** The module has uploaded photos, all still drafts: the officer has not submitted it. */
    private function onlyDrafts(CalonPelanggan $customer, string $module): bool
    {
        $statuses = PhotoApproval::where('module_name', $module)
            ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->distinct()->pluck('photo_status');

        return $statuses->isNotEmpty() && $statuses->every(fn ($status) => $status === 'draft');
    }

    private function record(CalonPelanggan $customer, string $module): ?BaseModuleModel
    {
        return match ($module) {
            'sk' => $customer->skData,
            'sr' => $customer->srData,
            'gas_in' => $customer->gasInData,
            default => null,
        };
    }

    /** "Slot Completion Status" card of the CGP page. @return array<string, mixed> */
    private function completion(BaseModuleModel $record, string $module, string $label): array
    {
        $summary = $record->getCompletionSummary();
        $slots = $record->getSlotCompletionStatus();

        return [
            'key' => $module,
            'label' => $label,
            'percentage' => $summary['completion_percentage'],
            'is_complete' => $summary['is_complete'],
            'total_slots' => $summary['total_slots'],
            'required_slots' => $summary['required_slots'],
            'uploaded_slots' => $summary['uploaded_slots'],
            'approved_slots' => $summary['approved_slots'],
            'missing_required' => array_map(fn (string $field) => $slots[$field]['label'] ?? $field, $summary['missing_required']),
            'slots' => array_values(array_map(fn (array $slot) => [
                'label' => $slot['label'],
                'required' => $slot['required'],
                'state' => match (true) {
                    ! $slot['uploaded'] => 'missing',
                    $slot['approved_by_cgp'] => 'cgp',
                    $slot['approved_by_tracer'] => 'tracer',
                    $slot['status'] === 'draft' => 'draft',
                    default => 'process',
                },
            ], $slots)),
        ];
    }

    /** "SK / SR / Gas In Information" block of the CGP page. @return array<string, mixed> */
    private function info(BaseModuleModel $record, string $module): array
    {
        $dateField = match ($module) {
            'sk' => ['tanggal_instalasi', 'Tanggal Instalasi'],
            'sr' => ['tanggal_pemasangan', 'Tanggal Pemasangan'],
            default => ['tanggal_gas_in', 'Tanggal Gas In'],
        };
        $date = $record->{$dateField[0]};
        $creator = $record->createdBy;

        return [
            'created_by' => $creator?->name,
            'created_by_role' => $creator ? Str::headline((string) ($creator->role ?? '')) : null,
            'date_label' => $dateField[1],
            'date' => $date?->translatedFormat('d F Y'),
            'date_relative' => $date?->diffForHumans(),
            // module_status: the legacy status column stays draft through the review.
            'status' => $record->module_status,
            'created_at' => $record->created_at?->format('d/m/Y H:i'),
            'created_at_relative' => $record->created_at?->diffForHumans(),
        ];
    }

    /**
     * Materials above zero (required, then optional) and the pipe length. Gas In has none.
     *
     * @return array{items: list<array{label: string, value: float, unit: string}>, pipe_total: float|null}|null
     */
    private function materials(BaseModuleModel $record): ?array
    {
        if (! method_exists($record, 'getRequiredMaterialItems')) {
            return null;
        }

        $labels = $record->getMaterialLabels();
        $required = $record->getRequiredMaterialItems();
        $items = collect([...$required, ...$record->getOptionalMaterialItems()])
            ->map(fn ($value) => (float) ($value ?? 0))
            ->filter(fn (float $value) => $value > 0)
            ->map(fn (float $value, string $field) => [
                'label' => $labels[$field] ?? Str::headline($field),
                'value' => $value,
                'unit' => str_contains($field, 'panjang_') ? 'meter' : 'pcs',
            ])
            ->values()
            ->all();

        $pipe = collect($required)->first(fn ($value, string $field) => str_starts_with($field, 'panjang_pipa'));

        return ['items' => $items, 'pipe_total' => $pipe ? (float) $pipe : null];
    }
}
