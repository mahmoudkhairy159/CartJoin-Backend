<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface AttributeValueRepositoryInterface extends CrudRepositoryInterface
{
    public function listForTenant(string $sortBy, string $direction): Collection;

    public function attributeIdsByValueId(array $valueIds): array;
}
