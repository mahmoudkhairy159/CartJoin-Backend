<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Tenant\App\Models\Tenant;

class InvoiceSetting extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'is_enabled',
        'numbering_reset',
        'due_days',
        'legal_name',
        'tax_registration_number',
        'billing_address',
        'footer_terms',
        'logo_path',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'numbering_reset' => InvoiceNumberingReset::class,
        'due_days' => 'integer',
        'billing_address' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
