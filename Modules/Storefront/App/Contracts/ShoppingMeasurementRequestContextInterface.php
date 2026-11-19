<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Http\Request;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

interface ShoppingMeasurementRequestContextInterface
{
    public function forRequest(Request $request): ?ShoppingJourneyContext;
}
