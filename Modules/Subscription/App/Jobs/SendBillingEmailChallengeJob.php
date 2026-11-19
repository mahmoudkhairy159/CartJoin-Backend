<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;

final class SendBillingEmailChallengeJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;

    public function __construct(
        public readonly int $tenantId,
        private readonly int $adminId,
        private readonly string $challengeId,
        private readonly string $code,
    ) {
        $this->onQueue('default');
    }

    public function handle(BillingNoticeSettingsServiceInterface $settings): void
    {
        $settings->sendChallenge($this->tenantId, $this->adminId, $this->challengeId, $this->code);
    }
}
