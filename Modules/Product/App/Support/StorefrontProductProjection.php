<?php

declare(strict_types=1);

namespace Modules\Product\App\Support;

final class StorefrontProductProjection
{
    public const CARD_COLUMNS = ['products.id', 'products.sku', 'products.slug', 'products.image', 'products.image_variants'];

    public const CARD_RELATIONS = [
        'translations:id,product_id,locale,name,slug',
        'images:id,product_id,path,image_variants,alt_text,sort_order,is_primary',
        'variants:id,product_id,sku,price,compare_at_price,is_active',
    ];

    public const DETAIL_RELATIONS = [
        'translations',
        'brand.translations',
        'categories.translations',
        'images',
        'variants.translations',
        'variants.image',
        'variants.attributeValues.translations',
    ];
}
