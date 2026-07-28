# User Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## User Registration & Onboarding

```mermaid
flowchart TD
  A[Visitor lands on tenant storefront] --> B{Has account?}
  B -->|no| C[POST /api/user/v1/auth/register]
  C --> D[Validate: email/phone unique per tenant]
  D --> E[Create User with tenant_id]
  E --> F[Optional: send welcome email]
  F --> G[Return JWT]
  B -->|yes| H[POST /api/user/v1/auth/login]
  H --> I[Verify identity + password for this tenant]
  I --> G
  G --> J[User is authenticated]
  J --> M[Begin shopping — cart created for authenticated user]
```

> Registration, login, logout, OTP, password reset, and social login are owned
> by the **Auth** module (`Modules\Auth`) and operate on the `User` model
> defined in `Modules\User`. All tokens are **JWT**.

## User Profile

Users manage their profile via the User module's `/me` surface:
```
GET    /api/user/v1/me/get          → current profile (also stamps last_login_at)
POST   /api/user/v1/me/update       → update name / phone
POST   /api/user/v1/me/update-image → upload profile image
POST   /api/user/v1/me/update-language → set preferable_language
POST   /api/user/v1/me/update-preferences → UI preferences
```
Account self-delete lives in the Auth module and stamps `deleted_by_user_at`.

## Address Management

Addresses are stored in `user_addresses` and managed as a self-service surface
under `/me/addresses` on the User module's `user-api` routes (added
`029-user-audit`). All queries are owner-scoped to the authenticated customer —
a foreign address id returns **404, never 403**:
```
GET    /api/user/v1/me/addresses                          → list own addresses
POST   /api/user/v1/me/addresses                          → create address
GET    /api/user/v1/me/addresses/{address}                → show one of own
PUT    /api/user/v1/me/addresses/{address}                → update
DELETE /api/user/v1/me/addresses/{address}                → remove (clears default pointer if it was a default)
POST   /api/user/v1/me/addresses/{address}/set-default-shipping
POST   /api/user/v1/me/addresses/{address}/set-default-billing
```

Address fields (actual `user_addresses` columns): `type` (`UserAddressType`
enum: HOME/WORK/OTHER), `label`, `phone`, `address` (single line), `latitude`,
`longitude`, `city_id`, `state_id`, `country_id`, `postal_code`. `tenant_id` is
resolved from the user's own record (never the request body).

Defaults are not per-row flags on `user_addresses`. Each user carries two
pointer columns on `users` — `default_shipping_address_id` and
`default_billing_address_id` — that reference `user_addresses.id`. Because each
default is a single column, a user can point at exactly one shipping and one
billing address, so the "one default each" invariant is structural and requires
no clear-others step. Selecting a default is done via
`UserAddress::setAsDefaultShipping()` / `setAsDefaultBilling()`, which update
the relevant pointer on the owning user. Deleting an address that is currently a
default clears the corresponding pointer to `null` in the same transaction (no
dangling pointer; the delete is never blocked) — per the `029-user-audit`
Clarifications.

## User Commerce Journey

```
Register / Login
  ↓
Browse catalog (public API — no auth)
  ↓
Add to wishlist (auth required)
  ↓
Add to cart (auth required)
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
| `carts` | ✓ | ✗ (authenticated users only) |
| `orders` | ✓ | ✓ (nullable for guests) |
| `coupon_redemptions` | ✓ | ✓ |
| `contact_messages` | ✓ | ✓ (nullable) |

## Tenant Admin View of Users

```
GET  /api/tenant/v1/users           → paginated User list (auto-scoped to tenant_id) with filters
GET  /api/tenant/v1/users/{user}    → User detail
PUT  /api/tenant/v1/users/{user}    → update name/phone/status
POST /api/tenant/v1/users/{user}/toggle-is-active → activate/deactivate
```

Platform admins can view Users cross-tenant via `/api/admin/v1/users` and
per-tenant via `/api/admin/v1/users/tenant/{tenantId}`.

> **Tenant isolation:** wrong-tenant requests return **404, never 403**.

## Notification Preferences

Users control which notification types and channels they receive:
```
GET  /api/user/notification-settings        → current settings
PUT  /api/user/notification-settings        → update preferences
```

Transactional notifications (order confirmation, payment, shipment) cannot
be disabled — they are required for legal and operational reasons.
