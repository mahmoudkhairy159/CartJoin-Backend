<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface MarketingTestTransportInterface
{
    public function available(): bool;

    /** Accept only into an idempotent local outbox; never external delivery. */
    public function accept(int $tenantId, string $deliveryKey, string $phone, string $language): bool;
}
