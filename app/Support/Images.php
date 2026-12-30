<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Images
{
    /** Re-encode an upload as a small WebP so the menu loads quickly on phones. */
    public static function store(UploadedFile $file, ?string $replaces = null): string
    {
        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];
        // Decoding needs memory for every pixel, whatever the file size.
        if ($width * $height === 0 || $width * $height > 40_000_000) {
            throw ValidationException::withMessages(['image' => 'This picture is too large. Use one under 40 megapixels.']);
        }
        ini_set('memory_limit', '512M');
        $source = @imagecreatefromstring($file->getContent());
        if (! $source) {
            throw ValidationException::withMessages(['image' => 'This picture could not be read.']);
        }
        $scale = min(1, 640 / max($width, $height));
        $image = imagecreatetruecolor(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $width, $height);

        ob_start();
        imagewebp($image, null, 82);
        $path = 'menu/'.Str::random(24).'.webp';
        Storage::disk('public')->put($path, ob_get_clean());
        if ($replaces) {
            Storage::disk('public')->delete($replaces);
        }

        return $path;
    }
}
