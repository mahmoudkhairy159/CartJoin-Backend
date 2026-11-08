<?php

declare(strict_types=1);

namespace Modules\Category\App\Models;

use App\Helpers\MySlugHelper;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryTranslation extends Model
{
    use Sluggable;

    public $timestamps = false;

    protected $table = 'category_translations';

    protected $fillable = [
        'category_id',
        'locale',
        'name',
        'slug',
        'meta_title',
        'meta_description',
        'description',
    ];

    public function sluggable(): array
    {
        return ['slug' => [
            'source' => 'name',
            'method' => static fn (string $name): string => MySlugHelper::slug($name) ?: 'category',
            'maxLength' => 220,
        ]];
    }

    protected function scopeWithUniqueSlugConstraints(
        Builder $query,
        Model $model,
        string $attribute,
        array $config,
        string $slug,
    ): Builder {
        return $query->where('locale', $model->locale)
            ->whereHas('category', fn (Builder $category) => $category
                ->withoutGlobalScopes()
                ->where('tenant_id', $model->category->tenant_id));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
