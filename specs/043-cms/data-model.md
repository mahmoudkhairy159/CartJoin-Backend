# Phase 1 Data Model: Cms Module — Implementation

## Schema Change

None expected — verify during implementation whether `cms_pages.status` (draft/published/archived) already exists in the migration; if missing, a small additive migration is needed, but the existing scaffold's schema is presumed to already match `documentation/modules/cms.md`.

## Existing Entities (already migrated)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| CmsPage | `cms_pages` | `tenant_id`, `status` (draft/published/archived) | Yes |
| CmsPageTranslation | `cms_page_translations` | `cms_page_id`, `locale`, `title`, `slug`, `content`, `meta_title`, `meta_description` | Indirectly |
| CmsPageMedia | `cms_page_media` | `cms_page_id` | Indirectly |
| ContentBlock | `content_blocks` | `tenant_id`, `key` | Yes |
| ContentBlockTranslation | `content_block_translations` | `content_block_id`, `locale`, `content` | Indirectly |
| NavigationMenu | `navigation_menus` | `tenant_id`, `name` (e.g. "Footer", "Header") | Yes |
| NavigationMenuItem | `navigation_menu_items` | `navigation_menu_id`, `sort_order`, polymorphic link target | Indirectly |
| NavigationMenuTranslation | `navigation_menu_translations` | `navigation_menu_item_id`, `locale`, `label` | Indirectly |

## New Code-Level Components

| Class/Interface | Purpose |
|---|---|
| `CmsPageServiceInterface` / `CmsPageService` | CRUD + lifecycle transitions (draft→published→archived), per-tenant slug uniqueness |
| `CmsPageRepositoryInterface` / `CmsPageRepository` | Extends `BaseRepository`, tenant-scoped queries, published-only filter for public reads |
| `ContentBlockServiceInterface` / `ContentBlockService` | CRUD, key-based lookup |
| `NavigationMenuServiceInterface` / `NavigationMenuService` | CRUD, ordered item management, polymorphic link resolution |
| `CmsPageStatus` enum | `draft` / `published` / `archived`, with standard helper set (verify against existing migration's column type first) |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `User/CmsController.php` | Scaffold stub returning Blade views, `auth:user-api` gated | Real API controller, guard-free, tenant-resolved via domain/subdomain, published-only reads |
| `CmsServiceProvider` | No config registration, no bindings | Registers `acl.php`/`tenant_acl.php`, binds all new interfaces |

## State Transitions

`CmsPage.status`: `draft → published → archived`, with Platform Admin able to force any state to `archived` (moderation) regardless of the owning tenant's current transition. No `published → draft` transition documented as needed (a tenant unpublishing content moves it to `archived`, then can create a new draft if they want to revise and republish).
