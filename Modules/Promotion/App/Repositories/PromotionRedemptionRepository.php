<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Promotion\App\Contracts\PromotionRedemptionRepositoryInterface;
use Modules\Promotion\App\Models\PromotionRedemption;

class PromotionRedemptionRepository extends CustomBaseRepository implements PromotionRedemptionRepositoryInterface
{
    public function forOrder(int|string $orderId, array $data): PromotionRedemption
    {
        return PromotionRedemption::firstOrCreate(
            [
                'tenant_id' => $data['tenant_id'] ?? null,
                'promotion_id' => $data['promotion_id'] ?? null,
                'order_id' => $orderId,
            ],
            $data,
        );
    }

    public function model(): string
    {
        return PromotionRedemption::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
