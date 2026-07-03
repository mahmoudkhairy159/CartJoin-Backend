# Data Model — Product Catalog (003)

All enum columns are `unsignedTinyInteger` mapped to int-backed PHP enums
(see `Modules/Product/App/Enums/`). Tenant-owned tables carry
`tenant_id` FK → `tenants cascadeOnDelete`.

## Entities

### Product (`products`)

Tenant-owned sellable item. Simple products have one auto-generated default
variant; variable products have N variants generated from attribute
combinations.

| Field | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| tenant_id | bigint unsigned FK → tenants | cascade |
| vendor_id | bigint unsigned, nullable | soft ref (no FK) — vendor-owned products |
| brand_id | bigint unsigned, nullable | soft ref (no FK) |
| type | unsignedTinyInteger | default 1 (SIMPLE); enum ProductType |
| status | unsignedTinyInteger | default 1 (DRAFT); enum ProductStatus |
| sku | varchar, nullable | UNIQUE with (tenant_id) |
| slug | varchar, nullable | UNIQUE with (tenant_id) |
| image | varchar, nullable | primary image path |
| sort_order | int | default 0 |
| is_featured | unsignedTinyInteger | default 0 |
| weight | decimal(10,3), nullable | |
| weight_unit | unsignedTinyInteger | default 2 (KG); enum WeightUnit |
| width / height / depth | decimal(10,3), nullable | |
| dimension_unit | varchar(10), nullable | |
| tax_class_id | bigint unsigned, nullable | soft ref (no FK) |
| meta_title | varchar, nullable | |
| meta_description | text, nullable | |
| published_at | timestamp, nullable | |
| created_by_id / created_by_type | nullable morph | TracksUserActionsTrait |
| updated_by_id / updated_by_type | nullable morph | |
| created_at / updated_at | timestamp | |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, status)`,
`INDEX(tenant_id, is_featured)`, `INDEX(tenant_id, vendor_id)`,
`UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, slug)`.

Translated attrs (via `product_translations`): `name, slug, description,
short_description, meta_title, meta_description`.

State machine — `ProductStatus`:
```
DRAFT ──publish()──▶ ACTIVE
ACTIVE ──unpublish()──▶ INACTIVE
DRAFT/INACTIVE ──archive()──▶ ARCHIVED
(any) ──submitForReview()──▶ UNDER_REVIEW  (vendor surface)
UNDER_REVIEW ──publish()──▶ ACTIVE          (tenant admin approves)
```

### ProductTranslation (`product_translations`)

| Field | Type |
|---|---|
| id | bigint unsigned PK |
| product_id | bigint unsigned FK → products cascade |
| locale | varchar(10) |
| name | varchar |
| slug | varchar, nullable |
| description | longText, nullable |
| short_description | text, nullable |
| meta_title | varchar, nullable |
| meta_description | text, nullable |

Unique: `(product_id, locale)`.

### ProductVariant (`product_variants`) — NEW

Purchasable configuration of a product. Simple products have exactly one
(default) variant.

| Field | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| product_id | bigint unsigned FK → products cascade | |
| tenant_id | bigint unsigned FK → tenants cascade | denormalized for scoping |
| sku | varchar | UNIQUE with (tenant_id) |
| name | varchar, nullable | label e.g. "Red / M" |
| price | decimal(10,2) | regular price |
| compare_at_price | decimal(10,2), nullable | original/strikethrough |
| cost_price | decimal(10,2), nullable | internal |
| weight | decimal(10,3), nullable | |
| image_id | bigint unsigned, nullable | soft ref → product_images |
| is_active | unsignedTinyInteger | default 1 |
| sort_order | int | default 0 |
| created_at / updated_at | timestamp | |

Indexes: `INDEX(product_id)`, `INDEX(tenant_id)`, `UNIQUE(tenant_id, sku)`.

### ProductVariantAttribute (`product_variant_attributes`) — NEW pivot

Links a variant to the AttributeValue combination that defines it.

| Field | Type |
|---|---|
| variant_id | bigint unsigned FK → product_variants cascade |
| attribute_value_id | bigint unsigned FK → attribute_values cascade |

PK: `(variant_id, attribute_value_id)`.

### ProductImage (`product_images`)

| Field | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| product_id | bigint unsigned FK → products cascade | |
| variant_id | bigint unsigned, nullable | soft ref |
| path | varchar | stored file path (was `image` — renamed) |
| alt_text | varchar, nullable | NEW |
| sort_order | int | default 0 |
| is_primary | unsignedTinyInteger | default 0 |
| created_at / updated_at | timestamp | |

### Product ↔ Category pivot (`product_category`)

| Field | Type |
|---|---|
| product_id | bigint unsigned FK → products cascade |
| category_id | bigint unsigned (soft ref, no FK) |
| is_primary | unsignedTinyInteger default 0 |

PK `(product_id, category_id)`.

### AttributeGroup (`attribute_groups`)

| Field | Type |
|---|---|
| id | bigint unsigned PK |
| tenant_id | bigint unsigned FK → tenants cascade |
| name | varchar |
| sort_order | int default 0 |
| created_at / updated_at | timestamp |

Indexes: `INDEX(tenant_id)`.

### Attribute (`attributes`)

| Field | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| tenant_id | bigint unsigned FK → tenants cascade | NEW |
| attribute_group_id | bigint unsigned FK → attribute_groups set null | nullable |
| name | varchar | NEW |
| type | unsignedTinyInteger default 1 | enum AttributeType |
| is_filterable | unsignedTinyInteger default 0 | |
| is_required | unsignedTinyInteger default 0 | |
| sort_order | int default 0 | |
| created_at / updated_at | timestamp | NEW |

Indexes: `INDEX(tenant_id)`, `INDEX(attribute_group_id)`.

### AttributeValue (`attribute_values`)

| Field | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| attribute_id | bigint unsigned FK → attributes cascade | |
| label | varchar | NEW |
| value | varchar | NEW |
| color_hex | varchar(7), nullable | for type=color |
| sort_order | int default 0 | |

Indexes: `INDEX(attribute_id)`.

## Enums

```php
enum ProductType: int     { case SIMPLE = 1; case VARIABLE = 2; }
enum ProductStatus: int   { case DRAFT = 1; case ACTIVE = 2; case INACTIVE = 3;
                            case ARCHIVED = 4; case UNDER_REVIEW = 5; }
enum WeightUnit: int      { case G = 1; case KG = 2; case LB = 3; }
enum AttributeType: int   { case SELECT = 1; case TEXT = 2; case COLOR = 3;
                            case BOOLEAN = 4; }
```

## Relationships

```
Tenant 1───* Product *───* Category (product_category pivot)
                │ 1
                │
                * ProductVariant *───* AttributeValue (product_variant_attributes pivot)
                │ 1                                       *───1 Attribute *──1 AttributeGroup
                * ProductImage
Product *───1 Brand (soft)
Product *───1 Vendor (soft)
```
