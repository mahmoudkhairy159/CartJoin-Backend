<?php

declare(strict_types=1);

namespace Modules\Banner\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Filters\BannerFilter;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Tenant\App\Models\Tenant;

class Banner extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'banners';

    private const PUBLICATION_FIELDS = [
        'image', 'mobile_image', 'link_url', 'link_target', 'destination_type', 'destination_id',
        'placement', 'sort_order', 'is_active', 'starts_at', 'ends_at',
    ];

    public $translatedAttributes = [
        'title',
        'slug',
        'subtitle',
        'description',
    ];

    protected $appends = [
        'image_url',
        'mobile_image_url',
    ];

    protected $table = 'banners';

    protected $fillable = [
        'tenant_id',
        'image',
        'mobile_image',
        'link_url',
        'link_target',
        'destination_type',
        'destination_id',
        'placement',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'destination_type' => BannerDestinationType::class,
        'destination_id' => 'integer',
        'is_published' => 'boolean',
        'published_snapshot' => 'array',
        'image_sources' => 'array',
        'sort_order' => 'integer',
        'placement' => BannerPlacement::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function hasUnpublishedChanges(): bool
    {
        return $this->is_published === false || $this->published_snapshot !== null;
    }

    public function publishedIsActive(): ?bool
    {
        return $this->is_published === false ? null : (bool) ($this->published_snapshot['is_active'] ?? $this->is_active);
    }

    public function publicationSnapshot(): array
    {
        return array_intersect_key($this->getAttributes(), array_flip(self::PUBLICATION_FIELDS))
            + ['translations' => $this->getTranslationsArray()];
    }

    public function publishedVersion(): self
    {
        if ($this->published_snapshot === null) {
            return $this;
        }

        $snapshot = $this->published_snapshot;
        $translations = $snapshot['translations'];
        unset($snapshot['translations']);
        $version = $this->newInstance();
        $version->setRawAttributes([
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'image_sources' => $this->getAttributes()['image_sources'] ?? null,
        ] + $snapshot, true);
        $version->setRelation('translations', $this->newCollection(array_map(
            fn (string $locale, array $fields): BannerTranslation => new BannerTranslation(['locale' => $locale] + $fields),
            array_keys($translations),
            array_values($translations),
        )));

        return $version;
    }

    public function scheduleState(): string
    {
        if ($this->is_published === false) {
            return 'draft';
        }

        return $this->publishedVersion()->windowState(now('UTC'));
    }

    public function windowState(\DateTimeInterface $now): string
    {
        return match (true) {
            ! $this->is_active => 'paused',
            $this->ends_at?->lt($now) => 'ended',
            $this->starts_at?->gt($now) => 'scheduled',
            default => 'live',
        };
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(BannerFilter::class);
    }

    /**
     * Upload path used by CustomBaseRepository for image/mobile_image uploads.
     */
    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected function getMobileImageUrlAttribute()
    {
        return $this->mobile_image ? $this->getFileUrl($this->mobile_image) : null;
    }

    public function responsiveSources(?string $path): array
    {
        return ResponsiveImageService::urls($this->image_sources[$path] ?? [], $this->getFileUrl(...));
    }

    public function retainedImagePaths(): array
    {
        $snapshot = $this->published_snapshot ?? [];
        $paths = [$this->image, $this->mobile_image, $snapshot['image'] ?? null, $snapshot['mobile_image'] ?? null];

        return array_filter($paths, fn ($path) => is_string($path) && str_starts_with($path, self::FILES_DIRECTORY.'/'));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(BannerTranslation::class, 'banner_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
