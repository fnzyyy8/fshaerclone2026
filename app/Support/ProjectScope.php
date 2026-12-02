<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class ProjectScope
{
    /**
     * Flag sementara untuk bypass scope jika diperlukan operasi sistem internal.
     */
    protected static bool $bypass = false;

    public static function withoutScoping(callable $callback)
    {
        $prev = static::$bypass;
        static::$bypass = true;
        try {
            return $callback();
        } finally {
            static::$bypass = $prev;
        }
    }

    public static function tablesReady(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Schema::hasTable('projects')
                    && Schema::hasTable('project_user')
                    && Schema::hasColumn('calon_pelanggan', 'project_id');
            } catch (\Throwable) {
                $ready = false;
            }
        }
        return $ready;
    }

    /**
     * Apakah query saat ini harus dibatasi berdasarkan proyek user yang login?
     * - CLI/console tanpa auth: tidak dibatasi
     * - Super Admin: tidak dibatasi
     * - User non-Super Admin yang login: WAJIB dibatasi ke proyek miliknya
     */
    public static function shouldRestrict(?User $user = null): bool
    {
        if (static::$bypass || !static::tablesReady()) {
            return false;
        }

        $user = $user ?? Auth::user();
        if (!$user) {
            return false;
        }

        return !$user->isSuperAdmin();
    }

    /**
     * Ambil daftar project_id yang diizinkan untuk user saat ini.
     *
     * @return array<int, int>
     */
    public static function allowedProjectIds(?User $user = null): array
    {
        $user = $user ?? Auth::user();
        if (!$user || !static::tablesReady()) {
            return [];
        }

        return $user->getProjectIds();
    }
}
