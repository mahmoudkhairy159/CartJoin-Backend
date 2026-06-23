<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Storefront\App\Filters\StorefrontPageFilter;
use Modules\Tenant\App\Models\Tenant;

class StorefrontPage extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'storefront_pages';

    public $translatedAttributes = [
        'title',
        'content',
        'meta_title',
        'meta_description',
    ];

    protected $fillable = [
        'tenant_id',
        'slug',
        'template',
        'is_published',
        'sort_order',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(StorefrontPageFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(StorefrontPageTranslation::class, 'storefront_page_id');
    }
}
