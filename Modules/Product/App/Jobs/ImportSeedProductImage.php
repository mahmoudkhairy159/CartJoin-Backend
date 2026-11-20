<?php

declare(strict_types=1);

namespace Modules\Product\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use RuntimeException;

final class ImportSeedProductImage implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    private const MAX_BYTES = 5 * 1024 * 1024;

    public int $tries = 2;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $productId,
        public readonly int $imageId,
        public readonly string $url,
    ) {}

    public static function destination(string $url, int $id, bool $gallery = false): string
    {
        $directory = $gallery ? ProductImage::FILES_DIRECTORY : Product::FILES_DIRECTORY;
        $fingerprint = substr(hash('sha256', $url), 0, 16);

        return "{$directory}/seed/{$id}-{$fingerprint}.webp";
    }

    public function handle(ResponsiveImageService $images): void
    {
        // Only the provider and URL pattern used in ProductSeeder can be imported here.
        if (! preg_match('~^https://images\.unsplash\.com/photo-\d+-[a-f0-9]+\?auto=format&fit=crop&w=1200&q=80$~D', $this->url)) {
            return;
        }

        $product = Product::query()->where('tenant_id', $this->tenantId)->whereKey($this->productId);
        if (! $product->exists()) {
            return;
        }

        $targets = [
            ['query' => $product->where('image', $this->url), 'column' => 'image', 'path' => self::destination($this->url, $this->productId)],
            [
                'query' => ProductImage::query()->where('product_id', $this->productId)->whereKey($this->imageId)->where('path', $this->url),
                'column' => 'path',
                'path' => self::destination($this->url, $this->imageId, gallery: true),
            ],
        ];
        $targets = array_filter($targets, fn ($target) => $target['query']->exists());
        if ($targets === []) {
            return;
        }

        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Could not create a temporary demo image.');
        }

        try {
            $response = Http::connectTimeout(2)->timeout(5)->withoutRedirecting()->withOptions([
                'sink' => $file,
                'progress' => static function ($expected, $downloaded): void {
                    if (max($expected, $downloaded) > self::MAX_BYTES) {
                        throw new RuntimeException('Demo image exceeds its download limit.');
                    }
                },
            ])->get($this->url);
            $mime = strtolower(trim(strtok($response->header('Content-Type'), ';') ?: ''));
            if (! $response->successful() || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
                || (fstat($file)['size'] ?? 0) > self::MAX_BYTES) {
                return;
            }

            foreach ($targets as $target) {
                rewind($file);
                $storage = Storage::disk('s3');
                if (! $storage->exists($target['path']) && ! $storage->put($target['path'], $file, ['ContentType' => $mime])) {
                    throw new RuntimeException('Could not store a demo image.');
                }
                $variants = $images->generate('s3', $target['path'], preserveOriginal: false);
                if ($variants !== []) {
                    $target['query']->toBase()->update([
                        $target['column'] => $target['path'],
                        'image_variants' => json_encode(['source' => $target['path'], 'variants' => $variants], JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        } finally {
            fclose($file);
        }
    }
}
