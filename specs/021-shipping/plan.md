# Plan — Feature 021 Shipping Module

## Constitution Pass

| # | Principle | How this feature honors it |
|---|---|---|
| I | Tenant isolation absolute | Every tenant query `where('tenant_id', ...)`. Zone/method/rate/shipment reads verify tenant ownership; wrong-tenant → **404**. Vendor reads add `vendor_id` scope (sub-order ownership derived from `order_items → products.vendor_id`). |
| II | Layered architecture | Controller → ServiceInterface → Service → Repository → Model. Resources wrap responses. Form Requests validate. |
| III | Spec-driven | This plan derives from `spec.md`; tasks enumerated in `tasks.md`. |
| IV | Resolved context | `tenant_id` / `vendor_id` come from `ResolvesTenantContext` / `Auth::guard(...)->user()`. Never from the body. |
| V | Contracts | Each service has an interface; all bound in `ShippingServiceProvider`. |
| VI | Reusable base | `BaseService`, `CustomBaseRepository`, `BaseController`, `BaseFormRequest` reused. |
| VII | RBAC | Custom config-driven `acl.php` (admin), `tenant_acl.php` (tenant groups), `vendor_acl.php` (vendor keys). `tenantPermission` / `vendorPermission` middleware. |

## Build Order

1. **Schema migration** — convert `shipping_zone_regions` to polymorphic
   (`regionable_type`, `regionable_id`) + drop legacy columns. Add
   `shipments.vendor_id` nullable + index for vendor shipments.
2. **Models** — refresh `ShippingZoneRegion` (morphTo), `Shipment` (vendor_id,
   shippingMethod relation), keep others.
3. **Filters** — refresh filter classes for the new query surface.
4. **Contracts** — 5 service interfaces + 1 calculator + DTO.
5. **Repositories** — extend `CustomBaseRepository`, scope by tenant.
6. **Services** — CRUD + calculator + shipment lifecycle + vendor ownership.
7. **Resources** — admin / tenant / vendor / user surfaces.
8. **Form Requests** — validate all mutations; regionable morph map check.
9. **Controllers** — admin / tenant (zones, methods, rates, shipments) /
   vendor (shipments) / user (tracking).
10. **Routes** — admin / tenant / vendor / user. Map in `RouteServiceProvider`.
11. **Provider** — bind interfaces, bind `ShippingEstimatorInterface`, merge ACL.
12. **Config + lang** — config knobs, ACL keys, en/ar messages.
13. **Convergence** — verify routes, bindings, pint, schema-vs-model alignment.

## File Manifest

### Database
- `Database/migrations/2026_07_04_000100_convert_shipping_zone_regions_to_polymorphic.php` (new)
- `Database/migrations/2026_07_04_000200_add_vendor_id_to_shipments_table.php` (new)
- `Database/Seeders/ShippingDatabaseSeeder.php` (rewrite)

### Models
- `App/Models/ShippingZone.php` (modify: regions morphMany)
- `App/Models/ShippingZoneRegion.php` (rewrite: morphTo regionable)
- `App/Models/ShippingMethod.php` (keep, add zone tenant guard helper)
- `App/Models/ShippingRate.php` (keep)
- `App/Models/Shipment.php` (modify: vendor_id, shippingMethod relation, events)
- `App/Models/ShipmentEvent.php` (keep)

### Filters
- `App/Filters/ShippingZoneFilter.php` (rewrite)
- `App/Filters/ShippingMethodFilter.php` (rewrite)
- `App/Filters/ShippingRateFilter.php` (rewrite)
- `App/Filters/ShipmentFilter.php` (rewrite)

### Contracts
- `App/Contracts/ShippingZoneServiceInterface.php`
- `App/Contracts/ShippingMethodServiceInterface.php`
- `App/Contracts/ShippingRateServiceInterface.php`
- `App/Contracts/ShipmentServiceInterface.php`
- `App/Contracts/ShippingCalculatorServiceInterface.php`
  (module's own — *also* implements `Modules\Cart\App\Contracts\ShippingEstimatorInterface`)

### Repositories
- `App/Repositories/ShippingZoneRepository.php`
- `App/Repositories/ShippingMethodRepository.php`
- `App/Repositories/ShippingRateRepository.php`
- `App/Repositories/ShipmentRepository.php`
- `App/Repositories/ShipmentEventRepository.php`

### Services
- `App/Services/ShippingZoneService.php`
- `App/Services/ShippingMethodService.php`
- `App/Services/ShippingRateService.php`
- `App/Services/ShipmentService.php`
- `App/Services/ShippingCalculatorService.php`

### DTOs
- `App/DTOs/ShippingOption.php` (returned by calculator)

### Resources
- `App/resources/Admin/Shipment/{ShipmentResource,ShipmentCollection}.php`
- `App/resources/Tenant/ShippingZone/{ShippingZoneResource,ShippingZoneCollection}.php`
- `App/resources/Tenant/ShippingMethod/{ShippingMethodResource,ShippingMethodCollection}.php`
- `App/resources/Tenant/ShippingRate/{ShippingRateResource,ShippingRateCollection}.php`
- `App/resources/Tenant/Shipment/{ShipmentResource,ShipmentCollection}.php`
- `App/resources/Tenant/ShipmentEvent/{ShipmentEventResource,ShipmentEventCollection}.php`
- `App/resources/Vendor/Shipment/{ShipmentResource,ShipmentCollection}.php`
- `App/resources/User/Shipment/{ShipmentResource,ShipmentCollection}.php`

### Form Requests
- `App/Http/Requests/Tenant/ShippingZone/{StoreShippingZoneRequest,UpdateShippingZoneRequest}.php`
- `App/Http/Requests/Tenant/ShippingMethod/{StoreShippingMethodRequest,UpdateShippingMethodRequest}.php`
- `App/Http/Requests/Tenant/ShippingRate/{StoreShippingRateRequest,UpdateShippingRateRequest}.php`
- `App/Http/Requests/Tenant/Shipment/{UpdateShipmentRequest,AddTrackingRequest,AddShipmentEventRequest}.php`
- `App/Http/Requests/Vendor/Shipment/{StoreVendorShipmentRequest,AddTrackingRequest,AddShipmentEventRequest}.php`

### Controllers
- `App/Http/Controllers/Admin/ShipmentController.php`
- `App/Http/Controllers/Tenant/ShippingZoneController.php`
- `App/Http/Controllers/Tenant/ShippingMethodController.php`
- `App/Http/Controllers/Tenant/ShippingRateController.php`
- `App/Http/Controllers/Tenant/ShipmentController.php`
- `App/Http/Controllers/Vendor/ShipmentController.php`
- `App/Http/Controllers/User/ShipmentController.php`
- (delete the stub `App/Http/Controllers/User/ShippingController.php`)

### Routes
- `routes/admin-api.php` (rewrite)
- `routes/tenant-api.php` (rewrite)
- `routes/vendor-api.php` (rewrite)
- `routes/user-api.php` (rewrite)

### Providers
- `App/Providers/ShippingServiceProvider.php` (rewrite, FlashSale pattern)
- `App/Providers/RouteServiceProvider.php` (rewrite — map 4 surfaces)

### Config + lang
- `config/config.php` (add keys)
- `config/acl.php` (new)
- `config/tenant_acl.php` (new)
- `config/vendor_acl.php` (new)
- `lang/en/app.php` + `lang/ar/app.php` (new)

## Risk / Open Items

- **Live DB has the old `region_type`/`region_id` columns.** The migration
  converts them in-place: back-fill `regionable_type` from `region_type`, then
  drop the legacy columns. Guarded by a `Schema::hasColumn` check so re-runs
  are safe.
- **Cart weight** — `CartItem` has no `weight` column today; the calculator
  treats missing weight as 0 and excludes `weight_based` methods whose band
  excludes 0. A future Product/Variant weight feature will refine this.
- **Sub-order ownership** — derived at runtime from `order_items → products.vendor_id`.
  No `sub_orders` table exists; we don't introduce one here.
