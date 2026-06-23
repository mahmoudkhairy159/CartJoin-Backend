<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Review\App\Filters\ProductQuestionFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class ProductQuestion extends Model
{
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

    public function answers(): HasMany
    {
        return $this->hasMany(ProductAnswer::class, 'question_id');
    }
}
