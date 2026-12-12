<?php

namespace Tests\Feature\Modules;

use App\Models\SrData;

/** /sr as a Vue page (Web\SrController). */
class SrIndexPageTest extends InputModulePageTestCase
{
    protected function slug(): string
    {
        return 'sr';
    }

    protected function module(): string
    {
        return 'sr';
    }

    protected function model(): string
    {
        return SrData::class;
    }

    protected function dateColumn(): string
    {
        return 'tanggal_pemasangan';
    }

    protected function photoModule(): string
    {
        return 'sr';
    }

    protected function slots(): array
    {
        return ['pneumatic_start', 'pneumatic_finish', 'jenis_tapping', 'mgrt', 'pondasi', 'isometrik_scan'];
    }
}
