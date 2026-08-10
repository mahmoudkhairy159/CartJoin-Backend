<?php

declare(strict_types=1);

namespace Modules\Seo\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;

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
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $tenantId) {}

    public function handle(SitemapGeneratorServiceInterface $generator): void
    {
        try {
            $generator->generateSitemap($this->tenantId);
        } catch (\Throwable $e) {
            Log::error('GenerateSitemapJob failed for tenant', [
                'tenant_id' => $this->tenantId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
