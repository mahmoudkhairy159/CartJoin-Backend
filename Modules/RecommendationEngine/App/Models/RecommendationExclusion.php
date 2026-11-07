<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Filters\RecommendationExclusionFilter;
use Modules\Tenant\App\Models\Tenant;

/**
 * A tenant's opt-out of a product from a recommendation scope.
 * `scope = ALL` removes it from every rail; the other scopes remove it only
 * from that rail. Tenant-scoped (Principle I).
 */
class RecommendationExclusion extends Model
{
    use BelongsToCurrentTenant;
    use Filterable, HasFactory;

    protected $table = 'recommendation_exclusions';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'scope',
    ];

    protected $casts = [
        'scope' => RecommendationExclusionScope::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(RecommendationExclusionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
