# Admin Authentication & Application Foundation

## Scope

This feature implements the Platform Admin authentication foundation for the `admin-api` guard:
browser-only Angular SPA setup, shared API/session/authorization core, login/logout, refresh and
restore, password recovery, own-profile/password/device surfaces, account closure, and the
permission-filtered shell.

## Endpoints

Base: `/api/admin/v1`

| Operation                    | Method   | Path                   |
| ---------------------------- | -------- | ---------------------- |
| Login                        | `POST`   | `/auth/login`          |
| Logout                       | `POST`   | `/auth/logout`         |
| Refresh token                | `POST`   | `/auth/refresh-token`  |
| Current admin                | `GET`    | `/auth/get-info`       |
| Update profile               | `POST`   | `/auth/update-info`    |
| Change password              | `POST`   | `/me/change-password`  |
| Register notification device | `POST`   | `/me/update-fcm-token` |
| List notification devices    | `GET`    | `/me/get-fcm-token`    |
| Close account                | `DELETE` | `/me/account`          |
| Request recovery code        | `POST`   | `/forgot-password`     |
| Resend recovery code         | `POST`   | `/resend-otp-code`     |
| Verify recovery code         | `POST`   | `/verify-otp-code`     |
| Reset password               | `POST`   | `/reset-password`      |

## Screens

`/auth/login`, `/auth/forgot-password`, `/auth/verify-code`, `/auth/reset-password`,
`/auth/logout`, `/dashboard`, `/profile`, `/profile/change-password`, `/profile/devices`,
`/forbidden`, and wildcard not-found.

## Models

`Administrator`, `Role`, `SessionCredential`, `ApiResponse<T>`, `Paginated<T>`, `ApiError`,
`NavItem`, and the recovery-flow state are implemented as typed frontend models. Permission keys
come from generated `PermissionKey`; role permission type comes from generated `RolePermissionType`.

## Verified Contract Constraints

N1 data can be absent on message-only successes. N2 validation bodies have no `success` key. N3
blocked login is permanent. N4 route throttles have no envelope and use `Retry-After`. N5 resend and
verify return `201`. N6 refresh returns no administrator. N7 password recovery never reveals account
existence. N8 profile update requires phone and uses multipart only for avatar upload. N9 devices are
a flat token array and token values are never rendered. N10 password policy is enforced client-side.
N11 token lifetime scheduling is frontend-safe while the backend TTL recommendation remains noted.

## Shared Form Building Blocks

Auth and profile forms use `shared/forms` for Laravel 422 mapping, API-error clearing, standard
field-error translation keys, busy state, and `Retry-After` cooldown handling. Backend-aligned rule
bundles for login, recovery, admin passwords, admin profile fields, avatars, and FCM tokens live in
`shared/validators/admin-auth.validators.ts`; Phase 4 Admin CRUD should reuse those bundles instead
of retyping min/max/regex rules.

Two details worth carrying forward: pass `validationSummary` to `fail()` whenever a 422 body could
leak information the UI must not state (the recovery flow does this because `resend-otp-code`
validates `exists:admins,email`), and note that Laravel's `max:` on file rules is in kilobytes — the
avatar ceiling is `5000 * 1024` bytes, not 5 MiB.

## Verification

Automated coverage includes API envelope normalization, auth endpoint contract paths/verbs, token and
preference storage boundaries, permission checks, guards, interceptors, refresh single-flight replay,
session restore, shared form mappers, validators, login refusal mapping, profile avatar preflight,
devices token secrecy, theme persistence, sidebar filtering, and type-to-confirm behavior.
