<?php

namespace App\Http\Controllers\Web;

use App\Models\SkData;
use Illuminate\Http\RedirectResponse;

/**
 * SK pages that moved to Vue (Inertia). The rest of SK (create, show, edit, photos,
 * approvals) and the mobile API still use SkDataController.
 */
class SkController extends InputModuleController
{
    protected const MODULE = 'sk';

    public function destroy(SkData $sk): RedirectResponse
    {
        return $this->deleteRecord($sk);
    }
}
