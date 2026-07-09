# API Contract Deltas: Faqs Module — Compliance Audit

## Tenant surface (`api/tenant/v1/faqs/faqs`)

| Route name | Before | After |
|---|---|---|
| `POST /faqs/faqs`, `PUT /faqs/faqs/{id}` | `faq_category_id` accepted from any tenant | Must belong to the requesting tenant — 422 otherwise |

## Vendor surface (`api/vendor/v1/faqs/{faqs,faq-categories}`)

| Route name | Before | After |
|---|---|---|
| `GET /faqs/faqs`, `GET /faqs/faqs/{id}`, `GET /faqs/faq-categories`, `GET /faqs/faq-categories/{id}` | `auth:vendor-api` only; any authenticated vendor can call | Adds `vendorPermission:faqs.show` / `vendorPermission:faq-categories.show` |
| Same routes | Generic exception → 404 for any error | Explicit not-found → 404; other exceptions → logged 500 |

## Response shape

No response field changes on any surface — `updated_by` columns are internal audit fields, not exposed in existing API Resources (confirmed no Resource references them today).
