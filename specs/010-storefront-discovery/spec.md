# Storefront & Discovery

> **Status**: Draft
> **Phase**: 7
> **Feature ID**: 010

## Overview

This feature makes each tenant's storefront discoverable and navigable. It covers SEO tools (auto-generated XML sitemaps, configurable robots.txt, 301/302 redirect management, and JSON-LD structured data in API responses), a Storefront CMS for static pages and navigation menus with announcement bar and maintenance mode, and full-text product and category search with tenant-scoped indexes and real-time synchronization whenever products change.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Monitor SEO across tenants and manage platform-level redirects |
| Tenant Admin | auth:tenant-admin | Configure SEO settings, manage CMS pages, menus, and search behavior |
| Customer | auth:api | Use search to find products; receive accurate meta information |
| Public Visitor | none | Discover products via search engines and navigate the storefront |

## User Stories

- As a **Tenant Admin**, I want my storefront to have an auto-generated sitemap so that search engines can index all my products and categories.
- As a **Tenant Admin**, I want to create 301 redirects when I change a product URL so that customers and search engines are sent to the correct new URL.
- As a **Tenant Admin**, I want to write custom content for my "About Us" page so that my store has its own identity.
- As a **Tenant Admin**, I want to configure my header navigation menu so that customers can find main sections of my store easily.
- As a **Customer**, I want to search for products by keyword so that I can find what I want without browsing through categories.
- As a **Public Visitor**, I want search engine results for a product to include its price and availability so that I know key details before clicking.

## Functional Requirements

### XML Sitemaps

**REQ-010-001**: The system automatically generates an XML sitemap for each tenant containing all active products, published categories, active brands, and published CMS pages.
- Acceptance: Visiting `/sitemap.xml` on any tenant's domain returns a valid XML sitemap containing URLs for the tenant's active products, not products from other tenants.

**REQ-010-002**: Sitemaps are regenerated automatically on a nightly schedule. Tenant Admins can also trigger a manual regeneration at any time.
- Acceptance: A Tenant Admin publishes 50 new products and clicks "Regenerate Sitemap"; the next sitemap download includes the newly published products.

**REQ-010-003**: Products marked as "noindex" (via SEO settings) are excluded from the sitemap.
- Acceptance: A product with the noindex flag set does not appear in the sitemap even if it is active and published.

### Robots.txt

**REQ-010-004**: Each tenant has a configurable robots.txt served at `/robots.txt` on their domain. A sensible default is provided that blocks API paths and includes the sitemap URL.
- Acceptance: Visiting `/robots.txt` on Tenant A's domain returns Tenant A's configuration; visiting Tenant B's domain returns Tenant B's configuration.

**REQ-010-005**: Tenant Admins can edit their robots.txt content through their settings panel.
- Acceptance: A Tenant Admin replaces the default robots.txt content; the next request to `/robots.txt` on their domain returns the custom content.

### SEO Redirects

**REQ-010-006**: Tenant Admins can create 301 (permanent) and 302 (temporary) redirects mapping an old URL path to a new destination.
- Acceptance: A Tenant Admin creates a redirect from `/old-shoes` to `/shoes-collection`; a visitor accessing `/old-shoes` is immediately redirected to `/shoes-collection` with the correct HTTP redirect status code.

**REQ-010-007**: Each redirect tracks how many times it has been triggered, allowing Tenant Admins to identify high-traffic redirects that may need permanent resolution.
- Acceptance: After one week, a Tenant Admin can see that the `/old-shoes` redirect has been triggered 342 times.

**REQ-010-008**: Redirects are evaluated on every public storefront request before any other route handling. The first matching redirect is applied.
- Acceptance: A visitor accessing an old product URL is redirected to the new URL without seeing a 404 error page.

### JSON-LD Structured Data

**REQ-010-009**: Product detail API responses include JSON-LD structured data containing product name, image, description, price, availability, and aggregate review rating.
- Acceptance: A search engine crawling a product page sees structured data in the API response that allows it to display a rich snippet including the product's price and star rating in search results.

**REQ-010-010**: Category pages include breadcrumb structured data in the API response.
- Acceptance: A search engine crawling a category page sees breadcrumb markup enabling "Home > Fashion > Shoes" to appear in search results.

### CMS Static Pages

**REQ-010-011**: Tenant Admins can create, edit, publish, and delete custom content pages with a unique slug, a template selection, and translated content for all active locales.
- Acceptance: A Tenant Admin creates an "About Us" page with the slug `about`; visiting `/about` on the storefront returns the published page content.

**REQ-010-012**: Unpublished (draft) pages are not accessible to public visitors. Authenticated Tenant Admins can preview draft content.
- Acceptance: A draft page with slug `secret-sale` returns a 404 to public visitors; a Tenant Admin accessing the preview URL sees the draft content.

**REQ-010-013**: On tenant provisioning, a set of default pages (Terms of Service, Privacy Policy, Contact) is automatically created in draft status for the Tenant Admin to complete.
- Acceptance: A new tenant's admin panel shows three draft pages pre-created with placeholder content, ready for the Tenant Admin to fill in.

### Navigation Menus

**REQ-010-014**: Tenant Admins can create named navigation menus (such as "Main Menu" and "Footer Menu") containing items with labels, target URLs, and optional nested sub-items.
- Acceptance: A "Main Menu" with five items is returned by the public menu API in the correct sort order; a nested "Women's" item correctly includes its three sub-items.

**REQ-010-015**: Menu items can be individually activated or deactivated without deleting them.
- Acceptance: A Tenant Admin deactivates a seasonal menu item; it stops appearing in the public menu response without being deleted.

### Storefront Settings

**REQ-010-016**: Tenant Admins can configure an announcement bar with custom text, a link, and background/text colors that appears on all storefront pages.
- Acceptance: A Tenant Admin enables the announcement bar with the text "Free shipping this weekend!"; all public storefront responses include the announcement bar data.

**REQ-010-017**: Tenant Admins can enable maintenance mode for their storefront, which causes all public API routes to return a 503 response with a configurable maintenance message. Admin access remains unaffected.
- Acceptance: A Tenant Admin enables maintenance mode; a public visitor accessing any storefront endpoint receives a "We'll be right back" message. The Tenant Admin can still log in and view their dashboard.

### Full-Text Search

**REQ-010-018**: Customers and public visitors can search for products using keywords. Search results are full-text, matching across product name, description, and variant attributes.
- Acceptance: Searching for "running shoes" returns products with those words in their name or description; searching for a specific SKU returns the exact matching variant.

**REQ-010-019**: Search results are strictly scoped to the current tenant's active, published, and in-stock (or backorder-allowed) products. No products from other tenants appear in any search result.
- Acceptance: A search for a product name that exists on two different tenants returns only the current tenant's matching products.

**REQ-010-020**: Search results support faceted filtering by category, brand, price range, attribute values (such as color and size), and in-stock status.
- Acceptance: A customer searching "shoes" and filtering by "Color: Red" and "Size: 42" receives only red shoes in size 42 from the current tenant's catalog.

**REQ-010-021**: The search index for each product is updated automatically within a short window whenever a product's status, price, or stock availability changes.
- Acceptance: A Tenant Admin publishes a product; it appears in search results within 60 seconds. A product that goes out of stock is no longer returned as an in-stock result within 60 seconds.

**REQ-010-022**: The search API returns facet distribution data alongside results, showing how many products match each filter option.
- Acceptance: A search for "shoes" returns 120 results and shows "Color: Red (40), Blue (30), Black (50)" as facet counts that update as filters are applied.

**REQ-010-023**: Auto-complete suggestions are available for search inputs, returning the top matching product names and category names for the typed prefix.
- Acceptance: A customer typing "sho" in the search box sees a dropdown of up to five suggestions including "Shoes," "Short Sleeve Shirts," and "Shorts."

## Success Criteria

- A sitemap generated for a tenant contains only that tenant's products and no items from other tenants.
- A redirect is applied within one request to a URL registered in the redirect table; no 404 is served.
- A product published on the storefront appears in search results within 60 seconds.
- A product taken out of stock no longer appears in search results filtered by "in stock" within 60 seconds.
- JSON-LD structured data in a product detail response conforms to the standard schema so that a validation tool reports no errors.

## Tenant Isolation Rules

- XML sitemaps, robots.txt, redirects, CMS pages, and menus are fully scoped to the tenant. Each tenant's public endpoints return only their own content.
- Search indexes are maintained per tenant; a query on one tenant's search endpoint cannot return products from another tenant.
- Vendor products are indexed and returned in search results only when the vendor is approved on the current tenant.
- Platform Admin can view SEO configuration across all tenants but cannot view one tenant's storefront content through another tenant's API endpoint.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| SeoRedirect | A URL path mapping (old → new) with redirect type | Yes |
| SeoSettings | Per-tenant SEO configuration (robots.txt, sitemap settings, analytics IDs) | Yes |
| SeoMetaOverride | Manual metadata override for a specific product, category, or page | Yes |
| StorefrontPage | A custom content page with slug and translations | Yes |
| StorefrontMenu | A named navigation menu | Yes |
| StorefrontMenuItem | An item in a navigation menu | Yes |
| StorefrontSettings | Announcement bar, maintenance mode, social links, branding | Yes |
| SearchIndex | Per-tenant full-text search index (product and category data) | Yes (per-tenant index) |

## Edge Cases

- When maintenance mode is enabled, webhooks (payment, shipping) continue to be accepted since they are not public storefront routes.
- A redirect to a URL that is itself a redirect (redirect chain) is followed up to a maximum depth to prevent infinite loops.
- A search query with only stop words (very common words that carry no search meaning) returns popular products rather than an empty result set.
- A product deleted from the catalog is removed from the search index within 60 seconds; a visitor who had previously loaded search results containing it and attempts to view it receives a 404.

## Assumptions

- Sitemaps are generated nightly at 02:30 in the tenant's configured timezone.
- Search index synchronization is triggered by product changes via observer events; real-time synchronization with a maximum 60-second lag is the target.
- The search engine is a dedicated search system separate from the primary database; initial results fall back to database search if the dedicated search service is unavailable.
- Announcement bar, social links, and storefront branding settings are stored in the `storefront_settings` record seeded at tenant provisioning.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (products and categories are indexed and sitemapped), 005-promotions-content (CMS pages and menus for storefront)
- **Enables**: 011-reporting-analytics (search query analytics), 014-advanced-products (search must respect pre-order and backorder availability)

## Out of Scope

- AI-powered search ranking and personalization
- Search analytics and zero-result query reporting (Phase 2 extension)
- Hreflang tags for multi-locale SEO (Phase 12 multi-currency/i18n)
- Open Graph and Twitter Card metadata (noted but deferred to a later SEO enhancement phase)
