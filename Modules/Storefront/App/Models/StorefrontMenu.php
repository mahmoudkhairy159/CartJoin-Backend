<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Storefront\App\Filters\StorefrontMenuFilter;
use Modules\Tenant\App\Models\Tenant;

class StorefrontMenu extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'storefront_menus';

    protected $fillable = [
        'tenant_id',
        'handle',
        'name',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(StorefrontMenuFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StorefrontMenuItem::class, 'storefront_menu_id');
    }
}
