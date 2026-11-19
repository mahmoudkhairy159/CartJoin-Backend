<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Traits\TracksUserActionsTrait;

class CouponBatch extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;
    use TracksUserActionsTrait;

    public const MAX_QUANTITY = 100;

    protected $fillable = ['tenant_id', 'name', 'quantity', 'request_id', 'request_hash'];

    protected $hidden = ['request_id', 'request_hash'];

    protected $casts = ['quantity' => 'integer'];
}
