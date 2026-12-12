<?php

namespace App\Http\Controllers\Web;

use App\Models\SkData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * SK pages that moved to Vue (Inertia): list, detail and delete. The rest of SK (create, edit, photos,
 * approvals) and the mobile API still use SkDataController.
 */
class SkController extends InputModuleController
{
    protected const MODULE = 'sk';

    public function show(Request $request, SkData $sk): InertiaResponse
    {
        return $this->showRecord($request, $sk);
    }

    public function destroy(SkData $sk): RedirectResponse
    {
        return $this->deleteRecord($sk);
    }
}
