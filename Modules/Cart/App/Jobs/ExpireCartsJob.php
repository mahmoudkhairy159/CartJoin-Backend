<?php

declare(strict_types=1);

namespace Modules\Cart\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Cart\App\Contracts\CartServiceInterface;

/**
 * Cleans up expired carts. Registered in CartServiceProvider to run every
 * 15 minutes. A cart whose expires_at has passed is deleted; cascade rules
 * on cart_items take care of the child rows.
 */
class ExpireCartsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public int $tries = 1;

    public function __construct(public readonly int $tenantId) {}

    public function handle(CartServiceInterface $carts): void
    {
        $carts->expireForTenant($this->tenantId);
    }
}
