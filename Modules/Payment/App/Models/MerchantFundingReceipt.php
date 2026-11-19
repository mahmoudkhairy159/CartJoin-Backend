<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class MerchantFundingReceipt extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'merchant_funding_receipts';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $casts = ['funded_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Merchant funding evidence is immutable.'));
        self::deleting(fn () => throw new \DomainException('Merchant funding evidence is retained.'));
    }
}
