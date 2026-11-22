<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Throwable;

class ReviewImage extends Model
{
    use HasFactory;

    public const FILES_DIRECTORY = 'review-images';

    protected $table = 'review_images';

    protected $fillable = [
        'review_id',
        'path',
        'sort_order',
        'media_status',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'image_variants' => 'array',
        'media_status' => ReviewMediaStatus::class,
    ];

    public function scopePublishable(Builder $query): Builder
    {
        return $query->whereNotNull('image_variants')->where(fn (Builder $media) => $media
            ->where('media_status', ReviewMediaStatus::Approved->value)->orWhereNull('media_status'));
    }

    public static function isManagedPath(string $path): bool
    {
        return str_starts_with($path, self::FILES_DIRECTORY.'/')
            && ! str_contains($path, '..') && ! str_contains($path, '\\');
    }

    public function safeVariants(array $variants): array
    {
        if (! self::isManagedPath((string) $this->path)) {
            return [];
        }

        $paths = array_map(fn (string $size) => $this->path.'.responsive-'.$size.'.webp', ['thumbnail', 'medium', 'large']);

        return array_values(array_filter($variants, fn ($variant) => is_array($variant)
            && ! ($variant['animated'] ?? false)
            && in_array($variant['path'] ?? null, $paths, true)
            && is_int($variant['width'] ?? null) && $variant['width'] > 0 && $variant['width'] <= 1600
            && is_int($variant['height'] ?? null) && $variant['height'] > 0 && $variant['height'] <= 1600));
    }

    public function variantUrls(bool $public = false): array
    {
        if (in_array($this->media_status, [ReviewMediaStatus::Processing, ReviewMediaStatus::Failed], true)
            || ($public && $this->media_status === ReviewMediaStatus::Ready)) {
            return [];
        }

        return ResponsiveImageService::urls($this->safeVariants($this->image_variants ?? []), function (string $path): ?string {
            try {
                return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(5));
            } catch (Throwable) {
                return null;
            }
        });
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id');
    }
}
