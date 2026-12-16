<?php

namespace App\Models\Concerns;

/**
 * Where the isometric of an SK / SR record comes from (column isometric_source):
 * - aplikasi: drawn in the web isometric editor, signed digitally (BA iso_sk / iso_sr);
 *   the isometrik_scan photo is not required.
 * - gambar: an uploaded image file in the isometrik_scan slot, no digital signature.
 * - scan: a photo / scan (image or PDF) of the paper sheet in the isometrik_scan slot,
 *   no digital signature.
 * - null: records from before the choice (and the mobile app): the scan is required,
 *   and the digital signature is asked until a scan is uploaded.
 */
trait HasIsometricSource
{
    public const ISO_SOURCE_APP = 'aplikasi';

    public const ISO_SOURCE_IMAGE = 'gambar';

    public const ISO_SOURCE_SCAN = 'scan';

    /** @var array<string, string> */
    public const ISO_SOURCES = [
        self::ISO_SOURCE_APP => 'Berdasarkan Aplikasi (Editor Isometrik)',
        self::ISO_SOURCE_IMAGE => 'Ambil Gambar',
        self::ISO_SOURCE_SCAN => 'Upload PDF',
    ];

    /** The isometric is drawn in the editor: the scan slot is optional. */
    public function usesIsometricEditor(): bool
    {
        return $this->isometric_source === self::ISO_SOURCE_APP;
    }

    /** The isometric is an uploaded image or scan: no digital signature. */
    public function usesIsometricUpload(): bool
    {
        return in_array($this->isometric_source, [self::ISO_SOURCE_IMAGE, self::ISO_SOURCE_SCAN], true);
    }

    /** Label of the chosen source, null when none was chosen. */
    public function getIsometricSourceLabelAttribute(): ?string
    {
        return self::ISO_SOURCES[$this->isometric_source] ?? null;
    }

    /**
     * File types a photo slot takes: photos are images (taken with the camera), the isometric
     * slot takes a PDF scan, or an image file when the source is "gambar".
     */
    public function uploadMimes(string $slot): string
    {
        if ($slot !== 'isometrik_scan') {
            return 'jpg,jpeg,png,webp';
        }

        return $this->isometric_source === self::ISO_SOURCE_IMAGE ? 'jpg,jpeg,png,webp' : 'pdf';
    }

    /** @return list<string> */
    protected function optionalSlots(): array
    {
        return $this->usesIsometricEditor() ? ['isometrik_scan'] : [];
    }

    /**
     * @param  list<string>  $slots
     * @return list<string>
     */
    protected function withoutOptionalSlots(array $slots): array
    {
        return array_values(array_diff($slots, $this->optionalSlots()));
    }
}
