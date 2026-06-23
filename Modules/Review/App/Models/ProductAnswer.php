<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProductAnswer extends Model
{
    use HasFactory;

    protected $table = 'product_answers';

    protected $fillable = [
        'question_id',
        'responder_id',
        'responder_type',
        'answer',
        'is_official',
        'helpful_count',
    ];

    protected $casts = [
        'is_official' => 'boolean',
        'helpful_count' => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(ProductQuestion::class, 'question_id');
    }

    public function responder(): MorphTo
    {
        return $this->morphTo();
    }
}
