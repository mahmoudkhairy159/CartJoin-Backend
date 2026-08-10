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
use Modules\Product\App\Enums\AttributeType;
use Modules\Product\App\Filters\AttributeFilter;
use Modules\Tenant\App\Models\Tenant;

class Attribute extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'attributes';

    public $translatedAttributes = ['name'];

    public $translationModel = AttributeTranslation::class;

    protected $fillable = [
        'tenant_id',
        'attribute_group_id',
        'type',
        'is_filterable',
        'is_required',
        'sort_order',
    ];

    protected $casts = [
        'type' => AttributeType::class,
        'sort_order' => 'integer',
        'is_filterable' => 'boolean',
        'is_required' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(AttributeFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function attributeGroup(): BelongsTo
    {
        return $this->belongsTo(AttributeGroup::class, 'attribute_group_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class, 'attribute_id')
            ->orderBy('sort_order', 'asc');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(AttributeTranslation::class, 'attribute_id');
    }
}
