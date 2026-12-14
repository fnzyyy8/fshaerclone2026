<?php

namespace App\Support\BaTemplates;

/**
 * A PNG to put in place of a placeholder (e.g. a signature), at most $maxWidthCm wide and
 * $maxHeightCm high, keeping its proportions. See DocxPlaceholderDocument::fill().
 */
final readonly class DocxImage
{
    public function __construct(
        public string $path,
        public float $maxWidthCm = 4.5,
        public float $maxHeightCm = 2.0,
    ) {}

    /**
     * Size in EMU (1 cm = 360000), fitted in the box.
     *
     * @return array{0: int, 1: int}
     */
    public function extent(): array
    {
        [$width, $height] = @getimagesize($this->path) ?: [4, 2];
        $scale = min($this->maxWidthCm / max($width, 1), $this->maxHeightCm / max($height, 1));

        return [(int) round($width * $scale * 360000), (int) round($height * $scale * 360000)];
    }
}
