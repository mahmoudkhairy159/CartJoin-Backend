# Reports API contracts

Read routes:

```text
GET /api/admin/v1/reports/{type}
GET /api/tenant/v1/reports/{type}
GET /api/vendor/v1/reports/{type}
```

Export routes:

```text
POST /api/{admin|tenant|vendor}/v1/reports/{type}/export
GET  /api/{admin|tenant|vendor}/v1/reports/exports/{jobId}
```

Successful data:

```json
{"data":{"report_type":"orders","period_start":"2026-08-01","period_end":"2026-08-01","available":true,"data":{}},"success":true,"statusCode":200,"message":"..."}
```

Unavailable data:

```json
{"data":{"report_type":"top-categories","available":false,"reason":"not_yet_available"},"success":true,"statusCode":200,"message":"..."}
```
