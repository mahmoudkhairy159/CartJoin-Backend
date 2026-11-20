<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\GiftCard\App\Enums\GiftCardDeliveryStatus;

final class GiftCardDelivery extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'gift_card_id', 'public_id', 'generation', 'status', 'delivery_secret',
        'attempts', 'available_at', 'lease_until', 'lease_token', 'sent_at', 'failure_code',
    ];

    protected $hidden = ['delivery_secret', 'lease_token'];

    protected $casts = [
        'status' => GiftCardDeliveryStatus::class,
        'delivery_secret' => 'encrypted',
        'available_at' => 'immutable_datetime',
        'lease_until' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime',
    ];
}
