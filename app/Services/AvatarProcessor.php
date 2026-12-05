<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Layer 2 of the upload defence: never store the uploaded bytes.
 *
 * The upload is decoded to raw pixels with GD and a brand new JPEG is
 * written from those pixels. Everything that is not pixel data (EXIF, ICC,
 * JPEG comments, bytes appended after the image, a "<?php ... ?>" hidden
 * inside a polyglot file) is discarded, because it is never copied.
 *
 * Layer 3 is where the file goes:
 *  - the file name is a random UUID chosen by the server, extension forced
 *    to .jpg (the client file name is never used, so no "shell.php.jpg",
 *    no "../../" path traversal, no overwriting someone else's file)
 *  - it is stored on the PRIVATE "local" disk (storage/app/private), which
 *    is outside the web root, so the web server can never execute it as PHP
 *  - it is served back through AvatarController with a fixed Content-Type
 *    and X-Content-Type-Options: nosniff
 */
class AvatarProcessor
{
    public const DISK = 'local';

    public const DIRECTORY = 'avatars';

    private const MAX_EDGE = 512;

    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * @return string the stored path on the private disk
     */
    public function store(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        $info = @getimagesize($path);
        if ($info === false || ! in_array($info[2], self::ALLOWED_TYPES, true)) {
            $this->reject();
        }

        $source = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };

        if (! $source instanceof GdImage) {
            $this->reject();
        }

        $jpeg = $this->reencode($source);

        $storedPath = self::DIRECTORY.'/'.Str::uuid()->toString().'.jpg';
        Storage::disk(self::DISK)->put($storedPath, $jpeg);

        return $storedPath;
    }

    private function reencode(GdImage $source): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        // White background so transparent PNG/WebP pixels don't turn black.
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 85);
        $bytes = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        return $bytes;
    }

    private function reject(): never
    {
        throw ValidationException::withMessages([
            'avatar' => 'The avatar must be a valid JPEG, PNG or WebP image.',
        ]);
    }
}
