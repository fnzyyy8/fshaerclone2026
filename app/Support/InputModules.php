<?php

namespace App\Support;

use App\Models\User;

/**
 * The input modules a field user can open: the "Pilih Modul" page on the web
 * and the module menu in the mobile app are both built from this list, so
 * they always show the same cards for the same account.
 */
class InputModules
{
    /**
     * Each entry: role that grants it, card text, Font Awesome icon (web and
     * app use the same names), and whether the mobile API supports it yet.
     */
    private const MODULES = [
        [
            'key' => 'customers',
            'role' => 'customer_inputer',
            'title' => 'Calon Pelanggan',
            'action' => 'Buat Data Calon Pelanggan',
            'description' => 'Daftarkan data calon pelanggan baru ke sistem.',
            'icon' => 'user-plus',
            'mobile' => true,
        ],
        [
            'key' => 'sk',
            'role' => 'sk',
            'title' => 'SK (Sambungan Kompor)',
            'action' => 'Buat Form SK',
            'description' => 'Input formulir dan foto instalasi SK baru.',
            'icon' => 'fire',
            'mobile' => true,
        ],
        [
            'key' => 'sr',
            'role' => 'sr',
            'title' => 'SR (Sambungan Rumah)',
            'action' => 'Buat Form SR',
            'description' => 'Input formulir dan foto pemasangan SR baru.',
            'icon' => 'house-user',
            'mobile' => true,
        ],
        [
            'key' => 'gas_in',
            'role' => 'gas_in',
            'title' => 'Gas In',
            'action' => 'Buat Form Gas In',
            'description' => 'Input formulir dan dokumentasi Gas In baru.',
            'icon' => 'gas-pump',
            'mobile' => true,
        ],
        // JALUR DINONAKTIFKAN: modul Jalur disembunyikan sementara.
        // [
        //     'key' => 'jalur_lowering',
        //     'role' => 'jalur',
        //     'title' => 'Jalur - Lowering',
        //     'action' => 'Buat Data Lowering',
        //     'description' => 'Input laporan penggelaran dan lowering pipa baru.',
        //     'icon' => 'arrow-down',
        //     'mobile' => false,
        // ],
        // [
        //     'key' => 'jalur_joint',
        //     'role' => 'jalur',
        //     'title' => 'Jalur - Joint',
        //     'action' => 'Buat Data Joint',
        //     'description' => 'Input laporan sambungan dan fitting pipa baru.',
        //     'icon' => 'link',
        //     'mobile' => false,
        // ],
    ];

    /**
     * @return array<int, array{key: string, title: string, action: string, description: string, icon: string, mobile: bool}>
     */
    public static function for(User $user): array
    {
        $modules = [];
        foreach (self::MODULES as $module) {
            if ($user->hasRole($module['role'])) {
                unset($module['role']);
                $modules[] = $module;
            }
        }

        return $modules;
    }
}
