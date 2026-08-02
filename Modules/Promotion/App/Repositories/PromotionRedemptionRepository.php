<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Promotion\App\Models\PromotionRedemption;

class PromotionRedemptionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PromotionRedemption::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
