<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\GiftCard\App\Filters\GiftCardTransactionFilter;
use Modules\Tenant\App\Models\Tenant;

class GiftCardTransaction extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'gift_card_transactions';

    protected $fillable = [
        'tenant_id',
        'gift_card_id',
        'type',
        'amount',
        'balance_after',
        'reference_type',
        'reference_id',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(GiftCardTransactionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
