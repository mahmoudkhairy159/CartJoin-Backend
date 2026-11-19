<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\PriceList\App\Enums\PriceListFundingOwner;
use Modules\PriceList\App\Enums\VendorAgreementState;

final class PriceListVendorProposal extends Model
{
    use BelongsToCurrentTenant;

    protected $casts = [
        'state' => VendorAgreementState::class,
        'funding_owner' => PriceListFundingOwner::class,
        'allow_stacking' => 'boolean',
        'unit_floor' => 'decimal:2',
        'tenant_funding_per_unit' => 'decimal:2',
        'terms' => 'array',
        'decided_at' => 'immutable_datetime',
    ];
}
