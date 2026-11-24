<?php

declare(strict_types=1);

namespace Modules\Seo\App\Listeners;

use Modules\Product\App\Events\ProductSlugsChanged;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Tenant\App\Events\TenantCanonicalDomainChanged;

final class RegenerateTenantSitemap
{
    public function handle(TenantCanonicalDomainChanged|ProductSlugsChanged $event): void
    {
        GenerateSitemapJob::dispatch($event->tenantId)->onQueue('maintenance');
    }
}
