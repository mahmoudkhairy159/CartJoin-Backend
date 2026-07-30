<?php

declare(strict_types=1);

namespace Modules\Search\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Search\App\Models\SearchQueryLog;

class LogSearchQueryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $tenantId,
        public string $query,
        public int $resultCount,
        public array $filters = [],
    ) {}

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
        return ['search-log', "tenant:{$this->tenantId}"];
    }
}
