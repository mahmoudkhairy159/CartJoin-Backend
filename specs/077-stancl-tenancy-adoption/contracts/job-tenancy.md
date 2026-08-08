# Contract: background-work tenancy

**Feature**: 077-stancl-tenancy-adoption · Satisfies REQ-077-029 … -034

The package's `QueueTenancyBootstrapper` is **never enabled**. Context is attached per unit of work by the application (research D-04).

---

## 1. Three kinds of work — exhaustive and mutually exclusive

Every queued job and scheduled entry is exactly one. Ambiguity is a build failure.

### Kind 1 — Tenant-scoped

```php
final class GenerateSettlementJob implements ShouldQueue
{
    public function __construct(public readonly int $tenantId, /* … */) {}

    public function middleware(): array
    {
        return [new InitializeTenancyForJob($this->tenantId)];
    }
}
```

- Tenant travels in the **payload**, not inherited from dispatch-time context.
- `InitializeTenancyForJob` resolves through `TenantContext::run()` — status policy applied, `finally`-guarded.
- Context is `CENTRAL` before and after handling, whether the job succeeds, fails, or throws.

### Kind 2 — Platform-wide

```php
final class PurgeAuditLogsJob implements ShouldQueue, RunsWithoutTenancy { /* … */ }
```

Positively declared by marker interface — **not** inferred from a missing tenant id (REQ-077-033). `InitializeTenancyForJob` is absent, and an assertion confirms context is central on entry.

### Kind 3 — Fan-out dispatcher

Platform-wide itself; loads an explicit filtered tenant list and dispatches one Kind-1 job per tenant.

```php
$tenantIds = Tenant::query()->where('is_active', 1)->pluck('id');

foreach ($tenantIds as $tenantId) {
    ExpireCartsForTenantJob::dispatch($tenantId);
}
```

Never `runForMultiple(null, …)` — its null form cursors every tenant with no `try`/`finally`.

---

## 2. Conversion of existing jobs

Root-plan §12.2 classifies all ~50 jobs. Two categories must be rewritten:

| Current pattern | Count | Becomes |
|---|---|---|
| `global-sweep` — no tenant, iterates all rows | ~8 | Kind 3 dispatcher + Kind 1 child |
| `optional-all` — nullable `tenantId` meaning "every tenant" | ~13 | Kind 3 dispatcher + Kind 1 child |
| `per-tenant` — already carries `tenantId` | ~15 | Kind 1; add middleware |
| `platform` | ~9 | Kind 2; add marker |
| `webhook` | ~5 | Kind 1 after trusted mapping; quarantine when unmappable |

**The nullable-`tenantId`-means-all idiom is abolished.** It is indistinguishable from "tenant id was forgotten", which is exactly the defect class this feature exists to remove.

---

## 3. Enforcement

### J-1 — Omission is a build failure

An architecture test fails when a job whose constructor accepts `$tenantId` does not declare `InitializeTenancyForJob`, or when a job declares neither tenant middleware nor the platform-wide marker (REQ-077-031a).

### J-2 — Webhook work

Tenant is derived from a **trusted database mapping** (provider reference → `payment_events` / `tenant_webhooks`), never from webhook payload content. Unmappable events are quarantined with the raw payload retained, never guessed.

### J-3 — Suspended tenants: hold, do not fail

When `InitializeTenancyForJob` finds the tenant suspended:

```
resolve tenant
├─ active            → run
├─ suspended         → release back with delay; record in held work; DO NOT fail
│                      └─ held longer than max hold period → quarantine + alert
└─ not found/deleted → quarantine + alert (never silently drop)
```

Reactivation makes held work eligible automatically — no manual replay (REQ-077-032). Operators can see held volume and age per tenant before reactivating (REQ-077-032b).

### J-4 — Tests must exercise the real queue

`Queue::fake()` is **forbidden** in tenancy isolation tests: the package's payload generator short-circuits on `QueueFake`, so such a test asserts nothing and passes vacuously. Use `sync` or `database`.

**Mutation check (REQ-077-034)**: the suite must be demonstrated to **fail** when `InitializeTenancyForJob` is removed. A test that cannot fail is not evidence.

### J-5 — Sequential leakage

The headline test: dispatch tenant A's job then tenant B's job to the **same** worker process with no restart, and assert B observes none of A's context or data. `.env` runs a single long-lived `queue:work` on a one-minute schedule, so this is the live production shape, not a synthetic scenario.

---

## 4. Console commands

Tenant-scoped commands require an explicit `--tenant=`; there is no implicit "current" tenant on the CLI. Commands that are legitimately platform-wide declare it, mirroring Kind 2. A tenant-scoped command invoked without `--tenant` exits non-zero.

---

## 5. Scheduler

Every scheduled entry in module service providers and `bootstrap/app.php` resolves to Kind 2 or Kind 3 — never Kind 1 directly, since the scheduler has no tenant context of its own. Modules with scheduled work: FlashSale, Inventory, Cart, Loyalty, Wallet, GiftCard, Webhook, Seo, Reports, AuditLog, Payment.
