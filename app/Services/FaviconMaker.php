<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class FaviconMaker
{
    private const FILES = ['favicon.ico', 'favicon-32.png', 'apple-touch-icon.png'];

    private const MASTER = 512;

    public static function dir(): string
    {
        return public_path('brand');
    }

    public static function exists(): bool
    {
        return is_file(self::dir().'/favicon.ico');
    }

    public static function reset(): void
    {
        foreach (self::FILES as $name) {
            @unlink(self::dir().'/'.$name);
        }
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

        [$width, $height] = $info;

        if ($width < 64 || $height < 64) {
            throw new RuntimeException('Gambar minimal 64 x 64 piksel.');
        }

        if ($width * $height > 25000000) {
            throw new RuntimeException('Dimensi gambar terlalu besar.');
        }

        $source = @imagecreatefromstring($binary);

        if (! $source) {
            throw new RuntimeException('Gambar tidak dapat dibaca oleh server.');
        }

        $master = self::compose($source, $width, $height, $fit, $zoom, $shiftX, $shiftY, $bg);
        imagedestroy($source);

        $png = [];

        foreach ([16, 32, 48, 180] as $size) {
            $canvas = imagecreatetruecolor($size, $size);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);

            if ($transparent === false) {
                throw new RuntimeException('Gagal menyiapkan kanvas gambar.');
            }

            imagefill($canvas, 0, 0, $transparent);
            imagecopyresampled($canvas, $master, 0, 0, 0, 0, $size, $size, self::MASTER, self::MASTER);

            ob_start();
            imagepng($canvas);
            $png[$size] = (string) ob_get_clean();
            imagedestroy($canvas);
        }

        imagedestroy($master);

        $dir = self::dir();

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
            throw new RuntimeException('Folder public/brand tidak dapat dibuat.');
        }

        if (! is_writable($dir)) {
            throw new RuntimeException('Folder public/brand tidak dapat ditulis oleh server.');
        }

        self::write($dir.'/favicon.ico', self::ico([16 => $png[16], 32 => $png[32], 48 => $png[48]]));
        self::write($dir.'/favicon-32.png', $png[32]);
        self::write($dir.'/apple-touch-icon.png', $png[180]);
    }

    /**
     * @return \GdImage
     */
    private static function compose($source, int $w, int $h, string $fit, float $zoom, float $sx, float $sy, string $bg)
    {
        $size = self::MASTER;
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

    /**
     * @param  array<int, string>  $images
     */
    private static function ico(array $images): string
    {
        $count = count($images);
        $header = pack('vvv', 0, 1, $count);
        $entries = '';
        $data = '';
        $offset = 6 + 16 * $count;

        foreach ($images as $size => $bytes) {
            $entries .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($bytes), $offset);
            $data .= $bytes;
            $offset += strlen($bytes);
        }

        return $header.$entries.$data;
    }

    private static function write(string $path, string $bytes): void
    {
        $tmp = $path.'.tmp';

        if (file_put_contents($tmp, $bytes, LOCK_EX) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException('Gagal menyimpan berkas ikon.');
        }
    }
}
