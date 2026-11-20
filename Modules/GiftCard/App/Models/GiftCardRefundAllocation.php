<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class GiftCardRefundAllocation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'refund_id', 'order_gift_card_redemption_id', 'credit_transaction_id',
        'currency_id', 'amount',
    ];

    protected $casts = ['amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Gift-card refund allocations are immutable.'));
        static::deleting(fn () => throw new LogicException('Gift-card refund allocations are immutable.'));
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(OrderGiftCardRedemption::class, 'order_gift_card_redemption_id');
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(GiftCardTransaction::class, 'credit_transaction_id');
    }
}
