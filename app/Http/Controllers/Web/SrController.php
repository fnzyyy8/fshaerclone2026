<?php

namespace App\Http\Controllers\Web;

use App\Models\SrData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * SR pages that moved to Vue (Inertia): list, detail, create, edit and delete. Saving,
 * photos, approvals and the mobile API still use SrDataController.
 */
class SrController extends InputModuleController
{
    protected const MODULE = 'sr';

    public function show(Request $request, SrData $sr): InertiaResponse
    {
        return $this->showRecord($request, $sr);
    }

    public function edit(SrData $sr): InertiaResponse
    {
        return $this->editRecord($sr);
    }

    public function destroy(SrData $sr): RedirectResponse
    {
        return $this->deleteRecord($sr);
    }
}
