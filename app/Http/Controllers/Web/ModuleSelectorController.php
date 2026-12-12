<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\InputModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModuleSelectorController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (AuthController::shouldPromptSignatureSetup($user)) {
            return redirect()->route('signature.setup');
        }

        $modules = $this->buildAccessibleModules($user);
        // JALUR DINONAKTIFKAN: $user->hasRole('jalur') ? $this->buildJalurExtraLinks() : []
        $jalurExtras = [];

        return Inertia::render('modules/Selector', [
            'userName' => $user->full_name ?: $user->name,
            'modules' => $modules,
            'jalurExtras' => $jalurExtras,
        ]);
    }

    /**
     * Susun daftar tombol modul yang hanya boleh diakses oleh user saat ini,
     * diarahkan langsung ke halaman pembuatan (create) masing-masing modul.
     *
     * @return array<int, array<string, string>>
     */
    private function buildAccessibleModules(User $user): array
    {
        $routes = [
            'customers' => ['customers.create', 'customers.index'],
            'sk' => ['sk.create', 'sk.index'],
            'sr' => ['sr.create', 'sr.index'],
            'gas_in' => ['gas-in.create', 'gas-in.index'],
            // JALUR DINONAKTIFKAN
            // 'jalur_lowering' => ['jalur.lowering.create', 'jalur.lowering.index'],
            // 'jalur_joint' => ['jalur.joint.create', 'jalur.joint.index'],
        ];

        return array_map(function (array $module) use ($routes) {
            [$create, $index] = $routes[$module['key']];

            return [
                'key' => $module['key'],
                'title' => $module['title'],
                'action' => $module['action'],
                'description' => $module['description'],
                'url' => route($create),
                'index_url' => route($index),
                'icon' => 'fas fa-'.$module['icon'],
            ];
        }, InputModules::for($user));
    }

    /**
     * Tautan buat data pendukung modul Jalur bagi akun dengan akses Jalur.
     *
     * @return array<int, array<string, string>>
     */
    private function buildJalurExtraLinks(): array
    {
        return [
            [
                'label' => 'Buat Cluster',
                'url' => route('jalur.clusters.create'),
                'icon' => 'fas fa-layer-group',
            ],
            [
                'label' => 'Buat Line Number',
                'url' => route('jalur.line-numbers.create'),
                'icon' => 'fas fa-list-ol',
            ],
            [
                'label' => 'Buat Joint Number',
                'url' => route('jalur.joint-numbers.create'),
                'icon' => 'fas fa-hashtag',
            ],
        ];
    }
}
