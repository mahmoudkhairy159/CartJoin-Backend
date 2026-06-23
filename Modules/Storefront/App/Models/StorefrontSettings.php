<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Storefront\App\Filters\StorefrontSettingsFilter;
use Modules\Tenant\App\Models\Tenant;

class StorefrontSettings extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'storefront';

    protected $table = 'storefront_settings';

    protected $fillable = [
        'tenant_id',
        'announcement_bar_enabled',
        'announcement_bar_text',
        'announcement_bar_url',
        'maintenance_mode',
        'maintenance_message',
        'cookie_consent_enabled',
        'footer_copyright_text',
        'social_links',
        'custom_css',
        'favicon',
        'logo',
        'og_default_image',
    ];

    protected $casts = [
        'announcement_bar_enabled' => 'boolean',
        'maintenance_mode' => 'boolean',
        'cookie_consent_enabled' => 'boolean',
        'social_links' => 'array',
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

    protected function getFaviconUrlAttribute()
    {
        return $this->favicon ? $this->getFileUrl($this->favicon) : null;
    }

    protected function getLogoUrlAttribute()
    {
        return $this->logo ? $this->getFileUrl($this->logo) : null;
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
