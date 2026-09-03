<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class InvoiceNumberSequence extends Model
{
    protected $fillable = [
        'tenant_id',
        'series',
        'period',
        'last_number',
    ];

    protected $casts = [
        'last_number' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
