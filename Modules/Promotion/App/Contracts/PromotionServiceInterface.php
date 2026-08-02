<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Promotion\App\Exceptions\PromotionOverlapException;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionRedemption;

interface PromotionServiceInterface extends BaseServiceInterface
{
    /**
     * Activate a draft promotion, running overlap validation.
     *
     * @throws PromotionOverlapException
     */
    public function activate(int $id): Promotion;

    /**
     * Record a redemption row for an applied promotion on order confirmation.
     */
    public function recordRedemption(array $data): PromotionRedemption;
}
