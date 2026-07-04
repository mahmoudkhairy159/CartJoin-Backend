<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

class TenantShippingProviderRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantShippingProvider::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
