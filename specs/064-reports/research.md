# Reports research decisions

1. The prior spec was stale: Order and Payment contain live models, migrations,
   controllers, services, and factories; Inventory and Shipping are active;
   Coupon has live redemption lifecycle data.
2. Dashboard already uses direct, read-only aggregate queries and joins
   `order_items` to `products` for vendor scope. Reports will reuse that
   boundary, but only during scheduled generation.
3. The snapshot table has no unique constraint, so replacement is implemented
   transactionally in the Reports repository rather than adding a migration.
4. The vendor report is restricted to data attributable through
   `products.vendor_id`; no cross-tenant consolidation is exposed.
5. Report types without a trustworthy current source remain unregistered and
   return a stable unavailable response.
