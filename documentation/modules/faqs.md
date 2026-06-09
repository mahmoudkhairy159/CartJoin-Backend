# FAQs Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\FAQs`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P2 — build in the promotions & content phase

## Responsibility

Manages tenant-scoped help content: FAQ categories and individual FAQ items
with multilingual translations, publishing controls, and display ordering.
FAQs are surfaced on the storefront to help customers without requiring
support contact.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `FaqCategory` | `faq_categories` | `tenant_id`, `sort_order`, `is_active` |
| `FaqCategoryTranslation` | `faq_category_translations` | `faq_category_id`, `locale`, `name` |
| `Faq` | `faqs` | `tenant_id`, `faq_category_id`, `sort_order`, `is_active` |
| `FaqTranslation` | `faq_translations` | `faq_id`, `locale`, `question`, `answer` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `FaqServiceInterface` | `FaqService` |
| `FaqCategoryServiceInterface` | `FaqCategoryService` |

### Key Service Methods
- `list(array $filters): LengthAwarePaginator` — scoped to tenant, with category filter
- `listPublic(int $tenantId, ?int $categoryId): Collection` — active only, ordered
- `create(array $data): Faq`
- `update(Faq $faq, array $data): Faq`
- `delete(Faq $faq): bool`
- `reorder(array $orderedIds): void`

## ACL Permission Keys (`config/acl.php`)

```
faqs.show
faqs.create
faqs.update
faqs.destroy
faqs.categories.manage
```

## API Endpoints

```
// Admin surface
GET|POST         /api/admin/faqs
GET|PUT|DELETE   /api/admin/faqs/{faq}
GET|POST         /api/admin/faq-categories
GET|PUT|DELETE   /api/admin/faq-categories/{category}

// Tenant admin surface
GET|POST         /api/tenant/faqs
GET|PUT|DELETE   /api/tenant/faqs/{faq}
PUT              /api/tenant/faqs/reorder
GET|POST         /api/tenant/faq-categories
GET|PUT|DELETE   /api/tenant/faq-categories/{category}

// Public surface (storefront)
GET              /api/public/faqs                    (active, current tenant, optionally filtered by category)
GET              /api/public/faqs/{id}
GET              /api/public/faq-categories
```

## Database Notes

- Index: `INDEX(tenant_id, faq_category_id, is_active)`
- `sort_order` drives storefront display sequence within a category
- Translations follow the `astrotomic/laravel-translatable` pattern

## Dependencies

`Core`, `Tenant`
