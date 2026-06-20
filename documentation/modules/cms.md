# CMS Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Storefront\App\CMS`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `tenant-api.php`, `public-api.php`
**Priority**: P1 - storefront content and compliance pages

## Responsibility

Manages tenant storefront content: pages, menus, landing sections, announcement bars, policies, SEO metadata, and localized content blocks. CMS is tenant-owned and must not leak drafts between tenants.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CmsPage` | `cms_pages` | `tenant_id`, `slug`, `status`, `published_at`, `sort_order` |
| `CmsPageTranslation` | `cms_page_translations` | `cms_page_id`, `locale`, `title`, `slug`, `content`, `meta_title`, `meta_description` |
| `NavigationMenu` | `navigation_menus` | `tenant_id`, `location`, `is_active` |
| `NavigationMenuTranslation` | `navigation_menu_translations` | `navigation_menu_id`, `locale`, `name`, `slug` |
| `NavigationMenuItem` | `navigation_menu_items` | `navigation_menu_id`, `parent_id`, `label`, `url`, `entity_type`, `entity_id`, `sort_order`, `target`, `is_active` |
| `ContentBlock` | `content_blocks` | `tenant_id`, `key`, `type`, `is_active` |
| `ContentBlockTranslation` | `content_block_translations` | `content_block_id`, `locale`, `content` |
| `CmsPageMedia` | `cms_page_media` | `cms_page_id`, `disk`, `path`, `file_name`, `mime_type`, `size`, `alt_text`, `sort_order` |

## Database Tables

### `cms_pages`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `slug` | varchar | — |
| `status` | enum(draft, published, archived) | default `draft` |
| `published_at` | timestamp | nullable |
| `sort_order` | integer | default `0` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, slug)`. Indexes: `INDEX(tenant_id, status)`

---

### `cms_page_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `cms_page_id` | bigint unsigned | FK → cms_pages, cascade |
| `locale` | varchar(10) | index |
| `title` | varchar | — |
| `slug` | varchar | index |
| `content` | longtext | nullable |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |

Unique: `(cms_page_id, locale, slug)`

---

### `navigation_menus`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `location` | varchar | — |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, location)`. Indexes: `INDEX(tenant_id)`

---

### `navigation_menu_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `navigation_menu_id` | bigint unsigned | FK → navigation_menus, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `slug` | varchar | index |

Unique: `(navigation_menu_id, locale, slug)`

---

### `navigation_menu_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `navigation_menu_id` | bigint unsigned | FK → navigation_menus, cascade |
| `parent_id` | bigint unsigned | nullable |
| `label` | varchar | — |
| `url` | varchar | nullable |
| `entity_type` | varchar | nullable |
| `entity_id` | bigint unsigned | nullable |
| `sort_order` | integer | default `0` |
| `target` | varchar | default `_self` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(navigation_menu_id)`

---

### `content_blocks`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `key` | varchar | — |
| `type` | varchar | default `html` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, key)`. Indexes: `INDEX(tenant_id)`

---

### `content_block_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `content_block_id` | bigint unsigned | FK → content_blocks, cascade |
| `locale` | varchar(10) | index |
| `content` | longtext | nullable |

Unique: `(content_block_id, locale)`

---

### `cms_page_media`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `cms_page_id` | bigint unsigned | FK → cms_pages, cascade |
| `disk` | varchar | default `s3` |
| `path` | varchar | — |
| `file_name` | varchar | nullable |
| `mime_type` | varchar | nullable |
| `size` | bigint unsigned | default `0` |
| `alt_text` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(cms_page_id)`

---

## Rules

- Public routes return only published content for the resolved tenant.
- Draft preview requires tenant-admin authentication and tenant ownership.
- Slugs are tenant-scoped and locale-aware.
- Platform admins can moderate illegal content but do not own tenant CMS data.

## TODOs

- [ ] Add revision history for pages and menus.
- [ ] Add page builder block schema validation.
- [ ] Add legal policy templates per tenant and locale.
