<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;

class ProviderRateQuoteRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProviderRateQuote::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
