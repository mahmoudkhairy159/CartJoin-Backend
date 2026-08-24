# Database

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

### ContactMessage tables
`contact_messages`, `contact_message_replies`
> Status column is `tinyInteger` (int-backed `ContactMessageStatus` enum: `1=new`, `2=in_review`, `3=replied`, `4=closed`), **not** a string enum.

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
> *Note: `contact_message_replies` is already implemented — see "ContactMessage tables" above.*

### Shopping
`wishlists`, `wishlist_items`,
`carts`, `cart_items`,
`coupons`, `coupon_products`, `coupon_categories`, `coupon_redemptions`,
`wallet_accounts`, `wallet_ledger_entries`, `wallet_holds`

### Orders
`orders`, `order_items`, `order_addresses`, `order_status_history`, `order_notes`

> **Columns added by downstream modules** (each owned by the module that writes
> it, not by Order — Order is implemented and its own migrations are closed):
> - `Payment` (`051`) → `orders.paid_at`; extends `orders.payment_status` with
>   `awaiting_confirmation`, `pending_approval`
> - `Refund` (`052`) → `orders.refunded_total`,
>   `order_items.refunded_amount`, `order_items.refunded_qty`

### Inventory
`inventory_locations`, `inventory_balances`, `inventory_reservations`,
`inventory_movements`, `inventory_adjustments`, `inventory_adjustment_items`

### Payments
`payment_gateways`, `payment_intents`, `payments`, `payment_events`,
`refunds`, `refund_items`, `refund_events`, `refund_status_history`

Notable columns beyond the base scaffold:
- `payments`: `refunded_amount`, `refunded_at` (denormalized refund cache),
  `proof_path` (bank-transfer proof, private disk), `confirmed_by_id`/
  `confirmed_by_type` (which admin approved a manual capture). `status` covers
  `pending, awaiting_confirmation, pending_approval, paid, failed, refunded,
  partial_refund`. `provider_transaction_id` is nullable — manual and
  zero-total system captures have no provider reference — so the
  `(provider, provider_transaction_id)` unique must tolerate nulls.
- `refunds`: `status` is `unsignedTinyInteger` / `RefundStatus`
  (`1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed`);
  `settled_at`, `settled_by_id`/`settled_by_type` for offline settlement;
  `failure_reason`. Index `(payment_id, status)` backs the refundable-headroom
  aggregate.
- `refund_items`: `tax_amount` alongside `amount` (net) — required for credit
  notes and tax reporting; unique `(refund_id, order_item_id)`.

### Invoicing (planned — spec `076-invoice`, Tier 8)
`invoices`, `invoice_items`, `invoice_item_translations`,
`credit_notes`, `credit_note_items`, `invoice_number_sequences`

Not yet created; no `Modules/Invoice/` folder exists. `invoice_number` is unique
**per tenant** and gapless within `(tenant_id, series, period)`, allocated via a
row-locked sequence row — see [modules/invoice.md](modules/invoice.md).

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
18. contact_messages → contact_message_replies
19. support_tickets → support_ticket_messages → support_ticket_attachments
    → support_ticket_links
20. wishlists → wishlist_items
21. coupons → coupon_products → coupon_categories → coupon_redemptions
22. carts → cart_items
23. orders → order_items → order_addresses → order_status_history → order_notes
24. return_requests → return_items → return_shipments
25. inventory_locations → inventory_balances → inventory_reservations
    → inventory_movements → inventory_adjustments → inventory_adjustment_items
26. payment_gateways → payment_intents → payments → payment_events
    → refunds → refund_items → refund_events → refund_status_history
27. shipping_zones → shipping_zone_regions → shipping_methods → shipping_rates
    → shipping_providers → tenant_shipping_providers → shipments
    → shipment_events → provider_rate_quotes → shipment_labels
28. commission_rules → order_item_commissions → commission_adjustments
29. settlements → settlement_lines → payouts → payout_events
30. wallet_accounts → wallet_ledger_entries → wallet_holds
31. gift_cards → gift_card_transactions → order_gift_card_redemptions
32. loyalty_programs → loyalty_tiers → loyalty_accounts → loyalty_transactions
33. reviews → review_images → review_votes → review_responses
    → product_rating_summaries → product_questions → product_answers
34. seo_redirects → seo_meta_overrides
35. tenant_webhooks → tenant_webhook_deliveries
36. audit_logs → media → media_variants → upload_sessions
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
    → search_synonyms → recommendation_snapshots
```
