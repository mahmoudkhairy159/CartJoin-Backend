# API Contract Deltas: Auth Module — Compliance Audit

No route/name changes. Response *shape* changes for failure cases only (success paths unchanged).

## All four guards (`api/{admin,tenant,vendor,user}/v1/auth/...`)

| Route | Before | After |
|---|---|---|
| `login` (unknown identity) | Distinct 422 validation error (Admin/Tenant/Vendor) revealing "account not found" | Same generic auth-failure response as wrong-password (matches existing User-guard behavior for this case) |
| `login` (wrong password) | Generic auth-failure response | Unchanged |
| `login` (after N failed attempts) | Admin/Vendor: locks at 5; Tenant: locks at 3; User: never locks | All four guards lock at 3, identical response shape |
| `login`, `otp/verify`, `forgot-password`, `otp/resend` | No route-level rate limit | `429 Too Many Requests` after exceeding the configured `throttle:<limit>,<minutes>` |
| `forgot-password` (unknown identity) | 404 | Same generic "if this account exists..." response as a known identity |
| `otp/verify` | Loose `==` comparison (functionally identical pass/fail outcome) | `hash_equals()` comparison (identical pass/fail outcome, timing-attack-resistant) |
| `social-login` (User only) | Same outcome, direct model access internally | Same outcome, routed through Repository internally |

## Success paths (valid login, valid OTP, valid refresh, logout, profile, FCM token, delete-account)

No changes — confirmed identical before/after for every correctly-submitted request.
