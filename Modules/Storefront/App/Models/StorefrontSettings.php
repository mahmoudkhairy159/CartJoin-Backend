<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Storefront\App\Filters\StorefrontSettingsFilter;
use Modules\Storefront\App\Support\AnnouncementPages;
use Modules\Tenant\App\Models\Tenant;

class StorefrontSettings extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'storefront';

    protected $table = 'storefront_settings';

    protected $attributes = ['guest_checkout_enabled' => 1];

    protected $fillable = [
        'guest_checkout_enabled',
        'tenant_id',
        'announcement_bar_enabled',
        'announcement_bar_text',
        'announcement_bar_url',
        'announcement_bar_page_mask',
        'announcement_bar_expires_at',
        'maintenance_mode',
        'maintenance_message',
        'cookie_consent_enabled',
        'footer_copyright_text',
        'social_links',
        'custom_css',
        'favicon',
        'logo',
        'og_default_image',
        'home_config',
    ];

    protected $casts = [
        'announcement_bar_page_mask' => 'integer',
        'announcement_bar_expires_at' => 'immutable_datetime',
        'social_links' => 'array',
        'home_config' => 'array',
    ];

    protected $appends = [
        'favicon_url',
        'logo_url',
        'og_default_image_url',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(StorefrontSettingsFilter::class);
    }

    protected function getAnnouncementBarPagesAttribute(): array
    {
        return AnnouncementPages::fromMask((int) $this->announcement_bar_page_mask);
    }

    protected function getFaviconUrlAttribute()
    {
        return $this->resolveBrandingUrl($this->favicon);
    }

    protected function getLogoUrlAttribute()
    {
        return $this->resolveBrandingUrl($this->logo);
    }

    private function resolveBrandingUrl(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return preg_match('~^https?://~i', $value) ? $value : $this->getFileUrl($value);
    }

    protected function getOgDefaultImageUrlAttribute()
    {
        return $this->og_default_image ? $this->getFileUrl($this->og_default_image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
