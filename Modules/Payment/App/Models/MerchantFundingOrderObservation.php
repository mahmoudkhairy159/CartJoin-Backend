<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class MerchantFundingOrderObservation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'merchant_funding_observation_orders';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $casts = [];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Merchant funding evidence is immutable.'));
        self::deleting(fn () => throw new \DomainException('Merchant funding evidence is retained.'));
    }
}
