<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class SubscriptionPaymentEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'invoice_id', 'provider', 'event_id', 'currency_code', 'amount', 'succeeded'];

    protected $casts = ['amount' => 'decimal:2', 'succeeded' => 'boolean'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Append-only billing evidence.'));
        self::deleting(fn () => throw new \DomainException('Append-only billing evidence.'));
    }
}
