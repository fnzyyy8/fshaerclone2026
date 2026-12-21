<?php

namespace App\Services;

use App\Models\CalonPelanggan;
use App\Models\ProjectConversionItem;
use App\Models\SkConversionValue;
use App\Models\SkData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Counts of the project's conversion appliances (kompor, water heater, ...) on an SK.
// Sent and validated as konversi[<kode>] by the web form and the mobile app; printed on the
// BA with {{konversi.<kode>}}.
class SkConversionService
{
    // Active items of the customer's project, plus inactive ones the SK already counted.
    public function items(string $reffId, ?SkData $sk = null): Collection
    {
        $projectId = CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)->value('project_id');

        return $this->itemsOfProject($projectId ? (int) $projectId : null, $sk);
    }

    public function itemsOfProject(?int $projectId, ?SkData $sk = null): Collection
    {
        if (! $projectId) {
            return collect();
        }
        $counted = $this->counted($sk);

        return ProjectConversionItem::where('project_id', $projectId)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->filter(fn (ProjectConversionItem $item) => $item->is_active || $counted->has($item->id))
            ->values();
    }

    // For the forms and the app: [{kode, nama, satuan, jumlah}], jumlah null = not filled.
    public function formItems(string $reffId, ?SkData $sk = null): array
    {
        $counted = $this->counted($sk);

        return $this->items($reffId, $sk)->map(fn (ProjectConversionItem $item) => [
            'kode' => $item->kode,
            'nama' => $item->nama,
            'satuan' => $item->satuan,
            'jumlah' => $counted->get($item->id),
        ])->values()->all();
    }

    public function rules(string $reffId, ?SkData $sk = null): array
    {
        $rules = ['konversi' => ['sometimes', 'nullable', 'array']];
        foreach ($this->items($reffId, $sk) as $item) {
            $rules["konversi.{$item->kode}"] = ['nullable', 'integer', 'min:0', 'max:100'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'konversi.*.integer' => 'Jumlah alat konversi harus berupa angka.',
            'konversi.*.min' => 'Jumlah alat konversi minimal 0.',
            'konversi.*.max' => 'Jumlah alat konversi maksimal 100.',
        ];
    }

    // The whole set of the form: an item left empty loses its count. Call only when the request
    // sends konversi, so an older app build without the field keeps the counts.
    public function save(SkData $sk, ?array $values): void
    {
        $values ??= [];
        $items = $this->items((string) $sk->reff_id_pelanggan, $sk);

        DB::transaction(function () use ($sk, $items, $values) {
            foreach ($items as $item) {
                $value = $values[$item->kode] ?? null;
                if ($value === null || $value === '') {
                    $sk->conversionValues()->where('project_conversion_item_id', $item->id)->delete();

                    continue;
                }
                $sk->conversionValues()->updateOrCreate(
                    ['project_conversion_item_id' => $item->id],
                    ['jumlah' => (int) $value],
                );
            }
        });
    }

    // [kode => jumlah] of the SK, e.g. for the audit log and the BA.
    public function values(?SkData $sk): array
    {
        if (! $sk) {
            return [];
        }

        return $sk->conversionValues()->with('item:id,kode')->get()
            ->filter(fn (SkConversionValue $value) => $value->item !== null)
            ->mapWithKeys(fn (SkConversionValue $value) => [$value->item->kode => $value->jumlah])
            ->all();
    }

    private function counted(?SkData $sk): Collection
    {
        return $sk ? $sk->conversionValues()->pluck('jumlah', 'project_conversion_item_id') : collect();
    }
}
