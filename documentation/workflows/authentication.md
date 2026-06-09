# Authentication Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Guards Summary

| Guard | Model | Login Fields | Token |
|---|---|---|---|
| `admin` | `Admin` | email + password | Sanctum |
| `tenant-admin` | `TenantAdmin` | email + password (tenant-scoped) | Sanctum |
| `api` (customer) | `User` | email + password, social, phone OTP | Sanctum |

## Platform Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant AuthController
  participant AuthService
  participant Admin
  participant Sanctum

  Client->>AuthController: POST /api/admin/auth/login { email, password }
  AuthController->>AuthService: login(credentials)
  AuthService->>Admin: findByEmail(email)
  AuthService->>Admin: verifyPassword(password)
  AuthService->>Admin: checkStatus (must be active)
  AuthService->>Sanctum: createToken(admin, 'admin-token')
  AuthService-->>AuthController: AdminResource + token
  AuthController-->>Client: 200 { data: { admin, token } }
```

Failures:
- Email not found or wrong password → **401** (same message for both — no enumeration)
- Admin is inactive/suspended → **403**
- Too many attempts → **429**

## Tenant Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant ResolveTenant
  participant AuthController
  participant AuthService
  participant TenantAdmin

  Client->>ResolveTenant: POST /api/tenant/auth/login (+ X-Tenant-ID header or subdomain)
  ResolveTenant->>ResolveTenant: Resolve tenant → set app('current_tenant')
  ResolveTenant->>AuthController: Forward request
  AuthController->>AuthService: login(credentials, tenant_id)
  AuthService->>TenantAdmin: findByEmail(email) WHERE tenant_id = ?
  AuthService->>TenantAdmin: verifyPassword + checkStatus
  AuthService-->>AuthController: TenantAdminResource + token
  AuthController-->>Client: 200 { data: { admin, token } }
```

Key difference: tenant must be resolved before authentication so the query
is scoped to `tenant_admins.tenant_id`.

## Vendor Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant VendorAuthController
  participant VendorAuthService
  participant VendorAdmin
  participant TenantVendor
  participant Sanctum

  Client->>VendorAuthController: POST /api/vendor/auth/login { email, password, tenant_id }
  VendorAuthController->>VendorAuthService: login(credentials, tenant_id)

  VendorAuthService->>VendorAdmin: findByEmail(email)
  VendorAuthService->>VendorAdmin: verifyPassword + checkStatus = active

  VendorAuthService->>TenantVendor: exists WHERE vendor_id = ? AND tenant_id = ? AND status = approved
  TenantVendor-->>VendorAuthService: approved / not found

  alt not approved
    VendorAuthService-->>Client: 403 Vendor not approved for this tenant
  else approved
    VendorAuthService->>Sanctum: createToken(vendorAdmin, 'vendor-token', meta: tenant_id)
    VendorAuthService-->>VendorAuthController: VendorAdminResource + token
    VendorAuthController-->>Client: 200 { data: { vendor_admin, token } }
  end
```

### Switching Tenant Workspace

```mermaid
sequenceDiagram
  participant Client
  participant VendorAuthController
  participant TenantVendor

  Client->>VendorAuthController: POST /api/vendor/auth/switch-tenant { tenant_id } (with current token)
  VendorAuthController->>TenantVendor: validate approved for new tenant
  VendorAuthController->>Sanctum: createToken(vendorAdmin, 'vendor-token', meta: new_tenant_id)
  VendorAuthController-->>Client: 200 { new_token }
```

Vendor admin can hold **multiple simultaneous tokens** for different tenants.
Each token is scoped to exactly one tenant workspace.

### Per-Request Vendor Tenant Validation

Every `auth:vendor` request runs `ResolveVendorTenantMiddleware`:
```php
$vendorAdmin = auth('vendor')->user();
$tenantId    = request()->header('X-Tenant-ID');

TenantVendor::query()
    ->where('vendor_id', $vendorAdmin->vendor_id)
    ->where('tenant_id', $tenantId)
    ->where('status', 'approved')
    ->firstOrFail();  // 403 if not found

app()->instance('current_tenant', Tenant::findOrFail($tenantId));
```

## Customer Login & Registration

```mermaid
sequenceDiagram
  participant Client
  participant ResolveTenant
  participant AuthController
  participant AuthService
  participant User
  participant Sanctum

  Client->>ResolveTenant: POST /api/auth/login
  ResolveTenant->>ResolveTenant: Resolve tenant
  AuthController->>AuthService: login(credentials, tenant_id)
  AuthService->>User: findByEmailAndTenant(email, tenant_id)
  AuthService->>User: verifyPassword + checkStatus
  AuthService->>Sanctum: createToken(user, 'user-token')
  AuthService-->>AuthController: UserResource + token
  AuthController-->>Client: 200 { data: { user, token } }
```

Registration creates a `User` record with `tenant_id = currentTenantId()`.

## OTP & Password Reset

```
POST /api/admin/auth/forgot-password   { email }
  → Generate OTP, store in admin_o_t_ps (expires 10 min)
  → Email OTP to admin

POST /api/admin/auth/reset-password    { email, otp, password, password_confirmation }
  → Verify OTP (not expired, not used)
  → Update admin password
  → Invalidate all existing tokens
```

Same flow for tenant admin and customer password reset on their respective routes.

## Token Strategy

- Access tokens have no built-in Sanctum expiry by default. Implement expiry
  via `tokenable` timestamps or a custom middleware that checks `created_at`.
- Recommended token TTL: **24 hours** for admins, **7 days** for customers.
- On logout: `$user->currentAccessToken()->delete()`.
- On password reset: `$user->tokens()->delete()` (invalidate all sessions).

## Security Rules

- Rate limit login endpoints: `throttle:5,1` (5 attempts per minute per IP)
- Rate limit OTP endpoints: `throttle:3,10` (3 attempts per 10 minutes per IP)
- Never reveal whether an email address exists in reset/forgot-password responses
- All OTPs are single-use and expire in 10 minutes
- Store OTP hashed, not plain text
