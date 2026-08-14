# [BUG] Encrypted gateway config is invalid MySQL JSON

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/Database/migrations/2026_06_20_210000_create_payment_gateways_table.php:11-24`
- `Modules/Payment/App/Models/PaymentGateway.php:61-90`
- `Modules/Payment/tests/Feature/PaymentGatewayCrudTest.php:29-47`

**Related code:**
- `Modules/Payment/App/Services/PaymentGatewayService.php:47-61`

**Related documentation:**
- `https://dev.mysql.com/doc/refman/8.0/en/json.html`
- `documentation/modules/payment.md:602-616`

**Related specs:**
- `specs/051-payment/spec.md:91-97`

## Description

The migration declares `config` as native JSON, but the model mutator writes the bare ciphertext returned by `Crypt::encryptString()`. That ciphertext is not a JSON document (a JSON string would require JSON quoting). MySQL validates JSON columns and rejects invalid documents. SQLite stores the column as text, so current tests mask the production failure.

## Evidence

- Migration uses `$table->json('config')`.
- Mutator assigns encrypted base64/text directly.
- MySQL's official JSON reference states invalid documents produce an error.
- Tests run against SQLite and assert only encryption/decryption.

## Expected behavior

Encrypted credentials persist reliably on the production database while remaining opaque to resources.

## Actual behavior

Non-null gateway config creation/update can fail at the MySQL write boundary.

## Why it matters

Paymob cannot be configured with the credentials required for initiation/webhook verification in the canonical production engine.

## Root cause

A ciphertext scalar was stored in a structured JSON column instead of a text/blob column or valid JSON wrapper/cast.

## Reproduction / Failure scenario

1. On MySQL, create a Paymob gateway with config.
2. The mutator converts the array to JSON, encrypts it, then binds bare ciphertext to the JSON column.
3. MySQL rejects the invalid JSON value.

## Suggested direction

Use an appropriate text/blob encrypted column (or a proven encrypted JSON cast with valid storage representation) and migrate existing data safely.

## Tests required

- Gateway credential CRUD runs against MySQL-compatible integration infrastructure.
- Ciphertext persists/decrypts and plaintext never appears in storage/responses.
- Rotation/update/null behavior is covered.

## Dependencies / Related findings

- `BUG-008-gateway-changes-strand-live-payments-and-refunds.md`

## Recommendation

Fix immediately — production gateway credential writes are structurally invalid.

## Acceptance criteria

- Non-null encrypted config writes and reads on MySQL.
- Storage contains no plaintext and uses a schema-compatible representation.
- SQLite and production-engine tests exercise the same contract.

## Resolution (2026-08-14)

Added migration `2026_08_14_040000_change_payment_gateways_config_to_text.php`, changing `payment_gateways.config` from `json` to `text` — ciphertext is opaque data, not a structured JSON document, so it belongs in a TEXT column; no model code changes were needed since `setConfigAttribute`/`decryptConfig` already treat it as an opaque encrypted string. Not addressed: no MySQL-backed integration test was added to prove the write actually succeeds against a real MySQL engine (tests still run on SQLite per `phpunit.xml`) — tracked under `TEST-001`.
