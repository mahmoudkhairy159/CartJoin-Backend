<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\AttributeValue;

class AttributeValueRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return AttributeValue::class;
    }
}
