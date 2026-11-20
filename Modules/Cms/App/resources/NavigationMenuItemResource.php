<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Support\CmsContent;

/**
 * One entry of a navigation menu (REQ-043-003).
 *
 * `link_target` is the resolved destination: the linked entity's slug for
 * page/category items, the raw URL for external ones, and null for plain
 * labels or entities that have since been deleted. It is populated by
 * NavigationMenuService::resolveItemTargets(); when the item was loaded
 * without that step, only the raw columns are reported.
 */
class NavigationMenuItemResource extends JsonResource
{
    public function toArray($request): array
    {
        $linkType = $this->resource->linkType();
        [$label, $labelLocale] = $this->resource->localizedLabel();

        $public = $request->routeIs('user-api.cms.*');
        $payload = [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'label' => $label,
            'label_locale' => $labelLocale,
            'sort_order' => $this->sort_order,
            'target' => $this->target,
            'is_active' => $this->is_active,

            'link_type' => $linkType->value,
            'link_type_label' => $linkType->label(),
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'url' => $public ? app(CmsContent::class)->url($this->url) : $this->url,
            'link_target' => $this->resolvedTarget($linkType),
            'href' => $this->resource->getAttribute('resolved_href'),
        ];

        if (! $public) {
            $payload['translations'] = $this->resource->translations
                ->mapWithKeys(fn ($translation) => [$translation->locale => ['label' => $translation->label]])->all();
        }

        return $payload;
    }

    /**
     * Prefer the batch-resolved value; fall back to the raw URL for external
     * links so an unresolved menu still renders its outbound links.
     */
    protected function resolvedTarget(NavigationMenuItemLinkType $linkType): ?string
    {
        if (array_key_exists('resolved_target', $this->resource->getAttributes())) {
            return $this->resource->getAttribute('resolved_target');
        }

        return $linkType === NavigationMenuItemLinkType::EXTERNAL ? app(CmsContent::class)->url($this->url) : null;
    }
}
