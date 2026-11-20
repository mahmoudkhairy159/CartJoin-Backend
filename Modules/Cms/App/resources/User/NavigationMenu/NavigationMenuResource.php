<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\NavigationMenu;

use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\resources\BaseNavigationMenuResource;
use Modules\Cms\App\resources\NavigationMenuItemResource;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class NavigationMenuResource extends BaseNavigationMenuResource
{
    public function toArray($request): array
    {
        $items = $this->resource->items->take(60)->map(
            fn ($item) => (new NavigationMenuItemResource($item))->toArray($request),
        );
        $byParent = $items->groupBy(fn (array $item) => (int) $item['parent_id']);
        $payload = parent::toArray($request);
        $payload['items'] = $items->values()->all();
        $payload['tree'] = $this->branch($byParent, 0, 1);

        return $payload;
    }

    private function branch($byParent, int $parentId, int $depth): array
    {
        $branch = [];
        foreach ($byParent->get($parentId, []) as $item) {
            $children = $depth < 3 ? $this->branch($byParent, (int) $item['id'], $depth + 1) : [];
            if ($item['href'] !== null || $children !== [] || $item['link_type'] === NavigationMenuItemLinkType::NONE->value) {
                $item['children'] = $children;
                $branch[] = $item;
            }
        }

        return $branch;
    }
}
