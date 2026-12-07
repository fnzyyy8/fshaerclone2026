<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LocationOption extends Model
{
    protected $table = 'location_options';

    protected $fillable = ['type', 'parent_id', 'name'];

    public const TYPES = [
        'provinsi',
        'kota_kabupaten',
        'kecamatan',
        'kelurahan',
    ];

    public const PARENT_TYPE_MAP = [
        'provinsi' => null,
        'kota_kabupaten' => 'provinsi',
        'kecamatan' => 'kota_kabupaten',
        'kelurahan' => 'kecamatan',
    ];

    public const CACHE_KEY = 'location_options:hierarchy';

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function getUsageCount(string $type, string $name): int
    {
        if (! in_array($type, self::TYPES, true)) {
            return 0;
        }

        if (! Schema::hasTable('calon_pelanggan') || ! Schema::hasColumn('calon_pelanggan', $type)) {
            return 0;
        }

        $normalized = mb_strtolower(trim($name));
        if ($normalized === '') {
            return 0;
        }

        return (int) DB::table('calon_pelanggan')
            ->whereNotNull($type)
            ->whereRaw("LOWER(TRIM(`{$type}`)) = ?", [$normalized])
            ->count();
    }

    public static function isDefaultValue(string $type, string $name): bool
    {
        if (! in_array($type, ['provinsi', 'kota_kabupaten', 'kecamatan'], true)) {
            return false;
        }

        $defaults = AppSetting::getLocationDefaults();
        $defaultVal = mb_strtolower(trim((string) ($defaults[$type] ?? '')));

        return $defaultVal !== '' && $defaultVal === mb_strtolower(trim($name));
    }

    public static function getGroupedOptions(): array
    {
        $empty = [
            'provinsi' => [],
            'kota_kabupaten' => [],
            'kecamatan' => [],
            'kelurahan' => [],
        ];

        try {
            if (! Schema::hasTable('location_options')) {
                return $empty;
            }

            $usageMaps = [];
            $hasTable = Schema::hasTable('calon_pelanggan');
            foreach (self::TYPES as $type) {
                $usageMaps[$type] = [];
                if ($hasTable && Schema::hasColumn('calon_pelanggan', $type)) {
                    $counts = DB::table('calon_pelanggan')
                        ->selectRaw("LOWER(TRIM(`{$type}`)) as norm_val, COUNT(*) as cnt")
                        ->whereNotNull($type)
                        ->where($type, '!=', '')
                        ->groupBy('norm_val')
                        ->pluck('cnt', 'norm_val');

                    foreach ($counts as $k => $v) {
                        $usageMaps[$type][(string) $k] = (int) $v;
                    }
                }
            }

            $childrenCounts = [];
            if (Schema::hasColumn('location_options', 'parent_id')) {
                $rawChildCounts = DB::table('location_options')
                    ->selectRaw('parent_id, COUNT(*) as cnt')
                    ->whereNotNull('parent_id')
                    ->groupBy('parent_id')
                    ->pluck('cnt', 'parent_id');
                foreach ($rawChildCounts as $pid => $cnt) {
                    $childrenCounts[(int) $pid] = (int) $cnt;
                }
            }

            $defaults = AppSetting::getLocationDefaults();
            $defaultNorm = [
                'provinsi' => mb_strtolower(trim((string) ($defaults['provinsi'] ?? ''))),
                'kota_kabupaten' => mb_strtolower(trim((string) ($defaults['kota_kabupaten'] ?? ''))),
                'kecamatan' => mb_strtolower(trim((string) ($defaults['kecamatan'] ?? ''))),
                'kelurahan' => '',
            ];

            $grouped = $empty;
            $hasParentCol = Schema::hasColumn('location_options', 'parent_id');
            $cols = $hasParentCol ? ['id', 'type', 'parent_id', 'name'] : ['id', 'type', 'name'];
            $rows = static::orderBy('name')->get($cols);

            foreach ($rows as $row) {
                if (! isset($grouped[$row->type])) {
                    continue;
                }
                $norm = mb_strtolower(trim($row->name));
                $usageCount = $usageMaps[$row->type][$norm] ?? 0;
                $childCount = $childrenCounts[(int) $row->id] ?? 0;
                $isDefault = $defaultNorm[$row->type] !== '' && $defaultNorm[$row->type] === $norm;

                $grouped[$row->type][] = [
                    'id' => (int) $row->id,
                    'parent_id' => $hasParentCol && $row->parent_id ? (int) $row->parent_id : null,
                    'name' => $row->name,
                    'usage_count' => $usageCount,
                    'children_count' => $childCount,
                    'is_default' => $isDefault,
                    'can_delete' => ($usageCount === 0 && $childCount === 0 && ! $isDefault),
                ];
            }

            return $grouped;
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    public static function getHierarchyForForms(): array
    {
        $empty = [
            'provinsi' => [],
            'kota_kabupaten' => [],
            'kecamatan' => [],
            'kelurahan' => [],
        ];

        try {
            if (! Schema::hasTable('location_options')) {
                return $empty;
            }

            return Cache::remember(self::CACHE_KEY, 3600, function () use ($empty) {
                $result = $empty;
                $hasParentCol = Schema::hasColumn('location_options', 'parent_id');
                $cols = $hasParentCol ? ['id', 'type', 'parent_id', 'name'] : ['id', 'type', 'name'];
                $rows = static::orderBy('name')->get($cols);

                foreach ($rows as $row) {
                    if (isset($result[$row->type])) {
                        $result[$row->type][] = [
                            'id' => (int) $row->id,
                            'parent_id' => $hasParentCol && $row->parent_id ? (int) $row->parent_id : null,
                            'name' => $row->name,
                        ];
                    }
                }

                return $result;
            });
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    public static function ensureOption(string $type, ?string $name, ?int $parentId = null): ?self
    {
        if (! in_array($type, self::TYPES, true)) {
            return null;
        }

        $trimmed = $name !== null ? trim($name) : '';
        if ($trimmed === '' || ! Schema::hasTable('location_options')) {
            return null;
        }

        $hasParentCol = Schema::hasColumn('location_options', 'parent_id');
        if ($type === 'provinsi') {
            $parentId = null;
        }

        $query = static::where('type', $type)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($trimmed)]);

        if ($hasParentCol) {
            if ($parentId !== null) {
                $query->where('parent_id', $parentId);
            } else {
                $query->whereNull('parent_id');
            }
        }

        $existing = $query->first();
        if ($existing) {
            return $existing;
        }

        $attributes = [
            'type' => $type,
            'name' => $trimmed,
        ];
        if ($hasParentCol) {
            $attributes['parent_id'] = $parentId;
        }

        $option = static::create($attributes);
        Cache::forget(self::CACHE_KEY);

        return $option;
    }

    public static function ensureHierarchy(
        ?string $provinsi,
        ?string $kotaKabupaten,
        ?string $kecamatan,
        ?string $kelurahan = null
    ): void {
        $prov = static::ensureOption('provinsi', $provinsi, null);
        $kota = static::ensureOption('kota_kabupaten', $kotaKabupaten, $prov?->id);
        $kec = static::ensureOption('kecamatan', $kecamatan, $kota?->id);
        if ($kelurahan !== null && trim($kelurahan) !== '') {
            static::ensureOption('kelurahan', $kelurahan, $kec?->id);
        }
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Fill empty upper levels (kecamatan, kota_kabupaten, provinsi) from the
     * location hierarchy, starting at the most specific level that is filled.
     * Values that are already set are never changed. A parent is only filled
     * when every matching option by that name points to the same parent name,
     * so an ambiguous name (same kelurahan in two kecamatan) is left empty.
     *
     * @param  array<string, string|null>  $location  keyed by LocationOption::TYPES
     * @return array<string, string|null>
     */
    public static function fillMissingParents(array $location): array
    {
        $hierarchy = static::getHierarchyForForms();

        $byId = [];
        foreach ($hierarchy as $type => $options) {
            foreach ($options as $option) {
                $byId[$option['id']] = $option + ['type' => $type];
            }
        }

        $childToParent = [
            'kelurahan' => 'kecamatan',
            'kecamatan' => 'kota_kabupaten',
            'kota_kabupaten' => 'provinsi',
        ];

        foreach ($childToParent as $childType => $parentType) {
            $childName = trim((string) ($location[$childType] ?? ''));
            if ($childName === '' || trim((string) ($location[$parentType] ?? '')) !== '') {
                continue;
            }

            $needle = mb_strtolower($childName);
            $parentNames = [];
            foreach ($hierarchy[$childType] ?? [] as $option) {
                if (mb_strtolower(trim($option['name'])) !== $needle || ! $option['parent_id']) {
                    continue;
                }
                $parent = $byId[$option['parent_id']] ?? null;
                if ($parent && $parent['type'] === $parentType) {
                    $parentNames[mb_strtolower(trim($parent['name']))] = $parent['name'];
                }
            }

            if (count($parentNames) === 1) {
                $location[$parentType] = reset($parentNames);
            }
        }

        return $location;
    }
}
