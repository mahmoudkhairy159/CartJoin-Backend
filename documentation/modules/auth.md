> Phone-first update: all four actors support phone/password identity; staff emails are optional. Verified guest purchase claiming creates phone-only customer accounts. See [guest checkout and identity rules](../guest-checkout.md).

# Auth Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor's data. Vendors are global organizations that can be approved onto one or more tenants. All architecture, workflows, permissions, and module planning must respect these relationships.

**Namespace**: `Modules\Auth` — cross-cutting authentication for all four guards.
**Guards** (all JWT, defined in `config/auth.php`):
- `auth:admin-api` → provider `admins` → `Modules\Admin\App\Models\Admin`
- `auth:tenant-api` → provider `tenant-admins` → `Modules\TenantAdmin\App\Models\TenantAdmin`
- `auth:vendor-api` → provider `vendor-admins` → `Modules\VendorAdmin\App\Models\VendorAdmin`
- `auth:user-api` → provider `users` → `Modules\User\App\Models\User`
**Token driver**: `PHPOpenSourceSaver\JWTAuth` (JWT) — **not** Sanctum.
**Route files**: `Modules/Auth/routes/{admin,tenant,vendor,user}-api.php` (one per guard).
**Priority**: P0 — required before any commerce workflow.

> **Status: Implemented.** All four guards (admin/tenant/vendor/user) ship
> full login, logout, refresh, profile, change-password, OTP password reset,
> FCM token, and soft-delete self-service — see the Feature Parity table below.


## Platform customer sessions

Global phone-first signup and tenant-neutral password recovery are implemented alongside these sessions. See [global customer registration and recovery](../global-customer-registration.md) for endpoint contracts, verified identity and immutable null-origin rules, queued proof delivery, test-only transports, abuse limits, atomicity and release checks. No customer is created before proof, and global signup creates no store relationship.

The global platform accepts phone, username or email and password through POST /api/platform/v1/customer/login. It uses the customer credential verifier, account lockout, password setup, account status and JWT version controls. Login creates no store relationship. Authenticated GET and DELETE /api/platform/v1/customer/session return the display name and sign out respectively. Storefront requests still resolve and authorize their own tenant. The platform keeps its bearer token in same-origin tab storage.

## Central customer cutover — 17 November 2026

Customer identity is global: one credential account works across eligible storefronts. `users.tenant_id` is immutable nullable first-registration attribution only; origin deletion sets it null and preserves the account. Never use signup origin for commerce scope. The global customer JWT identifies the person; every private request independently validates its trusted storefront and local relationship. Missing/conflicting context and local denial return 404. Automatic cross-domain browser SSO is not implemented.

`tenant_customers` is unique per tenant/customer and holds local access state and default addresses. Login/authorized requests create it idempotently without resetting restrictions. Tenant operators change local flags only; deletion revokes local access while preserving identity and history. Merchant-created accounts require ownership-verified password setup. Tenant identity imports are prohibited; trusted platform imports preserve origin.

Identity uniqueness and lookup are global. Ambiguity fails closed, provider sign-in requires an already-linked identity, and email matches never silently link credentials. Migration preflight rejects collisions without automatic merges. Verified guest claims reuse existing central accounts without changing credentials or origin.

Recovery regression coverage includes an actual platform HTTP request for a retained
cross-field legacy collision (one customer's email equals another's username).
Its response matches an unknown identity; explicit challenge delivery produces no
usable code, password reset is rejected, and both account rows remain unchanged.
This verifies fail-closed recovery, not an operator collision-resolution queue.

Commerce, addresses, wallet, rewards and groups remain tenant-owned. Notifications carry private tenant scope or explicitly global null scope; deleting a store deletes its private notifications. Lists, exports and acquisition metrics use store relationships; signup-origin metrics are separately named. This section supersedes older tenant-owned customer identity descriptions below. Staff and vendor guards are unchanged.

## Responsibility

Defines the authentication model for every actor in the marketplace: login,
logout, token refresh, profile retrieval/update, change-password, OTP-based
password reset, FCM token management, and account self-service (soft-delete).
Each guard has a parallel set of controllers, services, contracts, and OTP
artifacts so the four surfaces stay symmetric.

## Layering & Conventions

Every guard follows the same layered shape:

```
Controller → AuthServiceInterface → AuthService → Repository → Model
              PasswordResetServiceInterface → PasswordResetService → OTP repository
```

- **Services throw typed exceptions** (`throw new Exception($msg, $code)`) using
  HTTP-aligned codes (401 invalid credentials, 400 blocked, 403 inactive, 429
  throttled, 404 not found). Controllers catch and map them with
  `match($e->getCode())`. No service returns a result-array envelope.
- **Controllers** wrap responses via `ApiResponseTrait` (`successResponse`,
  `errorResponse`, `messageResponse`) and own resource wrapping
  (`AdminResource`, `TenantAdminResource`, `VendorAdminResource`, `UserResource`).
- **Form Requests** validate all input (no inline `$request->validate()`).
- **`declare(strict_types=1)`** and `: JsonResponse` return types on every file.
- **Login method is `login()`** on every controller (not `create()`).

## Guard Model

| Actor | Guard | Provider | Login identity | tenant_id source |
|---|---|---|---|---|
| Platform Admin | `admin-api` | `admins` | email **or** username | none |
| Tenant Admin | `tenant-api` | `tenant-admins` | email **or** username | the admin's own `tenant_id` |
| Vendor Admin | `vendor-api` | `vendor-admins` | email | the admin's own `vendor_id` |
| User | `user-api` | `users` | email **or** phone (config-driven) | storefront resolution |

> `tenant_id`/`vendor_id` are **never** read from the request body — they come
> from the authenticated model's own relation. Wrong-tenant/wrong-vendor
> resource requests return **404, not 403**.

## Unified Login Response Shape

All four guards return the same envelope on login/refresh (the `data` key name
matches the actor):

```json
{
  "data": {
    "admin|tenant_admin|vendor_admin|user": { },
    "token": "eyJ...",
    "expires_in_minutes": 60
  },
  "success": true,
  "statusCode": 200,
  "message": "Logged in successfully."
}
```

Refresh returns `{ "data": { "token": "...", "expires_in_minutes": 60 }, ... }`
(the key is `token`, never `access_token`).

Vendor login, `GET /auth/get-info`, and `POST /auth/update-info` include the
authenticated vendor admin's own role with its `permission_type` and
`permissions`. These account endpoints work before a workspace is selected,
including for staff without access to the vendor roles screen.

## Feature Parity (implemented)

| Feature | User | Admin | Tenant | Vendor |
|---|---|---|---|---|
| Login (JWT) | ✓ | ✓ | ✓ | ✓ |
| Logout / Refresh / Get profile / Update profile | ✓ | ✓ | ✓ | ✓ |
| Change password (old + new) | ✓ | ✓ | ✓ | ✓ |
| Forgot password (OTP) / Resend / Verify / Reset | ✓ | ✓ | ✓ | ✓ |
| FCM token set | ✓ | ✓ (+get) | ✓ | ✓ |
| Delete account (soft) | ✓ | ✓ (deactivate) | ✓ | ✓ |

## OTP Architecture

### Customer dashboard-controlled authentication

Customer password login and OTP read saved Core values at runtime, including when Laravel's configuration files are cached. Deployment values serve as fallbacks for unseeded keys. Phone login off permits email-based login. Phone login on and dual login off requires a phone. With both switches on, both methods are available. The SMS switch controls SMS delivery, including phone-based password reset. Email-based resets still use email.

The OTP service applies the configured lifetime, maximum attempts and minimum interval between issued codes. An active code also prevents replacement. The HTTP throttle remains in force. The customer reset flow uses six-digit codes. The database stores only an HMAC and queued notification payloads are encrypted. Password reset resolves the storefront tenant before looking up the customer.

OTP generation/storage/notify/resend/validate/purge is centralised in a generic
**`OtpDispatchTrait`** (`Modules\Auth\App\Traits\OtpDispatchTrait`). Each guard
ships a thin adapter trait that wires the trait to its concrete OTP repository
and notification class:

| Adapter trait | Repository | Reset OTP notification |
|---|---|---|
| `AdminOtpTrait` | `AdminOtpRepository` (`admin_otps`) | `SendAdminResetPasswordOtpNotification` |
| `TenantAdminOtpTrait` | `TenantOtpRepository` (`tenant_admin_otps`) | `SendTenantAdminOtpNotification` |
| `VendorAdminOtpTrait` | `VendorAdminOtpRepository` (`vendor_admin_otps`) | `SendVendorAdminResetPasswordOtpNotification` |
| `OtpTrait` (User, purpose-based) | `OtpService` via `OtpServiceInterface` (`o_t_ps`) | `SendUserResetPasswordOtpNotification` |

The User flow is structurally richer (purpose-scoped OTPs via `Otp_purpose`
enum, dual email/phone delivery); the three admin-style guards share the
simpler single-purpose reset-OTP pipeline from `OtpDispatchTrait`.

## Bindings

`AuthServiceProvider` binds every guard's interface to its implementation using
**fully-qualified class names** (aliased imports), so there is no container
collision risk:

```php
AdminAuthServiceInterface     → AdminAuthService
AdminPasswordResetServiceInterface → AdminPasswordResetService
UserAuthServiceInterface      → UserAuthService
UserPasswordResetServiceInterface → UserPasswordResetService
UserOtpServiceInterface       → UserOtpService
TenantAuthServiceInterface    → TenantAuthService
TenantPasswordResetServiceInterface → TenantPasswordResetService
VendorAuthServiceInterface    → VendorAuthService
VendorPasswordResetServiceInterface → VendorPasswordResetService
```

## Security Controls

- Use short-lived JWT tokens with refresh; TTL via `jwt.ttl`.
- Normalize email/phone identifiers before lookup (`PhoneNormalizer` for User).
- **Account enumeration prevention (`026-auth-audit`):** login and
  forgot-password responses are indistinguishable between a wrong password
  and a nonexistent identity across all four guards. The legacy raw
  `DB::table()->exists()` pre-check in the Admin/Tenant/Vendor login Form
  Requests was removed (it leaked existence via a distinct 422 and bypassed
  the Repository layer); forgot-password silently no-ops on unknown identity
  and reset/verify fail with the same "invalid OTP" 400 as a wrong code
  (never a distinct 404).
- **Brute-force lockout, normalized to 5 attempts (`026-auth-audit`):** all
  four guards temporarily lock after 5 consecutive failed logins for
  `LOGIN_LOCKOUT_MINUTES` (2), governed by shared `AuthService::LOGIN_MAX_ATTEMPTS`
  / `LOGIN_LOCKOUT_MINUTES` constants. The next login during the window returns
  **429**; after the cool-down the counter auto-clears. Failed passwords never
  set `blocked = 1` — that flag remains a permanent admin/security action
  (400 until manually cleared). Throttling keys on per-model `login_attempts` /
  `last_failed_login_at` columns (and `blocked` only for permanent blocks).
- **Route-level rate limiting (`026-auth-audit`):** login uses `throttle:10,1`
  (above the 5-attempt account lockout so the temporary 429 is reachable);
  forgot-password, resend-OTP, and OTP-verify keep `throttle:5,1` (per-IP),
  independent of the per-account lockout.
- **Repository compliance (`026-auth-audit`):** `SocialAuthController::
  callback()` resolves/creates the user via a new
  `AuthService::socialCallbackLogin()` that routes through `UserRepository`
  (was querying/creating the `User` model directly); Vendor
  `PasswordResetService::resetPassword()` calls
  `VendorAdminRepository::updatePassword()` instead of `forceFill()->save()`.
- **Constant-time OTP comparison (`026-auth-audit`):** `OtpDispatchTrait::
  isValidDispatchOtpCode()` uses `hash_equals()` (was loose `==`).
- **No `remember_token` on any actor model:** all four guards are stateless
  JWT — there is no session/cookie guard that would ever read it — so the
  column was dropped from `admins`, `tenant_admins`, and `vendor_admins`
  (and the corresponding `updatePassword()` repository params that rotated
  it on reset).
- Self-delete is soft (`deleted_by_user_at`) for tenant/vendor/user; admin
  self-delete deactivates (`is_active = 0`).
- OTP tables are separated per actor type to avoid cross-guard confusion.

## Test Coverage

`Modules/Auth/tests/Feature` is registered in `phpunit.xml` and covers, per
guard, the security controls above: `AdminAuthTest`, `TenantAuthTest`,
`VendorAuthTest`, `UserAuthTest` (enumeration parity on login + forgot-password,
the 5-attempt temporary lockout returning 429 without flipping `blocked`, the
429 route-level rate limit, the enumeration-safe reset path, the
repository-routed vendor reset, the shared threshold constant, and
constant-time OTP comparison).

## TODOs

- [ ] Add `ResolveVendorTenantMiddleware` for per-request vendor-tenant validation.
- [x] Promote vendor FCM storage from a single column to a `vendor_admin_fcm_tokens` relation table — done, see [vendor-admin.md](vendor-admin.md).

## Local provider testing

OTP delivery can use the Notification module encrypted, ten-minute local SMS test outbox. This never verifies a contact by itself: the normal OTP challenge, expiry, attempt and token-version rules still apply. Production cannot use the test sender or read its outbox. See [Notification](notification.md) for the operator command and configuration.

### Browser session renewal (18 November 2026)

Admin, tenant and vendor clients serialize scheduled/reactive JWT rotation and use same-origin browser Web Locks across tabs. A browser-only sign-in lineage prevents replay into a different login, while logout wins over a late refresh response. Customer storefront honors the advertised minute-based access/refresh expiry and renews an expired access token before restoring its profile. Tokens remain header credentials; no cross-domain silent SSO is implied. Unresolved tenant login context retains the canonical 404 response. Legacy stored sessions may require one fresh sign-in to establish lineage.
