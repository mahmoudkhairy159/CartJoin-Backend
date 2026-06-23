<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Storefront\App\Filters\StorefrontMenuItemFilter;

class StorefrontMenuItem extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'storefront_menu_items';

    protected $fillable = [
        'storefront_menu_id',
        'parent_id',
        'label',
        'url',
        'target',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(StorefrontMenuItemFilter::class);
    }

    public function storefrontMenu(): BelongsTo
    {
        return $this->belongsTo(StorefrontMenu::class, 'storefront_menu_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(StorefrontMenuItem::class, 'parent_id');
    }
}
