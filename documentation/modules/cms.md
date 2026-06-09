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
| `CmsPage` | `cms_pages` | `tenant_id`, `slug`, `status`, `template`, `published_at` |
| `CmsPageTranslation` | `cms_page_translations` | `page_id`, `locale`, `title`, `content`, `meta_title`, `meta_description` |
| `NavigationMenu` | `navigation_menus` | `tenant_id`, `key`, `status` |
| `NavigationMenuItem` | `navigation_menu_items` | `tenant_id`, `menu_id`, `parent_id`, `label`, `url`, `sort_order` |
| `ContentBlock` | `content_blocks` | `tenant_id`, `key`, `payload_json`, `status` |

## Rules

- Public routes return only published content for the resolved tenant.
- Draft preview requires tenant-admin authentication and tenant ownership.
- Slugs are tenant-scoped and locale-aware.
- Platform admins can moderate illegal content but do not own tenant CMS data.

## TODOs

- [ ] Add revision history for pages and menus.
- [ ] Add page builder block schema validation.
- [ ] Add legal policy templates per tenant and locale.
