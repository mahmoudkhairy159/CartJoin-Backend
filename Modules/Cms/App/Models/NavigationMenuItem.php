<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Filters\NavigationMenuItemFilter;

class NavigationMenuItem extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'navigation_menu_items';

    protected $fillable = [
        'navigation_menu_id',
        'parent_id',
        'label',
        'url',
        'entity_type',
        'entity_id',
        'sort_order',
        'target',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'integer',
        'entity_id' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(NavigationMenuItemFilter::class);
    }

    public function navigationMenu(): BelongsTo
    {
        return $this->belongsTo(NavigationMenu::class, 'navigation_menu_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(NavigationMenuItemTranslation::class);
    }

    /**
     * The label for the request locale, falling back to English and then the
     * untranslated `label` column (items created before translations existed).
     *
     * @return array{0: string, 1: string|null} [label, locale it came from]
     */
    public function localizedLabel(): array
    {
        $labels = $this->translations->pluck('label', 'locale');
        $locale = app()->getLocale();
        if ($labels->has($locale)) {
            return [$labels->get($locale), $locale];
        }

        return $labels->has('en') ? [$labels->get('en'), 'en'] : [$this->label, null];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(NavigationMenuItem::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(NavigationMenuItem::class, 'parent_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Derived link kind — see NavigationMenuItemLinkType.
     */
    public function linkType(): NavigationMenuItemLinkType
    {
        return NavigationMenuItemLinkType::resolveFor($this->entity_type, $this->url);
    }
}
