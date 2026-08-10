<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class ProductRatingSummary extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    protected $table = 'product_rating_summaries';

    protected $fillable = [
        'product_id',
        'tenant_id',
        'avg_rating',
        'review_count',
        'rating_1_count',
        'rating_2_count',
        'rating_3_count',
        'rating_4_count',
        'rating_5_count',
    ];

    protected $casts = [
        'avg_rating' => 'decimal:2',
        'review_count' => 'integer',
        'rating_1_count' => 'integer',
        'rating_2_count' => 'integer',
        'rating_3_count' => 'integer',
        'rating_4_count' => 'integer',
        'rating_5_count' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
