# [SEC] Seeders install known all-permission credentials

**Module:** Admin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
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

## Resolution (2026-08-14)

- `database/seeders/DatabaseSeeder.php`: the entire seed set is gated to
  `local`/`testing` only; other environments log and return so
  `migrate --seed` cannot plant demo identities in staging/production.
- `Modules/Admin/Database/Seeders/AdminSeeder.php`: self-guards to
  `local`/`testing`, requires `ADMIN_SEED_PASSWORD` (no repository-known
  literal), and rejects values that fail `AdminPasswordRules`.
- `php artisan admin:bootstrap`: production-safe first administrator
  provisioning with an explicit password (prompt or `--password`), strong
  policy validation, and refusal when an active fully-privileged admin already
  exists.
- `.env.example` documents `ADMIN_SEED_PASSWORD` as local/testing-only.

### Residual gap / not done in this pass

- No `must_change_password` column/enforcement on first login.
- `Modules/TenantAdmin/Database/Seeders/TenantAdminSeeder.php` still hardcodes
  `12345678` for demo tenant admins, but is unreachable outside local/testing
  via the root seeder gate.
