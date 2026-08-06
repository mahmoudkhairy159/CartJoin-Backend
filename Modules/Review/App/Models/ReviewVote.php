<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\User\App\Models\User;

class ReviewVote extends Model
{
    use HasFactory;

    protected $table = 'review_votes';

    protected $fillable = [
        'review_id',
        'user_id',
        'vote',
    ];

    protected $casts = [
        'vote' => ReviewVoteType::class,
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
