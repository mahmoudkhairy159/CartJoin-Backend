<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Models;

use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Faqs\App\Filters\FaqCategoryFilter;
use Modules\Tenant\App\Models\Tenant;

class FaqCategory extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'faq_categories';

    public $translatedAttributes = [
        'name',
        'slug',
    ];

    protected $fillable = [
        'tenant_id',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(FaqCategoryFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(FaqCategoryTranslation::class, 'faq_category_id');
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class, 'faq_category_id');
    }
}
