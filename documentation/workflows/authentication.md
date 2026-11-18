# Authentication Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and manage only their assigned vendor's data. Vendors are global organizations that can be approved onto one or more tenants. All architecture, workflows, permissions, and module planning must respect these relationships.


## Central customer cutover — 17 November 2026

Platform-first customers can now register with a verified phone and recover their password without choosing a store. See [the complete flow and API contract](../global-customer-registration.md). A successful signup issues the central session with null first-registration tenant attribution; store relationships are created only on later authorized store access. Verification delivery currently uses explicit private test adapters; live activation is separate.

Customer identity is global: one credential account works across eligible storefronts. `users.tenant_id` is immutable nullable first-registration attribution only; origin deletion sets it null and preserves the account. Never use signup origin for commerce scope. The global customer JWT identifies the person; every private request independently validates its trusted storefront and local relationship. Missing/conflicting context and local denial return 404. Automatic cross-domain browser SSO is not implemented.

`tenant_customers` is unique per tenant/customer and holds local access state and default addresses. Login/authorized requests create it idempotently without resetting restrictions. Tenant operators change local flags only; deletion revokes local access while preserving identity and history. Merchant-created accounts require ownership-verified password setup. Tenant identity imports are prohibited; trusted platform imports preserve origin.

Identity uniqueness and lookup are global. Ambiguity fails closed, provider sign-in requires an already-linked identity, and email matches never silently link credentials. Migration preflight rejects collisions without automatic merges. Verified guest claims reuse existing central accounts without changing credentials or origin.

Commerce, addresses, wallet, rewards and groups remain tenant-owned. Notifications carry private tenant scope or explicitly global null scope; deleting a store deletes its private notifications. Lists, exports and acquisition metrics use store relationships; signup-origin metrics are separately named. This section supersedes older tenant-owned customer identity descriptions below. Staff and vendor guards are unchanged.

## Guards Summary

All four guards use **JWT** (`PHPOpenSourceSaver\JWTAuth`), defined in `config/auth.php` — **not** Sanctum.

| Guard | Model | Provider | Login field | Identity resolution |
|---|---|---|---|---|
| `admin-api` | `Admin` | `admins` | `identity` | email **or** username |
| `tenant-api` | `TenantAdmin` | `tenant-admins` | `identity` | email **or** username |
| `vendor-api` | `VendorAdmin` | `vendor-admins` | `identity` | email |
| `user-api` | `User` | `users` | `identity` | email **or** phone (config: `user_auth.user.phone_login_enabled`) |

Every login endpoint is `POST /api/<guard>/v1/auth/login` with body
`{ "identity": "...", "password": "..." }`. **`tenant_id`/`vendor_id` are never
in the request body** — they come from the authenticated model's own relation.

## Common login pipeline

All four guards share the same shape (`User\AuthController` is the canonical
template; Admin/Tenant/Vendor mirror it):

```
Controller::login(LoginRequest)
  → AuthService::login($credentials)        // throws typed exceptions
      ├─ resolve user by identity (email/username/phone)
      ├─ pre-flight checks (blocked / deleted / throttle) → throw on fail
      ├─ Auth::guard($guard)->attempt([...])  // JWT attempt
      ├─ on fail: increment login_attempts, stamp last_failed_login_at
      ├─ post-flight checks (blocked / inactive) → logout + throw
      └─ return ['<actorKey>' => $model, 'token' => $jwt, 'expires_in_minutes' => TTL]
  → Controller wraps in Resource + ApiResponseTrait::successResponse
```

Error codes thrown by services and mapped in the controller's `match($e->getCode())`:

| Code | Meaning |
|---|---|
| 401 | Invalid credentials (identity not found OR wrong password — same message) |
| 400 | Account blocked / soft-deleted |
| 403 | Account inactive |
| 429 | Temporarily blocked (too many failed attempts) |

## Platform Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant AuthController
  participant AuthService
  participant AdminRepository
  participant JWT

  Client->>AuthController: POST /api/admin/v1/auth/login { identity, password }
  AuthController->>AuthService: login({ identity, password })
  AuthService->>AdminRepository: findByIdentity(identity)
  AuthService->>AuthService: validateAdminForLogin (blocked / throttle)
  AuthService->>JWT: guard('admin-api')->attempt(email, password)
  alt invalid
    AuthService-->>AuthController: throw 401
  else ok
    AuthService-->>AuthController: { admin, token, expires_in_minutes }
    AuthController-->>Client: 200 { data: { admin, token, expires_in_minutes } }
  end
```

Throttling (`026-auth-audit`, normalized across all four guards):
`login_attempts >= 5` → **429 temporarily blocked** for 2 minutes
(`LOGIN_LOCKOUT_MINUTES`), then the counter auto-clears so the actor can
retry. Failed passwords never set `blocked = 1` — that flag is reserved for
permanent admin/security blocks (400 until manually unblocked). Login routes
also carry `throttle:10,1` (per-IP, above the 5-attempt account lockout so the
temporary 429 is reachable); forgot-password / resend-OTP / OTP-verify keep
`throttle:5,1`.

## Tenant Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant AuthController
  participant AuthService
  participant TenantAdminRepository

  Client->>AuthController: POST /api/tenant/v1/auth/login { identity, password }
  AuthController->>AuthService: login({ identity, password })
  AuthService->>TenantAdminRepository: findByIdentity(identity)
  AuthService->>AuthService: validate (blocked / deleted / throttle)
  AuthService->>AuthService: guard('tenant-api')->attempt(...)
  AuthService-->>AuthController: { tenant_admin, token, expires_in_minutes }
  AuthController-->>Client: 200 { data: { tenant_admin, token, expires_in_minutes } }
```

The tenant context is the admin's own `tenant_id` — **no** tenant resolution
middleware runs before login, and **no** `tenant_id` is sent in the body. Wrong
identity / wrong password both return 401 (no enumeration).

## Vendor Admin Login

```mermaid
sequenceDiagram
  participant Client
  participant AuthController
  participant AuthService
  participant VendorAdminRepository

  Client->>AuthController: POST /api/vendor/v1/auth/login { identity, password }
  AuthController->>AuthService: login({ identity, password })
  AuthService->>VendorAdminRepository: findByIdentity(identity)
  AuthService->>AuthService: validateVendorAdminForLogin (blocked / deleted / throttle)
  AuthService->>AuthService: guard('vendor-api')->attempt(email, password)
  AuthService-->>AuthController: { vendor_admin, token, expires_in_minutes }
  AuthController-->>Client: 200 { data: { vendor_admin, token, expires_in_minutes } }
```

Vendor admin is **vendor-scoped**, not tenant-scoped: the `vendor_id` comes from
the model's own relation. Throttling mirrors the other guards (`login_attempts
>= 5` within 2 min → 429 temporary cool-down; `blocked` is permanent
admin/security action only). Self-delete sets `deleted_by_user_at`.

## User Login

```mermaid
sequenceDiagram
  participant Client
  participant AuthController
  participant AuthService
  participant UserRepository

  Client->>AuthController: POST /api/user/v1/auth/login { identity, password }
  AuthController->>AuthService: login({ identity, password })
  AuthService->>AuthService: normalize identity (PhoneNormalizer)
  AuthService->>UserRepository: findByIdentity(email|phone)
  AuthService->>AuthService: guard('user-api')->attempt(phone|email, password)
  AuthService-->>AuthController: { user, token, expires_in_minutes }
  AuthController-->>Client: 200 { data: { user, token, expires_in_minutes } }
```

User login is the only guard supporting phone login (gated by
`user_auth.user.phone_login_enabled` / `dual_login_enabled`). Social login
(`POST /auth/social-login`) and phone-change flows exist on the user guard only.

## OTP & Password Reset

Same shape on all four guards (OTP stores are per-actor: `admin_otps`,
`tenant_admin_otps`, `vendor_admin_otps`, `o_t_ps`):

```
POST /<guard>/v1/forgot-password   { email }   (user: { identity })
  → AuthService::sendForgotPasswordOtp → OtpDispatchTrait generates 6-digit code,
    stores via the guard's OTP repository, notifies via the guard's reset-OTP class.
  → returns 200 (always — never reveal whether email exists)

POST /<guard>/v1/resend-otp-code   { email }
POST /<guard>/v1/verify-otp-code   { email, code }     (non-consuming check)
POST /<guard>/v1/reset-password    { email, code, password, password_confirmation }
  → verify OTP, set new password, purge all OTPs for the actor
```

OTP lifecycle: 6-digit code, 5-minute expiry, single use, invalidated on reset.
Admin / tenant / vendor OTPs flow through the generic `OtpDispatchTrait`; the
user guard uses its purpose-scoped `OtpService` (`Otp_purpose` enum) because it
also powers phone verification and phone-change.

## Account self-service (auth required)

| Action | Admin | Tenant | Vendor | User |
|---|---|---|---|---|
| Get profile | `GET /auth/get-info` | `GET /auth/get-info` | `GET /auth/get-info` | `GET /me/get` |
| Update profile | `POST /auth/update-info` | `POST /auth/update-info` | `POST /auth/update-info` | `POST /me/update` |
| Change password | `POST /me/change-password` | `POST /change-password` | `POST /me/change-password` | `POST /auth/change-password` |
| FCM token | `POST /me/update-fcm-token` | `POST /auth/update-fcm-token` | `POST /me/update-fcm-token` | `POST /me/update-fcm-token` |
| Delete account | `DELETE /me/account` (deactivate) | `DELETE /auth/account` (soft) | `DELETE /me/account` (soft) | `DELETE /me/account` (soft) |

All require `old_password` for change-password; soft-delete sets
`deleted_by_user_at` (tenant/vendor/user) or `is_active = 0` (admin).

## Token Strategy

- JWT tokens via `PHPOpenSourceSaver\JWTAuth`; TTL from `config('jwt.ttl')` (minutes).
- Login returns `expires_in_minutes`; refresh returns a fresh `{ token, expires_in_minutes }`.
- Logout: `Auth::guard($guard)->logout()` (blacklists the current JWT).
- Refresh: `POST /<guard>/v1/auth/refresh-token` (or `/auth/token/refresh` on user).

## Security Rules

- Throttle is model-driven (`login_attempts` + `last_failed_login_at` + `blocked`)
  for admin/tenant/vendor; add route-level `throttle:` middleware for IP limiting.
- Login errors never reveal whether the identity exists (401 for both
  not-found and wrong-password).
- All OTPs are single-use, 5-minute expiry, hashed/protected by expiry check.
- `tenant_id` / `vendor_id` never come from the request body.
