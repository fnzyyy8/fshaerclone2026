<?php

namespace App\Http\Resources\User;

use App\Models\User;
use App\Support\InputModules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user for the mobile app (login and /auth/me): roles, which screens to show,
 * module cards and accessible projects. The server still checks every request.
 *
 * @mixin User
 */
class AuthUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $roles = $this->getAllActiveRoles();
        $isSuperAdmin = in_array('super_admin', $roles, true);
        $has = fn (array $allowed) => $isSuperAdmin || array_intersect($allowed, $roles) !== [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'full_name' => $this->full_name,
            'username' => $this->username,
            'email' => $this->email,
            'role' => $this->role,
            'active_roles' => $roles,
            'last_login' => $this->last_login?->toIso8601String(),
            'permissions' => [
                'customers_view' => $has(['sk', 'sr', 'gas_in', 'cgp', 'admin', 'tracer', 'customer_inputer']),
                'customers_create' => $has(['admin', 'tracer', 'customer_inputer']),
                'sk' => $has(['sk', 'tracer', 'admin']),
                'sr' => $has(['sr', 'tracer', 'admin']),
                'gas_in' => $has(['gas_in', 'tracer', 'admin']),
            ],
            // Same cards as the web "Pilih Modul" page; mobile=false means web-only for now.
            'modules' => InputModules::for($this->resource),
            'projects' => $this->accessibleProjects()
                ->map(fn ($project) => ['id' => $project->id, 'nama_proyek' => $project->nama_proyek])
                ->values()
                ->all(),
        ];
    }
}
