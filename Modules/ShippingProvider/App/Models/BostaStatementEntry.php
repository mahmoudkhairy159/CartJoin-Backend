<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Enums\BostaStatementEntryType;
use Modules\ShippingProvider\App\Models\Concerns\AppendOnlyBostaStatement;

final class BostaStatementEntry extends Model
{
    use AppendOnlyBostaStatement, BelongsToCurrentTenant, ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'binding_id', 'batch_id', 'line_reference', 'source_key', 'source_hash', 'tracking_number',
        'occurred_at', 'currency', 'type', 'amount',
    ];

    protected $casts = ['type' => BostaStatementEntryType::class, 'amount' => 'decimal:2'];
}
