<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Filters\OrderAddressFilter;
use Modules\Tenant\App\Models\Tenant;

class OrderAddress extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_addresses';

    protected $fillable = [
        'order_id',
        'tenant_id',
        'type',
        'first_name',
        'last_name',
        'phone',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'country',
        'postal_code',
    ];

    protected $casts = ['type' => IntegerEnumName::class.':'.OrderAddressTypeCode::class];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderAddressFilter::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
