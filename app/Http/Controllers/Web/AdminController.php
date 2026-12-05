<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserRole;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use App\Models\GasInData;
use App\Models\FileStorage;
use App\Models\AuditLog;
use App\Services\TelegramService;
use App\Services\OpenAIService;
use App\Services\GoogleDriveService;
use App\Traits\HasMultiRoleAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Exception;
use Inertia\Inertia;

class AdminController extends Controller
{
    use HasMultiRoleAuth;

    private TelegramService $telegramService;
    private OpenAIService $openAIService;

    public function __construct(
        TelegramService $telegramService,
        OpenAIService $openAIService
    ) {
        $this->telegramService = $telegramService;
        $this->openAIService = $openAIService;
    }

    /**
     * Get Google Drive service instance with error handling
     */
    private function getGoogleDriveService(): ?GoogleDriveService
    {
        try {
            return app(GoogleDriveService::class);
        } catch (Exception $e) {
            Log::warning('Failed to get Google Drive service', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Get all users with filters
     */
    public function getUsers(Request $request): JsonResponse
    {
        try {
            $query = User::query();

            // Filter by role (multi-role support)
            if ($request->filled('role')) {
                // Hapus logika fallback
                $query->whereHas('userRoles', function ($roleQuery) use ($request) {
                    $roleQuery->where('role', 'like', $request->role);
                });
            }
            if ($request->filled('is_active')) {
                $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
            }
            if ($request->filled('search')) {
                $s = $request->search;
                $query->where(function ($q) use ($s) {
                    $q->where('full_name', 'LIKE', "%{$s}%")
                      ->orWhere('username', 'LIKE', "%{$s}%")
                      ->orWhere('email', 'LIKE', "%{$s}%");
                });
            }

            $allowedSort = ['created_at','updated_at','name','username','email','last_login'];
            $sortBy = in_array($request->input('sort_by'), $allowedSort, true) ? $request->input('sort_by') : 'created_at';
            $sortDir = $request->input('sort_direction', 'desc');

            $query->orderBy($sortBy, $sortDir);

            $perPage = min((int) $request->input('per_page', 15), 100);
            $users = $query->paginate($perPage);

            $users->getCollection()->transform(function ($user) {
                $user->last_login_human = $user->last_login ? $user->last_login->diffForHumans() : 'Never';
                $user->created_at_human = $user->created_at->diffForHumans();
                return $user;
            });

            return response()->json([
                'success' => true,
                'data'    => $users,
                'stats'   => $this->getUserStats(),
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching users', ['error' => $e->getMessage(), 'admin_id' => $request->user()?->id]);
            return response()->json(['success' => false, 'message' => 'An error occurred while fetching users'], 500);
        }
    }

    /**
     * Create new user
     */
    public function createUser(Request $request): JsonResponse
    {
        $roles = (array) $request->input('roles', []);
        $isSuperAdminAccount = in_array('super_admin', $roles, true);

        $validator = Validator::make($request->all(), [
            'username'      => 'required|string|unique:users,username|max:100|regex:/^[a-zA-Z0-9_]+$/',
            'email'         => 'required|email|unique:users,email|max:255',
            'password'      => 'required|string|min:6|confirmed',
            'name'          => 'required|string|max:255',
            'full_name'     => 'required|string|max:255',
            'roles'         => 'required|array|min:1',
            'roles.*'       => 'in:' . implode(',', UserRole::AVAILABLE_ROLES),
            'project_ids'   => $isSuperAdminAccount ? 'nullable|array' : 'required|array|min:1',
            'project_ids.*' => 'integer|exists:projects,id',
            'is_active'     => 'boolean',
        ], [
            'project_ids.required' => 'Minimal 1 proyek wajib dipilih untuk akun selain Super Admin.',
            'project_ids.min'      => 'Minimal 1 proyek wajib dipilih untuk akun selain Super Admin.',
        ]);

        if ($validator->fails()) {
            Log::error('User creation validation failed', [
                'errors' => $validator->errors()->toArray(),
                'data' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first() ?: 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $projectIds = array_values(array_unique(array_map('intval', (array) $request->input('project_ids', []))));
        if (!$request->user()->isSuperAdmin() && !$isSuperAdminAccount) {
            $allowed = $request->user()->getProjectIds();
            if (!empty(array_diff($projectIds, $allowed))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda hanya dapat menugaskan akun pada proyek yang Anda miliki.',
                ], 403);
            }
        }

        DB::beginTransaction();
        try {
            $user = User::create([
                'username'  => $request->username,
                'email'     => $request->email,
                'password'  => Hash::make($request->password),
                'name'      => $request->name,
                'full_name' => $request->full_name,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $user->syncRoles($request->roles, $request->user()->id);
            $user->projects()->sync($isSuperAdminAccount ? [] : $projectIds);

            AuditLog::create([
                'user_id'           => $request->user()->id,
                'action'            => 'create',
                'model_type'        => 'User',
                'model_id'          => $user->id,
                'new_values'        => $user->toArray(),
                'ip_address'        => $request->ip(),
                'user_agent'        => $request->userAgent(),
                'description'       => "Created new user: {$user->username} with roles " . implode(', ', $request->roles),
            ]);

            DB::commit();

            Log::info('New user created', ['user_id'=>$user->id,'username'=>$user->username,'roles'=>$request->roles,'created_by'=>$request->user()->id]);

            return response()->json(['success'=>true,'message'=>'User created successfully','data'=>$user], 201);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error creating user', ['error'=>$e->getMessage(),'data'=>$request->only(['username','email','role']),'admin_id'=>$request->user()->id]);
            return response()->json(['success'=>false,'message'=>'An error occurred while creating user'], 500);
        }
    }

    public function settings()
    {
        $locationDefaults = \App\Models\AppSetting::getLocationDefaults();
        $locationOptions = \App\Models\LocationOption::getGroupedOptions();
        $asmeSpecs = \App\Models\AppSetting::getIsometricAsmeSpecs();
        return Inertia::render('admin/Settings', compact('locationDefaults', 'locationOptions', 'asmeSpecs'));
    }

    public function getLocationSettings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => \App\Models\AppSetting::getLocationDefaults(),
        ]);
    }

    public function updateLocationSettings(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'kecamatan' => 'required|string|max:100',
            'kota_kabupaten' => 'required|string|max:100',
            'provinsi' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data wilayah tidak valid',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            \App\Models\AppSetting::setValue('default_kecamatan', $request->input('kecamatan'));
            \App\Models\AppSetting::setValue('default_kota_kabupaten', $request->input('kota_kabupaten'));
            \App\Models\AppSetting::setValue('default_provinsi', $request->input('provinsi'));

            \App\Models\LocationOption::ensureHierarchy(
                $request->input('provinsi'),
                $request->input('kota_kabupaten'),
                $request->input('kecamatan')
            );

            return response()->json([
                'success' => true,
                'message' => 'Pengaturan wilayah default berhasil disimpan',
                'data' => \App\Models\AppSetting::getLocationDefaults(),
                'options' => \App\Models\LocationOption::getGroupedOptions(),
            ]);
        } catch (Exception $e) {
            Log::error('Error updating location settings', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pengaturan wilayah',
            ], 500);
        }
    }

    public function getLocationOptions(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => \App\Models\LocationOption::getGroupedOptions(),
        ]);
    }

    public function storeLocationOption(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:provinsi,kota_kabupaten,kecamatan,kelurahan',
            'name' => 'required|string|max:120',
            'parent_id' => 'nullable|integer|exists:location_options,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data opsi wilayah tidak valid',
                'errors' => $validator->errors(),
            ], 422);
        }

        $type = $request->input('type');
        $name = trim($request->input('name'));
        $parentId = $request->filled('parent_id') ? (int) $request->input('parent_id') : null;

        if ($name === '') {
            return response()->json([
                'success' => false,
                'message' => 'Nama opsi tidak boleh kosong',
            ], 422);
        }

        $expectedParentType = \App\Models\LocationOption::PARENT_TYPE_MAP[$type] ?? null;
        if ($expectedParentType !== null) {
            if (!$parentId) {
                $parentLabels = [
                    'provinsi' => 'Provinsi',
                    'kota_kabupaten' => 'Kota / Kabupaten',
                    'kecamatan' => 'Kecamatan',
                ];
                return response()->json([
                    'success' => false,
                    'message' => 'Pilih ' . ($parentLabels[$expectedParentType] ?? $expectedParentType) . ' induk terlebih dahulu.',
                ], 422);
            }

            $parent = \App\Models\LocationOption::find($parentId);
            if (!$parent || $parent->type !== $expectedParentType) {
                return response()->json([
                    'success' => false,
                    'message' => 'Induk wilayah tidak sesuai dengan hierarki.',
                ], 422);
            }
        } else {
            $parentId = null;
        }

        try {
            $option = \App\Models\LocationOption::ensureOption($type, $name, $parentId);

            return response()->json([
                'success' => true,
                'message' => 'Opsi wilayah berhasil ditambahkan',
                'option' => $option,
                'data' => \App\Models\LocationOption::getGroupedOptions(),
            ], 201);
        } catch (Exception $e) {
            Log::error('Error creating location option', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan opsi wilayah',
            ], 500);
        }
    }

    public function deleteLocationOption(int $id): JsonResponse
    {
        try {
            $option = \App\Models\LocationOption::findOrFail($id);

            $usageCount = \App\Models\LocationOption::getUsageCount($option->type, $option->name);
            if ($usageCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak dapat menghapus \"{$option->name}\" karena sudah digunakan pada {$usageCount} data/dokumen pelanggan.",
                ], 422);
            }

            $childCount = $option->children()->count();
            if ($childCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak dapat menghapus \"{$option->name}\" karena masih memiliki {$childCount} sub-wilayah di bawahnya.",
                ], 422);
            }

            if (\App\Models\LocationOption::isDefaultValue($option->type, $option->name)) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak dapat menghapus \"{$option->name}\" karena sedang digunakan sebagai wilayah default sistem.",
                ], 422);
            }

            $option->delete();
            \App\Models\LocationOption::clearCache();

            return response()->json([
                'success' => true,
                'message' => 'Opsi wilayah berhasil dihapus',
                'data' => \App\Models\LocationOption::getGroupedOptions(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus opsi wilayah',
            ], 500);
        }
    }

    public function usersIndex(Request $request): \Inertia\Response
    {
        $users = $this->filteredUsersQuery($request)
            ->paginate((int) $request->input('per_page', 15))
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'full_name' => $user->full_name,
                'username' => $user->username,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->userRoles->pluck('role')->values(),
                'projects' => $user->projects->map(fn ($p) => [
                    'id' => $p->id,
                    'nama_proyek' => $p->nama_proyek,
                    'kode_proyek' => $p->kode_proyek,
                ])->values(),
                'last_login_human' => $user->last_login ? $user->last_login->diffForHumans() : 'Never',
                'created_at_human' => $user->created_at ? $user->created_at->diffForHumans() : '-',
            ]);

        return Inertia::render('admin/Users', [
            'users' => $users,
            'stats' => $this->getUserStats(),
            'roles' => UserRole::AVAILABLE_ROLES,
            'projects' => $this->assignableProjects($request->user()),
            'filters' => $request->only(['search', 'role', 'is_active', 'per_page']),
        ]);
    }

    /**
     * Users visible to the current admin, filtered by search / role / is_active.
     */
    private function filteredUsersQuery(Request $request)
    {
        $query = User::with(['userRoles', 'projects:id,nama_proyek,kode_proyek']);

        // Non-super-admin hanya melihat akun yang berada pada proyek yang sama
        if (!$request->user()->isSuperAdmin()) {
            $allowedIds = $request->user()->getProjectIds();
            $query->whereHas('projects', fn ($pq) => $pq->whereIn('projects.id', $allowedIds));
        }

        if ($request->filled('role')) {
            $query->whereHas('userRoles', fn ($q) => $q->where('role', $request->role));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('full_name', 'LIKE', "%{$s}%")
                  ->orWhere('username', 'LIKE', "%{$s}%")
                  ->orWhere('email', 'LIKE', "%{$s}%");
            });
        }

        return $query->orderBy('full_name');
    }

    /**
     * Projects the current admin may assign to an account.
     */
    private function assignableProjects(User $actor)
    {
        return $actor->isSuperAdmin()
            ? \App\Models\Project::orderBy('nama_proyek')->get(['id', 'nama_proyek', 'kode_proyek', 'is_active'])
            : $actor->projects()->orderBy('nama_proyek')->get(['projects.id', 'nama_proyek', 'kode_proyek', 'is_active']);
    }

    public function getUser(int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);
            return response()->json(['success' => true, 'data' => $user]);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }
    }

    public function deleteUser(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Cannot delete super admin'], 403);
        }

        if ($user->id === $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Cannot delete your own account'], 403);
        }

        DB::beginTransaction();
        try {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'delete',
                'model_type' => 'User',
                'model_id' => $user->id,
                'old_values' => $user->toArray(),
                'description' => "Deleted user: {$user->username}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $user->delete();
            DB::commit();

            return response()->json(['success' => true, 'message' => 'User deleted successfully']);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error deleting user'], 500);
        }
    }

    /**
     * Update existing user
     */
    public function updateUser(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->isSuperAdmin() && !$request->user()->isSuperAdmin()) {
            return response()->json(['success'=>false,'message'=>'Cannot modify super admin user'], 403);
        }

        $targetRoles = $request->has('roles') ? (array) $request->input('roles', []) : $user->getAllActiveRoles();
        $isTargetSuperAdmin = in_array('super_admin', $targetRoles, true);

        $validator = Validator::make($request->all(), [
            'username'      => 'sometimes|string|unique:users,username,' . $id . '|max:100|regex:/^[a-zA-Z0-9_]+$/',
            'email'         => 'sometimes|email|unique:users,email,' . $id . '|max:255',
            'password'      => 'sometimes|string|min:6|confirmed',
            'name'          => 'sometimes|string|max:255',
            'full_name'     => 'sometimes|string|max:255',
            'roles'         => 'sometimes|array|min:1',
            'roles.*'       => 'in:' . implode(',', UserRole::AVAILABLE_ROLES),
            'project_ids'   => $isTargetSuperAdmin ? 'nullable|array' : 'required|array|min:1',
            'project_ids.*' => 'integer|exists:projects,id',
            'is_active'     => 'sometimes|boolean',
        ], [
            'project_ids.required' => 'Minimal 1 proyek wajib dipilih untuk akun selain Super Admin.',
            'project_ids.min'      => 'Minimal 1 proyek wajib dipilih untuk akun selain Super Admin.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success'=>false,'message'=>$validator->errors()->first() ?: 'Validation error','errors'=>$validator->errors()], 422);
        }

        $projectIds = array_values(array_unique(array_map('intval', (array) $request->input('project_ids', []))));
        if (!$request->user()->isSuperAdmin() && !$isTargetSuperAdmin) {
            $allowed = $request->user()->getProjectIds();
            if (!empty(array_diff($projectIds, $allowed))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda hanya dapat menugaskan akun pada proyek yang Anda miliki.',
                ], 403);
            }
        }

        DB::beginTransaction();
        try {
            $old = $user->toArray();

            $update = $request->only(['username','email','name','full_name','is_active']);
            if ($request->filled('password')) {
                $update['password'] = Hash::make($request->password);
            }
            $user->update($update);

            if ($request->has('roles')) {
                $user->syncRoles($request->roles, $request->user()->id);
            }

            if ($isTargetSuperAdmin) {
                $user->projects()->sync([]);
            } elseif ($request->has('project_ids')) {
                $user->projects()->sync($projectIds);
            }

            AuditLog::create([
                'user_id'     => $request->user()->id,
                'action'      => 'update',
                'model_type'  => 'User',
                'model_id'    => $user->id,
                'old_values'  => $old,
                'new_values'  => $user->toArray(),
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'description' => "Updated user: {$user->username}",
            ]);

            DB::commit();

            Log::info('User updated', [
                'user_id'   => $user->id,
                'username'  => $user->username,
                'changes'   => array_diff_assoc($user->toArray(), $old),
                'updated_by'=> $request->user()->id,
            ]);

            return response()->json(['success'=>true,'message'=>'User updated successfully','data'=>$user]);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error updating user', ['user_id'=>$id,'error'=>$e->getMessage(),'admin_id'=>$request->user()->id]);
            return response()->json(['success'=>false,'message'=>'An error occurred while updating user'], 500);
        }
    }

    /**
     * Toggle user active status
     */
    public function toggleUserStatus(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->isSuperAdmin()) {
            return response()->json(['success'=>false,'message'=>'Cannot deactivate super admin user'], 403);
        }
        if ($user->id === $request->user()->id) {
            return response()->json(['success'=>false,'message'=>'Cannot deactivate your own account'], 403);
        }

        DB::beginTransaction();
        try {
            $old = (bool) $user->is_active;
            $new = !$old;

            $user->update(['is_active'=>$new]);

            // Revoke tokens (jika Sanctum dipakai)
            if (method_exists($user, 'tokens') && !$new) {
                $user->tokens()->delete();
            }

            AuditLog::create([
                'user_id'     => $request->user()->id,
                'action'      => 'update',
                'model_type'  => 'User',
                'model_id'    => $user->id,
                'old_values'  => ['is_active'=>$old],
                'new_values'  => ['is_active'=>$new],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'description' => "User status changed from " . ($old ? 'active' : 'inactive') . " to " . ($new ? 'active' : 'inactive'),
            ]);

            DB::commit();

            Log::info('User status toggled', [
                'user_id'    => $user->id,
                'username'   => $user->username,
                'old_status' => $old,
                'new_status' => $new,
                'changed_by' => $request->user()->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => "User " . ($new ? 'activated' : 'deactivated') . " successfully",
                'data'    => ['user_id'=>$user->id,'username'=>$user->username,'is_active'=>$new],
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error toggling user status', ['user_id'=>$id,'error'=>$e->getMessage(),'admin_id'=>$request->user()->id]);
            return response()->json(['success'=>false,'message'=>'An error occurred while updating user status'], 500);
        }
    }

    /**
     * Get comprehensive system statistics
     */
    public function getSystemStats(): JsonResponse
    {
        try {
            $stats = [
                'users'             => $this->getUserStats(),
                'customers'         => $this->getCustomerStats(),
                'modules'           => $this->getModuleStats(),
                'photos'            => $this->getPhotoStats(),
                'storage'           => $this->getStorageStats(),
                'performance'       => $this->getPerformanceStats(),
                'recent_activities' => $this->getRecentActivities(),
            ];

            return response()->json([
                'success'      => true,
                'data'         => $stats,
                'generated_at' => now()->toISOString(),
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching system stats', ['error'=>$e->getMessage()]);
            return response()->json(['success'=>false,'message'=>'An error occurred while fetching system statistics'], 500);
        }
    }

    /**
     * Test all system integrations
     */
    public function testIntegrations(): JsonResponse
    {
        $results = [];

        // Telegram
        try {
            $ok = method_exists($this->telegramService, 'testConnection')
                ? (bool) $this->telegramService->testConnection()
                : false;

            $results['telegram'] = [
                'status'    => $ok ? 'success' : 'failed',
                'message'   => $ok ? 'Connection successful' : 'Connection failed or not implemented',
                'tested_at' => now()->toISOString(),
            ];
        } catch (Exception $e) {
            $results['telegram'] = ['status'=>'error','message'=>$e->getMessage(),'tested_at'=>now()->toISOString()];
        }

        // OpenAI
        try {
            if (method_exists($this->openAIService, 'testConnection')) {
                $r = $this->openAIService->testConnection();
                $results['openai'] = [
                    'status'           => !empty($r['success']) ? 'success' : 'failed',
                    'message'          => $r['message'] ?? '',
                    'models_available' => $r['available_models'] ?? [],
                    'tested_at'        => now()->toISOString(),
                ];
            } else {
                $results['openai'] = ['status'=>'failed','message'=>'Not implemented','tested_at'=>now()->toISOString()];
            }
        } catch (Exception $e) {
            $results['openai'] = ['status'=>'error','message'=>$e->getMessage(),'tested_at'=>now()->toISOString()];
        }

        // Google Drive
        try {
            $googleDriveService = $this->getGoogleDriveService();
            if ($googleDriveService && method_exists($googleDriveService, 'testConnection')) {
                $g = $googleDriveService->testConnection();
                $results['google_drive'] = [
                    'status'        => !empty($g['success']) ? 'success' : 'failed',
                    'message'       => $g['message'] ?? '',
                    'user_email'    => $g['user_email'] ?? null,
                    'storage_stats' => isset($g['storage_used']) ? [
                        'used'  => $g['storage_used'],
                        'limit' => $g['storage_limit'] ?? null,
                    ] : null,
                    'tested_at'     => now()->toISOString(),
                ];
            } else {
                $results['google_drive'] = [
                    'status' => 'failed',
                    'message' => 'Google Drive service not available',
                    'tested_at' => now()->toISOString()
                ];
            }
        } catch (Exception $e) {
            $results['google_drive'] = ['status'=>'error','message'=>$e->getMessage(),'tested_at'=>now()->toISOString()];
        }

        // Database
        try {
            DB::connection()->getPdo();
            $results['database'] = ['status'=>'success','message'=>'Database connection successful','tested_at'=>now()->toISOString()];
        } catch (Exception $e) {
            $results['database'] = ['status'=>'error','message'=>$e->getMessage(),'tested_at'=>now()->toISOString()];
        }

        $overall = collect($results)->every(fn($x) => $x['status'] === 'success') ? 'success' : 'partial';

        return response()->json([
            'success'        => true,
            'overall_status' => $overall,
            'results'        => $results,
            'tested_at'      => now()->toISOString(),
        ]);
    }

    /**
     * Google Drive storage statistics
     */
    public function getGoogleDriveStats(): JsonResponse
    {
        try {
            $googleDriveService = $this->getGoogleDriveService();
            
            if (!$googleDriveService) {
                return response()->json([
                    'success' => false,
                    'message' => 'Google Drive service not available'
                ], 503);
            }

            if (!method_exists($googleDriveService, 'getStorageStats')) {
                return response()->json(['success'=>false,'message'=>'getStorageStats() not implemented in GoogleDriveService'], 501);
            }

            $stats = $googleDriveService->getStorageStats();
            return response()->json(['success'=>true,'data'=>$stats]);
        } catch (Exception $e) {
            Log::error('Error fetching Google Drive stats', ['error'=>$e->getMessage()]);
            return response()->json(['success'=>false,'message'=>'Failed to fetch Google Drive statistics'], 500);
        }
    }

    // ------------------- Private helpers -------------------

    private function getUserStats(): array
    {
        // Get role counts from multi-role system
        $roleStats = UserRole::selectRaw('role, COUNT(user_id) as count')
            ->groupBy('role')
            ->pluck('count', 'role')
            ->toArray();

        // // Add users who don't have multi-roles (fallback to primary role)
        // $usersWithoutMultiRoles = User::whereDoesntHave('activeRoles')
        //     ->whereNotNull('role')
        //     ->selectRaw('role, COUNT(*) as count')
        //     ->groupBy('role')
        //     ->pluck('count', 'role')
        //     ->toArray();

        // // Merge role stats
        // foreach ($usersWithoutMultiRoles as $role => $count) {
        //     $roleStats[$role] = ($roleStats[$role] ?? 0) + $count;
        // }

        return [
            'total'         => User::count(),
            'active'        => User::where('is_active', true)->count(),
            'inactive'      => User::where('is_active', false)->count(),
            'by_role'       => $roleStats,
            'recent_logins' => User::whereNotNull('last_login')->where('last_login','>=',now()->subDays(7))->count(),
        ];
    }

    private function getCustomerStats(): array
    {
        return [
            'total'               => CalonPelanggan::count(),
            'by_status'           => CalonPelanggan::selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count','status')->toArray(),
            'by_progress'         => CalonPelanggan::selectRaw('progress_status, COUNT(*) as count')->groupBy('progress_status')->pluck('count','progress_status')->toArray(),
            'recent_registrations'=> CalonPelanggan::whereDate('tanggal_registrasi','>=',now()->subDays(7))->count(),
        ];
    }

    private function getModuleStats(): array
    {
        return [
            'sk' => [
                'total'      => SkData::count(),
                'completed'  => SkData::where('module_status','completed')->count(),
                'in_progress'=> SkData::whereIn('module_status',['draft','ai_validation','tracer_review','cgp_review'])->count(),
            ],
            'sr' => [
                'total'      => SrData::count(),
                'completed'  => SrData::where('module_status','completed')->count(),
                'in_progress'=> SrData::whereIn('module_status',['draft','ai_validation','tracer_review','cgp_review'])->count(),
            ],
            'gas_in' => [
                'total'      => GasInData::count(),
                'completed'  => GasInData::where('module_status','completed')->count(),
                'in_progress'=> GasInData::whereIn('module_status',['draft','ai_validation','tracer_review','cgp_review'])->count(),
            ],
        ];
    }

    private function getPhotoStats(): array
    {
        $total = PhotoApproval::count();
        return [
            'total'          => $total,
            'by_status'      => PhotoApproval::selectRaw('photo_status, COUNT(*) as count')->groupBy('photo_status')->pluck('count','photo_status')->toArray(),
            'ai_approval_rate' => $total > 0
                ? round((PhotoApproval::whereIn('photo_status', ['ai_approved','tracer_pending','tracer_approved','cgp_pending','cgp_approved'])->count() / $total) * 100, 2)
                : 0,
            'pending_tracer' => PhotoApproval::where('photo_status','tracer_pending')->count(),
            'pending_cgp'    => PhotoApproval::where('photo_status','cgp_pending')->count(),
            'processed_today'=> PhotoApproval::whereDate('updated_at', today())->count(),
        ];
    }

    private function getStorageStats(): array
    {
        $totalFiles = FileStorage::count();
        $totalSize  = (int) FileStorage::sum('file_size');

        return [
            'total_files'     => $totalFiles,
            'total_size'      => $totalSize,
            'total_size_human'=> $this->formatBytes($totalSize),
            'by_module'       => FileStorage::selectRaw('module_name, COUNT(*) as count, SUM(file_size) as total_size')
                                ->groupBy('module_name')
                                ->get()
                                ->map(function ($row) {
                                    $size = (int) $row->total_size;
                                    return [
                                        'count'      => (int) $row->count,
                                        'size'       => $size,
                                        'size_human' => $this->formatBytes($size),
                                    ];
                                })
                                ->keyBy('module_name')
                                ->toArray(),
            'recent_uploads'  => FileStorage::whereDate('created_at','>=',now()->subDays(7))->count(),
        ];
    }

    private function getPerformanceStats(): array
    {
        return [
            'daily_completions' => SkData::where('module_status','completed')->whereDate('cgp_approved_at', now()->subDay()->toDateString())->count(),
            'avg_processing_time'=> $this->getAverageProcessingTime(),
            'sla_compliance'     => $this->getSlaCompliance(),
            'system_uptime'      => $this->getSystemUptime(),
        ];
    }

    private function getRecentActivities(): array
    {
        return AuditLog::with('user')
            ->orderBy('created_at','desc')
            ->take(10)
            ->get()
            ->map(function ($log) {
                return [
                    'id'               => $log->id,
                    'action'           => $log->action,
                    'model_type'       => $log->model_type,
                    'user'             => $log->user->full_name ?? 'System',
                    'description'      => $log->description,
                    'created_at'       => $log->created_at,
                    'created_at_human' => $log->created_at->diffForHumans(),
                ];
            })
            ->toArray();
    }

    private function getAverageProcessingTime(): float
    {
        $rows = PhotoApproval::where('photo_status','cgp_approved')
            ->whereNotNull('ai_approved_at')
            ->whereNotNull('cgp_approved_at')
            ->selectRaw('TIMESTAMPDIFF(HOUR, ai_approved_at, cgp_approved_at) as processing_hours')
            ->get();

        return (float) ($rows->avg('processing_hours') ?? 0);
    }

    private function getSlaCompliance(): array
    {
        $tracerViol = PhotoApproval::where('photo_status','tracer_pending')
            ->where('ai_approved_at','<', now()->subHours(config('services.sla_tracer_hours',24)))
            ->count();

        $cgpViol = PhotoApproval::where('photo_status','cgp_pending')
            ->where('tracer_approved_at','<', now()->subHours(config('services.sla_cgp_hours',48)))
            ->count();

        $totalPending = PhotoApproval::whereIn('photo_status',['tracer_pending','cgp_pending'])->count();
        $compliance = $totalPending > 0 ? round((($totalPending - $tracerViol - $cgpViol) / $totalPending) * 100, 2) : 100;

        return [
            'tracer_violations' => $tracerViol,
            'cgp_violations'    => $cgpViol,
            'total_violations'  => $tracerViol + $cgpViol,
            'compliance_rate'   => $compliance,
        ];
    }

    private function getSystemUptime(): string
    {
        $oldest = AuditLog::orderBy('created_at')->first();
        return $oldest ? $oldest->created_at->diffForHumans() : 'Unknown';
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B','KB','MB','GB','TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return number_format($bytes, 2) . ' ' . $units[$i];
    }

    // ============== MULTI-ROLE MANAGEMENT ==============

    /**
     * Get user with all roles
     */
    public function getUserWithRoles(int $id): JsonResponse
    {
        try {
            $user = User::with(['userRoles.assignedByUser'])->findOrFail($id);
            $allRoles = $user->userRoles->map(function ($role) {
                if ($role->assigned_at) {
                    $role->assigned_at_human = $role->assigned_at->diffForHumans();
                }
                return $role;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => $user,
                    'active_roles' => $user->userRoles->pluck('role')->toArray(),
                    'all_roles' => $allRoles,
                    'available_roles' => UserRole::AVAILABLE_ROLES,
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }
    }

    /**
     * Assign role to user
     */
    public function assignRoleToUser(Request $request, int $id): JsonResponse
    {
        $roleCheck = $this->requiresAnyRole(['super_admin', 'admin']);
        if ($roleCheck !== true) return $roleCheck;

        $validator = Validator::make($request->all(), [
            'role' => 'required|in:' . implode(',', UserRole::AVAILABLE_ROLES),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($id);
            $role = $request->role;

            // Prevent non-super-admin from assigning super_admin role
            if ($role === 'super_admin' && !$request->user()->isSuperAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only super admin can assign super admin role'
                ], 403);
            }

            $userRole = $user->assignRole($role, $request->user()->id);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'assign_role',
                'model_type' => 'User',
                'model_id' => $user->id,
                'description' => "Assigned role '{$role}' to user {$user->username}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => "Role '{$role}' assigned successfully",
                'data' => $userRole
            ]);

        } catch (Exception $e) {
            Log::error('Error assigning role', [
                'user_id' => $id,
                'role' => $request->role,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to assign role'
            ], 500);
        }
    }

    /**
     * Remove role from user
     */
    public function removeRoleFromUser(Request $request, int $id): JsonResponse
    {
        $roleCheck = $this->requiresAnyRole(['super_admin', 'admin']);
        if ($roleCheck !== true) return $roleCheck;

        $validator = Validator::make($request->all(), [
            'role' => 'required|in:' . implode(',', UserRole::AVAILABLE_ROLES),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($id);
            $role = $request->role;

            // Prevent removing super_admin from super_admin unless requester is also super_admin
            if ($role === 'super_admin' && !$request->user()->isSuperAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only super admin can remove super admin role'
                ], 403);
            }

            $removed = $user->removeRole($role);

            if ($removed) {
                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'remove_role',
                    'model_type' => 'User',
                    'model_id' => $user->id,
                    'description' => "Removed role '{$role}' from user {$user->username}",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => "Role '{$role}' removed successfully"
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => "User does not have role '{$role}'"
                ], 422);
            }

        } catch (Exception $e) {
            Log::error('Error removing role', [
                'user_id' => $id,
                'role' => $request->role,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove role'
            ], 500);
        }
    }

    /**
     * Sync user roles (replace all roles with new set)
     */
    public function syncUserRoles(Request $request, int $id): JsonResponse
    {
        $roleCheck = $this->requiresAnyRole(['super_admin', 'admin']);
        if ($roleCheck !== true) return $roleCheck;

        $validator = Validator::make($request->all(), [
            'roles' => 'required|array',
            'roles.*' => 'in:' . implode(',', UserRole::AVAILABLE_ROLES),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($id);
            $newRoles = $request->roles;

            // Prevent non-super-admin from assigning super_admin role
            if (in_array('super_admin', $newRoles) && !$request->user()->isSuperAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only super admin can assign super admin role'
                ], 403);
            }

            DB::beginTransaction();

            $oldRoles = $user->getAllActiveRoles();
            $user->syncRoles($newRoles, $request->user()->id);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'sync_roles',
                'model_type' => 'User',
                'model_id' => $user->id,
                'old_values' => ['roles' => $oldRoles],
                'new_values' => ['roles' => $newRoles],
                'description' => "Synced roles for user {$user->username}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'User roles updated successfully',
                'data' => [
                    'old_roles' => $oldRoles,
                    'new_roles' => $newRoles,
                ]
            ]);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error syncing user roles', [
                'user_id' => $id,
                'roles' => $request->roles,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update user roles'
            ], 500);
        }
    }

    /**
     * Get all users with their active roles
     */
    public function getUsersWithRoles(Request $request): JsonResponse
    {
        try {
            $users = $this->filteredUsersQuery($request)
                          ->paginate((int) $request->input('per_page', 15));

            $users->getCollection()->transform(function ($user) {
                $user->last_login_human = $user->last_login ? $user->last_login->diffForHumans() : 'Never';
                $user->created_at_human = $user->created_at ? $user->created_at->diffForHumans() : '-';
                return $user;
            });

            // Get comprehensive user stats
            $stats = $this->getUserStats();

            $availableProjects = $this->assignableProjects($request->user());

            return response()->json([
                'success' => true,
                'data' => $users,
                'stats' => $stats,
                'available_roles' => UserRole::AVAILABLE_ROLES,
                'available_projects' => $availableProjects,
            ]);

        } catch (Exception $e) {
            Log::error('Error fetching users with roles', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users'
            ], 500);
        }
    }
}
