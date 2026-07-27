# 04 — Authentication & Authorization

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Authentication Guards

The project uses **four dedicated Laravel guards** — one per actor type. All
four are **JWT** guards (`PHPOpenSourceSaver\JWTAuth`), **not** Sanctum.

| Guard | Model | Table | Token Driver |
|---|---|---|---|
| `admin-api` | `Admin` | `admins` | JWT |
| `tenant-api` | `TenantAdmin` | `tenant_admins` | JWT |
| `vendor-api` | `VendorAdmin` | `vendor_admins` | JWT |
| `user-api` | `User` | `users` | JWT |

```php
// config/auth.php (implemented)
'guards' => [
    'admin-api'  => ['driver' => 'jwt', 'provider' => 'admins'],
    'tenant-api' => ['driver' => 'jwt', 'provider' => 'tenant-admins'],
    'vendor-api' => ['driver' => 'jwt', 'provider' => 'vendor-admins'],
    'user-api'   => ['driver' => 'jwt', 'provider' => 'users'],
],
```

Middleware aliases:
- `auth:admin-api` — platform admin routes
- `auth:tenant-api` — tenant admin routes
- `auth:vendor-api` — vendor admin routes
- `auth:user-api` — User routes

> **Implementation status:** All four guards' authentication (login, logout,
> refresh, profile, change-password, OTP password reset, FCM, account
> self-service) is fully implemented in `Modules\Auth`. The vendor multi-tenant
> workspace switching and per-request `ResolveVendorTenantMiddleware` described
> below are **planned but not yet built** — vendor auth today is vendor-scoped
> (`vendor_id` from the model), not tenant-scoped.

---

## Authentication Flow per Actor

### Platform Admin
- Login via `{ identity, password }` (`POST /api/admin/v1/auth/login`); `identity`
  is email **or** username.
- JWT issued — no tenant context.
- Throttling via `login_attempts`/`last_failed_login_at`/`blocked` (block after
  3 fails — normalized across all four guards in `026-auth-audit`, formerly 5
  for admin/vendor; the user guard gained lockout here too). Route-level
  `throttle:5,1` middleware also guards login/forgot-password/OTP endpoints.
- Password reset via email OTP; change-password via old+new; account self-delete deactivates.

### Tenant Admin
- Login via `{ identity, password }` (`POST /api/tenant/v1/auth/login`); `identity`
  is email **or** username.
- **No tenant resolution middleware runs before login** — the tenant context is the
  admin's own `tenant_id` column. `tenant_id` is never in the request body.
- JWT issued; throttling mirrors admin.
- Password reset via email OTP; change-password; soft-delete (`deleted_by_user_at`).

### Vendor Admin *(dedicated guard — implemented)*
- Login via `{ identity, password }` (`POST /api/vendor/v1/auth/login`); `identity` is email.
- **Vendor-scoped**, not tenant-scoped: `vendor_id` comes from the model's own relation.
  The multi-tenant `tenant_id`-in-payload + `tenant_vendors` approval-at-login flow
  described further below is **planned, not yet built**.
- JWT issued; throttling mirrors tenant (`>=3` fails/5min → 429; `>=5` → blocked).
- Password reset via email OTP; change-password; soft-delete (`deleted_by_user_at`).

### User (User)
- Login via `{ identity, password }` (`POST /api/user/v1/auth/login`); `identity`
  is email **or** phone (phone login gated by `user_auth.user.phone_login_enabled`).
- Social login via OAuth providers (stored in `user_auth_providers`).
- JWT issued; password reset via email/phone OTP; change-password; soft-delete.

---

## Authorization Strategy

### Platform Admin — RBAC
- Assigned one or more `roles` from `roles` table
- Each role has permission keys from each module's `acl.php`
- Check: `$admin->hasPermission('tenants.suspend')`
- Super-admin role bypasses all permission checks

**Sample platform admin permissions:**
```
tenants.show / create / update / destroy / suspend
admins.show / create / update / destroy
users.show / update / destroy
vendors.show / suspend / activate   (platform-level vendor control)
products.show / destroy             (moderation)
orders.show
payments.show / refund
reports.view
```

### Tenant Admin — Tenant RBAC
- Assigned `tenant_roles` (scoped to their tenant)
- Tenant owner (`is_owner = true`) bypasses all tenant permission checks
- Cannot grant permissions they don't hold themselves

**Sample tenant admin permissions:**
```
catalog.categories / brands / products.show / create / update / destroy / publish
catalog.vendors.show / approve / reject / suspend / commission.update
inventory.show / adjust / export
orders.show / update / cancel / export
coupons.show / create / update / destroy
payments.show / refund
shipping.zones.manage / shipments.update
reviews.approve / reject / respond
returns.show / approve / refund
faqs.manage
contact_messages.view / assign / reply
banners.manage
flash_sales.manage
settings.manage
reports.view
```

### Vendor Admin — Vendor RBAC
- Vendor owner (`is_owner = true`) has full access within their vendor
- Other vendor admins are assigned `vendor_roles` (scoped to the vendor org)
- Authorization is dual-scoped: checks `vendor_id` ownership **and** tenant approval
- Cannot access any data on a tenant where `tenant_vendors.status != approved`

**Sample vendor admin permissions:**
```
vendor.products.show / create / update / destroy / publish
vendor.inventory.show / adjust
vendor.orders.show / fulfill
vendor.payouts.show
vendor.profile.update
vendor.team.manage
vendor.documents.manage
```

### User — Ownership-Based Authorization
- No RBAC — ownership IS the authorization
- Policies check `model.user_id === auth()->id()` AND `model.tenant_id === tenant('id')`

---

## Middleware Stack

### Platform Admin Routes (`admin-api.php`)
```
api → auth:admin-api → permission:key
```

### Tenant Admin Routes (`tenant-api.php`)
```
api → InitializeTenancyByDomainOrSubdomain/InitializeTenancyByRequestData → auth:tenant-api → TenantPermissionMiddleware:key
```

### Vendor Admin Routes (`vendor-api.php`) *(new)*
```
api → auth:vendor-api → ResolveVendorTenantMiddleware → VendorPermissionMiddleware:key
```

`ResolveVendorTenantMiddleware`:
1. Get `vendor_admin` from `auth('vendor')->user()`
2. Resolve tenant from `X-Tenant-ID` header
3. Verify `tenant_vendors WHERE vendor_id = ? AND tenant_id = ? AND status = approved`
4. Call `tenancy()->initialize($tenant)` and activate `BelongsToTenant` trait

### User Routes (`user-api.php`)
```
api → tenancy initialization middleware → auth:user-api → policy check
```

### Public Routes (unauthenticated, served via `user-api.php` without `auth:user-api`)
```
api → tenancy initialization middleware → throttle
```

---

## Tenant Resolution — All Actors Summary

| Actor | How Tenant Is Resolved |
|---|---|
| Platform Admin | No tenant — cross-tenant by default |
| Tenant Admin | `X-Tenant-ID` header / subdomain / domain (pre-auth) |
| **Vendor Admin** | `X-Tenant-ID` header, validated against approved `tenant_vendors` (post-auth) |
| User | `X-Tenant-ID` header / subdomain / domain (pre-auth) |
| Public | Subdomain / domain / `X-Tenant-ID` header |

---

## Vendor Multi-Tenant Context Management

> ⚠️ **Planned, not yet implemented.** Vendor auth today is vendor-scoped only
> (`vendor_id` from the model). The `tenant_id`-in-payload login, `switch-tenant`,
> `my-tenants`, and per-request `ResolveVendorTenantMiddleware` flows below are
> the intended future design for when vendors operate across multiple tenants.

A vendor admin can be active on multiple tenants. The flow:

```
Vendor admin logs in to TenantA:
  POST /api/vendor/auth/login { email, password, tenant_id: 1 }
  → Token A issued (scoped to tenant 1)

Same vendor admin logs in to TenantB (separate session):
  POST /api/vendor/auth/login { email, password, tenant_id: 2 }
  → Token B issued (scoped to tenant 2)

Or switch from within an active session:
  POST /api/vendor/auth/switch-tenant { tenant_id: 2 }
  → New token issued for tenant 2
  → Old token for tenant 1 remains valid (can be revoked separately)

List available tenants:
  GET /api/vendor/auth/my-tenants
  → [{ tenant_id: 1, name: "Acme Store", status: "approved" },
     { tenant_id: 2, name: "Beta Shop",  status: "approved" }]
```

---

## Vendor Product Publication Authorization

Product visibility on a tenant storefront depends on **three** conditions:

1. `tenant_vendors.status = approved` (vendor is active on this tenant)
2. `products.vendor_id` belongs to the authenticated vendor
3. `products.status = active` AND `products.published_at <= NOW()`

If the tenant has `vendor_product_auto_publish = false`, an additional condition:
4. `products.tenant_approval_status = approved` (tenant admin approved publication)

---

## ACL Config Structure — Vendor Module

```php
// Modules/Vendor/config/acl.php  (vendor-level permissions)
return [
    'vendor_products' => [
        'name' => 'vendor::app.products.label',
        'sort' => 10,
        'permissions' => [
            ['key' => 'vendor.products.show',    'name' => '...'],
            ['key' => 'vendor.products.create',  'name' => '...'],
            ['key' => 'vendor.products.update',  'name' => '...'],
            ['key' => 'vendor.products.destroy', 'name' => '...'],
            ['key' => 'vendor.products.publish', 'name' => '...'],
        ],
    ],
    'vendor_orders' => [ ... ],
    'vendor_team'   => [ ... ],
];
```

---

## Security Considerations

1. **Rate limiting**: `throttle:5,1` on all auth login endpoints; `throttle:3,10` on OTP
2. **Vendor tenant validation**: Every `auth:vendor-api` request validates the current tenant
   context against `tenant_vendors` — not just at login
3. **Token isolation**: A vendor token for Tenant A cannot be used to access Tenant B data
4. **Privilege escalation**: Vendor admins cannot approve their own vendor application
5. **Privilege escalation**: Tenant admins cannot grant vendor permissions beyond what
   the `tenant_vendors` relationship allows
6. **Cross-vendor isolation**: Vendor A's products/orders are never visible to Vendor B's
   admin even on the same tenant
7. **Active-status enforcement**: only `vendor_admins.status = active` rows match in auth lookups (no soft deletes are used)
8. **Email enumeration**: Login errors never reveal whether email exists
9. **Payout credential encryption**: `vendor_payout_accounts.external_account_reference`
   stored encrypted at rest
