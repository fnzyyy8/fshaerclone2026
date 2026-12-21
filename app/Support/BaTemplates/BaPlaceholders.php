<?php

namespace App\Support\BaTemplates;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * The placeholders a BA template (.docx) may use: {{tabel.kolom}} named after the database,
 * optionally with a format, e.g. {{sk_data.tanggal_instalasi | hari}}. Spaces inside the
 * braces are ignored.
 *
 * - Data tables (TABLES): any column except ids, user ids and timestamps of the system.
 * - users.full_name / users.name: the officer who did the module of the BA.
 * - ttd.*: signature images and signer names: the customer and the officer sign in the field,
 *   the CGP reviewer at the CGP approval of the BA (only when the template has {{ttd.cgp}}).
 */
class BaPlaceholders
{
    /** Tables whose columns may be used. */
    public const TABLES = ['calon_pelanggan', 'sk_data', 'sr_data', 'gas_in_data', 'projects'];

    public const USER_COLUMNS = ['full_name', 'name'];

    // {{konversi.<kode>}}: SK count of a conversion appliance of the template's project
    // (project_conversion_items.kode); an item not filled prints "-".
    public const CONVERSION = 'konversi';

    public const SIGNATURE_KEYS = [
        'pelanggan' => 'Tanda tangan pelanggan',
        'petugas' => 'Tanda tangan petugas',
        'nama_pelanggan' => 'Nama penanda tangan (pelanggan)',
        'cgp' => 'Tanda tangan CGP',
        'nama_cgp' => 'Nama penanda tangan (CGP)',
    ];

    public const FORMATS = [
        'hari' => 'Nama hari, mis. Senin',
        'tanggal' => 'Tanggal dalam kata, mis. Lima Belas',
        'bulan' => 'Nama bulan, mis. Desember',
        'tahun' => 'Tahun dalam kata, mis. Dua Ribu Dua Puluh Enam',
    ];

    /** Columns that are internal or private and never printed. */
    private const HIDDEN_COLUMNS = ['id', 'password', 'remember_token', 'deleted_at'];

    private const HIDDEN_SUFFIXES = ['_id', '_by'];

    private const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** Example values for the preview; other columns show "(nama kolom)". */
    private const SAMPLES = [
        'calon_pelanggan.reff_id_pelanggan' => '330101234567',
        'calon_pelanggan.nama_pelanggan' => 'Budi Santoso',
        'calon_pelanggan.no_ktp' => '3404011201800001',
        'calon_pelanggan.alamat' => 'Jl. Melati No. 12',
        'calon_pelanggan.rt' => '003',
        'calon_pelanggan.rw' => '005',
        'calon_pelanggan.padukuhan' => 'Karangasem',
        'calon_pelanggan.kelurahan' => 'Caturtunggal',
        'calon_pelanggan.kecamatan' => 'Depok',
        'calon_pelanggan.kota_kabupaten' => 'Sleman',
        'calon_pelanggan.provinsi' => 'DI Yogyakarta',
        'calon_pelanggan.no_telepon' => '081234567890',
        'calon_pelanggan.email' => 'budi@contoh.id',
        'sk_data.panjang_pipa_gl_medium_m' => '12',
        'sk_data.jumlah_tungku' => '2',
        'sr_data.nama_operator' => 'Slamet Riyadi',
        'sr_data.no_seri_mgrt' => 'MG-2026-00123',
        'sr_data.merk_brand_mgrt' => 'Itron',
        'projects.area' => 'Sleman',
        'users.full_name' => 'Andi Pratama',
        'users.name' => 'andi',
        'ttd.nama_pelanggan' => 'Budi Santoso',
        'ttd.nama_cgp' => 'Rina Wulandari',
    ];

    private const SAMPLE_DATE = '2026-12-15';

    /** @var array<string, array<int, string>> */
    private static array $columns = [];

    /**
     * Normalises "{{ sk_data.tanggal_instalasi | hari }}" (with or without braces) to
     * "sk_data.tanggal_instalasi|hari".
     */
    public static function normalize(string $raw): string
    {
        $raw = trim($raw);
        if (str_starts_with($raw, '{{') && str_ends_with($raw, '}}')) {
            $raw = substr($raw, 2, -2);
        }
        $parts = array_map('trim', explode('|', $raw, 2));

        return $parts[0].(isset($parts[1]) && $parts[1] !== '' ? '|'.$parts[1] : '');
    }

    /** True when the (normalised) placeholder names a column or key that exists, with a known format. */
    public static function isKnown(string $placeholder, array $conversionKodes = []): bool
    {
        [$key, $format] = array_pad(explode('|', $placeholder, 2), 2, null);
        if ($format !== null && ! array_key_exists($format, self::FORMATS)) {
            return false;
        }
        [$table, $column] = array_pad(explode('.', $key, 2), 2, '');

        return match (true) {
            $table === 'ttd' => array_key_exists($column, self::SIGNATURE_KEYS) && $format === null,
            $table === 'users' => in_array($column, self::USER_COLUMNS, true),
            $table === self::CONVERSION => in_array($column, $conversionKodes, true) && $format === null,
            in_array($table, self::TABLES, true) => in_array($column, self::columns($table), true),
            default => false,
        };
    }

    /**
     * @param  array<int, string>  $placeholders  normalised
     * @return array<int, string> the unknown ones
     */
    public static function unknown(array $placeholders, array $conversionKodes = []): array
    {
        return array_values(array_filter($placeholders, fn (string $p) => ! self::isKnown($p, $conversionKodes)));
    }

    /** Printable columns of a data table. @return array<int, string> */
    public static function columns(string $table): array
    {
        return self::$columns[$table] ??= array_values(array_filter(
            Schema::getColumnListing($table),
            fn (string $column) => ! in_array($column, self::HIDDEN_COLUMNS, true)
                && ! collect(self::HIDDEN_SUFFIXES)->contains(fn ($suffix) => str_ends_with($column, $suffix)),
        ));
    }

    /** Value shown in the preview for a placeholder. */
    public static function sample(string $placeholder): string
    {
        [$key, $format] = array_pad(explode('|', $placeholder, 2), 2, null);

        if (str_starts_with($key, 'ttd.') && ! str_starts_with($key, 'ttd.nama_')) {
            return '['.self::SIGNATURE_KEYS[substr($key, 4)].']';
        }
        if (str_starts_with($key, self::CONVERSION.'.')) {
            return '1';
        }
        if ($format !== null || str_contains($key, 'tanggal')) {
            return self::format(self::SAMPLE_DATE, $format);
        }

        return self::SAMPLES[$key] ?? '('.substr($key, strpos($key, '.') + 1).')';
    }

    /** A value as printed; dates as dd/mm/yyyy unless a format is given. */
    public static function format(mixed $value, ?string $format = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        // A month and year column (gas_in_data.awal_kalibrasi): "Desember 2026" without a format.
        if ($format === null && is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return self::MONTHS[(int) substr($value, 5)].' '.substr($value, 0, 4);
        }
        $date = $value instanceof CarbonInterface ? $value : null;
        if ($date === null && ($format !== null || preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value))) {
            $date = Carbon::parse((string) $value);
        }
        if ($date === null) {
            return (string) $value;
        }

        return match ($format) {
            'hari' => self::DAYS[$date->dayOfWeek],
            'tanggal' => self::words($date->day),
            'bulan' => self::MONTHS[$date->month],
            'tahun' => self::words($date->year),
            default => $date->format('d/m/Y'),
        };
    }

    /** 1 to 9999 in Indonesian words, capitalised: 2026 → "Dua Ribu Dua Puluh Enam". */
    public static function words(int $number): string
    {
        $units = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        return trim(match (true) {
            $number < 12 => $units[$number],
            $number < 20 => $units[$number - 10].' Belas',
            $number < 100 => $units[intdiv($number, 10)].' Puluh '.self::words($number % 10),
            $number < 200 => 'Seratus '.self::words($number - 100),
            $number < 1000 => $units[intdiv($number, 100)].' Ratus '.self::words($number % 100),
            $number < 2000 => 'Seribu '.self::words($number - 1000),
            default => $units[intdiv($number, 1000)].' Ribu '.self::words($number % 1000),
        });
    }
}
