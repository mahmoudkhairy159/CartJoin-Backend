# Phase 1 Data Model: Platform Tenancy Adoption

**Feature**: 077-stancl-tenancy-adoption · **Date**: 2026-08-08

This feature adds almost no new persistent schema. Its "data model" is principally a **classification model**: which tables are scoped, which are not, and how tenant context flows. New schema is limited to backfills, constraint tightening, composite indexes, and one new table for held background work.

---

## 1. Tenant context (runtime state, not persisted)

`TenantContext` is a request- or worker-scoped singleton. Under Octane it is **process state that must be explicitly destroyed**, not request-lifetime state.

| Field | Type | Notes |
|---|---|---|
| `tenant` | `?Tenant` | The resolved model instance. Memoised — resolved at most once per request (D-08). |
| `initialized` | `bool` | Mirrors `tenancy()->initialized`; the two must never diverge. |
| `surface` | `Surface` | Which actor surface established context; drives the status policy. |
| `origin` | `Origin` | How the tenant was determined; recorded for audit, never for authorization. |

### State transitions

```
        ┌──────────────────────── end() ◄───────────────────────┐
        │                                                       │
   ┌────▼─────┐  initialize(Tenant, Surface)  ┌──────────────┐  │
   │ CENTRAL  │ ─────────────────────────────►│ INITIALIZED  │──┘
   │ (none)   │◄──────────────────────────────│  (tenant N)  │
   └──────────┘   end() / run() unwind        └──────┬───────┘
        ▲                                            │ initialize(other)
        │                                            ▼
        │                                   ┌──────────────────┐
        └────────── end() ──────────────────│ INITIALIZED (M)  │
                                            └──────────────────┘
```

**Invariants**

- **I-1** Every transition into `INITIALIZED` passes a resolved `Tenant` **instance**, never a scalar (D-02, F-05).
- **I-2** Every transition out of `INITIALIZED` occurs in a `finally`, so an exception cannot strand context.
- **I-3** `run()` and `central()` restore the *previous* state, not unconditionally `CENTRAL`, so nesting is safe.
- **I-4** At the end of every request and every unit of work the state is `CENTRAL` — asserted by the same-worker test (REQ-077-017b).
- **I-5** `TenantScope` and the repository predicate read the same `tenant` field; they cannot disagree (REQ-077-038a).

### Enum: `Surface`

Backed `tinyInteger`, first value `1`, per repository convention.

| Value | Name | Establishes context? | Suspended tenant permitted? |
|---|---|---|---|
| 1 | `PLATFORM_ADMIN` | No (explicit opt-in only) | Yes — cross-tenant by design |
| 2 | `TENANT_ADMIN` | Yes | Only on the enumerated allowlist |
| 3 | `VENDOR_ADMIN` | Yes, after workspace approval | No |
| 4 | `CUSTOMER` | Yes | No |
| 5 | `STOREFRONT_PUBLIC` | Yes | No |
| 6 | `BACKGROUND_WORK` | Yes, per unit of work | No — work is held (REQ-077-032) |
| 7 | `CONSOLE` | Yes, explicit `--tenant` | No |

### Enum: `Origin`

| Value | Name | Meaning |
|---|---|---|
| 1 | `AUTH_CLAIM` | Tenant taken from the authenticated actor's own record |
| 2 | `APPROVED_WORKSPACE` | `X-Tenant-ID` validated against an approved vendor–tenant link |
| 3 | `STOREFRONT_ADDRESS` | Resolved from the storefront host to `tenants.code` |
| 4 | `EXPLICIT_ADMIN_ACT_AS` | Platform admin deliberately acting for one tenant; audited |
| 5 | `UNIT_OF_WORK` | Carried on a queued job or console invocation |

`Origin` is **evidence, never authorization**. Membership is always verified separately (REQ-077-013).

---

## 2. Surface × tenant-status decision matrix

Implements REQ-077-014, REQ-077-015, REQ-077-015a. **Default is deny.**

| Surface | Tenant active | Tenant suspended, allowlisted route | Tenant suspended, other route | No tenant resolvable |
|---|---|---|---|---|
| `PLATFORM_ADMIN` | Permit (no auto-context) | Permit | Permit | Permit — central is normal |
| `TENANT_ADMIN` | Permit | **Permit** | **404** | 404 |
| `VENDOR_ADMIN` | Permit if workspace approved | 404 | 404 | 404 |
| `CUSTOMER` | Permit if home tenant matches | 404 | 404 | 404 |
| `STOREFRONT_PUBLIC` | Permit | 404 | 404 | 404 |
| `BACKGROUND_WORK` | Execute | Hold | Hold | Hold, then quarantine |
| `CONSOLE` | Execute | Refuse, non-zero exit | Refuse, non-zero exit | Refuse, non-zero exit |

Every `404` above emits a byte-identical body (REQ-077-016) — missing, malformed, unknown, suspended and unauthorized are indistinguishable.

### Suspended-tenant allowlist (REQ-077-015a)

Exactly three capabilities on `tenant-api`, enumerated by route name, default-deny:

1. **Authentication** — sign in, refresh token, sign out.
2. **Own profile and suspension state** — read the tenant's own record, its status, and the reason/remediation.
3. **Billing, subscription, reactivation** — the actions required to restore service.

Held as a named constant list, never a pattern. REQ-077-015c requires an architecture test that fails when a route joins the allowlist without being named in it.

---

## 3. Model ownership taxonomy

Applied to the ~200 tables inventoried in root-plan §8.3. This is the authoritative classification for whether a model receives `BelongsToCurrentTenant`.

| Code | Meaning | Trait | Count (approx.) |
|---|---|---|---|
| **ROOT** | The tenant master row | Implements `Tenant` contract | 1 |
| **T** | `tenant_id` NOT NULL, owned by one tenant | `BelongsToCurrentTenant` | ~95 |
| **T-FIN** | As T, plus immutable tenant assignment | `BelongsToCurrentTenant` + immutability guard | ~35 |
| **T?** | Nullable `tenant_id` — platform *or* tenant | **Never** — custom handling | ~10 |
| **P→T** | Child; no `tenant_id`; reached via parent | `BelongsToPrimaryModel` or parent relations only | ~55 |
| **V** | Vendor-global organisation | **Never** — membership middleware instead | ~10 |
| **PIVOT** | Link table involving tenants or vendors | **Never** — authz checks | ~8 |
| **G** | Platform/global reference data | **Never** | ~25 |

**Rules**

- **R-1** Only `T` and `T-FIN` receive the trait. `T?` and `V` never do — `BelongsToTenant::$tenantIdColumn` is a single global static, so a nullable column cannot be given different semantics.
- **R-2** `P→T` models are protected through their parent. Direct top-level queries on them are treated as defects.
- **R-3** `T-FIN` additionally forbids mutating `tenant_id` after creation (REQ-077-023), enforced by an observer guard plus a test.
- **R-4** Translation tables carry no `tenant_id`; they are `P→T` via their translatable parent.

### Confirmed `T?` set — permanently excluded from automatic scoping

| Table | Why nullable is correct |
|---|---|
| `feature_flags` | `NULL` = platform default; a tenant row overrides it |
| `support_tickets` (+ children) | May be platform-level or tenant-level |
| `audit_logs` | Platform actors legitimately have no tenant |
| `payment_events` | Orphan quarantine before tenant attribution |
| `upload_sessions` | Platform or tenant uploads |
| `dashboard_widget_snapshots` | Multi-actor matrix |
| `commerce_report_snapshots` | Platform-wide and per-tenant snapshots coexist |
| `vendor_addresses` | Vendor HQ vs per-tenant address |
| `loyalty_tiers` | **Ambiguous** — resolve in Group A (REQ-077-004) |
| `order_gift_card_redemptions` | **Backfill candidate** → NOT NULL (REQ-077-024) |

---

## 4. Schema changes

### 4.1 Backfill and constraint tightening (Group D)

Per REQ-077-024, each is a module-scoped migration pair: backfill command first, then the constraint.

| Table | Change | Source of truth for backfill |
|---|---|---|
| `order_gift_card_redemptions` | `tenant_id` nullable → NOT NULL | parent `orders.tenant_id` |
| `loyalty_tiers` | Resolve intent; NOT NULL if single-tenant | parent `loyalty_programs.tenant_id` |

### 4.2 Composite indexes

Add `(tenant_id, <hot column>)` wherever `TenantScope` introduces a leading predicate that existing single-column indexes no longer serve. Identified per module during adoption, not speculatively.

### 4.3 Per-tenant uniqueness

Convert global unique constraints on tenant-owned business identifiers to `(tenant_id, <column>)` where the business intends per-tenant uniqueness (REQ-077-022). Known candidates from root-plan §11.3: `taxes.code`, `faqs`/`faq_categories` ordering keys, Cms slugs, and the User uniqueness set — each confirmed against product intent before conversion, since some are deliberately global.

### 4.4 New table: held background work

Supports REQ-077-032/032a/032b.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `tenant_id` | bigint FK → tenants, cascade | The suspended tenant |
| `job_class` | string | For operator visibility |
| `payload` | text | Serialised unit of work |
| `held_at` | timestamp | Start of the hold window |
| `attempts` | tinyInteger | Release attempts so far |
| `status` | tinyInteger | `1 = held`, `2 = released`, `3 = quarantined` |
| `quarantined_reason` | string, nullable | Set when the max hold period elapses |

Reversible `down()`; no data destroyed on rollback.

---

## 5. Background-work classification

Per REQ-077-029, every one of the ~50 jobs is exactly one of three kinds. No job may be ambiguous, and "absent tenant means all tenants" is abolished.

| Kind | Declaration | Context behavior |
|---|---|---|
| **Tenant-scoped** | Carries `tenantId`; declares `InitializeTenancyForJob` | Context established from the payload, ended in `finally` |
| **Platform-wide** | Positively declared central | Runs with no context; asserted, not inferred |
| **Fan-out dispatcher** | Platform-wide itself | Loads an explicit filtered tenant list and dispatches one tenant-scoped job each |

Root-plan §12.2's classification of all ~50 jobs is the input. The ~13 currently marked "optional-all" (a nullable `tenantId` meaning "every tenant") all convert to **fan-out dispatcher + tenant-scoped child**, and the 8 marked "global-sweep" likewise.

---

## 6. Entities introduced (non-persistent)

| Entity | Kind | Responsibility |
|---|---|---|
| `TenantContextInterface` | Contract | Sole means of establishing/reading/ending context |
| `TenantContext` | Service | Implementation; memoisation; `try`/`finally` discipline |
| `TenantStatusPolicyInterface` | Contract | Surface × status decision |
| `SuspendedTenantAllowlist` | Value object | Named endpoints, default-deny |
| `Surface`, `Origin` | Backed enums | Classification, per repository enum convention |
| `BelongsToCurrentTenant` | Model concern | Fail-closed wrapper over `BelongsToTenant` |
| `InitializeCurrentTenant` | HTTP middleware | Establishes context post-auth |
| `EndTenancyAfterResponse` | Terminable middleware | Unconditional teardown (Octane) |
| `InitializeTenancyForJob` | Job middleware | Per-unit-of-work context |
| `TenantNotResolvable` | Exception | Renders the uniform 404 envelope |
