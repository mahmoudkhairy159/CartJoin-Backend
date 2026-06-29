# 03 — Database Schema

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Tenant Isolation Strategy

### Single-Database Approach
All tenant data lives in one shared database. Tenant isolation is enforced
entirely at the application layer using `tenant_id` column filtering.

### Rules
1. Every tenant-owned table MUST have `tenant_id` (FK → `tenants.id`).
2. Every user-owned table MUST have both `tenant_id` AND `user_id`.
3. Vendor-owned records carry `tenant_id` AND `vendor_id`.
4. Global lookup tables (countries, states, cities, colors, tags) intentionally
   omit `tenant_id` — they are shared across all tenants.
5. Unique constraints that could conflict across tenants must be scoped:
   `UNIQUE(tenant_id, slug)`, `UNIQUE(tenant_id, sku)`,
   `UNIQUE(tenant_id, code)`.
6. Global uniqueness applies to: tenant domains, platform coupon codes if the
   platform enforces them, payment idempotency keys.

### Global Tenant Scope
Apply the `BelongsToTenant` trait (from `stancl/tenancy`) on all tenant-owned models. This
trait automatically appends `WHERE tenant_id = {current_tenant_id}` to every
query when a tenant context is active. Platform admin requests bypass tenant
scoping via `withoutTenancy()`.

### Index Strategy
Every tenant-owned table should have:
- `INDEX(tenant_id)` at minimum
- `INDEX(tenant_id, status)` on tables with status filtering
- `INDEX(tenant_id, created_at)` on tables queried by date
- `INDEX(tenant_id, slug)` on publicly-browsed records
- `INDEX(tenant_id, user_id)` on user-owned records
- `INDEX(tenant_id, is_active, published_at)` on catalog tables

---

## Schema Reference

### Foundation Tables (Existing)

#### `tenants`
```
id, code, type, status, email, phone, image,
created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
```

#### `tenant_translations`
```
id, tenant_id, locale, name, slug
```

#### `tenant_settings` (NEW — add to Tenant module)
```
id, tenant_id, key, value, created_at, updated_at
-- OR flat columns:
id, tenant_id,
currency (varchar, default 'USD'),
timezone (varchar, default 'UTC'),
tax_mode (enum: inclusive|exclusive|none),
tax_percentage (decimal),
payment_gateway (varchar),
shipping_origin_country_id (FK countries),
shipping_origin_city_id (FK cities),
logo, favicon,
created_at, updated_at
```

#### `admins`
```
id, name, email, password, image, status,
created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
```

#### `roles` (platform admin roles)
```
id, status, created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
```

#### `role_translations`
```
id, role_id, locale, name
```

#### `admin_role` (pivot)
```
admin_id, role_id
```

#### `users` (end buyers — formerly "Users")
```
id, tenant_id, name, email, phone, password,
status, email_verified_at, phone_verified_at,
image, gender, date_of_birth,
created_at, updated_at
```

#### `user_addresses` (NEW — extend User module)
```
id, tenant_id, user_id,
label (home|work|other),
first_name, last_name, phone,
address_line_1, address_line_2,
city_id (FK cities),
state_id (FK states),
country_id (FK countries),
postal_code,
created_at, updated_at
INDEX(tenant_id, user_id)
```

---

### Catalog Tables

#### `categories`
```
id, tenant_id, parent_id (nullable self-ref),
image, icon, sort_order (int),
is_active (unsignedTinyInteger, default 1),
created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
INDEX(tenant_id, parent_id)
INDEX(tenant_id, is_active)
UNIQUE(tenant_id, slug)  -- via translation table
```

#### `category_translations`
```
id, category_id, locale,
name, slug, meta_title, meta_description,
description
```

#### `category_closures` (closure table for tree queries)
```
ancestor_id, descendant_id, depth (int)
```

#### `brands`
```
id, tenant_id, image, website_url, is_active (unsignedTinyInteger, default 1),
sort_order,
created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
UNIQUE(tenant_id, slug)
INDEX(tenant_id, is_active)
```

#### `brand_translations`
```
id, brand_id, locale, name, slug, description
```

#### `vendors` *(global — no tenant_id)*
```
id, name, slug (unique globally),
email, phone, logo, description, website,
status (active|suspended|inactive),
created_at, updated_at
UNIQUE(slug)
```

#### `vendor_translations`
```
id, vendor_id, locale, name, description
```

#### `vendor_admins` *(dedicated guard table — NOT users)*
```
id, vendor_id,
name, email (unique), password,
status (active|inactive|suspended),
is_owner (unsignedTinyInteger, default 0),
created_at, updated_at
UNIQUE(email)
INDEX(vendor_id, status)
```

#### `vendor_admin_otps`
```
id, vendor_admin_id, otp (hashed), type, expires_at
```

#### `tenant_vendors` *(many-to-many: vendor ↔ tenant)*
```
id, tenant_id, vendor_id,
status (unsignedTinyInteger: 1=pending|2=approved|3=suspended|4=rejected, default 1),
commission_percentage (decimal 5,2),
approved_by_id (FK tenant_admins, nullable),
approved_at (nullable),
notes (text, nullable),
created_at, updated_at
UNIQUE(tenant_id, vendor_id)
INDEX(tenant_id, status)
INDEX(vendor_id, status)
```
> *Implemented:* `status` is cast on the `TenantVendor` model to the int-backed
> `TenantVendorStatus` enum; legal transitions are state-machine-guarded (422 on illegal
> edges). Composite `UNIQUE(tenant_id, vendor_id)` double-onboarding → 422.

#### `vendor_roles`
```
id, vendor_id, name, created_at, updated_at
```

#### `vendor_role_admin` *(pivot)*
```
vendor_admin_id, vendor_role_id
```

#### `vendor_documents`
```
id, vendor_id, type (validated against VendorDocumentType enum),
path (relative path under the vendor-documents disk),
status (enum pending|approved|rejected, default pending, admin-only),
created_at, updated_at
INDEX(vendor_id)
```
> *Implemented:* model appends a `url` accessor and a `vendor()` relation. Vendor-portal
> uploads force `vendor_id` from auth and cannot set `status` (defaults `pending`).

#### `vendor_payout_accounts` *(per vendor per tenant)*
```
id, vendor_id, tenant_id,
provider (stripe_connect|bank_transfer|etc),
external_account_reference (masked in lists, full on single show),
is_verified (unsignedTinyInteger, default 0, cast to boolean, admin-only),
created_at, updated_at
UNIQUE(vendor_id, tenant_id)
INDEX(tenant_id)
```
> *Implemented:* duplicate `(vendor_id, tenant_id)` returns 422 (`duplicate-account`),
> including under a validation/insert race. Tenant surface always masks the reference.

#### `products`
```
id, tenant_id, vendor_id (nullable), brand_id (nullable),
type (simple|variable),
status (draft|active|inactive|archived),
sku (varchar, nullable — used if type=simple),
slug (varchar),
image (main featured image path),
sort_order, is_featured (unsignedTinyInteger, default 0),
weight (decimal), weight_unit (g|kg|lb),
width, height, depth, dimension_unit,
tax_class (none|standard|reduced),
published_at (nullable timestamp),
meta_title, meta_description,
created_by_id, created_by_type,
updated_by_id, updated_by_type,
created_at, updated_at
UNIQUE(tenant_id, slug)
INDEX(tenant_id, status, published_at)
INDEX(tenant_id, vendor_id)
INDEX(tenant_id, brand_id)
INDEX(tenant_id, is_featured)
```

#### `product_translations`
```
id, product_id, locale,
name, slug, description, short_description,
meta_title, meta_description
```

#### `product_category` (pivot)
```
product_id, category_id, is_primary (unsignedTinyInteger, default 0)
INDEX(category_id), INDEX(product_id)
```

#### `product_images`
```
id, product_id, variant_id (nullable),
path, alt_text, sort_order, is_primary (unsignedTinyInteger, default 0),
created_at, updated_at
INDEX(product_id)
```

#### `attribute_groups`
```
id, tenant_id, name, sort_order, created_at, updated_at
```

#### `attributes`
```
id, tenant_id, attribute_group_id (nullable),
name, type (select|text|color|boolean),
is_filterable (unsignedTinyInteger, default 0), is_required (unsignedTinyInteger, default 0),
sort_order, created_at, updated_at
```

#### `attribute_values`
```
id, attribute_id, label, value, color_hex (nullable), sort_order
```

#### `product_variants`
```
id, product_id, tenant_id,
sku (varchar, unique per tenant),
name (varchar, e.g. "Red / XL"),
price (decimal),
compare_at_price (decimal, nullable),
cost_price (decimal, nullable),
weight (decimal, nullable),
image_id (FK product_images, nullable),
is_active (unsignedTinyInteger, default 1),
sort_order,
created_at, updated_at
UNIQUE(tenant_id, sku)
INDEX(product_id)
INDEX(tenant_id, is_active)
```

#### `product_variant_attributes` (pivot: variant ↔ attribute_value)
```
variant_id, attribute_value_id
```

#### `product_prices` (optional — use if complex pricing tiers needed)
```
id, variant_id, tenant_id,
type (regular|wholesale|member),
price (decimal), min_quantity (int),
start_at, end_at,
created_at, updated_at
```

---

### Promotion Tables

#### `banners`
```
id, tenant_id, title, subtitle,
image, mobile_image (nullable),
link_url, link_target,
placement (homepage_hero|category_top|sidebar|popup),
sort_order, is_active (unsignedTinyInteger, default 1),
starts_at, ends_at,
created_by_id, created_by_type,
created_at, updated_at
INDEX(tenant_id, placement, is_active)
INDEX(tenant_id, starts_at, ends_at)
```

#### `banner_translations`
```
id, banner_id, locale, title, subtitle, cta_text
```

#### `flash_sales`
```
id, tenant_id, name, description,
status (draft|active|ended|cancelled),
starts_at, ends_at,
banner_image (nullable),
created_by_id, created_by_type,
created_at, updated_at
INDEX(tenant_id, status, starts_at, ends_at)
```

#### `flash_sale_products`
```
id, flash_sale_id, tenant_id, variant_id,
sale_price (decimal),
stock_limit (int, nullable),
sold_count (int, default 0),
is_active (unsignedTinyInteger, default 1)
UNIQUE(flash_sale_id, variant_id)
INDEX(tenant_id, flash_sale_id)
```

#### `faqs`
```
id, tenant_id, faq_category_id (nullable),
sort_order, is_active (unsignedTinyInteger, default 1),
created_by_id, created_by_type,
created_at, updated_at
INDEX(tenant_id, faq_category_id, is_active)
```

#### `faq_translations`
```
id, faq_id, locale, question, answer
```

#### `faq_categories`
```
id, tenant_id, sort_order, is_active (unsignedTinyInteger, default 1),
created_at, updated_at
```

#### `faq_category_translations`
```
id, faq_category_id, locale, name
```

#### `contact_messages`
```
id, tenant_id, user_id (nullable),
name, email, phone (nullable), subject, message,
status (new|in_review|replied|closed),
assigned_to_id (FK tenant_admins, nullable),
ip_address (nullable),
created_at, updated_at
INDEX(tenant_id, status)
INDEX(tenant_id, created_at)
```

#### `contact_message_replies`
```
id, contact_message_id, replier_id, replier_type,
body, created_at, updated_at
```

---

### Shopping Tables

#### `wishlists`
```
id, tenant_id, user_id,
created_at, updated_at
UNIQUE(tenant_id, user_id)
```

#### `wishlist_items`
```
id, wishlist_id, tenant_id, variant_id,
added_at (timestamp)
UNIQUE(wishlist_id, variant_id)
INDEX(tenant_id, variant_id)
```

#### `carts`
```
id, tenant_id, user_id ,
coupon_id (nullable),
coupon_code (varchar, nullable),
coupon_discount (decimal, default 0),
currency, subtotal, discount_total,
tax_total, shipping_total, grand_total,
expires_at (timestamp),
created_at, updated_at
INDEX(tenant_id, user_id)
```

#### `cart_items`
```
id, cart_id, tenant_id, variant_id,
quantity (int),
unit_price (decimal),      -- snapshot at add-time
unit_discount (decimal),   -- flash sale or coupon line discount
tax_amount (decimal),
line_total (decimal),
created_at, updated_at
UNIQUE(cart_id, variant_id)
INDEX(tenant_id, variant_id)
```

#### `coupons`
```
id, tenant_id, code (varchar),
name, description,
type (percentage|fixed|free_shipping),
value (decimal),
min_order_amount (decimal, nullable),
max_discount_amount (decimal, nullable),
usage_limit_global (int, nullable),
usage_limit_per_user (int, nullable),
used_count (int, default 0),
is_active (unsignedTinyInteger, default 1),
starts_at, ends_at,
first_order_only (unsignedTinyInteger, default 0),
created_by_id, created_by_type,
created_at, updated_at
UNIQUE(tenant_id, code)
INDEX(tenant_id, is_active, starts_at, ends_at)
```

#### `coupon_products` (pivot — restrict coupon to specific products)
```
coupon_id, product_id
```

#### `coupon_categories` (pivot — restrict coupon to specific categories)
```
coupon_id, category_id
```

#### `coupon_redemptions`
```
id, coupon_id, tenant_id, user_id, order_id (nullable),
discount_amount (decimal),
created_at
INDEX(coupon_id, user_id)
INDEX(tenant_id, order_id)
```

---

### Order Tables

#### `orders`
```
id, tenant_id, user_id (nullable — guest),
order_number (varchar, unique per tenant),
status (pending|confirmed|processing|shipped|delivered|
        cancelled|refund_requested|refunded),
currency,
subtotal (decimal),
discount_total (decimal),
coupon_id (nullable), coupon_code, coupon_discount,
tax_total (decimal),
shipping_total (decimal),
grand_total (decimal),
payment_status (pending|paid|failed|refunded|partial_refund),
shipping_status (pending|processing|shipped|delivered|returned),
notes (text, nullable),
placed_at (timestamp),
created_at, updated_at
UNIQUE(tenant_id, order_number)
INDEX(tenant_id, status, created_at)
INDEX(tenant_id, user_id, created_at)
INDEX(tenant_id, payment_status)
INDEX(tenant_id, shipping_status)
```

#### `order_items`
```
id, order_id, tenant_id, variant_id (nullable — keep ref),
product_id (nullable — keep ref),
-- immutable snapshots:
product_name (varchar),
variant_name (varchar),
sku (varchar),
unit_price (decimal),
unit_discount (decimal),
tax_amount (decimal),
quantity (int),
line_total (decimal),
image_url (varchar, nullable),
created_at, updated_at
INDEX(order_id)
INDEX(tenant_id, variant_id)
```

#### `order_addresses`
```
id, order_id, tenant_id,
type (billing|shipping),
first_name, last_name, phone,
address_line_1, address_line_2,
city, state, country, postal_code,
created_at, updated_at
INDEX(order_id, type)
```

#### `order_status_history`
```
id, order_id, tenant_id,
from_status, to_status,
comment (text, nullable),
changed_by_id, changed_by_type,
created_at
INDEX(order_id)
```

#### `order_notes`
```
id, order_id, tenant_id,
body, is_internal (unsignedTinyInteger, default 1),
created_by_id, created_by_type,
created_at, updated_at
INDEX(order_id)
```

---

### Inventory Tables

#### `inventory_locations`
```
id, tenant_id, name, type (warehouse|store|virtual),
branch_id (nullable FK tenant_branches),
is_active (unsignedTinyInteger, default 1),
created_at, updated_at
INDEX(tenant_id)
```

#### `inventory_balances`
```
id, tenant_id, variant_id, location_id,
on_hand (int, default 0),
reserved (int, default 0),
available (int, computed: on_hand - reserved),
low_stock_threshold (int, nullable),
created_at, updated_at
UNIQUE(tenant_id, variant_id, location_id)
INDEX(tenant_id, variant_id)
```

#### `inventory_reservations`
```
id, tenant_id, variant_id, location_id,
referenceable_type (cart|order), referenceable_id,
quantity (int),
expires_at (timestamp, nullable),
status (active|released|confirmed),
created_at, updated_at
INDEX(tenant_id, variant_id)
INDEX(referenceable_type, referenceable_id)
INDEX(tenant_id, expires_at)
```

#### `inventory_movements`
```
id, tenant_id, variant_id, location_id,
type (in|out|transfer|adjustment),
quantity (int),        -- positive for IN, negative for OUT
reason (varchar),
reference_type (order|adjustment|return|transfer),
reference_id (int, nullable),
created_by_id, created_by_type,
created_at
INDEX(tenant_id, variant_id, created_at)
INDEX(reference_type, reference_id)
```

#### `inventory_adjustments`
```
id, tenant_id, location_id,
reason (varchar),
notes (text, nullable),
status (pending|applied),
created_by_id, created_by_type,
created_at, updated_at
```

#### `inventory_adjustment_items`
```
id, adjustment_id, variant_id,
quantity_before (int),
quantity_change (int),
quantity_after (int)
```

---

### Payment Tables

#### `payment_gateways` (tenant payment method configuration)
```
id, tenant_id,
provider (stripe|paypal|tap|paymob|cod|bank_transfer),
label (varchar),
is_active (unsignedTinyInteger, default 1),
config (json — encrypted gateway credentials reference, NOT raw keys),
sort_order,
created_at, updated_at
INDEX(tenant_id, is_active)
```

#### `payment_intents`
```
id, tenant_id, order_id,
provider, provider_intent_id (varchar),
amount (decimal), currency,
status (pending|requires_action|processing|succeeded|failed|cancelled),
client_secret_reference (varchar, nullable — do not store full secret),
metadata (json),
expires_at (timestamp, nullable),
created_at, updated_at
INDEX(tenant_id, order_id)
INDEX(provider, provider_intent_id)
```

#### `payments`
```
id, tenant_id, order_id, payment_intent_id (nullable),
provider, provider_transaction_id (varchar),
amount (decimal), currency,
status (pending|paid|failed|refunded|partial_refund),
paid_at (timestamp, nullable),
metadata (json),
created_at, updated_at
UNIQUE(provider, provider_transaction_id)
INDEX(tenant_id, order_id)
INDEX(tenant_id, status, created_at)
```

#### `payment_events`
```
id, tenant_id, provider,
event_type (varchar),
provider_event_id (varchar),
payload (json — raw webhook body),
processed (unsignedTinyInteger, default 0),
processed_at (timestamp, nullable),
idempotency_key (varchar, unique),
created_at
UNIQUE(idempotency_key)
INDEX(tenant_id, provider, event_type)
INDEX(processed, created_at)
```

#### `refunds`
```
id, tenant_id, payment_id, order_id,
provider_refund_id (varchar, nullable),
amount (decimal), currency,
reason (varchar),
status (pending|succeeded|failed),
initiated_by_id, initiated_by_type,
created_at, updated_at
INDEX(tenant_id, order_id)
INDEX(payment_id)
```

---

### Shipping Tables

#### `shipping_zones`
```
id, tenant_id, name, is_active (unsignedTinyInteger, default 1),
sort_order, created_at, updated_at
INDEX(tenant_id, is_active)
```

#### `shipping_zone_regions` (zone ↔ countries/states)
```
id, shipping_zone_id, region_type (country|state|city),
region_id (FK to countries/states/cities)
```

#### `shipping_methods`
```
id, tenant_id, shipping_zone_id,
name, type (flat_rate|weight_based|free|pickup),
is_active (unsignedTinyInteger, default 1),
sort_order, estimated_days (int, nullable),
carrier (varchar, nullable),
created_at, updated_at
INDEX(tenant_id, shipping_zone_id, is_active)
```

#### `shipping_rates`
```
id, shipping_method_id, tenant_id,
min_order_amount (decimal, nullable),
max_order_amount (decimal, nullable),
min_weight (decimal, nullable),
max_weight (decimal, nullable),
rate (decimal),
is_free (unsignedTinyInteger, default 0),
created_at, updated_at
INDEX(shipping_method_id)
```

#### `shipments`
```
id, tenant_id, order_id,
status (pending|picked|packed|dispatched|in_transit|delivered|returned),
carrier (varchar, nullable),
tracking_number (varchar, nullable),
tracking_url (varchar, nullable),
shipping_method_id (nullable),
shipped_at, delivered_at,
created_by_id, created_by_type,
created_at, updated_at
INDEX(tenant_id, order_id)
INDEX(tenant_id, status, created_at)
INDEX(tracking_number)
```

#### `shipment_events`
```
id, shipment_id, tenant_id,
status (varchar), description,
location (varchar, nullable),
occurred_at (timestamp),
created_at
INDEX(shipment_id)
```

---

### Reporting Tables

#### `commerce_report_snapshots` (optional — cached snapshots only)
```
id, tenant_id (nullable — NULL = platform),
report_type (varchar),
period_start, period_end,
data (json),
generated_at (timestamp),
created_at
INDEX(tenant_id, report_type, period_start)
```

All other reporting is query-driven from the transactional tables above.

---

## Critical Migration Order

```
1. tenant_settings
2. user_addresses
3. categories, category_translations, category_closures
4. brands, brand_translations
5. vendors, vendor_translations, vendor_admins, vendor_admin_otps,
   tenant_vendors, vendor_roles, vendor_role_admin, vendor_documents,
   vendor_payout_accounts, vendor_addresses, vendor_admin_invites
6. attribute_groups, attributes, attribute_values
7. products, product_translations, product_category, product_images
8. product_variants, product_variant_attributes, product_prices,
   price_lists, price_list_items, user_groups, user_group_members
9. tax_classes, tax_zones, tax_zone_regions, tax_rates, tax_exemptions
10. banners, banner_translations
11. flash_sales, flash_sale_products
12. promotions, promotion_rules, promotion_rewards, promotion_redemptions
13. faqs, faq_categories, faq_translations, faq_category_translations
14. cms_pages, cms_page_translations, navigation_menus,
    navigation_menu_items, content_blocks
15. storefront_pages, storefront_page_translations, storefront_menus,
    storefront_menu_items, storefront_settings
16. locales, tenant_locales, translation_keys, translation_values
17. branch_addresses (1:1 with tenant_branches; address/lat/lng moved off tenant_branches), branch_working_hours, branch_vendor_access
18. contact_messages, contact_message_replies
19. support_tickets, support_ticket_messages, support_ticket_attachments,
    support_ticket_links
20. wishlists, wishlist_items
21. coupons, coupon_products, coupon_categories, coupon_redemptions
22. carts, cart_items
23. orders, order_items, order_addresses, order_status_history, order_notes
24. return_requests, return_items, return_shipments
25. inventory_locations, inventory_balances, inventory_reservations,
    inventory_movements, inventory_adjustments, inventory_adjustment_items
26. payment_gateways, payment_intents, payments, payment_events
27. refunds, refund_items, refund_events, refund_status_history
28. shipping_zones, shipping_zone_regions, shipping_methods, shipping_rates,
    shipments, shipment_events
29. shipping_providers, tenant_shipping_providers,
    provider_rate_quotes, shipment_labels
30. commission_rules, order_item_commissions, commission_adjustments
31. settlements, settlement_lines, payouts, payout_events
32. wallet_accounts, wallet_ledger_entries, wallet_holds
33. gift_cards, gift_card_transactions, order_gift_card_redemptions
34. loyalty_programs, loyalty_tiers, loyalty_accounts, loyalty_transactions
35. reviews, review_images, review_votes, review_responses,
    product_rating_summaries, product_questions, product_answers
36. seo_redirects, seo_meta_overrides
37. audit_logs
38. media, media_variants, upload_sessions
39. import_jobs, import_row_errors, export_jobs
40. tenant_webhooks, tenant_webhook_deliveries
41. commerce_report_snapshots
```

### Conventions applied to all migrations

1. **No soft deletes.** No table carries `deleted_at` or uses the
   `SoftDeletes` trait. Records are hard-deleted or anonymized instead.
2. **No `boolean` columns.** Every flag is declared as
   `unsignedTinyInteger` with a `0`/`1` default (e.g. `is_active`, `is_featured`,
   `first_order_only`, `is_internal`, `processed`, `is_free`).
3. **`user` (never `User`).** The buyer is the `users` table referenced by
   `user_id`. Group/segmentation tables are `user_groups` / `user_group_members`
   (FK column `user_group_id`), coupon limits use `usage_limit_per_user`, and
   the outbound webhook event is `user.registered`.
```
