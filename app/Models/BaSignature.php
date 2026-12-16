<?php

namespace App\Models;

use App\Support\ProjectScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BaSignature extends Model
{
    public const BA_SK = 'ba_sk';

    public const BA_SR = 'ba_sr';

    public const BA_MGRT = 'ba_mgrt';

    public const BA_GAS_IN = 'ba_gas_in';

    public const ISO_SK = 'iso_sk';

    public const ISO_SR = 'iso_sr';

    public const ROLE_PELANGGAN = 'pelanggan';

    public const ROLE_PETUGAS = 'petugas';

    public const ROLE_INSTALATUR = 'instalatur';

    /** The CGP reviewer: signs at the CGP approval of the BA, only when its template has {{ttd.cgp}}. */
    public const ROLE_CGP = 'cgp';

    /**
     * Jenis BA / dokumen yang memerlukan tanda tangan petugas (fungsi "Dibuat oleh" & "Pelaksana Tugas").
     *
     * @var array<string, string>
     */
    public const OFFICER_SIGNABLE_TYPES = [
        self::BA_SK => 'Pelaksana Tugas',
        self::BA_SR => 'Pelaksana Tugas',
        self::BA_MGRT => 'Dibuat oleh',
        self::BA_GAS_IN => 'Pelaksana Tugas',
        self::ISO_SK => 'Dibuat (PGAS)',
        self::ISO_SR => 'Dibuat (PGAS)',
    ];

    protected $table = 'ba_signatures';

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('project', function (Builder $builder) {
            if (! ProjectScope::shouldRestrict()) {
                return;
            }

            $ids = ProjectScope::allowedProjectIds();
            if (empty($ids)) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->whereIn($builder->qualifyColumn('reff_id_pelanggan'), function ($sub) use ($ids) {
                $sub->select('reff_id_pelanggan')
                    ->from('calon_pelanggan')
                    ->whereIn('project_id', $ids);
            });
        });
    }

    protected $fillable = [
        'reff_id_pelanggan',
        'ba_type',
        'signer_role',
        'signer_name',
        'signature_path',
        'signed_at',
        'signed_on_preview',
        'signed_by_user_id',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'signed_on_preview' => 'boolean',
    ];

    /**
     * Daftar seluruh jenis Berita Acara yang membutuhkan tanda tangan terpisah.
     * Menambah BA baru cukup daftarkan di sini.
     *
     * @return array<string, array{label: string, short_label: string, module: string, doc_type: string}>
     */
    public static function registry(): array
    {
        return [
            self::BA_SK => [
                'label' => 'Berita Acara SK (Sambungan Kompor)',
                'short_label' => 'BA SK',
                'module' => 'sk',
                'doc_type' => 'ba_sk',
            ],
            self::BA_SR => [
                'label' => 'Berita Acara SR (Service Regulator)',
                'short_label' => 'BA SR',
                'module' => 'sr',
                'doc_type' => 'ba_sr',
            ],
            self::BA_MGRT => [
                'label' => 'Berita Acara MGRT (Meter Gas Rumah Tangga)',
                'short_label' => 'BA MGRT',
                'module' => 'sr',
                'doc_type' => 'mgrt',
            ],
            self::BA_GAS_IN => [
                'label' => 'Berita Acara Gas In',
                'short_label' => 'BA Gas In',
                'module' => 'gas_in',
                'doc_type' => 'gas_in',
            ],
            self::ISO_SK => [
                'label' => 'Isometrik SK (Sambungan Kompor)',
                'short_label' => 'Isometrik SK',
                'module' => 'sk',
                'doc_type' => 'ba_sk',
            ],
            self::ISO_SR => [
                'label' => 'Isometrik SR (Sambungan Rumah)',
                'short_label' => 'Isometrik SR',
                'module' => 'sr',
                'doc_type' => 'mgrt',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allTypes(): array
    {
        return array_keys(self::registry());
    }

    public static function labelFor(string $baType): string
    {
        return self::registry()[$baType]['label'] ?? strtoupper(str_replace('_', ' ', $baType));
    }

    public static function shortLabelFor(string $baType): string
    {
        return self::registry()[$baType]['short_label'] ?? strtoupper(str_replace('_', ' ', $baType));
    }

    public static function isValidType(string $baType): bool
    {
        return array_key_exists($baType, self::registry());
    }

    /**
     * @return array<int, string>
     */
    public static function officerSignableTypes(): array
    {
        return array_keys(self::OFFICER_SIGNABLE_TYPES);
    }

    public static function isOfficerSignable(string $baType): bool
    {
        return array_key_exists($baType, self::OFFICER_SIGNABLE_TYPES);
    }

    public static function officerFunctionLabel(string $baType): string
    {
        return self::OFFICER_SIGNABLE_TYPES[$baType] ?? 'Petugas';
    }

    public function calonPelanggan(): BelongsTo
    {
        return $this->belongsTo(CalonPelanggan::class, 'reff_id_pelanggan', 'reff_id_pelanggan');
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * Absolute path file PNG tanda tangan di disk lokal.
     */
    public function getAbsolutePath(): string
    {
        return storage_path('app/'.ltrim($this->signature_path, '/'));
    }

    public function fileExists(): bool
    {
        $path = $this->getAbsolutePath();

        return is_file($path) && filesize($path) > 0;
    }

    /**
     * Data URI base64 (untuk render langsung di DomPDF / preview HTML).
     */
    public function getDataUri(): ?string
    {
        if (! $this->fileExists()) {
            return null;
        }

        $bytes = @file_get_contents($this->getAbsolutePath());
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
