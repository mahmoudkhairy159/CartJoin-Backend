<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payment\App\Filters\PaymentFilter;
use Modules\Tenant\App\Models\Tenant;

class Payment extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'payments';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'payment_intent_id',
        'provider',
        'provider_transaction_id',
        'amount',
        'currency_id',
        'status',
        'paid_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
