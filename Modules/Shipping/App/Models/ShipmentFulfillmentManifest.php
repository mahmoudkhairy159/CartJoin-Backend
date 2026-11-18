<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestState;

final class ShipmentFulfillmentManifest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'order_id', 'status', 'revision', 'sealed_revision',
        'sealed_fingerprint', 'sealed_snapshot', 'sealed_at', 'sealed_by_type', 'sealed_by_id'];

    protected $casts = ['status' => PackingManifestState::class, 'revision' => 'integer',
        'sealed_revision' => 'integer', 'sealed_snapshot' => 'array', 'sealed_at' => 'immutable_datetime',
        'sealed_by_type' => FulfillmentActorType::class];

    public function allocations(): HasMany
    {
        return $this->hasMany(ShipmentItemAllocation::class, 'manifest_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentFulfillmentEvent::class, 'manifest_id');
    }
}
