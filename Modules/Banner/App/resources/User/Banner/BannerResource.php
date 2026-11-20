<?php

declare(strict_types=1);

namespace Modules\Banner\App\resources\User\Banner;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;

/**
 * Public storefront resource. Deliberately omits admin-only fields like
 * tenant_id, is_active, timestamps, and morph audit relations. The
 * fallback-locale scalars are exposed for client convenience.
 */
class BannerResource extends JsonResource
{
    public function toArray($request): array
    {
        $title = $this->title;
        $link = $this->destination_type === null ? $this->link_url : app(BannerDestinationServiceInterface::class)->publicUrl(
            (int) $this->tenant_id,
            $this->destination_type,
            $this->destination_id,
            null,
        );

        return [
            'id' => $this->id,
            'image_url' => $this->image_url,
            'image_variants' => $this->responsiveSources($this->image),
            'mobile_image_url' => $this->mobile_image_url,
            'mobile_image_variants' => $this->responsiveSources($this->mobile_image),
            'link_url' => $link,
            'url' => $link,
            'link_target' => $this->link_target,
            'placement' => $this->placement?->key(),
            'placement_label' => $this->placement?->label(),
            'sort_order' => $this->sort_order,
            'starts_at' => $this->starts_at?->toISO8601String(),
            'ends_at' => $this->ends_at?->toISO8601String(),

            // Fallback-locale scalars (Astrotomic locale fallback).
            'title' => $title,
            'alt_text' => $title ?? '',
            'subtitle' => $this->subtitle,
            'slug' => $this->slug,
            'description' => $this->description,

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
