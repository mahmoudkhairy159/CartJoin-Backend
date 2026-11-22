<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ReferenceDataCache
{
    private const MAX_AGE = [
        'geography' => 3600,
        'currencies' => 900,
        'core-config' => 1800,
        'platform-settings' => 3600,
        'tenant-settings' => 3600,
        'feature-flags' => 900,
        'feature-releases' => 900,
        'public-plans' => 900,
        'permission-catalogue' => 3600,
        'cms-content' => 300,
        'cms-navigation' => 300,
        'cms-pages' => 300,
        'storefront' => 120,
        'recommendations' => 300,
        'dashboard-aggregates' => 300,
        'wallet-ledger-history' => 300,
    ];

    /** @template T
     * @param  Closure(): T  $load
     * @return T
     */
    public function remember(string $group, ?int $tenantId, string $key, Closure $load, ?int $maxAgeSeconds = null): mixed
    {
        $ttl = min($maxAgeSeconds ?? PHP_INT_MAX, self::MAX_AGE[$group]
            ?? throw new InvalidArgumentException("Unknown reference cache group: {$group}"));
        if ($ttl <= 0 || DB::transactionLevel() > 0) {
            return $load();
        }

        $currentTenant = $tenantId === null ? null : app(TenantContextInterface::class)->id();
        if ($currentTenant !== null && $currentTenant !== $tenantId) {
            return $load();
        }

        $tag = $this->tag($group, $tenantId);
        $cache = Cache::store();
        $version = $cache->get($tag);
        if ($version === null) {
            $candidate = (string) Str::uuid();
            $version = $cache->add($tag, $candidate, now()->addDays(30)) ? $candidate : $cache->get($tag);
        }
        if ($version === null) {
            return $load();
        }

        // Updating a tag makes all previous values unreachable, even if an
        // in-flight reader writes its result after the update commits.
        return $cache->remember($tag.':'.$version.':'.hash('sha256', $key), $ttl, fn (): array => [
            'value' => $load(),
        ])['value'];
    }

    public function invalidate(string $group, ?int $tenantId): void
    {
        DB::afterCommit(fn () => Cache::put($this->tag($group, $tenantId), (string) Str::uuid(), now()->addDays(30)));
    }

    /** @param class-string<Model> $modelClass */
    public function observe(string $modelClass, string $group, ?Closure $tenantId = null): void
    {
        $invalidate = function (Model $model) use ($group, $tenantId): void {
            $this->invalidate($group, $tenantId === null ? null : $tenantId($model));
        };

        $modelClass::saved($invalidate);
        $modelClass::deleted($invalidate);
    }

    private function tag(string $group, ?int $tenantId): string
    {
        return 'reference:v1:'.$group.':'.($tenantId === null ? 'global' : 'tenant:'.$tenantId);
    }
}
