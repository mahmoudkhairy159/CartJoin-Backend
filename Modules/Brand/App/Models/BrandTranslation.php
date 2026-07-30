<?php

declare(strict_types=1);

namespace Modules\Brand\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandTranslation extends Model
{
    use Sluggable;

    protected $table = 'brand_translations';

    public $timestamps = false;

    protected $fillable = [
        'brand_id',
        'locale',
        'name',
        'slug',
        'description',
    ];

    /**
     * Auto-generate a unique slug from the brand name.
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['name', 'id'],
                'separator' => '-',
            ],
        ];
    }

    /**
     * Scope sluggable's uniqueness check to the same tenant.
     *
     * Without this override, `unique => true` (global default in
     * config/sluggable.php) would enforce globally-unique slugs, blocking
     * cross-tenant reuse (e.g. two tenants both having a brand called "Nike").
     * This hook is called by SlugService::getExistingSlugs() for each candidate
     * slug and restricts the collision query to brands sharing the same tenant.
     *
     * tenant_id lives on the parent `brands` table, not on `brand_translations`,
     * so we scope via `whereHas('brand', ...)`.
     */
    protected function scopeWithUniqueSlugConstraints(
        Builder $query,
        Model $model,
        string $attribute,
        array $config,
        string $slug
    ): Builder {
        return $query->whereHas('brand', function (Builder $q) use ($model): void {
            $q->where('tenant_id', $model->brand->tenant_id ?? null);
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
