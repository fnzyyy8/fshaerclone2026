<?php

namespace Tests\Feature\Modules;

use App\Models\SkData;

/** /sk as a Vue page (Web\SkController). */
class SkIndexPageTest extends InputModulePageTestCase
{
    protected function slug(): string
    {
        return 'sk';
    }

    protected function module(): string
    {
        return 'sk';
    }

    protected function model(): string
    {
        return SkData::class;
    }

    protected function dateColumn(): string
    {
        return 'tanggal_instalasi';
    }

    protected function photoModule(): string
    {
        return 'sk';
    }

    protected function slots(): array
    {
        return ['pneumatic_start', 'pneumatic_finish', 'valve', 'isometrik_scan'];
    }
}
