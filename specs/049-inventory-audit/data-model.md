# Data Model: Inventory Module Audit

No schema changes. This audit is a logic-layer fix; no entity fields change.

## Entities (unchanged, documented for reference)

### InventoryBalance (`inventory_balances` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | Now correctly included in the Vendor controller's filter (REQ-049-001) |
| `variant_id` | bigint unsigned, soft ref | — |
| `location_id` | bigint unsigned, FK | — |
| `on_hand` / `reserved` | integer | Mutated only via the atomic `DB::table` UPDATE pattern |
| `available` | **derived accessor, never a column** | Confirmed correct against the real migration (doc's schema table is stale on this point) |

## No New Validation Rules

Both fixes reuse existing, already-correct logic:
- REQ-049-001 wires the already-implemented `InventoryBalanceFilter::tenantId()` into a controller that omitted it.
- REQ-049-002 removes a now-redundant fallback expression, once its precondition (047's fix) is satisfied.

## State / Lifecycle

No changes. `InventoryReservation`'s `active → {released | confirmed}` lifecycle and `InventoryAdjustment`'s `pending → applied` lifecycle are both already correctly implemented and untouched by this spec.
