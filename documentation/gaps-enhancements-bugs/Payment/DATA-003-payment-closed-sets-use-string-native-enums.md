# [DATA] Payment closed sets use string/native enums

**Module:** Payment
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Enums/PaymentGatewayProvider.php:7-14`
- `Modules/Payment/App/Enums/PaymentStatus.php`
- `Modules/Payment/Database/migrations/2026_06_20_210000_create_payment_gateways_table.php:13-18`
- `Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php:16-23`

**Related code:**
- `Modules/Payment/Database/migrations/2026_08_03_210600_extend_payments_status_and_nullable_provider_transaction_id.php:10-40`
- `Modules/Payment/Database/migrations/2026_08_03_210700_add_paid_at_and_extend_payment_status_on_orders_table.php:16-28`

**Related documentation:**
- `AGENTS.md`
- `.specify/memory/constitution.md`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Provider/kind/status enums are string-backed and several columns use database-native enum/string sets. Project rules require integer-backed PHP enums and `tinyInteger` persistence with values starting at 1. Native enum alteration has already required driver-specific raw SQL.

## Evidence

The enum declarations and migrations are explicit; status-extension migrations branch into MySQL-specific `ALTER ... ENUM` statements.

## Expected behavior

Closed sets use the project's integer enum helper contract and portable tiny-integer columns.

## Actual behavior

Payment duplicates closed-set definitions across PHP/DB/raw SQL, contributing directly to provider drift and portability costs.

## Why it matters

Schema/application values can diverge and future transitions require risky production DDL.

## Root cause

Payment implemented external provider labels directly as storage values rather than mapping stable internal enum IDs.

## Reproduction / Failure scenario

1. Add a provider/status in PHP.
2. Forget one native enum/raw rollback definition.
3. Hydration or writes fail depending on environment.

## Suggested direction

Plan a backward-compatible migration to int-backed enums/tiny integers with explicit mapping and rollback/data validation.

## Tests required

- All persisted values map to/from enum cases.
- Migration preserves existing rows and rollback works on supported engines.
- Unknown values fail safely.

## Dependencies / Related findings

- `BUG-009-provider-catalog-schema-and-bindings-disagree.md`

## Recommendation

Technical debt — schedule a controlled schema migration after critical payment fixes.

## Acceptance criteria

- Payment closed sets follow the project enum/persistence convention.
- No native DB enum remains for these fields.
