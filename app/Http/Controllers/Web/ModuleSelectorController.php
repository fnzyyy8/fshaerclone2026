<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModuleSelectorController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (AuthController::shouldPromptSignatureSetup($user)) {
            return redirect()->route('signature.setup');
        }

        $modules = $this->buildAccessibleModules($user);
        $jalurExtras = $user->hasRole('jalur') ? $this->buildJalurExtraLinks() : [];

        return view('modules.selector', [
            'user'        => $user,
            'modules'     => $modules,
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
        $modules = [];

        if ($user->hasRole('customer_inputer')) {
            $modules[] = [
                'key'         => 'customers',
                'title'       => 'Calon Pelanggan',
                'action'      => 'Buat Data Calon Pelanggan',
                'description' => 'Daftarkan data calon pelanggan baru ke sistem.',
                'url'         => route('customers.create'),
                'index_url'   => route('customers.index'),
                'icon'        => 'fas fa-user-plus',
            ];
        }

        if ($user->hasRole('sk')) {
            $modules[] = [
                'key'         => 'sk',
                'title'       => 'SK (Sambungan Kompor)',
                'action'      => 'Buat Form SK',
                'description' => 'Input formulir dan foto instalasi SK baru.',
                'url'         => route('sk.create'),
                'index_url'   => route('sk.index'),
                'icon'        => 'fas fa-fire',
            ];
        }

        if ($user->hasRole('sr')) {
            $modules[] = [
                'key'         => 'sr',
                'title'       => 'SR (Sambungan Rumah)',
                'action'      => 'Buat Form SR',
                'description' => 'Input formulir dan foto pemasangan SR baru.',
                'url'         => route('sr.create'),
                'index_url'   => route('sr.index'),
                'icon'        => 'fas fa-house-user',
            ];
        }

        if ($user->hasRole('gas_in')) {
            $modules[] = [
                'key'         => 'gas_in',
                'title'       => 'Gas In',
                'action'      => 'Buat Form Gas In',
                'description' => 'Input formulir dan dokumentasi Gas In baru.',
                'url'         => route('gas-in.create'),
                'index_url'   => route('gas-in.index'),
                'icon'        => 'fas fa-gas-pump',
            ];
        }

        if ($user->hasRole('jalur')) {
            $modules[] = [
                'key'         => 'jalur_lowering',
                'title'       => 'Jalur - Lowering',
                'action'      => 'Buat Data Lowering',
                'description' => 'Input laporan penggelaran dan lowering pipa baru.',
                'url'         => route('jalur.lowering.create'),
                'index_url'   => route('jalur.lowering.index'),
                'icon'        => 'fas fa-arrow-down',
            ];

            $modules[] = [
                'key'         => 'jalur_joint',
                'title'       => 'Jalur - Joint',
                'action'      => 'Buat Data Joint',
                'description' => 'Input laporan sambungan dan fitting pipa baru.',
                'url'         => route('jalur.joint.create'),
                'index_url'   => route('jalur.joint.index'),
                'icon'        => 'fas fa-link',
            ];
        }

        return $modules;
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
                'url'   => route('jalur.clusters.create'),
                'icon'  => 'fas fa-layer-group',
            ],
            [
                'label' => 'Buat Line Number',
                'url'   => route('jalur.line-numbers.create'),
                'icon'  => 'fas fa-list-ol',
            ],
            [
                'label' => 'Buat Joint Number',
                'url'   => route('jalur.joint-numbers.create'),
                'icon'  => 'fas fa-hashtag',
            ],
        ];
    }
}
