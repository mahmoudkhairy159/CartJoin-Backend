# Research — Product Catalog (003)

Resolves all design decisions for the Product module. Each entry follows
Decision / Rationale / Alternatives considered.

## 1. Enum storage strategy

**Decision**: All enum columns stored as `unsignedTinyInteger` with int-backed
PHP `enum` classes (`ProductType`, `ProductStatus`, `WeightUnit`,
`AttributeType`), mirroring `Modules\ContactMessage\App\Enums\ContactMessageStatus`.

**Rationale**: User explicitly mandated this. It matches the existing project
convention (ContactMessageStatus) and avoids MySQL native ENUM's painful
alter-table workflow. The existing `create_products_table` migration uses
native string ENUM columns and will be **rewritten in place** (no production
data exists).

**Alternatives rejected**:
- Keep native string ENUM + string-backed PHP enums — contradicts the user's
  directive and project convention.
- Add an `alter` migration instead of rewriting — leaves a confusing dead
  migration in history for a never-deployed schema; rewriting is cleaner.

## 2. Variant ownership

**Decision**: Variants, attribute groups, attributes, attribute values, and
media all live in `Modules/Product`. The separate `Modules/ProductVariant`
module is intentionally untouched (treated as a duplicate scaffold).

**Rationale**: `documentation/modules/product.md` documents
`ProductVariantServiceInterface`, `ProductMediaServiceInterface`, and the
`product_variant_attributes` pivot as part of the Product module. The user
confirmed Product owns everything variant-related.

**Alternatives rejected**:
- Split variants into `Modules/ProductVariant` — fragments the catalog,
  contradicts the module doc, and creates circular dependencies between
  Product and ProductVariant.

## 3. SKU & slug uniqueness enforcement

**Decision**: Database `UNIQUE(tenant_id, sku)` and `UNIQUE(tenant_id, slug)`
on `products`, plus service-layer auto-suffixing for slug collisions
(`red-shoes`, `red-shoes-2`) and a descriptive validation error for SKU
collisions (REQ-003-011, REQ-003-012).

**Rationale**: Spec demands per-tenant uniqueness, never global. DB constraint
is the last line of defense; friendly auto-suffixing for slugs and a clear
error for SKUs is the UX the spec acceptance criteria describe.

**Alternatives rejected**:
- Enforce only at the service layer — race conditions possible; DB UNIQUE is
  authoritative.

## 4. Vendor approval flow

**Decision**: Vendor surface has `submitForReview()` which sets
`status = UNDER_REVIEW`. Vendor cannot directly set `status = ACTIVE`. Tenant
admin uses `publish()` to move `UNDER_REVIEW → ACTIVE` (or `DRAFT → ACTIVE`).
The tenant's auto-publish setting is out of scope for this phase — vendor
submissions always go through `UNDER_REVIEW` for now (spec assumption:
auto-publish disabled by default).

**Rationale**: REQ-018 + spec assumption "auto-publish is disabled by default
for new tenant-vendor relationships".

**Alternatives rejected**:
- Read a tenant settings flag to decide auto-publish — depends on a Settings
  module field that may not exist yet; deferred.

## 5. Default variant for simple products

**Decision**: `ProductObserver::created()` auto-creates one
`ProductVariant` row when `type == SIMPLE`, with the product's `sku` copied
to the variant and `price = 0` (admin fills it in). Without this, the
publishability rule "at least one active variant with price > 0" can never
be satisfied for a simple product.

**Rationale**: product.md Observers section explicitly calls this out; spec
REQ-017 requires a variant with price > 0 for storefront visibility.

## 6. Publishability rule

**Decision**: A `Product` is storefront-visible iff
`status == ACTIVE && published_at != null && published_at <= now() &&
exists(variants where is_active && price > 0)`. Encoded as a
`scopePublished($q)` on the model and reused by the User-surface controller.

**Rationale**: product.md "Product Publishability Rules" + REQ-017.

## 7. Storefront public access

**Decision**: User-surface routes use `auth:user-api` (consistent with the
Category module's user surface). True guest/public access is a separate
follow-up.

**Rationale**: matches the existing convention; avoids introducing a new
guest middleware story in this phase.

## 8. Price resolution

**Decision**: The User-surface product detail endpoint delegates price
resolution to a `FlashSalePriceResolver` if the FlashSale module exposes one;
otherwise it falls back to the variant's regular `price`. Client-submitted
prices are never trusted (REQ-022).

**Rationale**: Spec REQ-021/022 mandates server-side resolution. The resolver
itself belongs to the FlashSale module; we only consume it.

## 9. Import duplicate-SKU behavior

**Decision**: Importing a row whose SKU already exists in the tenant
**replaces** the existing product record (spec Edge Case). Wrapped in a
transaction; replaces within the same job chunk.

**Rationale**: spec Edge Case: "Importing a product with a duplicate SKU
replaces the existing product record rather than creating a duplicate."

## 10. Migration of attribute sub-tables

**Decision**: The existing attribute_group_translations /
attribute_translations / attribute_value_translations migrations imply these
entities are translatable. However the current `Attribute`,
`AttributeGroup`, `AttributeValue` models are NOT marked `Translatable` and
have plain `name`/`label`/`value` columns. For this phase we follow the
**models as written** (non-translatable plain varchar names) and remove the
stray translation migrations' effect by NOT making the models translatable.
The translations migrations will be deleted since they reference columns
(`name`, `label`, etc.) the rewritten parent tables do have — they will be
kept only if they are valid; otherwise dropped. (Resolved in implementation:
keep parent tables with `name`/`label`/`value`; delete the three
`*_translations` migrations for attributes since the models are not
translatable.)

**Rationale**: The current models are non-translatable; adding full
translation support for attributes is a Phase 15 (i18n) concern, not Phase 1.
