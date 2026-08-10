# [OPS] Queued listeners bypass suspended-tenant work policy

**Module:** Wallet
**Category:** ops
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php:14-32`
- `Modules/Wallet/App/Listeners/ReleaseWalletOnOrderCancelled.php:14-34`
- `Modules/Wallet/App/Providers/EventServiceProvider.php:23-32`

**Related code:**
- `app/Jobs/Concerns/TenantAwareJob.php:9-15`
- `app/Jobs/Middleware/InitializeTenancyForJob.php:19-51`
- `config/tenancy.php:18-19`

**Related documentation:**
- `.specify/memory/constitution.md:83-91`

**Related specs:**
- `specs/061-wallet/spec.md:286-290`

## Description

Wallet's scheduled jobs initialize tenant context and hold/quarantine work for inactive or missing tenants, but its four queued cross-module listeners do not use that middleware.

## Evidence

Listeners implement `ShouldQueue` with `InteractsWithQueue` only. `TenantAwareJob` attaches `InitializeTenancyForJob`, which validates tenant existence/activity and establishes background context. Stancl queue bootstrappers are intentionally disabled. Explicit repository predicates prevent a demonstrated cross-tenant read, but policy enforcement is skipped.

## Expected behavior

All tenant-owned background units should establish the tenant context and obey inactive-tenant hold/quarantine policy before financial processing.

## Actual behavior

Refund restoration and hold release listeners can execute for suspended tenants without the standard background-work context, logging, or held-work lifecycle.

## Why it matters

Financial changes can occur while a tenant is administratively suspended, and operations lose consistent provenance/release controls.

## Root cause

The tenancy concern was designed for jobs but was not adapted to queued listeners/events.

## Reproduction / Failure scenario

1. Queue a Wallet refund or release listener.
2. Suspend the tenant before the worker handles it.
3. Process the queue.
4. The listener executes instead of entering held background work.

## Suggested direction

Add listener-compatible tenant middleware or wrap each queued event with an explicit tenant-aware unit of work using the event's immutable tenant ID.

## Tests required

- Suspended tenant listeners are held, not executed.
- Missing tenant listeners are quarantined.
- Reactivation releases work exactly once.
- Active tenant listeners establish background context and log tenant provenance.

## Affected modules

- Order, Payment, Refund, Tenant, and queue operations.

## Dependencies / Related findings

- `BUG-002-wallet-capture-failure-leaves-paid-orders-pending.md`

## Recommendation

Apply one shared background tenancy policy to both jobs and queued listeners.

## Acceptance criteria

- Every Wallet queued listener validates and initializes its tenant.
- Suspended/missing tenant behavior matches scheduled Wallet jobs.
- Explicit tenant predicates remain as defence in depth.
