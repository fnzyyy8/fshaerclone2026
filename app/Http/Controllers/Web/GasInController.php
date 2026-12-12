<?php

namespace App\Http\Controllers\Web;

use App\Models\GasInData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * Gas In pages that moved to Vue (Inertia): list, detail and delete. The rest of Gas In (create, edit, photos,
 * approvals) and the mobile API still use GasInDataController.
 */
class GasInController extends InputModuleController
{
    protected const MODULE = 'gas_in';

    public function show(Request $request, GasInData $gasIn): InertiaResponse
    {
        return $this->showRecord($request, $gasIn);
    }

    public function destroy(GasInData $gasIn): RedirectResponse
    {
        return $this->deleteRecord($gasIn);
    }
}
