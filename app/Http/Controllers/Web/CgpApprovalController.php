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
use App\Services\FolderOrganizationService;
use App\Services\NotificationService;
use App\Services\PhotoApprovalService;
use App\Services\Review\CgpCustomerReviewService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CgpApprovalController extends Controller implements HasMiddleware
{
    public function __construct(
        private PhotoApprovalService $photoApprovalService,
        private NotificationService $notificationService,
        private FolderOrganizationService $folderOrganizationService,
        private CgpCustomerReviewService $reviewStatus,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            // Role jalur can ONLY access jalur-photos and approve jalur photos
            // All other methods require cgp or super_admin
            new Middleware('role:cgp,super_admin', except: ['jalurPhotos', 'approvePhoto']),
            // jalurPhotos and approvePhoto can be accessed by cgp, super_admin, OR jalur
            new Middleware('role:cgp,super_admin,jalur', only: ['jalurPhotos', 'approvePhoto']),
        ];
    }

    /**
     * Dashboard CGP - Overview semua pending CGP approvals
     */
    public function index()
    {
        try {
            $stats = $this->getCgpStats();
            $recentActivities = $this->getRecentActivities();

            return view('approvals.cgp.index', compact('stats', 'recentActivities'));

        } catch (Exception $e) {
            Log::error('CGP dashboard error: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan saat memuat dashboard');
        }
    }

    /**
     * Detail photos per reff_id untuk CGP review
     */
    public function customerPhotos(string $reffId)
    {
        try {
            $customer = CalonPelanggan::with(['skData', 'srData', 'gasInData'])
                ->where('reff_id_pelanggan', $reffId)
                ->firstOrFail();

            // Get photos yang sudah di-approve tracer + generated BA reviews
            $photos = $this->getPhotosForCgp($customer);
            $cgpStatus = $this->reviewStatus->cgpStatus($customer);
            $baReviews = app(BaReviewService::class)->getReviewsByModuleForCustomer($customer);

            // Debug logging untuk troubleshooting
            Log::info('CGP Customer Photos Debug', [
                'reff_id' => $reffId,
                'cgp_status' => $cgpStatus,
                'photo_counts' => [
                    'sk' => count($photos['sk'] ?? []),
                    'sr' => count($photos['sr'] ?? []),
                    'gas_in' => count($photos['gas_in'] ?? []),
                ],
                'all_photo_approvals' => PhotoApproval::where('reff_id_pelanggan', $reffId)
                    ->select('id', 'module_name', 'photo_field_name', 'photo_status', 'tracer_approved_at', 'cgp_approved_at', 'cgp_rejected_at')
                    ->get()
                    ->toArray(),
            ]);

            // Get completion status for each module
            $completionStatus = [];

            if ($customer->skData) {
                $completionStatus['sk'] = [
                    'completion_summary' => $customer->skData->getCompletionSummary(),
                    'slot_status' => $customer->skData->getSlotCompletionStatus(),
                    'missing_required' => $customer->skData->getMissingRequiredSlots(),
                ];
            }

            if ($customer->srData) {
                $completionStatus['sr'] = [
                    'completion_summary' => $customer->srData->getCompletionSummary(),
                    'slot_status' => $customer->srData->getSlotCompletionStatus(),
                    'missing_required' => $customer->srData->getMissingRequiredSlots(),
                ];
            }

            if ($customer->gasInData) {
                $completionStatus['gas_in'] = [
                    'completion_summary' => $customer->gasInData->getCompletionSummary(),
                    'slot_status' => $customer->gasInData->getSlotCompletionStatus(),
                    'missing_required' => $customer->gasInData->getMissingRequiredSlots(),
                ];
            }

            return view('approvals.cgp.photos', compact('customer', 'photos', 'cgpStatus', 'completionStatus', 'baReviews'));

        } catch (Exception $e) {
            Log::error('Customer photos error: '.$e->getMessage());

            return back()->with('error', 'Data tidak ditemukan');
        }
    }

    /**
     * Revert CGP approval - undo approval and revert folder organization
     */
    public function revertApproval(Request $request)
    {
        $request->validate([
            'photo_id' => 'required|integer',
            'reason' => 'required|string|min:10|max:1000',
        ]);

        try {
            DB::beginTransaction();

            // Get photo first
            $photo = PhotoApproval::findOrFail($request->input('photo_id'));

            // Revert approval status
            $result = $this->photoApprovalService->revertCgpApproval(
                $request->input('photo_id'),
                Auth::id(),
                $request->input('reason')
            );

            if (! $result['success']) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 422);
            }

            // Revert folder organization if photo was organized
            if ($photo->organized_at) {
                try {
                    if (in_array($photo->module_name, ['jalur_lowering', 'jalur_joint'])) {
                        // Revert jalur photo organization
                        $revertResult = $this->folderOrganizationService->revertJalurPhotoOrganization($photo->fresh());
                    } else {
                        // Revert SK/SR/Gas In photo organization
                        $revertResult = $this->folderOrganizationService->revertPhotoOrganization($photo->fresh());
                    }

                    if ($revertResult['success']) {
                        Log::info('Photo organization reverted after CGP approval revert', [
                            'photo_id' => $photo->id,
                            'module' => $photo->module_name,
                            'revert_result' => $revertResult,
                        ]);
                    }
                } catch (Exception $e) {
                    Log::warning('Failed to revert photo organization, but approval was reverted', [
                        'photo_id' => $photo->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $result,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('CGP revert approval error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve/Reject individual photo by CGP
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

            // Add detailed logging for debugging
            Log::info('CGP Approval Attempt', [
                'photo_id' => $photoApproval->id,
                'reff_id_pelanggan' => $photoApproval->reff_id_pelanggan,
                'module_name' => $photoApproval->module_name,
                'photo_field_name' => $photoApproval->photo_field_name,
                'current_status' => $photoApproval->photo_status,
                'tracer_approved_at' => $photoApproval->tracer_approved_at,
                'cgp_approved_at' => $photoApproval->cgp_approved_at,
                'action' => $action,
                'user_id' => Auth::id(),
            ]);

            // Check if photo is ready for CGP (status tracer_approved or cgp_pending)
            if (! in_array($photoApproval->photo_status, ['tracer_approved', 'cgp_pending'])) {
                Log::warning('CGP Approval Failed - Wrong Status', [
                    'photo_id' => $photoApproval->id,
                    'expected_status' => 'tracer_approved or cgp_pending',
                    'actual_status' => $photoApproval->photo_status,
                    'tracer_approved_at' => $photoApproval->tracer_approved_at,
                ]);
                throw new Exception("Photo belum ready untuk CGP approval. Current status: {$photoApproval->photo_status}");
            }

            if ($action === 'approve') {
                $result = $this->photoApprovalService->approveByCgp(
                    $photoApproval->id,
                    Auth::id(),
                    $notes
                );

                // Organize photo into dedicated folder after individual approval
                if (! in_array($photoApproval->module_name, ['jalur_lowering', 'jalur_joint'])) {
                    // SK, SR, Gas In organization
                    try {
                        $organizationResult = $this->folderOrganizationService->organizePhotosAfterCgpApproval(
                            $photoApproval->reff_id_pelanggan,
                            $photoApproval->module_name
                        );
                        Log::info('Individual photo organization completed', $organizationResult);
                    } catch (Exception $e) {
                        Log::warning('Individual photo organization failed but approval succeeded', [
                            'photo_id' => $photoApproval->id,
                            'reff_id' => $photoApproval->reff_id_pelanggan,
                            'module' => $photoApproval->module_name,
                            'error' => $e->getMessage(),
                        ]);
                    }
                } else {
                    // Jalur organization - organize by line/date
                    try {
                        if ($photoApproval->module_name === 'jalur_lowering') {
                            $moduleData = JalurLoweringData::with('lineNumber')->find($photoApproval->module_record_id);
                            if ($moduleData) {
                                $organizationResult = $this->folderOrganizationService->organizeJalurPhotosAfterCgpApproval(
                                    $moduleData->line_number_id,
                                    $moduleData->tanggal_jalur->format('Y-m-d'),
                                    'jalur_lowering'
                                );
                                Log::info('Jalur lowering photo organization completed', $organizationResult);
                            }
                        } else {
                            $moduleData = JalurJointData::with('lineNumber')->find($photoApproval->module_record_id);
                            if ($moduleData) {
                                $organizationResult = $this->folderOrganizationService->organizeJalurPhotosAfterCgpApproval(
                                    $moduleData->lineNumber->id,
                                    $moduleData->tanggal_joint->format('Y-m-d'),
                                    'jalur_joint'
                                );
                                Log::info('Jalur joint photo organization completed', $organizationResult);
                            }
                        }
                    } catch (Exception $e) {
                        Log::warning('Jalur photo organization failed but approval succeeded', [
                            'photo_id' => $photoApproval->id,
                            'module' => $photoApproval->module_name,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            } else {
                $result = $this->photoApprovalService->rejectByCgp(
                    $photoApproval->id,
                    Auth::id(),
                    $notes ?? 'Rejected by CGP'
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
            Log::error('CGP approve photo error: '.$e->getMessage());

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
     * Approve/Reject generated Berita Acara oleh CGP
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
                $review = $baReviewService->approveByCgp(
                    (int) $request->input('ba_review_id'),
                    Auth::id(),
                    $notes
                );
                $message = $review->shortLabel().' berhasil di-approve oleh CGP.';
            } else {
                if (empty(trim((string) $notes))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Alasan penolakan wajib diisi.',
                    ], 422);
                }
                $review = $baReviewService->rejectByCgp(
                    (int) $request->input('ba_review_id'),
                    Auth::id(),
                    trim((string) $notes)
                );
                $message = $review->shortLabel().' berhasil di-reject oleh CGP.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $review,
            ]);
        } catch (Exception $e) {
            Log::error('CGP approveBa error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Revert CGP approval untuk generated Berita Acara
     */
    public function revertBa(Request $request)
    {
        $request->validate([
            'ba_review_id' => 'required|integer|exists:ba_reviews,id',
            'reason' => 'required|string|min:5|max:1000',
        ]);

        try {
            $review = app(BaReviewService::class)->revertCgpApproval(
                (int) $request->input('ba_review_id'),
                Auth::id(),
                trim((string) $request->input('reason'))
            );

            return response()->json([
                'success' => true,
                'message' => 'Approval CGP untuk '.$review->shortLabel().' berhasil dibatalkan.',
                'data' => $review,
            ]);
        } catch (Exception $e) {
            Log::error('CGP revertBa error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Batch approve untuk module by CGP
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

            $moduleData = $this->getModuleData($reffId, $module);
            if (! $moduleData) {
                throw new Exception('Data module tidak ditemukan');
            }

            // No longer check tracer_approved_at at module level
            // CGP can approve individual photos that are ready (tracer_approved or cgp_pending)
            // even if not all required photos have been uploaded/approved yet

            $result = $this->photoApprovalService->approveModuleByCgp(
                $moduleData,
                $module,
                Auth::id(),
                $notes
            );

            DB::commit();

            // Organize photos into dedicated folders after successful approval
            try {
                $organizationResult = $this->folderOrganizationService->organizePhotosAfterCgpApproval($reffId, $module);
                Log::info('Photo organization completed', $organizationResult);
            } catch (Exception $e) {
                Log::warning('Photo organization failed but approval succeeded', [
                    'reff_id' => $reffId,
                    'module' => $module,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => "Module {$module} berhasil di-approve oleh CGP",
                'data' => $result,
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('CGP approve module error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * API endpoint to check slot completion for a module
     */
    public function checkSlotCompletion(Request $request)
    {
        $request->validate([
            'reff_id' => 'required|string',
            'module' => 'required|in:sk,sr,gas_in',
        ]);

        try {
            $reffId = $request->input('reff_id');
            $module = $request->input('module');

            $moduleData = $this->getModuleData($reffId, $module);
            if (! $moduleData) {
                return response()->json([
                    'success' => false,
                    'message' => "Module {$module} not found for {$reffId}",
                ], 404);
            }

            $completionSummary = $moduleData->getCompletionSummary();
            $slotStatus = $moduleData->getSlotCompletionStatus();
            $missingRequired = $moduleData->getMissingRequiredSlots();

            return response()->json([
                'success' => true,
                'reff_id' => $reffId,
                'module' => $module,
                'completion_summary' => $completionSummary,
                'slot_status' => $slotStatus,
                'missing_required' => $missingRequired,
                'is_ready_for_cgp' => empty($missingRequired), // Only approve if all required slots are present
            ]);

        } catch (Exception $e) {
            Log::error('Slot completion check failed', [
                'reff_id' => $request->input('reff_id'),
                'module' => $request->input('module'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to check slot completion: '.$e->getMessage(),
            ], 500);
        }
    }

    // ==================== PRIVATE METHODS ====================

    private function getCgpStats(): array
    {
        $baPendingAll = BaReviewService::tableExists() ? BaReview::where('review_status', BaReview::STATUS_CGP_PENDING)->count() : 0;
        $baPendingSk = BaReviewService::tableExists() ? BaReview::where('module_name', 'sk')->where('review_status', BaReview::STATUS_CGP_PENDING)->count() : 0;
        $baPendingSr = BaReviewService::tableExists() ? BaReview::where('module_name', 'sr')->where('review_status', BaReview::STATUS_CGP_PENDING)->count() : 0;
        $baPendingGasIn = BaReviewService::tableExists() ? BaReview::where('module_name', 'gas_in')->where('review_status', BaReview::STATUS_CGP_PENDING)->count() : 0;
        $baTodayApproved = BaReviewService::tableExists() ? BaReview::whereDate('cgp_approved_at', today())->count() : 0;

        return [
            'total_pending' => PhotoApproval::where('photo_status', 'cgp_pending')->count() + $baPendingAll,
            'sk_ready' => PhotoApproval::where('module_name', 'sk')->where('photo_status', 'cgp_pending')->count() + $baPendingSk,
            'sr_ready' => PhotoApproval::where('module_name', 'sr')->where('photo_status', 'cgp_pending')->count() + $baPendingSr,
            'gas_in_ready' => PhotoApproval::where('module_name', 'gas_in')->where('photo_status', 'cgp_pending')->count() + $baPendingGasIn,
            'today_approved' => PhotoApproval::whereDate('cgp_approved_at', today())->count() + $baTodayApproved,
        ];
    }

    private function getRecentActivities()
    {
        return PhotoApproval::with(['pelanggan'])
            ->whereNotNull('cgp_approved_at')
            ->orderBy('cgp_approved_at', 'desc')
            ->limit(10)
            ->get();
    }

    private function getPhotoLabel($fieldName, $module): string
    {
        $module = strtoupper($module);
        $config = config("aergas_photos.modules.{$module}.slots.{$fieldName}");

        return $config['label'] ?? ucwords(str_replace('_', ' ', $fieldName));
    }

    private function getPhotosForCgp($customer): array
    {
        $photos = [
            'sk' => [],
            'sr' => [],
            'gas_in' => [],
        ];

        // For each module, get slot completion status which includes ALL slots (uploaded + not uploaded)
        foreach (['sk', 'sr', 'gas_in'] as $module) {
            $moduleData = $this->getModuleData($customer->reff_id_pelanggan, $module);

            // Skip if module data doesn't exist
            if (! $moduleData) {
                continue;
            }

            // Get ALL slots from config (both required and optional)
            $slotCompletion = $moduleData->getSlotCompletionStatus();

            // Get uploaded photos that are ready for CGP review
            // Only include: tracer_approved, cgp_pending, cgp_approved, cgp_rejected
            // Group by photo_field_name and get the LATEST record (highest ID) for each
            $uploadedPhotos = PhotoApproval::where('module_name', $module)
                ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                ->whereIn('photo_status', ['tracer_approved', 'cgp_pending', 'cgp_approved', 'cgp_rejected'])
                ->with(['tracerUser', 'cgpUser'])
                ->get()
                ->groupBy('photo_field_name')
                ->map(function ($photos) {
                    // Get the latest photo (highest id) for each field
                    return $photos->sortByDesc('id')->first();
                });

            // Build array with ALL slots (uploaded + placeholders for not ready)
            $allPhotos = [];
            foreach ($slotCompletion as $slotKey => $slotInfo) {
                if (isset($uploadedPhotos[$slotKey])) {
                    // Photo ready for CGP - use actual PhotoApproval model
                    $allPhotos[] = $uploadedPhotos[$slotKey];
                } else {
                    // Photo not ready for CGP (draft/tracer_pending/not uploaded)
                    // Create placeholder object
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

                    // Show placeholder for ALL photos (required and optional)
                    $allPhotos[] = $placeholder;
                }
            }

            $photos[$module] = $allPhotos;
        }

        return $photos;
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
                    if ($loweringData && $photoApproval->photo_status === 'cgp_approved') {
                        // Update to acc_cgp if all required photos for this record are approved
                        $this->updateJalurStatus($loweringData, 'cgp');
                    } elseif ($loweringData && $photoApproval->photo_status === 'cgp_rejected') {
                        // Update to revisi_cgp if any photo is rejected
                        $loweringData->update(['status_laporan' => 'revisi_cgp']);
                    }
                } elseif ($photoApproval->module_name === 'jalur_joint') {
                    $jointData = JalurJointData::find($photoApproval->module_record_id);
                    if ($jointData && $photoApproval->photo_status === 'cgp_approved') {
                        // Update to acc_cgp if all required photos for this record are approved
                        $this->updateJalurStatus($jointData, 'cgp');
                    } elseif ($jointData && $photoApproval->photo_status === 'cgp_rejected') {
                        // Update to revisi_cgp if any photo is rejected
                        $jointData->update(['status_laporan' => 'revisi_cgp']);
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
            $message = "🚫 *Photo Rejected by CGP*\n\n";
            $message .= "📋 Reff ID: `{$photoApproval->reff_id_pelanggan}`\n";
            $message .= "📸 Photo: {$photoApproval->photo_field_name}\n";
            $message .= "🏷️ Module: {$photoApproval->module_name}\n";
            $message .= "📝 Notes: {$notes}\n";
            $message .= '👤 Rejected by: '.Auth::user()->name;

            // This will be implemented with actual Telegram service
            // $this->notificationService->sendTelegram($message);

        } catch (Exception $e) {
            Log::error('Failed to send CGP rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Get jalur photos for CGP review (separate from customer-based reviews)
     */
    public function jalurPhotos(Request $request)
    {
        try {
            $query = PhotoApproval::with(['jalurLowering', 'jalurJoint'])
                ->whereIn('module_name', ['jalur_lowering', 'jalur_joint'])
                ->where('photo_status', 'cgp_pending'); // CGP only reviews after tracer approval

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

            return view('approvals.cgp.jalur-photos', compact('photos'));

        } catch (Exception $e) {
            Log::error('CGP jalur photos error: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan saat memuat foto jalur');
        }
    }
}
