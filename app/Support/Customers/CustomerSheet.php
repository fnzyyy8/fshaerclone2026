<?php

namespace App\Support\Customers;

use App\Models\CalonPelanggan;
use App\Services\ExcelService;

/**
 * The customer columns of the Excel import, its template, and the "Data Pelanggan" sheet of
 * the export: one list, so an exported file can be edited and imported again as it is.
 */
class CustomerSheet
{
    /**
     * Column => [heading, other headings accepted on import (normalized, see ExcelService)].
     * The order is the order of the sheet.
     */
    public const COLUMNS = [
        'reff_id_pelanggan' => ['ID Reff', ['reff id', 'reff id pelanggan', 'id reff pelanggan', 'reff']],
        'nama_pelanggan' => ['Nama Pelanggan', ['nama']],
        'no_telepon' => ['No Telepon', ['nomor ponsel', 'no hp', 'nomor telepon', 'telepon']],
        'no_ktp' => ['No KTP', ['nomor ktp', 'nik']],
        'email' => ['Email', []],
        'alamat' => ['Alamat', []],
        'rt' => ['RT', []],
        'rw' => ['RW', []],
        'padukuhan' => ['Padukuhan', ['dusun']],
        'kelurahan' => ['Kelurahan', ['desa', 'kelurahan desa']],
        'kecamatan' => ['Kecamatan', []],
        'kota_kabupaten' => ['Kota/Kabupaten', ['kota', 'kabupaten']],
        'provinsi' => ['Provinsi', []],
        'jenis_pelanggan' => ['Jenis Pelanggan', ['jenis calon pelanggan', 'jenis']],
        'latitude' => ['Latitude', ['lat']],
        'longitude' => ['Longitude', ['lng', 'long']],
        'keterangan' => ['Keterangan', []],
    ];

    /** Stored as text in the sheet: leading zeros stay. */
    public const TEXT_COLUMNS = ['reff_id_pelanggan', 'no_telepon', 'no_ktp', 'rt', 'rw'];

    public const JENIS = [
        'pengembangan' => 'Pengembangan',
        'penetrasi' => 'Penetrasi',
        'on_the_spot_penetrasi' => 'On The Spot Penetrasi',
        'on_the_spot_pengembangan' => 'On The Spot Pengembangan',
    ];

    /** @return list<string> */
    public static function headings(): array
    {
        return array_values(array_map(fn (array $column) => $column[0], self::COLUMNS));
    }

    /** @return list<int> 0-based indexes of TEXT_COLUMNS. */
    public static function textIndexes(): array
    {
        $keys = array_keys(self::COLUMNS);

        return array_values(array_map(fn (string $column) => array_search($column, $keys, true), self::TEXT_COLUMNS));
    }

    /**
     * Normalized heading of the file => column, for the headings it knows.
     *
     * @param  list<string>  $headings
     * @return array<string, string>
     */
    public static function mapHeadings(array $headings): array
    {
        $known = [];
        foreach (self::COLUMNS as $column => [$heading, $aliases]) {
            foreach ([ExcelService::normalizeHeading($heading), ExcelService::normalizeHeading($column), ...$aliases] as $name) {
                $known[$name] = $column;
            }
        }

        return array_intersect_key($known, array_flip($headings));
    }

    /** "On The Spot Penetrasi", "OTS penetrasi", "on_the_spot_penetrasi" → the stored value; null when unknown. */
    public static function jenisFromText(string $text): ?string
    {
        $key = str_replace(['-', ' '], '_', mb_strtolower(trim($text)));
        $key = preg_replace('/^ots_/', 'on_the_spot_', $key);

        return array_key_exists($key, self::JENIS) ? $key : null;
    }

    /** One customer as a sheet row, in the order of COLUMNS. */
    public static function row(CalonPelanggan $customer): array
    {
        return array_map(function (string $column) use ($customer) {
            $value = $customer->getAttribute($column);

            return $column === 'jenis_pelanggan' ? (self::JENIS[$value] ?? $value) : $value;
        }, array_keys(self::COLUMNS));
    }
}
