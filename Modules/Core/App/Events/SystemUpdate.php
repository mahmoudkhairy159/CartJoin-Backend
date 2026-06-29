<?php

declare(strict_types=1);

namespace Modules\Core\App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SystemUpdate
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $version;

    public string $message;

    public array $features;

    /**
     * Create a new event instance.
     */
    public function __construct(string $version, string $message, array $features = [])
    {
        $this->version = $version;
        $this->message = $message;
        $this->features = $features;
    }
}
