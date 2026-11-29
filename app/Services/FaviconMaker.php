<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class FaviconMaker
{
    private const FILES = ['favicon.ico', 'favicon-32.png', 'apple-touch-icon.png'];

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

        $side = min($width, $height);
        $x = intdiv($width - $side, 2);
        $y = intdiv($height - $side, 2);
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
            imagecopyresampled($canvas, $source, 0, 0, $x, $y, $size, $size, $side, $side);

            ob_start();
            imagepng($canvas);
            $png[$size] = (string) ob_get_clean();
            imagedestroy($canvas);
        }

        imagedestroy($source);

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
