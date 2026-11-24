<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Models;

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
use Illuminate\Validation\ValidationException;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Faqs\App\Filters\FaqCategoryFilter;
use Modules\Tenant\App\Models\Tenant;

class FaqCategory extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant,
        Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'faq_categories';

    public $translationModel = FaqCategoryTranslation::class;

    public $translatedAttributes = [
        'name',
        'slug',
    ];

    protected $fillable = [
        'tenant_id',
        'sort_order',
        'is_active',
        'is_general',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [

    ];

    //  is_active constants
    const IS_INACTIVE = 0;

    const IS_ACTIVE = 1;

    protected static function booted(): void
    {
        static::updating(function (FaqCategory $category): void {
            if ($category->isDirty('tenant_id')) {
                throw ValidationException::withMessages(['tenant_id' => __('faqs::app.publication.category-tenant-immutable')]);
            }
        });
    }

    /************************************* Query Scopes ***************************************************/

    /**
     * Scope a query to only include active FAQ categories.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', self::IS_ACTIVE);
    }

    /************************************* End Query Scopes ***********************************************/

    /**
     * Get the directory used for file uploads related to this model.
     * Required by CustomBaseRepository (no file fields on this model).
     */
    public function getFilesDirectory(): string
    {
        return 'faq-categories';
    }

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
