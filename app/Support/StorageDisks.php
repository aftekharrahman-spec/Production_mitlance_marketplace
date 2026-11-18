<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

final class StorageDisks
{
    public static function publicMedia(): string
    {
        return (string) config('mitlance.media_disk', 'public');
    }

    public static function privateFiles(): string
    {
        return (string) config('mitlance.private_disk', 'local');
    }

    public static function publicUrl(?string $path, ?string $disk = null): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            return $path;
        }

        $targetDisk = $disk !== null && $disk !== '' ? $disk : self::publicMedia();

        return Storage::disk($targetDisk)->url($path);
    }
}
