<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;

class InvoiceNumberingPolicy extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'version',
        'numbering_reset',
        'previous_numbering_reset',
        'effective_on',
        'timezone',
        'requested_at',
        'requested_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'numbering_reset' => InvoiceNumberingReset::class,
        'previous_numbering_reset' => InvoiceNumberingReset::class,
        'effective_on' => 'string',
        'requested_at' => 'immutable_datetime',
    ];

    /**
     * BE-2 item 8: the period timezone this policy version carries. Null
     * (legacy rows, no tenant settings) means UTC.
     */
    public function timezoneOrDefault(): string
    {
        return is_string($this->timezone) && $this->timezone !== '' ? $this->timezone : 'UTC';
    }
}
