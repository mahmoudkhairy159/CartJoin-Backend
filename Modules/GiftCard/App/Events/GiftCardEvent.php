<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

abstract class GiftCardEvent
{
    use Dispatchable,SerializesModels;

    public function __construct(public readonly int $tenantId, public readonly string $publicId, public readonly ?string $amount = null, public readonly array $metadata = []) {}
}
