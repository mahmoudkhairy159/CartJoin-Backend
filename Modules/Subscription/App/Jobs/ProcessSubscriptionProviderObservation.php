<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;

final class ProcessSubscriptionProviderObservation implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $observationId)
    {
        $this->onQueue('critical');
    }

    public function handle(LiveSubscriptionPaymentInterface $payment): void
    {
        $payment->processObservation($this->observationId);
    }

    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
