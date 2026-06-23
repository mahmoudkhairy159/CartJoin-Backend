<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Review\App\Filters\ReviewFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class Review extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'reviews';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'user_id',
        'order_item_id',
        'rating',
        'title',
        'body',
        'status',
        'is_verified_purchase',
        'helpful_count',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_verified_purchase' => 'boolean',
        'helpful_count' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReviewFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReviewImage::class, 'review_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class, 'review_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(ReviewResponse::class, 'review_id');
    }
}
