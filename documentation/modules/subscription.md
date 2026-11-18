# Subscription and merchant onboarding

Implemented in development on 18 November 2026. Payment simulation is explicitly test-only; no live platform charge or deployment is enabled. This module bills merchants for CartJoin, independently from buyer invoices, vendor commissions and payouts.

## Actors and boundaries

Platform admins use `subscriptions.show/manage` and `merchant-applications.show/manage`. Tenant staff use `subscriptions.show/manage` for their resolved store. Customers and vendors cannot manage platform billing. Tenant IDs come from context; platform admin tenant selection is an authorized URL parameter. Foreign-store invoices and quotes return 404. Public applications return a reference and status. POST /api/platform/v1/merchant-applications/status accepts the UUID receipt reference and matching normalized application phone in the body. It returns only status, with the same 404 for unknown pairs. Both endpoints are throttled.

## Packages and quotas

Packages have an immutable slug/version, monthly or annual cycle, exact decimal price/currency, trial/grace days, product/vendor/active staff limits, and Marketplace entitlement. A published version and its translations cannot be edited or deleted. Publishing a higher version retires earlier offers while preserving existing contracts and invoice snapshots. Null means unlimited; zero means none. Existing merchants without an explicit subscription retain legacy access until reviewed enrollment.

Product creation/import, staff creation/reactivation/restoration and vendor approval enforce capacity on the server. Owning write services hold a tenant lock through the transaction. Usage counts persisted products, approved vendor relationships and active nonremoved staff, including the owner. Removing products or suspending vendors to fit a lower package must preserve financial obligations.

### Versioned package features

In the admin dashboard, open **Packages & versions** to select tenant, vendor and customer grants on a new package version. **Create next version** copies an existing version's grants. New packages created in the editor start with an empty selection. Publishing a version makes it available to eligible merchants. Subscriptions continue to reference their accepted version until a change takes effect.

| Audience | Registered actions |
|---|---|
| Tenant | Import catalog products and respond to reviews |
| Vendor | Respond to reviews in an approved Marketplace workspace |
| Customer | Add products to a wishlist and subscribe to stock alerts |

The expanded catalog also covers these optional actions:

| Audience | Additional actions |
|---|---|
| Tenant | Export the catalog spreadsheet, answer product questions, and create coupons, flash sales and outbound webhook subscriptions |
| Vendor | Answer product questions in an approved Marketplace workspace |
| Customer | Submit a new purchase-eligible review, vote on an eligible review and ask a product question |

Package versions published before the expansion inherit the newly registered actions that previously had no package gate. Their original explicit selections, pricing and quotas still apply. New package versions save explicit grants with feature catalog version 2. Removing an inherited grant in a new paid contract uses the existing scheduled-downgrade flow. Previously issued quotes and invoices retain their recorded terms.

The admin tenant subscription overview shows whether the current version grants each feature and the effective store default. The API applies that default and any vendor or customer exception together with existing permissions, approval, ownership and transaction rules. Vendor grants require a Marketplace package. Decisions also check the store's current mode and existing pending Marketplace exit restrictions. See [Package feature controls](settings.md#package-feature-controls).

Historical versions resolve a fixed compatibility grant list, with vendor grants limited to Marketplace packages. Merchants without a subscription use legacy access and their current commerce mode. In the create API, an explicit empty array saves no grants. With the field omitted, a new version inherits the latest same-slug grants, limited by its Marketplace setting. A new slug created by an older client uses the compatibility list.

New quotes report added and removed keys and record the current and target grants. Removing a grant from an active paid subscription schedules the change at renewal, even at the same price and limits. The existing plan grants remain in place through the pending change and unpaid renewal. Settlement applies the renewed version. New invoices record their version's grants. Quotes created before this feature keep their original terms.

### Commercial catalog

The catalog seeder publishes four bilingual version 1 offers in EGP. Each includes a 14-day trial and a 7-day grace period. Staff counts include the owner.

| Package | Monthly | Annual | Products | Staff | Approved vendors |
|---|---:|---:|---:|---:|---:|
| Store · المتجر | 499 | 4,990 | 500 | 3 | 0 |
| Marketplace · السوق متعدد البائعين | 1,499 | 14,990 | 5,000 | 10 | 25 |

After running the Subscription migrations, seed just the public catalog with the following command. Use `--force` for an approved production run.

```sh
php artisan db:seed --class='Modules\Subscription\Database\Seeders\SubscriptionPlanSeeder'
```

The seeder creates only missing slugs. Any existing version with the same slug preserves the administrator's publication, retirement and pricing decisions. Monthly and annual offers have separate slugs so they can be published together. The seeder writes plan records and translations only. Payment collection requires a separate billing integration.

## Billing workflow

```mermaid
flowchart TD
  E[Reviewed enrollment] --> T[Trial]
  T --> Q[15 minute server quote]
  Q --> C[Explicit confirmation and idempotency key]
  C --> I[Immutable invoice and package snapshot]
  I --> P{Payment evidence}
  P -->|Test success or zero amount| A[Active service period]
  P -->|Declined| F[Failure recorded; existing paid access retained]
  A --> R[Renewal invoice]
  R --> G[Past due and grace]
  G --> S[Restrict new sales; retain servicing]
  P -->|Captured but usage changed| X[Paid provisioning exception]
  X --> M[Finance review and idempotent reconciliation]
  M --> A
```

Enrollment is idempotent and cannot reset a trial. Activation is quoted at the selected package price. Same-currency/cycle upgrades charge the remaining-time price difference using bcmath and retain the paid cycle end. Any currency/cycle change, reduced limit or Marketplace removal is scheduled at renewal; no implicit currency conversion occurs. A quote expires after 15 minutes and binds the current plan, status and period. Confirmation is replay-safe and allows one unresolved change invoice. Zero-total invoices settle with a `no-charge:` reference and require no provider event.

A captured invoice stays paid if provisioning fails. `paid_unprovisioned` and its exact invoice ID are retained. Admin reconciliation rechecks current quotas/obligations; an old invoice cannot roll back a later package. Unpaid invoices may be voided only by an authorized platform admin with a retained reason. Paid invoices cannot be voided. Scheduled changes and end-of-period cancellations can be revoked; cancellation preserves access through the current period.

Hourly `subscriptions:process-cycles` queues tenant-aware maintenance jobs. Renewal is invoiced once; it never automatically charges a provider. Grace is anchored to period end. After grace, new cart quantities, checkout, catalog expansion, seats and vendor approvals are restricted. Authorized order history, fulfillment, returns, refunds, finance and exports remain available. This does not set the tenant's global active flag to false. Checkout idempotency replay remains available after restriction.

## Notices and recovery

Billing audits enqueue private English/Arabic owner notices in a transactional outbox. Delivery is idempotent and database-only. T−7/T−1 trial reminders use stable source keys. Jobs retry three times; hourly recovery retries unsent notices created within the preceding day. Older failed notices remain stored for operator review and explicit delivery retry. A missing owner or queue failure cannot undo a committed billing action. Ensure a scheduler and workers for `default` and `maintenance` are running.

## Assisted merchant activation

A public application accepts business/owner names, phone, optional email, requested mode and optional published package. A stable idempotency key cannot be reused for different details. Submission does not create a store. An authorized reviewer approves/rejects with notes. Approval atomically creates a tenant, owner role/account, package trial and requested eligible mode; retry returns the original result. The random owner secret is never returned. Owner access requires the existing verified password recovery flow; reviewer approval does not verify phone ownership.

Readiness checks business profile, owner login, currency, shipping origin, payment method, actually publishable catalog and package. This is a setup checklist, not evidence of live provider certification or completed operational pilot.

## API contracts

All endpoints return the standard `{data, success, statusCode, message}` envelope. Paginated invoice/application data is `{data: [...], pagination: {...}}` inside envelope data.

| Surface | Prefix and operations |
|---|---|
| Public | `/api/platform/v1/plans` GET; `/merchant-applications` POST (throttled) |
| Admin packages | `/api/admin/v1/subscription-plans` GET/POST; `/features` GET; `/{id}/retire` POST |
| Admin billing | `/api/admin/v1/tenants/{tenantId}/subscription` |
| Tenant billing | `/api/tenant/v1/subscription` |
| Billing actions | GET overview, `plans` (tenant only), `invoices`, `invoices/{id}`; POST `enroll`, `quotes`, `changes`, `invoices/{id}/test-payment`; PUT `cancellation`; DELETE `changes/scheduled` |
| Finance only | Admin POST `invoices/{id}/reconcile`, `invoices/{id}/void` |
| Admin applications | `/api/admin/v1/merchant-applications` GET; `/{id}/approve`, `/{id}/reject` POST |
| Readiness | Tenant `/api/tenant/v1/onboarding`; admin `/api/admin/v1/tenants/{tenantId}/onboarding` GET |

Quote/enrollment: `plan_id`. Confirmation: `quote_id`, `idempotency_key`. Test evidence: `event_id`, `succeeded`. Cancellation: `cancel_at_period_end`. Finance void: `reason` (10–1000 chars). Approval: `plan_id`, `review_notes` (10–2000 chars). Bodies cannot choose tenant_id.

Package creation accepts optional `feature_keys`, a list of distinct registered strings. Unknown keys and vendor grants on a non-Marketplace package return 422. The catalog returns localized `key`, `audience`, `label`, and `description` entries. The admin tenant subscription response includes `feature_access` with `mode: "enforce"`, the source (`legacy` or `plan`) and each key's `granted`, `available` and `reason` for the store default. Package responses include `feature_keys`. Quotes include `base_feature_keys`, `feature_keys`, `gained_feature_keys` and `removed_feature_keys`.

## Data and live activation

Global: subscription_plans/translations, merchant_applications. Tenant-owned: tenant_subscriptions, subscription_invoices, subscription_quotes, subscription_change_requests, subscription_payment_events, subscription_audit_entries, subscription_notices. Evidence and audits are append-only; invoices freeze plan and quote terms.

`SUBSCRIPTION_TEST_ADAPTER_ENABLED` permits simulation only in local/testing and only for invoices marked test. No live capture, automated provider retry or tax certification is claimed. Tax is zero in this approved test commercial model. Before live activation, configure the approved provider/account, tax/legal terms, commercial package amounts, authenticated provider callbacks, reconciliation and operational ownership. Live deployment is a separate user decision.
