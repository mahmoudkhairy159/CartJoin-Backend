<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Filters\ProductQuestionFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class ProductQuestion extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'product_questions';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'user_id',
        'question',
        'status',
    ];

    protected $casts = [
        'status' => ProductQuestionStatus::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductQuestionFilter::class);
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
     * Soft reference to the product (no FK constraint).
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ProductAnswer::class, 'question_id');
    }
}
