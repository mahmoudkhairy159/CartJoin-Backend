<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewImage extends Model
{
    use HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'review-images';

    protected $table = 'review_images';

    protected $fillable = [
        'review_id',
        'path',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'image_variants' => 'array',
    ];

    protected function getUrlAttribute(): ?string
    {
        return $this->path ? $this->getFileUrl($this->path) : null;
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id');
    }
}
