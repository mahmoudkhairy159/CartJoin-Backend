<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Seo\App\Contracts\SeoRedirectDiagnosticsInterface;
use Modules\Seo\App\Contracts\SeoRedirectMissRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Support\RedirectUrl;

final readonly class SeoRedirectDiagnostics implements SeoRedirectDiagnosticsInterface
{
    public function __construct(
        private SeoRedirectMissRepositoryInterface $misses,
        private SeoRedirectRepositoryInterface $repository,
        private SeoRedirectService $rules,
        private StorefrontRedirectResolver $storefront,
    ) {}

    public function recordMiss(int $tenantId, string $url): void
    {
        $relative = RedirectUrl::relative($url);
        if ($relative === null || RedirectUrl::reserved($relative)) {
            return;
        }

        $path = rawurldecode(RedirectUrl::pathname($relative));
        // Store simple public-looking slugs only. Queries, email addresses,
        // token formats, numeric identifiers, private areas and static files
        // never enter diagnostics.
        if (mb_strlen($path) > 160
            || preg_match('~^(?:/[\p{L}][\p{L}\p{M}0-9_-]{0,63}){1,4}$~uD', $path) !== 1
            || preg_match('~[0-9]{4}|[a-f0-9]{16}|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}~i', $path) === 1) {
            return;
        }

        RateLimiter::attempt('seo:misses:'.$tenantId, 60, function () use ($tenantId, $path): void {
            $now = now('UTC');
            Cache::lock('seo:misses:'.$tenantId.':'.$now->toDateString(), 5)
                ->get(fn () => $this->misses->record($tenantId, $path, $now));
        });
    }

    public function report(int $tenantId): array
    {
        $broken = [];
        foreach ($this->repository->recentActiveForDiagnostics($tenantId) as $rule) {
            $effective = $this->rules->resolve($tenantId, $rule->from_path);
            $reason = $effective === null
                ? ($rule->target_product_id === null ? 'invalid_rule' : 'missing_product')
                : $this->storefront->knownDestinationIssue($tenantId, $effective->to_path);
            if ($reason !== null) {
                $broken[] = [
                    'id' => (int) $rule->id,
                    'from_path' => $rule->from_path,
                    'to_path' => $effective?->to_path ?? $rule->to_path,
                    'reason' => $reason,
                ];
            }
        }

        return ['missed_paths' => $this->misses->recent($tenantId), 'broken_targets' => $broken];
    }
}
