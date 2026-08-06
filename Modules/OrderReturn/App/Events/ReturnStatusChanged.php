<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;

final class ReturnStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly ReturnRequest $return,
        public readonly ReturnStatus $from,
        public readonly ReturnStatus $to,
    ) {}
}
