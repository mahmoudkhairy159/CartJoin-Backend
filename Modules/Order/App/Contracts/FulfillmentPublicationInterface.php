<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface FulfillmentPublicationInterface
{
    public function publish(int $tenantId, int $receiptId): void;
}
