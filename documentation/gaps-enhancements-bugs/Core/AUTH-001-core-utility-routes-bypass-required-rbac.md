# [AUTH] Core utility routes bypass required RBAC

**Module:** Core
**Category:** auth
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php:21-27`
- `Modules/Core/App/Http/Controllers/Tenant/ColorController.php:20-27`
- `Modules/Core/App/Http/Controllers/Tenant/TagController.php:20-30`
- `Modules/Core/App/Http/Controllers/Admin/ImportTemplateController.php:32-37`
- `Modules/Core/App/Http/Controllers/Tenant/ImportTemplateController.php:21-26`

**Related code:**
- `Modules/Core/App/Providers/RouteServiceProvider.php:61-96`
- `Modules/Core/config/tenant_acl.php:5-17`
- `Modules/Core/routes/tenant-api.php:21-59`

**Related documentation:**
- `.specify/memory/constitution.md:72-85`
- `documentation/modules/core.md:155-185`

**Related specs:**
- `specs/022-core-audit/spec.md:50-53`

## Description

Several administrative Core endpoints do not apply the repository's mandatory guard-plus-permission model. Tenant CoreConfig has no auth middleware at all; Tenant Color has authentication but no permission; Tenant Tag conditionally disables authentication and has no permission; and both Admin/Tenant import-template controllers authenticate without a resource permission. The tenant ACL catalog defines only `uploads.generate`.

## Evidence

- The route provider adds only the generic `api` group to tenant/admin routes.
- `Tenant\CoreConfigController` sets a default guard but never installs it as middleware.
- Comparable Currency/Tax tenant reads use `tenantPermission:<resource>.show`.
- Constitution Principle IV says no endpoint ships without a guard and permission check.
- Current tenant config allowlists exclude credentials, limiting immediate disclosure to general/contact/terms data.

## Expected behavior

Administrative surfaces always authenticate the correct guard and enforce a catalogued permission. Intentionally public storefront data belongs on the user surface, not as an unguarded tenant-admin route.

## Actual behavior

Anyone can call the tenant config endpoints, and every authenticated tenant/admin actor can access the remaining utility endpoints regardless of assigned role permissions.

## Why it matters

The module creates inconsistent privilege boundaries and makes future config/template additions silently public or universally readable unless each developer notices the inherited omission.

## Root cause

Core mixes public reference-data semantics with administrative route prefixes, while its original ACL expansion covered presigned uploads only.

## Reproduction / Failure scenario

1. Call `/api/tenant/v1/configs` without a token; the controller is reachable.
2. Authenticate a tenant admin with no Core read permissions and call colors/tags/import-templates; no tenant permission middleware blocks the action.
3. Authenticate an admin without an import-template permission and download a template.

## Suggested direction

Declare explicit Core read/template permissions for the admin and tenant catalogs and apply them with the correct guards. Keep deliberately public general/contact/terms reads solely on documented storefront routes.

## Tests required

- Unauthenticated tenant/admin utility requests return 401.
- Authenticated actors without each permission return 403.
- Granted actors succeed.
- Public storefront config/reference routes remain accessible only where explicitly documented.

## Affected modules

- Core and role/permission provisioning in Admin and TenantAdmin.

## Dependencies / Related findings

- `BUG-002-guest-reference-data-routes-are-unreachable.md`

## Recommendation

Normalize the Core administrative route boundary before more utility endpoints are added.

## Acceptance criteria

- Every admin/tenant Core endpoint has the correct auth guard.
- Every non-public endpoint has a registered, tested permission key.
- Public data is exposed through an explicitly public surface rather than an administrative prefix.

## Resolution

Fixed on 2026-08-14. Tenant CoreConfig, Color, Tag, and import-template routes now
apply tenant guard plus tenant permissions; admin import templates now apply
`import-templates.show`; Core tenant ACLs are merged into `tenant-acl`.
