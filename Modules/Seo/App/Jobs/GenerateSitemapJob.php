<?php

declare(strict_types=1);

namespace Modules\Seo\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Tenant\App\Models\Tenant;

/**
 * Regenerates tenant sitemaps (REQ-072-002). Scheduled nightly at 02:30 and
 * manually triggerable from the tenant "regenerate" endpoint.
 *
 * When constructed with a tenant id, regenerates just that tenant. When
 * constructed without an id (the scheduled path), iterates every active
 * tenant — the nightly job is the "fresh sitemaps for every storefront"
 * guarantee the doc describes.
 */
class GenerateSitemapJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly ?int $tenantId = null) {}

    public function handle(SitemapGeneratorServiceInterface $generator): void
    {
        $tenantIds = $this->tenantId !== null
            ? [$this->tenantId]
            : Tenant::withoutActiveScope()
                ->where('is_active', 1)
                ->pluck('id')
                ->all();

        foreach ($tenantIds as $tenantId) {
            try {
                $generator->generateSitemap((int) $tenantId);
            } catch (\Throwable $e) {
                // One tenant's failure must not abort the rest of the run.
                Log::error('GenerateSitemapJob failed for tenant', [
                    'tenant_id' => $tenantId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
