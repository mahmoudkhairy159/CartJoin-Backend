<?php

declare(strict_types=1);

namespace Modules\Seo\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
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
class GenerateSitemapJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use TenantAwareJob { middleware as initializeTenant; }

    public int $tries = 5;

    public int $uniqueFor = 120;

    public int $timeout = 120;

    public function __construct(public readonly int $tenantId) {}

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function middleware(): array
    {
        return [
            ...$this->initializeTenant(),
            (new WithoutOverlapping('seo-sitemap:'.$this->tenantId))->releaseAfter(15)->expireAfter(130),
        ];
    }

    public function handle(SitemapGeneratorServiceInterface $generator): void
    {
        $generator->generateSitemap($this->tenantId);
    }
}
