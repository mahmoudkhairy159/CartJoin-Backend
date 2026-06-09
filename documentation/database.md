# Database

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
`tenant_owners`, `tenant_roles`, `tenant_role_translations`, `tenant_role_admin`,
`tenant_notification_settings`, `tenant_o_t_ps`, `working_hours`, `working_hour_slots`

**Planned extension:** `tenant_settings` — commerce config per tenant
(currency, timezone, tax mode, payment gateway, shipping origin)
**Planned extension:** `branch_addresses`, `branch_working_hours`,
`branch_vendor_access` — branch, warehouse, pickup, and vendor branch access.

### User tables
`users`, `user_auth_providers`, `user_o_t_ps`, `fcm_tokens`, `user_notification_settings`

**Planned extension:** `user_addresses` — customer billing and shipping addresses

### Area tables
`countries`, `country_translations`, `states`, `state_translations`,
`cities`, `city_translations`

### Core tables
`core_configs`, `colors`, `color_translations`, `tags`, `contact_messages`,
`support_tickets`, `working_hours`, `working_hour_slots`

### Notification tables
`notification_topics`, `notification_subscriptions`, `notifications`,
`notification_users`, `notification_translations`

## Commerce Tables (To Create)

### Catalog
`categories`, `category_translations`, `category_closures`,
`brands`, `brand_translations`,
`attribute_groups`, `attributes`, `attribute_values`,
`vendors`, `vendor_translations`, `vendor_admins`, `vendor_admin_otps`,
`vendor_roles`, `vendor_role_admin`, `vendor_admin_invites`,
`tenant_vendors`, `vendor_documents`, `vendor_payout_accounts`,
`vendor_addresses`,
`products`, `product_translations`, `product_category`, `product_images`,
`product_variants`, `product_variant_attributes`, `product_prices`,
`price_lists`, `price_list_customer_groups`

### Promotions
`banners`, `banner_translations`,
`flash_sales`, `flash_sale_products`,
`promotions`, `promotion_rules`, `promotion_rewards`, `promotion_redemptions`,
`faqs`, `faq_translations`, `faq_categories`, `faq_category_translations`,
`cms_pages`, `cms_page_translations`, `navigation_menus`, `navigation_menu_items`,
`content_blocks`, `contact_message_replies`

### Shopping
`wishlists`, `wishlist_items`,
`carts`, `cart_items`,
`coupons`, `coupon_products`, `coupon_categories`, `coupon_redemptions`,
`wallet_accounts`, `wallet_ledger_entries`, `wallet_holds`

### Orders
`orders`, `order_items`, `order_addresses`, `order_status_history`, `order_notes`

### Inventory
`inventory_locations`, `inventory_balances`, `inventory_reservations`,
`inventory_movements`, `inventory_adjustments`, `inventory_adjustment_items`

### Payments
`payment_gateways`, `payment_intents`, `payments`, `payment_events`,
`refunds`, `refund_items`, `refund_events`, `refund_status_history`

### Shipping
`shipping_zones`, `shipping_zone_regions`, `shipping_methods`, `shipping_rates`,
`shipments`, `shipment_events`, `shipping_providers`, `tenant_shipping_providers`,
`provider_rate_quotes`, `shipment_labels`

### Marketplace Finance
`commission_rules`, `order_item_commissions`, `commission_adjustments`,
`settlements`, `settlement_lines`, `payouts`, `payout_events`

### Operations, Search, and Platform Services
`support_ticket_messages`, `support_ticket_attachments`, `support_ticket_links`,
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
- **Marketplace finance is append-only** — commissions, settlements, payouts, wallet entries, and adjustments are never silently rewritten
- **Media and imports are tenant-scoped when attached to tenant data** — vendor uploads also validate `vendor_id` and current tenant

## Required Indexes (All Tenant-Owned Tables)

```sql
INDEX(tenant_id)
INDEX(tenant_id, status)         -- tables with status column
INDEX(tenant_id, created_at)     -- time-series queries
INDEX(tenant_id, user_id)        -- customer-owned records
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
3.  categories → category_translations → category_closures
4.  brands → brand_translations
5.  attribute_groups → attributes → attribute_values
6.  branch_addresses → branch_working_hours → branch_vendor_access
7.  vendors → vendor_translations → vendor_admins → vendor_roles
    → vendor_role_admin → tenant_vendors → vendor_documents
    → vendor_payout_accounts → vendor_addresses
8.  products → product_translations → product_category → product_images
9.  product_variants → product_variant_attributes → product_prices
    → price_lists → price_list_customer_groups
10. banners → banner_translations
11. flash_sales → flash_sale_products
12. promotions → promotion_rules → promotion_rewards → promotion_redemptions
13. faqs → faq_categories → faq_translations → faq_category_translations
14. cms_pages → cms_page_translations → navigation_menus
    → navigation_menu_items → content_blocks
15. contact_message_replies
16. wishlists → wishlist_items
17. coupons → coupon_products → coupon_categories
18. carts → cart_items → coupon_redemptions
19. orders → order_items → order_addresses → order_status_history → order_notes
20. inventory_locations → inventory_balances → inventory_reservations
    → inventory_movements → inventory_adjustments → inventory_adjustment_items
21. payment_gateways → payment_intents → payments → payment_events
    → refunds → refund_items → refund_events → refund_status_history
22. shipping_zones → shipping_zone_regions → shipping_methods → shipping_rates
    → shipping_providers → tenant_shipping_providers → shipments
    → shipment_events → provider_rate_quotes → shipment_labels
23. commission_rules → order_item_commissions → commission_adjustments
24. settlements → settlement_lines → payouts → payout_events
25. wallet_accounts → wallet_ledger_entries → wallet_holds
26. support_ticket_messages → support_ticket_attachments → support_ticket_links
27. media → media_variants → upload_sessions
28. import_jobs → import_row_errors → export_jobs
29. locales → tenant_locales → translation_keys → translation_values
30. audit_logs → commerce_report_snapshots → search_events
    → search_synonyms → recommendation_snapshots
```
