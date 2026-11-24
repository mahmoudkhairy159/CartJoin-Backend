<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;

final class SubscriptionPaymentSession extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'subscription_payment_attempts';

    protected $fillable = ['tenant_id', 'invoice_id', 'public_id', 'provider_order_id', 'redirect_url', 'status', 'expires_at', 'resolved_at', 'payer_id', 'is_automatic', 'integration_id'];

    protected $hidden = ['redirect_url'];

    protected $casts = ['redirect_url' => 'encrypted', 'status' => HostedPaymentSessionStatus::class,
        'expires_at' => 'datetime', 'resolved_at' => 'datetime', 'is_automatic' => 'boolean'];
}
