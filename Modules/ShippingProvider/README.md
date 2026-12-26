# Shipping provider list queries

The tenant dashboard reads these GET paths under `/api/tenant/v1`. Tenant scope and permissions come from the authenticated workspace. Client-supplied ownership fields do not select a different store.

| Path | Required permission | Query | Page size |
| --- | --- | --- | --- |
| `shipping-providers` | `shipping-providers.show` | `search`, `isActive`, `dateRange` | Fixed at 15 |
| `shipping-providers/available` | `shipping-providers.enable` | `search` | Defaults to 100, capped at 100 |
| `shipping-rate-quotes` | `shipping-rate-quotes.show` | `search`, `providerId`, `dateRange` | Fixed at 15 |

Use positive integers for `page`, `per_page` and provider IDs. CamelCase and snake_case aliases are accepted. Search is limited to 500 characters. A two-element `dateRange[]` can contain dates or timestamps. Date-only upper bounds include the entire day. The active flag accepts `1`, `0`, `true` and `false`. Quote requests tolerate the legacy active flag, but quotes have no active state and the flag does not filter them.

The provider picker lists active providers without an existing store binding. Disabled bindings still count as connected. Invalid supported fields return 422 only after authorization.

Vendor `GET /api/vendor/v1/shipments/{shipmentId}/labels` returns the unpaginated labels for one owned shipment in an approved workspace. It accepts no list filters. Missing or foreign shipments return 404. Signed webhook routes keep their original payload handling.

See `TenantAvailableShippingProviderTest` and `VendorShipmentLabelTest` for the HTTP contracts.

## Bosta booking and reconciliation

The booking job resolves its internal booking ID before entering the owning
store context. Submission recovery checks the store, binding, reference and
expected state. A waybill claim also checks the attempt number. The carrier
request runs outside the transaction. A worker rechecks its claim under lock
before storing the PDF, so a closed booking or a newer attempt wins.

Return pickups lock the owning order before the return and pickup rows.
Reconciliation locks the tenant before the binding or remittance line.
Statement previews use read-only evidence. Imports and rechecks retain the
order, parcel and payment lock sequence. A rejected write rolls back the
entire receipt, including allocations and review entries.

Cash collection and remittance checks reject voided shipments, compare the shipment seller against
the order seller and require the latest delivery to be corroborated. A stale
or unverified observation cannot authorize collection. The store and binding
scope also apply to statement replay and attention pagination.

See `BostaCarrierRecoveryTest` and `BostaStatementReconciliationTest` for the fake-carrier and reconciliation regressions.
