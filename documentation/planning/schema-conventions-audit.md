# Schema conventions audit

18 November 2026. Counts use tracked PHP files under the listed roots, excluding Blade templates. Untracked work in progress is outside this snapshot.

## Strict typing before normalization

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

After the declaration-only changes, 4,308 of 4,308 tracked PHP files at the second snapshot declare strict types. Files without the declaration: 0.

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

All 13 columns now have forward and reverse numeric migrations in Core, Coupon, Commission, Order and Payment. Each migration maps names explicitly. The recorded round-trip test checks all historical values, foreign-key child rows, indexes and the PHP/API representation on SQLite and MySQL. Stop concurrent writers while either migration direction runs.

Order and Payment retain public string values through model casts. Queries in reporting, refunds, checkout, stock settlement, guest tracking and dashboards use storage codes. On 18 November all 11 pending enhancement migrations ran on local MySQL after writers were stopped. Every one of the 13 per-value row-count distributions was identical before and after normalization. Direct reads of existing orders, payments and gateway models confirmed their public statuses and provider remain string-backed.
