# Schema conventions audit

18 November 2026. Counts use tracked PHP files under the listed roots, excluding Blade templates. Untracked work in progress is outside this snapshot.

## Strict typing

| Root | Files | Strict types enabled | Missing |
| --- | ---: | ---: | ---: |
| Modules | 4100 | 3389 | 711 |
| app | 65 | 45 | 20 |
| bootstrap | 2 | 0 | 2 |
| config | 27 | 3 | 24 |
| database | 25 | 20 | 5 |
| routes | 2 | 0 | 2 |
| tests | 35 | 33 | 2 |
| Total | 4256 | 3490 | 766 |

Add strict typing as each module changes. Test coercion at HTTP, model and queue boundaries before converting callers.

## Database-native enums

13 native enum column declarations across 10 tracked migrations. These are source declarations. The deployed engine and migration history determine each live column type.

| Migration | Columns |
| --- | --- |
| `Modules/Commission/Database/migrations/2026_06_20_250000_create_commission_rules_table.php` | `type`, `status` |
| `Modules/Core/Database/migrations/2026_06_20_298200_create_upload_sessions_table.php` | `status` |
| `Modules/Core/Database/migrations/2026_06_20_298300_create_import_jobs_table.php` | `status` |
| `Modules/Core/Database/migrations/2026_06_20_298500_create_export_jobs_table.php` | `status` |
| `Modules/Coupon/Database/migrations/2026_06_20_170000_create_coupons_table.php` | `type` |
| `Modules/Order/Database/migrations/2026_06_20_190000_create_orders_table.php` | `status`, `payment_status`, `shipping_status` |
| `Modules/Order/Database/migrations/2026_06_20_190200_create_order_addresses_table.php` | `type` |
| `Modules/Payment/Database/migrations/2026_06_20_210000_create_payment_gateways_table.php` | `provider` |
| `Modules/Payment/Database/migrations/2026_06_20_210100_create_payment_intents_table.php` | `status` |
| `Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php` | `status` |

Prioritize payment and order lifecycle columns together because webhook, refund, reporting and dashboard clients read those status strings. Map every observed string to a stable positive integer, keep API strings stable, backfill in batches, test historical rows and run compatibility reads before switching writers. Commission and coupon types can migrate independently. Validate Core export and import job retries before converting their state columns. Review a sample of live schema metadata and rollback behavior before dropping a legacy column.
