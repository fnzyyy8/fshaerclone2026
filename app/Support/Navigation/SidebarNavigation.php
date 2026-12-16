<?php

namespace App\Support\Navigation;

use App\Models\PhotoApproval;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Sidebar menu for Inertia (Vue) pages, built from the same rules as
 * resources/views/layouts/sidebar.blade.php so both menus stay identical.
 *
 * Returns a flat list of entries:
 *   ['type' => 'heading', 'label' => 'MODULES']
 *   ['type' => 'link', 'label', 'icon', 'href', 'active', 'inertia', 'badge'?, 'badgeClass'?, 'disabled'?]
 *   ['type' => 'group', 'label', 'icon', 'active', 'badge'?, 'badgeClass'?, 'children' => [link, ...]]
 *
 * `inertia` is true when the link opens an Inertia (Vue) page: the Vue sidebar
 * then visits it without a full page load. Blade pages keep a normal link.
 */
class SidebarNavigation
{
    private const JALUR_MODULES = ['jalur_lowering', 'jalur_joint'];

    /**
     * Routes whose page is rendered with Inertia::render(). Add a route here when
     * its page moves from Blade to Vue.
     */
    private const INERTIA_ROUTES = [
        'admin.broadcasts.index',
        'admin.drive-connections.create',
        'admin.drive-connections.edit',
        'admin.drive-connections.index',
        'admin.drive-connections.show',
        'admin.settings',
        'admin.users',
        'approvals.cgp.customers',
        'approvals.tracer.customers',
        'auth.me',
        'customers.index',
        'dashboard',
        'gas-in.index',
        'gas-in.show',
        'imports.calon-pelanggan.form',
        'imports.coordinates.form',
        'module.selector',
        'notifications.index',
        'projects.index',
        'sk.index',
        'sk.show',
        'sr.index',
        'sr.show',
        'tasks.index',
    ];

    /** @var list<string> */
    private array $roles;

    private bool $isSuperAdmin;

    public function __construct(private readonly User $user, private readonly Request $request)
    {
        $this->roles = $user->getAllActiveRoles();
        $this->isSuperAdmin = in_array('super_admin', $this->roles, true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        return array_values(array_filter([
            ...$this->top(),
            ...$this->modules(),
            ...$this->workflow(),
            ...$this->management(),
            ...$this->system(),
        ]));
    }

    /**
     * Links pinned to the bottom of the sidebar (above Logout).
     *
     * @return list<array<string, mixed>>
     */
    public function footer(int $pendingOfficerTasks): array
    {
        return array_values(array_filter([
            $this->link('My Profile', 'user', 'auth.me', $this->is('auth.me')),
            $this->user->hasOfficerTasks()
                ? $this->link('Tugas Anda', 'file-signature', 'tasks.index', $this->is('tasks.*'),
                    $pendingOfficerTasks > 0 ? ['dot' => true, 'title' => "{$pendingOfficerTasks} dokumen belum ditandatangani"] : [])
                : null,
        ]));
    }

    /**
     * Same semantics as User::hasAnyRole(): a super admin always passes.
     *
     * @param  list<string>  $roles
     */
    private function any(array $roles): bool
    {
        return $this->isSuperAdmin || array_intersect($roles, $this->roles) !== [];
    }

    private function is(string ...$patterns): bool
    {
        return $this->request->routeIs(...$patterns);
    }

    /**
     * @return array<string, mixed>
     */
    private function link(string $label, string $icon, string $route, bool $active, array $extra = []): array
    {
        return [
            'type' => 'link',
            'label' => $label,
            'icon' => $icon,
            'href' => route($route),
            'active' => $active,
            'inertia' => in_array($route, self::INERTIA_ROUTES, true),
            ...$extra,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function group(string $label, string $icon, array $children, array $extra = []): array
    {
        $children = array_values(array_filter($children));

        return [
            'type' => 'group',
            'label' => $label,
            'icon' => $icon,
            'active' => collect($children)->contains('active', true),
            'children' => $children,
            ...$extra,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function heading(string $label): array
    {
        return ['type' => 'heading', 'label' => $label];
    }

    /**
     * @return list<array<string, mixed>|null>
     */
    private function top(): array
    {
        return [
            $this->any(['customer_inputer', 'sk', 'sr', 'gas_in' /* , 'jalur' JALUR DINONAKTIFKAN */]) && ! $this->any(['admin', 'super_admin', 'tracer', 'cgp'])
                ? $this->link('Pilih Modul', 'th-large', 'module.selector', $this->is('module.selector'))
                : null,

            $this->any(['admin', 'cgp', 'tracer', 'super_admin', 'jalur'])
                ? $this->group('Dashboard', 'chart-pie', [
                    $this->link('Dashboard Utama', 'tachometer-alt', 'dashboard', $this->is('dashboard')),
                    // JALUR DINONAKTIFKAN: menu Jalur disembunyikan sementara (route-nya dikomentari di routes/web.php).
                    // $this->any(['admin', 'super_admin', 'jalur'])
                    //     ? $this->link('Dashboard Jalur', 'chart-line', 'jalur.dashboard', $this->is('jalur.dashboard'))
                    //     : null,
                ])
                : null,

            $this->any(['admin', 'sk', 'sr', 'gas_in', 'cgp', 'tracer', 'super_admin', 'customer_inputer'])
                ? $this->link('Data Calon Pelanggan', 'users', 'customers.index', $this->is('customers.*'))
                : null,
        ];
    }

    /**
     * @return list<array<string, mixed>|null>
     */
    private function modules(): array
    {
        // JALUR DINONAKTIFKAN: menu Jalur disembunyikan sementara (route-nya dikomentari di routes/web.php).
        // $jalurActive = $this->is('jalur.*') && ! $this->is('jalur.reports*') && ! $this->is('jalur.dashboard');
        //
        // $jalurChildren = [
        //     $this->link('Clusters', 'layer-group', 'jalur.clusters.index', $this->is('jalur.clusters.*')),
        //     $this->link('Line Numbers', 'list-ol', 'jalur.line-numbers.index', $this->is('jalur.line-numbers.*')),
        //     $this->link('Lowering Data', 'arrow-down', 'jalur.lowering.index', $this->is('jalur.lowering.*')),
        //     $this->link('Joint Data', 'link', 'jalur.joint.index', $this->is('jalur.joint.*')),
        //     $this->link('Joint Numbers', 'hashtag', 'jalur.joint-numbers.index', $this->is('jalur.joint-numbers.*')),
        // ];

        $items = [
            $this->any(['admin', 'sk', 'sr', 'gas_in', 'super_admin']) ? $this->heading('MODULES') : null,
            $this->any(['sk', 'admin', 'super_admin']) ? $this->link('SK Form', 'fire', 'sk.index', $this->is('sk.*')) : null,
            $this->any(['sr', 'admin', 'super_admin']) ? $this->link('SR Form', 'house-user', 'sr.index', $this->is('sr.*')) : null,
            $this->any(['gas_in', 'admin', 'super_admin']) ? $this->link('Gas In Form', 'gas-pump', 'gas-in.index', $this->is('gas-in.*')) : null,
            // $this->any(['hse', 'admin', 'super_admin']) ? $this->link('HSE Daily Reports', 'hard-hat', 'hse.daily-reports.index', $this->is('hse.*')) : null, // HSE DINONAKTIFKAN
        ];

        // if ($this->any(['admin', 'super_admin'])) {
        //     $items[] = $this->group('Jalur Management', 'road', [
        //         ...$jalurChildren,
        //         $this->link('Fitting Types', 'cogs', 'jalur.fitting-types.index', $this->is('jalur.fitting-types.*')),
        //         $this->link('Test Packages', 'vial', 'jalur.test-package.index', $this->is('jalur.test-package.*')),
        //     ], ['active' => $jalurActive]);
        // } elseif ($this->any(['jalur'])) {
        //     $items[] = $this->group('Jalur Management', 'road', $jalurChildren, ['active' => $jalurActive]);
        //     $items[] = $this->link('Laporan Jalur', 'chart-bar', 'jalur.reports', $this->is('jalur.reports*'));
        // }

        return $items;
    }

    /**
     * @return list<array<string, mixed>|null>
     */
    private function workflow(): array
    {
        $items = [
            $this->any(['admin', 'cgp', 'tracer', 'super_admin']) ? $this->heading('WORKFLOW') : null,
        ];

        if ($this->any(['tracer', 'admin', 'super_admin'])) {
            // Only photos sent for review: drafts are not on the review page yet (TracerCustomerReviewService).
            [$customers] = $this->pendingCounts(['tracer_pending']);
            $items[] = $this->group('Tracer Review', 'search', [
                $this->link('Calon Pelanggan (SK, SR, Gas In)', 'users', 'approvals.tracer.customers',
                    $this->is('approvals.tracer.customers', 'approvals.tracer.customer-photos'),
                    $this->badge($customers, 'bg-blue-500')),
                // JALUR DINONAKTIFKAN: menu Jalur disembunyikan sementara (route-nya dikomentari di routes/web.php).
                // $this->link('Jalur (Lowering, Joint)', 'road', 'approvals.tracer.jalur.clusters',
                //     $this->is('approvals.tracer.jalur.*'), $this->badge($jalur, 'bg-blue-500')),
            ], ['active' => $this->is('approvals.tracer.*'), ...$this->badge($customers, 'bg-blue-500')]);
        }

        if ($this->any(['cgp', 'super_admin'])) {
            [$customers] = $this->pendingCounts(['cgp_pending', 'tracer_approved']);
            $items[] = $this->group('CGP Review', 'clipboard-check', [
                $this->link('Calon Pelanggan (SK, SR, Gas In)', 'users', 'approvals.cgp.customers',
                    $this->is('approvals.cgp.customers', 'approvals.cgp.customer-photos'),
                    $this->badge($customers, 'bg-green-500')),
                // JALUR DINONAKTIFKAN: menu Jalur disembunyikan sementara (route-nya dikomentari di routes/web.php).
                // $this->link('Jalur (Lowering, Joint)', 'road', 'approvals.cgp.jalur.clusters',
                //     $this->is('approvals.cgp.jalur.*'), $this->badge($jalur, 'bg-green-500')),
            ], ['active' => $this->is('approvals.cgp.*'), ...$this->badge($customers, 'bg-green-500')]);
        }

        // JALUR DINONAKTIFKAN: menu Jalur disembunyikan sementara (route-nya dikomentari di routes/web.php).
        // if ($this->any(['jalur']) && ! $this->any(['cgp', 'super_admin'])) {
        //     [, $jalur] = $this->pendingCounts(['cgp_pending', 'tracer_approved']);
        //     $items[] = $this->heading('APPROVAL');
        //     $items[] = $this->link('CGP Review - Jalur', 'clipboard-check', 'approvals.cgp.jalur.clusters',
        //         $this->is('approvals.cgp.jalur.*'), ['badge' => $jalur, 'badgeClass' => 'bg-green-500']);
        // }

        if ($this->any(['admin', 'super_admin'])) {
            // $items[] = $this->link('Notifications', 'bell', 'notifications.index', $this->is('notifications.*')); // Disembunyikan dari sidebar
            $items[] = $this->group('Reports', 'chart-bar', [
                $this->link('Laporan Dashboard', 'tachometer-alt', 'reports.dashboard', $this->is('reports.dashboard')),
                $this->link('Laporan Komprehensif', 'file-alt', 'reports.comprehensive', $this->is('reports.comprehensive')),
                // $this->link('Laporan Jalur', 'road', 'jalur.reports', $this->is('jalur.reports*')), // JALUR DINONAKTIFKAN
                $this->link('PILOT Comparison', 'balance-scale', 'pilot-comparison.index', $this->is('pilot-comparison.*')),
            ]);
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>|null>
     */
    private function management(): array
    {
        if (! $this->any(['admin', 'super_admin'])) {
            return [];
        }

        return [
            $this->heading('MANAGEMENT'),
            $this->isSuperAdmin ? $this->link('Proyek', 'project-diagram', 'projects.index', $this->is('projects.*')) : null,
            $this->group('Import Excel', 'file-excel', [
                $this->link('Calon Pelanggan', 'users', 'imports.calon-pelanggan.form', $this->is('imports.calon-pelanggan.*')),
                $this->link('Koordinat Calon Pelanggan', 'map-marker-alt', 'imports.coordinates.form', $this->is('imports.coordinates.*')),
            ]),
            $this->link('Koneksi Google Drive', 'cloud-upload-alt', 'admin.drive-connections.index', $this->is('admin.drive-connections.*')),
            // Disembunyikan dari sidebar:
            // ['type' => 'link', 'label' => 'Audit Logs', 'icon' => 'history', 'href' => null, 'active' => false, 'disabled' => true, 'badge' => 'Soon'],
        ];
    }

    /**
     * @return list<array<string, mixed>|null>
     */
    private function system(): array
    {
        if (! $this->any(['super_admin', 'admin'])) {
            return [];
        }

        return [
            $this->heading('SYSTEM'),
            $this->link('System Settings', 'cogs', 'admin.settings', $this->is('admin.settings')),
            $this->link('User Management', 'users-cog', 'admin.users', $this->is('admin.users*')),
            $this->link('Broadcasting', 'bullhorn', 'admin.broadcasts.index', $this->is('admin.broadcasts*')),
        ];
    }

    /**
     * Pending photo approvals, split into customer modules and jalur modules.
     *
     * @param  list<string>  $statuses
     * @return array{0: int, 1: int}
     */
    private function pendingCounts(array $statuses): array
    {
        $counts = PhotoApproval::query()
            ->whereIn('photo_status', $statuses)
            ->forActiveCustomers()
            ->selectRaw('module_name IN (?, ?) as is_jalur, COUNT(*) as total', self::JALUR_MODULES)
            ->groupBy('is_jalur')
            ->pluck('total', 'is_jalur');

        return [(int) ($counts[0] ?? 0), (int) ($counts[1] ?? 0)];
    }

    /**
     * Badge keys, only when the count is above zero (like the Blade @if).
     *
     * @return array<string, mixed>
     */
    private function badge(int $count, string $class): array
    {
        return $count > 0 ? ['badge' => $count, 'badgeClass' => $class] : [];
    }
}
