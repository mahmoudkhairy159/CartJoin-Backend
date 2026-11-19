<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Models\Concerns\AppendOnlyBostaStatement;

final class BostaStatementBatchEntry extends Model
{
    use AppendOnlyBostaStatement, BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'batch_id', 'entry_id', 'position'];
}
