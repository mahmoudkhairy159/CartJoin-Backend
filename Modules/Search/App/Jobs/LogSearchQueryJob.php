<?php

declare(strict_types=1);

namespace Modules\Search\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Search\App\Models\SearchQueryLog;

class LogSearchQueryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    /**
     * Create a new job instance.
     *
     * Queueable supplies $queue/$connection/$delay — without it the queue
     * name cannot be set and the dispatcher falls back to undefined
     * properties.
     */
    public function __construct(
        public int $tenantId,
        public string $query,
        public int $resultCount,
        public array $filters = [],
    ) {
        $this->onQueue('default');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        SearchQueryLog::create([
            'tenant_id' => $this->tenantId,
            'query' => $this->query,
            'result_count' => $this->resultCount,
            'filters_json' => ! empty($this->filters) ? $this->filters : null,
        ]);
    }

    /**
     * Get the tags for the job.
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        return ['search-query-log', 'search-query-log:'.$this->tenantId];
    }
}
