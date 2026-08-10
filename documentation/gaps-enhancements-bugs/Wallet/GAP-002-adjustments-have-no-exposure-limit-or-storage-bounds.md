# [GAP] Adjustments have no exposure limit or storage bounds

**Module:** Wallet
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/App/Http/Requests/Tenant/Adjustment/StoreWalletAdjustmentRequest.php:19-38`
- `Modules/Wallet/App/Services/WalletAdjustmentService.php:105-150`

**Related code:**
- `Modules/Wallet/App/Http/Requests/User/Checkout/ApplyWalletRequest.php:22-45`
- `Modules/Wallet/Database/migrations/2026_08_06_293040_create_wallet_adjustment_requests_table.php`

**Related documentation:**
- `documentation/modules/wallet.md:240-260`

**Related specs:**
- `specs/061-wallet/spec.md:294-299`
- `specs/061-wallet/data-model.md:158-185`

## Description

Maker-checker separation exists, but approval has no configured adjustment exposure cap. Amount validation accepts arbitrary-length positive decimals despite `DECIMAL(10,2)` storage, and persisted idempotency headers have no 191-character bound.

## Evidence

The request validates amount only through `Money::isValidPositiveAmount()` and checks header presence only. Approval rechecks account state/currency and debit availability but no tenant/platform limit. Spec 061 explicitly requires amount and limits to be revalidated at approval.

## Expected behavior

Requests should reject values outside storage precision and policy exposure limits before persistence, and approval should re-evaluate the current authorized limit.

## Actual behavior

Two authorized actors can create very large store-credit liability up to database failure; oversized amounts/keys can surface as database errors rather than 422 responses.

## Why it matters

Maker-checker reduces unilateral abuse but does not bound collusion, mistakes, compromised accounts, or malformed requests.

## Root cause

The adjustment workflow implements identity and actor controls without a monetary risk-policy layer or storage-aware input validation.

## Reproduction / Failure scenario

1. Submit an adjustment amount larger than `DECIMAL(10,2)` or an oversized idempotency key.
2. Request validation accepts it.
3. Persistence fails as an internal database error, or a near-limit credit creates excessive liability.
4. Approval has no cap to stop the latter.

## Suggested direction

Define tenant/platform limits by actor/role and direction, validate decimal precision/range and key length at HTTP/DTO boundaries, and recheck limits under the approval lock.

## Tests required

- Maximum valid and first invalid decimal values.
- Oversized idempotency keys return 422.
- Approval rechecks changed policy limits.
- Concurrent approvals cannot exceed aggregate exposure caps.

## Affected modules

- TenantAdmin, Admin, and risk/operations configuration.

## Dependencies / Related findings

- `API-001-wallet-domain-errors-render-as-http-500.md`

## Recommendation

Add explicit monetary exposure policy before allowing production manual credits.

## Acceptance criteria

- All DB-bound inputs are length/precision/range validated.
- Configured limits are checked both at request and approval time.
- Limit denial is audited and returns the documented API outcome.
