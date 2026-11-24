<?php

declare(strict_types=1);

namespace Modules\Search\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Search\App\Models\SearchQueryLog;

class LogSearchQueryJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public ?string $eventId = null;

    public ?string $occurredAt = null;

    public ?string $source = null;

    public bool $clickEligible = false;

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
        ?string $eventId = null,
        ?string $occurredAt = null,
        ?string $source = null,
        bool $clickEligible = false,
    ) {
        $this->eventId = $eventId;
        $this->occurredAt = $occurredAt;
        $this->source = $source;
        $this->clickEligible = $clickEligible;
        $this->onQueue('default');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $attributes = [
            'tenant_id' => $this->tenantId,
            'query' => $this->query,
            'result_count' => $this->resultCount,
            'filters_json' => $this->filters ?: null,
        ];

        if ($this->eventId === null) {
            SearchQueryLog::create($attributes);

            return;
        }

        SearchQueryLog::query()->firstOrCreate(
            ['tenant_id' => $this->tenantId, 'event_id' => $this->eventId],
            $attributes + ['occurred_at' => $this->occurredAt, 'source' => $this->source, 'click_eligible' => $this->clickEligible ? 1 : 0],
        );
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
