<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/** Turns uploaded photos into resized, compressed WebP files, so the website stays fast. */
class WebpPhoto
{
    private const MAX_SIDE = 1600;

    private const QUALITY = 82;

    /**
     * Saves the upload in the folder and returns the file name. A photo this server cannot convert is
     * kept as uploaded; its extension then comes from the real content, never from the uploaded name.
     */
    public static function save(UploadedFile $file, string $directory, string $name, int $maxSide = self::MAX_SIDE): string
    {
        $bytes = self::bytes($file->getRealPath(), $maxSide);
        if ($bytes === null) {
            $filename = $name . '.' . ($file->extension() ?: 'jpg');
            $file->move($directory, $filename);

            return $filename;
        }

        if (@file_put_contents($directory . DIRECTORY_SEPARATOR . $name . '.webp', $bytes) === false) {
            throw new \RuntimeException('Unable to save the photo.');
        }

        return $name . '.webp';
    }

    /** @return string|null WebP bytes, or null when the image cannot be converted here */
    public static function bytes(string $path, int $maxSide = self::MAX_SIDE, int $quality = self::QUALITY): ?string
    {
        if (!function_exists('imagewebp') || !(imagetypes() & IMG_WEBP)) return null;

        $info = @getimagesize($path);
        if (!$info || $info[0] < 1 || $info[1] < 1) return null;
        [$width, $height, $type] = $info;
        // Very large photos would need too much memory to decode; keep them as uploaded.
        if ($width * $height > 40_000_000) return null;

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path), // fails (null) for animated WebP
            default => false,
        };
        if (!$source) return null;

        try {
            if ($type === IMAGETYPE_JPEG) $source = self::applyExifOrientation($source, $path);
            $width = imagesx($source);
            $height = imagesy($source);

            $scale = min(1, $maxSide / max($width, $height));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            if (!imageistruecolor($source)) imagepalettetotruecolor($source);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            ob_start();
            $ok = imagewebp($canvas, null, $quality);
            $bytes = ob_get_clean();

            return $ok && is_string($bytes) && $bytes !== '' ? $bytes : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Phone photos are often stored sideways with an EXIF rotation flag; apply it. */
    private static function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) return $image;
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };
        // GD images are freed automatically (imagedestroy() is deprecated as of PHP 8.5).
        return $rotated instanceof \GdImage ? $rotated : $image;
    }
}
