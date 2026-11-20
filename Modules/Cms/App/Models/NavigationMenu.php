<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Cms\App\Filters\NavigationMenuFilter;
use Modules\Tenant\App\Models\Tenant;

class NavigationMenu extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'navigation_menus';

    public $translationModel = NavigationMenuTranslation::class;

    public $translatedAttributes = [
        'name',
        'slug',
    ];

    protected $fillable = [
        'tenant_id',
        'location',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'integer',
        'revision' => 'integer',
        'published_revision_id' => 'integer',
        'moderation_held_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(NavigationMenuFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Menu entries, always in the tenant's configured render order
     * (REQ-043-003 — "items render in the configured order").
     */
    public function items(): HasMany
    {
        return $this->hasMany(NavigationMenuItem::class, 'navigation_menu_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(NavigationMenuTranslation::class, 'navigation_menu_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(NavigationMenuRevision::class, 'published_revision_id');
    }
}
