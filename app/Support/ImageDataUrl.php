<?php

namespace App\Support;

use Closure;

/**
 * Foto wajah & tanda tangan dikirim browser sebagai data URL (data:image/...;base64,...).
 *
 * - rule(): memastikan isinya benar-benar gambar JPEG/PNG, bukan sekadar berawalan "data:image".
 * - shrink(): memperkecil gambar di server agar hemat penyimpanan database.
 */
final class ImageDataUrl
{
    /** Data URL di bawah ukuran ini (±110 KB gambar) tidak perlu dikompres ulang. */
    private const SMALL_ENOUGH = 150_000;

    /**
     * Aturan validasi: data URL berisi gambar yang bisa dibaca.
     *
     * @param  array<int, string>  $mimes  contoh: ['image/jpeg', 'image/png']
     */
    public static function rule(array $mimes): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($mimes) {
            $info = is_string($value) ? self::inspect($value) : null;

            if ($info === null || ! in_array($info['mime'], $mimes, true)) {
                $fail('File gambar tidak valid. Silakan ambil ulang.');
            }
        };
    }

    /**
     * Perkecil gambar ke lebar maksimal tertentu. Foto disimpan sebagai JPEG; tanda tangan tetap PNG
     * (agar latar transparan tidak hilang). Bila GD tidak tersedia, data dikembalikan apa adanya.
     */
    public static function shrink(string $dataUrl, int $maxWidth, bool $keepPng = false, int $jpegQuality = 80): string
    {
        $info = self::inspect($dataUrl);

        if ($info === null || ! function_exists('imagecreatefromstring')) {
            return $dataUrl;
        }

        $image = @imagecreatefromstring($info['binary']);

        if ($image === false) {
            return $dataUrl;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        // Gambar yang sudah kecil disimpan apa adanya.
        if ($width <= $maxWidth && strlen($dataUrl) <= self::SMALL_ENOUGH) {
            imagedestroy($image);

            return $dataUrl;
        }

        if ($width > $maxWidth) {
            $scaled = imagescale($image, $maxWidth, (int) round($height * $maxWidth / $width));
            imagedestroy($image);

            if ($scaled === false) {
                return $dataUrl;
            }

            $image = $scaled;
        }

        ob_start();

        if ($keepPng) {
            imagesavealpha($image, true);
            imagepng($image, null, 9);
            $mime = 'image/png';
        } else {
            imagejpeg($image, null, $jpegQuality);
            $mime = 'image/jpeg';
        }

        $binary = (string) ob_get_clean();
        imagedestroy($image);

        $result = "data:{$mime};base64,".base64_encode($binary);

        // Hanya pakai hasil kompresi bila memang lebih kecil.
        return strlen($result) < strlen($dataUrl) ? $result : $dataUrl;
    }

    /**
     * @return array{mime: string, binary: string}|null
     */
    private static function inspect(string $dataUrl): ?array
    {
        if (! preg_match('#^data:(image/(?:jpeg|png));base64,(.+)$#s', $dataUrl, $match)) {
            return null;
        }

        $binary = base64_decode($match[2], true);
        $size = $binary !== false ? @getimagesizefromstring($binary) : false;

        if ($size === false || ($size['mime'] ?? null) !== $match[1]) {
            return null;
        }

        return ['mime' => $match[1], 'binary' => $binary];
    }
}
