<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

interface FlashSaleReminderInterface
{
    public function subscription(int $tenantId, int $campaignId, int $userId, ?bool $subscribe = null): bool;

    public function deliver(int $tenantId): void;
}
