# Search Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Search`
**Guards**: public, `auth:api`, `auth:tenant-admin`
**Route files**: `public-api.php`, `api.php`, `tenant-api.php`
**Priority**: P1 - product discovery

## Responsibility

Manages full-text search indexing, faceted filters, autocomplete, synonyms, typo tolerance, search analytics, and zero-result handling. Search indexes mirror tenant-scoped catalog visibility and vendor approval rules.

## Indexes

| Index | Documents |
|---|---|
| `products_{tenant_id}` | active products and variants visible for one tenant |
| `categories_{tenant_id}` | active category navigation and aliases |
| `cms_{tenant_id}` | published CMS pages and FAQs |
| `suggestions_{tenant_id}` | autocomplete terms, brands, categories, popular queries |

## Rules

- Search documents include `tenant_id` and never mix tenant data in a shared query without filters.
- Vendor products are indexed only when the vendor is approved for the tenant.
- Index updates are asynchronous and idempotent.
- Public search returns only published, active, visible catalog items.

## TODOs

- [ ] Choose Scout driver, preferably Meilisearch or OpenSearch for faceting.
- [ ] Add search event tracking for query, result count, click, conversion, and zero result.
- [ ] Add synonym and typo configuration per tenant and locale.
