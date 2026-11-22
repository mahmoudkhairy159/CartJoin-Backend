<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Filters\ProductRelationFilter;
use Modules\Tenant\App\Models\Tenant;

/**
 * A product-to-product relation: nightly-computed (SIMILAR,
 * FREQUENTLY_BOUGHT) or tenant-curated (CURATED).
 *
 * Tenant-scoped (Principle I). Product refs are soft (no FK) so a stale row
 * is filtered out at serve time rather than throwing on a deleted product.
 */
class ProductRelation extends Model
{
    use BelongsToCurrentTenant;
    use Filterable, HasFactory;

    protected $table = 'product_relations';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'related_product_id',
        'type',
        'score',
        'placement',
        'sort_order',
    ];

    protected $casts = [
        'type' => ProductRelationType::class,
        'placement' => RecommendationPlacement::class,
        'score' => 'decimal:4',
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductRelationFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function relatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id');
    }
}
