<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Filters\CreditNoteFilter;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;

class CreditNote extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'credit_note_number',
        'sequence_series',
        'sequence_period',
        'sequence_ordinal',
        'sequence_policy_version',
        'invoice_id',
        'source_type',
        'source_id',
        'refund_id',
        'subtotal',
        'shipping_total',
        'tax_total',
        'grand_total',
        'issued_at',
        'pdf_path',
    ];

    protected $casts = [
        'sequence_series' => 'integer',
        'sequence_ordinal' => 'integer',
        'sequence_policy_version' => 'integer',
        'source_type' => CreditNoteSource::class,
        'source_id' => 'integer',
        'subtotal' => 'decimal:2',
        'shipping_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    public function modelFilter(): ?string
    {
        return $this->provideFilter(CreditNoteFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }
}
