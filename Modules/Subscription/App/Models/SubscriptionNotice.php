<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SubscriptionNotice extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'source_key', 'action', 'data', 'sent_at', 'email_requested'];

    protected $casts = ['data' => 'array', 'sent_at' => 'datetime', 'email_requested' => 'boolean'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(SubscriptionNoticeDelivery::class, 'notice_id');
    }
}
