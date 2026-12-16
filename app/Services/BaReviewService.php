<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BaReview;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BaReviewService
{
    public static function tableExists(): bool
    {
        static $exists = null;
        if ($exists === null) {
            $exists = Schema::hasTable('ba_reviews');
        }

        return $exists;
    }

    /**
     * Pastikan BA yang telah ditandatangani / di-generate tercatat di ba_reviews
     * agar WAJIB direview oleh Tracer dan CGP.
     */
    public function ensureReviewForGeneratedBa(
        string $reffId,
        string $baType,
        ?int $userId = null,
        bool $resetIfReviewed = false
    ): ?BaReview {
        if (! self::tableExists() || ! BaSignature::isValidType($baType)) {
            return null;
        }

        $module = BaReview::moduleForBaType($baType);
        if (! $module) {
            return null;
        }

        $uid = $userId ?? Auth::id();
        $review = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('ba_type', $baType)
            ->first();

        if (! $review) {
            $review = BaReview::create([
                'reff_id_pelanggan' => $reffId,
                'module_name' => $module,
                'ba_type' => $baType,
                'review_status' => BaReview::STATUS_TRACER_PENDING,
                'generated_at' => now(),
                'generated_by' => $uid,
            ]);

            $this->recalcModule($reffId, $module);

            return $review;
        }

        // Jika sebelumnya ditolak atau diminta reset (mis. TTD diubah/ditandatangani ulang),
        // kembalikan ke tracer_pending agar Tracer & CGP wajib review ulang.
        $shouldReset = $resetIfReviewed
            || in_array($review->review_status, [BaReview::STATUS_TRACER_REJECTED, BaReview::STATUS_CGP_REJECTED], true);

        if ($shouldReset) {
            $review->update([
                'review_status' => BaReview::STATUS_TRACER_PENDING,
                'tracer_user_id' => null,
                'tracer_approved_at' => null,
                'tracer_rejected_at' => null,
                'tracer_notes' => null,
                'cgp_user_id' => null,
                'cgp_approved_at' => null,
                'cgp_rejected_at' => null,
                'cgp_notes' => null,
                'generated_at' => now(),
                'generated_by' => $uid ?? $review->generated_by,
            ]);

            // Reviewed again from the start: the CGP signs again at the new CGP approval.
            app(BaSignatureService::class)->removeCgpSignature($reffId, $baType);

            $this->clearModuleApprovals($reffId, $module);
            $this->recalcModule($reffId, $module);
        } elseif (! $review->generated_at) {
            $review->update([
                'generated_at' => now(),
                'generated_by' => $uid ?? $review->generated_by,
            ]);
        }

        return $review;
    }

    /**
     * Hapus review BA ketika TTD pelanggan dibatalkan / dihapus.
     */
    public function removeReview(string $reffId, string $baType): void
    {
        if (! self::tableExists()) {
            return;
        }

        $module = BaReview::moduleForBaType($baType);
        $deleted = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('ba_type', $baType)
            ->delete();
        app(BaSignatureService::class)->removeCgpSignature($reffId, $baType);

        if ($deleted && $module) {
            $this->recalcModule($reffId, $module);
        }
    }

    /**
     * Hapus semua review BA untuk 1 pelanggan (atau subset ba_types).
     *
     * @param  array<int, string>|null  $baTypes
     */
    public function removeReviewsForCustomer(string $reffId, ?array $baTypes = null): void
    {
        if (! self::tableExists()) {
            return;
        }

        $query = BaReview::where('reff_id_pelanggan', $reffId);
        if (is_array($baTypes) && count($baTypes) > 0) {
            $query->whereIn('ba_type', $baTypes);
        }

        $modules = $query->pluck('module_name')->unique()->all();
        $query->delete();

        foreach ($modules as $module) {
            $this->recalcModule($reffId, $module);
        }
    }

    /**
     * Approve BA oleh Tracer -> status menjadi cgp_pending.
     */
    public function approveByTracer(int $baReviewId, int $userId, ?string $notes = null): BaReview
    {
        DB::beginTransaction();
        try {
            $review = BaReview::findOrFail($baReviewId);
            $user = User::findOrFail($userId);

            if (! $user->isTracer() && ! $user->isAdminLike()) {
                throw new Exception('Unauthorized: Hanya Tracer atau Admin yang dapat menyetujui Berita Acara.');
            }

            if (! in_array($review->review_status, [BaReview::STATUS_TRACER_PENDING, BaReview::STATUS_TRACER_REJECTED, BaReview::STATUS_CGP_REJECTED], true)) {
                throw new Exception("Berita Acara tidak dalam status menunggu review Tracer. Status saat ini: {$review->review_status}");
            }

            if ($reason = $this->signatureBlockReason($review->reff_id_pelanggan, $review->ba_type)) {
                throw new Exception($reason);
            }

            $oldStatus = $review->review_status;
            $review->update([
                'review_status' => BaReview::STATUS_CGP_PENDING,
                'tracer_user_id' => $userId,
                'tracer_approved_at' => now(),
                'tracer_rejected_at' => null,
                'tracer_notes' => $notes,
                // Reset status CGP jika sebelumnya ditolak CGP
                'cgp_user_id' => null,
                'cgp_approved_at' => null,
                'cgp_rejected_at' => null,
                'cgp_notes' => null,
            ]);

            $this->createAuditLog($userId, 'ba_tracer_approved', BaReview::class, $review->id, $review->reff_id_pelanggan, [
                'ba_type' => $review->ba_type,
                'module' => $review->module_name,
                'old_status' => $oldStatus,
                'new_status' => BaReview::STATUS_CGP_PENDING,
                'notes' => $notes,
            ]);

            DB::commit();

            $this->recalcModule($review->reff_id_pelanggan, $review->module_name);
            $this->syncPhotoPromotionAfterBaTracerApproval($review->reff_id_pelanggan, $review->module_name);

            return $review->fresh(['tracerUser', 'cgpUser']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('BaReview approveByTracer failed', ['id' => $baReviewId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Reject BA oleh Tracer -> status menjadi tracer_rejected.
     */
    public function rejectByTracer(int $baReviewId, int $userId, string $reason): BaReview
    {
        DB::beginTransaction();
        try {
            $review = BaReview::findOrFail($baReviewId);
            $user = User::findOrFail($userId);

            if (! $user->isTracer() && ! $user->isAdminLike()) {
                throw new Exception('Unauthorized: Hanya Tracer atau Admin yang dapat menolak Berita Acara.');
            }

            // Like approving: only a complete document (signed by the customer and the field officer) is reviewed.
            if ($reason = $this->signatureBlockReason($review->reff_id_pelanggan, $review->ba_type)) {
                throw new Exception($reason);
            }

            $oldStatus = $review->review_status;
            $review->update([
                'review_status' => BaReview::STATUS_TRACER_REJECTED,
                'tracer_user_id' => $userId,
                'tracer_approved_at' => null,
                'tracer_rejected_at' => now(),
                'tracer_notes' => $reason,
                'cgp_user_id' => null,
                'cgp_approved_at' => null,
                'cgp_rejected_at' => null,
                'cgp_notes' => null,
            ]);

            $this->createAuditLog($userId, 'ba_tracer_rejected', BaReview::class, $review->id, $review->reff_id_pelanggan, [
                'ba_type' => $review->ba_type,
                'module' => $review->module_name,
                'old_status' => $oldStatus,
                'new_status' => BaReview::STATUS_TRACER_REJECTED,
                'reason' => $reason,
            ]);

            DB::commit();

            $this->clearModuleApprovals($review->reff_id_pelanggan, $review->module_name);
            $this->recalcModule($review->reff_id_pelanggan, $review->module_name);

            return $review->fresh(['tracerUser', 'cgpUser']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('BaReview rejectByTracer failed', ['id' => $baReviewId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Approve BA oleh CGP -> status menjadi cgp_approved.
     */
    public function approveByCgp(int $baReviewId, int $userId, ?string $notes = null): BaReview
    {
        DB::beginTransaction();
        try {
            $review = BaReview::findOrFail($baReviewId);
            $user = User::findOrFail($userId);

            if (! $user->isCgp() && ! $user->isAdminLike()) {
                throw new Exception('Unauthorized: Hanya CGP atau Admin yang dapat menyetujui Berita Acara.');
            }

            if ($review->review_status !== BaReview::STATUS_CGP_PENDING) {
                throw new Exception("Berita Acara belum siap untuk review CGP (harus disetujui Tracer terlebih dahulu). Status saat ini: {$review->review_status}");
            }

            // A template with {{ttd.cgp}} needs the reviewer's signature: stop here without one.
            $signatures = app(BaSignatureService::class);
            if ($reason = $signatures->cgpSignatureBlockReason($user, $review->reff_id_pelanggan, $review->ba_type)) {
                throw new Exception($reason);
            }

            $oldStatus = $review->review_status;
            $review->update([
                'review_status' => BaReview::STATUS_CGP_APPROVED,
                'cgp_user_id' => $userId,
                'cgp_approved_at' => now(),
                'cgp_rejected_at' => null,
                'cgp_notes' => $notes,
            ]);

            // The CGP signature goes on the BA before the module counts as CGP approved (and is sent).
            $signatures->signAsCgp($user, $review->reff_id_pelanggan, $review->ba_type);

            $this->createAuditLog($userId, 'ba_cgp_approved', BaReview::class, $review->id, $review->reff_id_pelanggan, [
                'ba_type' => $review->ba_type,
                'module' => $review->module_name,
                'old_status' => $oldStatus,
                'new_status' => BaReview::STATUS_CGP_APPROVED,
                'notes' => $notes,
            ]);

            DB::commit();

            $this->recalcModule($review->reff_id_pelanggan, $review->module_name);
            $this->checkModuleCompletionAfterBaCgpApproval($review->reff_id_pelanggan, $review->module_name);

            return $review->fresh(['tracerUser', 'cgpUser']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('BaReview approveByCgp failed', ['id' => $baReviewId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Reject BA oleh CGP -> status menjadi cgp_rejected.
     */
    public function rejectByCgp(int $baReviewId, int $userId, string $reason): BaReview
    {
        DB::beginTransaction();
        try {
            $review = BaReview::findOrFail($baReviewId);
            $user = User::findOrFail($userId);

            if (! $user->isCgp() && ! $user->isAdminLike()) {
                throw new Exception('Unauthorized: Hanya CGP atau Admin yang dapat menolak Berita Acara.');
            }

            if ($review->review_status !== BaReview::STATUS_CGP_PENDING) {
                throw new Exception("Berita Acara belum siap untuk review CGP. Status saat ini: {$review->review_status}");
            }

            $oldStatus = $review->review_status;
            $review->update([
                'review_status' => BaReview::STATUS_CGP_REJECTED,
                'cgp_user_id' => $userId,
                'cgp_approved_at' => null,
                'cgp_rejected_at' => now(),
                'cgp_notes' => $reason,
            ]);

            $this->createAuditLog($userId, 'ba_cgp_rejected', BaReview::class, $review->id, $review->reff_id_pelanggan, [
                'ba_type' => $review->ba_type,
                'module' => $review->module_name,
                'old_status' => $oldStatus,
                'new_status' => BaReview::STATUS_CGP_REJECTED,
                'reason' => $reason,
            ]);

            DB::commit();

            $this->recalcModule($review->reff_id_pelanggan, $review->module_name);

            return $review->fresh(['tracerUser', 'cgpUser']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('BaReview rejectByCgp failed', ['id' => $baReviewId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Revert approval BA oleh CGP kembali ke cgp_pending.
     */
    public function revertCgpApproval(int $baReviewId, int $userId, string $reason): BaReview
    {
        DB::beginTransaction();
        try {
            $review = BaReview::findOrFail($baReviewId);
            $user = User::findOrFail($userId);

            if (! $user->isCgp() && ! $user->isAdminLike()) {
                throw new Exception('Unauthorized: Hanya CGP atau Admin yang dapat membatalkan approval Berita Acara.');
            }

            if ($review->review_status !== BaReview::STATUS_CGP_APPROVED) {
                throw new Exception('Berita Acara belum berstatus Approved CGP.');
            }

            $oldStatus = $review->review_status;
            $review->update([
                'review_status' => BaReview::STATUS_CGP_PENDING,
                'cgp_user_id' => null,
                'cgp_approved_at' => null,
                'cgp_rejected_at' => null,
                'cgp_notes' => 'Reverted: '.$reason,
            ]);

            app(BaSignatureService::class)->removeCgpSignature($review->reff_id_pelanggan, $review->ba_type);

            $this->createAuditLog($userId, 'ba_cgp_reverted', BaReview::class, $review->id, $review->reff_id_pelanggan, [
                'ba_type' => $review->ba_type,
                'module' => $review->module_name,
                'old_status' => $oldStatus,
                'new_status' => BaReview::STATUS_CGP_PENDING,
                'reason' => $reason,
            ]);

            DB::commit();

            $this->recalcModule($review->reff_id_pelanggan, $review->module_name);

            return $review->fresh(['tracerUser', 'cgpUser']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('BaReview revertCgpApproval failed', ['id' => $baReviewId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Approve semua BA pending milik modul tertentu oleh Tracer (dipakai saat batch approve modul).
     *
     * @return array<int, int>
     */
    public function approveModulePendingByTracer(string $reffId, string $module, int $userId, ?string $notes = null): array
    {
        if (! self::tableExists()) {
            return [];
        }

        $pending = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('module_name', strtolower($module))
            ->where('review_status', BaReview::STATUS_TRACER_PENDING)
            ->get();

        $approvedIds = [];
        foreach ($pending as $review) {
            // Not signed by the customer and the field officer yet: it stays waiting for the tracer.
            if ($this->signatureBlockReason($review->reff_id_pelanggan, $review->ba_type)) {
                continue;
            }
            $this->approveByTracer($review->id, $userId, $notes);
            $approvedIds[] = $review->id;
        }

        return $approvedIds;
    }

    /**
     * Why the tracer cannot approve the BA yet: the customer and, when the document has one,
     * the field officer (BaSignature::OFFICER_SIGNABLE_TYPES) must both have signed.
     */
    public function signatureBlockReason(string $reffId, string $baType): ?string
    {
        $signatures = app(BaSignatureService::class);
        $missing = [];
        if (! $signatures->hasSignature($reffId, $baType, BaSignature::ROLE_PELANGGAN)) {
            $missing[] = 'pelanggan';
        }
        if (BaSignature::isOfficerSignable($baType) && ! $signatures->hasSignature($reffId, $baType, BaSignature::ROLE_PETUGAS)) {
            $missing[] = 'petugas lapangan ('.BaSignature::officerFunctionLabel($baType).')';
        }

        return $missing === []
            ? null
            : BaSignature::shortLabelFor($baType).' belum bisa di-approve atau ditolak: menunggu tanda tangan '.implode(' dan ', $missing).'.';
    }

    /**
     * Approve semua BA cgp_pending milik modul tertentu oleh CGP (dipakai saat batch approve modul).
     *
     * @return array<int, int>
     */
    public function approveModulePendingByCgp(string $reffId, string $module, int $userId, ?string $notes = null): array
    {
        if (! self::tableExists()) {
            return [];
        }

        $pending = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('module_name', strtolower($module))
            ->where('review_status', BaReview::STATUS_CGP_PENDING)
            ->get();

        $approvedIds = [];
        foreach ($pending as $review) {
            $this->approveByCgp($review->id, $userId, $notes);
            $approvedIds[] = $review->id;
        }

        return $approvedIds;
    }

    /**
     * Cek apakah seluruh BA yang sudah di-generate untuk modul ini sudah di-approve Tracer.
     */
    public function areGeneratedBasTracerApproved(string $reffId, string $module): bool
    {
        if (! self::tableExists()) {
            return true;
        }

        $reviews = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('module_name', strtolower($module))
            ->get(['review_status']);

        if ($reviews->isEmpty()) {
            return true;
        }

        return $reviews->every(fn (BaReview $r) => $r->isTracerApproved());
    }

    /**
     * Cek apakah seluruh BA yang sudah di-generate untuk modul ini sudah di-approve CGP.
     */
    public function areGeneratedBasCgpApproved(string $reffId, string $module): bool
    {
        if (! self::tableExists()) {
            return true;
        }

        $reviews = BaReview::where('reff_id_pelanggan', $reffId)
            ->where('module_name', strtolower($module))
            ->get(['review_status']);

        if ($reviews->isEmpty()) {
            return true;
        }

        return $reviews->every(fn (BaReview $r) => $r->isCgpApproved());
    }

    /**
     * Ringkasan BA generated per modul untuk halaman review Tracer & CGP.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getReviewsByModuleForCustomer(CalonPelanggan $customer): array
    {
        $reffId = $customer->reff_id_pelanggan;
        $result = [
            'sk' => [],
            'sr' => [],
            'gas_in' => [],
        ];

        $sigService = app(BaSignatureService::class);
        $sigStatuses = $sigService->getStatusForCustomer($reffId);

        // Auto-sync jika ada BA yang sudah ditandatangani pelanggan tetapi belum punya row di ba_reviews
        if (self::tableExists()) {
            foreach ($sigStatuses as $baType => $sigInfo) {
                if (! empty($sigInfo['signed'])) {
                    $this->ensureReviewForGeneratedBa($reffId, $baType, null, false);
                }
            }
        }

        $reviews = self::tableExists()
            ? BaReview::where('reff_id_pelanggan', $reffId)
                ->with(['tracerUser:id,name,full_name', 'cgpUser:id,name,full_name', 'generatedBy:id,name,full_name'])
                ->get()
                ->keyBy('ba_type')
            : collect();

        // Isometric BA replaced by an uploaded drawing / scan: no digital signature, nothing to review.
        $isoTypes = [BaSignature::ISO_SK, BaSignature::ISO_SR];
        $replacedIso = array_diff($isoTypes, $sigService->withoutScannedIsometrics($reffId, $isoTypes));

        foreach (BaSignature::registry() as $baType => $meta) {
            $module = $meta['module'];
            if (! isset($result[$module])) {
                continue;
            }

            /** @var BaReview|null $review */
            $review = $reviews->get($baType);
            $sigInfo = $sigStatuses[$baType] ?? [];
            $isGenerated = $review !== null || ! empty($sigInfo['signed']);

            $result[$module][] = [
                'id' => $review?->id,
                'ba_type' => $baType,
                'module' => $module,
                'label' => $meta['label'],
                'short_label' => $meta['short_label'],
                'is_generated' => $isGenerated,
                'can_preview_and_sign' => (bool) ($sigInfo['can_preview_and_sign'] ?? false),
                'blocked_reason' => $sigInfo['blocked_reason'] ?? null,
                'review_status' => $review?->review_status ?? 'not_generated',
                'status_label' => $review ? $review->statusLabel() : (in_array($baType, $replacedIso, true) ? 'Diganti gambar / scan upload' : 'Belum Di-generate / Belum TTD'),
                'preview_url' => route('signatures.preview', ['customer' => $reffId, 'baType' => $baType]),
                'customer_signed' => (bool) ($sigInfo['signed'] ?? false),
                'customer_signer_name' => $sigInfo['signer_name'] ?? null,
                'customer_signed_at' => $sigInfo['signed_at_formatted'] ?? null,
                'is_officer_signable' => (bool) ($sigInfo['is_officer_signable'] ?? false),
                'officer_function_label' => $sigInfo['officer_function_label'] ?? null,
                'officer_signed' => (bool) ($sigInfo['officer_signed'] ?? false),
                'officer_signer_name' => $sigInfo['officer_signer_name'] ?? null,
                'officer_signed_at' => $sigInfo['officer_signed_at_formatted'] ?? null,
                'approve_block_reason' => $review ? $this->signatureBlockReason($reffId, $baType) : null,
                'generated_at' => $review?->generated_at?->format('d/m/Y H:i'),
                'generated_by' => $review?->generatedBy?->full_name ?: $review?->generatedBy?->name,
                'tracer_user_name' => $review?->tracerUser?->full_name ?: $review?->tracerUser?->name,
                'tracer_approved_at' => $review?->tracer_approved_at?->format('d/m/Y H:i'),
                'tracer_rejected_at' => $review?->tracer_rejected_at?->format('d/m/Y H:i'),
                'tracer_notes' => $review?->tracer_notes,
                'cgp_user_name' => $review?->cgpUser?->full_name ?: $review?->cgpUser?->name,
                'cgp_approved_at' => $review?->cgp_approved_at?->format('d/m/Y H:i'),
                'cgp_rejected_at' => $review?->cgp_rejected_at?->format('d/m/Y H:i'),
                'cgp_notes' => $review?->cgp_notes,
            ];
        }

        return $result;
    }

    /**
     * Status review ringkas per ba_type untuk ditampilkan pada ba-signature-card.
     *
     * @param  array<int, string>|null  $onlyTypes
     * @return array<string, array<string, mixed>>
     */
    public function getStatusMapForCustomer(string $reffId, ?array $onlyTypes = null): array
    {
        if (! self::tableExists()) {
            return [];
        }

        $query = BaReview::where('reff_id_pelanggan', $reffId)
            ->with(['tracerUser:id,name,full_name', 'cgpUser:id,name,full_name']);

        if (is_array($onlyTypes) && count($onlyTypes) > 0) {
            $query->whereIn('ba_type', $onlyTypes);
        }

        $map = [];
        foreach ($query->get() as $review) {
            $map[$review->ba_type] = [
                'id' => $review->id,
                'review_status' => $review->review_status,
                'status_label' => $review->statusLabel(),
                'tracer_approved_at' => $review->tracer_approved_at?->format('d/m/Y H:i'),
                'tracer_rejected_at' => $review->tracer_rejected_at?->format('d/m/Y H:i'),
                'tracer_notes' => $review->tracer_notes,
                'tracer_user' => $review->tracerUser?->full_name ?: $review->tracerUser?->name,
                'cgp_approved_at' => $review->cgp_approved_at?->format('d/m/Y H:i'),
                'cgp_rejected_at' => $review->cgp_rejected_at?->format('d/m/Y H:i'),
                'cgp_notes' => $review->cgp_notes,
                'cgp_user' => $review->cgpUser?->full_name ?: $review->cgpUser?->name,
            ];
        }

        return $map;
    }

    protected function resolveModuleModel(string $reffId, string $module)
    {
        return match (strtolower($module)) {
            'sk' => SkData::where('reff_id_pelanggan', $reffId)->first(),
            'sr' => SrData::where('reff_id_pelanggan', $reffId)->first(),
            'gas_in' => GasInData::where('reff_id_pelanggan', $reffId)->first(),
            default => null,
        };
    }

    protected function recalcModule(string $reffId, string $module): void
    {
        try {
            $model = $this->resolveModuleModel($reffId, $module);
            if ($model && method_exists($model, 'syncModuleStatusFromPhotos')) {
                $model->syncModuleStatusFromPhotos();
            }
        } catch (\Throwable $e) {
            Log::info('BaReviewService recalcModule soft-failed', [
                'reff_id' => $reffId,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function clearModuleApprovals(string $reffId, string $module): void
    {
        try {
            $model = $this->resolveModuleModel($reffId, $module);
            if ($model && method_exists($model, 'clearModuleApprovals')) {
                $model->clearModuleApprovals();
            }
        } catch (\Throwable $e) {
            Log::info('BaReviewService clearModuleApprovals soft-failed', [
                'reff_id' => $reffId,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function syncPhotoPromotionAfterBaTracerApproval(string $reffId, string $module): void
    {
        try {
            $model = $this->resolveModuleModel($reffId, $module);
            if (! $model) {
                return;
            }

            $photoService = app(PhotoApprovalService::class);
            $photoService->promoteModuleToCgpIfReady($model, $module);
        } catch (\Throwable $e) {
            Log::info('BaReviewService promoteModuleToCgpIfReady soft-failed', [
                'reff_id' => $reffId,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function checkModuleCompletionAfterBaCgpApproval(string $reffId, string $module): void
    {
        try {
            $photoService = app(PhotoApprovalService::class);
            $photoService->checkModuleCompletionPublic($reffId, $module);
        } catch (\Throwable $e) {
            Log::info('BaReviewService checkModuleCompletion soft-failed', [
                'reff_id' => $reffId,
                'module' => $module,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function createAuditLog(
        ?int $userId,
        string $action,
        string $modelType,
        ?int $modelId,
        ?string $reffId,
        array $data = []
    ): void {
        try {
            AuditLog::create([
                'user_id' => $userId,
                'action' => $action,
                'model_type' => $modelType,
                'model_id' => $modelId,
                'reff_id_pelanggan' => $reffId,
                'old_values' => $data['old_values'] ?? null,
                'new_values' => $data,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'description' => ucwords(str_replace('_', ' ', $action)),
            ]);
        } catch (\Throwable) {
            // non-fatal
        }
    }
}
