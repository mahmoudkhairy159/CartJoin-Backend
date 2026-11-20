<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Cms\App\Enums\ContentBlockType;
use Modules\Cms\App\Filters\ContentBlockFilter;
use Modules\Tenant\App\Models\Tenant;

class ContentBlock extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'content_blocks';

    public $translationModel = ContentBlockTranslation::class;

    public $translatedAttributes = [
        'content',
        'title',
        'body',
        'image_alt',
        'cta_label',
    ];

    protected $fillable = [
        'tenant_id',
        'key',
        'type',
        'is_active',
        'image_url',
        'link_url',
        'product_ids',
    ];

    protected $casts = [
        'type' => ContentBlockType::class,
        'is_active' => 'integer',
        'revision' => 'integer',
        'published_revision_id' => 'integer',
        'moderation_held_at' => 'datetime',
        'product_ids' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ContentBlockFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ContentBlockTranslation::class, 'content_block_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(ContentBlockRevision::class, 'published_revision_id');
    }
}
