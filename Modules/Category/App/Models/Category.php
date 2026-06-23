<?php

declare(strict_types=1);

namespace Modules\Category\App\Models;

use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Category\App\Filters\CategoryFilter;
use Modules\Tenant\App\Models\Tenant;

class Category extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'categories';

    protected $table = 'categories';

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
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CategoryFilter::class);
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
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CategoryTranslation::class, 'category_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
