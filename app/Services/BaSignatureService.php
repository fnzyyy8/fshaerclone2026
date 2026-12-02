<?php

namespace App\Services;

use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\User;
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

        if ($signature && !$signature->fileExists()) {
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
                if (!in_array($label, $signedLabels, true)) {
                    $signedLabels[] = $label;
                }
            }
        }

        if (empty($signedLabels)) {
            return ['locked' => false, 'signed_types' => [], 'message' => null];
        }

        $list = implode(', ', $signedLabels);
        return [
            'locked'       => true,
            'signed_types' => $signedLabels,
            'message'      => "Terkunci karena dokumen ({$list}) sudah ditandatangani. Hapus/batalkan tanda tangan terlebih dahulu melalui Admin/Super Admin sebelum mengedit.",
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

        if (!$signature) {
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

        if (!$customer) {
            return ['ready' => false, 'reason' => 'Data pelanggan tidak ditemukan.'];
        }

        if (in_array($baType, [BaSignature::BA_SK, BaSignature::ISO_SK], true)) {
            $sk = $customer->skData;
            if (!$sk) {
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

            if (!$hasMaterial) {
                return ['ready' => false, 'reason' => 'Detail material SK belum diisi. Lengkapi material SK terlebih dahulu.'];
            }

            if ($baType === BaSignature::ISO_SK) {
                $hasIso = \App\Models\IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->where('module_name', 'sk')
                    ->exists();
                if (!$hasIso) {
                    return ['ready' => false, 'reason' => 'Gambar Isometrik SK belum dibuat/disimpan. Buat dan simpan gambar isometrik terlebih dahulu di halaman Edit SK.'];
                }
            }

            return ['ready' => true, 'reason' => null];
        }

        if (in_array($baType, [BaSignature::BA_SR, BaSignature::BA_MGRT, BaSignature::ISO_SR], true)) {
            $sr = $customer->srData;
            if (!$sr) {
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

            if (!$hasMaterial) {
                return ['ready' => false, 'reason' => 'Detail material SR belum diisi. Lengkapi material SR terlebih dahulu.'];
            }

            if ($baType === BaSignature::ISO_SR) {
                $hasIso = \App\Models\IsometricDrawing::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->where('module_name', 'sr')
                    ->exists();
                if (!$hasIso) {
                    return ['ready' => false, 'reason' => 'Gambar Isometrik SR belum dibuat/disimpan. Buat dan simpan gambar isometrik terlebih dahulu di halaman Edit SR.'];
                }
            }

            return ['ready' => true, 'reason' => null];
        }

        if ($baType === BaSignature::BA_GAS_IN) {
            $gasIn = $customer->gasInData;
            if (!$gasIn) {
                return ['ready' => false, 'reason' => 'Belum masuk tahap Gas In. Buat data Gas In terlebih dahulu.'];
            }
            if (!$gasIn->tanggal_gas_in) {
                return ['ready' => false, 'reason' => 'Detail tanggal Gas In belum diisi. Lengkapi data Gas In terlebih dahulu.'];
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
                'ba_type'                     => $type,
                'label'                       => $meta['label'],
                'short_label'                 => $meta['short_label'],
                'module'                      => $meta['module'],
                'doc_type'                    => $meta['doc_type'],
                'signed'                      => $signed,
                'can_preview_and_sign'        => $readiness['ready'],
                'blocked_reason'              => $readiness['reason'],
                'signer_name'                 => $signed ? $sig->signer_name : null,
                'signed_at'                   => $signed && $sig->signed_at ? $sig->signed_at->toIso8601String() : null,
                'signed_at_formatted'         => $signed && $sig->signed_at ? $sig->signed_at->format('d/m/Y H:i') : null,
                'signed_by'                   => $signed ? ($sig->signedBy?->full_name ?: $sig->signedBy?->name) : null,
                'image_url'                   => $signed
                    ? route('signatures.image', ['customer' => $reffId, 'baType' => $type, 'v' => $sig->updated_at?->timestamp ?? time()])
                    : null,
                'preview_url'                 => route('signatures.preview', ['customer' => $reffId, 'baType' => $type]),
                'is_officer_signable'         => BaSignature::isOfficerSignable($type),
                'officer_function_label'      => BaSignature::officerFunctionLabel($type),
                'officer_signed'              => $officerSigned,
                'officer_signer_name'         => $officerSigned ? $offSig->signer_name : null,
                'officer_signed_at_formatted' => $officerSigned && $offSig->signed_at ? $offSig->signed_at->format('d/m/Y H:i') : null,
                'review'                      => $reviewMap[$type] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Simpan tanda tangan PNG (data URI base64) untuk BA spesifik.
     */
    public function saveSignature(
        string $reffId,
        string $baType,
        string $base64Data,
        ?string $signerName = null,
        string $signerRole = BaSignature::ROLE_PELANGGAN,
        ?int $userId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): BaSignature {
        if (!BaSignature::isValidType($baType)) {
            throw ValidationException::withMessages([
                'ba_type' => ['Jenis Berita Acara tidak valid: ' . $baType],
            ]);
        }

        $customer = CalonPelanggan::find($reffId);
        if (!$customer) {
            throw ValidationException::withMessages([
                'reff_id_pelanggan' => ['Data pelanggan tidak ditemukan.'],
            ]);
        }

        $binary = $this->decodeSignaturePng($base64Data);

        $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reffId);
        $relativeDir = "signatures/{$safeReffId}";
        $absoluteDir = storage_path('app/' . $relativeDir);

        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
        }

        $filename = sprintf('%s_%s.png', $baType, $signerRole);
        $relativePath = "{$relativeDir}/{$filename}";
        $absolutePath = storage_path('app/' . $relativePath);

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
                'signed_at' => now(),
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

        return $signature;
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

        if (!$signature) {
            return false;
        }

        // Aturan berantai: jika ingin membatalkan TTD pelanggan, TTD pembuat dokumen (petugas) wajib dibatalkan dulu
        if (!$forceCascade && $signerRole === BaSignature::ROLE_PELANGGAN) {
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
        if (!$absPath) {
            return;
        }

        if (is_file($absPath)) {
            @unlink($absPath);
        }

        $fpdfCache = storage_path('app/generated/fpdf_' . md5($absPath) . '.png');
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
            ->where('cs.signed_by_user_id', $userId)
            ->whereIn('cs.ba_type', $types)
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
            ->where('signed_by_user_id', $user->id)
            ->whereIn('ba_type', $types)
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
            ->keyBy(fn (BaSignature $s) => $s->reff_id_pelanggan . '|' . $s->ba_type);

        $tasks = [];
        foreach ($customerSignatures as $custSig) {
            if (!$custSig->fileExists()) {
                continue;
            }

            $key = $custSig->reff_id_pelanggan . '|' . $custSig->ba_type;
            /** @var BaSignature|null $offSig */
            $offSig = $officerSignatures->get($key);
            $officerSigned = $offSig !== null && $offSig->fileExists();

            $meta = BaSignature::registry()[$custSig->ba_type] ?? null;
            $customer = $custSig->calonPelanggan;

            $tasks[] = [
                'id'                           => $custSig->id,
                'key'                          => $key,
                'reff_id_pelanggan'            => $custSig->reff_id_pelanggan,
                'nama_pelanggan'               => $customer?->nama_pelanggan ?? $custSig->signer_name ?? '-',
                'alamat'                       => $customer?->alamat ?? '-',
                'kelurahan'                    => $customer?->kelurahan ?? '-',
                'ba_type'                      => $custSig->ba_type,
                'ba_label'                     => $meta['label'] ?? BaSignature::labelFor($custSig->ba_type),
                'ba_short_label'               => $meta['short_label'] ?? BaSignature::shortLabelFor($custSig->ba_type),
                'function_label'               => BaSignature::officerFunctionLabel($custSig->ba_type),
                'customer_signer_name'         => $custSig->signer_name,
                'customer_signed_at'           => $custSig->signed_at?->toIso8601String(),
                'customer_signed_at_formatted' => $custSig->signed_at?->format('d/m/Y H:i'),
                'officer_signed'               => $officerSigned,
                'officer_signer_name'          => $officerSigned ? $offSig->signer_name : null,
                'officer_signed_at'            => $officerSigned ? $offSig->signed_at?->toIso8601String() : null,
                'officer_signed_at_formatted'  => $officerSigned ? $offSig->signed_at?->format('d/m/Y H:i') : null,
                'preview_url'                  => route('tasks.preview', [
                    'customer' => $custSig->reff_id_pelanggan,
                    'baType'   => $custSig->ba_type,
                ]),
            ];
        }

        return $tasks;
    }

    /**
     * Tandatangani satu atau banyak dokumen BA sebagai petugas ("Dibuat oleh" / "Pelaksana Tugas")
     * menggunakan tanda tangan yang tersimpan di My Profile user.
     * HANYA dokumen yang TTD pelanggannya diajukan oleh $user sendiri yang boleh ditandatangani.
     *
     * @param  array<int, int>  $customerSignatureIds
     * @return array{signed_count: int, skipped_count: int, signed_ids: array<int, int>}
     */
    public function signOfficerTasksForUser(
        User $user,
        array $customerSignatureIds,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array {
        $user = $user->fresh() ?? $user;

        if (!$user->hasSignature()) {
            throw ValidationException::withMessages([
                'signature' => ['Anda belum mengatur tanda tangan di My Profile. Silakan buat atau upload tanda tangan terlebih dahulu.'],
            ]);
        }

        $sourcePath = $user->getSignatureAbsolutePath();
        $signatureBytes = @file_get_contents($sourcePath);
        if ($signatureBytes === false || strlen($signatureBytes) < 100) {
            throw new \RuntimeException('File tanda tangan profil tidak dapat dibaca.');
        }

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
            ->where('signed_by_user_id', $user->id)
            ->whereIn('ba_type', $types)
            ->get();

        $signerName = trim((string) ($user->full_name ?: $user->name));
        $signedIds = [];
        $skipped = count($ids) - $eligible->count();

        foreach ($eligible as $custSig) {
            if (!$custSig->fileExists()) {
                $skipped++;
                continue;
            }

            // Lewati bila sudah ditandatangani petugas sebelumnya
            if ($this->hasSignature($custSig->reff_id_pelanggan, $custSig->ba_type, BaSignature::ROLE_PETUGAS)) {
                $skipped++;
                continue;
            }

            $safeReffId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $custSig->reff_id_pelanggan);
            $relativeDir = "signatures/{$safeReffId}";
            $absoluteDir = storage_path('app/' . $relativeDir);

            if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
                throw new \RuntimeException('Gagal membuat direktori penyimpanan tanda tangan.');
            }

            $filename = sprintf('%s_%s.png', $custSig->ba_type, BaSignature::ROLE_PETUGAS);
            $relativePath = "{$relativeDir}/{$filename}";
            $absolutePath = storage_path('app/' . $relativePath);

            if (file_put_contents($absolutePath, $signatureBytes) === false) {
                throw new \RuntimeException('Gagal menyimpan salinan tanda tangan petugas.');
            }

            BaSignature::updateOrCreate(
                [
                    'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                    'ba_type'           => $custSig->ba_type,
                    'signer_role'       => BaSignature::ROLE_PETUGAS,
                ],
                [
                    'signer_name'       => $signerName,
                    'signature_path'    => $relativePath,
                    'signed_at'         => now(),
                    'signed_by_user_id' => $user->id,
                    'ip_address'        => $ipAddress,
                    'user_agent'        => $userAgent ? mb_substr($userAgent, 0, 500) : null,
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

            Log::info('Officer BA signature applied from user profile', [
                'reff_id_pelanggan' => $custSig->reff_id_pelanggan,
                'ba_type'           => $custSig->ba_type,
                'user_id'           => $user->id,
            ]);
        }

        return [
            'signed_count'  => count($signedIds),
            'skipped_count' => $skipped,
            'signed_ids'    => $signedIds,
        ];
    }

    /**
     * Decode dan validasi PNG base64 dari canvas tanda tangan (termasuk cek tidak kosong).
     */
    protected function decodeSignaturePng(string $base64Data): string
    {
        if (!preg_match('/^data:image\/png;base64,(.+)$/s', trim($base64Data), $matches)) {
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
            if (!$img) {
                throw ValidationException::withMessages([
                    'signature' => ['File gambar tanda tangan tidak valid.'],
                ]);
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $hasInk = false;
            $stepX = max(1, (int) floor($w / 80));
            $stepY = max(1, (int) floor($h / 40));

            for ($y = 0; $y < $h && !$hasInk; $y += $stepY) {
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

            imagedestroy($img);

            if (!$hasInk) {
                throw ValidationException::withMessages([
                    'signature' => ['Kanvas tanda tangan masih kosong. Silakan bubuhkan tanda tangan terlebih dahulu.'],
                ]);
            }
        }

        return $binary;
    }
}
