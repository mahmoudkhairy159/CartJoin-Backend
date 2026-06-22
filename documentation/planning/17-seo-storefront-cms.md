# 17 — SEO, Storefront & CMS

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Part A: SEO Module

### Module: `SEO`
**Namespace**: `Modules\SEO`
**Dependencies**: Core, Tenant, Product, Category, Brand, Storefront

### Why SEO Is a Module, Not Just Fields

Every module already has `meta_title` and `meta_description` on its translatable
models. But production SEO needs more:
- Automated XML sitemap generation (auto-regenerated nightly)
- Robots.txt per tenant
- 301/302 redirect management for moved or deleted URLs
- Canonical URL enforcement
- JSON-LD structured data injection
- Open Graph / Twitter Card tags
- Breadcrumb schema
- Hreflang tags for multi-locale

### Data Model

```
seo_redirects
  id, tenant_id,
  from_path (varchar)         -- e.g. /old-product
  to_path (varchar)           -- e.g. /new-product or full URL
  type (301|302)
  is_active (unsignedTinyInteger, default 1)
  hit_count (int, default 0)
  created_at, updated_at
  UNIQUE(tenant_id, from_path)
  INDEX(tenant_id, from_path)

seo_settings (extend tenant_settings or dedicated model)
  tenant_id,
  robots_txt_custom (text, nullable)
  google_analytics_id (varchar, nullable)
  google_tag_manager_id (varchar, nullable)
  facebook_pixel_id (varchar, nullable)
  noindex_out_of_stock_products (unsignedTinyInteger, default 0)
  sitemap_include_products (unsignedTinyInteger, default 1)
  sitemap_include_categories (unsignedTinyInteger, default 1)
  sitemap_include_pages (unsignedTinyInteger, default 1)
  sitemap_change_frequency (daily|weekly|monthly)
  sitemap_last_generated_at

seo_meta_overrides (per-URL manual override beyond model defaults)
  id, tenant_id, entity_type (product|category|page), entity_id
  title (varchar, nullable)
  description (text, nullable)
  keywords (varchar, nullable)
  og_image (varchar, nullable)
  canonical_url (varchar, nullable)
  noindex (unsignedTinyInteger, default 0)
  created_at, updated_at
```

### XML Sitemap Generation

`GenerateSitemapJob` runs nightly (02:30):
```
→ Collect: products (active), categories (active), pages (published), brands
→ Apply per-URL seo_meta_overrides noindex flag
→ Build sitemap XML grouped by type (sitemap index → product.xml, category.xml)
→ Store to disk/S3: /sitemaps/{tenant_slug}/sitemap.xml
→ Ping Google/Bing search console API (optional)
```

Public sitemap URL: `GET /sitemap.xml` (resolved per tenant)

### Robots.txt Endpoint

`GET /robots.txt` returns the tenant's custom robots.txt or a sensible default:
```
User-agent: *
Disallow: /api/
Disallow: /admin/
Sitemap: https://{domain}/sitemap.xml
```

### Redirects Middleware

`HandleSeoRedirectsMiddleware` runs on every public request:
```php
$redirect = SeoRedirect::where('tenant_id', tenant('id'))
    ->where('from_path', $request->path())
    ->where('is_active', true)
    ->first();

if ($redirect) {
    SeoRedirect::incrementHitCount($redirect->id);
    return redirect($redirect->to_path, $redirect->type);
}
```

### JSON-LD Structured Data (Server-Side)

`SeoStructuredDataService::forProduct(Product $product)` returns JSON-LD:
```json
{
  "@context": "https://schema.org/",
  "@type": "Product",
  "name": "...",
  "image": "...",
  "description": "...",
  "offers": { "@type": "Offer", "price": "...", "availability": "..." },
  "aggregateRating": { "@type": "AggregateRating", "ratingValue": "4.5", "reviewCount": "120" }
}
```

This is injected into the API response via a `seo` key on product detail resources.

### API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/seo/redirects
PUT|DELETE       /api/tenant/seo/redirects/{redirect}
GET|PUT          /api/tenant/seo/settings
GET              /api/tenant/seo/meta/{entity_type}/{entity_id}
PUT              /api/tenant/seo/meta/{entity_type}/{entity_id}
POST             /api/tenant/seo/sitemap/regenerate   (manual trigger)

// Public
GET              /sitemap.xml
GET              /sitemap-products.xml
GET              /sitemap-categories.xml
GET              /robots.txt
```

---

## Part B: Storefront / CMS Module

### Module: `Storefront`
**Namespace**: `Modules\Storefront`
**Dependencies**: Core, Tenant

### Why

Every store needs custom pages (About Us, Terms, Privacy, Contact), navigation
menus, announcement bars, and other non-product content that isn't covered by
FAQs or Banners.

### Data Model

```
storefront_pages
  id, tenant_id,
  slug (varchar, unique per tenant)
  template (blank|about|contact|terms|policy)
  sort_order, is_published (unsignedTinyInteger, default 0)
  created_by_id, created_by_type
  created_at, updated_at
  UNIQUE(tenant_id, slug)
  INDEX(tenant_id, is_published)

storefront_page_translations
  id, page_id, locale,
  title, content (longtext — HTML/Markdown/Blocks)
  meta_title, meta_description

storefront_menus
  id, tenant_id, handle (varchar)  -- 'main-menu', 'footer-menu'
  name (varchar)
  created_at, updated_at
  UNIQUE(tenant_id, handle)

storefront_menu_items
  id, menu_id, parent_id (nullable, self-ref)
  label (varchar), url (varchar), target (_self|_blank)
  sort_order, is_active (unsignedTinyInteger, default 1)

storefront_settings
  tenant_id,
  announcement_bar_enabled (unsignedTinyInteger, default 0)
  announcement_bar_text (varchar, nullable)
  announcement_bar_url (varchar, nullable)
  announcement_bar_bg_color, announcement_bar_text_color
  maintenance_mode (unsignedTinyInteger, default 0)
  maintenance_message (text, nullable)
  cookie_consent_enabled (unsignedTinyInteger, default 0)
  cookie_consent_text (text, nullable)
  footer_copyright_text (varchar)
  social_links (json)               -- { instagram: url, facebook: url, ... }
  custom_css (text, nullable)       -- tenant CSS injection
  custom_js (text, nullable)        -- tenant JS injection (tenant-verified only)
  favicon, logo, og_default_image
  created_at, updated_at
```

### Maintenance Mode

When `storefront_settings.maintenance_mode = true`:
- All public API routes return `503` with `maintenance_message`
- Tenant admin API remains accessible
- Platform admin API always accessible

`MaintenanceModeMiddleware` applied to all unauthenticated storefront routes in `user-api.php`.

### API Endpoints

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

// Public (storefront)
GET              /api/user/pages/{slug}
GET              /api/user/menus/{handle}
GET              /api/user/storefront/settings   (announcement bar, social links)
```

### ACL Keys
```
storefront.pages.manage
storefront.menus.manage
storefront.settings.manage
```
