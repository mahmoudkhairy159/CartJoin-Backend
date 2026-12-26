<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Product\App\Models\AttributeValue;

interface AttributeValueServiceInterface extends BaseServiceInterface
{
    /** @return Collection<int, AttributeValue> */
    public function listForTenant(string $sortBy, string $direction): Collection;

    /**
     * @param  list<int>  $valueIds
     * @return array<int, int> Attribute ID keyed by the tenant's value ID.
     */
    public function attributeIdsByValueId(array $valueIds): array;
}
