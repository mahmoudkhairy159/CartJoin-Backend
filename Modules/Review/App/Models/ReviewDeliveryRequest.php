<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class ReviewDeliveryRequest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $casts = ['due_at' => 'immutable_datetime', 'available_at' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime', 'skipped_at' => 'immutable_datetime', 'attempts' => 'integer'];
}
