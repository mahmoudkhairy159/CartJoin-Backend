<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\GiftCard\App\Filters\GiftCardFilter;
use Modules\Tenant\App\Models\Tenant;

class GiftCard extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'gift_cards';

    protected $fillable = [
        'tenant_id',
        'code',
        'type',
        'initial_balance',
        'current_balance',
        'currency_id',
        'status',
        'purchaser_user_id',
        'order_id',
        'recipient_email',
        'recipient_name',
        'gift_message',
        'expires_at',
    ];

    protected $casts = [
        'initial_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(GiftCardFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class, 'gift_card_id');
    }
}
