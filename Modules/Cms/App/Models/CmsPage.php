<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Filters\CmsPageFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

/**
 * A tenant's static storefront page.
 *
 * Deliberately does NOT use HasActiveScope: `cms_pages` has no `is_active`
 * column — visibility is driven by the `status` lifecycle instead, and the
 * global scope would emit `where is_active = 1` against a column that does
 * not exist. Public visibility is enforced explicitly through
 * CmsPageRepository::getPublishedBySlug() / scopePublished().
 */
class CmsPage extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        Translatable;

    protected $table = 'cms_pages';

    public $translationModel = CmsPageTranslation::class;

    /**
     * `slug` is deliberately NOT listed here even though
     * `cms_page_translations` has one.
     *
     * The schema carries a slug in both tables: `cms_pages.slug` is the
     * canonical, tenant-unique identifier, while the translated slug is the
     * per-locale SEO path. Declaring `slug` as a translated attribute makes
     * astrotomic intercept every write to `$page->slug` and route it to the
     * translation, leaving the NOT NULL canonical column unset. Per-locale
     * slugs are still persisted — a locale-keyed payload fills
     * CmsPageTranslation directly — and public lookups match either form
     * (see CmsPageRepository::getPublishedBySlug()).
     */
    public $translatedAttributes = [
        'title',
        'content',
        'meta_title',
        'meta_description',
    ];

    protected $fillable = [
        'tenant_id',
        'slug',
        'status',
        'published_at',
        'sort_order',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
        'revision',
        'draft_revision_id',
        'published_revision',
        'live_updated_at',
        'scheduled_revision',
        'scheduled_blocks',
        'scheduled_at',
        'schedule_error',
        'scheduled_by_id',
        'blocks',
        'published_media',
        'published_social_image_id',
    ];

    protected $casts = [
        'status' => CmsPageStatus::class,
        'published_at' => 'datetime',
        'sort_order' => 'integer',
        'revision' => 'integer',
        'draft_revision_id' => 'integer',
        'published_revision' => 'integer',
        'live_updated_at' => 'datetime',
        'scheduled_revision' => 'integer',
        'scheduled_blocks' => 'array',
        'scheduled_at' => 'datetime',
        'blocks' => 'array',
        'published_media' => 'array',
        'published_social_image_id' => 'integer',
        'moderation_held_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CmsPageFilter::class);
    }

    /**
     * Limit a query to pages visible on the guest storefront surface.
     */
    public function scopePublished($query)
    {
        return $query->where('status', CmsPageStatus::PUBLISHED->value)->whereNull('moderation_held_at');
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status instanceof CmsPageStatus
            && $this->status->isPubliclyVisible()
            && $this->moderation_held_at === null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(CmsPageMedia::class, 'cms_page_id')->orderBy('sort_order')->orderBy('id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CmsPageRevision::class, 'cms_page_id');
    }

    public function workingRevision(): BelongsTo
    {
        return $this->belongsTo(CmsPageRevision::class, 'draft_revision_id');
    }

    public function scheduledBy(): BelongsTo
    {
        return $this->belongsTo(TenantAdmin::class, 'scheduled_by_id');
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->workingRevision !== null && $this->workingRevision->revision !== $this->published_revision;
    }

    public function translatedFields(): array
    {
        return $this->translations->unique('locale')->mapWithKeys(fn (CmsPageTranslation $translation): array => [
            $translation->locale => $translation->only(['title', 'slug', 'content', 'meta_title', 'meta_description']),
        ])->all();
    }

    /** A detached view of an immutable draft, with the page's identity intact. */
    public function withSnapshot(array $snapshot): self
    {
        $page = clone $this;
        $page->unsetRelation('translations');
        $page->setRelation('translations', $this->translations()->getRelated()->newCollection());
        $page->fill($snapshot['translations'] ?? []);
        $page->forceFill([
            'slug' => $snapshot['slug'],
            'sort_order' => $snapshot['sort_order'],
            'blocks' => $snapshot['blocks'] ?? [],
            'published_media' => $snapshot['media'] ?? [],
            'published_social_image_id' => $snapshot['social_image_id'] ?? null,
        ]);

        return $page;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CmsPageTranslation::class, 'cms_page_id')->orderBy('id');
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
