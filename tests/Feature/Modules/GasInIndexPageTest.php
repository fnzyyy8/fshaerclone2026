<?php

namespace Tests\Feature\Modules;

use App\Models\GasInData;

/** /gas-in as a Vue page (Web\GasInController). */
class GasInIndexPageTest extends InputModulePageTestCase
{
    protected function slug(): string
    {
        return 'gas-in';
    }

    protected function module(): string
    {
        return 'gas_in';
    }

    protected function model(): string
    {
        return GasInData::class;
    }

    protected function dateColumn(): string
    {
        return 'tanggal_gas_in';
    }

    protected function photoModule(): string
    {
        return 'gas_in';
    }

    protected function slots(): array
    {
        return ['foto_bubble_test', 'foto_regulator', 'foto_kompor_menyala'];
    }
}
