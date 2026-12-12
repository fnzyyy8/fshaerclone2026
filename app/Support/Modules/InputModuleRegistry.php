<?php

namespace App\Support\Modules;

use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The customer input modules (SK, SR and Gas In) as data, so their list and detail
 * pages share one repository, service, resource and Vue page (modules/RecordIndex.vue,
 * modules/RecordShow.vue).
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
            'photo_key' => 'SK',          // config('aergas_photos.modules.SK')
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
     * - documents: PDF buttons. Each needs the customer's signature first (ba_type);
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
            'extra_fields' => ['jumlah_tungku' => 'Jumlah Tungku Kompor'],
            'signature_types' => ['ba_sk', 'iso_sk'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara & Isometrik SK',
            'documents' => [
                ['label' => 'PDF Isometrik', 'ba_type' => 'iso_sk', 'ba_label' => 'Isometrik SK (Sambungan Kompor)', 'route' => 'isometrics.pdf', 'route_key' => 'reff', 'params' => ['module' => 'sk'], 'doc_type' => null],
                ['label' => 'Berita Acara', 'ba_type' => 'ba_sk', 'ba_label' => 'Berita Acara SK (Sambungan Kompor)', 'route' => 'sk.berita-acara', 'route_key' => 'id', 'doc_type' => 'ba_sk'],
            ],
        ],
        'sr' => [
            'label' => 'SR',
            'field_role' => 'sr',
            'info_subtitle' => 'Sambungan rumah',
            'extra_fields' => ['jenis_tapping' => 'Jenis Tapping', 'no_seri_mgrt' => 'No. Seri MGRT', 'merk_brand_mgrt' => 'Merk/Brand MGRT'],
            'signature_types' => ['ba_mgrt', 'ba_sr', 'iso_sr'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara MGRT, SR & Isometrik SR',
            'documents' => [
                ['label' => 'PDF Isometrik', 'ba_type' => 'iso_sr', 'ba_label' => 'Isometrik SR (Sambungan Rumah)', 'route' => 'isometrics.pdf', 'route_key' => 'reff', 'params' => ['module' => 'sr'], 'doc_type' => null],
                ['label' => 'Berita Acara MGRT', 'ba_type' => 'ba_mgrt', 'ba_label' => 'Berita Acara MGRT (Meter Gas Rumah Tangga)', 'route' => 'customers.ba-mgrt.preview', 'route_key' => 'reff', 'doc_type' => 'mgrt'],
            ],
        ],
        'gas_in' => [
            'label' => 'Gas In',
            'field_role' => 'gas_in',
            'info_subtitle' => 'Tahap akhir: aktivasi dan uji gas',
            'extra_fields' => ['notes' => 'Catatan'],
            'signature_types' => ['ba_gas_in'],
            'signature_title' => 'Tanda Tangan Pelanggan — Berita Acara Gas In',
            'documents' => [
                ['label' => 'Berita Acara', 'ba_type' => 'ba_gas_in', 'ba_label' => 'Berita Acara Gas In', 'route' => 'gas-in.berita-acara', 'route_key' => 'id', 'doc_type' => 'gas_in'],
            ],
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
}
