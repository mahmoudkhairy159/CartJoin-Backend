<?php

declare(strict_types=1);

namespace Modules\Search\App\Services;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Throwable;

final class SearchQueryRecorder
{
    public function record(int $tenantId, string $query, int $resultCount, array $filters, string $source, bool $clickEligible = false): ?string
    {
        $query = mb_substr(trim($query), 0, 255);
        if ($query === '') {
            return null;
        }

        // Drop terms resembling contact details or pasted credentials before enqueueing.
        if (preg_match('/@|(?:\d[. ()+\-]*){7,}|\b(?:https?:|bearer|password|token|api[_-]?key)\b|\b[A-Za-z0-9_\-]{32,}\b/iu', $query)) {
            $query = '[redacted]';
        }

        $safeFilters = [];
        foreach (['categoryId', 'brandId', 'vendorId', 'attributeValueId'] as $key) {
            $ids = ProductFilter::idList($filters[$key] ?? null);
            if ($ids !== []) {
                $safeFilters[$key] = count($ids) === 1 ? $ids[0] : $ids;
            }
        }
        foreach (['minRating', 'minPrice', 'maxPrice'] as $key) {
            if (isset($filters[$key]) && is_numeric($filters[$key])) {
                $safeFilters[$key] = $filters[$key];
            }
        }
        if (filter_var($filters['inStock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $safeFilters['inStock'] = true;
        }

        $job = (new LogSearchQueryJob(
            tenantId: $tenantId,
            query: $query,
            resultCount: $resultCount,
            filters: $safeFilters,
            eventId: (string) Str::uuid(),
            occurredAt: now()->utc()->toDateTimeString(),
            source: $source,
            clickEligible: $clickEligible,
        ))->onQueue('search-telemetry');

        if (config('queue.default') === 'sync') {
            app()->terminating(fn () => $this->dispatch($job, $tenantId, $source, sync: true));

            return $job->eventId;
        }

        return $this->dispatch($job, $tenantId, $source) ? $job->eventId : null;
    }

    private function dispatch(LogSearchQueryJob $job, int $tenantId, string $source, bool $sync = false): bool
    {
        try {
            $sync ? Bus::dispatchSync($job) : Bus::dispatch($job);

            return true;
        } catch (Throwable $exception) {
            Log::warning('Search telemetry enqueue failed.', [
                'tenant_id' => $tenantId,
                'source' => $source,
                'exception_type' => $exception::class,
            ]);

            return false;
        }
    }
}
