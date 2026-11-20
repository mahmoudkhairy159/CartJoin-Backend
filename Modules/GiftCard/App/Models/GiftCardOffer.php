<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;

final class GiftCardOffer extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'public_id', 'currency_id', 'name', 'amount', 'status'];

    protected $casts = ['amount' => 'decimal:2', 'status' => GiftCardPolicyStatus::class];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
