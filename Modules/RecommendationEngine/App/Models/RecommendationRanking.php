<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\Tenant\App\Models\Tenant;

/**
 * A tenant-global ordered list: TRENDING (scope_key null) or BESTSELLER
 * (scope_key = category id). Replaced wholesale per (tenant, rail,
 * scope_key) on each producing nightly job. Tenant-scoped (Principle I).
 */
class RecommendationRanking extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    protected $table = 'recommendation_rankings';

    protected $fillable = [
        'tenant_id',
        'rail',
        'scope_key',
        'product_id',
        'score',
        'rank',
        'generated_at',
    ];

    protected $casts = [
        'rail' => RecommendationRail::class,
        'score' => 'decimal:4',
        'rank' => 'integer',
        'generated_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
