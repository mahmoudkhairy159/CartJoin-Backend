<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Product\App\Filters\AttributeGroupFilter;
use Modules\Tenant\App\Models\Tenant;

class AttributeGroup extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'attribute_groups';

    public $translatedAttributes = ['name'];

    public $translationModel = AttributeGroupTranslation::class;

    protected $fillable = [
        'tenant_id',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(AttributeGroupFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(Attribute::class, 'attribute_group_id')
            ->orderBy('sort_order', 'asc');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(AttributeGroupTranslation::class, 'attribute_group_id');
    }
}
