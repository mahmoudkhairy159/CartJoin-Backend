# Storefront Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Storefront`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P1 — needed for custom pages (Terms, Privacy, About) from launch

## Responsibility

Provides CMS capabilities for tenant storefronts: custom static pages,
navigation menus (header/footer), storefront-wide settings (announcement bar,
maintenance mode, social links), and global display configuration.
This module is the backend for what headless frontends render as non-catalog pages.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `StorefrontPage` | `storefront_pages` | `tenant_id`, `slug`, `template` (blank\|about\|contact\|terms\|policy), `sort_order`, `is_published` |
| `StorefrontPageTranslation` | `storefront_page_translations` | `page_id`, `locale`, `title`, `content` (longtext), `meta_title`, `meta_description` |
| `StorefrontMenu` | `storefront_menus` | `tenant_id`, `handle` (main-menu\|footer-menu\|mobile-menu), `name` |
| `StorefrontMenuItem` | `storefront_menu_items` | `menu_id`, `parent_id`, `label`, `url`, `target` (_self\|_blank), `sort_order`, `is_active` |
| `StorefrontSetting` | `storefront_settings` | `tenant_id`, `announcement_bar_enabled`, `announcement_bar_text`, `announcement_bar_url`, `maintenance_mode`, `maintenance_message`, `cookie_consent_enabled`, `footer_copyright_text`, `social_links` (json), `custom_css`, `favicon`, `logo`, `og_default_image` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `StorefrontServiceInterface` | `StorefrontService` |

## Maintenance Mode

When `storefront_settings.maintenance_mode = true`:
- `MaintenanceModeMiddleware` on all `public-api.php` routes returns 503
- Tenant admin API remains accessible
- Platform admin always accessible

## ACL Permission Keys (`config/acl.php`)

```
storefront.pages.manage
storefront.menus.manage
storefront.settings.manage
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/storefront/pages
GET|PUT|DELETE   /api/tenant/storefront/pages/{page}
GET|PUT          /api/tenant/storefront/settings
GET|POST         /api/tenant/storefront/menus
GET|PUT|DELETE   /api/tenant/storefront/menus/{menu}
POST             /api/tenant/storefront/menus/{menu}/items
PUT|DELETE       /api/tenant/storefront/menus/{menu}/items/{item}
PUT              /api/tenant/storefront/menus/{menu}/items/reorder

// Public (storefront, no auth)
GET              /api/public/pages/{slug}
GET              /api/public/menus/{handle}
GET              /api/public/storefront/settings
```

## Pre-seeded Page Templates for New Tenants

On tenant provisioning, seed default pages:
- `about` — About Us (empty content)
- `terms` — Terms & Conditions (empty content)
- `privacy` — Privacy Policy (empty content)
- `contact` — Contact page pointing to contact form

Tenant admin fills in the content.

## Dependencies

`Core`, `Tenant`
