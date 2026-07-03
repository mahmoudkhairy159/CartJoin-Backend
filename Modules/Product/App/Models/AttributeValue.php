<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttributeValue extends Model implements TranslatableContract
{
    use Translatable;

    public $timestamps = false;

    protected $table = 'attribute_values';

    public $translatedAttributes = ['label', 'value'];

    public $translationModel = AttributeValueTranslation::class;

    protected $fillable = [
        'attribute_id',
        'color_hex',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class, 'attribute_id');
    }

    /**
     * Variants that select this value via the product_variant_attributes pivot.
     */
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductVariant::class,
            'product_variant_attributes',
            'attribute_value_id',
            'variant_id'
        );
    }

    public function translations(): HasMany
    {
        return $this->hasMany(AttributeValueTranslation::class, 'attribute_value_id');
    }
}
