<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\MediaUpload\App\Enums\MediaStatus;
use Modules\MediaUpload\App\Models\Media;

class GenerateMediaVariantsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;
    public int $tries = 3;

    public function __construct(public readonly int $mediaId) {}

    public function handle(): void
    {
        $media = Media::query()->find($this->mediaId);
        if (! $media || $media->status !== MediaStatus::PENDING) {
            return;
        }
        try {
            $image = @imagecreatefromstring(Storage::disk($media->disk)->get($media->path));
            if ($image === false) {
                throw new \RuntimeException('Image data could not be decoded.');
            }
            $variants = [];
            foreach ((array) config('mediaupload.variants', []) as $name => $width) {
                $height = max(1, (int) round(imagesy($image) * ((int) $width / max(1, imagesx($image)))));
                $variant = imagescale($image, (int) $width, $height);
                if ($variant === false) {
                    throw new \RuntimeException("Variant '{$name}' could not be created.");
                }
                ob_start();
                $this->encode($variant, $media->mime_type);
                $bytes = ob_get_clean();
                if ($bytes === false) {
                    throw new \RuntimeException("Variant '{$name}' could not be encoded.");
                }
                $path = $media->path.'.'.$name.'.'.(pathinfo($media->path, PATHINFO_EXTENSION) ?: 'jpg');
                Storage::disk($media->disk)->put($path, $bytes);
                $variants[$name] = $path;
                imagedestroy($variant);
            }
            imagedestroy($image);
            $media->update(['variants' => $variants, 'status' => MediaStatus::READY]);
        } catch (\Throwable $exception) {
            report($exception);
            $media->update(['status' => MediaStatus::FAILED]);
        }
    }

    private function encode(mixed $image, string $mime): void
    {
        match ($mime) {
            'image/png' => imagepng($image),
            'image/gif' => imagegif($image),
            'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 85) : imagejpeg($image, null, 85),
            default => imagejpeg($image, null, 85),
        };
    }
}
