<?php

declare(strict_types=1);

namespace Modules\Reports\App\Models;

use Illuminate\Database\Eloquent\Model;

/** Actor-private export work; every repository/API operation retains explicit scope. */
final class MerchantLifecycleExport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['tenant_id' => 'integer', 'vendor_id' => 'integer', 'actor_type' => 'integer', 'actor_id' => 'integer', 'status' => 'integer', 'attempts' => 'integer', 'as_of' => 'immutable_datetime', 'available_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
}
