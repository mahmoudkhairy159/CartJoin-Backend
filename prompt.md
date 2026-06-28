# Auth Module — Full Analysis, Refactor & Completion Prompt

## Task

Perform a complete analysis, refactor, and feature-completion of the `Modules/Auth/` module.
Use the **User auth controllers as the canonical template** and bring Admin, Tenant Admin, and Vendor Admin authentication to full parity with it.
You have full access to remove, edit, enhance, and restructure any file inside `Modules/Auth/`.

---

## Step 1 — Deep Analysis (read-only, produce a report first)

Read **every file** in `Modules/Auth/` before touching anything.
Also read the following cross-module files for context:

- `Modules/VendorAdmin/App/Models/VendorAdmin.php`
- `Modules/VendorAdmin/App/Repositories/VendorAdminRepository.php`
- `Modules/VendorAdmin/App/resources/Vendor/VendorAdmin/VendorAdminResource.php`
- `Modules/Admin/App/Models/Admin.php`
- `Modules/TenantAdmin/App/Models/TenantAdmin.php`
- `Modules/Auth/routes/user-api.php` and `Modules/Auth/routes/tenant-api.php` for route shape reference

Then produce an **analysis report** that lists every inconsistency, gap, and code smell found.
Cover at minimum:

1. **Login method naming** — User controller uses `login()`; Admin/Tenant use `create()`. Standardise to `login()` across all four guards and update routes.
2. **Missing return type hints** — e.g. `Admin\AuthController::create()` has no `JsonResponse` return type. Audit every controller method.
3. **Error-handling inconsistency** — `User\AuthService::login()` returns a `['success' => bool, 'data' => …]` result array instead of throwing exceptions as Admin and Tenant services do. Standardise on exception-throwing in services and clean `match($e->getCode())` mapping in controllers.
4. **ServiceProvider binding conflict** — `AuthServiceInterface::class` (unqualified) is bound only to the Admin implementation; Tenant/User/Vendor use fully-qualified names. This is fragile. Fix all bindings to use fully-qualified class names consistently.
5. **Vendor auth is entirely stubbed** — `AuthService`, `ForgotPasswordController`, and `ResetPasswordController` under Vendor all return 501. The `VendorAdmin` model and repository already exist and can be used immediately.
6. **Missing Vendor controllers** — `Vendor\AuthController` and `Vendor\ForgotPasswordController` may be missing or empty. Verify and implement them fully.
7. **Feature gaps per guard** — Admin has no `deleteAccount`; User has no dedicated `updateProfile` wired into the auth routes; Vendor has nothing working. Document the full gap matrix.
8. **Inconsistent login response shape** — Tenant returns `['user' => …, 'token' => …]`; Admin wraps in `AdminResource` at the controller level and returns `['admin' => …, 'token' => …]`; User passes through `$result['data']`. Standardise to one shape across all guards.
9. **OTP trait duplication** — `OtpTrait`, `AdminOtpTrait`, and `TenantAdminOtpTrait` do almost the same thing. Propose a single generic `OtpDispatchTrait` with a configurable notification class.
10. **`declare(strict_types=1)` missing** from some trait files. Audit and add to every PHP file that is missing it.
11. Any other smells, dead code, or structural issues found.

---

## Step 2 — Refactor Plan

Based on the analysis, produce a concrete refactor plan **before writing any code**.
Group proposed changes into logical commits following the project's conventional-commit format.
Wait for approval before starting Step 3.

---

## Step 3 — Implementation

Using the **User auth controllers as the canonical template**, implement every item in the plan so all four guards reach full feature parity.

### Target feature matrix

Implement everything marked ✗:

| Feature                          | User | Admin | Tenant | Vendor |
|----------------------------------|------|-------|--------|--------|
| Login (JWT)                      | ✓    | ✓     | ✓      | ✗      |
| Logout                           | ✓    | ✓     | ✓      | ✗      |
| Refresh token                    | ✓    | ✓     | ✓      | ✗      |
| Get profile (`me`)               | ✓    | ✓     | ✓      | ✗      |
| Update profile                   | —    | ✓     | ✓      | ✗      |
| Change password (old + new)      | ✓    | ✗     | ✓      | ✗      |
| Forgot password (OTP via email)  | ✓    | ✓     | ✓      | ✗      |
| Resend OTP                       | ✓    | ✓     | ✓      | ✗      |
| Verify OTP                       | ✓    | ✓     | ✓      | ✗      |
| Reset password                   | ✓    | ✓     | ✓      | ✗      |
| FCM token set                    | ✓    | ✓     | ✓      | ✗      |
| Delete account (soft)            | ✓    | ✗     | ✓      | ✗      |

### Implementation rules

1. **User controllers are the canonical template.** Match their structure, exception-throw pattern, and error codes exactly.
2. **Standardise the login method name** to `login()` on all controllers. Update all four route files accordingly.
3. **Standardise login response shape** across all guards:

```json
{
  "data": {
    "user": {},
    "token": "eyJ...",
    "expires_in_minutes": 60
  },
  "success": true,
  "statusCode": 200,
  "message": "Logged in successfully."
}
```

The key inside `data` should match context: `user` / `admin` / `tenant_admin` / `vendor_admin`.

4. **Services must throw typed exceptions.** Controllers catch and map with `match($e->getCode())`. No service should return a result-array envelope.
5. **Vendor auth implementation** — use `VendorAdmin` model, `VendorAdminRepository`, and `VendorAdminResource` from `Modules/VendorAdmin/`. Mirror Tenant auth exactly — it is the closest analogue.
6. Add `declare(strict_types=1)` to every PHP file that is missing it.
7. Add `JsonResponse` return types to every controller method that is missing it.
8. Fix `AuthServiceProvider` so **all four guards** bind their interfaces using fully-qualified class names — no unqualified aliases.
9. Do **not** remove existing working functionality. Only add what is missing and fix what is inconsistent.
10. After all changes, run `./vendor/bin/pint` to enforce code style.

### Files expected to be created or significantly modified

- `Modules/Auth/App/Http/Controllers/Vendor/AuthController.php` — implement fully
- `Modules/Auth/App/Http/Controllers/Vendor/ForgotPasswordController.php` — implement fully
- `Modules/Auth/App/Http/Controllers/Vendor/ResetPasswordController.php` — implement fully
- `Modules/Auth/App/Services/Vendor/AuthService.php` — replace stub with full implementation
- `Modules/Auth/App/Services/Vendor/PasswordResetService.php` — replace stub with full implementation
- `Modules/Auth/App/Contracts/Vendor/AuthServiceInterface.php` — replace `mixed` return types with concrete `VendorAdmin` types
- `Modules/Auth/App/Http/Requests/Vendor/` — create login, forgot-password, reset-password, verify-OTP request classes
- `Modules/Auth/App/Notifications/Vendor/` — create OTP notification (mirror `Admin\SendAdminResetPasswordOtpNotification`)
- `Modules/Auth/App/Http/Controllers/Admin/AuthController.php` — add `deleteAccount`, add `JsonResponse` types, rename `create` → `login`
- `Modules/Auth/App/Http/Controllers/User/AuthController.php` — unify error handling to exception-throw pattern, add any missing return types
- `Modules/Auth/App/Services/User/AuthService.php` — refactor `login()` to throw exceptions instead of returning result array
- `Modules/Auth/App/Providers/AuthServiceProvider.php` — fix all bindings to fully-qualified names
- `Modules/Auth/routes/vendor-api.php` — wire real routes
- `Modules/Auth/routes/admin-api.php`, `tenant-api.php`, `user-api.php` — update method names where renamed

---

## Hard Constraints (never violate)

- `tenant_id` must never come from the request body — it comes from the authenticated model's own relation.
- Wrong-tenant requests return **404**, not 403.
- The three JWT guards are `admin-api`, `tenant-api`, `vendor-api`, `user-api` — do not create new ones.
- No business logic in controllers — controllers only delegate to service methods.
- No business logic in `app/` — only shared traits and framework helpers live there.
- `declare(strict_types=1)` in every PHP file.
- All input validated via Form Request classes — no inline `$request->validate()` in controllers.
- Follow the layered architecture: `Controller → ServiceInterface → Service → Repository → Model`.
- Use `ApiResponseTrait` (`successResponse`, `errorResponse`, `messageResponse`) in every controller.
