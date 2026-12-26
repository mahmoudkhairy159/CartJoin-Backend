<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Promotion\App\Models\PromotionRedemption;

interface PromotionRedemptionRepositoryInterface extends CrudRepositoryInterface
{
    public function forOrder(int|string $orderId, array $data): PromotionRedemption;
}
