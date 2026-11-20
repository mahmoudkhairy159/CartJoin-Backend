<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use GdImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Jobs\OptimizeImageUploadJob;
use RuntimeException;

final class ResponsiveImageService
{
    private const SIZES = ['thumbnail' => 320, 'medium' => 768, 'large' => 1600];

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private const MAX_PIXELS = 16_000_000;

    private const MAX_BYTES = 20 * 1024 * 1024;

    public static function supportsMime(?string $mime): bool
    {
        return in_array($mime, self::MIME_TYPES, true);
    }

    public static function mayBeRaster(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpeg', 'jpg', 'png', 'gif', 'webp'], true);
    }

    public static function queue(string $disk, string $path, bool $preserveOriginal): void
    {
        OptimizeImageUploadJob::dispatch($disk, $path, $preserveOriginal)->onQueue('maintenance')->afterCommit();
    }

    /**
     * @return list<array{name: string, width: int, height: int, path: string, animated: bool}>
     */
    public function generate(string $disk, string $path, bool $preserveOriginal = true): array
    {
        return Cache::lock($this->lockKey($disk, $path), 90)->block(8, function () use ($disk, $path, $preserveOriginal): array {
            $storage = Storage::disk($disk);
            if (! $storage->exists($path)) {
                return [];
            }

            $manifestPath = $this->variantPath($path, 'manifest.json');
            if ($storage->exists($manifestPath)) {
                $manifest = json_decode($storage->get($manifestPath) ?? '', true);
                if (is_array($manifest)) {
                    return $manifest;
                }
            }

            $stream = $storage->readStream($path);
            if (! is_resource($stream)) {
                throw new RuntimeException('Could not open the uploaded image.');
            }
            try {
                $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
            } finally {
                fclose($stream);
            }

            $dimensions = is_string($bytes) && strlen($bytes) <= self::MAX_BYTES ? @getimagesizefromstring($bytes) : false;
            if ($dimensions === false || ! self::supportsMime($dimensions['mime']) || $dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
                return [];
            }
            if (! function_exists('imagewebp')) {
                throw new RuntimeException('The image queue worker needs GD with WebP support.');
            }

            $mime = $dimensions['mime'];
            $animatedWebp = $mime === 'image/webp'
                && substr($bytes, 12, 4) === 'VP8X'
                && isset($bytes[20]) && (ord($bytes[20]) & 2) !== 0;
            if ($animatedWebp) {
                return [];
            }

            $image = @imagecreatefromstring($bytes);
            if ($image === false) {
                return [];
            }

            if ($mime === 'image/jpeg') {
                $image = $this->orient($image, $this->orientation($bytes));
            }

            $animated = $mime === 'image/gif';
            $sourceWidth = imagesx($image);
            $sourceHeight = imagesy($image);
            $lossless = $mime === 'image/png' && $sourceWidth * $sourceHeight <= 262_144;
            $quality = $lossless ? IMG_WEBP_LOSSLESS : 84;
            $options = ['visibility' => config("filesystems.disks.{$disk}.visibility", 'private'), 'ContentType' => 'image/webp'];
            $variants = [];
            $previousSize = null;
            $encoded = '';
            $variantPath = '';

            foreach (self::SIZES as $name => $edge) {
                $scale = min(1, $edge / max($sourceWidth, $sourceHeight));
                $width = max(1, (int) round($sourceWidth * $scale));
                $height = max(1, (int) round($sourceHeight * $scale));
                $dimensionsKey = $width.'x'.$height;
                if ($dimensionsKey !== $previousSize) {
                    $previousSize = $dimensionsKey;
                    $variantPath = $this->variantPath($path, $name.'.webp');
                    $encoded = $this->encode($image, $width, $height, $quality);
                    $this->write($storage, $variantPath, $encoded, $options);
                }
                $variants[] = ['name' => $name, 'width' => $width, 'height' => $height, 'path' => $variantPath, 'animated' => $animated];
            }

            // Keep existing storage keys valid for snapshots and previously
            // signed URLs while replacing disposable source bytes.
            if (! $preserveOriginal && ! $animated) {
                $this->write($storage, $path, $encoded, $options);
            }

            $this->write($storage, $manifestPath, json_encode($variants, JSON_THROW_ON_ERROR), [
                'visibility' => 'private',
                'ContentType' => 'application/json',
            ]);

            return $variants;
        });
    }

    public function delete(string $disk, string $path): void
    {
        Cache::lock($this->lockKey($disk, $path), 90)->block(8, function () use ($disk, $path): void {
            $variants = array_map(fn (string $name): string => $this->variantPath($path, $name.'.webp'), array_keys(self::SIZES));
            if (! Storage::disk($disk)->delete([$path, ...$variants, $this->variantPath($path, 'manifest.json')])) {
                throw new RuntimeException('Could not delete the image and its variants.');
            }
        });
    }

    public static function urls(array $variants, callable $urlForPath): array
    {
        $result = [];
        $signed = [];
        foreach ($variants as $variant) {
            if ($variant['animated'] ?? false) {
                continue;
            }
            $path = $variant['path'];
            if (! array_key_exists($path, $signed)) {
                $signed[$path] = $urlForPath($path);
            }
            if (! is_string($url = $signed[$path])) {
                continue;
            }
            $result[] = [
                'name' => $variant['name'] ?? null,
                'width' => $variant['width'],
                'height' => $variant['height'],
                'url' => $url,
            ];
        }

        return $result;
    }

    private function variantPath(string $path, string $suffix): string
    {
        return $path.'.responsive-'.$suffix;
    }

    private function lockKey(string $disk, string $path): string
    {
        return 'responsive-image:'.hash('sha256', $disk.':'.$path);
    }

    private function write(FilesystemAdapter $storage, string $path, string $bytes, array $options): void
    {
        if (! $storage->put($path, $bytes, $options)) {
            throw new RuntimeException('Could not store an image derivative.');
        }
    }

    private function encode(GdImage $source, int $width, int $height, int $quality): string
    {
        $target = imagecreatetruecolor($width, $height);
        if ($target === false) {
            throw new RuntimeException('Could not allocate an image derivative.');
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        $stream = fopen('php://temp', 'w+b');
        if (! is_resource($stream)) {
            throw new RuntimeException('Could not open an image derivative stream.');
        }
        try {
            if (! imagewebp($target, $stream, $quality) || ftell($stream) === 0) {
                throw new RuntimeException('Could not encode an image derivative as WebP.');
            }
            rewind($stream);
            $bytes = stream_get_contents($stream);
            if ($bytes === false) {
                throw new RuntimeException('Could not read an encoded image derivative.');
            }

            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    private function orientation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }
        $stream = fopen('php://temp', 'w+b');
        if (! is_resource($stream)) {
            return 1;
        }
        try {
            fwrite($stream, $bytes);
            rewind($stream);

            return (int) (@exif_read_data($stream)['Orientation'] ?? 1);
        } finally {
            fclose($stream);
        }
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
