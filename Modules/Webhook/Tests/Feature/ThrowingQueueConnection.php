<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Queue;
use RuntimeException;

/**
 * A queue transport that fails at its boundary: every push throws, exactly
 * like a broker outage between the committing service and the queue. Used to
 * prove that lost enqueues never consume a network attempt and stay durable.
 */
final class ThrowingQueueConnection extends Queue implements QueueContract
{
    public function __construct(private readonly string $reason = 'queue transport unavailable') {}

    public function size($queue = null): int
    {
        return 0;
    }

    public function push($job, $data = '', $queue = null): never
    {
        throw new RuntimeException($this->reason);
    }

    public function pushRaw($payload, $queue = null, array $options = []): never
    {
        throw new RuntimeException($this->reason);
    }

    public function later($delay, $job, $data = '', $queue = null): never
    {
        throw new RuntimeException($this->reason);
    }

    public function pop($queue = null): ?QueueContract
    {
        return null;
    }
}
