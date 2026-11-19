# Subscription and merchant onboarding

Implemented in development on 18 November 2026. Payment simulation is explicitly test-only; no live platform charge or deployment is enabled. This module bills merchants for CartJoin, independently from buyer invoices, vendor commissions and payouts.

## Actors and boundaries

Platform admins use `subscriptions.show/manage` and `merchant-applications.show/manage`. Tenant staff use `subscriptions.show/manage` for their resolved store. Customers and vendors cannot manage platform billing. Tenant IDs come from context; platform admin tenant selection is an authorized URL parameter. Foreign-store invoices and quotes return 404. Public applications return a reference and status. POST /api/platform/v1/merchant-applications/status accepts the UUID receipt reference and matching normalized application phone in the body. It returns only status, with the same 404 for unknown pairs. Both endpoints are throttled.

## Packages and quotas

Packages have an immutable slug/version, monthly or annual cycle, exact decimal price/currency, trial/grace days, product/vendor/active staff limits, and Marketplace entitlement. Published versions and their translations are immutable. Publishing a higher commercial or test version retires earlier offers of the same slug and type. Existing contracts and invoice snapshots keep their accepted terms. Null means unlimited and zero means none. Existing merchants without an explicit subscription retain legacy access until reviewed enrollment.

Product creation and import, staff activation and restoration, and vendor approval enforce capacity on the server. Owning write services hold the tenant lock through the transaction, including when a legacy store is enrolling. Usage counts persisted products, approved vendor relationships, and active nonremoved staff including the owner. Removing products or suspending vendors to fit a lower package must preserve financial obligations.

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

Historical versions resolve a fixed compatibility grant list, with vendor grants limited to Marketplace packages. Merchants without a subscription use legacy access and their current commerce mode. In the create API, an explicit empty array saves no grants. With the field omitted, a new version inherits the latest grants for its slug and offer type, limited by its Marketplace setting. The first version of each type uses the compatibility list when the caller omits grants.

New quotes report added and removed keys and record the current and target grants. Removing a grant from an active paid subscription schedules the change at renewal, even at the same price and limits. The existing plan grants remain in place through the pending change and unpaid renewal. Settlement applies the renewed version. New invoices record their version's grants. Quotes created before this feature keep their original terms.

### Commercial catalog

The catalog seeder publishes four bilingual commercial offers in EGP. Each includes a 14-day trial and a 7-day grace period. Staff counts include the owner. The annual offer charges the full annual amount upfront.

| Package | Monthly | Annual | Annual savings | Products | Staff | Approved vendors |
|---|---:|---:|---:|---:|---:|---:|
| Store · المتجر | 499 | 4,990 | 998 | 500 | 3 | 0 |
| Marketplace · السوق متعدد البائعين | 1,499 | 14,990 | 2,998 | 5,000 | 10 | 25 |

After running the Subscription migrations, seed just the public catalog with the following command. Use `--force` for an approved production run.

```sh
php artisan db:seed --class='Modules\Subscription\Database\Seeders\SubscriptionPlanSeeder'
```

The seeder fills slugs with no commercial version. When a commercial version already exists, its publication, retirement and pricing decisions are preserved. Monthly and annual offers have separate slugs so they can be published together. Plans are grouped for comparison by the stable `package_key` values `store` or `marketplace`. Custom slugs have a null package key. Show annual savings only for matching currency, quotas, grants, and trial and grace terms. Payment collection requires a separate billing integration.

New applications, enrollments and plan changes use active published offers. Test offers are available for acquisition in local or testing environments with the test adapter enabled. Authorized staff can still inspect older and test versions in the admin catalog. Existing subscriptions and invoices continue to reference their original offer IDs.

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

Enrollment starts one trial at the accepted offer's duration. A zero-day offer requires activation before selling. During the trial, the accepted plan's feature and capacity rules apply. At the exact expiry time, new sales and expansion stop until an activation quote settles. Trial expiry by itself creates no invoice. Early paid activation starts the paid term at settlement and ends the trial.

Activation is quoted at the selected package price. Same-currency/cycle upgrades charge the remaining-time price difference using bcmath and retain the paid cycle end. A currency or cycle change, reduced limit, or Marketplace removal is scheduled at renewal. A quote expires after 15 minutes and binds the current plan, status, period, and commercial revision. An exact confirmation retry returns its original result. Zero-total invoices settle with a `no-charge:` reference.

A captured invoice stays paid if provisioning fails. `paid_unprovisioned` and its exact invoice ID are retained. Admin reconciliation rechecks current quotas and obligations. A fresh quote confirmation automatically voids unpaid invoices whose service period ended or whose terms were superseded. The void reason is recorded against the original invoice, and a retry with the original confirmation key returns the original receipt. An invoice with capture evidence stays in the finance workflow. Platform finance can also manually void an unpaid invoice with a retained reason. Scheduled changes and end-of-period cancellations can be revoked. Cancellation preserves access through the current period.

Hourly `subscriptions:process-cycles` queues tenant-aware maintenance jobs. A paid period's grace deadline is fixed by its accepted contract and applies even before the next job runs. The service-terms backfill carries forward recorded deadlines for existing paid periods. After grace, new cart quantities, checkout, catalog expansion, seats and vendor approvals are restricted. Authorized order history, fulfillment, returns, refunds, finance, eligible exports, and exact checkout replay remain available. Renewal reuses the current invoice for the same period and terms. When the renewal period itself has elapsed, the merchant reviews a fresh activation quote. A blocked downgrade remains pending until the authorized merchant resolves the blockers or revokes it.

## Notices and recovery

Billing events enqueue private notices for the owner and eligible delegates. The owner can choose in-app only (the default) or in-app plus email. Email requires platform billing mail to be enabled and the recipient to prove ownership of their current account address. Access, verification, and the selected channel are checked again at delivery. Recipients see their preferred English or Arabic language.

The outbox tracks each event, recipient, and channel separately. Trial reminders are due seven days and one day before expiry, and a paid grace reminder is due one day before its deadline. Notices also cover trial expiry, renewal, changes, billing exceptions, access restoration, and finite quota thresholds. Writes check the changed resource for quota warnings. Product imports evaluate warnings once per chunk that adds products while enforcing capacity on each row. Delivery rechecks current quota usage and unresolved billing blockers. Each quota threshold has one notice per accepted plan and period, including notices skipped when usage fell before delivery.

Capacity checks and plan-fit revalidation use locking current counts under the
tenant serialization lock. An earlier MySQL Repeatable Read snapshot must not
hide another writer's committed usage. Quota-warning counts also read current
usage; the notice-key lookup locks the current row so repeated warnings do not
fail an otherwise permitted write against a stale snapshot.

Development verification includes four native MySQL two-process cases: the last
product slot, staff seat and approved-vendor slot each accept one write and reject
the other with `capacity_exceeded`; two permitted product writes crossing 80%
both succeed and retain one warning. Both children were observed waiting on the
tenant lock. These cases do not by themselves close import/job concurrency or
cross-tenant independence acceptance. The focused lifecycle/notice suite passes
36 tests and 180 assertions. The revoked-delegate email test explicitly holds the
delivery job pending until revocation rather than sending synchronously first.

The scheduler recovers queued deliveries in bounded batches, including pending deliveries older than 24 hours. Automatic retries for known failures have an attempt limit and a 24-hour window. Platform finance can inspect delivery status and retry known failures beyond that window. Uncertain email outcomes remain available for operator review only. Run workers for `default` and `maintenance` with the subscription scheduler.

## Assisted merchant activation

### Recorded billing lifecycle evidence

Development addition for [merchant lifecycle reporting](../planning/35-merchant-lifecycle-analytics.md): billing records append-only accepted-term receipts on actual enrollment and every successful invoice application, including same-plan renewals that produce no plan-change or access-restoration audit. The receipts freeze plan/currency/amount, period and grace boundaries, revision, source occurrence/knowledge clocks and trusted test provenance. They do not change charges, invoice status, entitlement decisions or payout behavior. Source collection has no customer-marketing consent dependency.

An original positive paid-term boundary has at most one renewal-gap anchor. Upgrades within the same end date do not reset its onset or accepted original grace. Reads qualify the logical boundary only once it has passed, with no timely applied continuation or effective pre-boundary cancellation. Trial expiry and no-charge periods are not failed paid renewals. A delayed cycle worker cannot move the original boundary. Actual confirmed invoices retain their binding to the original source term/episode; later subscription pointers cannot retarget recovery to another obligation.

Initial activation-payment failures and captured-but-unprovisioned exceptions have separate invoice-specific episode identities. Capture/decline observations require the matching original payment-producer record, amount and currency. Test provider evidence, invoice/plan test provenance and trusted server test context remain test facts even if mutable surrounding data changes. The current public billing adapter is test-only, so its acceptance is not genuine commercial cash recovery. No-charge application is a separate noncash outcome. An ordinary timely renewal is continuity, not recovery from a gap.

Episode payment recovery and applied service terms are separate. A genuinely funded bound obligation can be paid while provisioning remains blocked; only successful application records the service-term outcome. Applying a new term during grace can resolve the billing obligation even though new sales had not yet been restricted. Independent administrative tenant restrictions remain effective. The separate `service_restored` event records the existing actual access-restoration condition; neither a notice nor a login is proof of recovery. Source projections never claim a notice caused payment or external delivery occurred.

`MerchantBillingLifecycleReadInterface` exposes bounded `episodesBatch` and `eventsBatch` using the neutral `RetainedEvidenceBatch`. Finite per-episode summaries query complete retained history without a lifetime event cap. Both occurrence and independent recording must precede the exclusive knowledge cutoff; SQL/ISO clocks retain six microseconds. The owner ports expose no contacts, payment references or free-text notes. Legacy markers express unknown prior terms rather than inventing historical receipts.

Tenant deletion uses a two-phase anonymous retention hook: capture only original opened episode identity/scope/kind, occurrence/recording and test flags before cascades, then persist only after actual SQL deletion. Failed deletes and rolled-back transactions leave no committed marker. Deleted-scope outcomes become unknown; future term anchors not opened before deletion never become speculative failures. Anonymous current-source-unavailability diagnostics also prevent a complete-zero claim when private histories have been removed, including regeneration of an earlier cutoff. Existing financial foreign keys and financial business rules remain unchanged.

The additive `090250` migration creates owned source tables, reversible parent scope keys and explicit rollout/legacy metadata. Missing source tables during staged development do not fabricate evidence or alter existing billing writes. This is a development implementation; live provider activation and deployment remain separate.

A public application accepts business and owner names, phone, optional email, requested mode and optional published package. An identical replay returns the original application reference, even after the selected offer retires or a reviewer approves a replacement. Reusing a key for different details returns a validation error. A new application for an unavailable offer returns 422 and prompts the merchant to select an available offer.

Submission creates an application for review. An authorized reviewer selects an eligible offer and records review notes. Approval atomically creates a tenant, owner role and account, package trial, and requested eligible mode. The application keeps its requested offer separately from the approved offer. For older approved applications where the original selection was overwritten, the original is shown as unknown. The owner uses the verified password recovery flow to prove ownership and set a password.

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
| Merchant notices | GET/PUT `notifications`; POST `notifications/email/challenge` and `notifications/email/verify` under the tenant billing prefix |
| Finance notices | GET `notices` and POST `notices/{noticeId}/retry` under the admin tenant billing prefix |
| Finance only | Admin POST `invoices/{id}/reconcile`, `invoices/{id}/void` |
| Admin applications | `/api/admin/v1/merchant-applications` GET; `/{id}/approve`, `/{id}/reject` POST |
| Readiness | Tenant `/api/tenant/v1/onboarding`; admin `/api/admin/v1/tenants/{tenantId}/onboarding` GET |

Quote/enrollment: `plan_id`. Confirmation: `quote_id`, `idempotency_key`. Test evidence: `event_id`, `succeeded`. Cancellation: `cancel_at_period_end`. Finance void: `reason` (10–1000 chars). Approval: `plan_id`, `review_notes` (10–2000 chars). Bodies cannot choose tenant_id.

Package creation accepts optional `feature_keys`, a list of distinct registered strings. Unknown keys and vendor grants on a non-Marketplace package return 422. Package responses include `feature_keys` and effective `feature_details` entries containing `key`, `audience`, and the localized `label` and `description`. The `is_acquirable` boolean reflects eligibility in the current deployment. The admin tenant subscription response includes `feature_access` with `mode: "enforce"`, the source (`legacy` or `plan`) and each key's `granted`, `available` and `reason` for the store default. Quotes include `base_feature_keys`, `feature_keys`, `gained_feature_keys` and `removed_feature_keys`.

Unavailable offer responses use HTTP 422 with `errors.code` set to `offer_unavailable` and a localized `errors.plan_id` message. Admin applications return `requested_offer: {plan_id}` alongside the existing `plan_id`, which identifies the approved offer after provisioning. A null value for `requested_offer.plan_id` means that the applicant chose no offer. A null `requested_offer` means the original selection is unknown.

## Data and live activation

Global: subscription_plans/translations, merchant_applications. Tenant-owned: tenant_subscriptions, subscription_invoices, subscription_quotes, subscription_change_requests, subscription_payment_events, subscription_audit_entries, subscription_notices. Evidence and audits are append-only; invoices freeze plan and quote terms.

`SUBSCRIPTION_TEST_ADAPTER_ENABLED` permits simulation only in local/testing and only for invoices marked test. No live capture, automated provider retry or tax certification is claimed. Tax is zero in this approved test commercial model. Before live activation, configure the approved provider/account, tax/legal terms, commercial package amounts, authenticated provider callbacks, reconciliation and operational ownership. Live deployment is a separate user decision.

## Merchant application lifecycle evidence (development, 19 November 2026)

`MerchantApplicationLifecycleReadInterface` retains actual submitted, rejected and provisioned stages. Submission replay is deduplicated, and repeated rejection does not move its first retained clock. Unused review enum values are not invented stages; visitors who never submit an application are not measurable onboarding dropoff.

Application evidence is global/hybrid before provisioning, without an automatic tenant scope. An optional tenant filter uses only the retained provision binding visible before the exclusive knowledge cutoff, never a mutable current application tenant field. Rows contain no applicant contacts, public reference, reviewer identity or review notes. The actual approval transaction also records the Tenant-owned provision binding; a source failure rolls back the application decision, tenant, owner, trial and receipts together.

Clocks preserve six fractional digits. Frozen rollout diagnostics and contradictory or missing stage evidence remain unknown rather than being labeled dropoff. `subscription.merchant_lifecycle_source_is_test` is trusted server configuration; choosing a test offer does not permanently relabel a genuine application or tenant. Financial test classification belongs to separate billing evidence.

This application source supports [merchant lifecycle analytics](../planning/35-merchant-lifecycle-analytics.md); dashboard, browser and media acceptance are separate release gates.
