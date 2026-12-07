<?php

namespace App\Http\Requests\Project;

use App\Models\Project;

/** Edit a project: same rules as creating one, plus the app's stale-edit check. */
class UpdateProjectRequest extends StoreProjectRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            // Sent by the mobile app: updated_at it loaded, to refuse saving over a newer change.
            'expected_updated_at' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function ignoredProjectId(): ?int
    {
        $project = $this->route('project');

        return $project instanceof Project ? $project->id : null;
    }
}
