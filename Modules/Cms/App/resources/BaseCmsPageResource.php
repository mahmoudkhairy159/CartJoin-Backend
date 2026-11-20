<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cms\App\Support\CmsContent;

/**
 * Shared serialisation of a CMS page. Surface-specific resources extend this
 * and add only what that surface may see.
 */
class BaseCmsPageResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'slug' => $this->slug,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'published_at' => $this->published_at?->toISO8601String(),
            'sort_order' => $this->sort_order,

            // Current-locale values, resolved by astrotomic.
            'title' => $this->title,
            'content' => app(CmsContent::class)->html($this->content),
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,

            'media' => $this->whenLoaded('media', $this->mediaPayload(...)),

            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }

    protected function mediaPayload(): array
    {
        $references = $this->published_media;
        $references = $references === null ? null : array_column($references, null, 'id');

        return $this->media->filter(fn ($item): bool => $references === null || isset($references[$item->id]))
            ->map(fn ($item): array => [
                'id' => (int) $item->id,
                'url' => $item->url,
                'file_name' => $item->file_name,
                'mime_type' => $item->mime_type,
                'size' => $item->size,
                'alt_text' => $references[$item->id]['alt_text_'.app()->getLocale()] ?? $references[$item->id]['alt_text_en']
                    ?? ($references === null ? $item->alt_text : $references[$item->id]['alt_text']),
                'alt_text_en' => $references[$item->id]['alt_text_en'] ?? null,
                'alt_text_ar' => $references[$item->id]['alt_text_ar'] ?? null,
                'sort_order' => $references[$item->id]['sort_order'] ?? $item->sort_order,
                'is_social' => (int) $item->id === $this->published_social_image_id,
                'width' => $item->width,
                'height' => $item->height,
                'variants' => array_map(fn (array $variant): array => [
                    'width' => $variant['width'],
                    'height' => $variant['height'],
                    'url' => $item->urlForPath($variant['path']),
                ], $item->variants ?? []),
            ])->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()->all();
    }
}
