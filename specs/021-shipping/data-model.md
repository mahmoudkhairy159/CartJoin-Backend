# Data Model — Feature 021 Shipping Module

## Existing tables (no schema change)

### `shipping_zones`
```
id, tenant_id (FK→tenants), name, is_active (tinyint default 1),
sort_order (int default 0), timestamps
INDEX(tenant_id, is_active)
```
**Model:** `ShippingZone` uses `HasActiveScope`. Relations: `tenant`,
`regions` (morphMany — see below), `methods` (hasMany).

### `shipping_methods`
```
id, tenant_id (FK), shipping_zone_id (FK→shipping_zones cascade),
name, type enum(flat_rate,weight_based,free,pickup) default flat_rate,
is_active (tinyint default 1), sort_order, estimated_days nullable,
carrier nullable, timestamps
INDEX(tenant_id, shipping_zone_id, is_active)
```
**Model:** `ShippingMethod` uses `HasActiveScope`. Relations: `tenant`,
`shippingZone`, `rates` (hasMany).

### `shipping_rates`
```
id, shipping_method_id (FK cascade), tenant_id (FK),
min_order_amount, max_order_amount, min_weight, max_weight (all decimal nullable),
rate decimal(10,2) default 0, is_free tinyint default 0, timestamps
INDEX(shipping_method_id), INDEX(tenant_id)
```
**Model:** `ShippingRate`. Relations: `shippingMethod`, `tenant`.

### `shipments`
```
id, tenant_id (FK), order_id (bigint, soft ref — no FK),
status enum(pending,picked,packed,dispatched,in_transit,delivered,returned)
  default pending,
carrier, tracking_number, tracking_url (all nullable),
shipping_method_id (nullable soft ref),
shipped_at, delivered_at (nullable timestamps),
created_by_type, created_by_id (nullableMorphs),
timestamps
INDEX(tenant_id, order_id), INDEX(tenant_id, status), INDEX(tracking_number)
```
**Model:** `Shipment`. Relations: `tenant`, `events` (hasMany),
`createdBy` (morphTo), `shippingMethod` (belongsTo — soft ref to ShippingMethod).

### `shipment_events`
```
id, shipment_id (FK cascade), tenant_id (FK),
status varchar, description text nullable, location nullable,
occurred_at nullable, created_at (useCurrent, no updated_at)
INDEX(shipment_id)
```
**Model:** `ShipmentEvent` (UPDATED_AT = null). Relations: `shipment`, `tenant`.

## Schema changes (new migrations)

### Migration 1: `2026_07_04_000100_convert_shipping_zone_regions_to_polymorphic.php`

**Table:** `shipping_zone_regions`

**Current live shape:**
```
id, shipping_zone_id (FK cascade),
region_type enum(country,state,city) default country,
region_id bigint
INDEX(shipping_zone_id)
```

**After migration:**
```
id, shipping_zone_id (FK cascade),
regionable_type varchar(255)         -- morph alias: country|state|city
regionable_id bigint unsigned
INDEX(shipping_zone_id), INDEX(regionable_type, regionable_id)
```

**Migration steps:**
1. Add `regionable_type` (nullable string) and `regionable_id` (nullable
   unsigned bigint) columns.
2. Back-fill: `UPDATE` mapping legacy `region_type` → morph alias
   (`country`→`country`, `state`→`state`, `city`→`city`) and
   `region_id` → `regionable_id`. (The aliases happen to match the legacy
   enum values, so the back-fill is a direct copy with type normalization.)
3. Make both new columns NOT NULL.
4. Add composite index `(regionable_type, regionable_id)`.
5. Drop `region_type` and `region_id`.

**Guard:** wrap each step in `Schema::hasColumn` checks so the migration is
idempotent on re-run and safe on fresh installs (where the table was created
with the new shape via the original migration — handled by detecting column
presence).

**Note on the original migration:** the original
`2026_06_20_230100_create_shipping_zone_regions_table.php` still creates the
legacy columns on fresh installs. We leave that file as-is (do not rewrite
history) and let this conversion migration run immediately after. This
matches the project convention (migrations are append-only).

### Migration 2: `2026_07_04_000200_add_vendor_id_to_shipments_table.php`

**Table:** `shipments`

Add:
- `vendor_id` nullable unsigned bigint (soft ref to `vendors` — no FK; a
  vendor may be deleted but the shipment history preserved).
- `INDEX(tenant_id, vendor_id)`.

```php
Schema::table('shipments', function (Blueprint $table) {
    $table->unsignedBigInteger('vendor_id')->nullable()->after('order_id');
    $table->index(['tenant_id', 'vendor_id']);
});
```

## Model: `ShippingZoneRegion` (rewrite)

```php
class ShippingZoneRegion extends Model
{
    public $timestamps = false;
    protected $table = 'shipping_zone_regions';
    protected $fillable = ['shipping_zone_id', 'regionable_type', 'regionable_id'];

    public function shippingZone(): BelongsTo { ... }
    public function regionable(): MorphTo { return $this->morphTo(); }
}
```

`ShippingZone::regions()` becomes:
```php
public function regions(): MorphMany
{
    return $this->morphMany(ShippingZoneRegion::class, 'regionable');
}
```
**Wait** — `regions` is the morphMany side on the *zone*, but the morph is
on the *region* row pointing to the area entity. Re-examining: the
`shipping_zone_regions` row links a zone to an area entity. The polymorphic
column is on the *region* row. So:

- `ShippingZoneRegion.regionable` → MorphTo (the Country/State/City).
- `ShippingZone.regions` → HasMany ShippingZoneRegion (NOT morphMany; the
  morph is from region→area, not from zone→region).

Corrected:
```php
// ShippingZone
public function regions(): HasMany {
    return $this->hasMany(ShippingZoneRegion::class, 'shipping_zone_id');
}
// ShippingZoneRegion
public function regionable(): MorphTo {
    return $this->morphTo();
}
```

## Cross-module relations (read-only, no FK)

- `Shipment.shippingMethod()` → `belongsTo(ShippingMethod::class, 'shipping_method_id')`.
  Soft ref; null method_id allowed.
- `Shipment.order()` → `belongsTo(Order::class, 'order_id')`. Soft ref.
- `ShippingZoneRegion.regionable()` → `morphTo()` returning
  Country/State/City.
- `Shipment.vendor()` → `belongsTo(Vendor::class, 'vendor_id')`. Soft ref.

## ERD (text)

```
tenants 1───∞ shipping_zones 1───∞ shipping_zone_regions ∞──→ regionable (Country|State|City)
                        │
                        └───∞ shipping_methods 1───∞ shipping_rates
                                                           │
                                                           └→ (scoped by tenant_id)

orders 1───∞ shipments ∞───1 shipping_methods (soft)
              │   │
              │   └───∞ shipment_events
              │
              └──→ vendors (vendor_id, soft) for vendor-created shipments
```
