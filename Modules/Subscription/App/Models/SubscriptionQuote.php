<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class SubscriptionQuote extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['reference', 'tenant_id', 'plan_id', 'snapshot', 'expires_at'];

    protected $casts = ['snapshot' => 'array', 'expires_at' => 'datetime'];
}
