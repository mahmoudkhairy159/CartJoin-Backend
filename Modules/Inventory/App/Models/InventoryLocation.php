<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Filters\InventoryLocationFilter;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;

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

    public function scopeAvailableForCheckout(Builder $query): Builder
    {
        return $query->where('inventory_locations.is_active', 1)
            ->where(fn (Builder $locations) => $locations->whereNull('inventory_locations.tenant_branch_id')
                ->orWhereHas('branch', fn (Builder $branch) => $branch
                    ->whereColumn('tenant_branches.tenant_id', 'inventory_locations.tenant_id')
                    ->where('tenant_branches.status', TenantBranchStatus::ACTIVE->value)));
    }

    public function scopeInCheckoutOrder(Builder $query): Builder
    {
        return $query->leftJoin('tenant_branches as preferred_branch', function ($join): void {
            $join->on('preferred_branch.id', '=', 'inventory_locations.tenant_branch_id')
                ->on('preferred_branch.default_for_tenant_id', '=', 'inventory_locations.tenant_id');
        })->orderByRaw('CASE WHEN preferred_branch.id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('inventory_locations.id');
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
