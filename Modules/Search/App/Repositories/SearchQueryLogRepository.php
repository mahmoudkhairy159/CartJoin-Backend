<?php

declare(strict_types=1);

namespace Modules\Search\App\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Search\App\Contracts\SearchQueryLogRepositoryInterface;
use Modules\Search\App\Models\SearchQueryLog;

class SearchQueryLogRepository extends CustomBaseRepository implements SearchQueryLogRepositoryInterface
{
    public function recordClick(int $tenantId, string $eventId, int $productId, int $position): void
    {
        DB::table('search_result_clicks')->upsert([
            'tenant_id' => $tenantId,
            'search_event_id' => $eventId,
            'product_id' => $productId,
            'position' => $position,
            'created_at' => now(),
        ], ['tenant_id', 'search_event_id', 'product_id'], ['position']);
    }

    public function analytics(?int $tenantId, array $filters): array
    {
        $end = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC')->addDay() : now('UTC')->startOfDay()->addDay();
        $start = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $end->copy()->subDays(30);

        $query = $this->model->newQuery()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->where('created_at', '>=', $start->copy()->subDays(8))
            ->whereRaw('coalesce(occurred_at, created_at) >= ?', [$start])
            ->whereRaw('coalesce(occurred_at, created_at) < ?', [$end])
            ->whereIn('source', isset($filters['source']) ? [$filters['source']] : ['shop', 'search']);

        $total = (clone $query)->count();
        $zero = (clone $query)->where('result_count', 0)->count();
        $eligible = (clone $query)->where('click_eligible', 1)->where('result_count', '>', 0)
            ->where('occurred_at', '<=', now('UTC')->subMinutes(15));
        $measured = (clone $eligible)->count();
        $clicked = $eligible->whereExists(fn ($clicks) => $clicks->selectRaw('1')
            ->from('search_result_clicks')
            ->whereColumn('search_result_clicks.tenant_id', 'search_query_logs.tenant_id')
            ->whereColumn('search_result_clicks.search_event_id', 'search_query_logs.event_id'))->count();
        $terms = (clone $query)->where('query', '!=', '[redacted]')
            ->selectRaw('query, count(*) as searches, sum(case when result_count = 0 then 1 else 0 end) as zero_results')
            ->groupBy('query')->orderByDesc('searches')->orderBy('query')->limit(20)->toBase()->get()
            ->map(fn ($term) => ['query' => $term->query, 'searches' => (int) $term->searches, 'zero_results' => (int) $term->zero_results]);

        return ['from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'searches' => $total, 'zero_results' => $zero, 'zero_result_rate' => $total === 0 ? null : $zero / $total,
            'measured_searches' => $measured, 'clicked_searches' => $clicked,
            'no_click_searches' => $measured - $clicked,
            'click_rate' => $measured === 0 ? null : $clicked / $measured, 'top_terms' => $terms];
    }

    public function model(): string
    {
        return SearchQueryLog::class;
    }
}
