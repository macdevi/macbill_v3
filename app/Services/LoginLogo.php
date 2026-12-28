<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class LoginLogo
{
    public const FILE = 'login-logo.png';

    private const MAX_SIDE = 512;

    public static function path(): string
    {
        return public_path('brand/'.self::FILE);
    }

    public static function exists(): bool
    {
        return is_file(self::path());
    }

    public static function url(): ?string
    {
        return self::exists() ? '/brand/'.self::FILE.'?v='.filemtime(self::path()) : null;
    }

    public static function reset(): void
    {
        @unlink(self::path());
    }

    public static function store(UploadedFile $file): void
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD belum aktif di server.');
        }

        $binary = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($binary);

        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Gunakan gambar PNG, JPG, atau WebP yang valid.');
        }

        [$w, $h] = $info;

        if ($w < 32 || $h < 32) {
            throw new RuntimeException('Gambar minimal 32 x 32 piksel.');
        }

        if ($w * $h > 25000000) {
            throw new RuntimeException('Dimensi gambar terlalu besar.');
        }

        $source = @imagecreatefromstring($binary);

        if (! $source) {
            throw new RuntimeException('Gambar tidak dapat dibaca oleh server.');
        }

        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($dw, $dh);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $clear = imagecolorallocatealpha($canvas, 0, 0, 0, 127);

        if ($clear === false) {
            throw new RuntimeException('Gagal menyiapkan kanvas gambar.');
        }

        imagefill($canvas, 0, 0, $clear);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dw, $dh, $w, $h);
        imagedestroy($source);

        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);

        $dir = dirname(self::path());

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
            throw new RuntimeException('Folder public/brand tidak dapat dibuat.');
        }

        $tmp = self::path().'.tmp';

        if (file_put_contents($tmp, $png, LOCK_EX) === false || ! @rename($tmp, self::path())) {
            @unlink($tmp);

            throw new RuntimeException('Gagal menyimpan logo.');
        }
    }
}
