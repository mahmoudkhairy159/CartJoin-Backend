<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Filters\ReviewFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class Review extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'reviews';

    protected $attributes = ['revision' => 1];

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
        'revision',
    ];

    protected $casts = [
        'rating' => 'integer',
        'status' => ReviewStatus::class,
        'is_verified_purchase' => 'boolean',
        'helpful_count' => 'integer',
        'revision' => 'integer',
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

    /**
     * Soft reference to the reviewed product (no FK constraint — the review
     * snapshot survives product deletion). Used by the vendor dual-scoping
     * join (`reviews.product_id → products.vendor_id`).
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Soft reference to the delivered order line that backs the verified
     * badge (no FK constraint — order_items keeps its own snapshot).
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReviewImage::class, 'review_id')->orderBy('sort_order')->orderBy('id');
    }

    public function moderationHistory(): HasMany
    {
        return $this->hasMany(ReviewModerationEvent::class)->orderByDesc('revision');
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
