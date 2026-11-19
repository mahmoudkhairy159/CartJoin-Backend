<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\CartRecoveryPurchaseRepositoryInterface;
use Modules\Order\App\Models\Order;

final class CartRecoveryPurchaseRepository extends CustomBaseRepository implements CartRecoveryPurchaseRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    public function existsSince(int $tenantId, int $userId, CarbonInterface $observedActionAt): bool
    {
        // Equal-second checkout is suppressed too. A later retained attempt remains
        // a reason to stop reminders even if unpaid, cancelled, refunded or test.
        return Order::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->whereNull('replacement_for_return_id')
            ->where(function (Builder $query) use ($observedActionAt): void {
                $query->where('placed_at', '>=', $observedActionAt)
                    ->orWhere('created_at', '>=', $observedActionAt)
                    ->orWhere(function (Builder $unknown): void {
                        $unknown->whereNull('placed_at')->whereNull('created_at');
                    });
            })->exists();
    }
}
