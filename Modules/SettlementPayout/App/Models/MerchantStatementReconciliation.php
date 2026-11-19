<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class MerchantStatementReconciliation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Statement reconciliation receipts are immutable.'));
        self::deleting(fn () => throw new \LogicException('Statement reconciliation receipts are retained.'));
    }
}
