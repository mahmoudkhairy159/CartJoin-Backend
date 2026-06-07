# Database

The database is a shared schema with tenant scoping by `tenant_id` for tenant-owned data.

## Active Schema Areas

- Admin tables: admins, roles, permissions, OTPs, and FCM tokens.
- Tenant tables: tenants, tenant admins, branches, owners, roles, profiles, notification settings, OTPs, and working hours.
- User tables: users, user auth providers, OTPs, FCM tokens, and notification settings.
- Area tables: countries, states, cities, and translations.
- Core tables: core configs, colors, tags, contact messages, support tickets, working hours, and upload-related metadata.
- Notification tables: topics, subscriptions, notification records, delivery users, translations, and channel tokens.

## Future Commerce Tables

Recommended module additions:

- **Vendor**: `vendors`, `vendor_profiles`, `vendor_users`, `vendor_status_history`, `vendor_payout_accounts`
- **Category**: `categories`, `category_translations`, `category_closure`, `category_media`
- **Brand**: `brands`, `brand_translations`, `brand_media`
- **Product**: `products`, `product_translations`, `product_media`, `product_variants`, `product_attributes`, `product_attribute_values`, `product_category`
- **Banner**: `banners`, `banner_translations`, `banner_placements`
- **FlashSale**: `flash_sales`, `flash_sale_products`, `flash_sale_status_history`
- **Wishlist**: `wishlists`, `wishlist_items`
- **Cart**: `carts`, `cart_items`, `cart_price_snapshots`
- **Order**: `orders`, `order_items`, `order_addresses`, `order_status_history`, `order_notes`
- **Inventory**: `inventory_locations`, `inventory_balances`, `inventory_reservations`, `inventory_movements`, `inventory_adjustments`
- **Coupon**: `coupons`, `coupon_conditions`, `coupon_redemptions`, `coupon_product`, `coupon_category`
- **Payment**: `payment_methods`, `payment_intents`, `payments`, `payment_events`, `refunds`
- **Shipping**: `shipping_zones`, `shipping_methods`, `shipping_rates`, `shipments`, `shipment_events`
- **CommerceReport**: Prefer query/report resources over duplicated tables; add `commerce_report_snapshots` only when cached reporting snapshots are required.
- **FAQs**: `faqs`, `faq_categories`, `faq_translations`
- **ContactMessage**: Reuse or extend Core contact message tables when possible; add `contact_message_assignments` and `contact_message_replies` if workflow tracking is needed.

## Tenant Scoping Rules

- Tenant-owned commerce tables should include `tenant_id`.
- Customer-owned records should include both `tenant_id` and `user_id` where customer isolation matters.
- Vendor-owned records should include `tenant_id` and `vendor_id` when vendor features are enabled.
- Shared lookup tables should only omit `tenant_id` when the data is intentionally global.
- Slugs, SKUs, coupon codes, and external references should use tenant-scoped unique constraints unless product requirements require global uniqueness.

## Relationship Guidance

- Products can belong to many categories through `product_category`.
- Products can belong to one brand and optionally one vendor.
- Product variants should carry sellable SKU-level pricing and inventory identity.
- Cart items should reference product variants, not only parent products.
- Order items should store immutable name, SKU, price, discount, tax, and quantity snapshots.
- Inventory reservations should reference carts or orders so stock can be released or finalized.
- Payment events should preserve raw provider references and idempotency keys.
- Shipment events should be tracked independently from order and payment status changes.

## Indexing Guidance

- Add compound indexes such as `(tenant_id, status)`, `(tenant_id, slug)`, and `(tenant_id, created_at)` on tenant-owned tables.
- Use unique constraints scoped by tenant where names, SKUs, or codes can repeat across tenants.
- Store provider identifiers for payments and shipping integrations with indexed lookup columns.
- Add indexes for customer history queries such as `(tenant_id, user_id, created_at)`.
- Add indexes for storefront catalog queries such as `(tenant_id, is_active, published_at)` and `(tenant_id, category_id)`.
- Add indexes for operational queues such as `(tenant_id, status, created_at)` on orders, payments, shipments, and contact messages.
