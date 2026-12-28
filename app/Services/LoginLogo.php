<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class LoginLogo
{
    public const FILE = 'login-logo.png';

    private const SIZE = 256;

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

    public static function store(
        UploadedFile $file,
        string $fit = 'contain',
        float $zoom = 1.0,
        float $shiftX = 0.0,
        float $shiftY = 0.0,
        string $bg = 'transparent',
    ): void {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD belum aktif di server.');
        }

        $fit = $fit === 'cover' ? 'cover' : 'contain';
        $bg = $bg === 'white' ? 'white' : 'transparent';
        $zoom = max(0.5, min(3.0, $zoom));
        $shiftX = max(-0.5, min(0.5, $shiftX));
        $shiftY = max(-0.5, min(0.5, $shiftY));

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

        $canvas = self::compose($source, $w, $h, $fit, $zoom, $shiftX, $shiftY, $bg);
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

    private static function compose(GdImage $source, int $w, int $h, string $fit, float $zoom, float $sx, float $sy, string $bg): GdImage
    {
        $size = self::SIZE;
        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);

        if ($bg === 'white') {
            imagealphablending($canvas, true);
            $fill = imagecolorallocate($canvas, 255, 255, 255);
        } else {
            imagealphablending($canvas, false);
            $fill = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        }

        if ($fill === false) {
            throw new RuntimeException('Gagal menyiapkan kanvas gambar.');
        }

        imagefill($canvas, 0, 0, $fill);

        $base = $fit === 'cover' ? max($size / $w, $size / $h) : min($size / $w, $size / $h);
        $scale = $base * $zoom;
        $dw = $w * $scale;
        $dh = $h * $scale;
        $dx = ($size - $dw) / 2 + $sx * $size;
        $dy = ($size - $dh) / 2 + $sy * $size;

        $x0 = max(0.0, $dx);
        $y0 = max(0.0, $dy);
        $x1 = min((float) $size, $dx + $dw);
        $y1 = min((float) $size, $dy + $dh);

        if ($x1 - $x0 >= 1 && $y1 - $y0 >= 1) {
            $srcX = max(0, min($w - 1, (int) round(($x0 - $dx) / $scale)));
            $srcY = max(0, min($h - 1, (int) round(($y0 - $dy) / $scale)));
            $srcW = max(1, min($w - $srcX, (int) round(($x1 - $x0) / $scale)));
            $srcH = max(1, min($h - $srcY, (int) round(($y1 - $y0) / $scale)));

            imagecopyresampled(
                $canvas, $source,
                (int) round($x0), (int) round($y0), $srcX, $srcY,
                max(1, (int) round($x1 - $x0)), max(1, (int) round($y1 - $y0)),
                $srcW, $srcH
            );
        }

        return $canvas;
    }
}
