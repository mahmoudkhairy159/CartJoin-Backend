<?php

declare(strict_types=1);

namespace Modules\Seo\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Filters\SeoMetaOverrideFilter;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Tenant\App\Models\Tenant;

class SeoMetaOverride extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'seo';

    public const SHARED_LOCALE = 'all';

    public const OVERRIDABLE_FIELDS = ['title', 'description', 'keywords', 'og_image', 'canonical_url', 'noindex'];

    protected $table = 'seo_meta_overrides';

    protected $fillable = [
        'tenant_id',
        'entity_type',
        'entity_id',
        'locale',
        'title',
        'description',
        'keywords',
        'og_image',
        'canonical_url',
        'noindex',
    ];

    protected $casts = [
        'entity_type' => SeoEntityType::class,
        'noindex' => 'boolean',
    ];

    protected $appends = ['og_image_url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(SeoMetaOverrideFilter::class);
    }

    public static function validOgImage(string $value, int $tenantId): bool
    {
        if (str_starts_with($value, '/')) {
            return RedirectUrl::relative($value) !== null;
        }
        if (str_starts_with($value, self::FILES_DIRECTORY.'/'.$tenantId.'/')) {
            return RedirectUrl::relative('/'.$value) !== null;
        }

        $parts = parse_url($value);

        return is_array($parts) && filter_var($value, FILTER_VALIDATE_URL) !== false
            && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    protected function getOgImageUrlAttribute(): ?string
    {
        $value = $this->og_image;
        if (! is_string($value) || ! self::validOgImage($value, (int) $this->tenant_id)) {
            return null;
        }

        return str_starts_with($value, self::FILES_DIRECTORY.'/') ? $this->getFileUrl($value) : $value;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
