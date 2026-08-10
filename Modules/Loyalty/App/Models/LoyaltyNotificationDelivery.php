<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyNotificationDeliveryStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

final class LoyaltyNotificationDelivery extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'user_id', 'source_event_key', 'template_key', 'status',
    ];

    protected $casts = ['status' => LoyaltyNotificationDeliveryStatus::class];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
