<?php

namespace App\Support\Signature;

use Illuminate\Validation\ValidationException;

/**
 * Turns the signature drawn in the mobile app (an SVG of plain strokes) into the PNG the
 * BA documents use. The server has GD but no Imagick, so only what the app draws is read:
 * a `viewBox` and `<path d="M x y L x y ...">` strokes with one `stroke-width`. Anything
 * else in the SVG is ignored, so no external content or script is ever interpreted.
 */
final class SvgSignatureRasterizer
{
    private const MAX_SVG_BYTES = 512 * 1024;

    private const MAX_POINTS = 20_000;

    /** Width of the PNG; the height follows the viewBox ratio. */
    private const OUTPUT_WIDTH = 600;

    /** Drawn this many times larger, then scaled down: smooth edges without anti-aliased GD lines. */
    private const SUPERSAMPLE = 3;

    public static function toPng(string $svg): string
    {
        if (strlen($svg) > self::MAX_SVG_BYTES) {
            self::fail('Ukuran tanda tangan terlalu besar. Silakan tanda tangan ulang.');
        }

        [$width, $height] = self::viewBox($svg);
        $strokes = self::strokes($svg);
        if ($strokes === []) {
            self::fail('Kanvas tanda tangan masih kosong. Silakan bubuhkan tanda tangan terlebih dahulu.');
        }

        $outWidth = self::OUTPUT_WIDTH;
        $outHeight = max(1, (int) round($outWidth * $height / $width));
        $scale = $outWidth / $width * self::SUPERSAMPLE;
        $strokeWidth = self::strokeWidth($svg) * $scale;

        $big = self::canvas($outWidth * self::SUPERSAMPLE, $outHeight * self::SUPERSAMPLE);
        imagealphablending($big, true);
        $ink = imagecolorallocate($big, 17, 24, 39); // slate-900, like the web pad
        imagesetthickness($big, max(1, (int) round($strokeWidth)));
        $dot = max(1, (int) round($strokeWidth));

        foreach ($strokes as $points) {
            $previous = null;
            foreach ($points as [$x, $y]) {
                $px = (int) round($x * $scale);
                $py = (int) round($y * $scale);
                // A filled circle at every point rounds the joints that thick GD lines leave square.
                imagefilledellipse($big, $px, $py, $dot, $dot, $ink);
                if ($previous) {
                    imageline($big, $previous[0], $previous[1], $px, $py, $ink);
                }
                $previous = [$px, $py];
            }
        }

        $out = self::canvas($outWidth, $outHeight);
        imagecopyresampled($out, $big, 0, 0, 0, 0, $outWidth, $outHeight, imagesx($big), imagesy($big));

        ob_start();
        imagepng($out);

        return (string) ob_get_clean();
    }

    /** @return array{0: float, 1: float} */
    private static function viewBox(string $svg): array
    {
        if (! preg_match('/viewBox\s*=\s*"\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*"/i', $svg, $m)) {
            self::fail('Format tanda tangan tidak valid.');
        }
        $width = (float) $m[1];
        $height = (float) $m[2];
        if ($width < 10 || $height < 10 || $width > 4000 || $height > 4000) {
            self::fail('Format tanda tangan tidak valid.');
        }

        return [$width, $height];
    }

    private static function strokeWidth(string $svg): float
    {
        $width = preg_match('/stroke-width\s*=\s*"([\d.]+)"/i', $svg, $m) ? (float) $m[1] : 3.0;

        return min(max($width, 1.0), 20.0);
    }

    /**
     * Points of every stroke: each "M" starts a stroke, "L" continues it.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function strokes(string $svg): array
    {
        preg_match_all('/\sd\s*=\s*"([^"]*)"/i', $svg, $paths);

        $strokes = [];
        $count = 0;
        foreach ($paths[1] as $data) {
            preg_match_all('/([ML])\s*(-?[\d.]+)[\s,]+(-?[\d.]+)/i', $data, $commands, PREG_SET_ORDER);
            foreach ($commands as [, $command, $x, $y]) {
                if (++$count > self::MAX_POINTS) {
                    self::fail('Tanda tangan terlalu rumit. Silakan tanda tangan ulang.');
                }
                if (strtoupper($command) === 'M' || $strokes === []) {
                    $strokes[] = [];
                }
                $strokes[array_key_last($strokes)][] = [(float) $x, (float) $y];
            }
        }

        return $strokes;
    }

    /** Transparent true-colour image. */
    private static function canvas(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));

        return $image;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['signature' => [$message]]);
    }
}
