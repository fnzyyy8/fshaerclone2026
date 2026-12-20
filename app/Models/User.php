<?php

namespace App\Models;

use App\Support\ProjectScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Class User
 *
 * @property int $id
 * @property string $name
 * @property string $full_name
 * @property string $email
 * @property string|null $sso_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $role
 * @property bool $is_active
 * @property Carbon|null $last_login
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection|PhotoApproval[] $tracerApprovedPhotos
 * @property-read Collection|PhotoApproval[] $cgpApprovedPhotos
 * @property-read Collection|UserRole[] $userRoles
 * @property-read Collection|UserRole[] $activeRoles
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'users';

    protected $guarded = []; // pertimbangkan ganti ke $fillable untuk produksi

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login' => 'datetime',
        'signature_updated_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed', // Laravel 10+
        // 'role'              => 'string', // super_admin, admin, sk, sr, gas_in, cgp, tracer, jalur
    ];

    // --------- Relations ---------
    public function tracerApprovedPhotos(): HasMany
    {
        return $this->hasMany(PhotoApproval::class, 'tracer_user_id');
    }

    public function cgpApprovedPhotos(): HasMany
    {
        return $this->hasMany(PhotoApproval::class, 'cgp_user_id');
    }

    /** Expo push tokens of the phones this user is signed in on (mobile app). */
    public function pushTokens(): HasMany
    {
        return $this->hasMany(PushToken::class);
    }

    protected ?array $cachedProjectIds = null;

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_user', 'user_id', 'project_id')
            ->withTimestamps();
    }

    /**
     * Daftar ID proyek yang di-assign ke akun ini.
     *
     * @return array<int, int>
     */
    public function getProjectIds(): array
    {
        if (! ProjectScope::tablesReady()) {
            return [];
        }

        if ($this->relationLoaded('projects')) {
            return $this->projects->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        if ($this->cachedProjectIds === null) {
            $this->cachedProjectIds = $this->projects()
                ->pluck('projects.id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        return $this->cachedProjectIds;
    }

    /**
     * Daftar proyek yang bisa diakses user ini.
     */
    public function accessibleProjects()
    {
        if (! ProjectScope::tablesReady()) {
            return collect();
        }

        if ($this->isSuperAdmin()) {
            return Project::with('regions')->orderBy('nama_proyek')->get();
        }

        return $this->projects()->with('regions')->orderBy('nama_proyek')->get();
    }

    public function canAccessProject(?int $projectId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $projectId) {
            return false;
        }

        return in_array((int) $projectId, $this->getProjectIds(), true);
    }

    public function activeRoles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function getRoleAttribute(): ?string
    {
        $roles = $this->relationLoaded('userRoles')
            ? $this->userRoles->pluck('role')->all()
            : $this->getAllActiveRoles();

        if (in_array('super_admin', $roles, true)) {
            return 'super_admin';
        }
        if (in_array('admin', $roles, true)) {
            return 'admin';
        }

        return $roles[0] ?? null;
    }

    // --------- Role helpers ---------

    /**
     * Roles of this account, read once per model instance: one page checks roles dozens of
     * times (sidebar, policies, documents), each used to be its own query.
     * assignRole / removeRole / syncRoles clear it; call forgetRoles() after changing user_roles directly.
     *
     * @var list<string>|null
     */
    protected ?array $cachedRoles = null;

    /** @return list<string> */
    private function roleList(): array
    {
        return $this->cachedRoles ??= $this->relationLoaded('userRoles')
            ? $this->userRoles->pluck('role')->all()
            : $this->userRoles()->pluck('role')->all();
    }

    public function forgetRoles(): static
    {
        $this->cachedRoles = null;
        $this->unsetRelation('userRoles');

        return $this;
    }

    private function hasRoleInDatabase(string $role): bool
    {
        return in_array($role, $this->roleList(), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRoleInDatabase('super_admin');
    }

    // admin saja (tidak termasuk super admin)
    public function isAdmin(): bool
    {
        return $this->hasRoleInDatabase('admin');
    }

    // admin atau super admin
    public function isAdminLike(): bool
    {
        return $this->isAdmin() || $this->isSuperAdmin();
    }

    public function isCgp(): bool
    {
        return $this->hasRoleInDatabase('cgp');
    }

    /** Whether the account has "Tugas Anda" (officer BA signing): every account except a CGP reviewer. */
    public function hasOfficerTasks(): bool
    {
        return $this->isSuperAdmin() || ! $this->isCgp();
    }

    public function isTracer(): bool
    {
        return $this->hasRoleInDatabase('tracer');
    }

    public function isJalur(): bool
    {
        return $this->hasRoleInDatabase('jalur');
    }

    public function hasRole(string $role): bool
    {
        // Super admin selalu lolos
        if ($this->isSuperAdmin()) {
            return true;
        }

        // Langsung cek ke relasi, tidak ada fallback
        return $this->hasRoleInDatabase($role);
    }

    public function hasAnyRole(array|string $roles): bool
    {
        if (is_string($roles)) {
            $roles = array_map('trim', preg_split('/[,\|;]+/', $roles));
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return array_intersect($roles, $this->roleList()) !== [];
    }

    public function getAllActiveRoles(): array
    {
        return $this->roleList();
    }

    // Metode ini sedikit disesuaikan
    public function assignRole(string $role, ?int $assignedBy = null): UserRole
    {
        $this->forgetRoles();

        return $this->userRoles()->firstOrCreate(
            ['role' => $role],
            [
                'user_id' => $this->id,
                'assigned_by' => $assignedBy,
                'assigned_at' => now(),
            ]
        );
    }

    public function removeRole(string $role): bool
    {
        $this->forgetRoles();

        return $this->userRoles()->where('role', $role)->delete() > 0;
    }

    public function syncRoles(array $roles, ?int $assignedBy = null): void
    {
        $this->forgetRoles();
        $this->userRoles()->delete();

        foreach ($roles as $role) {
            UserRole::create([
                'user_id' => $this->id,
                'role' => $role,
                'assigned_by' => $assignedBy,
                'assigned_at' => now(),
            ]);
        }
    }

    /**
     * Document types (BA / isometrik) this user may generate for calon pelanggan.
     * admin, tracer, super_admin: all types; module roles: only their own module's documents.
     *
     * @return array<int, string> subset of gas_in, mgrt, ba_sr, ba_sk, isometrik_sk, isometrik_sr
     */
    public function allowedDocumentTypes(): array
    {
        $all = $this->hasAnyRole(['admin', 'tracer', 'cgp', 'super_admin']);

        return array_keys(array_filter([
            'gas_in' => $all || $this->hasAnyRole(['gas_in']),
            'mgrt' => $all || $this->hasAnyRole(['sr']),
            'ba_sr' => $all || $this->hasAnyRole(['sr']),
            'ba_sk' => $all || $this->hasAnyRole(['sk']),
            'isometrik_sk' => $all || $this->hasAnyRole(['sk']),
            'isometrik_sr' => $all || $this->hasAnyRole(['sr']),
        ]));
    }

    /**
     * Modules whose documentation photos (and isometric scans) this user may download from
     * the customers list: the same split as allowedDocumentTypes.
     *
     * @return list<string> PhotoApproval module_name values
     */
    public function allowedPhotoModules(): array
    {
        $all = $this->hasAnyRole(['admin', 'tracer', 'cgp', 'super_admin']);

        return array_keys(array_filter([
            'sk' => $all || $this->hasAnyRole(['sk']),
            'sr' => $all || $this->hasAnyRole(['sr']),
            'gas_in' => $all || $this->hasAnyRole(['gas_in']),
        ]));
    }

    // Akses modul (dipakai di Blade: canAccessModule('sk'), dll)
    public function canAccessModule(string $module): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $map = [
            // Data Pelanggan boleh untuk SK, SR, Gas In, CGP, Admin, Tracer
            'customers' => ['admin', 'tracer', 'sk', 'sr', 'gas_in', 'cgp', 'customer_inputer'],

            // Modul masing-masing
            'sk' => ['admin', 'sk', 'tracer'],
            'sr' => ['admin', 'sr', 'tracer'],
            'gas_in' => ['admin', 'gas_in', 'tracer'],

            // Jalur management
            'jalur' => ['admin', 'jalur'],            // super_admin bypass di awal

            // Validasi/approval internal (tetap seperti sebelumnya bila dipakai)
            'validasi' => ['admin', 'tracer'],

            // CGP review: HANYA CGP (admin tidak boleh)
            'cgp_review' => ['cgp'],
        ];

        $allowedRoles = $map[$module] ?? [];

        // hormati multi-role
        $userRoles = $this->getAllActiveRoles();

        return ! empty(array_intersect($userRoles, $allowedRoles));
    }

    // --------- Personal Signature helpers ---------

    public function getSignatureAbsolutePath(): ?string
    {
        if (empty($this->signature_path)) {
            return null;
        }

        return storage_path('app/'.ltrim($this->signature_path, '/'));
    }

    public function hasSignature(): bool
    {
        $path = $this->getSignatureAbsolutePath();

        return $path !== null && is_file($path) && filesize($path) > 0;
    }

    public function getSignatureDataUri(): ?string
    {
        if (! $this->hasSignature()) {
            return null;
        }

        $bytes = @file_get_contents($this->getSignatureAbsolutePath());
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    public function getSignatureImageUrl(): ?string
    {
        if (! $this->hasSignature()) {
            return null;
        }

        $version = ($this->signature_updated_at?->timestamp ?? $this->updated_at?->timestamp ?? time())
            .'_'.substr(md5((string) $this->signature_path), 0, 8);

        return route('profile.signature.image', ['v' => $version]);
    }
}
