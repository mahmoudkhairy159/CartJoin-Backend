<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\App\Filters\InventoryLocationFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryLocation extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'inventory_locations';

    protected $fillable = [
        'tenant_id',
        'name',
        'type',
        'branch_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryLocationFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'location_id');
    }
}
