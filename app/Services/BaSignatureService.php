<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\IsometricDrawing;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use App\Support\Signature\SvgSignatureRasterizer;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BaSignatureService
{
    /**
     * Ambil tanda tangan untuk kombinasi pelanggan + jenis BA tertentu.
     * Tidak pernah memakai ulang tanda tangan dari BA lain.
     */
    public function getSignature(
        string $reffId,
        string $baType,
        string $signerRole = BaSignature::ROLE_PELANGGAN
    ): ?BaSignature {
        $signature = BaSignature::where('reff_id_pelanggan', $reffId)
            ->where('ba_type', $baType)
            ->where('signer_role', $signerRole)
            ->first();

        if ($signature && ! $signature->fileExists()) {
            return null;
        }

        return $signature;
    }

    /**
     * Cek apakah pengeditan gambar isometrik / material terkunci karena sudah ada tanda tangan aktif.
     *
     * @param  array<int, string>  $baTypes
     * @return array{locked: bool, signed_types: array<int, string>, message: ?string}
     */
    public function getEditLockStatus(string $reffId, array $baTypes): array
    {
        if (empty($reffId) || empty($baTypes)) {
            return ['locked' => false, 'signed_types' => [], 'message' => null];
        }

        $signatures = BaSignature::where('reff_id_pelanggan', $reffId)
            ->whereIn('ba_type', $baTypes)
            ->get();

        $signedLabels = [];
        foreach ($signatures as $sig) {
            if ($sig->fileExists()) {
                $label = BaSignature::shortLabelFor($sig->ba_type);
                if (! in_array($label, $signedLabels, true)) {
                    $signedLabels[] = $label;
                }
            }
        }

        if (empty($signedLabels)) {
            return ['locked' => false, 'signed_types' => [], 'message' => null];
        }

        $list = implode(', ', $signedLabels);

        return [
            'locked' => true,
            'signed_types' => $signedLabels,
            'message' => "Terkunci karena dokumen ({$list}) sudah ditandatangani. Hapus/batalkan tanda tangan terlebih dahulu melalui Admin/Super Admin sebelum mengedit.",
        ];
    }

    /**
     * Cek apakah pelanggan sudah menandatangani BA spesifik ini.
     */
    public function hasSignature(
        string $reffId,
        string $baType,
        string $signerRole = BaSignature::ROLE_PELANGGAN
    ): bool {
        return $this->getSignature($reffId, $baType, $signerRole) !== null;
    }

    /**
     * Pastikan BA spesifik ini sudah ditandatangani, atau lempar exception yang jelas.
     */
    public function requireSignature(
        string $reffId,
        string $baType,
        string $signerRole = BaSignature::ROLE_PELANGGAN
    ): BaSignature {
        $signature = $this->getSignature($reffId, $baType, $signerRole);

        if (! $signature) {
            $label = BaSignature::labelFor($baType);
            throw new \RuntimeException(
                "Pelanggan wajib menandatangani {$label} terlebih dahulu sebelum dokumen dapat dicetak/diunduh."
            );
        }

        return $signature;
    }

    /**
     * Cek apakah BA sudah boleh di-preview & ditandatangani (sudah masuk prosesnya & detail material sudah diisi).
     *
     * @return array{ready: bool, reason: ?string}
     */
    public function checkReadiness(CalonPelanggan|string $customer, string $baType): array
    {
        if (is_string($customer)) {
            $customer = CalonPelanggan::with(['skData', 'srData', 'gasInData'])
                ->where('reff_id_pelanggan', $customer)
                ->first();
        } else {
            $customer->loadMissing(['skData', 'srData', 'gasInData']);
        }

        if (! $customer) {
            return ['ready' => false, 'reason' => 'Data pelanggan tidak ditemukan.'];
        }

        if (in_array($baType, [BaSignature::BA_SK, BaSignature::ISO_SK], true)) {
            $sk = $customer->skData;
            if (! $sk) {
                return ['ready' => false, 'reason' => 'Belum masuk tahap SK. Buat data SK terlebih dahulu.'];
            }

            $materialFields = [
                'panjang_pipa_gl_medium_m',
                'qty_elbow_1_2_galvanis',
                'qty_sockdraft_galvanis_1_2',
                'qty_ball_valve_1_2',
                'qty_nipel_selang_1_2',
                'qty_elbow_reduce_3_4_1_2',
                'qty_long_elbow_3_4_male_female',
                'qty_klem_pipa_1_2',
                'qty_double_nipple_1_2',
                'qty_seal_tape',
                'qty_tee_1_2',
            ];
            $hasMaterial = false;
            foreach ($materialFields as $field) {
                if ((float) ($sk->{$field} ?? 0) > 0) {
                    $hasMaterial = true;
                    break;
                }
            }

            if (! $hasMaterial) {
                return ['ready' => false, 'reason' => 'Detail material SK belum diisi. Lengkapi material SK terlebih dahulu.'];
            }
            if ($missing = $this->missingPhotos($customer->reff_id_pelanggan, 'sk', $sk->getRequiredPhotos())) {
                return ['ready' => false, 'reason' => $missing];
            }

            if ($baType === BaSignature::ISO_SK) {
                if ($sk->usesIsometricUpload()) {
                    return ['ready' => false, 'reason' => 'Isometrik SK memakai gambar / scan upload, tidak perlu tanda tangan digital.'];
                }
                $hasIso = IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->where('module_name', 'sk')
                    ->exists();
                if (! $hasIso) {
                    return ['ready' => false, 'reason' => 'Gambar Isometrik SK belum dibuat/disimpan. Buat dan simpan gambar isometrik terlebih dahulu di halaman Edit SK.'];
                }
            }

            return ['ready' => true, 'reason' => null];
        }

        if (in_array($baType, [BaSignature::BA_SR, BaSignature::BA_MGRT, BaSignature::ISO_SR], true)) {
            $sr = $customer->srData;
            if (! $sr) {
                return ['ready' => false, 'reason' => 'Belum masuk tahap SR. Buat data SR terlebih dahulu.'];
            }

            $materialFields = [
                'qty_tapping_saddle',
                'qty_coupler_20mm',
                'panjang_pipa_pe_20mm_m',
                'qty_elbow_90x20',
                'qty_transition_fitting',
                'panjang_pondasi_tiang_sr_m',
                'panjang_pipa_galvanize_3_4_m',
                'qty_klem_pipa',
                'qty_ball_valve_3_4',
                'qty_double_nipple_3_4',
                'qty_long_elbow_3_4',
                'qty_regulator_service',
                'qty_coupling_mgrt',
                'qty_meter_gas_rumah_tangga',
                'panjang_casing_1_inch_m',
                'qty_sealtape',
                'panjang_pipa_pe',
                'panjang_casing_crossing_sr',
            ];
            $hasMaterial = false;
            foreach ($materialFields as $field) {
                if ((float) ($sr->{$field} ?? 0) > 0) {
                    $hasMaterial = true;
                    break;
                }
            }

            if (! $hasMaterial) {
                return ['ready' => false, 'reason' => 'Detail material SR belum diisi. Lengkapi material SR terlebih dahulu.'];
            }
            if ($missing = $this->missingPhotos($customer->reff_id_pelanggan, 'sr', $sr->getRequiredPhotos())) {
                return ['ready' => false, 'reason' => $missing];
            }

            if ($baType === BaSignature::ISO_SR) {
                if ($sr->usesIsometricUpload()) {
                    return ['ready' => false, 'reason' => 'Isometrik SR memakai gambar / scan upload, tidak perlu tanda tangan digital.'];
                }
                $hasIso = IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->where('module_name', 'sr')
                    ->exists();
                if (! $hasIso) {
                    return ['ready' => false, 'reason' => 'Gambar Isometrik SR belum dibuat/disimpan. Buat dan simpan gambar isometrik terlebih dahulu di halaman Edit SR.'];
                }
            }

            return ['ready' => true, 'reason' => null];
        }

        if ($baType === BaSignature::BA_GAS_IN) {
            $gasIn = $customer->gasInData;
            if (! $gasIn) {
                return ['ready' => false, 'reason' => 'Belum masuk tahap Gas In. Buat data Gas In terlebih dahulu.'];
            }
            if (! $gasIn->tanggal_gas_in) {
                return ['ready' => false, 'reason' => 'Detail tanggal Gas In belum diisi. Lengkapi data Gas In terlebih dahulu.'];
            }
            if ($missing = $this->missingPhotos($customer->reff_id_pelanggan, 'gas_in', $gasIn->getRequiredPhotos())) {
                return ['ready' => false, 'reason' => $missing];
            }

            return ['ready' => true, 'reason' => null];
        }

        return ['ready' => true, 'reason' => null];
    }

    /**
     * Ringkasan status tanda tangan untuk semua BA yang tersedia bagi 1 pelanggan.
     *
     * @param  array<int, string>|null  $onlyTypes
     * @return array<string, array<string, mixed>>
     */
    /**
     * A BA is signed only after the module's photos are taken (Dokumentasi): every required slot
     * uploaded, a draft counts, a rejected one does not. The isometric scan is not required: it
     * replaces the Isometrik BA (withoutScannedIsometrics). Returns the "not ready" reason, or null.
     *
     * @param  array<int, string>  $slots  the module's required photos (getRequiredPhotos)
     */
    private function missingPhotos(string $reffId, string $module, array $slots): ?string
    {
        $slots = array_values(array_diff($slots, ['isometrik_scan']));
        $taken = PhotoApproval::where('reff_id_pelanggan', $reffId)
            ->where('module_name', $module)
            ->whereIn('photo_field_name', $slots)
            ->whereNotIn('photo_status', ['tracer_rejected', 'cgp_rejected'])
            ->where('photo_url', '!=', '')
            ->pluck('photo_field_name')
            ->all();
        $missing = array_values(array_diff($slots, $taken));
        if ($missing === []) {
            return null;
        }

        $configKey = strtoupper($module);
        $labels = array_map(
            fn (string $slot) => config("aergas_photos.modules.{$configKey}.slots.{$slot}.label", $slot),
            $missing,
        );
        $moduleLabel = ['sk' => 'SK', 'sr' => 'SR', 'gas_in' => 'Gas In'][$module];

        return implode(', ', $labels).' belum diambil. Lengkapi Dokumentasi '.$moduleLabel.' terlebih dahulu.';
    }

    /**
     * Leaves out the Isometrik SK / SR of a customer whose isometric sheet was scanned (photo slot
     * isometrik_scan, signed on paper) and not rejected: there is nothing left to sign digitally.
     * With an isometric source chosen on the SK / SR form, the source decides instead:
     * "aplikasi" keeps the signature, "gambar" / "scan" leave it out.
     * For the signature lists (web, app); reviews keep using every type.
     *
     * @param  array<int, string>  $types
     * @return array<int, string>
     */
    public function withoutScannedIsometrics(string $reffId, array $types): array
    {
        $isoModules = [BaSignature::ISO_SK => 'sk', BaSignature::ISO_SR => 'sr'];
        $asked = array_intersect_key($isoModules, array_flip($types));
        if ($asked === []) {
            return $types;
        }

        $scanned = PhotoApproval::where('reff_id_pelanggan', $reffId)
            ->whereIn('module_name', array_values($asked))
            ->where('photo_field_name', 'isometrik_scan')
            ->whereNotIn('photo_status', ['tracer_rejected', 'cgp_rejected'])
            ->where('photo_url', '!=', '')
            ->pluck('module_name')
            ->all();

        // Source chosen on the SK / SR form (HasIsometricSource); null = before the choice.
        $models = ['sk' => SkData::class, 'sr' => SrData::class];
        $sources = [];
        foreach (array_unique(array_values($asked)) as $module) {
            $sources[$module] = $models[$module]::where('reff_id_pelanggan', $reffId)->value('isometric_source');
        }

        $hidden = fn (string $module): bool => match ($sources[$module] ?? null) {
            SkData::ISO_SOURCE_APP => false,
            SkData::ISO_SOURCE_IMAGE, SkData::ISO_SOURCE_SCAN => true,
            default => in_array($module, $scanned, true),
        };

        return array_values(array_filter(
            $types,
            fn (string $type) => ! isset($asked[$type]) || ! $hidden($asked[$type]),
        ));
    }

    public function getStatusForCustomer(
        string $reffId,
        ?array $onlyTypes = null,
        string $signerRole = BaSignature::ROLE_PELANGGAN
    ): array {
        $registry = BaSignature::registry();
        $types = $onlyTypes ? array_values(array_intersect(array_keys($registry), $onlyTypes)) : array_keys($registry);

        $existing = BaSignature::where('reff_id_pelanggan', $reffId)
            ->where('signer_role', $signerRole)
            ->whereIn('ba_type', $types)
            ->with('signedBy:id,name,full_name')
            ->get()
            ->keyBy('ba_type');

        $officerExisting = BaSignature::where('reff_id_pelanggan', $reffId)
            ->where('signer_role', BaSignature::ROLE_PETUGAS)
            ->whereIn('ba_type', $types)
            ->with('signedBy:id,name,full_name')
            ->get()
            ->keyBy('ba_type');

        $reviewMap = app(BaReviewService::class)->getStatusMapForCustomer($reffId, $types);
        $customerModel = CalonPelanggan::with(['skData', 'srData', 'gasInData'])
            ->where('reff_id_pelanggan', $reffId)
            ->first();

        $result = [];
        foreach ($types as $type) {
            $meta = $registry[$type];
            /** @var BaSignature|null $sig */
            $sig = $existing->get($type);
            $signed = $sig !== null && $sig->fileExists();

            /** @var BaSignature|null $offSig */
            $offSig = $officerExisting->get($type);
            $officerSigned = $offSig !== null && $offSig->fileExists();

            $readiness = $customerModel
                ? $this->checkReadiness($customerModel, $type)
                : ['ready' => false, 'reason' => 'Data pelanggan tidak ditemukan.'];

            $result[$type] = [
                'ba_type' => $type,
                'label' => $meta['label'],
                'short_label' => $meta['short_label'],
                'module' => $meta['module'],
                'doc_type' => $meta['doc_type'],
                'signed' => $signed,
                'can_preview_and_sign' => $readiness['ready'],
                'blocked_reason' => $readiness['reason'],
                'signer_name' => $signed ? $sig->signer_name : null,
                'signed_at' => $signed && $sig->signed_at ? $sig->signed_at->toIso8601String() : null,
                'signed_at_formatted' => $signed && $sig->signed_at ? $sig->signed_at->format('d/m/Y H:i') : null,
                // The customer read the offline preview on the phone, not the official BA.
                'signed_on_preview' => $signed && $sig->signed_on_preview,
                'signed_by' => $signed ? ($sig->signedBy?->full_name ?: $sig->signedBy?->name) : null,
                'image_url' => $signed
                    ? route('signatures.image', ['customer' => $reffId, 'baType' => $type, 'v' => $sig->updated_at?->timestamp ?? time()])
                    : null,
                'preview_url' => route('signatures.preview', ['customer' => $reffId, 'baType' => $type]),
                'is_officer_signable' => BaSignature::isOfficerSignable($type),
                'officer_function_label' => BaSignature::officerFunctionLabel($type),
                'officer_signed' => $officerSigned,
                'officer_signer_name' => $officerSigned ? $offSig->signer_name : null,
                'officer_signed_at_formatted' => $officerSigned && $offSig->signed_at ? $offSig->signed_at->format('d/m/Y H:i') : null,
                'review' => $reviewMap[$type] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Simpan tanda tangan PNG (data URI base64) untuk BA spesifik.
     * $signedAt: when the customer really signed (the app signs offline and sends later); default now.
     */
    public function saveSignature(
        string $reffId,
        string $baType,
        string $base64Data,
        ?string $signerName = null,
        string $signerRole = BaSignature::ROLE_PELANGGAN,
        ?int $userId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?CarbonInterface $signedAt = null,
        bool $onPreview = false,
    ): BaSignature {
        if (! BaSignature::isValidType($baType)) {
            throw ValidationException::withMessages([
                'ba_type' => ['Jenis Berita Acara tidak valid: '.$baType],
            ]);
        }

        $customer = CalonPelanggan::find($reffId);
        if (! $customer) {
            throw ValidationException::withMessages([
                'reff_id_pelanggan' => ['Data pelanggan tidak ditemukan.'],
            ]);
        }

        $binary = $this->decodeSignaturePng($base64Data);

        $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reffId);
        $relativeDir = "signatures/{$safeReffId}";
        $absoluteDir = storage_path('app/'.$relativeDir);

        if (! is_dir($absoluteDir) && ! mkdir($absoluteDir, 0755, true) && ! is_dir($absoluteDir)) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
        }

        $filename = sprintf('%s_%s.png', $baType, $signerRole);
        $relativePath = "{$relativeDir}/{$filename}";
        $absolutePath = storage_path('app/'.$relativePath);

        if (file_put_contents($absolutePath, $binary) === false) {
            throw new \RuntimeException('Gagal menyimpan file tanda tangan.');
        }

        $resolvedName = trim((string) $signerName);
        if ($resolvedName === '') {
            $resolvedName = $customer->nama_pelanggan;
        }

        $signature = BaSignature::updateOrCreate(
            [
                'reff_id_pelanggan' => $reffId,
                'ba_type' => $baType,
                'signer_role' => $signerRole,
            ],
            [
                'signer_name' => $resolvedName,
                'signature_path' => $relativePath,
                'signed_at' => $signedAt ?? now(),
                'signed_on_preview' => $onPreview,
                'signed_by_user_id' => $userId,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
            ]
        );

        Log::info('BA signature saved', [
            'reff_id_pelanggan' => $reffId,
            'ba_type' => $baType,
            'signer_role' => $signerRole,
            'signed_by_user_id' => $userId,
        ]);

        // Setiap BA yang ditandatangani (atau ditandatangani ulang) wajib direview Tracer & CGP
        app(BaReviewService::class)->ensureReviewForGeneratedBa(
            reffId: $reffId,
            baType: $baType,
            userId: $userId,
            resetIfReviewed: true
        );

        $this->freezeAfterResponse($reffId, $baType);
        $this->submitModuleWhenFullySigned($reffId, $baType, $userId);

        return $signature;
    }

    /**
     * Sends the module's draft photos to the tracer once its documentation is complete: every
     * required photo uploaded and every BA of the module signed by the customer and, where the
     * BA has one, by the officer. An isometric BA replaced by an uploaded drawing does not count
     * (withoutScannedIsometrics). Never fails the signature: a refusal is only logged.
     *
     * @return int photos sent (0 when something is still missing)
     */
    public function submitModuleWhenFullySigned(string $reffId, string $baType, ?int $userId): int
    {
        $module = BaSignature::registry()[$baType]['module'] ?? null;
        $models = ['sk' => SkData::class, 'sr' => SrData::class, 'gas_in' => GasInData::class];
        if ($userId === null || ! isset($models[$module])) {
            return 0;
        }

        try {
            $record = $models[$module]::where('reff_id_pelanggan', $reffId)->first();
            $hasDrafts = PhotoApproval::where('reff_id_pelanggan', $reffId)
                ->where('module_name', $module)
                ->where('photo_status', 'draft')
                ->exists();
            if (! $record || ! $hasDrafts || $record->getMissingRequiredSlots() !== []) {
                return 0;
            }

            $types = array_keys(array_filter(BaSignature::registry(), fn (array $meta) => $meta['module'] === $module));
            foreach ($this->withoutScannedIsometrics($reffId, $types) as $type) {
                if (! $this->hasSignature($reffId, $type, BaSignature::ROLE_PELANGGAN)) {
                    return 0;
                }
                if (BaSignature::isOfficerSignable($type) && ! $this->hasSignature($reffId, $type, BaSignature::ROLE_PETUGAS)) {
                    return 0;
                }
            }

            $sent = app(PhotoApprovalService::class)->submitDrafts($record, $userId);
            Log::info('Module sent for review after its BA were signed', [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'photos' => $sent,
            ]);

            return $sent;
        } catch (\Throwable $e) {
            Log::warning('Module not sent for review after signing', [
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Freezes the document's PDF once all its signatures are in (CustomerDocumentService),
     * after the response is sent so signing does not wait for the PDF.
     */
    protected function freezeAfterResponse(string $reffId, string $baType): void
    {
        dispatch(fn () => app(CustomerDocumentService::class)->freezeIfSigned($reffId, $baType))->afterResponse();
    }

    /**
     * Hapus tanda tangan untuk BA tertentu.
     * Aturan berantai: tanda tangan pelanggan TIDAK dapat dibatalkan selama tanda tangan
     * pembuat dokumen (petugas) untuk BA tersebut masih aktif (kecuali forceCascade = true
     * saat penghapusan dokumen/pelanggan).
     */
    public function deleteSignature(
        string $reffId,
        string $baType,
        string $signerRole = BaSignature::ROLE_PELANGGAN,
        bool $forceCascade = false
    ): bool {
        $signature = BaSignature::where('reff_id_pelanggan', $reffId)
            ->where('ba_type', $baType)
            ->where('signer_role', $signerRole)
            ->first();

        if (! $signature) {
            return false;
        }

        // Aturan berantai: jika ingin membatalkan TTD pelanggan, TTD pembuat dokumen (petugas) wajib dibatalkan dulu
        if (! $forceCascade && $signerRole === BaSignature::ROLE_PELANGGAN) {
            $officerExists = BaSignature::where('reff_id_pelanggan', $reffId)
                ->where('ba_type', $baType)
                ->where('signer_role', BaSignature::ROLE_PETUGAS)
                ->exists();

            if ($officerExists) {
                $fnLabel = BaSignature::officerFunctionLabel($baType);
                throw ValidationException::withMessages([
                    'signer_role' => [
                        "Tanda tangan pelanggan tidak dapat dibatalkan sebelum tanda tangan {$fnLabel} dibatalkan terlebih dahulu.",
                    ],
                ]);
            }
        }

        $this->removeSignatureFile($signature->getAbsolutePath());
        $deleted = (bool) $signature->delete();

        if ($deleted && $forceCascade && $signerRole === BaSignature::ROLE_PELANGGAN) {
            $officerSig = BaSignature::where('reff_id_pelanggan', $reffId)
                ->where('ba_type', $baType)
                ->where('signer_role', BaSignature::ROLE_PETUGAS)
                ->first();

            if ($officerSig) {
                $this->removeSignatureFile($officerSig->getAbsolutePath());
                $officerSig->delete();
            }
        }

        $this->cleanupEmptyCustomerSignatureDir($reffId);

        if ($deleted) {
            // A cancelled signature unfreezes the document: it is made again from the template.
            app(CustomerDocumentService::class)->unfreeze($reffId, [$baType]);

            if ($signerRole === BaSignature::ROLE_PELANGGAN) {
                app(BaReviewService::class)->removeReview($reffId, $baType);
            } else {
                // Jika TTD petugas dibatalkan namun TTD pelanggan masih ada, reset review agar diperiksa ulang
                app(BaReviewService::class)->ensureReviewForGeneratedBa($reffId, $baType, null, true);
            }
        }

        return $deleted;
    }

    /**
     * Hapus seluruh record database & file PNG tanda tangan (pelanggan maupun petugas)
     * milik 1 pelanggan, baik untuk semua jenis BA maupun jenis BA tertentu (mis. saat
     * dokumen SK/SR/Gas In atau data Calon Pelanggan dihapus).
     *
     * @param  array<int, string>|null  $baTypes
     */
    public function deleteAllForCustomer(string $reffId, ?array $baTypes = null): int
    {
        app(CustomerDocumentService::class)->unfreeze($reffId, $baTypes ?: null);

        $query = BaSignature::where('reff_id_pelanggan', $reffId);
        if (is_array($baTypes) && count($baTypes) > 0) {
            $query->whereIn('ba_type', $baTypes);
        }

        $signatures = $query->get();
        $deletedCount = 0;

        foreach ($signatures as $sig) {
            $this->removeSignatureFile($sig->getAbsolutePath());
            if ($sig->delete()) {
                $deletedCount++;
            }
        }

        $this->cleanupEmptyCustomerSignatureDir($reffId);

        app(BaReviewService::class)->removeReviewsForCustomer($reffId, $baTypes);

        return $deletedCount;
    }

    /**
     * Hapus file PNG tanda tangan beserta cache flattened FPDF-nya jika ada.
     */
    protected function removeSignatureFile(?string $absPath): void
    {
        if (! $absPath) {
            return;
        }

        if (is_file($absPath)) {
            @unlink($absPath);
        }

        $fpdfCache = storage_path('app/generated/fpdf_'.md5($absPath).'.png');
        if (is_file($fpdfCache)) {
            @unlink($fpdfCache);
        }
    }

    /**
     * Hapus folder tanda tangan pelanggan bila sudah kosong.
     */
    protected function cleanupEmptyCustomerSignatureDir(string $reffId): void
    {
        $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reffId);
        $dir = storage_path("app/signatures/{$safeReffId}");
        if (is_dir($dir)) {
            $entries = @scandir($dir);
            if ($entries !== false && count(array_diff($entries, ['.', '..'])) === 0) {
                @rmdir($dir);
            }
        }
    }

    /**
     * Limits customer signatures to a user's officer tasks: the ones the user collected, and the
     * ones whose module (SK / SR / Gas In) names the user as officer (created_by, "Nama Petugas").
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<BaSignature>  $query
     * @param  string  $prefix  table alias with dot ('cs.') or ''
     */
    private function whereOfficerTask($query, int $userId, string $prefix = ''): void
    {
        $modules = ['sk' => SkData::class, 'sr' => SrData::class, 'gas_in' => GasInData::class];
        $typesByModule = [];
        foreach (BaSignature::officerSignableTypes() as $type) {
            $typesByModule[BaSignature::registry()[$type]['module'] ?? ''][] = $type;
        }

        $query->where(function ($q) use ($userId, $prefix, $modules, $typesByModule) {
            $q->where($prefix.'signed_by_user_id', $userId);
            foreach ($typesByModule as $module => $types) {
                if (! isset($modules[$module])) {
                    continue;
                }
                $table = (new $modules[$module])->getTable();
                $q->orWhere(fn ($m) => $m->whereIn($prefix.'ba_type', $types)
                    ->whereIn($prefix.'reff_id_pelanggan', DB::table($table)->select('reff_id_pelanggan')->where('created_by', $userId)->whereNull('deleted_at')));
            }
        });
    }

    /** Whether the BA of a customer is one of the user's officer tasks (whereOfficerTask). */
    public function isOfficerTaskOf(User $user, string $reffId, string $baType): bool
    {
        $query = BaSignature::query()
            ->where('reff_id_pelanggan', $reffId)
            ->where('ba_type', $baType)
            ->where('signer_role', BaSignature::ROLE_PELANGGAN);
        $this->whereOfficerTask($query, (int) $user->id);

        return $query->exists();
    }

    /**
     * Hitung jumlah dokumen BA (fungsi "Dibuat oleh" & "Pelaksana Tugas")
     * yang diajukan user ini kepada pelanggan namun belum ditandatangani oleh user ini.
     */
    public function countPendingOfficerTasks(int $userId): int
    {
        $types = BaSignature::officerSignableTypes();
        if (empty($types)) {
            return 0;
        }

        return DB::table('ba_signatures as cs')
            ->where('cs.signer_role', BaSignature::ROLE_PELANGGAN)
            ->whereIn('cs.ba_type', $types)
            ->tap(fn ($q) => $this->whereOfficerTask($q, $userId, 'cs.'))
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ba_signatures as os')
                    ->whereColumn('os.reff_id_pelanggan', 'cs.reff_id_pelanggan')
                    ->whereColumn('os.ba_type', 'cs.ba_type')
                    ->where('os.signer_role', BaSignature::ROLE_PETUGAS);
            })
            ->count();
    }

    /**
     * Ambil daftar seluruh dokumen BA milik user ini (pekerja yang mengajukan TTD kepada customer)
     * untuk fungsi "Dibuat oleh" & "Pelaksana Tugas", beserta status sudah/belum ditandatangani petugas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOfficerTasksForUser(User $user): array
    {
        $types = BaSignature::officerSignableTypes();

        $customerSignatures = BaSignature::query()
            ->where('signer_role', BaSignature::ROLE_PELANGGAN)
            ->whereIn('ba_type', $types)
            ->tap(fn ($q) => $this->whereOfficerTask($q, (int) $user->id))
            ->with(['calonPelanggan:reff_id_pelanggan,nama_pelanggan,alamat,kelurahan,padukuhan,no_telepon'])
            ->orderByDesc('signed_at')
            ->get();

        if ($customerSignatures->isEmpty()) {
            return [];
        }

        $reffIds = $customerSignatures->pluck('reff_id_pelanggan')->unique()->all();

        $officerSignatures = BaSignature::query()
            ->where('signer_role', BaSignature::ROLE_PETUGAS)
            ->whereIn('reff_id_pelanggan', $reffIds)
            ->whereIn('ba_type', $types)
            ->get()
            ->keyBy(fn (BaSignature $s) => $s->reff_id_pelanggan.'|'.$s->ba_type);

        $tasks = [];
        foreach ($customerSignatures as $custSig) {
            if (! $custSig->fileExists()) {
                continue;
            }

            $key = $custSig->reff_id_pelanggan.'|'.$custSig->ba_type;
            /** @var BaSignature|null $offSig */
            $offSig = $officerSignatures->get($key);
            $officerSigned = $offSig !== null && $offSig->fileExists();

            $meta = BaSignature::registry()[$custSig->ba_type] ?? null;
            $customer = $custSig->calonPelanggan;

            $tasks[] = [
                'id' => $custSig->id,
                'key' => $key,
                'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                'nama_pelanggan' => $customer?->nama_pelanggan ?? $custSig->signer_name ?? '-',
                'alamat' => $customer?->alamat ?? '-',
                'kelurahan' => $customer?->kelurahan ?? '-',
                'ba_type' => $custSig->ba_type,
                'ba_label' => $meta['label'] ?? BaSignature::labelFor($custSig->ba_type),
                'ba_short_label' => $meta['short_label'] ?? BaSignature::shortLabelFor($custSig->ba_type),
                'function_label' => BaSignature::officerFunctionLabel($custSig->ba_type),
                'module' => $meta['module'] ?? null,
                // Whose signature goes on the document: the officer of the module (officerFor).
                'officer_id' => ($officer = $this->officerFor($custSig->reff_id_pelanggan, $custSig->ba_type) ?? $user)->id,
                'officer_name' => $this->userLabel($officer),
                'officer_has_signature' => $officer->hasSignature(),
                'customer_signer_name' => $custSig->signer_name,
                'customer_signed_at' => $custSig->signed_at?->toIso8601String(),
                'customer_signed_at_formatted' => $custSig->signed_at?->format('d/m/Y H:i'),
                'officer_signed' => $officerSigned,
                'officer_signer_name' => $officerSigned ? $offSig->signer_name : null,
                'officer_signed_at' => $officerSigned ? $offSig->signed_at?->toIso8601String() : null,
                'officer_signed_at_formatted' => $officerSigned ? $offSig->signed_at?->format('d/m/Y H:i') : null,
                'preview_url' => route('tasks.preview', [
                    'customer' => $custSig->reff_id_pelanggan,
                    'baType' => $custSig->ba_type,
                ]),
            ];
        }

        return $tasks;
    }

    /**
     * The officer whose signature goes on a BA ("Dibuat oleh" / "Pelaksana Tugas"): the account
     * that made the module of the BA (created_by, "Nama Petugas"); null when unknown.
     */
    public function officerFor(string $reffId, string $baType): ?User
    {
        $models = ['sk' => SkData::class, 'sr' => SrData::class, 'gas_in' => GasInData::class];
        $class = $models[BaSignature::registry()[$baType]['module'] ?? ''] ?? null;
        $officerId = $class ? $class::where('reff_id_pelanggan', $reffId)->value('created_by') : null;

        return $officerId ? User::find($officerId) : null;
    }

    /**
     * The officers of these tasks with their profile signature (data URI, null when none),
     * for the "Tanda Tangan Petugas" card of Tugas Anda.
     *
     * @param  array<int, array<string, mixed>>  $tasks  from getOfficerTasksForUser()
     * @return list<array{id: int, name: string, signature: string|null}>
     */
    public function officerSignatures(array $tasks): array
    {
        $ids = array_values(array_unique(array_column($tasks, 'officer_id')));

        return User::whereIn('id', $ids)->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $this->userLabel($u), 'signature' => $u->getSignatureDataUri()])
            ->values()->all();
    }

    /**
     * Officers a super admin can choose to sign the Tugas Anda documents with: the super admin
     * first ("Saya sendiri"), then every active account with a field role (SK / SR / Gas In)
     * and a profile signature. Empty for any other account: they sign with the module officer.
     *
     * @return list<array{id: int, name: string, signature: string|null, modules: list<string>, is_self: bool}>
     */
    public function officerOptions(User $user): array
    {
        if (! $user->isSuperAdmin()) {
            return [];
        }

        $self = ['id' => $user->id, 'name' => $this->userLabel($user), 'signature' => $user->getSignatureDataUri(), 'modules' => self::OFFICER_MODULES, 'is_self' => true];
        $others = User::query()
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->whereHas('userRoles', fn ($q) => $q->whereIn('role', self::OFFICER_MODULES))
            ->with('userRoles')
            ->get()
            ->filter(fn (User $u) => $u->hasSignature())
            ->sortBy(fn (User $u) => mb_strtolower($this->userLabel($u)))
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $this->userLabel($u),
                'signature' => $u->getSignatureDataUri(),
                'modules' => array_values(array_intersect(self::OFFICER_MODULES, $u->userRoles->pluck('role')->all())),
                'is_self' => false,
            ]);

        return [$self, ...$others->values()->all()];
    }

    /** Field roles that may sign a BA as officer, named like the BA module (BaSignature::registry). */
    private const OFFICER_MODULES = ['sk', 'sr', 'gas_in'];

    /**
     * The officer a super admin chose for these documents (officerOptions), checked; null when
     * none was chosen or $user is not a super admin (the module officer signs then).
     *
     * @throws ValidationException when the chosen account cannot sign
     */
    private function chosenOfficer(User $user, ?int $officerId): ?User
    {
        if ($officerId === null || ! $user->isSuperAdmin()) {
            return null;
        }
        if ($officerId === $user->id) {
            return $user;
        }

        $officer = User::with('userRoles')->where('is_active', true)->find($officerId);
        if (! $officer || $officer->userRoles->pluck('role')->intersect(self::OFFICER_MODULES)->isEmpty()) {
            throw ValidationException::withMessages([
                'officer_id' => ['Petugas yang dipilih tidak aktif atau bukan petugas SK / SR / Gas In.'],
            ]);
        }

        return $officer;
    }

    private function userLabel(User $user): string
    {
        return trim((string) ($user->full_name ?: $user->name));
    }

    /**
     * Tandatangani satu atau banyak dokumen BA sebagai petugas ("Dibuat oleh" / "Pelaksana Tugas").
     * Tanda tangan yang dibubuhkan adalah tanda tangan My Profile PETUGAS modulnya (officerFor),
     * bukan tanda tangan akun yang menekan tombol. Super admin boleh memilih petugasnya sendiri
     * ($officerId, dari officerOptions), termasuk dirinya; petugas pilihan yang tidak memegang
     * role modul BA itu dilewati (kecuali super admin itu sendiri). Dokumen yang petugasnya
     * belum punya tanda tangan dilewati dan dilaporkan di missing_signatures.
     * HANYA dokumen yang TTD pelanggannya diajukan oleh $user sendiri yang boleh ditandatangani.
     *
     * @param  array<int, int>  $customerSignatureIds
     * @param  int|null  $officerId  petugas pilihan super admin; diabaikan untuk akun lain
     * @return array{signed_count: int, skipped_count: int, signed_ids: array<int, int>, missing_signatures: array<int, string>, wrong_module: list<string>}
     */
    public function signOfficerTasksForUser(
        User $user,
        array $customerSignatureIds,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?int $officerId = null,
    ): array {
        $user = $user->fresh() ?? $user;
        $chosen = $this->chosenOfficer($user, $officerId);
        $chosenModules = $chosen && $chosen->id !== $user->id
            ? $chosen->userRoles->pluck('role')->intersect(self::OFFICER_MODULES)->values()->all()
            : self::OFFICER_MODULES;

        $ids = array_values(array_unique(array_filter(array_map('intval', $customerSignatureIds))));
        if (empty($ids)) {
            throw ValidationException::withMessages([
                'items' => ['Pilih minimal satu dokumen untuk ditandatangani.'],
            ]);
        }

        $types = BaSignature::officerSignableTypes();

        // Filter ketat: HANYA dokumen yang diajukan oleh $user sendiri
        $eligible = BaSignature::query()
            ->whereIn('id', $ids)
            ->where('signer_role', BaSignature::ROLE_PELANGGAN)
            ->whereIn('ba_type', $types)
            ->tap(fn ($q) => $this->whereOfficerTask($q, (int) $user->id))
            ->get();

        $signedIds = [];
        $skipped = count($ids) - $eligible->count();
        /** @var array<int, string> $missing officer id => name, officers without a profile signature */
        $missing = [];
        /** @var array<int, string> $bytes officer id => profile signature PNG */
        $bytes = [];
        /** @var list<string> $wrongModule BA labels the chosen officer has no role for */
        $wrongModule = [];

        foreach ($eligible as $custSig) {
            if (! $custSig->fileExists()) {
                $skipped++;

                continue;
            }

            // Lewati bila sudah ditandatangani petugas sebelumnya
            if ($this->hasSignature($custSig->reff_id_pelanggan, $custSig->ba_type, BaSignature::ROLE_PETUGAS)) {
                $skipped++;

                continue;
            }

            // The module's officer signs, with their own profile signature.
            if ($chosen && ! in_array(BaSignature::registry()[$custSig->ba_type]['module'] ?? '', $chosenModules, true)) {
                $wrongModule[] = BaSignature::shortLabelFor($custSig->ba_type);
                $skipped++;

                continue;
            }
            $officer = $chosen ?? $this->officerFor($custSig->reff_id_pelanggan, $custSig->ba_type) ?? $user;
            if (! isset($bytes[$officer->id])) {
                $read = $officer->hasSignature() ? @file_get_contents($officer->getSignatureAbsolutePath()) : false;
                if ($read === false || strlen($read) < 100) {
                    $missing[$officer->id] = $this->userLabel($officer);
                    $skipped++;

                    continue;
                }
                $bytes[$officer->id] = $read;
            }
            $signatureBytes = $bytes[$officer->id];

            $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $custSig->reff_id_pelanggan);
            $relativeDir = "signatures/{$safeReffId}";
            $absoluteDir = storage_path('app/'.$relativeDir);

            if (! is_dir($absoluteDir) && ! mkdir($absoluteDir, 0755, true) && ! is_dir($absoluteDir)) {
                throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
            }

            $filename = sprintf('%s_%s.png', $custSig->ba_type, BaSignature::ROLE_PETUGAS);
            $relativePath = "{$relativeDir}/{$filename}";
            $absolutePath = storage_path('app/'.$relativePath);

            if (file_put_contents($absolutePath, $signatureBytes) === false) {
                throw new \RuntimeException('Gagal menyimpan salinan tanda tangan petugas.');
            }

            BaSignature::updateOrCreate(
                [
                    'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                    'ba_type' => $custSig->ba_type,
                    'signer_role' => BaSignature::ROLE_PETUGAS,
                ],
                [
                    'signer_name' => $this->userLabel($officer),
                    'signature_path' => $relativePath,
                    'signed_at' => now(),
                    'signed_by_user_id' => $officer->id,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
                ]
            );

            $signedIds[] = (int) $custSig->id;

            // Pastikan BA masuk / reset review Tracer & CGP setelah petugas menandatangani
            app(BaReviewService::class)->ensureReviewForGeneratedBa(
                reffId: $custSig->reff_id_pelanggan,
                baType: $custSig->ba_type,
                userId: $user->id,
                resetIfReviewed: true
            );

            $this->freezeAfterResponse($custSig->reff_id_pelanggan, $custSig->ba_type);

            Log::info('Officer BA signature applied from user profile', [
                'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                'ba_type' => $custSig->ba_type,
                'officer_id' => $officer->id,
                'acting_user_id' => $user->id,
            ]);
            if ($officer->id !== $user->id) {
                // Signed on someone else's behalf: keep who pressed the button.
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'ba_officer_signed_on_behalf',
                    'model_type' => BaSignature::class,
                    'model_id' => $custSig->id,
                    'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                    'new_values' => ['ba_type' => $custSig->ba_type, 'officer_id' => $officer->id, 'officer_name' => $this->userLabel($officer), 'chosen' => $chosen !== null],
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
                    'description' => 'TTD '.BaSignature::shortLabelFor($custSig->ba_type).' atas nama '.$this->userLabel($officer),
                ]);
            }

            $this->submitModuleWhenFullySigned($custSig->reff_id_pelanggan, $custSig->ba_type, $user->id);
        }

        if ($signedIds === [] && $wrongModule !== [] && $missing === []) {
            throw ValidationException::withMessages([
                'officer_id' => [$this->userLabel($chosen).' bukan petugas untuk '.implode(', ', array_unique($wrongModule)).'. Pilih petugas lain.'],
            ]);
        }

        // Nothing signed only because officers have no signature: say who, so it can be fixed.
        if ($signedIds === [] && $missing !== []) {
            throw ValidationException::withMessages([
                'signature' => [self::missingSignatureMessage($missing, $user)],
            ]);
        }

        return [
            'signed_count' => count($signedIds),
            'skipped_count' => $skipped,
            'signed_ids' => $signedIds,
            'missing_signatures' => $missing,
            'wrong_module' => array_values(array_unique($wrongModule)),
        ];
    }

    /** @param  array<int, string>  $missing  officer id => name, officers without a profile signature */
    public static function missingSignatureMessage(array $missing, User $actor): string
    {
        return array_keys($missing) === [$actor->id]
            ? 'Anda belum mengatur tanda tangan di My Profile. Silakan buat atau upload tanda tangan terlebih dahulu.'
            : 'Petugas belum punya tanda tangan: '.implode(', ', $missing).'. Minta petugas mendaftarkan tanda tangan di My Profile (web) atau Tanda Tangan Saya (aplikasi).';
    }

    /**
     * Why the CGP reviewer cannot approve this BA yet, or null: when the BA template has
     * {{ttd.cgp}} the reviewer needs a signature in My Profile.
     */
    public function cgpSignatureBlockReason(User $reviewer, string $reffId, string $baType): ?string
    {
        $customer = CalonPelanggan::find($reffId);
        if (! $customer || ! app(BaTemplateService::class)->needsCgpSignature($customer, $baType)) {
            return null;
        }

        return $reviewer->hasSignature()
            ? null
            : BaSignature::shortLabelFor($baType).' membutuhkan tanda tangan CGP. Atur tanda tangan Anda di My Profile terlebih dahulu, lalu approve lagi.';
    }

    /**
     * Puts the CGP reviewer's profile signature on the BA ({{ttd.cgp}}) at its CGP approval.
     * Does nothing when the template has no {{ttd.cgp}}. The frozen copy is made again, so the
     * BA sent to Drive and downloaded carries the CGP signature.
     */
    public function signAsCgp(User $reviewer, string $reffId, string $baType): bool
    {
        $customer = CalonPelanggan::find($reffId);
        if (! $customer || ! app(BaTemplateService::class)->needsCgpSignature($customer, $baType)) {
            return false;
        }
        $bytes = $reviewer->hasSignature() ? @file_get_contents($reviewer->getSignatureAbsolutePath()) : false;
        if ($bytes === false || strlen($bytes) < 100) {
            throw new \RuntimeException((string) $this->cgpSignatureBlockReason($reviewer, $reffId, $baType));
        }

        $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reffId);
        $relativePath = "signatures/{$safeReffId}/{$baType}_".BaSignature::ROLE_CGP.'.png';
        $absolutePath = storage_path('app/'.$relativePath);
        if (! is_dir(dirname($absolutePath)) && ! mkdir(dirname($absolutePath), 0755, true) && ! is_dir(dirname($absolutePath))) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
        }
        if (file_put_contents($absolutePath, $bytes) === false) {
            throw new \RuntimeException('Gagal menyimpan salinan tanda tangan CGP.');
        }

        BaSignature::updateOrCreate(
            ['reff_id_pelanggan' => $reffId, 'ba_type' => $baType, 'signer_role' => BaSignature::ROLE_CGP],
            [
                'signer_name' => $this->userLabel($reviewer),
                'signature_path' => $relativePath,
                'signed_at' => now(),
                'signed_by_user_id' => $reviewer->id,
            ]
        );

        $documents = app(CustomerDocumentService::class);
        $documents->unfreeze($reffId, [$baType]);
        $this->freezeAfterResponse($reffId, $baType);

        return true;
    }

    /** Takes the CGP signature off the BA again (its CGP approval was reverted). */
    public function removeCgpSignature(string $reffId, string $baType): void
    {
        $signature = BaSignature::where('reff_id_pelanggan', $reffId)->where('ba_type', $baType)
            ->where('signer_role', BaSignature::ROLE_CGP)->first();
        if (! $signature) {
            return;
        }
        @unlink(storage_path('app/'.$signature->signature_path));
        $signature->delete();

        app(CustomerDocumentService::class)->unfreeze($reffId, [$baType]);
        $this->freezeAfterResponse($reffId, $baType);
    }

    /**
     * Decode dan validasi PNG base64 dari canvas tanda tangan (termasuk cek tidak kosong).
     */
    protected function decodeSignaturePng(string $base64Data): string
    {
        // The mobile app sends its pad as SVG strokes; they become the same PNG as the web pad.
        if (preg_match('/^data:image\/svg\+xml;base64,(.+)$/s', trim($base64Data), $svg)) {
            $decoded = base64_decode($svg[1], true);
            if ($decoded === false) {
                throw ValidationException::withMessages([
                    'signature' => ['Data tanda tangan kosong atau rusak. Silakan tanda tangan ulang.'],
                ]);
            }
            $base64Data = 'data:image/png;base64,'.base64_encode(SvgSignatureRasterizer::toPng($decoded));
        }

        if (! preg_match('/^data:image\/png;base64,(.+)$/s', trim($base64Data), $matches)) {
            throw ValidationException::withMessages([
                'signature' => ['Format tanda tangan harus berupa gambar PNG yang valid.'],
            ]);
        }

        $binary = base64_decode($matches[1], true);
        if ($binary === false || strlen($binary) < 200) {
            throw ValidationException::withMessages([
                'signature' => ['Data tanda tangan kosong atau rusak. Silakan tanda tangan ulang.'],
            ]);
        }

        if (strlen($binary) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'signature' => ['Ukuran gambar tanda tangan terlalu besar (maksimal 2MB).'],
            ]);
        }

        // Validasi header PNG & pastikan tidak sepenuhnya transparan/kosong jika GD tersedia
        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($binary);
            if (! $img) {
                throw ValidationException::withMessages([
                    'signature' => ['File gambar tanda tangan tidak valid.'],
                ]);
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $hasInk = false;
            $stepX = max(1, (int) floor($w / 80));
            $stepY = max(1, (int) floor($h / 40));

            for ($y = 0; $y < $h && ! $hasInk; $y += $stepY) {
                for ($x = 0; $x < $w; $x += $stepX) {
                    $rgba = imagecolorat($img, $x, $y);
                    $alpha = ($rgba & 0x7F000000) >> 24; // 127 = fully transparent
                    if ($alpha < 120) {
                        $r = ($rgba >> 16) & 0xFF;
                        $g = ($rgba >> 8) & 0xFF;
                        $b = $rgba & 0xFF;
                        if ($r < 245 || $g < 245 || $b < 245) {
                            $hasInk = true;
                            break;
                        }
                    }
                }
            }

            if (! $hasInk) {
                throw ValidationException::withMessages([
                    'signature' => ['Kanvas tanda tangan masih kosong. Silakan bubuhkan tanda tangan terlebih dahulu.'],
                ]);
            }
        }

        return $binary;
    }
}
