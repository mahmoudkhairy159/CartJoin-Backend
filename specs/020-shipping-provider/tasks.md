# Tasks — Feature 020 Shipping Provider

> Ordered, atomic, commit-sized. Each row maps to one implementer step.
> Mark with `[x]` on completion.

## Phase 1 — Config + lang

- [x] T001 — Rewrite `config/config.php` with `cache_prefix`, `webhook_id_ttl`, `default_driver` keys.
- [x] T002 — Create `config/acl.php` with `shipping-providers.{show,create,update,destroy}` keys.
- [x] T003 — Create `config/tenant_acl.php` with provider/rate-quote/label permission keys.
- [x] T004 — Create `lang/en/app.php` and `lang/ar/app.php` with all message + label keys.

## Phase 2 — Models (no migrations)

- [x] T005 — `ShippingProvider`: add `HasActiveScope`, bool casts for `supports_labels`/`supports_tracking`, `tenantBindings()` HasManyThrough, fillable align.
- [x] T006 — `TenantShippingProvider`: add `setCredentialsAttribute` encrypting mutator (Crypt), `getHasCredentialsAttribute` accessor.
- [x] T007 — `ProviderRateQuote`: add `currency()` BelongsTo, `scopeUnexpired`, `getIsExpiredAttribute`.
- [x] T008 — `ShipmentLabel`: add `shipment()` soft-ref BelongsTo (Shipment model from Shipping module).

## Phase 3 — Contracts

- [x] T009 — Create `CarrierInterface.php` (getRates, purchaseLabel, verifyWebhookSignature, normalizeTrackingEvent).
- [x] T010 — Create `ShippingProviderServiceInterface.php` (extends BaseServiceInterface).
- [x] T011 — Create `ProviderRateQuoteServiceInterface.php`.
- [x] T012 — Create `ShipmentLabelServiceInterface.php`.
- [x] T013 — Create `ShipmentTrackingServiceInterface.php`.
- [x] T014 — Create `ShippingWebhookServiceInterface.php`.

## Phase 4 — Repositories

- [x] T015 — `ShippingProviderRepository` (model() + fileFields []).
- [x] T016 — `TenantShippingProviderRepository`.
- [x] T017 — `ProviderRateQuoteRepository`.
- [x] T018 — `ShipmentLabelRepository` (fileFields `label => label_path`).

## Phase 5 — Manual driver

- [x] T019 — Create `App/Carriers/ManualCarrier.php` implementing `CarrierInterface`: getRates reads unexpired manual quotes; purchaseLabel stores label_path/tracking_number; verifyWebhookSignature returns true; normalizeTrackingEvent maps payload to normalized shape.

## Phase 6 — Services

- [x] T020 — `ShippingProviderService` (admin CRUD via BaseService + tenant list/enable/credentials/toggle/detach with 404-on-cross-tenant).
- [x] T021 — `ProviderRateQuoteService` (CRUD + tenant list filtered + unexpired scope).
- [x] T022 — `ShipmentLabelService` (list/create for shipment + tenant scoping).
- [x] T023 — `ShipmentTrackingService` (resolve shipment by tenant_id → return events array; null when not found).
- [x] T024 — `ShippingWebhookService` (resolve driver by provider code, verify signature, dedupe by `X-Webhook-Id`, normalize + persist tracking event inside transaction).

## Phase 7 — Resources

- [x] T025 — `Admin/ShippingProvider/{ShippingProviderResource, ShippingProviderCollection}.php`.
- [x] T026 — `Tenant/ShippingProvider/{TenantShippingProviderResource, Collection}.php` (NEVER serializes credentials; surfaces `has_credentials`).
- [x] T027 — `Tenant/ProviderRateQuote/{ProviderRateQuoteResource, Collection}.php` (amount as string, currency_code via whenLoaded, is_expired computed).
- [x] T028 — `Tenant/ShipmentLabel/{ShipmentLabelResource, Collection}.php`.
- [x] T029 — `User/ShipmentTracking/ShipmentTrackingResource.php`.

## Phase 8 — Form requests

- [x] T030 — `Admin/ShippingProvider/{Store,Update}ShippingProviderRequest.php`.
- [x] T031 — `Tenant/ShippingProvider/{EnableShippingProviderRequest, UpdateCredentialsRequest}.php`.
- [x] T032 — `Tenant/ProviderRateQuote/StoreProviderRateQuoteRequest.php`.
- [x] T033 — `Tenant/ShipmentLabel/StoreShipmentLabelRequest.php`.

## Phase 9 — Controllers

- [x] T034 — `Admin/ShippingProviderController.php` (BaseController CRUD).
- [x] T035 — `Tenant/TenantShippingProviderController.php` (list/enable/credentials/activate/deactivate/detach).
- [x] T036 — `Tenant/ProviderRateQuoteController.php` (BaseController CRUD + tenant scope).
- [x] T037 — `Tenant/ShipmentLabelController.php` (list/create/destroy for shipment).
- [x] T038 — `User/ShipmentTrackingController.php`.
- [x] T039 — `Webhook/ShippingWebhookController.php` (unauthenticated; resolves provider code + dispatches to service).

## Phase 10 — Routes + provider wiring + seed

- [x] T040 — `routes/admin-api.php` — provider CRUD.
- [x] T041 — `routes/tenant-api.php` — 3 controllers.
- [x] T042 — `routes/user-api.php` (rewrite) — tracking.
- [x] T043 — `routes/webhook.php` (new) — unauthenticated ingestion.
- [x] T044 — `App/Providers/RouteServiceProvider.php` (new) — register 4 surfaces incl. webhook (no guard).
- [x] T045 — Rewrite `ShippingProviderServiceProvider.php` — bind 5 service interfaces + CarrierInterface + carrier.manual named binding + load acl merges.
- [x] T046 — Rewrite `ShippingProviderDatabaseSeeder.php` to seed `manual` + `aramex` providers, sample tenant activation, sample rate quote.
- [x] T047 — Run `php artisan route:clear` and verify route list shows all 5 surfaces; run `php artisan optimize` to confirm container bindings resolve.

## Phase 11 — Convergence

- [x] T048 — Run `/speckit.converge`: re-check spec/plan/tasks against code; verify credentials never echoed, cross-tenant 404 paths, webhook idempotency, and append any gaps as new tasks.
- [x] T049 — Quickstart validation scenarios 1–10 (manual, requires running server + seeded data + JWTs).

## Phase 11 — Convergence follow-ups (2026-07-05)

Discovered during `/speckit.converge` re-check against code; applied directly.

- [x] T050 — Schema reconciliation: live `shipping_providers` table uses `status` (tinyInteger) not `is_active`. Updated the migration to match the DB, reverted `ShippingProvider` model to `status` fillable + cast (no `HasActiveScope` — ActiveScope hard-codes `is_active`). Updated resource/request/seeder accordingly.
- [x] T051 — Lang completeness: added `admin.shipping_providers.{created,updated,deleted}-successfully` keys (en + ar) so the Admin controller message methods resolve cleanly without fallback hacks.
- [x] T052 — TOCTOU on tenant deletes: `ProviderRateQuoteController::destroy` and `ShipmentLabelController::destroy` now call `->delete()` on the already-resolved model instance instead of `deleteOne($id)` (which would re-resolve without scope).
- [x] T053 — Webhook route hardening: added `->where('provider', '[a-z0-9\-]+')` constraint on the `{provider}` segment so arbitrary route probes can't reach the controller with malformed codes.
