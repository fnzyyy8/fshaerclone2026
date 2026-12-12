<?php

namespace App\Http\Controllers\Web;

use App\Models\SrData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * SR pages that moved to Vue (Inertia): list, detail and delete. The rest of SR (create, edit, photos,
 * approvals) and the mobile API still use SrDataController.
 */
class SrController extends InputModuleController
{
    protected const MODULE = 'sr';

    public function show(Request $request, SrData $sr): InertiaResponse
    {
        return $this->showRecord($request, $sr);
    }

    public function destroy(SrData $sr): RedirectResponse
    {
        return $this->deleteRecord($sr);
    }
}
