<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class LoyaltyOrderReconciliation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $hidden = ['source_hash', 'processed_hash', 'last_error_class'];

    protected $casts = ['test_delivery_seen' => 'boolean', 'attempts' => 'integer',
        'earning_completed_at' => 'immutable_datetime', 'available_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
}
