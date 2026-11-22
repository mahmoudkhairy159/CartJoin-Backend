<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface VendorOfferVisibilityInterface
{
    public function apply(Builder $products): Builder;
}
