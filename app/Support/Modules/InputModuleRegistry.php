<?php

namespace App\Support\Modules;

use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The customer input modules (SK, SR and Gas In) as data, so their list pages share
 * one repository, service, resource and Vue page (modules/RecordIndex.vue).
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
}
