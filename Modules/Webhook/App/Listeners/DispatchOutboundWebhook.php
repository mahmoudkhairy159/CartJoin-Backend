<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

final class DispatchOutboundWebhook implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'default';

    public function handle(object $event): void
    {
        // Queued listeners from an older release have no recipient snapshot.
        Log::warning('Legacy webhook publication skipped because its destinations cannot be verified.', [
            'event_class' => $event::class,
        ]);
    }
}
