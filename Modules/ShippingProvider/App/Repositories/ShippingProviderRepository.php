<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class ShippingProviderRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShippingProvider::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
