# Loyalty — Finance

## Scope

Platform-admin oversight of the tenant loyalty programs: a cross-tenant **points-liability
aggregate** (`GET /loyalty/overview`), an on-demand **reconciliation run** (`GET
/loyalty/reconciliation`), and a paginated **risk-alert queue** (`GET /loyalty/risk-alerts`).

**This surface is entirely read-only in HTTP terms — there is no `POST`, `PUT`, `PATCH` or
`DELETE`.** Loyalty programs, tiers, accounts, and adjustment approvals all live on the *tenant*
surface (`Modules/Loyalty/routes/tenant-api.php`), not here. The platform admin cannot create a
program, adjust a balance, or resolve an alert through this API.

**But one of these three GETs is not actually read-only.** `GET /loyalty/reconciliation` performs a
full recompute and **writes** `loyalty_risk_alerts` rows as a side effect — see Constraint 4. Treat
it as a mutating operation in the UI despite the verb.

Users: platform operators holding `loyalty.programs.show-all` / `loyalty.reconcile` /
`loyalty.risk-monitor`. Referenced in the implementation plan at §10 → Finance
(`frontend-implementation-plan.md:952`) and built in **Phase 12 — Layer 9**
(`frontend-implementation-plan.md:1185-1191`).

Source: `Modules/Loyalty/routes/admin-api.php`,
`Modules/Loyalty/App/Http/Controllers/Admin/LoyaltyController.php`,
`Modules/Loyalty/App/Services/LoyaltyReportingService.php`,
`Modules/Loyalty/App/Services/LoyaltyReconciliationService.php`,
`Modules/Loyalty/App/Contracts/LoyaltyReportingServiceInterface.php`,
`Modules/Loyalty/App/Models/{LoyaltyRiskAlert,LoyaltyProgram}.php`,
`Modules/Loyalty/App/Enums/{LoyaltyRiskAlertStatus,LoyaltyLotStatus,LoyaltyReservationStatus}.php`,
`Modules/Loyalty/config/acl.php`,
`Modules/Loyalty/Database/migrations/2026_08_05_000009_create_loyalty_operations_tables.php`,
`Modules/Loyalty/lang/{en,ar}/app.php`. Cross-checked against
`documentation/postman/Admin APIs.postman_collection.json` (which lists exactly these three paths)
and `documentation/modules/loyalty.md:145`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Loyalty/routes/admin-api.php:37-43`

| Operation           | Method | Path                      | Permission middleware        | Frontend method        |
| ------------------- | ------ | ------------------------- | ---------------------------- | ---------------------- |
| Platform overview   | `GET`  | `/loyalty/overview`       | `loyalty.programs.show-all`  | `overview()`           |
| Reconciliation run  | `GET`  | `/loyalty/reconciliation` | `loyalty.reconcile`          | `reconciliation(query)`|
| Risk alerts         | `GET`  | `/loyalty/risk-alerts`    | `loyalty.risk-monitor`       | `riskAlerts(query)`    |

- Permission middleware is declared **inline on each route** (`admin-api.php:39-41`), not in the
  controller constructor — the constructor applies only `auth:admin-api`
  (`LoyaltyController.php:20-22`). This is the opposite arrangement from `commissions.md`. Three
  **different** permissions guard three routes, so an operator can hold one and not the others;
  gate each screen independently and never assume one implies another.
- Permission keys here are three-segment (`loyalty.programs.show-all`) and two-segment
  (`loyalty.reconcile`, `loyalty.risk-monitor`) in the same group (`config/acl.php:10-12`) —
  a concrete instance of the plan's warning that keys are **opaque strings that must never be
  parsed** (`frontend-implementation-plan.md:371-372`).
- **No `/export`.** The module does have a queued export pipeline
  (`LoyaltyReportingService::requestExport()`, `:90-117`, and `GenerateLoyaltyExportJob`), but it is
  wired only to the **tenant** surface and hardcodes `'requester_type' => 'tenant_admin'`
  (`:95`). Do not build an export button here; §6.5's async/sync decision does not arise.
- `X-Tenant-ID` is never sent (`frontend-implementation-plan.md:443`).

## Screens

Sidebar group **Finance → Loyalty**; the group is hidden only when the operator holds **none** of
the three permissions. Routes lazy-loaded; guard failure redirects to `/forbidden`, never ends the
session (`frontend-implementation-plan.md:670-675`).

| Route                     | Screen                | Route permission             | Other guards |
| ------------------------- | --------------------- | ---------------------------- | ------------ |
| `/loyalty/overview`       | Liability overview    | `loyalty.programs.show-all`  | —            |
| `/loyalty/reconciliation` | Reconciliation runner | `loyalty.reconcile`          | —            |
| `/loyalty/risk-alerts`    | Risk alert queue      | `loyalty.risk-monitor`       | —            |

There is no list → detail → form progression here; the standard feature route shape
(`frontend-implementation-plan.md:664-667`) does not apply. A risk alert has **no show endpoint** —
the list row is all the data there is, so any "detail" view must be an expand-in-place row or a
drawer rendered from the already-loaded row, never a route that refetches by id.

All three screens are cross-tenant aggregates and carry the **"All tenants"** badge
(`frontend-implementation-plan.md:450-452`).

## Models

`LoyaltyPlatformOverview` (flat aggregate — Constraint 1), `LoyaltyPlatformReconciliation` (flat
aggregate — Constraint 2), `LoyaltyRiskAlert` (row shape of a **quasi-paginated** list —
Constraint 3). There are **no write payload models** on this surface.

Enum backing types (state per enum — `frontend-implementation-plan.md:554`):

| Enum                      | Backing | Values                                                                | Appears as |
| ------------------------- | ------- | --------------------------------------------------------------------- | ---------- |
| `LoyaltyRiskAlertStatus`  | **int** | 1 open / 2 investigating / 3 resolved / 4 dismissed (`LoyaltyRiskAlertStatus.php:9-12`) | `status` on risk alerts (cast, `LoyaltyRiskAlert.php:31`) |
| _(none for alert `type`)_ | —       | raw int: 1 negative_breach / 2 refund_abuse / 3 velocity / 4 manual — **comment only**, no enum class (`…000009_create_loyalty_operations_tables.php:49`) | `type` — Constraint 6 |
| _(none for `severity`)_   | —       | raw int: 1 low / 2 medium / 3 high — **comment only** (`…000009…:50`) | `severity` — Constraint 6 |

`LoyaltyLotStatus` and `LoyaltyReservationStatus` drive the numbers server-side
(`LoyaltyReportingService.php:39`, `LoyaltyReconciliationService.php:41-42,86`) but are never
serialised on this surface.

**There is no money on this surface.** Every quantity returned by all three endpoints is an
**integer point count**, not a `DECIMAL(10,2)` string — `liability()` casts every sum with `(int)`
(`LoyaltyReportingService.php:38-43`) and `reconcileTenant()` compares integers throughout
(`LoyaltyReconciliationService.php:35-53`). The plan's money rule
(`frontend-implementation-plan.md:557`) therefore does **not** apply here; treat these as plain
`number`s and format them with the integer locale formatter, not a currency formatter. See
Constraint 5 for the one field that looks like currency and is not.

## Payload and Response Shapes

All three responses use the standard envelope `{data, success, statusCode}`
(`ApiResponseTrait.php:17-27`) — with **no `message`**, because all three controller actions call
`successResponse($payload)` with the message argument omitted
(`LoyaltyController.php:26,31,36-38`) and the trait drops an empty message (`:22-24`).

### `GET /loyalty/overview` — **flat aggregate object, NOT a paginated list**

`data` is a single object with exactly one key, `tenants`, holding one row per tenant that has at
least one `loyalty_programs` record (`LoyaltyReportingService.php:166-174`). There is no
pagination, no `meta`, no `per_page`, no total — the array length is however many tenants have a
program. `Paginated<T>` and the shared `data-table` pager **do not apply**; render it as a plain
(client-side sortable) table or a card grid.

```jsonc
// GET /loyalty/overview      — takes NO working query params (Constraint 7)
{
  "data": {
    "tenants": [                       // may be [] when no tenant has a loyalty program
      {
        "tenant_id": 4,                // number — from LoyaltyProgram.tenant_id, no tenant object
        "outstanding_points": 152340,  // int — sum of remaining_points on AVAILABLE+RESERVED lots
        "reserved_points": 4200,       // int — sum of loyalty_accounts.reserved_points
        "available_points": 148140,    // int — max(0, outstanding − reserved); FLOORED AT 0
        "negative_points": -320,       // int — sum of NEGATIVE points_balance values (≤ 0)
        "currency_id": null            // ALWAYS null — hardcoded, Constraint 5
      }
    ]
  },
  "success": true,
  "statusCode": 200
}
```

Field derivations (`LoyaltyReportingService.php:38-51`), all integers:

| Field                | Derivation |
| -------------------- | ---------- |
| `outstanding_points` | `SUM(remaining_points)` over lots with status `AVAILABLE` or `RESERVED` |
| `reserved_points`    | `SUM(loyalty_accounts.reserved_points)` |
| `available_points`   | `max(0, outstanding − reserved)` — **clamped**, so it can hide a negative drift; compare `outstanding_points − reserved_points` yourself if you need the raw signed figure |
| `negative_points`    | `SUM(points_balance)` restricted to accounts with a balance `< 0` — always ≤ 0, and a non-zero value is itself a data-integrity signal worth highlighting |
| `currency_id`        | literal `null` (`:50`) — Constraint 5 |

### `GET /loyalty/reconciliation` — **flat aggregate object; ALSO A WRITE (Constraint 4)**

`data` is a single object with a summary and a per-tenant result array. Not paginated.

Query param: **`tenant_id`** (snake_case) — the only one honoured
(`LoyaltyReportingService.php:180`). It is applied as an exact match against
`loyalty_programs.tenant_id`. `tenantId` (camelCase, the app-wide filter convention of
`frontend-implementation-plan.md:558`) is **silently ignored** — Constraint 7.

```jsonc
// GET /loyalty/reconciliation?tenant_id=4     (omit tenant_id → every tenant, see Constraint 4)
{
  "data": {
    "tenants_checked": 1,        // int — count of tenants processed in this run
    "mismatches": 3,             // int — SUM of per-tenant mismatch counts
    "results": [                 // array, one entry per tenant checked; may be []
      { "tenant_id": 4, "mismatches": 3 }   // LoyaltyReconciliationService.php:75
    ]
  },
  "success": true,
  "statusCode": 200
}
```

That is the **entire** payload — there is no per-account breakdown, no account ids, no drift
amounts, and no link to the alerts that the run just created. To see *what* drifted, the operator
must go to `/loyalty/risk-alerts` after the run and read the `evidence` blob there. Wire the
reconciliation screen to navigate (or auto-refresh) to the alerts list on completion; this is the
only usable workflow the API supports.

### `GET /loyalty/risk-alerts` — quasi-paginated list (`items` + partial `pagination`)

Query params (hand-rolled `when()` clauses, **not** an EloquentFilter class —
`LoyaltyReportingService.php:196-199`):

| Param       | Honoured? | Notes |
| ----------- | --------- | ----- |
| `per_page`  | ✅        | default 15 (`LoyaltyController.php:37`) |
| `tenant_id` | ✅        | **snake_case only** — exact match |
| `status`    | ✅        | `LoyaltyRiskAlertStatus` int (1–4), cast with `(int)` |
| `tenantId`  | ❌        | silently ignored — Constraint 7 |
| `type`, `severity`, `loyalty_account_id`, `dateRange`, `search`, `page`-independent sort | ❌ | **not implemented at all** — Constraint 7 |

Ordering is fixed `latest()` → `created_at DESC` (`LoyaltyReportingService.php:199`).

```jsonc
// GET /loyalty/risk-alerts?tenant_id=4&status=1&per_page=15
{
  "data": {
    "items": [ /* raw LoyaltyRiskAlert models — see below and Constraint 3 */ ],
    "pagination": {
      "current_page": 1,
      "last_page": 4,
      "total": 52
      // NO per_page, NO from, NO to
    }
  },
  "success": true,
  "statusCode": 200
}
```

Each item is a **raw Eloquent model serialised by `->items()`**, with no API Resource in between
(`LoyaltyReportingService.php:202`). The shape is therefore every column of `loyalty_risk_alerts`
(`…000009_create_loyalty_operations_tables.php:41-57`) as-is, with only the model's three casts
applied (`LoyaltyRiskAlert.php:30-34`):

```jsonc
{
  "id": 88,
  "public_id": "1e5a…-uuid",                 // string uuid — the stable external identifier
  "tenant_id": 4,
  "loyalty_account_id": 512,                 // number | null
  "order_id": null,                          // number | null (soft ref, no FK)
  "refund_id": null,                         // number | null (soft ref, no FK)
  "adjustment_request_id": null,             // number | null
  "type": 1,                                 // RAW INT, no enum, no label — Constraint 6
  "severity": 2,                             // RAW INT, no enum, no label — Constraint 6
  "status": 1,                               // LoyaltyRiskAlertStatus int (cast applied)
  "evidence": {                              // cast to array; shape below for type=1 alerts
    "cached_balance": 1200,
    "ledger_sum": 1150,
    "difference": 50,
    "lot_remaining_sum": 1100,
    "lot_difference": 100,
    "cached_reserved": 0,
    "active_reservation_sum": 25,
    "reserved_difference": -25
  },
  "assigned_type": null, "assigned_id": null,   // nullableMorphs — FQCN string | null
  "resolver_type": null, "resolver_id": null,   // nullableMorphs — FQCN string | null
  "resolved_at": null,                          // datetime | null (cast)
  "resolution_note": null,                      // string | null
  "created_at": "2026-08-05T…", "updated_at": "2026-08-05T…"
}
```

The `evidence` keys above are exactly what `LoyaltyReconciliationService::recordMismatch()` writes
for a balance-mismatch alert (`:105-118`). Alerts of other `type` values are written elsewhere and
may carry a different `evidence` shape — treat `evidence` as **untyped JSON** and render it through
a generic key/value or JSON viewer, with a typed pretty-renderer only for the reconciliation keys
listed above.

All values in `evidence` are integer point counts, including the signed `difference`,
`lot_difference`, and `reserved_difference` — a non-zero difference in either direction is a
finding.

## Validation Rules

**None. No FormRequest, no `$request->validate()`, no validation of any kind on any of the three
endpoints.** All three controller actions forward `$request->all()` straight into the service
(`LoyaltyController.php:26,31,37`), and the service filters with `when()` guards that simply skip a
missing or falsy value (`LoyaltyReportingService.php:180,197-198`).

Consequences the frontend must handle itself:

- **A 422 never occurs on this feature.** Do not build 422 field mapping here.
- A non-numeric `tenant_id` (e.g. `?tenant_id=abc`) is cast with `(int)` → `0` on reconciliation
  (`:180`) → matches no tenant → an empty `results` array with a 200. On risk-alerts the raw value
  is passed to `where('tenant_id', $t)` **uncast** (`:197`), which on MySQL coerces to `0` and
  returns an empty page, again with a 200. **Validate `tenant_id` and `status` client-side** before
  sending; a bad value produces a silently-empty screen indistinguishable from "no data".
- `per_page` goes through `$request->integer('per_page', 15)` (`LoyaltyController.php:37`) with
  **no upper bound** — `?per_page=100000` is accepted. Clamp it client-side (15/25/50/100).
- `status` outside 1–4 is accepted and simply matches nothing.

## Verified Contract Constraints

1. **`/overview` is a flat aggregate, not a list resource.** `platformOverview()` returns
   `['tenants' => [...]]` (`LoyaltyReportingService.php:174`) with no pagination envelope of any
   kind. It is **not** `Paginated<T>`; the shared `data-table` with server-side paging, the
   `filter-bar`, and the out-of-range-page recovery pattern all do not apply. Bind it to a plain
   table with client-side sort only.
2. **`/reconciliation` is also a flat aggregate.** `platformReconciliation()` returns
   `{tenants_checked, mismatches, results[]}` (`:187-191`). Not paginated. `results` is capped only
   by the number of tenants that own a loyalty program.
3. **`/risk-alerts` is the only paginated endpoint, and it uses the `items` outlier shape with an
   incomplete `pagination` block.** `platformRiskAlerts()` returns
   `['items' => $p->items(), 'pagination' => ['current_page', 'last_page', 'total']]`
   (`:201-204`). The plan's normalizer (`frontend-implementation-plan.md:514-517`) already handles
   `d.items`, so rows bind correctly — but `pagination` is **missing `per_page`, `from` and `to`**,
   which `Pagination` declares as required fields (`frontend-implementation-plan.md:492-499`).
   Make `per_page`/`from`/`to` optional in the shared type and have the pager fall back to the
   `per_page` the client requested. §6.1 names `LoyaltyTransactionCollection` as the loyalty
   `items[]` outlier on the **user** surface (`frontend-implementation-plan.md:480-483`); this is a
   **second, previously undocumented** `items[]` producer, and it is on the admin surface.
4. **`GET /loyalty/reconciliation` is a heavy, side-effecting write disguised as a GET.**
   `reconciliation()` (`:85-88`) delegates to `LoyaltyReconciliationService::reconcileTenant()`
   (`:27-76`), which chunks through **every loyalty account of the tenant** in batches of
   `loyalty.reconciliation_batch_size` (default 500, `:30`), runs two aggregate queries plus a
   reservation sum **per account** (`:35-45`), then either **creates/updates a `loyalty_risk_alert`
   row** (`recordMismatch()`, `:99-131`) or **flips existing OPEN/INVESTIGATING alerts to RESOLVED**
   with a `resolved_at` timestamp (`:65-71`). With no `tenant_id` this repeats for **every tenant
   with a loyalty program** (`LoyaltyReportingService.php:179-185`).
   Frontend consequences, all mandatory:
   - **Trigger it only from an explicit user action behind a `ConfirmDialog`.** Never on route
     activation, never on an interval, never as a prefetch, never as a retry-on-error. A browser or
     proxy that speculatively re-issues a GET will re-run the whole job.
   - Force an explicit tenant selection before allowing an all-tenants run, and warn in the dialog
     that an all-tenants run touches every tenant.
   - Expect a **long response time**; use the long-running-request treatment (progress indicator,
     no client timeout that is shorter than the server's) rather than the standard spinner. There is
     no job/polling variant of this endpoint — it is fully synchronous.
   - **It is idempotent in outcome but not in effect**: re-running with the same data produces the
     same `mismatches` count, but it rewrites `evidence` on existing open alerts and can resolve
     alerts a human was mid-investigation on. Do not offer a "refresh" button that silently re-runs.
   - Mark the endpoint as **not cacheable** (§6.7's reference-data caching must not be applied) and
     exclude it from any `shareReplay`.
5. **`currency_id` on `/overview` is always `null` — loyalty liability is not valued in money.**
   `liability()` hardcodes `'currency_id' => null` (`LoyaltyReportingService.php:50`). There is no
   points-to-currency conversion anywhere on this surface and no monetary liability figure. Do not
   render a currency column, do not attempt a currency lookup, and do not label the overview as a
   financial liability in money terms — it is a **points** liability. If finance needs a monetary
   figure it must come from the tenant surface's program redemption rate, which this API does not
   expose.
6. **`type` and `severity` on risk alerts are bare integers with no enum class and no label.**
   The model casts only `status`, `evidence` and `resolved_at` (`LoyaltyRiskAlert.php:30-34`); `type`
   and `severity` pass through raw. Their meanings exist **only as a migration comment** —
   `type`: 1 negative_breach / 2 refund_abuse / 3 velocity / 4 manual; `severity`: 1 low / 2 medium
   / 3 high (`…000009_create_loyalty_operations_tables.php:49-50`). Since there is no enum class,
   the codegen step (§9.3) will **not** produce a generated enum for them, which conflicts with
   "no literals in templates" (`frontend-implementation-plan.md:1382`). Declare a hand-written,
   clearly-commented frontend enum for both, sourced from that migration comment, and flag the
   missing backend enums as a follow-up (see Known Limitations). `LoyaltyRiskAlertStatus` **does**
   exist and must come from codegen.
   Note that in practice only `type = 1` with `severity = 2` is written by the reconciliation path
   (`LoyaltyReconciliationService.php:102,106,129`), so build the UI to degrade gracefully on
   unknown values rather than assuming the four/three-way sets are complete.
7. **Silently-ignored filter keys — three separate cases, all confirmed.** This module has no
   controller-level filter whitelist and does not use its EloquentFilter classes on the admin
   surface at all (`LoyaltyAccountFilter`, `LoyaltyTransactionFilter` etc. exist but are never
   reached from `LoyaltyController`):
   - **`/overview` ignores every query param.** `platformOverview(array $filters = [])` accepts the
     array and **never reads it** (`LoyaltyReportingService.php:164-175`). `?tenant_id=4` on the
     overview returns all tenants with a 200. Do not render a tenant filter on that screen.
   - **`/reconciliation` and `/risk-alerts` read `tenant_id` in snake_case only** (`:180`, `:197`).
     The app-wide camelCase filter convention (`frontend-implementation-plan.md:558`) does **not**
     hold here; `query-params.util.ts` must be bypassed or configured to emit snake_case for these
     two endpoints. Sending `tenantId` produces a full unfiltered result with no error.
   - **`/risk-alerts` implements only `tenant_id` and `status`** (`:196-199`). Filters an operator
     will obviously want — `type`, `severity`, `loyalty_account_id`, date range, free text — are not
     implemented and would be silently dropped. Do not put those controls in the filter bar.
8. **Risk-alert rows bypass the API Resource layer entirely.** `->items()` serialises raw models
   (`:202`), so the response is coupled to the database schema: any column added to
   `loyalty_risk_alerts` appears automatically, and any column renamed breaks the contract without a
   Resource to catch it. Type the frontend model **defensively** (unknown keys tolerated, every
   nullable column optional) and never `Object.keys()` a row to build a table. This also means the
   `assigned`/`resolver` morphs surface as raw FQCN strings (`assigned_type`, `resolver_type`) with
   no resolved actor name — map FQCN → label client-side, same treatment as `commissions.md`
   Constraint 10.
9. **`tenant` is neither eager-loaded nor serialised on any of the three endpoints.** Overview rows
   carry a bare `tenant_id` plucked from `loyalty_programs` (`:167-171`), reconciliation results
   carry a bare `tenant_id` (`LoyaltyReconciliationService.php:75`), and risk-alert rows carry
   `tenant_id` with no `with('tenant')` anywhere (`LoyaltyReportingService.php:196-199`) even though
   the relation exists (`LoyaltyRiskAlert.php:36-39`). The owning-tenant column required for every
   cross-tenant list (`frontend-implementation-plan.md:454-455`) must therefore be resolved
   client-side from the cached `/tenants/list-dropdown` map — **not** with a per-row request.
   Flagged as a backend gap on all three endpoints.
10. **Cross-tenant reads genuinely work despite `BelongsToCurrentTenant`.** `LoyaltyProgram`
    (`LoyaltyProgram.php:23`) and `LoyaltyRiskAlert` (`LoyaltyRiskAlert.php:17`) both use the trait,
    but its tenant scope only engages once tenancy is initialised, and the `admin-api` route group
    applies `auth:admin-api` alone with no tenancy middleware (`admin-api.php:37`). Unfiltered
    results really are platform-wide — which is why the "All tenants" badge matters on all three
    screens.
11. **Gating is UX only.** Every screen and control sits behind `*appHasPermission` with the
    generated keys `loyalty.programs.show-all` / `loyalty.reconcile` / `loyalty.risk-monitor`
    (`config/acl.php:10-12`); the server re-checks per route (`admin-api.php:39-41`).

## Error Handling

| Status | Where it occurs                                        | Rendering |
| ------ | ------------------------------------------------------- | --------- |
| `401`  | expired/invalid token on any of the three               | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`) |
| `403`  | missing `loyalty.programs.show-all` / `loyalty.reconcile` / `loyalty.risk-monitor` | Toast + `/forbidden`; **never log out**. Because the three keys are independent, a 403 on one screen says nothing about the others |
| `5xx`  | `/loyalty/reconciliation` timing out or exhausting memory on a large tenant set (Constraint 4) | Error state with a **"retry this run"** affordance that goes back through the ConfirmDialog — never an automatic retry |
| `5xx`  | any unexpected DB error                                  | Generic error state with retry (safe on `/overview` and `/risk-alerts` only) |

**Never happens on this surface:** `422` (no validation anywhere — Validation Rules); `404` (no
`{id}` route exists on any of the three); `429` (no `throttle:` middleware on
`admin-api.php:37-43`); `201`/`204` (no writes); a domain-exception envelope — `LoyaltyException`
and its subclasses are thrown only from the tenant/user surfaces, not from `LoyaltyController`.

A bad `tenant_id` or `status` yields **200 with empty data**, not an error — this is the failure
mode to design for. Distinguish "filtered to nothing" from "no data at all" in the empty state by
echoing the active filter values back to the operator.

## Screen States

| Screen                | States |
| --------------------- | ------ |
| Liability overview    | loading · error + retry · ready: one row per tenant (owning tenant name resolved client-side per Constraint 9; `outstanding_points`, `reserved_points`, `available_points`, `negative_points` as integers) with `negative_points < 0` highlighted as a data-integrity warning · **no filter bar at all** (Constraint 7) · plain empty ("no tenant has a loyalty program yet") · **no pagination controls** (Constraint 1) |
| Reconciliation runner | **idle / not-yet-run** (the default landing state — do *not* auto-fire the request, Constraint 4) · tenant selector (optional; all-tenants requires an extra confirmation) · confirm dialog · **running** (long-running progress treatment, submit disabled, navigation-away warning) · result: `tenants_checked` / `mismatches` summary cards + `results[]` table, with a prominent "View the N alerts this run created" link to `/loyalty/risk-alerts` (Constraint 4 — the payload has no per-account detail) · zero-mismatch success state · error + explicit re-run affordance |
| Risk alert queue      | loading · error + retry · ready: table (tenant, `public_id`, account id, `type` label, `severity` chip, `status` chip, `created_at`) with an expand-in-place `evidence` viewer — **no detail route**, there is no show endpoint · filters: tenant + status **only**, both sent snake_case (Constraint 7) · empty-because-filtered vs genuinely-empty distinguished · pagination from the partial `pagination` block with a client-supplied `per_page` (Constraint 3) · **no resolve/dismiss/assign actions** — the API exposes none from the admin surface (see Known Limitations) |

Every row and every card on all three screens is read-only. There is exactly one interactive
control in the whole feature: the reconciliation trigger.

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy exists in
  `Modules/Loyalty/lang/{en,ar}/app.php` for the **permission labels only** —
  `acl.admin.programs-show-all` ("View all loyalty programs" / "عرض جميع برامج الولاء"),
  `acl.loyalty-reports.reconcile` ("Reconcile loyalty" / "تسوية الولاء"),
  `acl.admin.risk-monitor` ("Monitor loyalty risk" / "مراقبة مخاطر الولاء")
  (`lang/en/app.php:98-107`, `lang/ar/app.php:98-107`). Reuse these for the sidebar/role-editor
  labels.
- **None of the three responses contains a single translatable or human-readable string.** There is
  no `message`, no `*_label`, and no localised enum label anywhere — unlike `commissions.md`, whose
  enums do resolve through `__()`. Every label on these screens (`type`, `severity`, `status`,
  column headings, evidence keys) must come from the frontend dictionary. That is a simplification,
  not a gap.
- `LoyaltyRiskAlertStatus::label()` exists but is **not translatable and never reaches the wire**:
  it derives the label mechanically from the case name via
  `str($this->name)->replace('_',' ')->title()` (`LoyaltyRiskAlertStatus.php:58-61`) — English-only,
  no `__()` lookup, no `lang/` key — and nothing on this surface calls it, since risk-alert rows are
  raw models with no Resource (Constraint 8). Same caveat as `roles.md`'s `RolePermissionType`:
  never render this server-side label in the Arabic UI. Client-side mapping from the int value is
  the only correct option here. (`key()`, `:53-56`, is likewise a lowercased case name.)
- Numeric formatting: points are large integers. Use the locale integer formatter with grouping
  separators (Arabic-Indic digits per the app's existing convention), and take particular care with
  the **signed** values (`negative_points`, `difference`, `lot_difference`,
  `reserved_difference`) — verify under RTL that a leading minus is not rendered as a trailing one.
- `evidence` renders as a key/value block; keys are English snake_case identifiers from the backend
  and must be mapped to translated labels, not printed raw.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and narrow-width stacked-card
  presentation for all three screens.

## Shared Building Blocks

Consumes `status-chip`/`enumLabel` (for `status`; and for the hand-declared `type`/`severity` per
Constraint 6), `<app-tenant-select>` fed by `/tenants/list-dropdown`
(`frontend-implementation-plan.md:448-449`) on the reconciliation and risk-alert screens **only**,
`ConfirmDialog` (for the reconciliation run), and the JSON trace viewer introduced by
`commissions.md` (reused here for `evidence`).

Deliberately **not** consumed: `data-table` in its server-paginated mode on `/overview` and
`/reconciliation` (they are aggregates — Constraints 1–2), `filter-bar` on `/overview`
(no filters work — Constraint 7), `<app-export-button>` (no export endpoint).

New concerns this feature introduces:

- **A long-running-request treatment** for `/loyalty/reconciliation`: an indeterminate progress
  state that survives a multi-second (potentially multi-minute) synchronous call, disables
  navigation-away without a warning, and has **no** automatic retry. Nothing in Phases 4–11 needs
  this; `wallet.md`'s reconciliation-case screens do **not** (they are plain reads).
- **A per-endpoint query-param casing override.** `query-params.util.ts` emits camelCase app-wide
  (`frontend-implementation-plan.md:558`), but these two endpoints only read snake_case
  (Constraint 7). Add an explicit per-service opt-out rather than special-casing inside the util.
- **A "KPI cards + aggregate table" layout**, shared with `commissions.md`'s `/reports` and
  `wallet.md`'s `/overview` — build it once.

## Verification

- `loyalty-api.service.spec.ts` should assert: path and permission for all three methods against
  `admin-api.php:39-41`; that `overview()` sends **no** query params (Constraint 7); that
  `reconciliation()` and `riskAlerts()` serialise `tenant_id`/`status` in **snake_case** and never
  emit `tenantId`; that `riskAlerts()` parses `data.items` with a `pagination` block lacking
  `per_page`/`from`/`to` without throwing (Constraint 3); that `overview()` and `reconciliation()`
  are typed as flat objects with no pagination; that no method sets `X-Tenant-ID`; and that
  `reconciliation()` is **not** registered in any cache, prefetch, or auto-retry path (Constraint 4).
- Component specs should cover: the reconciliation screen never firing the request on route
  activation and only firing after ConfirmDialog acceptance (Constraint 4); the reconciliation
  result linking through to the alerts list; `evidence` rendering safely for an unknown key set
  (Constraint 8); the risk-alert list distinguishing filtered-empty from genuinely-empty; unknown
  `type`/`severity` integers degrading to a neutral chip rather than throwing (Constraint 6);
  the overview screen showing no filter bar and no pager.
- Manual: run `/loyalty/reconciliation` twice in a row on a tenant with a known mismatch and confirm
  the alert's `evidence` is **updated in place** rather than duplicated (`recordMismatch()`
  `:119-123` updates an existing open alert) — and record the wall-clock duration as evidence for
  the Known Limitations ticket.

## Known Limitations and Open Questions

- **`GET /loyalty/reconciliation` should be a queued job, not a synchronous GET (Constraint 4).**
  It violates the project's own rule that long-running work goes through a queued Job (`CLAUDE.md`
  conventions), and it mutates state on a GET. The module already has the machinery
  (`ReconcileLoyaltyBalancesJob` exists in `Modules/Loyalty/App/Jobs/`) — it simply is not wired to
  this route. Recommend a `POST /loyalty/reconciliation` returning a job id plus a status endpoint,
  matching §6.5 pattern A. **Raise this with the backend before Phase 12 UI work is signed off**;
  it is the single highest-risk item in this feature.
- **No admin action on a risk alert.** There is no resolve, dismiss, assign, or note endpoint on
  `admin-api.php` — alerts are only ever mutated implicitly by a reconciliation run
  (`LoyaltyReconciliationService.php:65-71`). The queue is therefore a monitoring view an operator
  cannot act on. `assigned_*` / `resolver_*` / `resolution_note` columns exist and are always
  `null` from this surface. Confirm with product whether triage actions are in scope; if so they are
  net-new backend endpoints.
- **No risk-alert `show` endpoint**, so `public_id` (a uuid, clearly intended as an external
  identifier) is not addressable. Deep-linking to a single alert is impossible today.
- **`type` and `severity` have no enum classes (Constraint 6)** — their meanings live only in a
  migration comment. Two small backend enums (`LoyaltyRiskAlertType`, `LoyaltyRiskAlertSeverity`)
  with `label()` methods and `lang/{en,ar}` keys would bring this module in line with
  `CommissionStatus`/`CommissionAdjustmentType` and let the frontend generate them.
- **Risk-alert rows are raw models with no Resource (Constraint 8)** — a schema-coupled contract.
  An `AdminLoyaltyRiskAlertResource` would make the shape explicit and let the backend hide the
  morph columns behind resolved actor labels.
- **`/overview` accepts and discards its filters (Constraint 7)** — the `array $filters = []`
  parameter is dead. Either implement `tenant_id` there for symmetry with the other two, or drop the
  parameter; today it invites a frontend filter that will silently do nothing.
- **snake_case vs camelCase filter inconsistency (Constraint 7)** is a repo-wide papercut this
  module makes concrete. Worth deciding once at the backend level rather than per-feature
  workarounds.
- **The points liability has no monetary valuation (Constraint 5)** — `currency_id` is a permanently
  `null` placeholder. If finance needs a currency-denominated loyalty liability for reporting, that
  is unbuilt on both sides.
- **`documentation/modules/loyalty.md:145` correctly lists the three admin routes**, so prose and
  code agree on the endpoint surface here — the drift in this module is in behaviour (the
  side-effecting GET, the missing Resource, the ignored filters), none of which the prose doc
  mentions. **The code is authoritative for everything above.**
