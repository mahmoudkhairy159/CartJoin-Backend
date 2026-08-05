You are a senior Laravel architect working on a modular-monolith, multitenant e-commerce marketplace.

Implement the Commission module described below as production-grade Laravel code. Do not produce only scaffolding, pseudocode, or a high-level plan. Inspect the existing project conventions first, then create or update the necessary migrations, models, services, repositories or query classes, policies, permissions, requests, resources, controllers, listeners, events, tests, and route registrations.

## Project architecture

* Laravel modular monolith
* Single shared database
* Strict tenant isolation
* Module namespace: `Modules\MarketplaceOperations\App\Commission`
* Module route files:

  * `admin-api.php`
  * `tenant-api.php`
  * `vendor-api.php`
* Authentication guards:

  * `auth:admin-api`
  * `auth:tenant-api`
  * `auth:vendor-api`
* Vendors and vendor admins may belong to multiple tenants.
* A vendor admin may access only the currently selected tenant and vendors explicitly assigned to that admin in that tenant.
* Never trust tenant IDs, vendor IDs, actor IDs, or ownership information supplied by the client without server-side validation.
* Follow the project’s existing module, DTO, service, action, repository, policy, response, exception, event, queue, testing, and coding conventions.

## Goal

Build an auditable commission engine that calculates the marketplace commission for each vendor-owned order item after successful payment capture.

The implementation must:

1. Resolve the applicable commission rule deterministically.
2. Calculate values using decimal-safe arithmetic.
3. Store an immutable commission snapshot per order item.
4. Reverse commission through ledger-style adjustments for refunds or returns.
5. Expose tenant and vendor APIs with strict authorization and tenant scoping.
6. Allow the SettlementPayout module to aggregate commission records and adjustments without changing historical commission rows.

## Models and tables

### `CommissionRule`

Table: `commission_rules`

Fields:

* `id`: bigint unsigned primary key
* `tenant_id`: bigint unsigned, required, FK to tenants, cascade on delete
* `vendor_id`: bigint unsigned, nullable
* `product_id`: bigint unsigned, nullable if supported by the existing product domain
* `category_id`: bigint unsigned, nullable
* `type`: enum `percentage`, `fixed`; default `percentage`
* `value`: decimal appropriate for percentages and fixed monetary values
* `priority`: integer, default `0`
* `status`: enum `active`, `inactive`; default `active`
* timestamps

Required indexes:

* `(tenant_id, vendor_id)`
* `(tenant_id, status)`
* `(tenant_id, category_id)`
* `(tenant_id, product_id)` when product-specific rules are supported

Add constraints or application validation that prevent invalid rule definitions.

A rule must represent exactly one supported scope:

* product-specific
* category-specific
* vendor-specific
* tenant-wide

Do not permit ambiguous combinations unless the existing architecture explicitly supports them.

### `OrderItemCommission`

Table: `order_item_commissions`

Fields:

* `id`
* `tenant_id`
* `order_id`
* `order_item_id`
* `vendor_id`
* `gross_amount`: decimal
* `commission_base_amount`: decimal
* `commission_amount`: decimal
* `commission_percentage`: nullable decimal
* `commission_type`: `percentage` or `fixed`
* `commission_value`: decimal snapshot
* `commission_rule_id`: nullable
* `resolution_source`: tenant default, vendor default, vendor rule, category rule, or product rule
* `resolution_trace`: nullable JSON
* `currency`: currency snapshot
* `status`: pending, available, settled, or reversed as appropriate to existing settlement conventions
* `created_at`

Add a unique constraint that prevents more than one original commission record for the same tenant and order item.

The record must preserve all information needed to explain the calculation after rules or vendor contracts change.

### `CommissionAdjustment`

Table: `commission_adjustments`

Fields:

* `id`
* `tenant_id`
* `vendor_id`
* `order_id`: nullable
* `order_item_id`: nullable
* `refund_id`: nullable
* `order_item_commission_id`: nullable
* `amount`: signed decimal
* `type`: refund, return, correction, goodwill, or manual
* `reason`: required for manual and correction adjustments
* `actor_id`: nullable morph
* `actor_type`: nullable morph
* `metadata`: nullable JSON
* `created_at`

Add indexes suitable for:

* vendor and settlement-period aggregation
* refund idempotency
* order-item audit lookup

Prevent duplicate reversals for the same refund or refunded quantity.

## Commission resolution

Implement a dedicated rule resolver, separate from monetary calculation.

Rule precedence must be deterministic:

1. Highest `priority`
2. On equal priority, most specific scope:

   * product
   * category
   * vendor
   * tenant-wide rule
3. Vendor-tenant contract default from `tenant_vendors.commission_percentage`
4. Tenant default, if the existing tenant configuration supports one
5. Platform default, if configured

Only active rules belonging to the current tenant may be considered.

A rule referencing a vendor, product, or category must be valid for the same tenant context.

The resolver must return a structured result containing:

* resolved type
* resolved value
* source
* matched rule ID
* priority
* specificity
* resolution trace

Do not silently choose between fully identical rules. Either prevent ambiguous duplicates at write time or throw a domain exception with enough information to diagnose the configuration.

## Calculation rules

Use `bcmath` or the project’s approved money/value-object abstraction. Never use binary floating-point arithmetic.

Calculate from immutable order-item snapshots, not current product, category, price, tax, coupon, or vendor data.

Use the Coupon module’s frozen line-level discount allocation.

The calculation base must be represented explicitly:

```text
item subtotal
- allocated item discount
+ commissionable shipping allocation
+ commissionable tax allocation
= commission base
```

Until the business decisions below are finalized, implement the base-building logic behind a configurable policy or strategy rather than hard-coding assumptions:

* commission on shipping: enabled or disabled
* tax treatment: tax-inclusive or tax-exclusive

Use safe defaults from existing project configuration. If no defaults exist, add clearly named configuration values and document the chosen defaults.

Percentage commission:

```text
commission = commission_base × percentage ÷ 100
```

Fixed commission:

* Apply according to the rule’s documented unit, preferably per order item.
* Never allow a positive fixed commission to exceed the commission base unless the project explicitly permits negative vendor proceeds.

Use the order currency’s minor-unit precision.

Define one rounding policy and apply it consistently. Where order-level allocation creates a rounding remainder, allocate the remainder deterministically using an existing allocation convention or, if none exists, by stable order-item ordering.

The same input must always produce the same result.

## Lifecycle

### Payment capture

Create `OnOrderItemConfirmedListener`.

When an order item’s payment becomes captured or confirmed:

1. Establish the tenant context from trusted order data.
2. Verify the order item belongs to the tenant.
3. Verify its vendor belongs to the tenant.
4. Resolve the rule.
5. Build the frozen commission base.
6. Calculate the commission.
7. Write one `OrderItemCommission` row in a database transaction.
8. Dispatch an appropriate domain event after commit.

The operation must be idempotent. Replayed events must not create duplicate commission records.

Do not rely only on application-level existence checks. Back idempotency with a database uniqueness constraint.

### Refund or return

Implement `CommissionService::reverse($refund)` or an equivalent domain action.

A refund must create a negative `CommissionAdjustment`; it must never edit or delete the original `OrderItemCommission`.

Support partial refunds and quantity-based partial returns.

Calculate the reversal proportionally from the original commission snapshot, not from current commission rules.

Ensure cumulative reversals cannot exceed the original commission amount, except through an explicitly authorized correction workflow.

The reversal operation must be idempotent.

Store enough references and metadata to trace:

* original commission
* refund
* refunded amount or quantity
* reversal calculation
* actor or system source

Dispatch a reversal event after commit.

### Settlement

The Commission module does not create settlement periods or payouts.

Provide query methods that allow SettlementPayout to aggregate:

```text
order item commissions
+ commission adjustments
```

for a tenant, vendor, currency, and time range.

Settled commission records and their source snapshots must be immutable.

If an order correction is required after settlement, create a compensating adjustment rather than rewriting history.

### Manual adjustments

Tenant admins and platform admins may create manual adjustments.

Requirements:

* tenant admin: own tenant only
* platform admin: may act across tenants according to platform permissions
* vendor admin: read-only
* reason is mandatory
* actor morph is populated from the authenticated principal
* audit event or audit log is written
* amount cannot be zero
* currency and vendor-tenant relationship must be validated
* use a transaction

## APIs

Implement versioned APIs using the module route files.

### Tenant API

Guard: `auth:tenant-api`

#### List rules

```http
GET /api/tenant/v1/commission-rules
```

Permission: `tenantPermission:commission.manage`

Support filters:

* vendor
* product
* category
* type
* status

Support pagination and deterministic sorting.

Return only rules from the authenticated current tenant.

#### Create rule

```http
POST /api/tenant/v1/commission-rules
```

Permission: `tenantPermission:commission.manage`

Input:

```json
{
  "vendor_id": null,
  "product_id": null,
  "category_id": null,
  "type": "percentage",
  "value": "12.50",
  "priority": 100,
  "status": "active"
}
```

Validate:

* tenant-scoped foreign keys
* valid scope combination
* percentage boundaries
* fixed amount boundaries
* duplicate or ambiguous rules
* current tenant ownership

Also implement update, activate/deactivate, show, and delete endpoints if consistent with existing project conventions. Do not hard-delete rules that are referenced by historical commission records; deactivate or soft-delete according to project standards.

#### Preview commission

```http
GET /api/tenant/v1/commissions/preview
```

Permission: `tenantPermission:commission.manage`

Parameters:

* `vendor_id`
* `product_id`, optional
* `category_id`, optional
* `amount`
* `currency`
* optional shipping, tax, and discount inputs when needed

Return:

* resolved source
* matched rule
* type
* value
* commission base
* commission amount
* resolution trace

The preview endpoint must use the same resolver and calculator as production capture logic. Do not duplicate business logic.

Clearly indicate that preview values are non-binding and that actual commission is calculated from frozen order-item snapshots.

#### Manual adjustment

Add a tenant endpoint for authorized manual adjustments.

### Vendor API

Guard: `auth:vendor-api`

#### List commissions

```http
GET /api/vendor/v1/commissions
```

Permission: `vendorPermission:commission.show`

The authenticated vendor admin may access only:

* the current tenant
* a vendor assigned to that admin
* records belonging to that vendor and tenant

Do not accept an unrestricted tenant ID or vendor ID from the request.

Support filters:

* date range
* order
* status
* currency
* settlement state

Return:

* gross amount
* commission base
* commission amount
* effective rate or fixed value
* rule source
* adjustments
* net commission after adjustments
* settlement status when available

Vendor admins may not create, update, recalculate, reverse, or delete commission data.

### Admin API

Guard: `auth:admin-api`

Implement platform-default management and cross-tenant reporting only if equivalent platform configuration and permissions already exist. Do not invent an unrelated configuration system.

All cross-tenant actions must require explicit platform permissions and must be audit logged.

## Authorization and tenant isolation

Apply tenant isolation at every layer:

* routes
* middleware
* request validation
* policies
* services
* queries
* model relationships
* jobs
* listeners
* exports

Do not rely solely on global scopes.

For every write, derive `tenant_id` from the authenticated context or trusted aggregate root. Never mass-assign it from client input.

Use tenant-scoped existence validation rather than generic `exists` rules.

Vendor access must verify the vendor-admin assignment for the current tenant, not merely that the admin belongs to the vendor somewhere else.

Jobs and queued listeners must serialize stable IDs and restore the tenant context before querying data.

Add tests proving that IDs from another tenant cannot be used to read, preview, create, update, reverse, or adjust commission data.

## Domain services

Prefer small, testable components such as:

* `CommissionRuleResolver`
* `CommissionBaseBuilder`
* `CommissionCalculator`
* `CreateOrderItemCommissionAction`
* `ReverseCommissionAction`
* `CreateCommissionAdjustmentAction`
* `CommissionPreviewService`
* `CommissionSettlementQuery`

`CommissionService` may act as a facade, but it must not become a large class containing all logic.

Use immutable DTOs or value objects for resolver and calculation results.

Use domain-specific exceptions for:

* missing commission configuration
* ambiguous rules
* invalid tenant relationship
* duplicate commission creation
* reversal exceeding available commission
* settled commission mutation attempt
* unsupported currency precision

## Data integrity

Add database constraints and application guardrails for:

* unique original commission per tenant and order item
* valid percentage range
* nonnegative configured rule value
* nonzero adjustment amount
* refund reversal idempotency
* same-tenant references
* immutable settled records

Where the database cannot enforce cross-table tenant consistency directly, enforce it transactionally in the domain layer and cover it with tests.

Use transactions for commission creation, reversal, and manual adjustment.

Use row locking where concurrent refunds or settlement pickup could produce over-reversal or double inclusion.

## Reporting and exports

Prepare query services for:

* commission by vendor
* commission by category
* marketplace take rate
* clawback ratio
* vendor statement detail

Do not tightly couple exports to controllers.

Vendor statement exports must respect the current tenant and vendor assignment.

## Events

Use existing project naming conventions. Equivalent events may include:

* `OrderItemCommissionCreated`
* `CommissionReversed`
* `CommissionAdjustmentCreated`

Dispatch only after successful transaction commit.

Event payloads should use stable IDs and minimal immutable data rather than serialized Eloquent models.

## Auditability

Every commission must be explainable later.

Store or expose:

* order-item snapshot values used
* commission base components
* selected rule
* resolver precedence
* rate or fixed amount snapshot
* rounding result
* adjustment history
* actor and reason for manual changes
* settlement state

Never recalculate historical commission for display using current rules.

## Tests

Create comprehensive automated tests using the project’s current testing framework.

At minimum, cover:

### Rule resolution

* product beats category on equal priority
* category beats vendor on equal priority
* vendor beats tenant-wide rule on equal priority
* higher priority beats greater specificity
* inactive rules are ignored
* another tenant’s rules are ignored
* vendor-tenant pivot fallback works
* tenant default fallback works
* platform default fallback works when configured
* ambiguous duplicate configuration fails deterministically

### Calculation

* percentage calculation
* fixed calculation
* discount allocation
* shipping enabled and disabled
* tax inclusive and exclusive
* zero base
* fixed commission cap
* currency precision
* deterministic rounding
* line-allocation remainder handling

### Capture

* commission created after payment capture
* duplicate event is idempotent
* snapshot remains unchanged after rule update
* cross-tenant vendor or order item is rejected
* transaction rollback leaves no partial record

### Refunds and returns

* full refund reversal
* partial refund reversal
* multiple partial refunds
* cumulative reversal cap
* duplicate refund event is idempotent
* rule changes do not affect reversal
* original commission is unchanged
* concurrent reversals do not over-reverse

### Authorization

* tenant admin can manage rules only in own tenant
* tenant admin cannot use another tenant’s vendor, category, or product IDs
* vendor admin can view only assigned vendor and current tenant
* vendor admin cannot modify rules or adjustments
* platform admin permissions are enforced
* guessed IDs do not leak cross-tenant data

### Settlement integrity

* settlement query returns the correct commissions and adjustments
* settled commission cannot be mutated
* post-settlement correction creates an adjustment

## Documentation

Update the module README with:

* architecture overview
* rule precedence
* commission-base formula
* rounding policy
* shipping and tax configuration
* lifecycle diagrams or textual flows
* API endpoints
* permissions
* emitted and consumed events
* settlement integration
* examples of full and partial refund calculations
* unresolved business decisions

## Important implementation constraints

* Do not use floats.
* Do not silently mutate historical financial records.
* Do not calculate from live product or category data after capture.
* Do not expose data across tenants.
* Do not allow vendor admins to alter commission records.
* Do not duplicate resolver or calculator logic between preview and capture.
* Do not swallow domain exceptions into generic successful responses.
* Do not add abstractions that conflict with established project conventions.
* Do not assume model names or event contracts when the repository contains an existing equivalent; inspect and reuse them.

## Required output

Before coding, inspect the repository and briefly report:

1. Existing patterns that will be reused.
2. Relevant models, events, permissions, and modules found.
3. Any schema or contract conflicts with this specification.
4. Business assumptions required because the repository does not answer them.

Then implement the module.

At completion, provide:

1. A concise summary of the implementation.
2. Files created and changed.
3. Database changes.
4. API endpoints and permissions.
5. Event integrations.
6. Tenant-isolation controls.
7. Test coverage and test results.
8. Remaining business decisions or limitations.
9. Any backward-compatibility or deployment concerns.

Use the following initial business defaults only when the project has no existing decision:

* percentage is stored as a human-readable percentage, where `10.00` means 10%
* commission is calculated per order item
* allocated item discounts reduce the commission base
* shipping is excluded from the commission base
* tax is excluded from the commission base
* fixed commission is capped at the nonnegative commission base
* monetary results use the currency’s minor-unit precision
* half-up rounding is used unless the project already defines a different financial rounding standard
* payment capture is the commission-recognition point
* historical records are append-only after settlement

Clearly place these defaults behind configuration or policy objects so they can be changed without rewriting the commission domain.
