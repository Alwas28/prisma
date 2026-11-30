<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Foto profil pengguna: dipotong persegi di tengah, diperkecil ke 400×400, dan disimpan ulang sebagai JPEG.
 * Penyimpanan ulang membuang metadata asli (mis. lokasi GPS kamera) sebelum foto tampil di portal publik.
 */
class ProfilePhoto
{
    public const SIZE = 400;

    public const MAX_KILOBYTES = 3072;

    public static function store(User $user, UploadedFile $file): void
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw new RuntimeException('Berkas bukan gambar yang dapat dibaca.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($target, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        $path = "profile-photos/{$user->id}-".Str::random(12).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $path])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    public static function remove(User $user): void
    {
        if ($user->photo_path) {
            Storage::disk('local')->delete($user->photo_path);
            $user->forceFill(['photo_path' => null])->save();
        }
    }
}
