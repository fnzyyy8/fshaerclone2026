<?php

namespace App\Http\Controllers\Web;

use App\Models\SrData;
use Illuminate\Http\RedirectResponse;

/**
 * SR pages that moved to Vue (Inertia). The rest of SR (create, show, edit, photos,
 * approvals) and the mobile API still use SrDataController.
 */
class SrController extends InputModuleController
{
    protected const MODULE = 'sr';

    public function destroy(SrData $sr): RedirectResponse
    {
        return $this->deleteRecord($sr);
    }
}
