<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Enums\GiftCardPurchaseStatus;
use Modules\Invoice\App\Models\Invoice;

final class GiftCardPurchase extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $hidden = ['request_fingerprint', 'idempotency_key'];

    protected $casts = [
        'status' => GiftCardPurchaseStatus::class,
        'amount' => 'decimal:2',
        'deliver_at' => 'datetime',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }
}
