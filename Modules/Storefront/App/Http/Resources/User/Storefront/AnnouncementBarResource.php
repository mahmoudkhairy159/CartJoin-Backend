<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Resources\User\Storefront;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Storefront\App\Models\StorefrontSettings;

/** @mixin StorefrontSettings */
class AnnouncementBarResource extends JsonResource
{
    public function __construct($resource, private readonly ?string $publishedText = null)
    {
        parent::__construct($resource);
    }

    public function toArray($request): array
    {
        $expiry = $this->announcement_bar_expires_at;
        $expired = $expiry !== null && $expiry->lessThanOrEqualTo(now());

        return [
            'enabled' => (bool) $this->announcement_bar_enabled && ! $expired,
            'text' => $expired ? null : ($this->publishedText ?? $this->announcement_bar_text),
            'fallback_text' => $expired ? null : $this->announcement_bar_text,
            'url' => $expired ? null : $this->announcement_bar_url,
            'pages' => $this->announcement_bar_pages,
            'expires_at' => $expiry?->toIso8601String(),
        ];
    }
}
