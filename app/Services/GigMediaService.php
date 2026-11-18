<?php

namespace App\Services;

use App\Enums\GigMediaType;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Support\StorageDisks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GigMediaService
{
    public const MIN_IMAGE_WIDTH = 712;

    public const MIN_IMAGE_HEIGHT = 430;

    public const MAX_IMAGES = 3;

    public const MAX_VIDEOS = 1;

    public const MAX_PDFS = 2;

    public const MAX_VIDEO_SECONDS = 75;

    public function __construct(private Mp4DurationReader $durationReader) {}

    /**
     * @throws ValidationException
     */
    public function store(Gig $gig, UploadedFile $file, GigMediaType $type, ?int $clientDuration = null): GigMedia
    {
        $maxCount = match ($type) {
            GigMediaType::Image => self::MAX_IMAGES,
            GigMediaType::Video => self::MAX_VIDEOS,
            GigMediaType::Pdf => self::MAX_PDFS,
        };

        $existingCount = $gig->media()->where('type', $type->value)->count();
        if ($existingCount >= $maxCount) {
            throw ValidationException::withMessages([
                'file' => __('You can upload at most :max :type files per gig.', [
                    'max' => $maxCount,
                    'type' => $type->value,
                ]),
            ]);
        }

        $disk = StorageDisks::publicMedia();
        $dir = "gigs/{$gig->id}/{$type->value}";
        $width = null;
        $height = null;
        $duration = null;
        $thumbnailPath = null;

        if ($type === GigMediaType::Image) {
            $dimensions = @getimagesize($file->getRealPath());
            if ($dimensions === false) {
                throw ValidationException::withMessages(['file' => __('Could not read image dimensions.')]);
            }

            [$width, $height] = [$dimensions[0], $dimensions[1]];
            if ($width < self::MIN_IMAGE_WIDTH || $height < self::MIN_IMAGE_HEIGHT) {
                throw ValidationException::withMessages([
                    'file' => __('Image must be at least :w × :h pixels (1280 × 769 recommended).', [
                        'w' => self::MIN_IMAGE_WIDTH,
                        'h' => self::MIN_IMAGE_HEIGHT,
                    ]),
                ]);
            }

            $path = $file->store($dir, $disk);
            if ($path === false) {
                throw ValidationException::withMessages(['file' => __('Failed to store uploaded image.')]);
            }

            $thumbnailPath = $this->generateThumbnail($file->getRealPath(), $dir, $disk);
        } elseif ($type === GigMediaType::Video) {
            $parsedDuration = $this->durationReader->readSeconds($file->getRealPath()) ?? $clientDuration;
            if ($parsedDuration !== null && $parsedDuration > self::MAX_VIDEO_SECONDS) {
                throw ValidationException::withMessages([
                    'file' => __('Gig video must be :max seconds or shorter.', ['max' => self::MAX_VIDEO_SECONDS]),
                ]);
            }

            $duration = $parsedDuration;
            $path = $file->store($dir, $disk);
            if ($path === false) {
                throw ValidationException::withMessages(['file' => __('Failed to store uploaded video.')]);
            }
        } else {
            $path = $file->store($dir, $disk);
            if ($path === false) {
                throw ValidationException::withMessages(['file' => __('Failed to store uploaded PDF.')]);
            }
        }

        $nextOrder = (int) $gig->media()->where('type', $type->value)->max('sort_order') + ($existingCount > 0 ? 1 : 0);

        return $gig->media()->create([
            'type' => $type,
            'disk' => $disk,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'original_name' => Str::limit($file->getClientOriginalName(), 150, ''),
            'mime_type' => $file->getMimeType() ?? $file->getClientMimeType(),
            'size_bytes' => $file->getSize() ?: 0,
            'width' => $width,
            'height' => $height,
            'duration_seconds' => $duration,
            'sort_order' => $nextOrder,
        ]);
    }

    public function delete(GigMedia $media): void
    {
        Storage::disk($media->disk)->delete(array_filter([$media->path, $media->thumbnail_path]));
        $media->delete();
    }

    private function generateThumbnail(string $sourcePath, string $dir, string $disk): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $raw = @file_get_contents($sourcePath);
        if ($raw === false) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if (! $src) {
            return null;
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $targetW = 640;
        $targetH = 385; // Matches 1280x769 aspect ratio

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (! $dst) {
            imagedestroy($src);

            return null;
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        ob_start();
        $ext = 'jpg';
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 85);
            $ext = 'webp';
        } else {
            imagejpeg($dst, null, 85);
        }
        $bytes = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $thumbPath = "{$dir}/thumbs/".Str::uuid().".{$ext}";
        Storage::disk($disk)->put($thumbPath, $bytes);

        return $thumbPath;
    }
}
