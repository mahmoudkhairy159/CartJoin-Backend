<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;

class PublishScheduledCmsPagesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $tenantId) {}

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(CmsPageServiceInterface $pages): void
    {
        $pages->publishDue($this->tenantId);
    }
}
