<?php

namespace App\Services;

use App\Helpers\ReffIdHelper;
use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Support\Customers\CustomerSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Import of calon pelanggan from Excel (columns: CustomerSheet) into one project.
 * A new ID Reff is created, a known one of the same project is updated (empty cells keep the
 * saved value). A row with an anomaly is refused with its reasons and nothing of it is saved:
 *   - the ID Reff (or No KTP) appears twice in the file, or the No KTP belongs to another customer;
 *   - the ID Reff is registered in another project;
 *   - the region is outside the project coverage, or (project without coverage) the same
 *     kelurahan / kecamatan sits under a different kecamatan / kota in another row;
 *   - a value fails the rules of the customer form (phone, KTP, email, coordinates, jenis).
 * Dry run checks everything and saves nothing.
 */
class CustomerImportService
{
    /** Needed for a new customer (an update may leave them empty). */
    private const REQUIRED_FOR_NEW = ['nama_pelanggan', 'alamat', 'no_telepon', 'kelurahan', 'kecamatan', 'kota_kabupaten'];

    public function __construct(private ExcelService $excel) {}

    /**
     * @return array{total: int, created: int, updated: int, unchanged: int, failed: list<array{row: int, reff: ?string, errors: list<string>}>, error?: string}
     */
    public function import(string $path, Project $project, bool $commit): array
    {
        $result = ['total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => []];

        $sheet = $this->excel->readRows($path);
        $columns = CustomerSheet::mapHeadings($sheet['headings']);
        if (! in_array('reff_id_pelanggan', $columns, true)) {
            return $result + ['error' => 'Kolom "ID Reff" tidak ditemukan di baris pertama. Gunakan template import.'];
        }

        $rows = array_map(fn (array $row) => $this->mapRow($row, $columns), $sheet['rows']);
        $result['total'] = count($rows);

        $existing = CalonPelanggan::withoutGlobalScopes()
            ->whereIn('reff_id_pelanggan', array_filter(array_column($rows, 'reff')))
            ->get()->keyBy('reff_id_pelanggan');
        $project->loadMissing('regions');

        foreach ($rows as &$row) {
            $row['errors'] = $this->rowErrors($row, $existing->get((string) $row['reff']), $project);
        }
        unset($row);
        $rows = $this->crossRowErrors($rows, $existing, $project->regions->isEmpty());

        $valid = [];
        foreach ($rows as $row) {
            if ($row['errors']) {
                $result['failed'][] = ['row' => $row['row'], 'reff' => $row['reff'], 'errors' => array_values(array_unique($row['errors']))];
            } else {
                $valid[] = $row;
            }
        }

        // One realtime broadcast for the whole file (see CalonPelanggan::broadcastingOnce).
        // A plain closure, not fn (): an arrow function would capture $result by value.
        $save = function () use ($valid, $existing, $project, $commit, &$result) {
            DB::transaction(function () use ($valid, $existing, $project, $commit, &$result) {
                foreach ($valid as $row) {
                    $customer = $existing->get($row['reff']);
                    if (! $customer) {
                        $result['created']++;
                        if ($commit) {
                            $this->create($row, $project);
                        }

                        continue;
                    }
                    $customer->fill($row['data']);
                    if (! $customer->isDirty()) {
                        $result['unchanged']++;

                        continue;
                    }
                    $result['updated']++;
                    if ($commit) {
                        $customer->save();
                    }
                }
            });
        };
        $commit ? CalonPelanggan::broadcastingOnce($save) : $save();

        return $result;
    }

    /**
     * Cell values under their column, normalized; empty cells left out.
     *
     * @param  array{row: int, values: array<string, ?string>}  $row
     * @param  array<string, string>  $columns
     * @return array{row: int, reff: ?string, data: array<string, string>, errors: list<string>}
     */
    private function mapRow(array $row, array $columns): array
    {
        $data = [];
        $errors = [];
        foreach ($columns as $heading => $column) {
            $value = $row['values'][$heading] ?? null;
            if ($value !== null && ! isset($data[$column])) {
                $data[$column] = $value;
            }
        }

        $reff = ReffIdHelper::normalize($data['reff_id_pelanggan'] ?? null);
        unset($data['reff_id_pelanggan']);

        if (isset($data['no_telepon'])) {
            $phone = preg_replace('/\s+/', '', $data['no_telepon']);
            // A number cell loses its leading zero: 8123456789 → 08123456789.
            $data['no_telepon'] = preg_match('/^8\d{8,12}$/', $phone) ? '0'.$phone : $phone;
        }
        if (isset($data['jenis_pelanggan'])) {
            $jenis = CustomerSheet::jenisFromText($data['jenis_pelanggan']);
            if ($jenis === null) {
                $errors[] = "Jenis pelanggan \"{$data['jenis_pelanggan']}\" tidak dikenal (pilihan: ".implode(', ', CustomerSheet::JENIS).').';
                unset($data['jenis_pelanggan']);
            } else {
                $data['jenis_pelanggan'] = $jenis;
            }
        }
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }

        return ['row' => $row['row'], 'reff' => $reff, 'data' => $data, 'errors' => $errors];
    }

    /** @return list<string> */
    private function rowErrors(array &$row, ?CalonPelanggan $customer, Project $project): array
    {
        $errors = $row['errors'];
        $data = $row['data'];

        if (! $row['reff']) {
            return [...$errors, 'ID Reff kosong.'];
        }
        if (! preg_match('/^[A-Z0-9]+$/', $row['reff']) || strlen($row['reff']) > 50) {
            $errors[] = 'ID Reff hanya boleh huruf dan angka (maks. 50 karakter).';
        }
        if ($customer && (int) $customer->project_id !== (int) $project->id) {
            $errors[] = 'ID Reff sudah terdaftar di proyek lain.';
        }

        $required = $customer ? [] : self::REQUIRED_FOR_NEW;
        $validator = Validator::make($data, [
            'nama_pelanggan' => [in_array('nama_pelanggan', $required, true) ? 'required' : 'nullable', 'string', 'max:255'],
            'alamat' => [in_array('alamat', $required, true) ? 'required' : 'nullable', 'string', 'max:1000'],
            'no_telepon' => [in_array('no_telepon', $required, true) ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9+\-]+$/'],
            'no_ktp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'email' => ['nullable', 'email'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
            'padukuhan' => ['nullable', 'string', 'max:120'],
            'kelurahan' => [in_array('kelurahan', $required, true) ? 'required' : 'nullable', 'string', 'max:120'],
            'kecamatan' => [in_array('kecamatan', $required, true) ? 'required' : 'nullable', 'string', 'max:100'],
            'kota_kabupaten' => [in_array('kota_kabupaten', $required, true) ? 'required' : 'nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [
            'required' => 'Kolom :attribute wajib diisi.',
            'no_telepon.regex' => 'No Telepon hanya boleh angka, + dan -.',
            'no_ktp.regex' => 'No KTP hanya boleh angka.',
            'required_with' => 'Latitude dan Longitude harus diisi berdua.',
        ], array_map(fn (array $c) => $c[0], CustomerSheet::COLUMNS));
        array_push($errors, ...$validator->errors()->all());

        // The region as it will be saved (a cell left empty keeps the saved value).
        $region = [];
        foreach (['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan', 'padukuhan'] as $field) {
            $region[$field] = $data[$field] ?? $customer?->getAttribute($field);
        }
        if ($project->regions->isNotEmpty()) {
            $match = $project->regionFor($region['provinsi'], $region['kota_kabupaten'], $region['kecamatan'], $region['kelurahan'], $region['padukuhan']);
            if (! $match) {
                $errors[] = "Wilayah {$region['kelurahan']}, {$region['kecamatan']}, {$region['kota_kabupaten']}"
                    .($project->has_padukuhan_detail ? " (padukuhan {$region['padukuhan']})" : '')
                    ." tidak termasuk cakupan proyek {$project->nama_proyek}.";
            } else {
                // Saved with the spelling of the coverage ("SLEMAN" → "Sleman").
                foreach (['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'] as $field) {
                    $data[$field] = $match->{$field};
                }
                if ($match->padukuhan) {
                    $data['padukuhan'] = $match->padukuhan;
                }
            }
        }

        $row['data'] = $data;

        return $errors;
    }

    /**
     * Anomalies between rows, and against other customers: the same ID Reff or No KTP twice,
     * a No KTP of another customer, and (only for a project without a coverage list, which
     * otherwise decides) a kelurahan or kecamatan under two different parents.
     */
    private function crossRowErrors(array $rows, $existing, bool $checkHierarchy): array
    {
        $norm = static fn (?string $v) => mb_strtolower(trim((string) $v));
        $byReff = [];
        $byKtp = [];
        $kelurahanParents = [];
        $kecamatanParents = [];

        foreach ($rows as $i => $row) {
            if ($row['reff']) {
                $byReff[$row['reff']][] = $i;
            }
            if ($ktp = $row['data']['no_ktp'] ?? null) {
                $byKtp[$ktp][] = $i;
            }
            $saved = $row['reff'] ? $existing->get($row['reff']) : null;
            $value = fn (string $f) => $row['data'][$f] ?? $saved?->getAttribute($f);
            if ($value('kelurahan')) {
                $kelurahanParents[$norm($value('kelurahan'))][$norm($value('kecamatan')).'|'.$norm($value('kota_kabupaten'))][] = $i;
            }
            if ($value('kecamatan')) {
                $kecamatanParents[$norm($value('kecamatan'))][$norm($value('kota_kabupaten'))][] = $i;
            }
        }

        foreach ($byReff as $reff => $indexes) {
            if (count($indexes) > 1) {
                $lines = implode(', ', array_map(fn ($i) => $rows[$i]['row'], $indexes));
                foreach ($indexes as $i) {
                    $rows[$i]['errors'][] = "ID Reff {$reff} ganda di file (baris {$lines}).";
                }
            }
        }
        foreach ($byKtp as $ktp => $indexes) {
            if (count($indexes) > 1) {
                $lines = implode(', ', array_map(fn ($i) => $rows[$i]['row'], $indexes));
                foreach ($indexes as $i) {
                    $rows[$i]['errors'][] = "No KTP {$ktp} ganda di file (baris {$lines}).";
                }
            }
        }

        // No KTP already used by another customer (any project).
        $owners = CalonPelanggan::withoutGlobalScopes()->whereIn('no_ktp', array_keys($byKtp))
            ->pluck('reff_id_pelanggan', 'no_ktp');
        foreach ($byKtp as $ktp => $indexes) {
            $owner = $owners[$ktp] ?? null;
            foreach ($indexes as $i) {
                if ($owner && $owner !== $rows[$i]['reff']) {
                    $rows[$i]['errors'][] = "No KTP {$ktp} sudah dipakai pelanggan {$owner}.";
                }
            }
        }

        $hierarchy = $checkHierarchy ? ['Kelurahan' => $kelurahanParents, 'Kecamatan' => $kecamatanParents] : [];
        foreach ($hierarchy as $label => $groups) {
            foreach ($groups as $groupRows) {
                if (count($groupRows) < 2) {
                    continue;
                }
                $indexes = array_merge(...array_values($groupRows));
                $name = $rows[$indexes[0]]['data'][mb_strtolower($label)] ?? '';
                $lines = implode(', ', array_map(fn ($i) => $rows[$i]['row'], $indexes));
                foreach ($indexes as $i) {
                    $rows[$i]['errors'][] = "{$label} {$name} tercatat di wilayah induk yang berbeda (baris {$lines}).";
                }
            }
        }

        return $rows;
    }

    private function create(array $row, Project $project): void
    {
        $data = $row['data'];
        CalonPelanggan::create([
            ...$data,
            'reff_id_pelanggan' => $row['reff'],
            'project_id' => $project->id,
            'jenis_pelanggan' => $data['jenis_pelanggan'] ?? 'pengembangan',
            'status' => 'lanjut',
            'progress_status' => 'validasi',
            'tanggal_registrasi' => now(),
            'coordinate_source' => isset($data['latitude']) ? 'excel_import' : null,
            'coordinate_updated_at' => isset($data['latitude']) ? now() : null,
        ]);
    }
}
