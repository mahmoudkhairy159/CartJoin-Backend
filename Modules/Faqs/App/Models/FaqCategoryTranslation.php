<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaqCategoryTranslation extends Model
{
    use Sluggable;

    protected $table = 'faq_category_translations';

    public $timestamps = false;

    protected $fillable = [
        'faq_category_id',
        'locale',
        'name',
        'slug',
    ];

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['name', 'id'],
                'separator' => '-',
                'maxLength' => 240,
            ],
        ];
    }

    public function scopeWithUniqueSlugConstraints(Builder $query, Model $model, string $attribute, array $config, string $slug): Builder
    {
        $tenant = FaqCategory::withoutGlobalScopes()->whereKey($model->faq_category_id)->select('tenant_id');
        $categories = FaqCategory::withoutGlobalScopes()->where('tenant_id', $tenant)->select('id');

        return $query->where('locale', $model->locale)->whereIn('faq_category_id', $categories);
    }

    public function faqCategory(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'faq_category_id');
    }
}
