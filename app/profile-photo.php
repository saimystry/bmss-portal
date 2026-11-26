<?php
declare(strict_types=1);

final class ProfilePhoto
{
    public const MIME = 'image/jpeg';
    public const MAX_STORED_BYTES = 200_000;
    private const MAX_UPLOAD_BYTES = 30 * 1024 * 1024;

    public static function uploaded(): ?string
    {
        $photo = $_FILES['photo'] ?? [];
        if (($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        $file = $photo['tmp_name'] ?? null;
        if (($photo['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file) || !is_uploaded_file($file)
            || ($photo['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            throw new HttpError(422, 'Choose a photo up to 30 MB.');
        }
        if (!extension_loaded('gd')) throw new RuntimeException('PHP GD is required for profile photos.');
        $details = @getimagesize($file);
        if (!$details || $details[0] < 1 || $details[1] < 1 || $details[0] * $details[1] > 24_000_000) {
            throw new HttpError(422, 'Choose a readable image up to 24 megapixels.');
        }
        $source = match ($details[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            default => false,
        };
        if (!$source) throw new HttpError(422, 'Choose a valid JPEG, PNG, or WebP photo.');
        $orientation = $details[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? (int)(@exif_read_data($file)['Orientation'] ?? 1) : 1;
        return self::compress($source, $orientation);
    }

    public static function compress(GdImage $source, int $orientation = 1): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        for ($size = min(800, max($width, $height)); $size >= 1; $size = (int)floor($size * 0.75)) {
            $scale = $size / max($width, $height);
            $image = imagecreatetruecolor(max(1, (int)round($width * $scale)), max(1, (int)round($height * $scale)));
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $width, $height);
            if (in_array($orientation, [2, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
            if ($orientation === 4) imageflip($image, IMG_FLIP_VERTICAL);
            $rotation = match ($orientation) {3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0};
            if ($rotation) $image = imagerotate($image, $rotation, 0);
            foreach ([90, 82, 74, 66, 58, 50, 42] as $quality) {
                ob_start();
                $encoded = imagejpeg($image, null, $quality);
                $photo = ob_get_clean();
                if ($encoded && $photo !== '' && strlen($photo) <= self::MAX_STORED_BYTES) return $photo;
            }
        }
        throw new RuntimeException('The profile photo could not be compressed.');
    }

    public static function send(string $mime, string $bytes): never
    {
        header('Content-Type: ' . $mime);
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }
}
