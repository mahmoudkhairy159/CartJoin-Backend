# Dashboard API Contract

`GET /api/{admin|tenant|vendor}/v1/dashboard/widgets/{key}?period=today|7d|30d`

Success data:

```json
{
  "key": "overview",
  "period": "today",
  "available": true,
  "data": {},
  "generated_at": "2026-08-06T12:00:00+03:00",
  "cache_ttl_seconds": 300
}
```

The object is wrapped by the project `{data, success, statusCode, message}` envelope. Invalid period returns 422. Unknown/incompatible key or invalid vendor workspace returns 404. Missing authentication returns 401; missing permission returns 403.
