<?php

declare(strict_types=1);

namespace Modules\Category\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Category\App\Filters\CategoryFilter;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Models\Tenant;

class Category extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'categories';

    public const IS_INACTIVE = 0;

    public const IS_ACTIVE = 1;

    protected $table = 'categories';

    public $translationModel = CategoryTranslation::class;

    public $translatedAttributes = [
        'name',
        'slug',
        'meta_title',
        'meta_description',
        'description',
    ];

    protected $appends = ['image_url', 'icon_url'];

    protected $fillable = [
        'tenant_id',
        'parent_id',
        'image',
        'icon',
        'sort_order',
        'is_active',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    /**
     * Directory used by UploadFileTrait / CustomBaseRepository to store files.
     */
    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(CategoryFilter::class);
    }

    /**
     * Scope a query to active categories.
     *
     * The HasActiveScope trait only installs the guard-aware global scope; it
     * does not provide the explicit active() local scope used by dropdowns and
     * active-only category trees.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), self::IS_ACTIVE);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected function getIconUrlAttribute()
    {
        return $this->icon ? $this->getFileUrl($this->icon) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')
            ->orderBy('sort_order', 'asc');
    }

    /**
     * Full descendant subtree (adjacency-list, arbitrary depth). Each level
     * eager-loads its own translations so the tree is fully hydrated in one query set.
     */
    public function childrenRecursive(): HasMany
    {
        return $this->children()->with(['translations', 'childrenRecursive']);
    }

    /**
     * Same as childrenRecursive() but restricted to active categories at every level.
     */
    public function activeChildrenRecursive(): HasMany
    {
        return $this->children()->active()->with(['translations', 'activeChildrenRecursive']);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CategoryTranslation::class, 'category_id');
    }
}
