<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\PhotoApproval;
use App\Models\SkConversionValue;
use App\Models\SkData;
use App\Models\User;
use App\Support\Modules\InputModuleRegistry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything the detail page of an input module record (SK, SR, Gas In) shows, as plain
 * arrays for modules/RecordShow.vue. Same content and rules as the old Blade show pages.
 */
class ModuleDetailService
{
    public function __construct(private readonly BaSignatureService $signatures) {}

    /** @return array<string, mixed> */
    public function build(string $module, Model $record, User $user): array
    {
        $record->loadMissing(['calonPelanggan', 'createdBy', 'tracerApprovedBy', 'cgpApprovedBy', 'photoApprovals.tracerUser', 'photoApprovals.cgpUser']);

        $list = InputModuleRegistry::get($module);
        $detail = InputModuleRegistry::detail($module);
        $route = $list['route'];
        $photos = $record->photoApprovals;
        $allowedDocs = $user->allowedDocumentTypes();

        return [
            'id' => $record->id,
            'reff_id_pelanggan' => $record->reff_id_pelanggan,
            'module_status' => $record->module_status,
            'status' => $record->status,
            'info' => [
                'subtitle' => $detail['info_subtitle'],
                'created_by' => $record->createdBy?->name,
                'created_by_role' => $record->createdBy ? Str::headline((string) $record->createdBy->role) : null,
                'date_label' => $list['date_label'],
                'date' => $this->day($record->{$list['date_column']}),
                'date_ago' => $record->{$list['date_column']}?->diffForHumans(),
                'created_at' => $record->created_at?->format('d/m/Y H:i'),
                'created_ago' => $record->created_at?->diffForHumans(),
                'extra' => collect($detail['extra_fields'])
                    ->map(fn (string $label, string $field) => ['label' => $label, 'value' => $record->{$field}])
                    ->filter(fn (array $item) => filled($item['value']))
                    ->values(),
            ],
            'progress' => [
                'tracer_approved_at' => $record->tracer_approved_at?->format('d/m/Y H:i'),
                'cgp_approved_at' => $record->cgp_approved_at?->format('d/m/Y H:i'),
                'tracer_rejected_count' => $photos->whereNotNull('tracer_rejected_at')->count(),
                'cgp_rejected_count' => $photos->whereNotNull('cgp_rejected_at')->count(),
            ],
            'timeline' => $this->timeline($record, $photos, $list['photo_key']),
            'customer' => $this->customer($record),
            'materials' => $this->materials($record),
            'conversions' => $this->conversions($record),
            'photos' => $this->photos($record, $photos),
            'signature' => [
                'title' => $detail['signature_title'],
                'statuses' => $this->signatureStatuses($record->reff_id_pelanggan, $detail['signature_types'], $allowedDocs),
            ],
            'documents' => collect($detail['documents'])
                ->filter(fn (array $doc) => $doc['doc_type'] === null || in_array($doc['doc_type'], $allowedDocs, true))
                // An uploaded image / scan replaces the generated isometric PDF.
                ->reject(fn (array $doc) => in_array($doc['ba_type'], [BaSignature::ISO_SK, BaSignature::ISO_SR], true)
                    && method_exists($record, 'usesIsometricUpload') && $record->usesIsometricUpload())
                ->map(fn (array $doc) => [
                    'label' => $doc['label'],
                    'ba_type' => $doc['ba_type'],
                    'ba_label' => $doc['ba_label'],
                    // The first route parameter (named differently per route) is positional.
                    'url' => route($doc['route'], [
                        $doc['route_key'] === 'id' ? $record->id : $record->reff_id_pelanggan,
                        ...($doc['params'] ?? []),
                    ]),
                ])
                ->values(),
            'workflow' => $this->workflow($record, $route, $user),
            'urls' => [
                'index' => route("{$route}.index"),
                'edit' => $this->canEdit($record, $detail['field_role'], $user) ? route("{$route}.edit", $record->id) : null,
            ],
        ];
    }

    private function canEdit(Model $record, string $fieldRole, User $user): bool
    {
        return $record->canEdit()
            || (in_array($record->module_status, ['draft', 'tracer_review', 'rejected'], true)
                && $user->hasAnyRole(['admin', 'super_admin', $fieldRole, 'tracer']));
    }

    /** @return array<string, mixed>|null */
    private function customer(Model $record): ?array
    {
        $customer = $record->calonPelanggan;
        if (! $customer) {
            return null;
        }

        return [
            'nama_pelanggan' => $customer->nama_pelanggan,
            'no_telepon' => $customer->no_telepon,
            'email' => $customer->email,
            'alamat' => $customer->alamat,
            'kelurahan' => $customer->kelurahan,
            'padukuhan' => $customer->padukuhan,
            'tanggal_registrasi' => $this->day($customer->tanggal_registrasi),
            'status' => $customer->status,
            'progress_status' => $customer->progress_status,
            'url' => route('customers.show', $customer->reff_id_pelanggan),
        ];
    }

    /**
     * Materials above zero (required, then optional), as on the Blade pages. Gas In has none.
     *
     * @return array{items: list<array{label: string, value: mixed, unit: string}>, pipe_total: mixed}|null
     */
    private function materials(Model $record): ?array
    {
        if (! method_exists($record, 'getRequiredMaterialItems')) {
            return null;
        }

        $labels = $record->getMaterialLabels();
        $items = collect([...$record->getRequiredMaterialItems(), ...$record->getOptionalMaterialItems()])
            ->filter(fn ($value) => $value && $value > 0)
            ->map(fn ($value, string $field) => [
                'label' => $labels[$field] ?? Str::headline($field),
                'value' => $value,
                'unit' => str_starts_with($field, 'panjang_') ? 'meter' : 'pcs',
            ])
            ->values()
            ->all();

        $pipe = collect($record->getRequiredMaterialItems())->first(fn ($value, string $field) => str_starts_with($field, 'panjang_pipa'));

        return ['items' => $items, 'pipe_total' => $pipe ?: null];
    }

    // SK only: the filled counts of the project's conversion appliances, in the project's order.
    private function conversions(Model $record): array
    {
        if (! $record instanceof SkData) {
            return [];
        }

        return $record->conversionValues()->with('item')->get()
            ->filter(fn (SkConversionValue $value) => $value->item !== null)
            ->sortBy(fn (SkConversionValue $value) => [$value->item->urutan, $value->item->id])
            ->map(fn (SkConversionValue $value) => [
                'label' => $value->item->nama,
                'value' => $value->jumlah,
                'unit' => $value->item->satuan,
            ])
            ->values()
            ->all();
    }

    /**
     * One entry per configured photo slot, uploaded or not.
     *
     * @param  Collection<int, PhotoApproval>  $photos
     * @return list<array<string, mixed>>
     */
    private function photos(Model $record, Collection $photos): array
    {
        $byField = $photos->keyBy('photo_field_name');
        $slots = [];

        foreach ($record->getSlotCompletionStatus() as $field => $slot) {
            /** @var PhotoApproval|null $photo */
            $photo = $byField->get($field);
            $url = $photo?->photo_url;

            $slots[] = [
                'field' => $field,
                'label' => $slot['label'],
                'required' => (bool) $slot['required'],
                'uploaded_at' => $photo?->created_at?->format('d/m H:i'),
                'url' => $url ?: null,
                'thumb_url' => $url ? app(PhotoThumbnailService::class)->url($photo) : null,
                'status' => $photo?->photo_status,
                'rejection' => match (true) {
                    (bool) $photo?->tracer_rejected_at => $this->rejection('tracer', $photo->tracer_rejected_at, $photo->tracerUser, $photo->tracer_notes),
                    (bool) $photo?->cgp_rejected_at => $this->rejection('cgp', $photo->cgp_rejected_at, $photo->cgpUser, $photo->cgp_notes),
                    default => null,
                },
            ];
        }

        return $slots;
    }

    /**
     * Approvals of the record and the latest photo rejection of each reviewer.
     *
     * @param  Collection<int, PhotoApproval>  $photos
     * @return list<array<string, mixed>>
     */
    private function timeline(Model $record, Collection $photos, string $photoKey): array
    {
        $labels = (array) config("jars_photos.modules.{$photoKey}.slots", []);
        $events = [];

        if ($record->tracer_approved_at) {
            $events[] = ['type' => 'tracer_approved', 'title' => 'Tracer Approval', 'at' => $record->tracer_approved_at->format('d/m/Y H:i'), 'by' => $record->tracerApprovedBy?->name, 'notes' => $record->tracer_notes ?? null, 'photo' => null];
        }
        if ($record->cgp_approved_at) {
            $events[] = ['type' => 'cgp_approved', 'title' => 'CGP Approval', 'at' => $record->cgp_approved_at->format('d/m/Y H:i'), 'by' => $record->cgpApprovedBy?->name, 'notes' => $record->cgp_notes ?? null, 'photo' => null];
        }

        $tracer = $photos->whereNotNull('tracer_rejected_at')->sortByDesc('tracer_rejected_at')->first();
        if ($tracer) {
            $events[] = ['type' => 'tracer_rejected', 'title' => 'Ditolak Tracer', 'at' => $tracer->tracer_rejected_at->format('d/m/Y H:i'), 'by' => $tracer->tracerUser?->name, 'notes' => $tracer->tracer_notes, 'photo' => $labels[$tracer->photo_field_name]['label'] ?? $tracer->photo_field_name];
        }
        $cgp = $photos->whereNotNull('cgp_rejected_at')->sortByDesc('cgp_rejected_at')->first();
        if ($cgp) {
            $events[] = ['type' => 'cgp_rejected', 'title' => 'Ditolak CGP', 'at' => $cgp->cgp_rejected_at->format('d/m/Y H:i'), 'by' => $cgp->cgpUser?->name, 'notes' => $cgp->cgp_notes, 'photo' => $labels[$cgp->photo_field_name]['label'] ?? $cgp->photo_field_name];
        }

        return $events;
    }

    /**
     * Review actions the user may take now, posting to the module's JSON endpoints.
     *
     * @return array{visible: bool, actions: list<array{key: string, url: string}>}
     */
    private function workflow(Model $record, string $route, User $user): array
    {
        $actions = [];
        if ($record->canApproveTracer() && $user->hasAnyRole(['tracer', 'super_admin'])) {
            $actions[] = ['key' => 'approve_tracer', 'url' => route("{$route}.approve-tracer", $record->id)];
            $actions[] = ['key' => 'reject_tracer', 'url' => route("{$route}.reject-tracer", $record->id)];
        }
        if ($record->canApproveCgp() && $user->hasAnyRole(['admin', 'super_admin'])) {
            $actions[] = ['key' => 'approve_cgp', 'url' => route("{$route}.approve-cgp", $record->id)];
            $actions[] = ['key' => 'reject_cgp', 'url' => route("{$route}.reject-cgp", $record->id)];
        }
        if ($record->canSchedule()) {
            $actions[] = ['key' => 'schedule', 'url' => route("{$route}.schedule", $record->id)];
        }
        if ($record->canComplete()) {
            $actions[] = ['key' => 'complete', 'url' => route("{$route}.complete", $record->id)];
        }

        return ['visible' => $user->hasAnyRole(['tracer', 'admin', 'super_admin']), 'actions' => $actions];
    }

    /**
     * @param  list<string>  $types
     * @param  list<string>  $allowedDocs
     * @return array<string, mixed>
     */
    private function signatureStatuses(string $reffId, array $types, array $allowedDocs): array
    {
        $registry = BaSignature::registry();
        $visible = array_values(array_filter($types, fn (string $type) => in_array($registry[$type]['doc_type'] ?? null, $allowedDocs, true)));

        $visible = $this->signatures->withoutScannedIsometrics($reffId, $visible);

        return $visible === [] ? [] : $this->signatures->getStatusForCustomer($reffId, $visible);
    }

    /** @return array{by: string, at: string, user: ?string, notes: ?string} */
    private function rejection(string $by, CarbonInterface $at, ?User $user, ?string $notes): array
    {
        return ['by' => $by, 'at' => $at->format('d/m/Y H:i'), 'user' => $user?->name, 'notes' => $notes];
    }

    /** "01 Desember 2026": Indonesian month names whatever the app locale is. */
    private function day(?CarbonInterface $date): ?string
    {
        return $date?->copy()->locale('id')->translatedFormat('d F Y');
    }
}
