# Phase 0 Research: Area Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: Fix the Cities migration's `down()` in place, no new migration

- **Rationale**: The bug is isolated to `down()` — `up()` is correct and already deployed to any environment that has migrated. A corrective migration would be needed only if `up()` itself were wrong post-deployment; since it's not, editing `down()` directly is safe and is exactly what Constitution Principle V requires ("every migration MUST have a matching down() that reverses it").
- **Alternatives considered**: Add a new migration that does nothing in `up()` and fixes rollback semantics elsewhere (rejected — over-engineered for a `down()`-only typo, and would leave the original broken `down()` in history as a footgun for anyone who reads that file directly).

## Decision: Add `tenant_acl.php`/`vendor_acl.php` as structural, not behavioral, additions

- **Rationale**: Constitution Principle IV requires these files to exist unconditionally per module (admin) and per surface exposed (tenant, vendor). Area exposes both surfaces today without the files. Since Tenant/Vendor routes are currently unguarded by any permission middleware (only `auth:<guard>`), adding permission keys without wiring middleware to routes keeps this an audit-safe, zero-behavior-change fix — exactly the plan's constraint.
- **Alternatives considered**: Also wire `tenantPermission:`/`permission:` middleware onto the existing read-only Tenant/Vendor routes now (rejected — out of scope per spec.md; that would be a genuine behavior change requiring its own clarification about which keys gate which read endpoints, better left to a future spec if the business decides read-gating is needed).

## Decision: Register `countries.export` in `config/acl.php`, don't remove the route guard

- **Rationale**: The `exportCountries()` admin route already has `permission:countries.export` middleware — the simplest, lowest-risk fix is registering the missing key (matching `states.export`/`cities.export`, which already exist), not removing the guard. Removing the guard would leave the export endpoint unprotected, which is worse than the current fully-closed state.
- **Alternatives considered**: Remove the permission guard from `exportCountries()` (rejected — would leave a write/export-adjacent action ungated, violating Principle IV's "no endpoint ships without a guard AND a permission check").

## Decision: Repository interfaces (REQ-023-005) are optional/lower priority, not a hard gate

- **Rationale**: Area's services already depend on a single concrete Repository class per entity, which is a narrower form of Principle II's dependency-inversion intent but not a NON-NEGOTIABLE violation (Principle II's hard requirement is Controller→ServiceInterface→Service, which Area already satisfies). Repository-level interfaces are a convention seen inconsistently across even some already-shipped modules — treated here as hardening, not a compliance blocker.
- **Alternatives considered**: Treat as HIGH priority alongside the other 3 (rejected — would inflate the audit's scope beyond what's needed to reach "fully compliant," per spec.md's Outcome, which targets closing confirmed gaps, not maximizing architectural purity beyond the constitution's actual requirements).
