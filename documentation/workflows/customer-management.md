# User Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## User Registration & Onboarding

```mermaid
flowchart TD
  A[Visitor lands on tenant storefront] --> B{Has account?}
  B -->|no| C[POST /api/user/auth/register]
  C --> D[Validate: email unique per tenant]
  D --> E[Create User with tenant_id]
  E --> F[Optional: send welcome email]
  F --> G[Return Sanctum token]
  B -->|yes| H[POST /api/user/auth/login]
  H --> I[Verify email + password for this tenant]
  I --> G
  G --> J[User is authenticated]
  J --> K{Guest cart exists?}
  K -->|yes| L[Merge guest cart into authenticated cart]
  K -->|no| M[Begin shopping]
  L --> M
```

## User Profile

Users manage their profile via:
```
GET  /api/user/auth/me          → current profile
PUT  /api/user/profile          → update name, phone, image, date_of_birth
DELETE /api/user/account        → request account deletion (soft-delete + anonymize)
```

## Address Management

```
GET    /api/user/addresses                  → list all addresses
POST   /api/user/addresses                  → create address
PUT    /api/user/addresses/{address}        → update address
DELETE /api/user/addresses/{address}        → soft-delete
```

Address fields: label (home/work/other), first_name, last_name, phone,
address_line_1, address_line_2, city_id, state_id, country_id, postal_code,
is_default_billing, is_default_shipping.

Exactly one address per User per tenant can have `is_default_billing = true`
and one with `is_default_shipping = true` (enforced by observer or service logic).

## User Commerce Journey

```
Register / Login
  ↓
Browse catalog (public API — no auth)
  ↓
Add to wishlist (auth required)
  ↓
Add to cart (auth or guest)
  ↓
Apply coupon (server-side validation)
  ↓
Select shipping method
  ↓
Checkout → create order
  ↓
Pay via configured gateway
  ↓
Receive order confirmation email + notification
  ↓
Track shipment
  ↓
Receive delivery notification
  ↓
Request refund if needed
```

## User Data Owned Records

All User records include both `tenant_id` and `user_id`:

| Table | `tenant_id` | `user_id` |
|---|---|---|
| `users` | ✓ | self |
| `user_addresses` | ✓ | ✓ |
| `wishlists` | ✓ | ✓ |
| `carts` | ✓ | ✓ (nullable for guests) |
| `orders` | ✓ | ✓ (nullable for guests) |
| `coupon_redemptions` | ✓ | ✓ |
| `contact_messages` | ✓ | ✓ (nullable) |

## Tenant Admin View of Users

```
GET  /api/tenant/users           → paginated User list with filters
GET  /api/tenant/users/{user}    → User detail + order history
PUT  /api/tenant/users/{user}    → update status (block/unblock)
```

Platform admins can view Users cross-tenant via `/api/admin/users`.

## Notification Preferences

Users control which notification types and channels they receive:
```
GET  /api/user/notification-settings        → current settings
PUT  /api/user/notification-settings        → update preferences
```

Transactional notifications (order confirmation, payment, shipment) cannot
be disabled — they are required for legal and operational reasons.
