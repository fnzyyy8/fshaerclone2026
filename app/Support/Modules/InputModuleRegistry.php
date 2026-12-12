<?php

namespace App\Support\Modules;

use App\Models\SkData;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The customer input modules (SK, later SR and Gas In) as data, so their list pages share
 * one repository, service, resource and Vue page (modules/RecordIndex.vue).
 *
 * Add SR / Gas In here when their pages move to Vue.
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
