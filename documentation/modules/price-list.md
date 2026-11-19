# PriceList Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Tenant staff manage price lists, prices, customer groups, and memberships.
Platform admins inspect that configuration across stores. Pricing resolves
the buyer’s override through `PriceListResolverInterface`. Buyer responses
expose the effective amounts without price-list or group identifiers.

**Namespace**: `Modules\PriceList`
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — required for B2B / wholesale stores

## Responsibility

Manages user groups and group-specific price lists. Enables B2B pricing
(wholesale, distributor, VIP) where specific user segments see different
prices than the general public. Price lists are applied as the second step
in the price resolution chain.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `UserGroup` | `user_groups` | `tenant_id`, `name`, `description`, `is_default` (unsignedTinyInteger) |
| `UserGroupMember` | `user_group_members` | `user_group_id`, `user_id` |
| `PriceList` | `price_lists` | `tenant_id`, `audience_type`, `user_group_id`, `priority`, `revision`, `name`, `currency_id`, `is_active`, `valid_from`, `valid_to` |
| `PriceListItem` | `price_list_items` | `price_list_id`, `variant_id`, `price` (decimal 10,2), `min_quantity` (unsigned int, default 1) |
| `PriceListVersion` | `price_list_versions` | `tenant_id`, `price_list_id`, `revision`, audience, priority, currency, validity dates, `percentage_adjustment`, activation/publication/cancellation timestamps |
| `PriceListVersionItem` | `price_list_version_items` | Unique `(price_list_version_id, variant_id, min_quantity)`, optional fixed `price` |
| `PriceListCsvRun` | `price_list_csv_runs` | Tenant, initiating staff member, list, draft and revision, status, row errors, expiry |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `PriceListServiceInterface` | `PriceListService` |
| `PriceListVersionServiceInterface` | `PriceListVersionService` |
| `PriceListCsvServiceInterface` | `PriceListCsvService` |

### Key Service Methods
- `PriceListResolverInterface::resolve(int $variantId, int $tenantId, string $currency, ?int $userId, int $quantity, \DateTimeInterface $evaluatedAt): ?PriceListPrice` — resolves the user's group membership internally and returns the active, in-window, min-quantity-eligible override price, or null
- `UserGroupServiceInterface::getGroupIdsForUser(int $userId, int $tenantId): int[]`
- `UserGroupServiceInterface::addMembers(int $groupId, array $userIds): void`
- `PriceListServiceInterface::syncItems()` upserts up to 200 scoped variant prices under a list lock. An invalid batch commits zero changes. A saved row is removed through its DELETE endpoint.

> Resolution lives in `Modules\Pricing\App\Services\Stages\BasePriceStage`
> (the first base-price candidate), NOT a separate stage. Feature 074 closed
> the `currency`/`currency_id` SQL defect and the always-null `userGroupId`
> gap documented by the `036-pricing-audit`.

## Price Resolution Integration

`BasePriceStage` tries the price list first, a regular quantity tier next, and
the catalog variant price as its final fallback. The flash-sale stage can
then use a lower eligible campaign price. Cart-only promotion, coupon, and
tax logic follows the base and flash stages.

The list must match the tenant, pricing currency, enabled flag, tenant-local
date, and buyer audience. Both calendar dates are inclusive. The entry must
match the requested sellable variant and quantity. A tenant-wide list must be
explicitly marked with `audience_type = 1`. A list with `audience_type = 2`
requires current membership in its same-tenant group. Unclassified legacy
lists remain in `review_required` until reviewed. Customer membership is
manual. The legacy `is_default` field is retained for older clients.

The prioritized resolver considers eligible entries before ranking lists.
Group prices take precedence over store-wide prices. Within an audience,
higher merchant priority wins, then the highest list ID breaks a tie.

Versioned lists use the latest published, uncancelled version whose
activation time has arrived. The resolver then checks that version’s audience
and validity window. When its window expires, the list stops contributing a
price until another version takes effect. Within the winning list, the
highest quantity threshold at or below the line quantity sets the unit price.

To use a signed percentage adjustment, add a blank-price row at quantity
one for each included tenant-owned SKU. The adjustment applies to the eligible
regular unit price and rounds once in payable currency before multiplication
by quantity. A qualifying fixed-price row in the list takes precedence.
Quantity breaks set unit prices. They allow purchases below a threshold and
do not set pack sizes or minimum order quantities.

## ACL Permission Keys (`config/acl.php`)

```
user_groups.show
user_groups.create
user_groups.update
user_groups.destroy
user_groups.manage_members
price_lists.show
price_lists.create
price_lists.update
price_lists.destroy
price_lists.manage_items
price_lists.publish
```

## API Endpoints

```
// Tenant
GET|POST         /api/tenant/v1/user-groups
GET|PUT|DELETE   /api/tenant/v1/user-groups/{group}
GET|POST         /api/tenant/v1/user-groups/{group}/members
DELETE           /api/tenant/v1/user-groups/{group}/members/{user}

GET|POST         /api/tenant/v1/price-lists
GET|PUT|DELETE   /api/tenant/v1/price-lists/{list}
GET|POST         /api/tenant/v1/price-lists/{list}/items
DELETE           /api/tenant/v1/price-lists/{list}/items/{item}

// Admin oversight
GET              /api/admin/v1/user-groups
GET              /api/admin/v1/user-groups/{group}
GET              /api/admin/v1/price-lists
GET              /api/admin/v1/price-lists/{list}
GET              /api/admin/v1/price-lists/{list}/items
```

Detail requests can omit the embedded relation with `include_items=0`.
Platform price-list reads require `price_lists.show` and `tenants.cross-tenant`.
Paginated items have a maximum page size of 100. Tenant readers can request
`include_revision=1` to read the page and revision together. Price list
header and item edits accept `expected_revision`. A stale edit returns
`409` and the current revision. Currency changes are blocked while items
exist. Group deletion is blocked while a list or retained version points to
the group.

## Drafts and publishing

Create a list as a draft or open a draft on an existing list. Opening the
first draft copies the legacy header and quantity rows into an initial
published version under the list lock. Versioned lists use draft endpoints
for subsequent edits and reject writes to legacy header and item endpoints.

After audience reconciliation and deployment of the versioned Tenant
Dashboard, use the tenant-scoped backfill to move untouched legacy lists
to versioned management. The default invocation reports candidate lists
and tiers. Applying it snapshots each list once and turns off its legacy
editor while retaining the currently eligible prices.

```bash
php artisan price-lists:backfill-versions 740
php artisan price-lists:backfill-versions 740 --apply
```

Apply the PriceList schema migrations before serving the version-aware price
resolver. Keep that resolver deployed while any multi-tier version is active.

Staff with `price_lists.publish` can activate a draft immediately or schedule
an ISO 8601 timestamp with a timezone offset. The same non-cancelled
activation time can appear only once per list. A scheduled version takes
effect during price resolution without a job at the activation time. A
pending version can be cancelled. Rollback publishes a copy of a previously
activated version with a new revision, retains its validity dates, and leaves
other scheduled versions in place. Publication, rollback, and cancellation
are recorded in the audit log.

Staff with `price_lists.show` can preview a variant for an active customer
in their store. Preview compares the live and proposed payable unit amounts
at the selected time, currency, and quantity. A selected draft or published
version is evaluated as the proposed configuration, with actual audience,
validity window and pricing precedence still in effect. Preview leaves prices
and carts untouched. See the [tenant API contract](../api-reference.md#price-list-drafts-and-publishing).

## CSV import and export

Import starts a queued dry run against the selected draft revision. Use a UTF-8
CSV with the columns `sku,min_quantity,price`. Use one row per SKU and
threshold, an integer quantity from 1 to 1,000, and a fixed amount in the draft
currency with up to two decimal places. A blank amount is reserved for a
quantity-one percentage inclusion row. The limit is 2 MiB and 5,000 data rows
per import. Staff can see the total number of errors and the first 100 row
errors. Apply a ready import once to the same draft revision. It upserts
matching tiers and leaves rows omitted from the file in place. Changes reach
buyers after publishing.

An export queues a snapshot of the selected draft revision, up to 5,000
rows. Exports preserve legacy thresholds above 1,000. Edit or omit those
rows before importing the file. Only the requesting staff member can access
the export in their tenant workspace. The scheduler prunes expired CSV runs daily. Import
validation and export use the `imports` and `exports` workers, and files
and reports expire after 24 hours.

## Contract pricing and assortment

The tenant assigns each active customer to one company location. The
location determines their company. A draft can target a company, a location,
a storefront channel, or a combination. A customer group on the same draft
further narrows eligibility. After matching the SKU, currency, dates, and
quantity, the highest-ranking eligible price is location, company, customer
group, then store-wide. Within the same audience, a matching channel takes
priority, followed by merchant priority and list ID.

A storefront channel is resolved from the configured API hostname within
the tenant. Route the browser and guest renderer through that hostname and
preserve it at the application boundary. For custom hosts, configure the
trusted tenant map in `TENANCY_STOREFRONT_CHANNEL_HOSTS` as JSON, for example
`{"trade.example.com":740}`. Sharing a neutral API hostname
uses the default storefront. Browser input cannot set the company, location,
or channel used for pricing. The staff preview accepts a same-tenant
`channel_id` so staff can simulate a channel for the selected customer.

Manage restricted products on **Pricing contracts** independently of list
prices. A product with a restriction requires all selected assignments.
An eligible buyer can still buy it at the regular price when no contract
price applies. Restricted products are checked in published catalog reads,
quote resolution, cart changes, and checkout. Stores with restricted
products bypass shared catalog composition caches.

## Vendor approval and funding

For each vendor SKU in a pilot draft, the store requests approval of its
fixed prices, currency, targeting, validity dates, unit floor, stacking
policy, and funding owner. Vendor staff approve or decline in an approved
tenant workspace. Changes to the negotiated terms require a new approval.
Publication freezes the accepted agreement with every quantity break for
that SKU and verifies the vendor can still sell in the store. A rollback
uses the agreement frozen with the historical version.

Vendor funding is the default. A tenant-funded agreement records a fixed
store contribution per unit in the list currency. Merchandise promotions
can stack only when allowed by the agreement and within the approved floor.
Free shipping remains a shipping discount. The per-unit contribution
multiplied by the purchased quantity is frozen separately on the order line.
It enters the commission basis and settlement without increasing the
customer charge. Partial refunds reverse the contribution based on the
cumulative share of merchandise money refunded.

Loyalty redemption is unavailable in a checkout with a contracted vendor
line. The current loyalty allocator spreads the discount across the order
and cannot preserve each contract floor. Gift cards and wallet credit
continue through the existing tender flow.

Run the schema migration before deploying the readers. Enable writes per
tenant through `PRICE_LIST_CONTRACT_TENANTS` after Phase 3 reconciliation.
Keep canonical tenancy and the tenant's priority price resolver enabled.
Configure the channel hosts, assign the tenant and vendor permissions, and
reconcile quote, commission, settlement, and refund amounts in that workspace
before expanding the pilot. Existing approved terms and product access rules
continue to be enforced if further contract authoring is disabled.

## Phase 1 rollout

Verify the forward migration against both existing `min_quantity` schemas
and a fresh database. Drain the prior pricing workers and deploy the new
audience policy with the schema before resuming pricing traffic. Older code
interprets an unclassified legacy list as store-wide. Load the backend routes
and fields before the dashboards start requesting the new item pages.

Run the audience report for pilot tenants. The command defaults to dry run.
Provide a reviewed JSON manifest to confirm intentionally public legacy lists.
Use each list’s current revision from the report.

```json
{"tenant_id": 740, "public_lists": [{"id": 741, "revision": 1}]}
```

```shell
php artisan price-lists:reconcile-audiences 740 --manifest=price-list-audiences-740.json
php artisan price-lists:reconcile-audiences 740 --manifest=price-list-audiences-740.json --apply
```

The manifest confirms audience and preserves a list’s enabled flag. If a
legacy group link belongs to another tenant or no longer exists, the forward
migration detaches it, disables the list, and saves the original group ID for
staff review along with the prior enabled setting. The manifest excludes those lists. Staff can review and
explicitly choose a valid audience in the dashboard.

Set `PRICE_LIST_COMPARISON_TENANTS` to a comma-separated list of pilot tenant
IDs. Compare the two audience-safe selections using the `Price list
precedence comparison differed.` event. The event records the tenant and
whether the outcome changed. Staff can reproduce differences with known test
carts and review which matching lists would win. Set
`PRICE_LIST_PRIORITY_TENANTS` for the reviewed tenants after the comparison.
Both settings default to an empty list. Apply configuration changes using the
normal deployment process. To roll back precedence, remove the tenant from
`PRICE_LIST_PRIORITY_TENANTS` and retain explicit audience eligibility and
the referenced-group delete protection.

## Database Tables

### `user_groups`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `description` | text | nullable |
| `is_default` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `user_group_members`

| Column | Type | Notes |
|---|---|---|
| `user_group_id` | bigint unsigned | PK (composite) |
| `user_id` | bigint unsigned | PK (composite) |

Primary key: `(user_group_id, user_id)`. FK: `user_group_id → user_groups`. Indexes: `INDEX(user_id)`

---

### `price_lists`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_group_id` | bigint unsigned | nullable; FK → user_groups, restrict |
| `audience_type` | tinyint unsigned | `1` store-wide, `2` customer group, `NULL` pending review |
| `legacy_user_group_id` | bigint unsigned | original invalid legacy link for reconciliation only |
| `legacy_is_active` | tinyint unsigned | enabled setting saved when a malformed link is detached |
| `priority` | integer | default `0` |
| `revision` | integer unsigned | starts at `1` and increments on mutations |
| `name` | varchar | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `is_active` | tinyint unsigned | default `1` |
| `valid_from` | date | nullable |
| `valid_to` | date | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, user_group_id, is_active)`

---

### `price_list_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `price_list_id` | bigint unsigned | FK → price_lists, cascade |
| `variant_id` | bigint unsigned | — |
| `price` | decimal(10,2) | — |
| `min_quantity` | unsigned integer, nullable, default 1 | Added by Feature 074 — the cart-line quantity threshold an override requires (NULL treated as 1) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(price_list_id, variant_id)`. Indexes: `INDEX(variant_id)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Product`

---

## PriceList — Business Feature Brief

### Problem & outcome

Segmented pricing — wholesale tiers, member prices, B2B contracts — beyond the single regular price. Outcome: tenant-scoped price lists (audience: user group/segment; validity window; currency) whose entries override base price in the PriceResolver at the "price list" priority (below flash sale).

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | List CRUD, entries, audience assignment | Own tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) vendor price lists on own products (e.g. their wholesale) | Own vendor + current tenant |
| User | — | Sees only the resolved price for their segment | — |

**MVP stories:** tenant defines "Wholesale −20%, min qty 10" for the `wholesale` group — acceptance: only authenticated group members resolve it; `min_quantity` honored per line; overlapping lists resolve by priority with a recorded winner; expired lists drop out without cache staleness.

**Marketplace scenarios:** tenant lists can cover vendor products (marketplace-wide member pricing) — vendor consent flag per tenant policy since it affects their gross.

**KPIs / risks / open decisions:** revenue share by list, override depth. Risks: forgotten expired-list caching, segment leakage (never expose which list won to the client). Open: quantity-break tiers inside one entry vs separate entries? who funds tenant-wide discounts on vendor items?

## Tenancy Ownership (Feature 077)

Price lists and user groups are `T`; list items and group-member links are `P→T`/pivot.
