<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Illuminate\Database\Eloquent\Collection;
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

    public function listForTenant(string $sortBy, string $direction): Collection
    {
        return $this->valueRepository->listForTenant($sortBy, $direction);
    }

    public function attributeIdsByValueId(array $valueIds): array
    {
        return $this->valueRepository->attributeIdsByValueId($valueIds);
    }
}
