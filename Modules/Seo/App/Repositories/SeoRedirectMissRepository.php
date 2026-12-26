<?php

declare(strict_types=1);

namespace Modules\Seo\App\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Seo\App\Contracts\SeoRedirectMissRepositoryInterface;

final class SeoRedirectMissRepository implements SeoRedirectMissRepositoryInterface
{
    private const RETAIN_DAYS = 30;

    private const PATHS_PER_DAY = 100;

    public function record(int $tenantId, string $path, Carbon $now): void
    {
        $bucket = DB::table('seo_redirect_misses')->where('tenant_id', $tenantId)->where('observed_on', $now->toDateString());
        $pathKey = hash('sha256', $path);
        $seen = $now->toDateTimeString();
        if ((clone $bucket)->where('path_key', $pathKey)->increment('hit_count', extra: ['last_seen_at' => $seen]) > 0
            || $bucket->count() >= self::PATHS_PER_DAY) {
            return;
        }

        DB::table('seo_redirect_misses')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'observed_on' => $now->toDateString(),
            'path_key' => $pathKey,
            'path' => $path,
            'hit_count' => 1,
            'last_seen_at' => $seen,
        ]);
    }

    public function recent(int $tenantId): array
    {
        return DB::table('seo_redirect_misses')->where('tenant_id', $tenantId)
            ->where('observed_on', '>=', $this->oldestDay())
            ->groupBy('path_key', 'path')
            ->selectRaw('path, sum(hit_count) as total_hits, max(last_seen_at) as last_seen_at')
            ->orderByDesc('total_hits')->orderByDesc('last_seen_at')->limit(50)
            ->get()->map(fn (object $row): array => [
                'path' => $row->path,
                'count' => (int) $row->total_hits,
                'last_seen_at' => Carbon::parse($row->last_seen_at, 'UTC')->toIso8601String(),
            ])->all();
    }

    public function purge(): void
    {
        DB::table('seo_redirect_misses')->where('observed_on', '<', $this->oldestDay())->delete();
    }

    private function oldestDay(): string
    {
        return now('UTC')->subDays(self::RETAIN_DAYS - 1)->toDateString();
    }
}
