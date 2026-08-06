# Implementation Plan: Outbound Tenant Webhooks

**Branch**: `master` (active feature selected through `.specify/feature.json`) | **Date**: 2026-08-06 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/069-webhook/spec.md`

## Summary

Implement the necessary outbound-integration module as an Admin/Tenant Laravel
module surface. Add tenant-scoped subscription management, a versioned event
catalog, encrypted per-subscription secrets, SSRF-safe pinned delivery, immutable
payload snapshots, HMAC signing, attempt history, five jittered retries, three-day
auto-disable, notification, block/unblock controls, and adapters for every real v1
commerce event. Remove the unrelated User stub; keep Vendor explicitly deferred.

## Technical Context

**Language/Version**: PHP 8.1+ with `declare(strict_types=1);`; Laravel 12

**Primary Dependencies**: Existing `nwidart/laravel-modules`,
`prettus/laravel-repository`, `tucker-eric/eloquentfilter`, Laravel HTTP client,
queue, scheduler, encryption, events, validation, and Notification service. No new
Composer dependency.

**Storage**: Existing shared MySQL/MariaDB schema plus additive Webhook migrations.
The legacy database enum is converted to a tiny integer, and delivery-attempt and
health/audit fields are added reversibly.

**Testing**: PHPUnit feature/unit tests under `Modules/Webhook/tests`, registered in
`phpunit.xml`. Tests are written in this implementation but are not executed without
the repository owner's separate confirmation.

**Target Platform**: Existing Laravel JSON API and queue workers; Tenant and Admin
JWT surfaces only.

**Project Type**: Laravel modular-monolith web service.

**Performance Goals**: Producer transactions perform no network I/O; dispatch work
is queued after commit. Tenant/Admin list endpoints remain paginated. Response
diagnostics are capped at 8 KiB. Delivery connection timeout is 5 seconds and total
timeout is 15 seconds.

**Constraints**: Tenant identity never comes from request data. Wrong-tenant access
is 404. Outbound URLs are HTTPS/443, redirect-free, public-address only, and cURL
resolution is pinned to the validated address. Exact payload bytes and public
delivery ID remain stable across attempts. Automatic attempts are capped at six
total (initial + five retries).

**Scale/Scope**: Two primary entities plus one attempt entity; two service contracts,
three concrete repositories, two API controllers, two FormRequest pairs plus action
requests, resource/collection classes, two jobs, event catalog/serializer/listener,
one notification, and narrow producer-event additions in Order, Shipping, Review,
OrderReturn, and User.

## Constitution Check

*GATE: Passed before research and re-checked after design.*

- **I — Tenant Isolation: PASS.** Every tenant repository method requires a
  trusted tenant ID; both delivery and attempt tables carry `tenant_id`; nested IDs
  are verified under the same tenant and parent; producer adapters take tenant ID
  from the committed model. Cross-tenant lookups return 404.
- **II — Module-First Architecture: PASS.** Webhook business logic stays in
  `Modules/Webhook`; controllers depend on `WebhookServiceInterface`; dispatch
  consumers depend on `WebhookDispatcherServiceInterface`; repositories extend
  `CustomBaseRepository`. Producer modules publish producer-owned events only.
- **III — Convention Over Invention: PASS.** ApiResponseTrait, FormRequests with the
  mandatory failed-validation envelope, Resources/Collections, filters, integer
  backed enum helpers, and existing queue/event patterns are reused.
- **IV — Layered Guards/RBAC: PASS.** Admin and Tenant routes have explicit guard and
  one permission middleware entry. `acl.php` and `tenant_acl.php` are registered.
  User/Vendor routes expose nothing.
- **V — Migration Discipline: PASS.** Changes are additive/reversible and module
  scoped; booleans and statuses are tiny integers; all new tenant tables have
  cascade foreign keys. The old native enum is corrected by a reversible migration.
- **VI — API Consistency: PASS.** Routes live under `api/admin/v1` and
  `api/tenant/v1`, with `admin-api.webhooks.*` and `tenant-api.webhooks.*` names.
- **VII — Observability/Testability: PASS.** Network delivery and retry are queued;
  scheduler registration is explicit; attempt rows and bounded logs expose failure
  state; PHPUnit coverage is added but execution remains user-controlled.

No constitution waiver is required.

## Project Structure

### Documentation (this feature)

```text
specs/069-webhook/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/api-contracts.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
Modules/Webhook/
├── App/
│   ├── Contracts/{WebhookServiceInterface,WebhookDispatcherServiceInterface}.php
│   ├── Enums/{TenantWebhookDeliveryStatus,WebhookAttemptTrigger}.php
│   ├── Exceptions/UnsafeWebhookUrlException.php
│   ├── Filters/{TenantWebhookFilter,TenantWebhookDeliveryFilter}.php
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant}/WebhookController.php
│   │   ├── Requests/Tenant/Webhook/*.php
│   │   └── Resources/{Admin,Tenant}/Webhook/*.php
│   ├── Jobs/{DeliverWebhookJob,RetryFailedWebhookDeliveriesJob}.php
│   ├── Listeners/DispatchOutboundWebhook.php
│   ├── Models/{TenantWebhook,TenantWebhookDelivery,TenantWebhookDeliveryAttempt}.php
│   ├── Notifications/WebhookSubscriptionDisabledNotification.php
│   ├── Repositories/{TenantWebhookRepository,TenantWebhookDeliveryRepository,TenantWebhookDeliveryAttemptRepository}.php
│   ├── Services/{WebhookService,WebhookDispatcherService,WebhookDeliveryService,SubscriberUrlValidator}.php
│   └── Support/{WebhookEventCatalog,WebhookEventSerializer}.php
├── Database/migrations/*_harden_outbound_webhooks.php
├── config/{config,acl,tenant_acl}.php
├── routes/{admin-api,tenant-api,user-api,vendor-api}.php
└── tests/{Feature,Unit}/

Modules/{Order,Shipping,Review,OrderReturn,User}/App/Events/   # narrow producer-owned events
Modules/{Order,Shipping,Review,OrderReturn,User}/App/...       # dispatch only after commit
documentation/modules/webhook.md
documentation/README.md
phpunit.xml
AGENTS.md
CLAUDE.md
```

**Structure Decision**: Webhook owns delivery policy and serialization. Producer
modules expose only factual committed domain events, avoiding direct dependencies on
Webhook. Existing Order/Payment/Refund/Inventory events are consumed without changing
their contracts; missing Shipping/Review/Return/User producer signals are added at
their authoritative transition points.

## Complexity Tracking

No constitution violations or exceptional architecture are introduced.
