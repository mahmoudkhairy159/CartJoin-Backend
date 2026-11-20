<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class ReturnReceipt extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'return_request_id', 'return_shipment_id', 'request_id', 'fingerprint',
        'lines', 'finalized', 'recorded_by_id', 'recorded_by_type',
    ];

    protected $casts = [
        'lines' => 'array',
        'finalized' => 'boolean',
    ];
}
