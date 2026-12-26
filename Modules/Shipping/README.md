# Shipping list queries

All routes below use GET under `/api/{guard}/v1`. List permissions and workspace middleware run before query validation. The store comes from tenant context. A vendor must have an approved link to the store selected by `X-Tenant-ID`. Caller-supplied tenant and vendor IDs cannot override scope. Staff branch restrictions still apply to tenant shipments.

| Guard | Path | Filters beyond search and dates | Page size |
| --- | --- | --- | --- |
| Tenant | `shipping/zones` | `isActive` | Fixed at 15 |
| Tenant | `shipping/methods` | `type`, `shippingZoneId`, `isActive` | Defaults to 15, capped at 100 |
| Tenant | `shipping/rates` | `shippingMethodId`, `isFree`, `amountRange` | Defaults to 15, capped at 100 |
| Tenant and Vendor | `shipments` | `status`, `orderId`, `attentionOnly` | Fixed at 15 |

Use positive integer IDs, `page` and `per_page`. The query accepts camelCase and snake_case fields. Boolean filters accept `1`, `0`, `true` and `false`. Use the numeric values in `ShippingMethodType` and `ShipmentStatus` for the corresponding filters. Search strings are limited to 500 characters.

Send two ordered dates or timestamps in `dateRange[]`. A date-only upper bound includes the entire day. Rate filters also accept two numeric values in `amountRange[]`. Method and rate sorting uses the controller's column allowlist and accepts `sortBy` and `sortDirection`. Unknown sort fields keep the default order.

Invalid supported fields on an authorized list return 422 with field errors. A missing or unauthorized vendor workspace still returns 404. See `TenantShippingQueryTest` and `VendorShipmentControllerTest`.

## Parcel and quote integrity

- Vendor lists and detail reads require the parcel and its parent order to match the approved vendor and store. Customer tracking checks the buyer’s order and excludes test events.
- Carrier observations and manual confirmations share the shipment event repository. Evidence, the event and any parcel transition commit together. A rejected write rolls back the observation so the same verified receipt can be retried. Physical milestones use evidence for the same store, order, parcel and test mode.
- Quotes include only active methods belonging to the selected store and zone. A rate must match both the method and the store, even when a caller preloaded the rates. Editing a zone locks it before replacing its regions. A failed zone update leaves the existing regions intact.

`ShipmentEvidenceTest`, `VendorShipmentControllerTest` and `TenantShippingQueryTest` cover these boundaries.
