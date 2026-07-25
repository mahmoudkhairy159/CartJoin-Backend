# Implementation Plan: Webhook Module — Implementation

**Branch**: `069-webhook` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/069-webhook/spec.md`

## Summary

Webhook's models/migrations already match the doc's schema; this plan adds
the full Contract/Service/Repository stack across Admin/Tenant surfaces
(removing the out-of-scope User stub, confirming Vendor's Phase-2 status),
HMAC-SHA256 signed delivery with SSRF-protected subscriber URLs,
per-delivery retry (max 3) plus per-webhook auto-disable (3-day sustained
failure), and real dispatch wiring for the two currently-real event
producers (Inventory's low-stock check, User's registration flow).

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist), Laravel's HTTP client (for delivery), Laravel's queue system (`default` queue, per the doc).

**Storage**: MySQL/MariaDB. No new migration — `tenant_webhooks`/`tenant_webhook_deliveries` already exist with the correct schema.

**Testing**: PHPUnit feature tests under `Modules/Webhook/tests/Feature` (registered in `phpunit.xml`), including an HMAC-signature-verification test, an SSRF-rejection test, and a retry/auto-disable test.

**Target Platform**: Existing Laravel API — Admin/Tenant guards only; User surface removed; Vendor surface confirmed correctly empty (Phase 2).

**Performance Goals**: Delivery must never block the request that fired the domain event — always queued.

**Constraints**: The webhook secret must be stored via a reversible encryption mechanism (Laravel's `encrypted` cast), never hashed. A subscriber URL resolving to a private/internal IP must be rejected both at registration and at delivery time (resolve-then-connect pinning, not re-resolved at each attempt).

**Scale/Scope**: No new migrations. One new Contract/Service/Repository set, one new enum, one queued delivery job, one scheduled retry/auto-disable job, ACL configs for two guards, two real dispatch call sites added to already-real modules.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `tenant_webhooks`/`tenant_webhook_deliveries` are tenant-scoped via `tenant_id`, always resolved from context.
- **Principle II (Module-First Architecture)** — Full stack; `dispatch()` is a producer-owned entry point any real module can call (Inventory/User in this pass) without Webhook needing to know about their internals.
- **Principle III (Convention Over Invention)** — New `TenantWebhookDeliveryStatus` (`pending`/`delivered`/`failed`) backed enum with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering `webhooks.manage`/`webhooks.deliveries.view`/`webhooks.deliveries.retry`; no Vendor/User ACL, confirmed correctly out of scope.
- **Principle V (Migration Discipline)** — No new migration.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant}/v1/webhooks/...` prefixes.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the SSRF-rejection and HMAC-verification tests (the two highest-risk security properties in this spec).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/069-webhook/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Webhook/App/
├── Enums/
│   └── TenantWebhookDeliveryStatus.php  # NEW — pending/delivered/failed
├── Contracts/
│   └── WebhookDispatcherServiceInterface.php  # NEW — dispatch(), retry(), sendTest()
├── Services/
│   ├── WebhookDispatcherService.php     # NEW
│   └── SubscriberUrlValidator.php       # NEW — SSRF protection (private-IP rejection, resolve-then-connect pinning)
├── Jobs/
│   ├── DeliverWebhookJob.php            # NEW — queued, HMAC-signs, POSTs, records result
│   └── RetryFailedWebhookDeliveriesJob.php  # NEW — scheduled every 5 minutes
├── Repositories/
│   ├── TenantWebhookRepository.php          # NEW — extends CustomBaseRepository
│   └── TenantWebhookDeliveryRepository.php  # NEW
├── Http/
│   └── Controllers/
│       ├── Admin/WebhookController.php   # NEW (cross-tenant delivery health)
│       └── Tenant/WebhookController.php  # NEW (CRUD, test, deliveries, retry)
├── resources/{Admin,Tenant}/{TenantWebhook,TenantWebhookDelivery}/  # NEW — Resource
└── Providers/WebhookServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/Webhook/App/Http/Controllers/User/WebhookController.php  # REMOVED — out-of-scope stub

Modules/Webhook/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/Webhook/routes/{admin,tenant}-api.php  # MODIFIED — wire real routes
Modules/Webhook/routes/user-api.php             # MODIFIED — emptied (no User surface)
Modules/Webhook/routes/vendor-api.php            # UNCHANGED — confirmed correctly empty (Phase 2)

# Real dispatch wiring into already-real modules:
Modules/Inventory/App/...   # MODIFIED — low-stock threshold check calls dispatch('inventory.low_stock', ...)
Modules/User/App/...        # MODIFIED — registration flow calls dispatch('user.registered', ...)

Modules/Webhook/tests/Feature/  # NEW — SignedDeliveryTest, RetryAutoDisableTest, SsrfProtectionTest, RealEventWiringTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/Webhook`; two small additions to already-real modules (Inventory,
User) to call the new `dispatch()` entry point. `Modules/Webhook/tests`
must be added to `phpunit.xml`'s testsuites (confirmed not currently
present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
