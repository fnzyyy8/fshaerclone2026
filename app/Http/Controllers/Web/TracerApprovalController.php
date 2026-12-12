<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BaReview;
use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\JalurJointData;
use App\Models\JalurLoweringData;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use App\Services\BaReviewService;
use App\Services\NotificationService;
use App\Services\PhotoApprovalService;
use App\Services\Review\TracerCustomerReviewService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TracerApprovalController extends Controller implements HasMiddleware
{
    public function __construct(
        private PhotoApprovalService $photoApprovalService,
        private NotificationService $notificationService,
        private TracerCustomerReviewService $reviewStatus,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:tracer,admin,super_admin'), // Tracer Review menggunakan role admin
        ];
    }

    /**
     * Dashboard Tracer - Overview semua pending approvals
     */
    public function index()
    {
        try {
            $stats = $this->getTracerStats();
            $recentActivities = $this->getRecentActivities();

            return view('approvals.tracer.index', compact('stats', 'recentActivities'));

        } catch (Exception $e) {
            Log::error('Tracer dashboard error: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan saat memuat dashboard');
        }
    }

    /**
     * Detail photos per reff_id untuk review
     */
    public function customerPhotos(string $reffId)
    {
        try {
            $customer = CalonPelanggan::with(['skData', 'srData', 'gasInData'])
                ->where('reff_id_pelanggan', $reffId)
                ->firstOrFail();

            // Get photos dengan sequential logic + generated BA reviews
            $photos = $this->getPhotosForTracer($customer);
            $sequential = $this->reviewStatus->sequentialStatus($customer);
            $baReviews = app(BaReviewService::class)->getReviewsByModuleForCustomer($customer);

            return view('approvals.tracer.photos', compact('customer', 'photos', 'sequential', 'baReviews'));

        } catch (Exception $e) {
            Log::error('Customer photos error: '.$e->getMessage());

            return back()->with('error', 'Data tidak ditemukan');
        }
    }

    /**
     * Approve/Reject individual photo
     */
    public function approvePhoto(Request $request)
    {
        $request->validate([
            'photo_id' => 'required|integer',
            'action' => 'required|in:approve,reject',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $photoApproval = PhotoApproval::findOrFail($request->input('photo_id'));
            $action = $request->input('action');
            $notes = $request->input('notes');

            // Validation: Check sequential requirements for individual photo approval
            // Skip validation for jalur modules as they don't have sequential dependencies
            if (! in_array($photoApproval->module_name, ['jalur_lowering', 'jalur_joint'])) {
                if (! $this->canApproveModule($photoApproval->reff_id_pelanggan, $photoApproval->module_name)) {
                    throw new Exception('Module sebelumnya belum selesai di-approve');
                }
            }

            if ($action === 'approve') {
                $result = $this->photoApprovalService->approvePhotoByTracer(
                    $photoApproval,
                    Auth::id(),
                    $notes
                );
            } else {
                $result = $this->photoApprovalService->rejectPhotoByTracer(
                    $photoApproval,
                    Auth::id(),
                    $notes
                );

                // Send Telegram notification for rejection
                $this->sendRejectionNotification($photoApproval, $notes);
            }

            // Update module status if needed
            $this->updateModuleStatus($photoApproval);

            DB::commit();

            $message = $action === 'approve' ? 'Photo berhasil di-approve' : 'Photo berhasil di-reject';

            // Check if this is jalur photos and redirect appropriately
            if (in_array($photoApproval->module_name, ['jalur_lowering', 'jalur_joint'])) {
                return back()->with('success', $message);
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $result,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Approve photo error: '.$e->getMessage());

            // Check if we're dealing with jalur photos and handle error appropriately
            if (isset($photoApproval) && in_array($photoApproval->module_name, ['jalur_lowering', 'jalur_joint'])) {
                return back()->with('error', 'Terjadi kesalahan: '.$e->getMessage());
            }

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve/Reject generated Berita Acara oleh Tracer
     */
    public function approveBa(Request $request)
    {
        $request->validate([
            'ba_review_id' => 'required|integer|exists:ba_reviews,id',
            'action' => 'required|in:approve,reject',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $baReviewService = app(BaReviewService::class);
            $action = $request->input('action');
            $notes = $request->input('notes');

            if ($action === 'approve') {
                $review = $baReviewService->approveByTracer(
                    (int) $request->input('ba_review_id'),
                    Auth::id(),
                    $notes
                );
                $message = $review->shortLabel().' berhasil di-approve Tracer dan diteruskan ke CGP.';
            } else {
                if (empty(trim((string) $notes))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Alasan penolakan wajib diisi.',
                    ], 422);
                }
                $review = $baReviewService->rejectByTracer(
                    (int) $request->input('ba_review_id'),
                    Auth::id(),
                    trim((string) $notes)
                );
                $message = $review->shortLabel().' berhasil di-reject oleh Tracer.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $review,
            ]);
        } catch (Exception $e) {
            Log::error('Tracer approveBa error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Replace photo (Admin/Super Admin only)
     */
    public function replacePhoto(Request $request)
    {
        // Validate admin/super_admin permission
        if (! Auth::user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Hanya admin/super_admin yang dapat mengganti foto.',
            ], 403);
        }

        $request->validate([
            'photo_id' => 'required|integer|exists:photo_approvals,id',
            'new_photo' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120', // 5MB max
            'module_name' => 'required|string',
            'replacement_notes' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $photoApproval = PhotoApproval::findOrFail($request->photo_id);
            $replacementNotes = $request->replacement_notes ?? 'Photo replaced by '.Auth::user()->name;

            // Store old photo information for logging
            $oldPhotoUrl = $photoApproval->photo_url;
            $oldStoragePath = $photoApproval->storage_path;

            // Upload new photo using PhotoApprovalService
            $uploadedFile = $request->file('new_photo');

            // Determine module data for proper storage
            $moduleData = match ($photoApproval->module_name) {
                'sk' => SkData::where('reff_id_pelanggan', $photoApproval->reff_id_pelanggan)->first(),
                'sr' => SrData::where('reff_id_pelanggan', $photoApproval->reff_id_pelanggan)->first(),
                'gas_in' => GasInData::where('reff_id_pelanggan', $photoApproval->reff_id_pelanggan)->first(),
                'jalur_lowering' => JalurLoweringData::find($photoApproval->module_record_id),
                'jalur_joint' => JalurJointData::find($photoApproval->module_record_id),
                default => null
            };

            if (! $moduleData) {
                throw new Exception('Module data tidak ditemukan');
            }

            // Use PhotoApprovalService to upload the new photo
            // handleUploadAndValidate will upload file and update/create PhotoApproval record
            $result = $this->photoApprovalService->handleUploadAndValidate(
                module: strtoupper($photoApproval->module_name),
                reffId: $photoApproval->reff_id_pelanggan,
                slotIncoming: $photoApproval->photo_field_name,
                file: $uploadedFile,
                userId: Auth::id()
            );

            if (! $result['success']) {
                throw new Exception($result['message'] ?? 'Upload failed');
            }

            // Get the updated photo approval
            $photoApproval->refresh();

            // Log the replacement action
            Log::info('Photo replaced by admin', [
                'photo_id' => $photoApproval->id,
                'reff_id' => $photoApproval->reff_id_pelanggan,
                'module' => $photoApproval->module_name,
                'field' => $photoApproval->photo_field_name,
                'old_photo_url' => $oldPhotoUrl,
                'new_photo_url' => $photoApproval->photo_url,
                'replaced_by' => Auth::user()->name,
                'replacement_notes' => $replacementNotes,
            ]);

            // Update module status if needed
            $this->updateModuleStatus($photoApproval);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Foto berhasil diganti. Status approval telah direset.',
                'data' => [
                    'photo_approval' => $photoApproval,
                ],
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Replace photo error: '.$e->getMessage(), [
                'photo_id' => $request->photo_id,
                'user' => Auth::user()->name,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengganti foto: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Batch approve untuk module
     */
    public function approveModule(Request $request)
    {
        $request->validate([
            'reff_id' => 'required|string',
            'module' => 'required|in:sk,sr,gas_in',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $reffId = $request->input('reff_id');
            $module = $request->input('module');
            $notes = $request->input('notes');

            // Validation: Check sequential requirements
            if (! $this->canApproveModule($reffId, $module)) {
                throw new Exception('Module sebelumnya belum selesai di-approve');
            }

            $moduleData = $this->getModuleData($reffId, $module);
            if (! $moduleData) {
                throw new Exception('Data module tidak ditemukan');
            }

            $result = $this->photoApprovalService->approveModuleByTracer(
                $moduleData,
                $module,
                Auth::id(),
                $notes
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Module {$module} berhasil di-approve",
                'data' => $result,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Approve module error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Reject module (for incomplete/missing required photos)
     */
    public function rejectModule(Request $request)
    {
        $request->validate([
            'reff_id' => 'required|string',
            'module' => 'required|in:sk,sr,gas_in',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $reffId = $request->input('reff_id');
            $module = $request->input('module');
            $notes = $request->input('notes', 'Module rejected: Foto wajib belum lengkap');

            $moduleData = $this->getModuleData($reffId, $module);
            if (! $moduleData) {
                throw new Exception('Data module tidak ditemukan');
            }

            $result = $this->photoApprovalService->rejectModuleByTracer(
                $moduleData,
                $module,
                Auth::id(),
                $notes
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Module {$module} telah di-reject. Petugas lapangan harus melengkapi foto yang kurang.",
                'data' => $result,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Reject module error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // ==================== PRIVATE METHODS ====================

    private function getTracerStats(): array
    {
        $baPendingAll = BaReviewService::tableExists() ? BaReview::where('review_status', BaReview::STATUS_TRACER_PENDING)->count() : 0;
        $baPendingSk = BaReviewService::tableExists() ? BaReview::where('module_name', 'sk')->where('review_status', BaReview::STATUS_TRACER_PENDING)->count() : 0;
        $baPendingSr = BaReviewService::tableExists() ? BaReview::where('module_name', 'sr')->where('review_status', BaReview::STATUS_TRACER_PENDING)->count() : 0;
        $baPendingGasIn = BaReviewService::tableExists() ? BaReview::where('module_name', 'gas_in')->where('review_status', BaReview::STATUS_TRACER_PENDING)->count() : 0;
        $baTodayApproved = BaReviewService::tableExists() ? BaReview::whereDate('tracer_approved_at', today())->count() : 0;

        return [
            'total_pending' => PhotoApproval::whereNull('tracer_approved_at')->count() + $baPendingAll,
            'sk_pending' => PhotoApproval::where('module_name', 'sk')->whereNull('tracer_approved_at')->count() + $baPendingSk,
            'sr_pending' => PhotoApproval::where('module_name', 'sr')->whereNull('tracer_approved_at')->count() + $baPendingSr,
            'gas_in_pending' => PhotoApproval::where('module_name', 'gas_in')->whereNull('tracer_approved_at')->count() + $baPendingGasIn,
            'today_approved' => PhotoApproval::whereDate('tracer_approved_at', today())->count() + $baTodayApproved,
        ];
    }

    private function getRecentActivities()
    {
        return PhotoApproval::with(['pelanggan'])
            ->whereNotNull('tracer_approved_at')
            ->orderBy('tracer_approved_at', 'desc')
            ->limit(10)
            ->get();
    }

    private function getPhotosForTracer($customer): array
    {
        $photos = [
            'sk' => [],
            'sr' => [],
            'gas_in' => [],
        ];

        $sequential = $this->reviewStatus->sequentialStatus($customer);

        // For each module, get slot completion status which includes ALL slots (uploaded + not uploaded)
        foreach (['sk', 'sr', 'gas_in'] as $module) {
            $moduleData = $this->getModuleData($customer->reff_id_pelanggan, $module);

            if ($moduleData) {
                // Get ALL slots from config (both required and uploaded)
                $slotCompletion = $moduleData->getSlotCompletionStatus();

                // Get uploaded photos
                $uploadedPhotos = PhotoApproval::where('module_name', $module)
                    ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->with(['tracerUser', 'cgpUser'])
                    ->get()
                    ->keyBy('photo_field_name');

                // Build array with ALL slots (uploaded + placeholders for unuploaded required)
                $allPhotos = [];
                foreach ($slotCompletion as $slotKey => $slotInfo) {
                    if (isset($uploadedPhotos[$slotKey])) {
                        // Photo exists - use actual PhotoApproval model
                        $allPhotos[] = $uploadedPhotos[$slotKey];
                    } else {
                        // Photo not uploaded - create placeholder object
                        $placeholder = (object) [
                            'id' => null,
                            'photo_field_name' => $slotKey,
                            'photo_url' => null,
                            'photo_status' => 'missing',
                            'uploaded_at' => null,
                            'tracer_approved_at' => null,
                            'tracer_rejected_at' => null,
                            'cgp_approved_at' => null,
                            'cgp_rejected_at' => null,
                            'tracer_notes' => null,
                            'cgp_notes' => null,
                            'tracerUser' => null,
                            'cgpUser' => null,
                            'is_placeholder' => true,
                            'slot_label' => $slotInfo['label'],
                            'is_required' => $slotInfo['required'],
                        ];

                        // Only show placeholder for required photos
                        if ($slotInfo['required']) {
                            $allPhotos[] = $placeholder;
                        }
                    }
                }

                $photos[$module] = $allPhotos;
            } else {
                // No module data - just get uploaded photos
                $photos[$module] = PhotoApproval::where('module_name', $module)
                    ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                    ->with(['tracerUser', 'cgpUser'])
                    ->orderBy('photo_field_name')
                    ->get();
            }
        }

        return $photos;
    }

    private function canApproveModule(string $reffId, string $module): bool
    {
        $customer = CalonPelanggan::where('reff_id_pelanggan', $reffId)->first();
        if (! $customer) {
            return false;
        }

        $sequential = $this->reviewStatus->sequentialStatus($customer);

        // Parallel workflow: All modules can be approved independently
        return true;
    }

    private function getModuleData(string $reffId, string $module)
    {
        return match ($module) {
            'sk' => SkData::where('reff_id_pelanggan', $reffId)->whereNull('deleted_at')->first(),
            'sr' => SrData::where('reff_id_pelanggan', $reffId)->whereNull('deleted_at')->first(),
            'gas_in' => GasInData::where('reff_id_pelanggan', $reffId)->whereNull('deleted_at')->first(),
            default => null
        };
    }

    private function updateModuleStatus($photoApproval)
    {
        // Update module status for jalur modules when photos are approved/rejected
        if (in_array($photoApproval->module_name, ['jalur_lowering', 'jalur_joint'])) {
            try {
                if ($photoApproval->module_name === 'jalur_lowering') {
                    $loweringData = JalurLoweringData::find($photoApproval->module_record_id);
                    if ($loweringData && $photoApproval->photo_status === 'tracer_approved') {
                        // Update to acc_tracer if all required photos for this record are approved
                        $this->updateJalurStatus($loweringData, 'tracer');
                    } elseif ($loweringData && $photoApproval->photo_status === 'tracer_rejected') {
                        // Update to revisi_tracer if any photo is rejected
                        $loweringData->update(['status_laporan' => 'revisi_tracer']);
                    }
                } elseif ($photoApproval->module_name === 'jalur_joint') {
                    $jointData = JalurJointData::find($photoApproval->module_record_id);
                    if ($jointData && $photoApproval->photo_status === 'tracer_approved') {
                        // Update to acc_tracer if all required photos for this record are approved
                        $this->updateJalurStatus($jointData, 'tracer');
                    } elseif ($jointData && $photoApproval->photo_status === 'tracer_rejected') {
                        // Update to revisi_tracer if any photo is rejected
                        $jointData->update(['status_laporan' => 'revisi_tracer']);
                    }
                }
            } catch (Exception $e) {
                Log::error('Error updating jalur module status: '.$e->getMessage());
            }
        }
    }

    private function updateJalurStatus($moduleData, $approverType)
    {
        // Get all photo approvals for this record
        $photoApprovals = PhotoApproval::where('module_record_id', $moduleData->id)
            ->where('module_name', $moduleData->getModuleName())
            ->get();

        // Check if all required photos are approved
        $requiredPhotos = $moduleData->getRequiredPhotos();
        $approvedPhotos = $photoApprovals->where('photo_status', $approverType.'_approved')->pluck('photo_field_name')->toArray();

        // If all required photos are approved, update the module status
        if (empty(array_diff($requiredPhotos, $approvedPhotos))) {
            if ($approverType === 'tracer') {
                $moduleData->update(['status_laporan' => 'acc_tracer']);
            } elseif ($approverType === 'cgp') {
                $moduleData->update(['status_laporan' => 'acc_cgp']);
            }
        }
    }

    private function sendRejectionNotification($photoApproval, $notes)
    {
        try {
            // Send Telegram notification
            $message = "🚫 *Photo Rejected by Tracer*\n\n";
            $message .= "📋 Reff ID: `{$photoApproval->reff_id_pelanggan}`\n";
            $message .= "📸 Photo: {$photoApproval->photo_type}\n";
            $message .= "🏷️ Module: {$photoApproval->module_type}\n";
            $message .= "📝 Notes: {$notes}\n";
            $message .= '👤 Rejected by: '.Auth::user()->name;

            // This will be implemented with actual Telegram service
            // $this->notificationService->sendTelegram($message);

        } catch (Exception $e) {
            Log::error('Failed to send rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Get jalur photos for review (separate from customer-based reviews)
     */
    public function jalurPhotos(Request $request)
    {
        try {
            $query = PhotoApproval::with(['jalurLowering', 'jalurJoint'])
                ->whereIn('module_name', ['jalur_lowering', 'jalur_joint']);

            // Filter by status - default to tracer_pending if no filter
            $statusFilter = $request->input('status_filter', 'tracer_pending');
            if ($statusFilter) {
                $query->where('photo_status', $statusFilter);
            }

            // Filter by module type
            if ($request->filled('module_type')) {
                $query->where('module_name', $request->module_type);
            }

            // Search by nomor joint or line number
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->whereHas('jalurLowering', function ($subQ) use ($search) {
                        $subQ->whereHas('lineNumber', function ($lineQ) use ($search) {
                            $lineQ->where('line_number', 'like', "%{$search}%");
                        });
                    })->orWhereHas('jalurJoint', function ($subQ) use ($search) {
                        $subQ->where('nomor_joint', 'like', "%{$search}%");
                    });
                });
            }

            $photos = $query->orderBy('uploaded_at', 'desc')
                ->paginate(20);

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'data' => $photos,
                ]);
            }

            return view('approvals.tracer.jalur-photos', compact('photos'));

        } catch (Exception $e) {
            Log::error('Tracer jalur photos error: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan saat memuat foto jalur');
        }
    }
}
