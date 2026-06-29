<?php

declare(strict_types=1);

namespace Modules\Core\App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SystemMaintenance
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $message;

    public ?\DateTime $startTime;

    public ?\DateTime $endTime;

    /**
     * Create a new event instance.
     */
    public function __construct(string $message, ?\DateTime $startTime = null, ?\DateTime $endTime = null)
    {
        $this->message = $message;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
    }
}
