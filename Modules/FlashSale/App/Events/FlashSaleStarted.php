<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\FlashSale\App\Models\FlashSale;

class FlashSaleStarted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly FlashSale $flashSale) {}
}
