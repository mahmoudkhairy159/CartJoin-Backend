# Phase 1 Data Model: Category Module — Compliance Audit

## Schema Change

None. All fixes are validation/query/presentation-layer changes.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Category | `categories` | `tenant_id`, `parent_id` (adjacency list), `image`, `icon`, `sort_order`, `is_active` | Yes |
| CategoryTranslation | `category_translations` | `category_id`, `locale`, `name`, `slug`, `meta_title`, `meta_description`, `description` | Indirectly (via `category_id`) |

## New Code-Level Components (not schema)

| Class/Method | Purpose |
|---|---|
| `CategoryRepository::findOneByIdForTenant(int $id, int $tenantId)` | Single-record lookup scoped by tenant, replacing per-controller manual checks |
| `Modules/Category/App/resources/BaseCategoryResource.php` | Shared fields (id, tenant_id, parent, image/icon URLs, translations, sort_order, is_active) reused by all four surfaces |
| `CategoryService`'s depth-check helper | Computes `new_parent_depth + subtree_max_depth` and rejects if `> 5` |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `CategoryRepository::toggleIsActive()` | `$this->model->findOrFail($id)` — no tenant filter | Delegates to `findOneByIdForTenant()` when called from a scoped guard context |
| `Modules/Category/App/Http/Controllers/{Tenant,Vendor,User}/CategoryController.php` | Manual per-controller tenant check after fetch | Delegates to the centralized repository method |
| `Admin/Category/{Store,Update}CategoryRequest.php` | `Rule::exists('categories','id')->whereNot('id', $categoryId)` for `parent_id` | Adds `->where('tenant_id', $tenantId)`; adds depth validation |
| `CategoryRepository::listForDropdown()` | `select(...)` with no `translations` eager-load; unreferenced | Eager-loads `translations`; adopted by Admin/Tenant `list-dropdown` actions |
| `{Admin,Tenant,Vendor,User}/Category/CategoryResource.php` | Four independent full field definitions | Extend/compose `BaseCategoryResource` for shared fields |

## State Transitions

None — no new states. The nesting-depth check is a write-time validation guard, not a new lifecycle state.
