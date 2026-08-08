# Contract: `TenantContextInterface`

**Feature**: 077-stancl-tenancy-adoption · Satisfies REQ-077-012, -014, -017, -017a/b/c

The single means by which tenant context is established, read, or ended anywhere in the platform. No module outside `app/Services/Tenancy/` may call `tenancy()`, `tenant()`, or any `Stancl\*` symbol directly.

---

## Interface

```php
interface TenantContextInterface
{
    public function id(): ?int;
    public function tenant(): ?Tenant;
    public function check(): bool;
    public function surface(): ?Surface;

    public function initialize(Tenant $tenant, Surface $surface, Origin $origin): void;
    public function end(): void;

    /** @template T */
    public function run(Tenant $tenant, Surface $surface, Origin $origin, callable $callback): mixed;

    /** @template T */
    public function central(callable $callback): mixed;

    public function resolve(int $tenantId, Surface $surface): Tenant; // throws TenantNotResolvable
}
```

---

## Behavioral obligations

### C-1 — `initialize()` accepts only a resolved model

`initialize()` takes a `Tenant` **instance**. There is no scalar overload. Callers needing to go from an id use `resolve()`, which applies the status policy.

> **Why**: `Tenancy::initialize()` accepts a scalar and delegates to `Tenancy::find()`, a plain Eloquent query subject to the guard-conditional `ActiveScope`. Routing every entry through an instance makes `Tenancy::find()` unreachable in production (research F-05).

**Test**: an architecture test asserts no call site passes a non-`Tenant` first argument, and that `Tenancy::find` appears nowhere outside `vendor/`.

### C-2 — `resolve()` bypasses the status scope, then decides explicitly

```php
$tenant = Tenant::withoutActiveScope()->whereKey($tenantId)->first();

if ($tenant === null || ! $this->statusPolicy->permits($surface, $tenant, $route)) {
    throw new TenantNotResolvable();
}

return $tenant;
```

Whether a tenant may be entered must never depend on which guard happens to be authenticated.

**Test**: same tenant id, same suspension state, resolved identically under all four guards and under no guard.

### C-3 — Every exit path is `finally`-guarded

`run()` and `central()` must restore the **previous** context, not unconditionally end:

```php
public function run(Tenant $tenant, Surface $surface, Origin $origin, callable $callback): mixed
{
    $previousTenant  = $this->tenant;
    $previousSurface = $this->surface;

    $this->initialize($tenant, $surface, $origin);

    try {
        return $callback($tenant);
    } finally {
        $previousTenant !== null
            ? $this->initialize($previousTenant, $previousSurface, $origin)
            : $this->end();
    }
}
```

> **Why**: the package's `TenantRun::run()`, `Tenancy::central()` and `Tenancy::runForMultiple()` all lack `try`/`finally`. A throwing callback strands the process in the wrong context — which, under Octane, persists into the next request.

**Test**: callback throws → previous context restored; callback throws from central → central restored; nested `run()` unwinds correctly.

### C-4 — `end()` is idempotent and total

`end()` may be called when already central. After it, `check()` is `false`, `id()` is `null`, and `tenancy()->initialized` is `false`.

### C-5 — Memoisation

The resolved `Tenant` is held for the context's lifetime. Repeated `tenant()` calls issue no further queries (D-08).

**Test**: a request touching tenant context N times issues exactly one `tenants` query.

### C-6 — Forbidden fan-out

`Tenancy::runForMultiple()` must not be called. Its null form iterates every tenant via `cursor()` and it has no `try`/`finally`. Fan-out uses an explicit filtered collection with `run()` per tenant.

**Test**: architecture test asserts `runForMultiple` appears nowhere outside `vendor/`.

---

## Consumer rules

| Consumer | Permitted |
|---|---|
| Middleware | `resolve()`, `initialize()`, `end()` |
| Services | `id()`, `tenant()`, `check()`, `run()` |
| Repositories | `id()` only — for the second-layer predicate |
| Controllers | Nothing directly; context is ambient by the time an action runs |
| Form Requests | `tenant()` for scoped validation rules |
| Jobs | `run()` via `InitializeTenancyForJob` only |
| Console commands | `run()` after an explicit `--tenant` |

### C-7 — No tenant-sensitive constructor work

Constructors may only assign dependencies (REQ-077-002). They must not call `id()`, `tenant()`, or `check()`, query tenant data, or build and retain a scoped query builder.

> **Why**: route middleware runs *after* controller construction. Anything resolved in a constructor observes the previous request's context — which under Octane may belong to a different tenant.

**Test**: architecture test over all `Modules/*/App/{Http/Controllers,Services,Repositories}` constructors.
