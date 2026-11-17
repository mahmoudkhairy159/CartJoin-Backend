# User Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.


## Central customer cutover — 17 November 2026

Customer identity is global: one credential account works across eligible storefronts. `users.tenant_id` is immutable nullable first-registration attribution only; origin deletion sets it null and preserves the account. Never use signup origin for commerce scope. The global customer JWT identifies the person; every private request independently validates its trusted storefront and local relationship. Missing/conflicting context and local denial return 404. Automatic cross-domain browser SSO is not implemented.

`tenant_customers` is unique per tenant/customer and holds local access state and default addresses. Login/authorized requests create it idempotently without resetting restrictions. Tenant operators change local flags only; deletion revokes local access while preserving identity and history. Merchant-created accounts require ownership-verified password setup. Tenant identity imports are prohibited; trusted platform imports preserve origin.

Identity uniqueness and lookup are global. Ambiguity fails closed, provider sign-in requires an already-linked identity, and email matches never silently link credentials. Migration preflight rejects collisions without automatic merges. Verified guest claims reuse existing central accounts without changing credentials or origin.

Commerce, addresses, wallet, rewards and groups remain tenant-owned. Notifications carry private tenant scope or explicitly global null scope; deleting a store deletes its private notifications. Lists, exports and acquisition metrics use store relationships; signup-origin metrics are separately named. This section supersedes older tenant-owned customer identity descriptions below. Staff and vendor guards are unchanged.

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
