<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\TenantBranch;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Filters\InventoryLocationFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryLocation extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'inventory_locations';

    public $translatedAttributes = ['name'];

    protected $fillable = [
        'tenant_id',
        'code',
        'type',
        'tenant_branch_id',
        'is_active',
    ];

    protected $casts = [
        'type' => InventoryLocationType::class,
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class, 'tenant_branch_id');
    }
}
