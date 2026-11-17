# Multitenancy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.


## Central customer cutover — 17 November 2026

Customer identity is global: one credential account works across eligible storefronts. `users.tenant_id` is immutable nullable first-registration attribution only; origin deletion sets it null and preserves the account. Never use signup origin for commerce scope. The global customer JWT identifies the person; every private request independently validates its trusted storefront and local relationship. Missing/conflicting context and local denial return 404. Automatic cross-domain browser SSO is not implemented.

`tenant_customers` is unique per tenant/customer and holds local access state and default addresses. Login/authorized requests create it idempotently without resetting restrictions. Tenant operators change local flags only; deletion revokes local access while preserving identity and history. Merchant-created accounts require ownership-verified password setup. Tenant identity imports are prohibited; trusted platform imports preserve origin.

Identity uniqueness and lookup are global. Ambiguity fails closed, provider sign-in requires an already-linked identity, and email matches never silently link credentials. Migration preflight rejects collisions without automatic merges. Verified guest claims reuse existing central accounts without changing credentials or origin.

Commerce, addresses, wallet, rewards and groups remain tenant-owned. Notifications carry private tenant scope or explicitly global null scope; deleting a store deletes its private notifications. Lists, exports and acquisition metrics use store relationships; signup-origin metrics are separately named. This section supersedes older tenant-owned customer identity descriptions below. Staff and vendor guards are unchanged.

## Mechanism (actual, as built)

The platform uses `stancl/tenancy` 3.x only as a canonical in-memory tenant
context and Eloquent global-scope primitive. It remains a **single shared
database** architecture: package database, filesystem, cache, Redis, route,
domain, feature, and ID-generation facilities are disabled. The module-owned
integer `tenants.id` remains authoritative.

Tenant isolation is two-layered. `BelongsToCurrentTenant` supplies automatic
Eloquent scoping for classified tenant-owned models, while repositories and raw
queries retain an explicit `tenant_id` predicate as defence in depth. Removing
either layer must not expose another tenant's records.

## Tenant Resolution

Every tenant-scoped API request passes through `InitializeCurrentTenant` after
authentication and before route-model binding. It resolves one `Tenant` model
instance and initializes `TenantContext`; `EndTenancyAfterResponse` always
reverts the context, including exception and terminable paths.

Resolution by guard (`config/auth.php`, JWT driver):

1. **`tenant-api`** — the Tenant Admin's own `tenant_id`
   (`Auth::guard('tenant-api')->user()->tenant_id`). Self-service only; the
   acting tenant can never touch another tenant's data.
2. **`vendor-api`** — the Vendor Admin's selected workspace tenant. The
   `X-Tenant-ID` header selects the workspace, validated against
   `tenant_vendors WHERE vendor_id = ? AND tenant_id = ? AND status = approved`
   (a vendor admin may only operate on a tenant their vendor is approved on).
3. **`user-api`** — the Customer's own `tenant_id` when authenticated.
   Unauthenticated (guest) storefront browsing resolves tenant from a
   validated `X-Tenant-ID` header (ctype_digit, positive, tenant exists,
   `is_active=1`) — per `035-product-audit`. Missing/invalid → **404**.
4. **`admin-api`** — central by default. Cross-tenant access must be explicitly
   permissioned. Acting for one tenant uses `CentralTenantService::forTenant()`
   with an audit reason and guaranteed context teardown.

The resolved `tenant_id` is passed into the Service/Repository layer and
**never** read from the request body (constitution Principle I).

Missing, malformed, unknown, suspended, non-member, unapproved-vendor, and
claim-mismatch failures all return the same **404** envelope, never 403.

## Two-layer query enforcement

Classified `T` and `T-FIN` models use `BelongsToCurrentTenant`. Explicit
predicates remain centralized in repositories so Eloquent scope bypasses and
raw-query paths remain safe. `T-FIN` models also use
`ImmutableTenantAssignment` to reject tenant reassignment.

Canonical pattern (from `TenantBranchRepository`):

```php
public function getByTenantId(int $tenantId, ...): Builder
{
    // Retained predicate: defence in depth even if the global scope is removed.
    $query = $this->model->where('tenant_id', $tenantId)->filter($filters);
    ...
}

public function findOneByTenantId(int $tenantId, int $id, ...): ?Model
{
    // A foreign-tenant row resolves to null → caller reports 404.
    return $this->model
        ->where('tenant_id', $tenantId)
        ->where('id', $id)
        ->first();
}
```

Platform-admin cross-tenant queries use explicit central-access APIs and, when
necessary, disable both the package scope and the legacy active scope. Scope
bypass must never be implicit.

## Tenant Isolation Rules

| Rule | Detail |
|---|---|
| Every tenant-owned table has `tenant_id` | FK → `tenants.id`, indexed |
| user-owned records carry both | `tenant_id` AND `user_id` |
| Vendor-owned records carry both | `tenant_id` AND `vendor_id` |
| Global lookup tables intentionally omit `tenant_id` | countries, states, cities, colors, tags, area data |
| Unique constraints are tenant-scoped | `UNIQUE(tenant_id, slug)`, `UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, code)` |
| `tenant_id` is NEVER accepted from request body | Always derived from the resolved guard/workspace/storefront context |
| Cross-tenant reads require explicit platform-admin authority | Only `admin-api` routes legitimately omit the `tenant_id` filter, gated by the `permission:*` middleware |
| Cross-tenant access returns 404, not 403 | Prevents tenant/resource existence enumeration |

## Vendor Multi-Tenancy Special Case

Vendors are the **only actor that breaks the simple tenant-owned model**.

| Entity | `tenant_id` | Explanation |
|---|---|---|
| `vendors` | ✗ (none) | Vendor is a global organization, not owned by any single tenant |
| `vendor_admins` | ✗ (none) | Vendor admin belongs to the vendor org, not a tenant |
| `tenant_vendors` | ✓ + `vendor_id` | The **relationship** is tenant-scoped (approval, commission) |
| `vendor_payout_accounts` | ✓ + `vendor_id` | Payout config is per vendor-tenant pair |
| Products managed by vendors | ✓ + `vendor_id` | Product lives on a specific tenant but is owned by vendor |

**Vendor admin scope rule**: A vendor admin request must always be validated
against `tenant_vendors WHERE vendor_id = auth.vendor_id AND tenant_id = current_tenant AND status = approved`.
This check happens in `ResolveVendorTenantMiddleware` on every request.

The middleware is owned by `Modules\Vendor` and **reused, not reimplemented**, by
every module exposing a vendor surface — mounted on that module's whole
`api/vendor` route group in its `RouteServiceProvider`. Modules consuming it
today include `VendorAdmin`, `Settings`, `Brand`, `Product`, `Pricing`,
`Category`, `Tax`, `Reports`, and tenant-specific `Notification` routes. `Area`,
`Currency`, and `Auth` are explicitly global. A missing, non-numeric, unknown or non-approved `X-Tenant-ID`
returns **404** with an identical body in all four cases.

## Commerce Data Isolation

### Deliberately hybrid (`T?`) tables

These tables never receive the automatic model trait because `NULL` has a
defined platform-level meaning: `feature_flags`, `support_tickets` and their
children, `audit_logs`, `payment_events` (unattributed webhook quarantine),
`upload_sessions`, `dashboard_widget_snapshots`, `commerce_report_snapshots`,
and `vendor_addresses`. Every access path must state whether it is central or
carry an explicit tenant predicate. `loyalty_tiers` and
`order_gift_card_redemptions` were resolved as tenant-owned and are tightened
by the Feature 077 backfill migrations.

| Module | `tenant_id` | Additional scope |
|---|---|---|
| Auth | varies | Guard-specific provider; vendor sessions require validated tenant workspace |
| Settings | ✓ where tenant/vendor-specific | `vendor_id` for vendor-tenant settings |
| Branch | ✓ | optional `vendor_id` in branch access pivot |
| Category | ✓ | — |
| Brand | ✓ | — |
| Vendor | ✗ on `vendors`; ✓ on pivot | `tenant_vendors` validates marketplace relationship |
| VendorAdmin | ✗ | `vendor_id`; tenant resolved per request |
| Product | ✓ | `vendor_id` for vendor-owned listings; variant/image mutations verify parent-product ownership (`035-product-audit`) |
| Pricing | ✓ | `user_group_id`, `vendor_id`, currency where applicable; vendor surface dual-scoped via the shared middleware (`036-pricing-audit`) |
| Banner | ✓ | — |
| FlashSale | ✓ | — |
| Promotion | ✓ | product/category/User eligibility |
| FAQ | ✓ | — |
| CMS | ✓ | locale and publish status |
| Wishlist | ✓ | `user_id` |
| Cart | ✓ | `user_id` (authenticated users only — NOT NULL, no guest carts) |
| CartItem | ✓ | via `cart_id` |
| Coupon | ✓ | — |
| Order | ✓ | `user_id` (nullable for guest checkout), `vendor_id` (nullable FK → `vendors`; one order per vendor group, `NULL` = tenant/platform-owned products; vendor-surface scoping key since 2026-09-05) |
| OrderItem | ✓ | snapshots only; frozen `vendor_id` (always populated, line-level redaction) |
| InventoryBalance | ✓ | `variant_id`, `location_id` |
| InventoryReservation | ✓ | `variant_id`, polymorphic `referenceable` |
| PaymentIntent | ✓ | `order_id` |
| Payment | ✓ | `order_id` |
| Refund | ✓ | `order_id`, `payment_id`, optional vendor item scope |
| Shipment | ✓ | `order_id` |
| ShippingZone | ✓ | — |
| ShippingProvider | ✓ for tenant credentials | global provider catalog |
| Address | ✓ | `user_id`, `branch_id`, `order_id`, or `vendor_id` by owner |
| Review | ✓ | `user_id`, `product_id`, verified purchase |
| Return/RMA | ✓ | `order_id`, `user_id`, optional `vendor_id` |
| Tax | ✓ | area/zone and product tax class |
| Commission | ✓ | `vendor_id`, `order_item_id` |
| Settlement/Payout | ✓ | `vendor_id`, settlement period |
| StoreCredit/Wallet | ✓ | `user_id`, currency |
| SupportTicket | ✓ | polymorphic creator/assignee, optional `vendor_id` |
| Dashboard | ✓ | actor-specific cache keys |
| Report | ✓ | platform admins may aggregate across tenants |
| AuditLog | ✓ nullable | platform-level logs may omit tenant; vendor logs include `vendor_id` |

| Search | ✓ | index/filter by tenant, locale, visibility |
| RecommendationEngine | ✓ | tenant-local behavior signals only |

## Index Strategy for Tenant-Owned Tables

Every tenant-owned table must have the following minimum indexes:

```sql
-- Basic tenant filter
INDEX(tenant_id)

-- Status-filtered queries (most commerce tables)
INDEX(tenant_id, status)

-- Date-range queries
INDEX(tenant_id, created_at)

-- Storefront catalog queries
INDEX(tenant_id, is_active, published_at)

-- user-owned record queries
INDEX(tenant_id, user_id, created_at)

-- Slug / code lookups
UNIQUE(tenant_id, slug)   -- or code/sku
```

## Tenant Settings

Each tenant configures their commerce settings in `tenant_settings`:

| Setting | Default | Purpose |
|---|---|---|
| `currency_id` | platform default | Displayed and stored currency |
| `timezone` | `UTC` | Order timestamps, scheduled jobs. **DERIVED** from `countries.timezone` of the shipping-origin country — read-only on every API surface |
| `tax_rate` | `0` | The tenant's effective tax rate. **DERIVED** — mirrored from the tenant's active `taxes` row by `Modules\Tax`'s `TaxObserver`; `taxes` stays the source of truth. Read-only on every API surface |
| `shipping_origin_country_id` | — | For shipping rate and carrier calculation; also drives `timezone` |
| `shipping_origin_state_id` | — | Must belong to the origin country |
| `shipping_origin_city_id` | — | Must belong to the origin state |
| `allow_guest_checkout` | `true` | Enable/disable guest carts |
| `vendor_marketplace_enabled` | `true` | Enables vendor onboarding, vendor-admin workspace switching, commission, and settlement |
| `return_window_days` | `14` | Return/RMA eligibility window |
| `vendor_product_auto_publish` | `false` | Platform-admin only; a tenant admin gets 422 |

Tax MODE (inclusive vs exclusive) is a single platform-wide setting,
`config('pricing.tenant_tax_mode')` — not a per-tenant column. It is the value
Pricing's `TaxStage` applies and the one Commission's `inherit` tax treatment
follows, so the two can never disagree.

## Validation Rules

Tenant-scoped `unique` and `exists` checks use Laravel rule builders with an
explicit `tenant_id` clause read from `TenantContext`:

```php
// In FormRequest rules() — tenant_id resolved once, never from input:
$tenantId = app(TenantContextInterface::class)->id();

'slug' => ['required', Rule::unique('products', 'slug')->where('tenant_id', $tenantId)],
'category_id' => ['required', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)],
```

The public storefront uses the same context after canonical host/header
resolution; validators do not implement a second resolver. See
`Modules/Tenant/App/Http/Requests/User/TenantBranch/ScopedByTenantRequest.php`.

## Multi-Tenant Security Checklist

Before any new endpoint or service method ships, verify:

- [ ] `tenant_id` is derived from `TenantContext` — never from the request body
- [ ] All `exists:` validation rules are tenant-scoped via `Rule::exists()->where('tenant_id', $resolvedTenantId)`
- [ ] All `unique:` validation rules are tenant-scoped via `Rule::unique()->where('tenant_id', $resolvedTenantId)`
- [ ] No cross-tenant data leak is possible in the query path (every tenant-owned query is explicitly filtered by `tenant_id` in the Repository)
- [ ] Platform-admin cross-tenant access is guarded by `auth:admin-api` + the `permission:*` middleware (admin queries legitimately omit the `tenant_id` filter)
- [ ] Error responses return 404 (not 403) when a resource from another tenant is requested

### Additional Checks for Vendor Routes

- [ ] Every `auth:vendor-api` endpoint validates the `X-Tenant-ID` workspace against `tenant_vendors.status = approved`
- [ ] Vendor queries are dual-scoped: `WHERE vendor_id = auth('vendor-api')->user()->vendor_id AND tenant_id = <resolved workspace>`
- [ ] Vendor admins cannot see another vendor's products, orders, or inventory even on the same tenant
- [ ] Vendor admins cannot approve their own application to a tenant
- [ ] Vendor admin login requires `tenant_id` — validate the approved relationship before issuing token

## Isolation Monitoring and Backfill Evidence

Synthetic cross-tenant probes feed `IsolationViolationReporter`; an unexpected
success produces the critical `tenancy.cross_tenant_success` security event.
Backfill reconciliation reports are stored centrally under
`storage/app/tenancy-backfills` and retained for 365 days by default, subject to
longer incident or legal holds.
