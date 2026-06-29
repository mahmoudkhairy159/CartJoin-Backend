<?php

declare(strict_types=1);

namespace Modules\Core\App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SystemAlert
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $title;

    public string $message;

    public string $level;

    public ?array $data;

    /**
     * Create a new event instance.
     */
    public function __construct(string $title, string $message, string $level = 'info', ?array $data = null)
    {
        $this->title = $title;
        $this->message = $message;
        $this->level = $level;
        $this->data = $data;
    }
}
