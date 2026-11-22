<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class InventoryTransferRequest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'request_key', 'variant_id', 'from_location_id', 'to_location_id', 'quantity'];

    protected $casts = ['variant_id' => 'integer', 'from_location_id' => 'integer', 'to_location_id' => 'integer', 'quantity' => 'integer'];
}
