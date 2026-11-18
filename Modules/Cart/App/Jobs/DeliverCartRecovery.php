<?php

declare(strict_types=1);

namespace Modules\Cart\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Cart\App\Contracts\CartRecoveryInterface;

final class DeliverCartRecovery implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;

    public function __construct(public readonly int $tenantId, public readonly int $workId) {}

    public function handle(CartRecoveryInterface $recovery): void
    {
        $recovery->deliver($this->tenantId, $this->workId);
    }
}
