# API Reference

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Run `php artisan route:list` after local database setup for a complete runtime
route inventory. This document describes the planned full API surface.

## API Surfaces

| Surface | Route File | Auth | Base Prefix |
|---|---|---|---|
| Platform Admin API | `admin-api.php` | `auth:admin-api` | `/api/admin/` |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` | `/api/tenant/` |
| **Vendor Admin API** | **`vendor-api.php`** | **`auth:vendor-api`** | **`/api/vendor/`** |
| User API | `user-api.php` | `auth:user-api` (JWT) | `/api/user/` |

All four guards are JWT guards defined in `config/auth.php`
(`admin-api`, `tenant-api`, `vendor-api`, `user-api`). There is **no separate
public surface**: unauthenticated storefront routes (catalog browse, FAQs,
contact-message submission) live in `user-api.php` without the `auth:user-api`
middleware. Earlier planning referenced a `public-api.php` file; it has been
folded into the user surface.

## Response Envelope

All responses use `ApiResponseTrait`:

```json
// Success
{ "success": true, "statusCode": 200, "data": {...}, "message": "optional" }

// Paginated list
{ "success": true, "statusCode": 200, "data": { "items": [...], "pagination": { "total": 100, "per_page": 15, "current_page": 1, "last_page": 7 } } }

// Error
{ "success": false, "statusCode": 422, "message": "Validation failed", "errors": { "field": ["message"] } }
```

---

## Admin API `/api/admin/`

### Auth
```
POST   /auth/login
POST   /auth/logout
POST   /auth/forgot-password
POST   /auth/reset-password
GET    /auth/me
```

### Admins & Roles
```
GET|POST             /admins
GET|PUT|DELETE       /admins/{admin}
GET|POST             /roles
GET|PUT|DELETE       /roles/{role}
GET                  /permissions
```

### Tenants
```
GET|POST             /tenants
GET|PUT|DELETE       /tenants/{tenant}
POST                 /tenants/{tenant}/suspend
POST                 /tenants/{tenant}/activate
```

### Users (moderation)
```
GET|POST             /users
GET|PUT|DELETE       /users/{user}
GET                  /users/list-dropdown
GET                  /users/tenant/{tenantId}            (users of one tenant)
POST                 /users/{user}/toggle-is-active
POST                 /users/{user}/restore-account        (clear deleted_by_user_at)
POST                 /users/export                        (Excel download)
POST                 /users/import                        (xlsx/xls/csv)
POST                 /users/import/validate               (dry-run preview)
```

### Catalog Moderation
```
GET                  /products          (cross-tenant)
PUT|DELETE           /products/{product}
GET                  /vendors           (cross-tenant)
PUT                  /vendors/{vendor}/approve
PUT                  /vendors/{vendor}/reject
```

### Orders & Payments (platform view)
```
GET                  /orders
GET                  /payments
GET                  /refunds
```

### Platform Reports
```
GET                  /reports/platform-revenue
GET                  /reports/tenant-activity
GET                  /reports/user-growth
GET                  /reports/payment-health
```

### Shared
```
GET|POST|DELETE      /area/countries, /states, /cities
GET|POST|PUT|DELETE  /core/configs, /tags, /colors
GET                  /notifications
POST                 /notifications/send
```

---

## Tenant API `/api/tenant/`

### Auth
```
POST   /auth/login
POST   /auth/logout
POST   /auth/forgot-password
GET    /auth/me
PUT    /profile
```

### Tenant Admin Management
```
GET|POST             /admins
GET|PUT|DELETE       /admins/{admin}
GET|POST             /roles
GET|PUT|DELETE       /roles/{role}
GET                  /permissions
```

### Users (tenant-scoped)
```
GET|POST             /users                       (auto-scoped to caller's tenant_id)
GET|PUT|DELETE       /users/{user}
GET                  /users/list-dropdown
GET                  /users/tenant/{tenantId}     (guarded: own tenant only — else 404)
POST                 /users/{user}/toggle-is-active
POST                 /users/export                (Excel download, forced tenant_id)
POST                 /users/import                (xlsx/xls/csv)
POST                 /users/import/validate       (dry-run preview)
```
> **Tenant isolation:** wrong-tenant resource requests return **404, never 403**.

### Branches & Settings
```
GET|POST             /branches
GET|PUT|DELETE       /branches/{branch}
GET|PUT              /settings
```

### Catalog Management
```
GET|POST             /categories
GET|PUT|DELETE       /categories/{category}

GET|POST             /brands
GET|PUT|DELETE       /brands/{brand}

GET|POST             /products
GET|PUT|DELETE       /products/{product}
POST                 /products/{product}/publish
POST                 /products/{product}/unpublish
GET|POST             /products/{product}/variants
PUT|DELETE           /products/{product}/variants/{variant}
POST                 /products/{product}/images
DELETE               /products/{product}/images/{image}
POST                 /products/import
GET                  /products/export

GET|POST             /attributes
GET|PUT|DELETE       /attributes/{attribute}

GET|POST             /vendors
GET|PUT|DELETE       /vendors/{vendor}
POST                 /vendors/{vendor}/approve
POST                 /vendors/{vendor}/suspend
```

### Promotions
```
GET|POST             /banners
GET|PUT|DELETE       /banners/{banner}

GET|POST             /flash-sales
GET|PUT|DELETE       /flash-sales/{flashSale}
POST                 /flash-sales/{flashSale}/activate
POST                 /flash-sales/{flashSale}/end

GET|POST             /coupons
GET|PUT|DELETE       /coupons/{coupon}
GET                  /coupons/{coupon}/redemptions

GET|POST             /promotions
GET|PUT|DELETE       /promotions/{promotion}
POST                 /promotions/{promotion}/preview

GET|POST             /faqs
GET|PUT|DELETE       /faqs/{faq}
GET|POST             /faq-categories
GET|PUT|DELETE       /faq-categories/{category}

GET|POST             /cms/pages
GET|PUT|DELETE       /cms/pages/{page}
GET|POST             /cms/menus
GET|PUT|DELETE       /cms/menus/{menu}
```

### Orders & Inventory
```
GET                  /orders
GET|PUT              /orders/{order}
POST                 /orders/{order}/notes
POST                 /orders/{order}/cancel
GET                  /orders/export

GET|POST             /inventory/locations
GET|PUT|DELETE       /inventory/locations/{location}
GET                  /inventory/balances
POST                 /inventory/adjustments
GET                  /inventory/movements
GET                  /inventory/export
```

### Payments & Shipping
```
GET|POST             /payment-gateways
GET|PUT|DELETE       /payment-gateways/{gateway}
GET                  /payments
POST                 /payments/{payment}/refund
GET                  /refunds
GET|PUT              /refunds/{refund}

GET|POST             /shipping/zones
GET|PUT|DELETE       /shipping/zones/{zone}
GET|POST             /shipping/zones/{zone}/methods
GET|PUT|DELETE       /shipping/methods/{method}
GET|POST             /shipping/methods/{method}/rates
GET                  /shipments
GET|PUT              /shipments/{shipment}
POST                 /shipments/{shipment}/events

GET|POST             /shipping/providers
GET|PUT|DELETE       /shipping/providers/{provider}
POST                 /shipments/{shipment}/labels
GET                  /shipments/{shipment}/tracking
```

### Marketplace Finance
```
GET|POST             /commission/rules
GET|PUT|DELETE       /commission/rules/{rule}
GET                  /commission/order-items
GET                  /settlements
GET|PUT              /settlements/{settlement}
POST                 /settlements/{settlement}/approve
GET                  /payouts
POST                 /payouts/{payout}/retry
GET                  /wallet/accounts
GET                  /wallet/ledger
POST                 /wallet/adjustments
```

### Contact & Reports
```
GET                  /contact-messages
GET|PUT              /contact-messages/{message}
POST                 /contact-messages/{message}/assign
POST                 /contact-messages/{message}/reply

GET                  /reports/revenue
GET                  /reports/orders
GET                  /reports/products/top
GET                  /reports/Users
GET                  /reports/inventory
GET                  /reports/coupons
GET                  /reports/payments
GET                  /reports/shipping
GET                  /reports/export/{type}
GET                  /reports/exports/{jobId}
GET                  /dashboard
GET                  /audit-logs
GET                  /search/analytics
GET                  /recommendations/performance
GET|POST             /support-tickets
GET|PUT              /support-tickets/{ticket}
GET|POST             /media
GET                  /imports
GET                  /exports
```

---

## Vendor Admin API `/api/vendor/`

> All routes use `auth:vendor-api` guard + `ResolveVendorTenantMiddleware`.
> `X-Tenant-ID` header is required on every request after login.

### Auth & Workspace
```
POST   /api/vendor/auth/login              { email, password, tenant_id }
POST   /api/vendor/auth/logout
POST   /api/vendor/auth/forgot-password
POST   /api/vendor/auth/reset-password
GET    /api/vendor/auth/me
GET    /api/vendor/auth/my-tenants         (list all approved tenants for this vendor)
POST   /api/vendor/auth/switch-tenant      { tenant_id }
```

### Profile & Team
```
GET|PUT          /api/vendor/profile
GET|PUT          /api/vendor/documents
GET|POST         /api/vendor/team
GET|PUT|DELETE   /api/vendor/team/{vendorAdmin}
GET|POST         /api/vendor/roles
GET|PUT|DELETE   /api/vendor/roles/{role}
GET|PUT          /api/vendor/payout-account
```

### Products (scoped to vendor_id + current tenant)
```
GET|POST         /api/vendor/products
GET|PUT|DELETE   /api/vendor/products/{product}
POST             /api/vendor/products/{product}/submit-for-review
GET|POST         /api/vendor/products/{product}/variants
PUT|DELETE       /api/vendor/products/{product}/variants/{variant}
POST             /api/vendor/products/{product}/images
POST             /api/vendor/products/import
GET              /api/vendor/products/export
```

### Inventory (own vendor, current tenant)
```
GET              /api/vendor/inventory/balances
POST             /api/vendor/inventory/adjustments
GET              /api/vendor/inventory/movements
```

### Orders (only items belonging to this vendor)
```
GET              /api/vendor/orders
GET              /api/vendor/orders/{order}
POST             /api/vendor/orders/{order}/fulfill   (mark shipped + tracking)
GET              /api/vendor/orders/export
```

### Vendor Fulfillment, Refunds & Support
```
GET              /api/vendor/shipments
GET              /api/vendor/shipments/{shipment}
POST             /api/vendor/shipments/{shipment}/tracking
GET              /api/vendor/refunds
GET              /api/vendor/refunds/{refund}
POST             /api/vendor/refunds/{refund}/respond
GET              /api/vendor/returns
GET              /api/vendor/returns/{return}
GET|POST         /api/vendor/support-tickets
GET              /api/vendor/support-tickets/{ticket}
```

### Vendor Finance
```
GET              /api/vendor/commission
GET              /api/vendor/settlements
GET              /api/vendor/settlements/{settlement}
GET              /api/vendor/payouts
GET              /api/vendor/payout-account
PUT              /api/vendor/payout-account
```

### Analytics
```
GET              /api/vendor/dashboard
GET              /api/vendor/reports/revenue
GET              /api/vendor/reports/products/top
```

---

## User API `/api/user/v1/`

### Auth & OTP (owned by the Auth module — operates on the User model)
```
POST   /auth/register
POST   /auth/login
POST   /auth/logout
POST   /auth/forgot-password
POST   /auth/reset-password
POST   /auth/social/{provider}        (Google / Apple / Facebook → JWT)
POST   /auth/.../request-otp          (phone change, phone verification)
POST   /auth/.../confirm-otp
DELETE /account                        (self-delete → deleted_by_user_at + logout)
```

### Profile / preferences (User module — `/me` surface)
```
GET    /me/get                         (profile + stamps last_login_at)
POST   /me/update                      (name / phone)
POST   /me/update-image                (profile image upload)
POST   /me/update-language             (preferable_language)
POST   /me/update-preferences          (UI preferences)
POST   /me/update-fcm-token            (register FCM device token)
```

### Addresses
```
GET|POST             /addresses
GET|PUT|DELETE       /addresses/{address}
```

### Catalog Browsing
```
GET                  /products/{slug}        product detail with variants
```

### Wishlist
```
GET                  /wishlist
POST                 /wishlist/items          { variant_id }
DELETE               /wishlist/items/{variant}
POST                 /wishlist/items/{variant}/move-to-cart
```

### Cart
```
GET                  /cart
POST                 /cart/items              { variant_id, quantity }
PUT                  /cart/items/{item}       { quantity }
DELETE               /cart/items/{item}
POST                 /cart/coupon             { code }
DELETE               /cart/coupon
POST                 /cart/shipping-estimate  { address }
```

### Checkout & Orders
```
POST                 /checkout
GET                  /orders
GET                  /orders/{order}
POST                 /orders/{order}/cancel
POST                 /orders/{order}/returns
GET                  /returns
GET                  /returns/{return}
POST                 /refunds/{refund}/wallet
```

### Payments
```
POST                 /orders/{order}/pay     { payment_gateway }
GET                  /payment/methods
```

### Shipment Tracking
```
GET                  /orders/{order}/shipments
GET                  /shipments/{shipment}/tracking
```

### Reviews, Wallet & Loyalty
```
GET|POST             /reviews
GET|PUT|DELETE       /reviews/{review}
POST                 /reviews/{review}/helpful
GET                  /wallet
GET                  /wallet/ledger
GET                  /loyalty
GET                  /store-credit
```

### Notifications & Support
```
GET                  /notifications
POST                 /notifications/{id}/read
PUT                  /notification-settings
GET|POST             /support-tickets
GET                  /support-tickets/{ticket}
POST                 /support-tickets/{ticket}/messages
```

---

## Storefront Endpoints `/api/user/v1/` (unauthenticated — no `auth:user-api` middleware)

These catalog/storefront endpoints live in `user-api.php` but are reachable
without authentication:

```
GET    /categories                   category tree
GET    /categories/{slug}            single category + products
GET    /brands                       brand list
GET    /products                     paginated product list (filters: category, brand, price, attributes, in_stock, sort)
GET    /products/{slug}              product detail with variants and images
GET    /search?q=keyword             product search
GET    /search/suggestions?q=keyword autocomplete
GET    /recommendations/{placement}  related/trending/frequently-bought
GET    /flash-sales/active           current active flash sale
GET    /banners/{placement}          active banners for a placement
GET    /cms/pages/{slug}             published CMS page
GET    /cms/menus/{key}              published menu
GET    /reviews/products/{product}   public review list
GET    /faqs                         FAQ list
GET    /faqs/{id}                    single FAQ
GET    /faq-categories               FAQ category list
POST   /contact-messages             submit a contact inquiry
GET    /configs                      public storefront configuration
GET    /area/countries               country list
GET    /area/states?country_id=1     state list
GET    /area/cities?state_id=1       city list
```

---

## Webhook Endpoints

Webhooks are public routes with signature verification middleware:

```
POST   /webhooks/stripe
POST   /webhooks/paypal
POST   /webhooks/tap
POST   /webhooks/paymob
POST   /webhooks/shipping/{carrier}
```

Each webhook route applies `VerifyWebhookSignature` middleware specific to
the provider, then stores the raw event and dispatches a queued job.

---

## HTTP Status Code Reference

| Code | Meaning |
|---|---|
| 200 | Success |
| 201 | Created |
| 401 | Unauthenticated |
| 403 | Forbidden (insufficient permissions) |
| 404 | Not found (also used for cross-tenant resource requests) |
| 422 | Validation failure |
| 429 | Rate limit exceeded |
| 502 | Payment gateway error |
| 503 | Service temporarily unavailable |
