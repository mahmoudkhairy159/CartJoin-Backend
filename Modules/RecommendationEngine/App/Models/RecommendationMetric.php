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
 * A daily impression/click rollup row for the tenant performance endpoint.
 * Written ONLY by the queued RecordRecommendationImpressionJob — never
 * synchronously in the serve path (REQ-070-010). Tenant-scoped (Principle I).
 */
class RecommendationMetric extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    protected $table = 'recommendation_metrics';

    protected $fillable = [
        'tenant_id',
        'rail',
        'product_id',
        'day',
        'impressions',
        'clicks',
    ];

    protected $casts = [
        'rail' => RecommendationRail::class,
        'day' => 'date',
        'impressions' => 'integer',
        'clicks' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
