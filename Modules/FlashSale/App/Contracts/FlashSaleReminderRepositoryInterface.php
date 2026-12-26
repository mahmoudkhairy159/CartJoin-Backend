<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\User\App\Models\User;

interface FlashSaleReminderRepositoryInterface
{
    public function reminders(int $tenantId): Builder;

    public function reserveNotice(array $attributes): bool;

    public function isAllocationExhausted(FlashSale $sale): bool;

    public function buyer(int $tenantId, int $userId): ?User;

    public function subscribers(int $tenantId, int $campaignId): Builder;

    public function eligibleStaff(int $tenantId, int $campaignId, int $kind): EloquentBuilder;
}
