<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Rules\CmsUrlRule;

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
            'items' => ['sometimes', 'array', 'list', 'max:60'],
            'items.*' => ['array:id,client_id,label,translations,url,entity_type,entity_id,parent_id,parent_client_id,sort_order,target,is_active'],
            'items.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'items.*.client_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:60', 'distinct:strict'],
            'items.*.label' => ['nullable', 'string', 'max:255'],
            'items.*.translations' => ['sometimes', 'array:en,ar'],
            'items.*.translations.en' => ['sometimes', 'array:label'],
            'items.*.translations.ar' => ['sometimes', 'array:label'],
            'items.*.translations.en.label' => ['nullable', 'string', 'max:255'],
            'items.*.translations.ar.label' => ['nullable', 'string', 'max:255'],
            // A rule, not the after-hook below, so it still runs when another
            // field has already failed and the hook returns early.
            'items.*.url' => ['nullable', 'string', 'max:255', new CmsUrlRule],
            'items.*.entity_type' => [
                'nullable',
                'integer',
                Rule::in(NavigationMenuItemLinkType::storableEntityTypes()),
            ],
            'items.*.entity_id' => ['nullable', 'integer', 'min:1', 'required_with:items.*.entity_type'],
            'items.*.parent_id' => ['nullable', 'integer', 'min:1'],
            'items.*.parent_client_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:60'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'items.*.target' => ['sometimes', 'required', 'string', 'in:_self,_blank,_parent,_top'],
            'items.*.is_active' => ['sometimes', 'required', 'in:0,1'],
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

        if ($tenantId === null || ! is_array($items) || $validator->errors()->isNotEmpty()) {
            return;
        }

        $candidateIds = [];
        foreach ($items as $index => $item) {
            if (empty($item['label']) && empty($item['translations']['en']['label']) && empty($item['translations']['ar']['label'])) {
                $validator->errors()->add("items.{$index}.label", __('cms::app.navigation-menus.item-label-required'));
            }

            $url = $item['url'] ?? null;
            $entityType = $item['entity_type'] ?? null;
            // URL shape is CmsUrlRule's job; this only rejects an item with two link shapes.
            if ($url !== null && $entityType !== null) {
                $validator->errors()->add("items.{$index}.url", __('cms::app.publication.invalid-url'));
            }
            if ($entityType !== null) {
                $candidateIds[(int) $entityType][$index] = (int) $item['entity_id'];
            } elseif (isset($item['entity_id'])) {
                $validator->errors()->add("items.{$index}.entity_type", __('cms::app.navigation-menus.unknown-link-target'));
            }
        }

        foreach ($candidateIds as $type => $indices) {
            $model = NavigationMenuItemLinkType::from($type)->modelClass();
            $table = (new $model)->getTable();
            $known = DB::table($table)
                ->where('tenant_id', $tenantId)
                ->whereIn('id', array_values($indices))
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (array_diff($indices, $known) as $index => $id) {
                $validator->errors()->add("items.{$index}.entity_id", __('cms::app.navigation-menus.unknown-link-target'));
            }
        }
    }
}
