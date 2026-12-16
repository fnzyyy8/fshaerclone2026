<?php

namespace App\Services;

use App\Models\PhotoApproval;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Small JPEG copies of the module photos (SK / SR / Gas In), shown as thumbnails on the review
 * pages and forms instead of the full photo from the phone (1-3 MB). The thumbnail sits next to
 * the photo, in a "thumbs" folder: aergas/SK/{reff}__{name}/thumbs/{photo name}.jpg. PDFs, the
 * Drive export and the downloads keep using the original file.
 */
class PhotoThumbnailService
{
    public const WIDTH = 480;

    public const QUALITY = 75;

    private const FOLDER = 'thumbs';

    /** photo_approvals.module_name of the photos that get a thumbnail. */
    public const MODULES = ['sk', 'sr', 'gas_in'];

    /** Larger photos are skipped (GD keeps ~4 bytes per pixel in memory); they show the original. */
    private const MAX_PIXELS = 40_000_000;

    /** Path of the thumbnail of a stored photo; null for a file that gets none (PDF, ...). */
    public static function pathFor(?string $path): ?string
    {
        $path = trim(str_replace('\\', '/', (string) $path), '/');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($path === '' || ! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        $dir = dirname($path);

        return ($dir === '.' ? '' : "{$dir}/").self::FOLDER.'/'.pathinfo($path, PATHINFO_FILENAME).'.jpg';
    }

    /**
     * Writes the thumbnail of a photo on a local disk; a failure is only logged (the pages then
     * show the original).
     *
     * @return string|null the thumbnail path
     */
    public function make(?string $path, string $disk = 'public'): ?string
    {
        $thumbPath = self::pathFor($path);
        if ($thumbPath === null || ! function_exists('imagecreatetruecolor')) {
            return null;
        }

        try {
            $storage = Storage::disk($disk);
            if (! $storage->exists($path)) {
                return null;
            }
            $source = $storage->path($path);
            $info = @getimagesize($source);
            if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
                return null;
            }

            $image = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
                IMAGETYPE_PNG => @imagecreatefrompng($source),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
                default => false,
            };
            if (! $image) {
                return null;
            }

            [$width, $height] = [$info[0], $info[1]];
            $thumbWidth = min(self::WIDTH, $width);
            $thumbHeight = max(1, (int) round($height * $thumbWidth / $width));
            $thumb = imagecreatetruecolor($thumbWidth, $thumbHeight);
            // JPEG has no transparency: a transparent PNG gets a white background.
            imagefill($thumb, 0, 0, (int) imagecolorallocate($thumb, 255, 255, 255));
            imagecopyresampled($thumb, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);
            unset($image);

            // The thumbnail has no EXIF, so a phone photo stored sideways is turned the way the
            // browser shows the original.
            $thumb = $this->orient($thumb, $info[2] === IMAGETYPE_JPEG ? $source : null);

            ob_start();
            imagejpeg($thumb, null, self::QUALITY);
            $jpeg = (string) ob_get_clean();
            unset($thumb);

            $storage->put($thumbPath, $jpeg);

            return $thumbPath;
        } catch (\Throwable $e) {
            Log::warning('Photo thumbnail failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Deletes the thumbnail of a photo, if any; a failure is only logged. */
    public function delete(?string $path, string $disk = 'public'): void
    {
        $thumbPath = self::pathFor($path);
        if ($thumbPath === null) {
            return;
        }

        try {
            $storage = Storage::disk($disk);
            if ($storage->exists($thumbPath)) {
                $storage->delete($thumbPath);
            }
        } catch (\Throwable $e) {
            Log::warning('Photo thumbnail delete failed', ['path' => $thumbPath, 'error' => $e->getMessage()]);
        }
    }

    /**
     * After a photo's file changed (replaced, or moved to another folder): the old thumbnail
     * goes, and an SK / SR / Gas In photo without a thumbnail at its new path gets one, made
     * from the new file (a new upload already made its own in FileUploadService).
     */
    public function follow(PhotoApproval $photo, ?string $oldPath, string $oldDisk = 'public'): void
    {
        $disk = $photo->storage_disk ?: 'public';
        $thumbPath = self::pathFor($photo->storage_path);
        if ($thumbPath === self::pathFor($oldPath) && $disk === $oldDisk) {
            return;
        }

        if ($thumbPath !== null && $disk !== 'gdrive' && in_array($photo->module_name, self::MODULES, true)) {
            try {
                if (! Storage::disk($disk)->exists($thumbPath)) {
                    $this->make($photo->storage_path, $disk);
                }
            } catch (\Throwable $e) {
                Log::warning('Photo thumbnail follow failed', ['path' => $photo->storage_path, 'error' => $e->getMessage()]);
            }
        }

        $this->delete($oldPath, $oldDisk);
    }

    /** URL of the photo's thumbnail, or the photo itself when it has none (older photos, PDFs, Drive). */
    public function url(?PhotoApproval $photo): ?string
    {
        $url = trim((string) $photo?->photo_url) ?: null;
        $thumbPath = self::pathFor($photo?->storage_path);
        $disk = $photo?->storage_disk ?: 'public';
        if ($url === null || $thumbPath === null || $disk === 'gdrive') {
            return $url;
        }

        try {
            $storage = Storage::disk($disk);

            return $storage->exists($thumbPath) ? $storage->url($thumbPath) : $url;
        } catch (\Throwable) {
            return $url;
        }
    }

    /** @param \GdImage $image */
    private function orient($image, ?string $jpegPath)
    {
        if ($jpegPath === null || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($jpegPath)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }
        unset($image);

        return $rotated;
    }
}
