# Tasks — Feature 021 Shipping Module

Ordered for safe, dependency-respecting execution.

## Phase A — Schema

- [ ] T001 — Migration: `2026_07_04_000100_convert_shipping_zone_regions_to_polymorphic.php` (add regionable_type/regionable_id, back-fill from legacy columns, drop legacy).
- [ ] T002 — Migration: `2026_07_04_000200_add_vendor_id_to_shipments_table.php` (vendor_id + composite index).
- [ ] T003 — Run `php artisan migrate --graceful`; verify both applied.

## Phase B — Models

- [ ] T004 — Rewrite `ShippingZoneRegion` (morphTo regionable, fillable regionable_type/regionable_id).
- [ ] T005 — Modify `ShippingZone` (regions HasMany, no morph change needed).
- [ ] T006 — Modify `Shipment` (add vendor_id fillable, shippingMethod + order + vendor relations).
- [ ] T007 — Keep `ShippingMethod`, `ShippingRate`, `ShipmentEvent` (verify relations).

## Phase C — Config + lang

- [ ] T008 — `config/config.php` (add zone resolution defaults).
- [ ] T009 — `config/acl.php` (admin shipments.show).
- [ ] T010 — `config/tenant_acl.php` (zones/methods/rates/shipments groups).
- [ ] T011 — `config/vendor_acl.php` (vendor shipments keys).
- [ ] T012 — `lang/en/app.php` + `lang/ar/app.php` (full message catalog).

## Phase D — Contracts + DTO

- [ ] T013 — `ShippingZoneServiceInterface`, `ShippingMethodServiceInterface`, `ShippingRateServiceInterface`, `ShipmentServiceInterface`, `ShippingCalculatorServiceInterface`.
- [ ] T014 — `App/DTOs/ShippingOption.php`.

## Phase E — Filters

- [ ] T015 — Rewrite `ShippingZoneFilter`, `ShippingMethodFilter`, `ShippingRateFilter`, `ShipmentFilter`.

## Phase F — Repositories

- [ ] T016 — `ShippingZoneRepository`, `ShippingMethodRepository`, `ShippingRateRepository`, `ShipmentRepository`, `ShipmentEventRepository` (extend CustomBaseRepository, model() + fileFields()).

## Phase G — Services

- [ ] T017 — `ShippingZoneService` (CRUD for tenant + syncRegions).
- [ ] T018 — `ShippingMethodService` (CRUD for tenant + listForZone).
- [ ] T019 — `ShippingRateService` (CRUD for tenant + listForMethod).
- [ ] T020 — `ShipmentService` (tenant CRUD + lifecycle + vendor-scoped + user-scoped).
- [ ] T021 — `ShippingCalculatorService` (resolveZone, getAvailableMethods, calculateRate, estimate).

## Phase H — Resources

- [ ] T022 — Admin/Shipment resource + collection.
- [ ] T023 — Tenant/ShippingZone, ShippingMethod, ShippingRate, Shipment, ShipmentEvent resources + collections.
- [ ] T024 — Vendor/Shipment resource + collection.
- [ ] T025 — User/Shipment resource (tracking shape).

## Phase I — Form Requests

- [ ] T026 — Tenant/ShippingZone Store + Update (with regions array + regionable validation).
- [ ] T027 — Tenant/ShippingMethod Store + Update.
- [ ] T028 — Tenant/ShippingRate Store + Update.
- [ ] T029 — Tenant/Shipment Update + AddTracking + AddShipmentEvent.
- [ ] T030 — Vendor/Shipment Store + AddTracking + AddShipmentEvent.

## Phase J — Controllers

- [ ] T031 — Admin/ShipmentController (index only, cross-tenant).
- [ ] T032 — Tenant/ShippingZoneController.
- [ ] T033 — Tenant/ShippingMethodController.
- [ ] T034 — Tenant/ShippingRateController.
- [ ] T035 — Tenant/ShipmentController.
- [ ] T036 — Vendor/ShipmentController (dual-scoped create + list + tracking + events).
- [ ] T037 — User/ShipmentController (order shipments + tracking).
- [ ] T038 — Delete stub `User/ShippingController.php`.

## Phase K — Routes + Providers

- [ ] T039 — Rewrite 4 route files (admin/tenant/vendor/user).
- [ ] T040 — Rewrite `RouteServiceProvider` (map 4 surfaces).
- [ ] T041 — Rewrite `ShippingServiceProvider` (bind 5 contracts + Cart ShippingEstimatorInterface, register morph map, merge ACL).

## Phase L — Seeder

- [ ] T042 — Rewrite `ShippingDatabaseSeeder` (seed zone + regions + method + rate per tenant, idempotent).

## Phase M — Verification

- [ ] T043 — `php artisan migrate --graceful` succeeds; verify polymorphic columns.
- [ ] T044 — Route registration check (20+ routes).
- [ ] T045 — Container binding resolution (6 contracts).
- [ ] T046 — `./vendor/bin/pint` clean.
- [ ] T047 — Cart `ShippingEstimatorInterface` resolves to `ShippingCalculatorService`.

## Phase N — Converge

- [ ] T048 — Convergence review vs spec/plan/tasks; document + fix gaps (F049+).
- [ ] T049 — Commit + merge to master.
