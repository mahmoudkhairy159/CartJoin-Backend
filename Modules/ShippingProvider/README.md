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
