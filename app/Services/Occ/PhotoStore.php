<?php

namespace App\Services\Occ;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Re-encodes a captured frame (dropping metadata), stamps it and stores it privately. */
class PhotoStore
{
    /** @param  list<string>  $stamp lines written onto the picture */
    public function store(UploadedFile $file, array $stamp): string
    {
        $size = @getimagesize($file->getRealPath());
        // Bound the decoded size before GD allocates memory for it.
        if (! $size || $size[2] !== IMAGETYPE_JPEG || $size[0] < 320 || $size[1] < 240 || $size[0] * $size[1] > 12_000_000) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read. Please take it again.']);
        }
        $image = @imagecreatefromjpeg($file->getRealPath());
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read. Please take it again.']);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = max(1, (int) floor($width / 480));
        $lineHeight = 18;
        $bandHeight = count($stamp) * $lineHeight + 8;

        // Draw the text small, then scale it up so it stays readable on large frames.
        $bandWidth = (int) ceil($width / $scale);
        $band = imagecreatetruecolor($bandWidth, $bandHeight);
        imagefill($band, 0, 0, imagecolorallocate($band, 0, 0, 0));
        $white = imagecolorallocate($band, 255, 255, 255);
        foreach ($stamp as $i => $line) {
            imagestring($band, 5, 6, 4 + $i * $lineHeight, Str::ascii($line), $white);
        }
        imagecopyresized($image, $band, 0, $height - $bandHeight * $scale, 0, 0, $bandWidth * $scale, $bandHeight * $scale, $bandWidth, $bandHeight);

        ob_start();
        imagejpeg($image, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($band);

        $path = 'occ/photos/'.now()->format('Y/m').'/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }
}
