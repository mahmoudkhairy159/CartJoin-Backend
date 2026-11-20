<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\User\App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Filters\GiftCardFilter;
use Modules\Tenant\App\Models\Tenant;

class GiftCard extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'gift_cards';

    protected $fillable = [
        'tenant_id',
        'public_id', 'card_type', 'code_digest', 'code_digest_version', 'code_prefix', 'code_last_four', 'issue_fingerprint',
        'initial_balance',
        'current_balance',
        'currency_id',
        'lifecycle_status',
        'purchaser_user_id',
        'order_id',
        'recipient_email',
        'recipient_name',
        'gift_message',
        'owner_user_id', 'purchase_order_id', 'policy_snapshot', 'idempotency_key',
        'purchase_source_key', 'expires_at', 'activated_at', 'claimed_at',
        'delivered_at', 'suspended_at', 'cancelled_at', 'depleted_at',
        'lock_version', 'metadata',
    ];

    protected $casts = [
        'initial_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'card_type' => GiftCardType::class,
        'lifecycle_status' => GiftCardStatus::class,
        'policy_snapshot' => 'array',
        'metadata' => 'array',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime', 'claimed_at' => 'datetime', 'delivered_at' => 'datetime',
        'suspended_at' => 'datetime', 'cancelled_at' => 'datetime', 'depleted_at' => 'datetime',
    ];

    protected $hidden = ['code', 'code_digest', 'issue_fingerprint', 'recipient_email', 'metadata'];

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

    public function reservations(): HasMany
    {
        return $this->hasMany(GiftCardReservation::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(OrderGiftCardRedemption::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function getMaskedCodeAttribute(): string
    {
        return trim(($this->code_prefix ?: 'GC').'-????-'.($this->code_last_four ?: '????'));
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
