# Database

### Order and payment storage codes

The November 2026 migrations convert these columns to unsigned tiny integers. Names below are the public API values, in order from code 1. The original Order status-history rows keep their string receipts. Gateway snapshots on payments and payment intents also keep their provider names.

| Columns | Wire names, starting at code 1 |
| --- | --- |
| `orders.status` | pending, confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded |
| `orders.payment_status`, `payments.status` | pending, awaiting_confirmation, pending_approval, paid, failed, refunded, partial_refund |
| `orders.shipping_status` | pending, processing, shipped, delivered, returned |
| `order_addresses.type` | shipping, billing |
| `payment_gateways.provider` | cod, bank_transfer, paymob |
| `payment_intents.status` | pending, requires_action, processing, succeeded, failed, cancelled |

Each migration maps named values through text before changing the SQL type. Verify index preservation and parent-child counts when upgrading a populated database. Rollback restores the original wire names and defaults.


## Shared-database tenancy enforcement

`tenants.id` remains the integer tenant key; no package-owned tenant or domain
tables exist. Classified `T` records have non-null `tenant_id` foreign keys and
automatic Eloquent scoping plus retained repository predicates. `T-FIN` records
also reject tenant reassignment. Per-tenant identifiers use composite unique
indexes. Deliberately hybrid rows with nullable `tenant_id` are documented in
`documentation/multitenancy.md` and are never automatically scoped.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Strategy

Single shared database. All tenant data is isolated by `tenant_id` column.
Global lookup data (area, colors, tags) omits `tenant_id` intentionally.
See [multitenancy.md](multitenancy.md) for isolation rules and the
[planning/03-database-schema.md](planning/03-database-schema.md) for full
table and field definitions.

## Active Schema Areas

### Admin tables
`admins`, `roles`, `role_translations`, `admin_role`, `admin_o_t_ps`, `fcm_tokens`

### Tenant tables
`tenants`, `tenant_translations`, `tenant_admins`, `tenant_branches`,
`branch_addresses`, `branch_address_translations`, `tenant_branch_translations`,
`tenant_roles`, `tenant_role_translations`, `tenant_role_admin`,
`tenant_notification_settings`, `tenant_o_t_ps`, `working_hours`, `working_hour_slots`

> A `TenantBranch` no longer carries its own address columns — physical address
> (`type`, `phone`, `latitude`, `longitude`, area refs, `postal_code`) lives in
> `branch_addresses` — with its translatable `address` in
> `branch_address_translations` — joined to `tenant_branches` **1:1** on
> `branch_id` (unique). The former `label` field was removed. `tenant_branches`
> itself keeps only `phone`, `email`, and the created/updated-by morphs.

**Planned extension:** `tenant_settings` — commerce config per tenant
(currency, timezone, tax mode, payment gateway, shipping origin)
**Planned extension:** `branch_working_hours`, `branch_vendor_access` —
branch operating schedule and per-vendor branch access.

### User tables
`users`, `user_auth_providers`, `user_o_t_ps`, `fcm_tokens`, `user_notification_settings`

**Planned extension:** `user_addresses` — User billing and shipping addresses

### Area tables
`countries`, `country_translations`, `states`, `state_translations`,
`cities`, `city_translations`

> `countries.currency_id` is a nullable FK → `currencies` (`restrictOnDelete`),
> added by Currency module migration `2026_08_22_120000_add_currency_id_to_countries_table`
> (must run after `currencies` exists; Area migrates before Currency in `module_order`).

### Core tables
`core_configs`, `colors`, `color_translations`, `tags`, `working_hours`, `working_hour_slots`

### SupportTicket tables
`support_tickets`, `support_ticket_messages`, `support_ticket_attachments`, `support_ticket_links`
> `status`, `priority`, and `visibility` are `tinyInteger` columns backed by int enums
> (`SupportTicketStatus`: 1=submitted/2=reviewing/3=resolved/4=rejected;
> `SupportTicketPriority`: 1=low/2=normal/3=high/4=urgent;
> `SupportTicketVisibility`: 1=public/2=internal) — **not** string enums.

### Vendor tables (implemented)
`vendors`, `vendor_translations`, `tenant_vendors`, `vendor_documents`,
`vendor_payout_accounts`, `vendor_addresses`

> **Status column convention:** `tenant_vendors.status` is an `unsignedTinyInteger`
> persisted as `1=pending, 2=approved, 3=suspended, 4=rejected` (default `1`), cast on the
> model to the `TenantVendorStatus` int-backed enum — **not** a string enum. The state
> machine is enforced in `TenantVendorService` (illegal transitions → 422).
> `vendor_documents.status` is the only remaining string enum (`pending|approved|rejected`).
> `vendor_payout_accounts` is unique on `(vendor_id, tenant_id)`; `is_verified` is cast to
> boolean. The vendor identity tables (`vendors`, `vendor_admins`) deliberately carry **no**
> `tenant_id` — tenant access lives in `tenant_vendors`.

### Notification tables
`notification_topics`, `notification_subscriptions`, `notifications`,
`notification_users`, `notification_translations`

## Commerce Tables (To Create)

### Catalog
`categories`, `category_translations`,
`brands`, `brand_translations`,
`attribute_groups`, `attributes`, `attribute_values`,
`vendors`, `vendor_translations`, `vendor_admins`, `vendor_admin_otps`,
`vendor_roles`, `vendor_role_translations`, `vendor_admin_invites`,
`vendor_admin_profiles`, `vendor_admin_addresses`, `vendor_admin_fcm_tokens`,
`tenant_vendors`, `vendor_documents`, `vendor_payout_accounts`,
`vendor_addresses`,
> *Note: the vendor tables above are already implemented — see "Vendor tables (implemented)".*
`products`, `product_translations`, `product_category`, `product_images`,
`product_variants`, `product_variant_attributes`, `product_prices`,
`price_lists`, `user_groups`, `user_group_members`

### Promotions
`banners`, `banner_translations`,
`flash_sales`, `flash_sale_products`,
`promotions`, `promotion_rules`, `promotion_rewards`, `promotion_redemptions`,
`faqs`, `faq_translations`, `faq_categories`, `faq_category_translations`,
`cms_pages`, `cms_page_translations`, `navigation_menus`, `navigation_menu_items`,
`content_blocks`

### Shopping
`wishlists`, `wishlist_items`,
`carts`, `cart_items`,
`coupons`, `coupon_products`, `coupon_categories`, `coupon_redemptions`,
`wallet_accounts`, `wallet_ledger_entries`, `wallet_holds`

### Orders
`orders`, `order_items`, `order_addresses`, `order_status_history`, `order_notes`

> **Columns historically added by downstream modules** (each owned by the
> module that writes it). All alter migrations have since been squashed into
> Order's create-table migrations, but ownership of the columns is unchanged:
> - `Payment` (`051`) → `orders.paid_at`; `orders.payment_status` covers
>   `awaiting_confirmation`, `pending_approval` (values written by Payment,
>   never by Order)
> - `Refund` (`052`) → `orders.refunded_total`,
>   `order_items.refunded_amount`, `order_items.refunded_qty` (none are on
>   `Order::$fillable`)
> - `Invoice`/`079-multi-vendor-checkout` → `orders.invoice_id` (nullable,
>   RESTRICT FK added in Invoice's own migration since `invoices` doesn't
>   exist yet when Order's migration runs). Checkout groups cart items by
>   vendor and creates **one `Order` per vendor** under one umbrella
>   `Invoice` (a single-vendor cart is the N=1 case of the same model) —
>   `orders.idempotency_key` is non-unique (N orders from one checkout share
>   one key); the authoritative idempotency identity is
>   `invoices.idempotency_key`.
> - **`orders.vendor_id`** (added 2026-09-05): `unsignedBigInteger`, nullable,
>   FK → `vendors.id` `nullOnDelete`, composite index `(tenant_id, vendor_id)`.
>   Stamped by checkout from the vendor group; `NULL` = the order contains
>   tenant/platform-owned products (`products.vendor_id IS NULL`). `Order
>   belongsTo Vendor`, `Vendor hasMany orders`. Vendor-surface scoping and the
>   Admin/Tenant `vendor_id` list filter read this column (no longer derived via
>   `order_items.vendor_id` / `products.vendor_id`). `order_items.vendor_id` and
>   `invoice_items.vendor_id` are always populated at checkout (fallback to the
>   order's `vendor_id`) and by seeders.
> - Tender breakdown (`T022`, written by Wallet/GiftCard/Loyalty flows at
>   checkout): `orders.payable_total`, `gift_card_total`, `wallet_total`,
>   `external_payment_due` with the invariant
>   `gift_card_total + wallet_total + external_payment_due = payable_total`.

### Inventory
`inventory_locations`, `inventory_balances`, `inventory_reservations`,
`inventory_movements`, `inventory_adjustments`, `inventory_adjustment_items`

### Payments
`payment_gateways`, `payment_intents`, `payments`, `payment_events`,
`refunds`, `refund_items`, `refund_events`, `refund_status_history`

Notable columns beyond the base scaffold:
- `payments` / `payment_intents`: `order_id` is nullable on both (was
  required) and both carry `invoice_id` (nullable; RESTRICT FK added in
  Invoice's migration, `079-multi-vendor-checkout`) — a checkout-originated
  payment now charges the umbrella invoice once, covering every one of its N
  vendor-split orders in a single gateway transaction, rather than one payment
  per order. `order_id` remains for any payment still targeting a single order
  directly (legacy path and retries initiated per order).
- `payments`: `refunded_amount`, `refunded_at` (denormalized refund cache,
  recomputed across all sibling orders of the payment by `RefundService`),
  `proof_path` (bank-transfer proof, private disk), `confirmed_by_id`/
  `confirmed_by_type` (which admin approved a manual capture). `status` covers
  `pending, awaiting_confirmation, pending_approval, paid, failed, refunded,
  partial_refund`. `provider_transaction_id` is nullable — manual and
  zero-total system captures have no provider reference — so the
  `(provider, provider_transaction_id)` unique must tolerate nulls. Indexes:
  `(tenant_id, invoice_id, status)` and `(tenant_id, status, paid_at)` back
  invoice-payment lookups and reporting.
- `refunds`: `status` is `unsignedTinyInteger` / `RefundStatus`
  (`1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed`);
  `settled_at`, `settled_by_id`/`settled_by_type` for offline settlement;
  `failure_reason`. Index `(payment_id, status)` backs the refundable-headroom
  aggregate. `refund_commands` groups the per-payment legs of one refund
  decision with tenant-scoped idempotency.
- `refund_items`: `tax_amount` alongside `amount` (net) — required for credit
  notes and tax reporting; unique `(refund_id, order_item_id)`.

### Invoicing (implemented — spec `078-invoice-module`, Tier 8; checkout-time issuance and Order relationship inverted by spec `079-multi-vendor-checkout`)
`invoices`, `invoice_items`, `invoice_item_translations`,
`credit_notes`, `credit_note_items`, `invoice_number_sequences`, `invoice_settings`

Live in `Modules/Invoice/`. `invoice_number`/`credit_note_number` are unique
**per tenant** and gapless within `(tenant_id, series, period)`, allocated via a
row-locked sequence row — see [modules/invoice.md](modules/invoice.md).

> **`079-multi-vendor-checkout` changes**: `invoices.idempotency_key`
> (unique per `(tenant_id, user_id)`) is the once-per-checkout identity —
> an invoice's children are read via `orders.invoice_id` (a plain one-to-many
> FK), not the `invoiceable_type`/`invoiceable_id` polymorphic pair, which
> is now nullable and reserved for a future non-Order invoiceable. The FK
> constraints on `orders.invoice_id`, `payments.invoice_id`, and
> `payment_intents.invoice_id` are all added inside
> `create_invoices_table`'s own migration (not their owning tables'
> migrations) because `invoices` is created after `orders`/`payments`/
> `payment_intents` in `config('modules.module_order')` — a deferred-FK
> pattern for what is otherwise a circular dependency. All three are
> **RESTRICT**, never CASCADE — financial ledger rows must not vanish with an
> invoice.

`Invoice` sits in `config/modules.php`'s `module_order` Layer 11, immediately
after `Refund` (its two migration-owning dependencies) — required for
`php artisan module:migrate-fresh-ordered` to pick it up.

### Shipping
`shipping_zones`, `shipping_zone_regions`, `shipping_methods`, `shipping_rates`,
`shipments`, `shipment_events`, `shipping_providers`, `tenant_shipping_providers`,
`provider_rate_quotes`, `shipment_labels`

### Marketplace Finance
`commission_rules`, `order_item_commissions`, `commission_adjustments`,
`settlements`, `settlement_lines`, `payouts`, `payout_events`

### Operations, Search, and Platform Services
> `support_ticket_messages`, `support_ticket_attachments`, `support_ticket_links` are **already implemented** — see "SupportTicket tables" in the Active Tables section above.
`media`, `media_variants`, `upload_sessions`,
`import_jobs`, `import_row_errors`, `export_jobs`,
`locales`, `tenant_locales`, `translation_keys`, `translation_values`,
`audit_logs`, `commerce_report_snapshots`,
`search_events`, `search_synonyms`, `recommendation_snapshots`

## Critical Relationship Notes

- **Cart items → product_variants** (never parent products)
- **Order items store immutable snapshots** — name, SKU, price, discount, tax, quantity are copied; variant/product FKs are kept as soft references only
- **Inventory balances are per-variant per-location** — `UNIQUE(tenant_id, variant_id, location_id)`
- **Inventory reservations reference carts or orders** via `referenceable_type / referenceable_id` polymorphic
- **Payment events store raw webhook payloads** — idempotency_key UNIQUE prevents duplicate processing
- **Shipment events track every status transition** — independent from order and payment changes
- **Vendor identity is global** — `vendors` and `vendor_admins` do not carry `tenant_id`; tenant access lives in `tenant_vendors`
- **`tenant_vendors` status is an int enum** — `status` is `unsignedTinyInteger` (`1=pending, 2=approved, 3=suspended, 4=rejected`), cast to `TenantVendorStatus`; transitions are state-machine-guarded (422 on illegal edges)
- **Payout accounts are per (vendor, tenant)** — `vendor_payout_accounts` is `UNIQUE(vendor_id, tenant_id)`; duplicates return 422, and `external_account_reference` is masked in list responses
- **Marketplace finance is append-only** — commissions, settlements, payouts, wallet entries, and adjustments are never silently rewritten
- **Media and imports are tenant-scoped when attached to tenant data** — vendor uploads also validate `vendor_id` and current tenant

## Required Indexes (All Tenant-Owned Tables)

```sql
INDEX(tenant_id)
INDEX(tenant_id, is_active)      -- tables with is_active column
INDEX(tenant_id, status)         -- tables with enum status column
INDEX(tenant_id, created_at)     -- time-series queries
INDEX(tenant_id, user_id)        -- user-owned records
UNIQUE(tenant_id, slug)          -- slug columns
UNIQUE(tenant_id, sku)           -- SKU columns
UNIQUE(tenant_id, code)          -- coupon codes
```

Additional critical indexes:
```sql
-- Catalog storefront
INDEX(tenant_id, is_active, published_at)    -- products
INDEX(tenant_id, parent_id)                   -- categories

-- Order processing
INDEX(tenant_id, payment_status)              -- orders
INDEX(tenant_id, shipping_status)             -- orders
INDEX(tenant_id, vendor_id)                   -- orders (vendor scoping / vendor_id filter, 2026-09-05)

-- Inventory
UNIQUE(tenant_id, variant_id, location_id)   -- inventory_balances
INDEX(tenant_id, expires_at)                  -- inventory_reservations

-- Payment
UNIQUE(idempotency_key)                        -- payment_events
UNIQUE(provider, provider_transaction_id)     -- payments
INDEX(provider, provider_intent_id)           -- payment_intents

-- Shipping
INDEX(tracking_number)                         -- shipments
```

## Migration Order

Run in this sequence to satisfy all foreign key constraints:
```
1.  tenant_settings
2.  user_addresses
3.  categories → category_translations
4.  brands → brand_translations
5.  attribute_groups → attributes → attribute_values
6.  branch_addresses (1:1 with tenant_branches, after tenant_branches) → branch_address_translations → branch_working_hours → branch_vendor_access
7.  vendors → vendor_translations → vendor_admins → vendor_admin_otps
    → vendor_roles → vendor_role_translations → vendor_admin_invites → vendor_admin_profiles
    → vendor_admin_addresses → tenant_vendors → vendor_documents
    → vendor_payout_accounts → vendor_addresses
    (vendor_admins.role_id is a nullable FK to vendor_roles — no pivot table)
8.  products → product_translations → product_category → product_images
9.  product_variants → product_variant_attributes → product_prices
    → user_groups → user_group_members → price_lists → price_list_items
10. taxes → tax_translations
11. banners → banner_translations
12. flash_sales → flash_sale_products
13. promotions → promotion_rules → promotion_rewards → promotion_redemptions
14. faqs → faq_categories → faq_translations → faq_category_translations
15. cms_pages → cms_page_translations → navigation_menus
    → navigation_menu_items → content_blocks
16. storefront_pages → storefront_page_translations → storefront_menus
    → storefront_menu_items → storefront_settings
17. locales → tenant_locales → translation_keys → translation_values
18. support_tickets → support_ticket_messages → support_ticket_attachments
    → support_ticket_links
19. wishlists → wishlist_items
20. coupons → coupon_products → coupon_categories → coupon_redemptions
21. carts → cart_items
22. orders → order_items → order_addresses → order_status_history → order_notes
23. return_requests → return_items → return_shipments
24. inventory_locations → inventory_balances → inventory_reservations
    → inventory_movements → inventory_adjustments → inventory_adjustment_items
25. payment_gateways → payment_intents → payments → payment_events
    → refunds → refund_items → refund_events → refund_status_history
26. shipping_zones → shipping_zone_regions → shipping_methods → shipping_rates
    → shipping_providers → tenant_shipping_providers → shipments
    → shipment_events → provider_rate_quotes → shipment_labels
27. commission_rules → order_item_commissions → commission_adjustments
28. settlements → settlement_lines → payouts → payout_events
29. wallet_accounts → wallet_ledger_entries → wallet_holds
30. gift_cards → gift_card_transactions → order_gift_card_redemptions
31. loyalty_programs → loyalty_tiers → loyalty_accounts → loyalty_transactions
32. reviews → review_images → review_votes → review_responses
    → product_rating_summaries → product_questions → product_answers
33. seo_redirects → seo_meta_overrides
34. tenant_webhooks → tenant_webhook_deliveries
35. audit_logs → media → media_variants → upload_sessions
    → import_jobs → import_row_errors → export_jobs
    → commerce_report_snapshots → search_events
    → search_synonyms → recommendation_snapshots
```

## Conventions

All migrations in this project follow three hard rules:

1. **No soft deletes.** No `deleted_at` column, no `SoftDeletes` trait. Records
   are hard-deleted or anonymized.
2. **No `boolean` columns.** Every flag is declared as
   `unsignedTinyInteger` with a `0`/`1` default (`is_active`, `is_featured`,
   `first_order_only`, `is_internal`, `processed`, `is_free`, etc.).
3. **`user` (never `customer`).** The buyer is the `users` table, referenced by
   `user_id`. Segmentation tables are `user_groups` / `user_group_members`
   (FK `user_group_id`), coupon limits use `usage_limit_per_user`, and the
   outbound webhook event is `user.registered`.

