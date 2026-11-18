<?php

declare(strict_types=1);

namespace Modules\Banner\App\resources\User\Banner;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public storefront resource. Deliberately omits admin-only fields like
 * tenant_id, is_active, timestamps, and morph audit relations. The
 * fallback-locale scalars are exposed for client convenience.
 */
class BannerResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'image_url' => $this->image_url,
            'mobile_image_url' => $this->mobile_image_url,
            'link_url' => $this->link_url,
            'link_target' => $this->link_target,
            'placement' => $this->placement?->key(),
            'placement_label' => $this->placement?->label(),
            'sort_order' => $this->sort_order,
            'starts_at' => $this->starts_at?->toISO8601String(),
            'ends_at' => $this->ends_at?->toISO8601String(),

            // Fallback-locale scalars (Astrotomic locale fallback).
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'slug' => $this->slug,
            'description' => $this->description,

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
