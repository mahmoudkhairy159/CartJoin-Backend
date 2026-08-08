# Contract: model scoping

**Feature**: 077-stancl-tenancy-adoption · Satisfies REQ-077-019 … -025, -038

---

## 1. `BelongsToCurrentTenant` — the fail-closed wrapper

Modules use this concern; they never use `Stancl\Tenancy\Database\Concerns\BelongsToTenant` directly.

```php
trait BelongsToCurrentTenant
{
    use BelongsToTenant;   // package: TenantScope + creating hook + tenant() relation

    public static function bootBelongsToCurrentTenant(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                throw new TenantContextMissing(static::class);
            }
        });
    }
}
```

### M-1 — Creation without a tenant is an error, not a silent NULL

The package's `creating` hook stamps `tenant_id` only when tenancy is initialized; otherwise it leaves it unset, producing a raw NOT NULL database error (a 500) instead of a controlled failure. The wrapper converts that into an explicit, catchable exception naming the model.

### M-2 — Reads still fail closed at the boundary, not in the scope

`TenantScope::apply()` returns early when tenancy is uninitialized, adding **no predicate**. The wrapper does not change this — attempting to would break legitimate platform-admin cross-tenant reads. Fail-closed on reads is enforced by `InitializeCurrentTenant` refusing the request (404) before a query runs, plus the second enforcement layer below.

### M-3 — Both layers, always

| Layer | Mechanism | Fails |
|---|---|---|
| Primary | `TenantScope` global scope | Open when context is absent |
| Secondary | Centralized repository predicate on `TenantContext::id()` | Closed — no id means no query |

Both read the same `TenantContext` (REQ-077-038a), so they cannot select different tenants.

**Test (SC-016)**: disable the global scope in a test and assert cross-tenant reads are still zero. If that test passes trivially, the second layer is decorative and the requirement is unmet.

---

## 2. Eligibility

| Ownership | Trait? | Rule |
|---|---|---|
| `T`, `T-FIN` | **Yes** | `tenant_id` NOT NULL |
| `T?` | **Never** | `$tenantIdColumn` is one global static; nullable cannot carry different semantics |
| `P→T` | No | Protected through parent; `BelongsToPrimaryModel` only where a direct query path genuinely exists |
| `V`, `PIVOT`, `G`, `ROOT` | **Never** | Membership checks or intentionally unscoped |

### M-4 — Financial immutability

`T-FIN` models forbid changing `tenant_id` after creation (REQ-077-023) via an observer guard on `updating`, plus a test attempting reassignment on each financial model.

---

## 3. Interaction with `ActiveScope`

Most adopting models already use `HasActiveScope`. After adoption two global scopes apply, and `ActiveScope` is itself guard-conditional.

### M-5 — Isolation tests must isolate the variable

A missing row can mean "wrong tenant" **or** "inactive". Every isolation test asserts against a row that is **active and belongs to another tenant**, so only the tenant dimension can explain absence. A test using an inactive fixture proves nothing.

### M-6 — Bypasses are independent

`withoutActiveScope()` and the `withoutTenancy()` builder macro are separate. Platform-admin cross-tenant queries usually need **both**; calling one is a silent partial bypass. `withoutTenancy()` exists only on models using the trait — it is not a global helper.

---

## 4. Validation

### M-7 — Scoped rules

Where context exists, prefer `tenant()->unique(...)` / `tenant()->exists(...)` from `HasScopedValidationRules`. These require a `Tenant` **instance** and are unusable when uninitialized, so `admin-api` Form Requests use the explicit `Rule::unique(...)->where('tenant_id', $id)` form instead.

### M-8 — Known offenders

Fixed as their module adopts: `taxes.code` uniqueness; User email/phone/username; `exists:product_variants` in Wishlist / Pricing / Inventory; RecommendationEngine product existence; Faqs reorder existence; unscoped admin Tax uniqueness.

A validation rule must never confirm or deny the existence of another tenant's record (REQ-077-022) — an unscoped `exists:` is an enumeration oracle even when the row is never returned.

---

## 5. Raw data access

### M-9 — Explicit predicates

Paths bypassing the model layer get an explicit predicate or a documented platform-wide annotation (REQ-077-025). Known set: RecommendationEngine `DB::table` jobs, CouponRepository / CouponPriceResolver raw updates, CommissionRuleService on `tenant_vendors`, Cms slug validation, PriceListResolver on `user_group_members`, ReviewRepository purchase-proof via `order_items`, Inventory vendor variant counts, Wallet liability aggregations.

---

## 6. Response-shape regression

### M-10 — The `tenant` relation is pre-loaded on create

`BelongsToTenant::bootBelongsToTenant()` calls `setRelation('tenant', tenant())`. Any Resource using `whenLoaded('tenant')` therefore starts emitting a full Tenant payload — including the `image_url` append, which does URL generation — on **`store` responses only**, not on `index`/`show`.

Asymmetric and easy to miss. Every module's adoption checklist includes an assertion that its `store` response shape is unchanged.

---

## 7. Per-module gate

A module is adopted only when all of the following hold:

1. Every `T`/`T-FIN` model carries the trait; no `T?`/`V`/`G` model does.
2. The centralized repository predicate is retained and reads `TenantContext`.
3. Cross-tenant read, update, and delete return 404 on every guard the module exposes.
4. Route-model binding 404s cross-tenant.
5. Uniqueness and existence rules are tenant-scoped.
6. Raw-query paths carry predicates or are annotated.
7. Jobs are classified and declare their kind.
8. `store` response shape unchanged (M-10).
9. Composite `(tenant_id, …)` indexes added where the new leading predicate requires them.
10. Isolation tests registered in `phpunit.xml` and passing; disabling the global scope still yields zero cross-tenant reads.
