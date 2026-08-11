# [SEC] Seeders install known all-permission credentials

**Module:** Admin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Admin/Database/Seeders/AdminSeeder.php:19-39`
- `Modules/Admin/Database/Seeders/RoleSeeder.php:19-32`
- `database/seeders/DatabaseSeeder.php:37-51`

**Related code:**
- `Modules/Admin/App/Models/Admin.php:105-108`

**Related documentation:**
- `documentation/business-requirements/platform-admin.md:109-117`
- `documentation/modules/admin.md:344-346`

**Related specs:**
- `specs/025-admin-audit/spec.md` — changed import fallback credentials but did not inspect seeded platform credentials

## Description

The root database seeder unconditionally runs `RoleSeeder` and `AdminSeeder`. Those seeders create two active platform accounts, assign both to `permission_type = all` roles, and give both the same repository-visible password, `12345678`. The model hashes the value at rest, but the source credential remains deterministic and publicly knowable from the code.

## Evidence

- `RoleSeeder` creates both “Super Admin” and “Supervisor” with unrestricted permission type.
- `AdminSeeder` creates `super.admin@platform.com` and `supervisor@platform.com`, active, attached to roles 1 and 2, with the identical literal password.
- `DatabaseSeeder` labels the list “dev” but has no environment guard and always calls it.
- The password mutator hashes the literal; it does not randomize or rotate it.

## Expected behavior

No deploy-capable seeding path creates an active privileged identity with a shared or repository-known credential. Bootstrap administration uses an environment-gated, one-time secret or a protected activation ceremony and forces rotation.

## Actual behavior

Running the documented application seeder creates two immediately usable all-permission identities with known usernames, emails, and password.

## Why it matters

If seeding is run in staging or production, anyone with repository access—or knowledge of common project defaults—can authenticate as a platform-wide administrator and bypass every custom ACL check.

## Root cause

Development bootstrap identities are included in the unconditional root seeder and use fixed credentials instead of a production-safe provisioning boundary.

## Reproduction / Failure scenario

1. Deploy the application and run `php artisan migrate --seed`.
2. Submit `super.admin@platform.com` and `12345678` to the Admin login endpoint.
3. The stored hash matches the fixed source password.
4. The account's role grants every permission key.

## Suggested direction

Remove privileged demo identities from the root seeder. Put sample data behind an explicit local/testing environment gate, and provision the first production administrator through a one-use secret or activation command that never embeds credentials in source.

## Tests required

- Production-mode root seeding creates no usable demo administrator.
- Any bootstrap secret is required explicitly, never logged, one-use, and forced to rotate.
- Local demo seeding, if retained, cannot execute outside approved environments.

## Affected modules

- Auth.

## Dependencies / Related findings

- [SEC-002](SEC-002-admin-mutations-permit-super-admin-takeover.md)

## Recommendation

Fix immediately — this is a deterministic takeover credential for platform-wide identities.

## Acceptance criteria

- No fixed privileged password or complete production credential exists in source.
- The default root seed is safe in every environment.
- Initial privileged-account provisioning is explicit, auditable, expiring, and forces password setup.

## Resolution (2026-08-11)

- `database/seeders/DatabaseSeeder.php`: the entire dev seed set (`RoleSeeder`,
  `AdminSeeder`, `TenantAdminSeeder`, etc.) is now gated behind
  `app()->environment(['local', 'testing'])`. Running `php artisan migrate --seed`
  in any other environment (staging/production) is a no-op — it logs an error via
  `$this->command` and returns instead of creating any privileged identity.
- `Modules/Admin/Database/Seeders/AdminSeeder.php`: removed the fixed literal
  `12345678` password. Each of the two seeded admins now gets its own one-time
  password — an env override (`ADMIN_SEED_SUPER_ADMIN_PASSWORD` /
  `ADMIN_SEED_SUPERVISOR_PASSWORD`) if set, otherwise a random 16-character
  `Str::password()` value generated per run. The password is never written to
  source or logs — it is only printed once to the seeder console output at
  creation time via `$this->command->warn()`, with an explicit "rotate
  immediately after first login" notice. `firstOrCreate`'s fixed-password branch
  was replaced with an existence check + explicit `Admin::create()` so a random
  password is never silently overwritten/reused across runs.

### Residual gap / not done in this pass

- No forced password-rotation flag exists on the `Admin` model/migration (no
  `must_change_password`-style column), so login isn't technically blocked until
  the printed one-time password is changed — it is a strong convention, not an
  enforced one. A full one-use bootstrap/activation-ceremony command (per the
  original "Suggested direction") was out of scope for this pass; the
  environment gate plus per-run random credentials close the P0 deterministic-
  takeover risk described in this finding.
- `Modules/TenantAdmin/database/seeders/TenantAdminSeeder.php` still hardcodes
  `password = '12345678'` for its predefined/random tenant admins. It is not
  listed in this finding's "Location(s)" (only Admin's `AdminSeeder`/
  `RoleSeeder` and root `DatabaseSeeder` were in scope), but it is reachable
  from the same now-gated `DatabaseSeeder::run()`, so the immediate exposure is
  closed by the environment guard above. It should get the same random-password
  treatment in a follow-up if TenantAdmin seeding is ever exercised outside
  local/testing.
