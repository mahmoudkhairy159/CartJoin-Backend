# FAQs Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\FAQs`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P2 — build in the promotions & content phase

## Responsibility

Manages tenant-scoped help content: FAQ categories and individual FAQ items
with multilingual translations, publishing controls, and display ordering.
FAQs are surfaced on the storefront to help Users without requiring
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

## Database Tables

### `faq_categories`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `faq_category_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `faq_category_id` | bigint unsigned | FK → faq_categories, cascade |
| `locale` | varchar(10) | indexed |
| `name` | varchar | — |
| `slug` | varchar | indexed |

Unique: `(faq_category_id, locale, slug)`

---

### `faqs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `faq_category_id` | bigint unsigned | nullable; FK → faq_categories, set null |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, faq_category_id, is_active)`

---

### `faq_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `faq_id` | bigint unsigned | FK → faqs, cascade |
| `locale` | varchar(10) | indexed |
| `question` | text | — |
| `answer` | longtext | — |

Unique: `(faq_id, locale)`

---

## Dependencies

`Core`, `Tenant`
