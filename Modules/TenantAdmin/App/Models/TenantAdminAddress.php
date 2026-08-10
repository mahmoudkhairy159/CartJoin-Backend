<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantAdminAddressType;
use Modules\TenantAdmin\App\Filters\TenantAdminAddressFilter;

class TenantAdminAddress extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'tenant_admin_addresses';

    protected $fillable = [
        'tenant_id',
        'admin_id',
        'type',
        'label',
        'phone',
        'address',
        'latitude',
        'longitude',
        'city_id',
        'state_id',
        'country_id',
        'postal_code',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'type' => TenantAdminAddressType::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantAdminAddressFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(TenantAdmin::class, 'admin_id');
    }
}
