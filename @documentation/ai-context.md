# AI Context

Use this repository as a Laravel Multitenancy E-Commerce foundation.

## Reusable Patterns

- Module folders under `Modules`.
- Route providers and route files per API surface.
- FormRequest validation.
- Service and repository layers.
- Eloquent models, resources, collections, observers, jobs, and events.
- ACL and tenant ACL configuration.
- Import preview, import jobs, export downloads, file upload helpers, and notification dispatch.

## Recommended New Modules

- Vendor
- Category
- Brand
- Product
- Banner
- FlashSale
- Wishlist
- Cart
- Order
- Inventory
- Coupon
- Payment
- Shipping
- CommerceReport
- FAQs
- ContactMessage


## Guardrails
- Keep tenant-owned data scoped by `tenant_id`.
- Add permission keys before adding protected endpoints.
- Validate tenant ownership before cross-table writes.
- Use queued jobs for imports, exports, notifications, payment event processing, and inventory synchronization.
- Keep API output in resources and collections.
