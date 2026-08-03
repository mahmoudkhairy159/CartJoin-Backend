<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Promotion\App\Exceptions\PromotionActivationException;
use Modules\Promotion\App\Exceptions\PromotionOverlapException;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionRedemption;

interface PromotionServiceInterface extends BaseServiceInterface
{
    /**
     * Activate a draft promotion, running overlap validation.
     *
     * @throws PromotionActivationException when the promotion is not a draft
     * @throws PromotionOverlapException when an exclusive sibling overlaps
     */
    public function activate(int $id): Promotion;

    /**
     * Record a redemption row for an applied promotion on order confirmation.
     *
     * Idempotent per (tenant, promotion, order): calling it twice for the same
     * order returns the existing row instead of double-counting the discount.
     */
    public function recordRedemption(array $data): PromotionRedemption;
}
