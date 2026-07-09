# Phase 1 Data Model: Search Module — Implementation Spec

## New Table

### `search_query_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()` |
| `query` | varchar | The raw search keyword text |
| `result_count` | integer | Number of results returned (0 flags a zero-result query) |
| `filters_json` | json | nullable — captured category/brand/price/stock filters applied alongside the keyword |
| `created_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, result_count)` (for zero-result queries).

No `updated_at` — log rows are immutable once written.

## New Code-Level Components

| Class | Purpose |
|---|---|
| `Modules/Search/App/Contracts/SearchServiceInterface.php` | Contract for `searchProducts(array $filters, ...)` and `logQuery(...)` |
| `Modules/Search/App/Services/SearchService.php` | Implements the interface; depends on `Modules\Product\App\Contracts\ProductServiceInterface` via DI (not the Product model directly) |
| `Modules/Search/App/Models/SearchQueryLog.php` | Eloquent model for the new table |
| `Modules/Search/App/Repositories/SearchQueryLogRepository.php` | `extends CustomBaseRepository`, standard `list()` signature |
| `Modules/Search/App/Jobs/LogSearchQueryJob.php` | Queued job (queue: `default`) writing a `SearchQueryLog` row after a search response is sent |

## Relationships

- `SearchQueryLog` belongsTo `Tenant`.
- `SearchService` composes `ProductServiceInterface` (cross-module contract dependency, not a foreign key).

## State Transitions

None — `SearchQueryLog` rows are write-once, immutable log entries.
