<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AppSetting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    public const DEFAULT_KECAMATAN = 'DEPOK';
    public const DEFAULT_KOTA_KABUPATEN = 'SLEMAN';
    public const DEFAULT_PROVINSI = 'D.I. YOGYAKARTA';

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            if (!Schema::hasTable('app_settings')) {
                return $default;
            }

            return Cache::remember("app_setting:{$key}", 3600, function () use ($key, $default) {
                $record = static::where('key', $key)->first();
                return ($record && $record->value !== null && $record->value !== '')
                    ? $record->value
                    : $default;
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value !== null ? trim($value) : null]
        );

        Cache::forget("app_setting:{$key}");
    }

    public static function getLocationDefaults(): array
    {
        return [
            'kecamatan' => static::getValue('default_kecamatan', self::DEFAULT_KECAMATAN),
            'kota_kabupaten' => static::getValue('default_kota_kabupaten', self::DEFAULT_KOTA_KABUPATEN),
            'provinsi' => static::getValue('default_provinsi', self::DEFAULT_PROVINSI),
        ];
    }
}
