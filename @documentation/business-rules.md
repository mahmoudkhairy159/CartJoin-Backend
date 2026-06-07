# Business Rules

## Platform Rules

- Admin users require roles and permissions for protected platform actions.
- Tenant admins require tenant permissions for protected tenant actions.
- User accounts belong to a tenant and should not access another tenant's data.
- Support tickets use a polymorphic creator model and can be reviewed by admins.
- Notification delivery can target users, tenant admins, admins, topics, or broadcasts.

## Commerce Rules To Implement

- Vendor records belong to a tenant unless the platform explicitly supports cross-tenant marketplace vendors.
- Vendors require an approval/status workflow before their products can be published.
- Categories should support tenant-scoped hierarchy, ordering, localization, and storefront visibility.
- Brands should be tenant-scoped unless a shared brand catalog is introduced.
- Products belong to a tenant unless the future design introduces shared catalog templates.
- Product SKUs should be unique per tenant.
- Products should not be purchasable unless they are active, visible, priced, and available in inventory.
- Banners should only display during their configured date window and for their configured tenant/storefront placement.
- Flash sale pricing should be time-boxed, auditable, and applied only to eligible active products.
- Wishlist entries should be unique per customer, tenant, and product.
- Carts should preserve price snapshots while still validating product availability before checkout.
- Orders should be immutable after placement except through explicit status transitions.
- Order totals should be calculated from line items, discounts, taxes, shipping, and payment adjustments.
- Inventory reservations should be created during checkout and released when checkout expires or fails.
- Payments should be reconciled from provider events.
- Inventory changes should be auditable.
- Coupons should enforce validity windows, usage limits, tenant scope, and eligibility rules.
- Coupon discounts should be recalculated at checkout and must not rely only on client-submitted values.
- Shipping rates should be resolved from tenant, destination, method, and cart contents.
- Shipping records should track fulfillment status, carrier metadata, and tracking references separately from payment status.
- Commerce reports should read from finalized transactional data and avoid mutating business records.
- FAQs should be tenant-scoped, publishable, sortable, and optionally localized.
- Contact messages should capture sender details, tenant context, status, assignment, and admin response history.

## Recommended New Module Coverage

- **Vendor**: Vendor onboarding, status, storefront ownership, and vendor permissions.
- **Category**: Category hierarchy, translations, visibility, ordering, and SEO metadata.
- **Brand**: Brand records, localized content, media, and storefront discovery.
- **Product**: Products, variants, attributes, media, pricing, and publication workflow.
- **Banner**: Promotional placements, media, scheduling, and campaign targets.
- **FlashSale**: Timed sale campaigns, eligible products, sale stock limits, and lifecycle status.
- **Wishlist**: Customer saved products and tenant-scoped wishlist state.
- **Cart**: Cart items, price snapshots, coupon attachment, and checkout validation.
- **Order**: Orders, order items, statuses, customer history, and fulfillment lifecycle.
- **Inventory**: Stock records, reservations, movements, thresholds, and adjustments.
- **Coupon**: Coupon rules, eligibility, limits, and discount calculation.
- **Payment**: Payment intents, transactions, refunds, reconciliation, and gateway boundaries.
- **Shipping**: Shipping zones, rates, methods, shipments, tracking, and carrier boundaries.
- **CommerceReport**: Revenue, order, inventory, coupon, payment, customer, and product reports.
- **FAQs**: Help content, categories, translations, publishing controls, and ordering.
- **ContactMessage**: Customer inquiries, support routing, tracking, and admin responses.
