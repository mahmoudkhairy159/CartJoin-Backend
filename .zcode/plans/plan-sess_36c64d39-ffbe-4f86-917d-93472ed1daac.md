# CMS Module — Review, Refactor & Optimization Plan

## Audit Summary

The CMS module is well-structured overall — proper layering, tenant isolation (404 never 403), lifecycle state machine, caching for content blocks and navigation menus, and solid test coverage. However, I found several areas to fix, optimize, and align with project conventions.

---

## 1. Convert Enums to `int`-backed (`tinyInteger`) for Performance

**Problem:** `CmsPageStatus` is `string`-backed (`'draft'`, `'published'`, `'archived'`), stored as a MySQL `ENUM` column. The project convention (29 other enums: `BannerPlacement`, `ProductStatus`, `ContactMessageStatus`, etc.) is `int`-backed with `unsignedTinyInteger`. The `ContentBlockType` and `NavigationMenuItemLinkType` are also `string`-backed.

**Changes:**

### A. `CmsPageStatus: int` (values: 1=draft, 2=published, 3=archived)
- **Enum:** Change from `enum CmsPageStatus: string` to `enum CmsPageStatus: int` with values `DRAFT = 1`, `PUBLISHED = 2`, `ARCHIVED = 3`
- **Migration:** New migration to convert `cms_pages.status` from `ENUM('draft','published','archived')` to `unsignedTinyInteger` with `DEFAULT 1`
- **Model:** No cast change needed (already `'status' => CmsPageStatus::class`)
- **Repository:** `CmsPageRepository::getPublishedBySlug()` and `getPublishedForTenant()` — `CmsPageStatus::PUBLISHED->value` will now be `2` instead of `'published'` (works automatically via enum)
- **Service:** `CmsPageService::createOne()` sets `$data['status'] = CmsPageStatus::DRAFT->value` (works automatically)
- **Filter:** `CmsPageFilter::status()` — receives int, passes directly (works automatically)
- **Translation keys:** No change — `label()` still references translation strings
- **Tests:** Update `$page->fresh()->status` comparisons — already using enum cases not raw strings, so most tests work unchanged
- **Lang file:** No change needed

### B. `ContentBlockType: int` (values: 1=html, 2=text, 3=markdown)
- **Enum:** Change from `enum ContentBlockType: string` to `enum ContentBlockType: int` with `HTML = 1`, `TEXT = 2`, `MARKDOWN = 3`
- **Migration:** Convert `content_blocks.type` from `string DEFAULT 'html'` to `unsignedTinyInteger DEFAULT 1`
- **Requests:** Validation `Rule::in(ContentBlockType::getValues())` will now validate int values
- **Translation:** No change needed

### C. `NavigationMenuItemLinkType: int` (values: 1=cms_page, 2=category, 3=external, 4=none)
- **Enum:** Change from `enum NavigationMenuItemLinkType: string` to `enum NavigationMenuItemLinkType: int` with `CMS_PAGE = 1`, `CATEGORY = 2`, `EXTERNAL = 3`, `NONE = 4`
- **Migration:** Convert `navigation_menu_items.entity_type` from `string` to `unsignedTinyInteger NULLABLE`
- **NavigationMenuItem model:** Remove explicit `entity_type` from fillable/casts? No — it stays nullable, but the link type logic in `NavigationMenuItemLinkType::resolveFor()` and `storableEntityTypes()` needs updating
- **NavigationMenuService::resolveEntitySlugs():** The `match ($typeValue)` now matches on ints

---

## 2. Business Gaps to Fix

### A. `declare(strict_types=1);` missing from `CmsServiceProvider`
- `CmsServiceProvider.php` is the only PHP file in the module missing `declare(strict_types=1);`
- Add it to be consistent with every other file in the module

### B. NavigationMenuItem model missing `NavigationMenuItemLinkType` cast on `entity_type`
- The `entity_type` column stores link type values but has no cast. Once we convert to int-backed enum, we should add a cast
- However, `entity_type` is nullable (external links have `entity_type = null`), and the model also uses `NavigationMenuItemLinkType::resolveFor()` which considers `url`. So we should NOT cast `entity_type` directly — the derived `linkType()` method already handles this correctly. **No change needed here.**

### C. `CmsPage` model missing `timestamps` convention alignment
- The model doesn't need soft deletes (per convention, only when genuinely required)
- **No gap here.**

### D. `NavigationMenu` — `location` column is a plain `string`, should have an enum for type safety
- Location values like `header`, `footer`, `mobile_menu` etc. are currently free-form strings
- This is by design per the spec (tenants define their own locations), so **no enum needed** — the unique constraint per `(tenant_id, location)` is sufficient

### E. Repository interface gap — NOT a gap per project convention
- The project does NOT use repository interfaces anywhere (confirmed: Coupon, Banner, BaseModule all use concrete repos extending `CustomBaseRepository` with no interface)
- CMS is already aligned with this convention. **No change needed.**

---

## 3. Caching Integration via `CacheKeysType` / `CacheTrait` / `CacheServiceProvider`

**Current state:** Content blocks and navigation menus already cache with `Cache::remember()` / `Cache::forget()` directly (matching the Banner module pattern). But the cache keys are hardcoded strings like `"cms:content-blocks:{$tenantId}:{$key}"`.

**Plan:** Register CMS cache key prefixes in `CacheKeysType` and use `CacheTrait` in the services (following the Pricing module pattern).

### A. Add CMS keys to `CacheKeysType`
```php
const CMS_CONTENT_BLOCK_CACHE_PREFIX = 'CMS_CONTENT_BLOCK_';
const CMS_NAVIGATION_MENU_CACHE_PREFIX = 'CMS_NAVIGATION_MENU_';
const CMS_PUBLISHED_PAGE_CACHE_PREFIX = 'CMS_PUBLISHED_PAGES_';

public static function cmsContentBlockCacheKey(int $tenantId, string $key): string
{
    return self::CMS_CONTENT_BLOCK_CACHE_PREFIX . $tenantId . ':' . $key;
}

public static function cmsNavigationMenuCacheKey(int $tenantId, string $location): string
{
    return self::CMS_NAVIGATION_MENU_CACHE_PREFIX . $tenantId . ':' . $location;
}

public static function cmsPublishedPagesCacheKey(int $tenantId): string
{
    return self::CMS_PUBLISHED_PAGE_CACHE_PREFIX . $tenantId;
}
```

### B. Use `CacheTrait` in `ContentBlockService` and `NavigationMenuService`
- Replace direct `Cache::remember()` calls with `$this->getCache()` / `$this->setCache()`
- Replace `Cache::forget()` calls with `$this->deleteCache()`
- Replace multiple `Cache::forget()` calls with `$this->deleteCaches(array $keys)`

### C. Add CMS published pages caching to `CmsPageService`
- `findPublishedBySlug()` and `getPublishedForTenant()` currently query the DB every time
- Add caching with `CacheTrait::setCache()` — storefront pages are read-heavy
- Invalidate on create/update/delete/transition in the service

### D. Register CMS caches in `CacheServiceProvider`
- Add singleton registrations for the most commonly accessed CMS caches (matching the existing pattern for countries/cities)
- Specifically: published pages per tenant, active content blocks per tenant, and active menus per location

---

## 4. Optimization & Refactoring

### A. `CmsPageService::transitionStatus` — unnecessary `$page->status` defensive check
- Lines 73-76: defensive `instanceof` check is unnecessary because the model already has `'status' => CmsPageStatus::class` cast — Eloquent always returns the enum instance
- Simplify to: `$current = $page->status;`

### B. `ContentBlockService::updateOne` — redundant `$block->fresh()` call
- Line 69: `$block->fresh()` makes an extra DB query just to get the potentially-new key for cache invalidation
- Since we already have `$data['key']` if the key was in the update payload, we can use that instead:
  ```php
  $newKey = $data['key'] ?? $previousKey;
  $this->clearContentBlockCache($tenantId, $newKey);
  ```

### C. `NavigationMenuService::updateOne` — same redundant `$menu->fresh()` pattern
- Line 92: Same issue as above. Use `$data['location'] ?? $previousLocation` instead

### D. `NavigationMenuItem` model — `sort_order` cast missing explicit `integer` type hint
- Already has `'sort_order' => 'integer'` — **no change needed.**

### E. `CmsPage` model — `scopePublished` uses raw value comparison
- Line 86: `->where('status', CmsPageStatus::PUBLISHED->value)` works but could be simplified using Eloquent's enum casting
- Actually this is fine — scopes run at query level before casting. **No change.**

### F. Extract `resolvedTenantId()` from tenant controllers into a shared trait or use `StampsTenantContext`'s method
- All three tenant controllers (`CmsPageController`, `ContentBlockController`, `NavigationMenuController`) duplicate the same `resolvedTenantId()` and `guardTenantOwnership()` methods
- Extract into a module-level trait (e.g. `Modules\Cms\App\Traits\TenantGuarded`) that the controllers `use`
- Alternatively, move `guardTenantOwnership()` into the base controller if it's generic enough. But since it's CMS-specific (checking `$page->tenant_id`), a local trait is more appropriate
- **Plan:** Create `Modules/Cms/App/Traits/TenantGuarded.php` with `resolvedTenantId()`, `guardTenantOwnership(int $id, $service): ?JsonResponse`, and `notFoundResponse(): ?JsonResponse`

### G. `StorefrontTenantResolver` — already well-designed, no changes needed

### H. `CmsController` (User surface) — extract repeated tenant resolution + null check
- Lines 50-54, 67-71, 88-92, 103-107, 126-130 all repeat the same pattern:
  ```php
  $tenantId = $this->tenantResolver->resolve($request);
  if ($tenantId === null) { return $this->notFound(...); }
  ```
- **Plan:** Extract a private helper `resolveTenantOrFail(Request $request, string $messageKey): ?int` that returns the tenant ID or sends the 404 response and returns null, simplifying each action method

---

## 5. Files to Create

| File | Purpose |
|---|---|
| `Modules/Cms/Database/migrations/xxxx_convert_cms_enums_to_tiny_integer.php` | Convert `cms_pages.status`, `content_blocks.type`, and `navigation_menu_items.entity_type` to `unsignedTinyInteger` |
| `Modules/Cms/App/Traits/TenantGuarded.php` | Shared tenant ownership guard for tenant controllers |

## 6. Files to Modify

| File | Changes |
|---|---|
| `Modules/Cms/App/Enums/CmsPageStatus.php` | Convert to `int`-backed |
| `Modules/Cms/App/Enums/ContentBlockType.php` | Convert to `int`-backed |
| `Modules/Cms/App/Enums/NavigationMenuItemLinkType.php` | Convert to `int`-backed |
| `Modules/Cms/App/Services/CmsPageService.php` | Add caching, simplify transitionStatus, add strict_types (already has it) |
| `Modules/Cms/App/Services/ContentBlockService.php` | Use CacheTrait + CacheKeysType, fix fresh() redundancy |
| `Modules/Cms/App/Services/NavigationMenuService.php` | Use CacheTrait + CacheKeysType, fix fresh() redundancy |
| `Modules/Cms/App/Http/Controllers/Tenant/CmsPageController.php` | Use TenantGuarded trait |
| `Modules/Cms/App/Http/Controllers/Tenant/ContentBlockController.php` | Use TenantGuarded trait |
| `Modules/Cms/App/Http/Controllers/Tenant/NavigationMenuController.php` | Use TenantGuarded trait |
| `Modules/Cms/App/Http/Controllers/User/CmsController.php` | Extract tenant resolution helper |
| `Modules/Cms/App/Providers/CmsServiceProvider.php` | Add `declare(strict_types=1)` |
| `Modules/Cms/App/Filters/CmsPageFilter.php` | No change (int comparison works automatically) |
| `Modules/Cms/App/Filters/ContentBlockFilter.php` | No change (int comparison works automatically) |
| `Modules/Cms/App/Http/Requests/Tenant/NavigationMenu/StoreNavigationMenuRequest.php` | Entity type validation now passes int values |
| `Modules/Cms/App/Http/Requests/Tenant/NavigationMenu/UpdateNavigationMenuRequest.php` | Same as above |
| `Modules/Cms/App/Traits/ValidatesNavigationMenuItems.php` | Update `validateItemLinkOwnership` for int entity_type |
| `Modules/Cms/App/Services/NavigationMenuService.php` | Update `resolveEntitySlugs` for int link types |
| `app/Types/CacheKeysType.php` | Add CMS cache key constants and helpers |
| `app/Providers/CacheServiceProvider.php` | Register CMS storefront caches |

## 7. Test Updates

| Test File | Changes |
|---|---|
| `CmsPageControllerTest.php` | Status comparisons use enum cases (already do) — minimal changes. Factory helpers use `$status->value` which now returns int |
| `CmsPublicReadTest.php` | May need minor adjustments if status comparisons are raw |
| `ContentBlockControllerTest.php` | Block type values become ints |
| `NavigationMenuControllerTest.php` | Entity type values become ints |
| `CmsPageStatusTest.php` | Update `getValues()` expectations to ints |
| `CmsTestCase.php` | Factory `createPage()` sets `$status->value` (int) — works automatically |

## 8. Execution Order

1. Add `declare(strict_types=1)` to `CmsServiceProvider`
2. Convert `CmsPageStatus` to int-backed enum
3. Convert `ContentBlockType` to int-backed enum
4. Convert `NavigationMenuItemLinkType` to int-backed enum
5. Create migration to convert all 3 columns to `unsignedTinyInteger`
6. Add CMS cache key constants/helpers to `CacheKeysType`
7. Use `CacheTrait` in `ContentBlockService` and `NavigationMenuService`
8. Add caching to `CmsPageService` (published pages)
9. Register CMS caches in `CacheServiceProvider`
10. Create `TenantGuarded` trait and refactor tenant controllers
11. Refactor `CmsController` (user surface) tenant resolution
12. Fix redundant `fresh()` calls in services
13. Simplify `CmsPageService::transitionStatus` enum check
14. Update `ValidatesNavigationMenuItems` for int entity_type
15. Update tests for int-backed enums