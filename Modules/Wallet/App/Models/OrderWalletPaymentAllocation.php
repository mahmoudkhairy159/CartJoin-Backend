<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

/**
 * OrderWalletPaymentAllocation — per-line/vendor Wallet funding share and
 * restoration headroom (T027).
 */
class OrderWalletPaymentAllocation extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_wallet_payment_allocations';

    protected $fillable = [
        'tenant_id',
        'order_wallet_payment_id',
        'order_item_id',
        'vendor_id',
        'allocated_amount',
        'restored_amount',
        'allocation_rank',
    ];

    protected $casts = [
        'allocated_amount' => 'decimal:2',
        'restored_amount' => 'decimal:2',
        'allocation_rank' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function orderWalletPayment(): BelongsTo
    {
        return $this->belongsTo(OrderWalletPayment::class, 'order_wallet_payment_id');
    }
}
