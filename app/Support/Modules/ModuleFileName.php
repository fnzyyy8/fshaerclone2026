<?php

namespace App\Support\Modules;

use App\Models\BaSignature;

/**
 * File names of the SK / SR / Gas In documents and photos, everywhere they leave the app
 * (Google Drive, document download, advanced download):
 *
 *   {Jenis}_{Modul}[_{Varian}]_{Nama Pelanggan}_{Reff ID}.{ext}
 *   e.g. BA_SK_Budi Santoso_00023456.pdf, Pneumatic_SK_Start_Budi Santoso_00023456.jpg
 *
 * The digital isometric (iso_sk / iso_sr) and the uploaded isometric (isometrik_scan slot)
 * share one name: only one of them is the isometric of the module.
 */
class ModuleFileName
{
    /** BA type => name part. */
    public const DOCUMENTS = [
        BaSignature::BA_SK => 'BA_SK',
        BaSignature::ISO_SK => 'Isometric_SK',
        BaSignature::BA_SR => 'BA_SR',
        BaSignature::BA_MGRT => 'BA_SR_MGRT',
        BaSignature::ISO_SR => 'Isometric_SR',
        BaSignature::BA_GAS_IN => 'BA_GasIn',
    ];

    /** Module (photo_approvals.module_name) => photo slot => name part. */
    public const PHOTOS = [
        'sk' => [
            'pneumatic_start' => 'Pneumatic_SK_Start',
            'pneumatic_finish' => 'Pneumatic_SK_End',
            'valve' => 'Valve_SK',
            'isometrik_scan' => 'Isometric_SK',
        ],
        'sr' => [
            'pneumatic_start' => 'Pneumatic_SR_Start',
            'pneumatic_finish' => 'Pneumatic_SR_End',
            'jenis_tapping' => 'Tapping_SR',
            'mgrt' => 'MGRT_SR',
            'pondasi' => 'Pondasi_SR',
            'isometrik_scan' => 'Isometric_SR',
        ],
        'gas_in' => [
            'foto_bubble_test' => 'BubbleTest_GasIn',
            'foto_regulator' => 'Regulator_GasIn',
            'foto_kompor_menyala' => 'Kompor_GasIn',
        ],
    ];

    public static function document(string $baType, string $customerName, string $reffId): string
    {
        $part = self::DOCUMENTS[$baType] ?? str_replace(' ', '_', BaSignature::shortLabelFor($baType));

        return self::name($part, $customerName, $reffId, 'pdf');
    }

    public static function photo(string $module, string $slot, string $customerName, string $reffId, string $ext): string
    {
        $part = self::PHOTOS[$module][$slot] ?? str_replace(' ', '_', ucwords(str_replace('_', ' ', $slot))).'_'.strtoupper($module);

        return self::name($part, $customerName, $reffId, $ext);
    }

    private static function name(string $part, string $customerName, string $reffId, string $ext): string
    {
        $name = implode('_', array_filter([$part, trim($customerName), trim($reffId)], fn ($p) => $p !== ''));
        // Characters a file system or Google Drive refuses, and repeated spaces.
        $name = trim((string) preg_replace(['#[\\\\/:*?"<>|\x00-\x1F]+#', '/\s+/'], ' ', $name));

        return "{$name}.".strtolower($ext ?: 'jpg');
    }
}
