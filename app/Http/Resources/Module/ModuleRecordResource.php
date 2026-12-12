<?php

namespace App\Http\Resources\Module;

use App\Models\SkData;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of an input module list (modules/RecordIndex.vue). `photo_statuses` is set by
 * ModuleRecordService::paginate().
 *
 * @mixin SkData
 */
class ModuleRecordResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly string $module, private readonly bool $canDelete = false)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $definition = InputModuleRegistry::get($this->module);
        $date = $this->{$definition['date_column']};
        $route = $definition['route'];

        return [
            'id' => $this->id,
            'reff_id_pelanggan' => $this->reff_id_pelanggan,
            'customer_name' => $this->calonPelanggan?->nama_pelanggan,
            'created_by' => $this->createdBy?->full_name ?: $this->createdBy?->name,
            'date' => $date?->format('d/m/Y'),
            'module_status' => $this->module_status,
            'rejected_photos_count' => (int) $this->rejected_photos_count,
            'photo_statuses' => $this->photo_statuses ?? [],
            'show_url' => route("{$route}.show", $this->id),
            'edit_url' => $this->canEdit() ? route("{$route}.edit", $this->id) : null,
            'delete_url' => $this->canDelete ? route("{$route}.destroy", $this->id) : null,
        ];
    }
}
