<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AppSetting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    public const DEFAULT_KECAMATAN = 'DEPOK';
    public const DEFAULT_KOTA_KABUPATEN = 'SLEMAN';
    public const DEFAULT_PROVINSI = 'D.I. YOGYAKARTA';

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            if (!Schema::hasTable('app_settings')) {
                return $default;
            }

            return Cache::remember("app_setting:{$key}", 3600, function () use ($key, $default) {
                $record = static::where('key', $key)->first();
                return ($record && $record->value !== null && $record->value !== '')
                    ? $record->value
                    : $default;
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value !== null ? trim($value) : null]
        );

        Cache::forget("app_setting:{$key}");
    }

    public static function getLocationDefaults(): array
    {
        return [
            'kecamatan' => static::getValue('default_kecamatan', self::DEFAULT_KECAMATAN),
            'kota_kabupaten' => static::getValue('default_kota_kabupaten', self::DEFAULT_KOTA_KABUPATEN),
            'provinsi' => static::getValue('default_provinsi', self::DEFAULT_PROVINSI),
        ];
    }

    /**
     * Default ASME B31.3 specifications for Isometric BOM (SK & SR).
     * Configurable via System Settings -> Spesifikasi Material Isometrik (ASME B31.3).
     */
    public static function defaultIsometricAsmeSpecs(): array
    {
        return [
            'design_code'        => 'ASME B31.3 (Process Piping)',
            'test_standard'      => 'Pneumatic Leak Test & Bubble Test per ASME B31.3 Chapter VI',
            'pressure_rating'    => 'Class 150 / Low Pressure Gas Distribution',
            'general_notes'      => "1. All piping design, fabrication, installation, and testing shall conform to ASME B31.3.\n2. All dimensions are in meters (m) unless noted otherwise. Drawing is Not To Scale (NTS).\n3. Pneumatic test & soap bubble leak test shall be witnessed prior to gas-in.\n4. Threaded joints shall use PTFE seal tape per ASME B1.20.1.",
            'materials' => [
                // SK Materials
                'panjang_pipa_gl_medium_m' => [
                    'module' => 'sk', 'label' => 'Pipa Galvanized Medium 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASTM A53 Gr. B / BS 1387 Medium', 'schedule' => 'Sch. 40 / Medium', 'unit' => 'm',
                ],
                'qty_elbow_1_2_galvanis' => [
                    'module' => 'sk', 'label' => 'Elbow 90° Galvanis 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_sockdraft_galvanis_1_2' => [
                    'module' => 'sk', 'label' => 'Sockdraft / Coupling Galvanis 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_ball_valve_1_2' => [
                    'module' => 'sk', 'label' => 'Ball Valve 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASME B16.34 Brass / Forged Steel', 'schedule' => 'Class 150 / 600 WOG', 'unit' => 'pcs',
                ],
                'qty_nipel_selang_1_2' => [
                    'module' => 'sk', 'label' => 'Nipel Selang 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASTM B16 Brass / Galv. Steel', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_elbow_reduce_3_4_1_2' => [
                    'module' => 'sk', 'label' => 'Elbow Reduce 3/4" x 1/2"', 'size' => 'NPS 3/4" x 1/2"',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_long_elbow_3_4_male_female' => [
                    'module' => 'sk', 'label' => 'Long Elbow 3/4" Male-Female', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_klem_pipa_1_2' => [
                    'module' => 'sk', 'label' => 'Klem Pipa 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'MSS SP-58 Carbon Steel Galv.', 'schedule' => 'Std. Support', 'unit' => 'pcs',
                ],
                'qty_double_nipple_1_2' => [
                    'module' => 'sk', 'label' => 'Double Nipple 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASTM A733 / ASME B1.20.1', 'schedule' => 'Sch. 40', 'unit' => 'pcs',
                ],
                'qty_seal_tape' => [
                    'module' => 'sk', 'label' => 'Seal Tape PTFE', 'size' => '12mm x 10m',
                    'spec' => 'PTFE Thread Sealant (ASME B1.20.1)', 'schedule' => 'Std.', 'unit' => 'roll',
                ],
                'qty_tee_1_2' => [
                    'module' => 'sk', 'label' => 'Tee Galvanis 1/2"', 'size' => 'NPS 1/2" (DN 15)',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],

                // SR Materials
                'panjang_pipa_pe_20mm_m' => [
                    'module' => 'sr', 'label' => 'Pipa PE 20mm', 'size' => 'OD 20mm (DN 15)',
                    'spec' => 'PE 100 / PE 80 (ISO 4437 / ASTM D2513)', 'schedule' => 'SDR 11', 'unit' => 'm',
                ],
                'panjang_pipa_galvanize_3_4_m' => [
                    'module' => 'sr', 'label' => 'Pipa Galvanize 3/4"', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'ASTM A53 Gr. B / BS 1387 Medium', 'schedule' => 'Sch. 40 / Medium', 'unit' => 'm',
                ],
                'qty_tapping_saddle' => [
                    'module' => 'sr', 'label' => 'Tapping Saddle', 'size' => 'Main x 20mm',
                    'spec' => 'PE 100 Electrofusion (ISO 8085-3)', 'schedule' => 'SDR 11', 'unit' => 'pcs',
                ],
                'qty_coupler_20mm' => [
                    'module' => 'sr', 'label' => 'Coupler PE 20mm', 'size' => 'OD 20mm',
                    'spec' => 'PE 100 Electrofusion (ISO 8085-3)', 'schedule' => 'SDR 11', 'unit' => 'pcs',
                ],
                'qty_elbow_90x20' => [
                    'module' => 'sr', 'label' => 'Elbow 90° PE 20mm', 'size' => 'OD 20mm',
                    'spec' => 'PE 100 Electrofusion / Spigot', 'schedule' => 'SDR 11', 'unit' => 'pcs',
                ],
                'qty_transition_fitting' => [
                    'module' => 'sr', 'label' => 'Transition Fitting PE-Steel', 'size' => '20mm x NPS 3/4"',
                    'spec' => 'PE 100 / ASTM A53 Gr. B Transition', 'schedule' => 'SDR 11 / Sch. 40', 'unit' => 'pcs',
                ],
                'qty_ball_valve_3_4' => [
                    'module' => 'sr', 'label' => 'Ball Valve 3/4"', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'ASME B16.34 Brass / Forged Steel', 'schedule' => 'Class 150 / 600 WOG', 'unit' => 'pcs',
                ],
                'qty_double_nipple_3_4' => [
                    'module' => 'sr', 'label' => 'Double Nipple 3/4"', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'ASTM A733 / ASME B1.20.1', 'schedule' => 'Sch. 40', 'unit' => 'pcs',
                ],
                'qty_long_elbow_3_4' => [
                    'module' => 'sr', 'label' => 'Long Elbow 3/4"', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'ASME B16.3 Malleable Iron Galv.', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_regulator_service' => [
                    'module' => 'sr', 'label' => 'Regulator Service', 'size' => 'NPS 3/4"',
                    'spec' => 'EN 334 / ASME B109 Gas Service Reg.', 'schedule' => 'Low Pressure', 'unit' => 'pcs',
                ],
                'qty_coupling_mgrt' => [
                    'module' => 'sr', 'label' => 'Coupling MGRT', 'size' => 'NPS 3/4"',
                    'spec' => 'ASME B16.3 / Brass Meter Union', 'schedule' => 'Class 150', 'unit' => 'pcs',
                ],
                'qty_meter_gas_rumah_tangga' => [
                    'module' => 'sr', 'label' => 'Meter Gas Rumah Tangga (MGRT)', 'size' => 'G1.6 / G2.5',
                    'spec' => 'EN 1359 / OIML R137 Diaphragm Meter', 'schedule' => 'Std.', 'unit' => 'unit',
                ],
                'qty_klem_pipa' => [
                    'module' => 'sr', 'label' => 'Klem Pipa 3/4"', 'size' => 'NPS 3/4" (DN 20)',
                    'spec' => 'MSS SP-58 Carbon Steel Galv.', 'schedule' => 'Std. Support', 'unit' => 'pcs',
                ],
                'qty_sealtape' => [
                    'module' => 'sr', 'label' => 'Seal Tape PTFE', 'size' => '12mm x 10m',
                    'spec' => 'PTFE Thread Sealant (ASME B1.20.1)', 'schedule' => 'Std.', 'unit' => 'roll',
                ],
                'panjang_pondasi_tiang_sr_m' => [
                    'module' => 'sr', 'label' => 'Pondasi Tiang SR', 'size' => 'Concrete Pedestal',
                    'spec' => 'Beton K-175 / Civil Support', 'schedule' => 'Std.', 'unit' => 'm',
                ],
                'panjang_casing_1_inch_m' => [
                    'module' => 'sr', 'label' => 'Pipa Casing 1"', 'size' => 'NPS 1" (DN 25)',
                    'spec' => 'PVC / Galv. Sleeve Protection', 'schedule' => 'Std.', 'unit' => 'm',
                ],
            ],
        ];
    }

    public static function getIsometricAsmeSpecs(): array
    {
        $defaults = static::defaultIsometricAsmeSpecs();
        $raw = static::getValue('isometric_asme_specs');
        if (!$raw) {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $merged = array_merge($defaults, array_intersect_key($decoded, [
            'design_code'     => true,
            'test_standard'   => true,
            'pressure_rating' => true,
            'general_notes'   => true,
        ]));

        $mergedMaterials = $defaults['materials'];
        if (!empty($decoded['materials']) && is_array($decoded['materials'])) {
            foreach ($decoded['materials'] as $key => $mat) {
                if (isset($mergedMaterials[$key]) && is_array($mat)) {
                    $mergedMaterials[$key] = array_merge($mergedMaterials[$key], $mat);
                }
            }
        }
        $merged['materials'] = $mergedMaterials;

        return $merged;
    }

    public static function setIsometricAsmeSpecs(array $specs): void
    {
        static::setValue('isometric_asme_specs', json_encode($specs, JSON_UNESCAPED_UNICODE));
    }
}
