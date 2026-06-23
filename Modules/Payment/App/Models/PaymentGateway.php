<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payment\App\Filters\PaymentGatewayFilter;
use Modules\Tenant\App\Models\Tenant;

class PaymentGateway extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'payment_gateways';

    protected $fillable = [
        'tenant_id',
        'provider',
        'label',
        'is_active',
        'config',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'config' => 'array',
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentGatewayFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
