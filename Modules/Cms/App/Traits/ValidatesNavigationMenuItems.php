<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;

/**
 * Nested `items[]` validation shared by the store and update requests
 * (REQ-043-003).
 */
trait ValidatesNavigationMenuItems
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function itemRules(): array
    {
        return [
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.label' => ['required', 'string', 'max:255'],
            'items.*.url' => ['nullable', 'string', 'url', 'max:255'],
            'items.*.entity_type' => [
                'nullable',
                'integer',
                Rule::in(NavigationMenuItemLinkType::storableEntityTypes()),
            ],
            'items.*.entity_id' => ['nullable', 'integer', 'required_with:items.*.entity_type'],
            'items.*.parent_id' => ['nullable', 'integer'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'items.*.target' => ['nullable', 'string', 'in:_self,_blank,_parent,_top'],
            'items.*.is_active' => ['nullable', 'in:0,1'],
        ];
    }

    /**
     * Reject menu items that link to another tenant's page or category.
     *
     * Without this a tenant could point an item at an arbitrary id and have
     * the public menu endpoint resolve — and leak — a foreign tenant's slug
     * (Principle I). Existence is checked against the caller's own tenant, and
     * a foreign id is reported as "does not exist" rather than "forbidden", so
     * the response cannot be used to probe other tenants' content.
     */
    protected function validateItemLinkOwnership(Validator $validator): void
    {
        $tenantId = $this->resolvedTenantId();
        $items = $this->input('items');

        if ($tenantId === null || ! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = $item['entity_type'] ?? null;
            $entityId = $item['entity_id'] ?? null;

            if ($type === null || $entityId === null || ! is_numeric($entityId)) {
                continue;
            }

            $table = match ($type) {
                NavigationMenuItemLinkType::CMS_PAGE->value => 'cms_pages',
                NavigationMenuItemLinkType::CATEGORY->value => 'categories',
                default => null,
            };

            if ($table === null) {
                continue;
            }

            $exists = DB::table($table)
                ->where('id', (int) $entityId)
                ->where('tenant_id', $tenantId)
                ->exists();

            if (! $exists) {
                $validator->errors()->add(
                    "items.{$index}.entity_id",
                    __('cms::app.navigation-menus.unknown-link-target'),
                );
            }
        }
    }
}
