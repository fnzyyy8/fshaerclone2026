<?php

namespace App\Http\Controllers\Web;

use App\Models\GasInData;
use Illuminate\Http\RedirectResponse;

/**
 * Gas In pages that moved to Vue (Inertia). The rest of Gas In (create, show, edit,
 * photos, approvals) and the mobile API still use GasInDataController.
 */
class GasInController extends InputModuleController
{
    protected const MODULE = 'gas_in';

    public function destroy(GasInData $gasIn): RedirectResponse
    {
        return $this->deleteRecord($gasIn);
    }
}
