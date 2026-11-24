<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Models;

use App\Contracts\Tenancy\TenantContextInterface;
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
use Modules\Faqs\App\Filters\FaqFilter;
use Modules\Tenant\App\Models\Tenant;

class Faq extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant,
        Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'faqs';

    public $translationModel = FaqTranslation::class;

    public $translatedAttributes = [
        'question',
        'answer',
    ];

    protected $fillable = [
        'tenant_id',
        'faq_category_id',
        'sort_order',
        'is_active',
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
        static::saving(function (Faq $faq): void {
            if ($faq->faq_category_id === null || ! $faq->isDirty(['tenant_id', 'faq_category_id'])) {
                return;
            }

            $tenantId = $faq->tenant_id ?? app(TenantContextInterface::class)->id();
            $categoryMatches = FaqCategory::withoutGlobalScopes()->whereKey($faq->faq_category_id)
                ->where('tenant_id', $tenantId)->exists();
            if (! $categoryMatches) {
                throw ValidationException::withMessages(['faq_category_id' => __('faqs::app.publication.category-required')]);
            }
        });
    }

    /************************************* Query Scopes ***************************************************/

    /**
     * Scope a query to only include active FAQs.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', self::IS_ACTIVE);
    }

    public function scopeVisibleInHelpCenter(Builder $query): Builder
    {
        return $query->where('faqs.is_active', self::IS_ACTIVE)
            ->whereHas('faqCategory', static function (Builder $category): void {
                $category->whereColumn('faq_categories.tenant_id', 'faqs.tenant_id')
                    ->where('faq_categories.is_active', FaqCategory::IS_ACTIVE);
            });
    }

    /************************************* End Query Scopes ***********************************************/

    /**
     * Get the directory used for file uploads related to this model.
     * Required by CustomBaseRepository (no file fields on this model).
     */
    public function getFilesDirectory(): string
    {
        return 'faqs';
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(FaqFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function faqCategory(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'faq_category_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(FaqTranslation::class, 'faq_id');
    }
}
