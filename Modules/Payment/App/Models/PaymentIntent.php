<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Filters\PaymentIntentFilter;
use Modules\Tenant\App\Models\Tenant;

class PaymentIntent extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'payment_intents';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'invoice_id',
        'provider',
        'provider_intent_id',
        'amount',
        'currency_id',
        'status',
        'client_secret_reference',
        'metadata',
        'expires_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'status' => IntegerEnumName::class.':'.PaymentIntentStatusCode::class.','.PaymentIntentStatus::class,
        'metadata' => 'array',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentIntentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderAllocations(): HasMany
    {
        return $this->hasMany(PaymentIntentOrderAllocation::class);
    }
}
