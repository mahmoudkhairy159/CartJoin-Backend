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
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Faqs\App\Filters\FaqFilter;
use Modules\Tenant\App\Models\Tenant;

class Faq extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'faqs';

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
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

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

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function translations(): HasMany
    {
        return $this->hasMany(FaqTranslation::class, 'faq_id');
    }
}
