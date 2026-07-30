# Multitenancy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Mechanism (actual, as built)

> **Important:** despite earlier planning notes, this platform does **NOT** use
> `stancl/tenancy` today. There is no package dependency, no `HasDomains`, no
> domain/subdomain resolution, no `InitializeTenancyBy*` middleware, and no
> global `BelongsToTenant` scope. This section describes what is actually in
> the codebase. (Feature 001 tracks the *future* migration to `stancl/tenancy`;
> until then, follow the manual-filter discipline below.)

Single-database multitenancy. All tenant data shares one database schema.
Tenant isolation is enforced at the **application layer** via a `tenant_id`
column on every tenant-owned table, filtered **manually** in each module's
Repository (no auto-scoping trait).

## Tenant Resolution

Every request to a tenant-scoped endpoint resolves the active tenant from
the **authenticated guard context** — implemented in
`app/Traits/ResolvesTenantContext.php`. There is no package middleware; the
`tenant_id` comes from the authenticated user's claim.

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
4. **`admin-api`** — intentionally **no tenant scope**. The Platform Admin is
   cross-tenant by design; admin queries are never filtered by `tenant_id`.

The resolved `tenant_id` is passed into the Service/Repository layer and
**never** read from the request body (constitution Principle I).

If a tenant-scoped request resolves to no tenant (e.g. a missing/invalid
identifier on a public endpoint), return **422** (validation) or **404**
(not-found) — never 403, which would leak tenant existence.

## Manual Filtering (no global scope yet)

Because there is no global tenant scope today, **every tenant-owned query
must be explicitly filtered** by `tenant_id`. The discipline is to
centralize this in each module's Repository so a future global scope
(`BelongsToTenant`) can be adopted without a rewrite — **do not scatter**
ad-hoc `where('tenant_id', ...)` calls across controllers and services.

Canonical pattern (from `TenantBranchRepository`):

```php
public function getByTenantId(int $tenantId, ...): Builder
{
    // Explicit tenant WHERE — required because there is no global scope yet.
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

Platform-admin cross-tenant queries simply omit the `where('tenant_id', ...)`
filter (they are scoped by the `permission:*` middleware, not by tenant).

## Tenant Isolation Rules

| Rule | Detail |
|---|---|
| Every tenant-owned table has `tenant_id` | FK → `tenants.id`, indexed |
| user-owned records carry both | `tenant_id` AND `user_id` |
| Vendor-owned records carry both | `tenant_id` AND `vendor_id` |
| Global lookup tables intentionally omit `tenant_id` | countries, states, cities, colors, tags, area data |
| Unique constraints are tenant-scoped | `UNIQUE(tenant_id, slug)`, `UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, code)` |
| `tenant_id` is NEVER accepted from request body | Always derived from the resolved guard context (or a validated query param on public storefront endpoints) |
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
today: `VendorAdmin` (031), `Settings` (032), `Brand` (034), `Product` (035),
`Pricing` (036). A missing, non-numeric, unknown or non-approved `X-Tenant-ID`
returns **404** with an identical body in all four cases.

## Commerce Data Isolation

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
| ContactMessage | ✓ | `user_id` (nullable) |
| Wishlist | ✓ | `user_id` |
| Cart | ✓ | `user_id` (authenticated users only — NOT NULL, no guest carts) |
| CartItem | ✓ | via `cart_id` |
| Coupon | ✓ | — |
| Order | ✓ | `user_id` (nullable for guest checkout) |
| OrderItem | ✓ | snapshots only |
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
| MediaUpload | ✓ for tenant media | `owner_type`, `owner_id`, optional `vendor_id` |
| ImportExport | ✓ | actor guard and optional `vendor_id` |
| Search | ✓ | index/filter by tenant, locale, visibility |
| RecommendationEngine | ✓ | tenant-local behavior signals only |
| MarketplaceOperations | ✓ | `vendor_id`, queue/status owner, escalation actor |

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
| `currency` | `USD` | Displayed and stored currency |
| `timezone` | `UTC` | Order timestamps, scheduled jobs |
| `tax_mode` | `none` | `inclusive`, `exclusive`, or `none` |
| `tax_percentage` | `0` | Default tax rate |
| `payment_gateway` | `cod` | Active payment provider |
| `shipping_origin_country_id` | — | For shipping rate and carrier calculation |
| `allow_guest_checkout` | `true` | Enable/disable guest carts |
| `marketplace_mode` | `multi_vendor` | `single_vendor` or `multi_vendor`; architecture supports both without removing vendor safeguards |
| `vendor_marketplace_enabled` | `true` | Enables vendor onboarding, vendor-admin workspace switching, commission, and settlement |
| `low_stock_threshold` | `5` | Default low-stock alert trigger |

## Validation Rules

Tenant-scoped `unique` and `exists` checks use the standard Laravel rule
builders with an explicit `tenant_id` clause — there is no package-provided
`$tenant->unique()` helper today:

```php
// In FormRequest rules() — tenant_id resolved from guard context, never body:
$tenantId = Auth::guard($this->guard)->user()->tenant_id;

'slug' => ['required', Rule::unique('products', 'slug')->where('tenant_id', $tenantId)],
'category_id' => ['required', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)],
```

For the public storefront surface (no auth-resolved tenant context), the
tenant identifier is a validated query param instead — see
`Modules/Tenant/App/Http/Requests/User/TenantBranch/ScopedByTenantRequest.php`.

## Multi-Tenant Security Checklist

Before any new endpoint or service method ships, verify:

- [ ] `tenant_id` is derived from the resolved guard context (`Auth::guard($guard)->user()->tenant_id`) or a validated query param on public storefront endpoints — never from the request body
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
