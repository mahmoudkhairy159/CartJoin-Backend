<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class InvoiceSequenceAudit extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'audited_at', 'numbering_reset', 'policy_version'];

    protected $casts = ['audited_at' => 'immutable_datetime', 'numbering_reset' => 'integer', 'policy_version' => 'integer'];
}
