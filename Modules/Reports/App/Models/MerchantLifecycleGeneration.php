<?php

declare(strict_types=1);

namespace Modules\Reports\App\Models;

use Illuminate\Database\Eloquent\Model;

/** Central work registry: nullable tenant means platform aggregate, not automatic tenant scope. */
final class MerchantLifecycleGeneration extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['tenant_id' => 'integer', 'vendor_id' => 'integer', 'actor_type' => 'integer', 'actor_id' => 'integer', 'status' => 'integer', 'attempts' => 'integer', 'as_of' => 'immutable_datetime', 'available_at' => 'immutable_datetime'];
}
