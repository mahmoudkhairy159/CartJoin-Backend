<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\BillingNoticeChannel;
use Modules\Subscription\App\Enums\BillingNoticeDeliveryStatus;

final class SubscriptionNoticeDelivery extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'notice_id', 'admin_id', 'channel', 'status', 'attempts', 'address_hash'];

    protected $casts = [
        'channel' => BillingNoticeChannel::class,
        'status' => BillingNoticeDeliveryStatus::class,
        'attempts' => 'integer',
    ];
}
