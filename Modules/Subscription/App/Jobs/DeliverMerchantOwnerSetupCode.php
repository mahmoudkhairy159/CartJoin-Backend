<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupServiceInterface;

final class DeliverMerchantOwnerSetupCode implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(
        public readonly int $tenantId,
        private readonly int $setupId,
        private readonly string $challengeId,
        private readonly string $code,
    ) {}

    public function handle(MerchantOwnerSetupServiceInterface $service): void
    {
        $service->deliver($this->tenantId, $this->setupId, $this->challengeId, $this->code);
    }
}
