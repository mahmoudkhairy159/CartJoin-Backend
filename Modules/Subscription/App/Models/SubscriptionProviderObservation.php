<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;

final class SubscriptionProviderObservation extends Model
{
    protected $fillable = ['provider_order_id', 'provider_transaction_id', 'integration_id', 'event_type', 'reference_hint',
        'currency_code', 'amount', 'occurred_at', 'processed_at', 'retry_at', 'review_reason'];

    protected $casts = ['amount' => 'decimal:2', 'occurred_at' => 'datetime',
        'processed_at' => 'datetime', 'retry_at' => 'datetime'];
}
