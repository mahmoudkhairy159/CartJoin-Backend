<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Product\App\Contracts\AttributeValueServiceInterface;
use Modules\Product\App\Repositories\AttributeValueRepository;

class AttributeValueService extends BaseService implements AttributeValueServiceInterface
{
    public function __construct(
        protected AttributeValueRepository $valueRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->valueRepository;
    }
}
