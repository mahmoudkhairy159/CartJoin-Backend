<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class SitemapArtifacts
{
    public const VERSION_PATTERN = '[0-9]{14}-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public function newVersion(): string
    {
        return gmdate('YmdHis').'-'.Str::uuid();
    }

    public function write(string $tenantCode, string $version, string $name, string $xml): void
    {
        $this->put($this->key($tenantCode, $name, $version), $xml);
    }

    public function publish(string $tenantCode, string $version): void
    {
        $metadata = json_encode(['version' => $version, 'generated_at' => now('UTC')->toIso8601String()], JSON_THROW_ON_ERROR);
        $key = $this->key($tenantCode, 'current.json');
        $disk = $this->disk();
        if (config('filesystems.disks.'.$this->diskName().'.driver') === 'local') {
            $staging = $key.'.'.$version;
            $this->put($staging, $metadata);
            if (! $disk->move($staging, $key)) {
                throw new RuntimeException('Could not publish the tenant sitemap.');
            }
        } else {
            // A single object replacement publishes a complete generation.
            $this->put($key, $metadata);
        }
    }

    public function current(string $tenantCode): array
    {
        $raw = $this->get($this->key($tenantCode, 'current.json'));

        return is_string($raw) ? (json_decode($raw, true, flags: JSON_THROW_ON_ERROR) ?? []) : [];
    }

    public function read(string $tenantCode, string $name, ?string $version = null): ?string
    {
        return $this->get($this->artifactKey($tenantCode, $name, $version));
    }

    public function path(string $tenantCode, string $name): string
    {
        return $this->disk()->path($this->artifactKey($tenantCode, $name));
    }

    public function prune(string $tenantCode, string $currentVersion): void
    {
        $cutoff = gmdate('YmdHis', now()->subDays(7)->getTimestamp());
        foreach ($this->disk()->directories($this->key($tenantCode, 'versions')) as $directory) {
            $version = basename($directory);
            if ($version !== $currentVersion && preg_match('/^'.self::VERSION_PATTERN.'$/D', $version) === 1
                && substr($version, 0, 14) < $cutoff) {
                $this->disk()->deleteDirectory($directory);
            }
        }
    }

    private function artifactKey(string $tenantCode, string $name, ?string $version = null): string
    {
        return $this->key($tenantCode, $name, $version ?? $this->current($tenantCode)['version'] ?? null);
    }

    private function key(string $tenantCode, string $name, ?string $version = null): string
    {
        return 'sitemaps/'.$tenantCode.'/'.($version === null ? '' : 'versions/'.$version.'/').$name;
    }

    private function put(string $key, string $contents): void
    {
        if (! $this->disk()->put($key, $contents)) {
            throw new RuntimeException('Could not write tenant sitemap artifact.');
        }
    }

    private function get(string $key): ?string
    {
        $disk = $this->disk();

        return $disk->exists($key) ? $disk->get($key) : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    private function diskName(): string
    {
        return (string) config('seo.sitemap_disk', 'local');
    }
}
