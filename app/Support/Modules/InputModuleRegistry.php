<?php

namespace App\Support\Modules;

use App\Models\BaSignature;
use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The customer input modules (SK, SR and Gas In) as data, so their list, detail, create and edit
 * pages share one repository, service, resource and Vue page (modules/RecordIndex.vue,
 * modules/RecordShow.vue, modules/RecordCreate.vue, modules/RecordEdit.vue).
 */
final class InputModuleRegistry
{
    /**
     * @var array<string, array{
     *     model: class-string<Model>,
     *     photo_key: string,
     *     date_column: string,
     *     route: string,
     *     title: string,
     *     subtitle: string,
     *     date_label: string,
     *     create_label: string,
     * }>
     */
    private const MODULES = [
        'sk' => [
            'model' => SkData::class,
            'photo_key' => 'SK',          // config('jars_photos.modules.SK')
            'date_column' => 'tanggal_instalasi',
            'route' => 'sk',              // route names sk.index, sk.show, ...
            'title' => 'Data SK',
            'subtitle' => 'Daftar Sambungan Kompor',
            'date_label' => 'Tanggal Instalasi',
            'create_label' => 'Buat SK',
        ],
        'sr' => [
            'model' => SrData::class,
            'photo_key' => 'SR',
            'date_column' => 'tanggal_pemasangan',
            'route' => 'sr',
            'title' => 'Data SR',
            'subtitle' => 'Daftar Service Request',
            'date_label' => 'Tanggal Pemasangan',
            'create_label' => 'Buat SR',
        ],
        'gas_in' => [
            'model' => GasInData::class,
            'photo_key' => 'GAS_IN',
            'date_column' => 'tanggal_gas_in',
            'route' => 'gas-in',
            'title' => 'Data Gas In',
            'subtitle' => 'Daftar Gas Installation',
            'date_label' => 'Tanggal Gas In',
            'create_label' => 'Buat Gas In',
        ],
    ];

    /**
     * What the detail page shows besides the shared parts.
     *
     * - field_role: the field account that inputs this module (may edit drafts).
     * - extra_fields: module columns shown under the module info, column => label.
     * - signature_types / signature_title: BA signature card (BaSignature types).
     * - documents: PDF buttons. Each needs the customer's signature first (ba_type); a
     *   Berita Acara is the project's Word template filled in (signatures.preview);
     *   doc_type limits it to accounts with that document type (null = everyone);
     *   route_key "id" passes the record id, "reff" the customer reff id.
     *
     * @var array<string, array{
     *     label: string,
     *     field_role: string,
     *     info_subtitle: string,
     *     extra_fields: array<string, string>,
     *     signature_types: list<string>,
     *     signature_title: string,
     *     documents: list<array{label: string, ba_type: string, ba_label: string, route: string, route_key: 'id'|'reff', params?: array<string, string>, doc_type: ?string}>,
     * }>
     */
    private const DETAILS = [
        'sk' => [
            'label' => 'SK',
            'field_role' => 'sk',
            'info_subtitle' => 'Sambungan kompor',
            // jumlah_tungku is hidden: stoves are counted as a conversion appliance of the project (konversi.kompor).
            'extra_fields' => ['tekanan_uji' => 'Tekanan Uji (bar)', 'holding_time' => 'Holding Time (menit)', 'isometric_source_label' => 'Sumber Isometrik'],
            'signature_types' => ['ba_sk', 'iso_sk'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara & Isometrik SK',
            'documents' => [
                ['label' => 'PDF Isometrik', 'ba_type' => 'iso_sk', 'ba_label' => 'Isometrik SK (Sambungan Kompor)', 'route' => 'isometrics.pdf', 'route_key' => 'reff', 'params' => ['module' => 'sk'], 'doc_type' => null],
                ['label' => 'Berita Acara', 'ba_type' => 'ba_sk', 'ba_label' => 'Berita Acara SK (Sambungan Kompor)', 'route' => 'signatures.preview', 'route_key' => 'reff', 'params' => ['baType' => 'ba_sk'], 'doc_type' => 'ba_sk'],
            ],
        ],
        'sr' => [
            'label' => 'SR',
            'field_role' => 'sr',
            'info_subtitle' => 'Sambungan rumah',
            'extra_fields' => ['jenis_tapping' => 'Jenis Tapping', 'no_seri_mgrt' => 'No. Seri MGRT', 'merk_brand_mgrt' => 'Merk/Brand MGRT', 'nama_operator' => 'Nama Operator', 'tekanan_uji' => 'Tekanan Uji (bar)', 'holding_time' => 'Holding Time (menit)', 'isometric_source_label' => 'Sumber Isometrik'],
            'signature_types' => ['ba_mgrt', 'ba_sr', 'iso_sr'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara MGRT, SR & Isometrik SR',
            'documents' => [
                ['label' => 'PDF Isometrik', 'ba_type' => 'iso_sr', 'ba_label' => 'Isometrik SR (Sambungan Rumah)', 'route' => 'isometrics.pdf', 'route_key' => 'reff', 'params' => ['module' => 'sr'], 'doc_type' => null],
                ['label' => 'Berita Acara MGRT', 'ba_type' => 'ba_mgrt', 'ba_label' => 'Berita Acara MGRT (Meter Gas Rumah Tangga)', 'route' => 'signatures.preview', 'route_key' => 'reff', 'params' => ['baType' => 'ba_mgrt'], 'doc_type' => 'mgrt'],
                ['label' => 'Berita Acara SR', 'ba_type' => 'ba_sr', 'ba_label' => 'Berita Acara SR (Service Regulator)', 'route' => 'signatures.preview', 'route_key' => 'reff', 'params' => ['baType' => 'ba_sr'], 'doc_type' => 'ba_sr'],
            ],
        ],
        'gas_in' => [
            'label' => 'Gas In',
            'field_role' => 'gas_in',
            'info_subtitle' => 'Tahap akhir: aktivasi dan uji gas',
            'extra_fields' => [
                'awal_kalibrasi_label' => 'Awal Kalibrasi',
                'stand_meter_awal' => 'Stand Meter Awal (m³)',
                'tekanan' => 'Tekanan (mbar)',
                'suhu' => 'Suhu (°C)',
                'notes' => 'Catatan',
            ],
            'signature_types' => ['ba_gas_in'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara Gas In',
            'documents' => [
                ['label' => 'Berita Acara', 'ba_type' => 'ba_gas_in', 'ba_label' => 'Berita Acara Gas In', 'route' => 'signatures.preview', 'route_key' => 'reff', 'params' => ['baType' => 'ba_gas_in'], 'doc_type' => 'gas_in'],
            ],
        ],
    ];

    /**
     * What the create and edit pages (modules/RecordCreate.vue, modules/RecordEdit.vue) show.
     *
     * - materials: number inputs, in form order. `required` blocks saving while empty;
     *   `positive` also refuses 0; `max` matches the validation rules of the model;
     *   unit "meter" takes decimals.
     * - fields: other columns the edit page fills in (besides materials and the date).
     * - isometric: shows the isometric editor (fills the materials from the drawing).
     * - iso_lock / material_lock: BA signature types that lock the drawing / the
     *   material update once signed (BaSignatureService::getEditLockStatus).
     *
     * @var array<string, array{
     *     materials: list<array{field: string, label: string, unit: 'meter'|'pcs', required: bool, positive?: bool, min?: int, max: int, hint?: string, wide?: bool}>,
     *     fields: list<string>,
     *     isometric: bool,
     *     iso_lock: list<string>,
     *     material_lock: list<string>,
     * }>
     */
    private const FORMS = [
        'sk' => [
            'materials' => [
                ['field' => 'panjang_pipa_gl_medium_m', 'label' => 'Panjang Pipa 1/2" GL Medium (meter)', 'unit' => 'meter', 'required' => true, 'positive' => true, 'max' => 1000, 'wide' => true],
                ['field' => 'qty_elbow_1_2_galvanis', 'label' => 'Elbow 1/2" Galvanis (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_sockdraft_galvanis_1_2', 'label' => 'SockDraft Galvanis Dia 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_ball_valve_1_2', 'label' => 'Ball Valve 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_nipel_selang_1_2', 'label' => 'Nipel Selang 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_elbow_reduce_3_4_1_2', 'label' => 'Elbow Reduce 3/4" x 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_long_elbow_3_4_male_female', 'label' => 'Long Elbow 3/4" Male Female (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_klem_pipa_1_2', 'label' => 'Klem Pipa 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_double_nipple_1_2', 'label' => 'Double Nipple 1/2" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_seal_tape', 'label' => 'Seal Tape (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_tee_1_2', 'label' => 'Tee 1/2" (Pcs) - Opsional', 'unit' => 'pcs', 'required' => false, 'max' => 100],
            ],
            'fields' => ['isometric_source', 'tekanan_uji', 'holding_time'],
            'isometric' => true,
            'iso_lock' => [BaSignature::ISO_SK],
            'material_lock' => [BaSignature::ISO_SK, BaSignature::BA_SK],
        ],
        'sr' => [
            'materials' => [
                ['field' => 'qty_tapping_saddle', 'label' => 'Tapping Saddle (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_coupler_20mm', 'label' => 'Coupler 20 mm (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'panjang_pipa_pe_20mm_m', 'label' => 'Pipa PE 20 mm (meter)', 'unit' => 'meter', 'required' => true, 'max' => 1000],
                ['field' => 'qty_elbow_90x20', 'label' => 'Elbow 90 x 20 mm (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_transition_fitting', 'label' => 'Transition Fitting (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'panjang_pondasi_tiang_sr_m', 'label' => 'Pondasi Tiang SR (meter)', 'unit' => 'meter', 'required' => true, 'max' => 100],
                ['field' => 'panjang_pipa_galvanize_3_4_m', 'label' => 'Pipa Galvanize 3/4" (meter)', 'unit' => 'meter', 'required' => true, 'max' => 100],
                ['field' => 'qty_klem_pipa', 'label' => 'Klem Pipa (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_ball_valve_3_4', 'label' => 'Ball Valve 3/4" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_double_nipple_3_4', 'label' => 'Double Nipple 3/4" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_long_elbow_3_4', 'label' => 'Long Elbow 3/4" (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_regulator_service', 'label' => 'Regulator Service (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_coupling_mgrt', 'label' => 'Coupling MGRT (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'qty_meter_gas_rumah_tangga', 'label' => 'Meter Gas Rumah Tangga (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
                ['field' => 'panjang_casing_1_inch_m', 'label' => 'Casing 1" (meter)', 'unit' => 'meter', 'required' => true, 'max' => 100],
                ['field' => 'qty_sealtape', 'label' => 'Sealtape (Pcs)', 'unit' => 'pcs', 'required' => true, 'max' => 100],
            ],
            'fields' => ['jenis_tapping', 'no_seri_mgrt', 'merk_brand_mgrt', 'nama_operator', 'isometric_source', 'tekanan_uji', 'holding_time'],
            'isometric' => true,
            'iso_lock' => [BaSignature::ISO_SR],
            'material_lock' => [BaSignature::ISO_SR, BaSignature::BA_SR, BaSignature::BA_MGRT],
        ],
        'gas_in' => [
            'materials' => [],
            'fields' => ['notes', 'awal_kalibrasi', 'stand_meter_awal', 'tekanan', 'suhu'],
            'isometric' => false,
            'iso_lock' => [],
            // No materials: a signed BA Gas In locks the record and its photos.
            'material_lock' => [BaSignature::BA_GAS_IN],
        ],
    ];

    /** Statuses of the module_status filter, in workflow order. */
    public const STATUSES = [
        'draft' => 'Draft',
        'tracer_review' => 'Tracer Review',
        'cgp_review' => 'CGP Review',
        'completed' => 'Completed',
        'rejected' => 'Rejected',
    ];

    /** @return array{model: class-string<Model>, photo_key: string, date_column: string, route: string, title: string, subtitle: string, date_label: string, create_label: string} */
    public static function get(string $module): array
    {
        return self::MODULES[$module] ?? throw new InvalidArgumentException("Unknown input module [{$module}].");
    }

    /** @return array{label: string, field_role: string, info_subtitle: string, extra_fields: array<string, string>, signature_types: list<string>, signature_title: string, documents: list<array<string, mixed>>} */
    public static function detail(string $module): array
    {
        return self::DETAILS[$module] ?? throw new InvalidArgumentException("Unknown input module [{$module}].");
    }

    /** @return array{materials: list<array<string, mixed>>, fields: list<string>, isometric: bool, iso_lock: list<string>, material_lock: list<string>} */
    public static function form(string $module): array
    {
        return self::FORMS[$module] ?? throw new InvalidArgumentException("Unknown input module [{$module}].");
    }
}
