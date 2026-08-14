# [BUG] Verified payout destination can change without re-verification

**Module:** Vendor
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Resolution:** `VendorPayoutAccountService::updateOne()` and `updateForVendor()` now atomically reset `is_verified` to `false` (inside the existing `DB::transaction`) whenever the submitted data changes `provider` or `external_account_reference` from the stored value, via a new `destinationChanged()` comparison. Settlement approval/execution (`SettlementPayoutService::assertPayoutAccountEligible()` / `assertPayoutAccountStillVerified()`) already gate on `is_verified`, so a redirected destination is rejected automatically once verification is cleared. See `Modules/Vendor/App/Services/VendorPayoutAccountService.php`.

**Location(s):**
- `Modules/Vendor/App/Http/Requests/Vendor/VendorPayoutAccount/UpdateVendorPayoutAccountRequest.php:18-23`
- `Modules/Vendor/App/Services/VendorPayoutAccountService.php:122-132`

**Related code:**
- `Modules/SettlementPayout/App/Services/SettlementPayoutService.php:543-555`
- `Modules/SettlementPayout/App/Services/SettlementPayoutService.php:558-574`

**Related documentation:**
- `documentation/business-rules.md:34`
- `documentation/modules/settlement-payout.md:54`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

The vendor portal permits changes to both payout provider and external account reference. The update service removes a submitted `is_verified` field but does not reset the persisted flag when either destination field changes. An account verified by an administrator can therefore be redirected by the vendor while remaining verified.

## Evidence

- The vendor update request accepts `provider` and `external_account_reference`.
- `updateForVendor()` strips only body-supplied tenant and verification values, then writes the remaining destination changes.
- No comparison with the stored destination and no `is_verified = false` assignment occurs.
- Settlement approval and payout execution both trust the stored same-scope account when `is_verified` is true.

## Expected behavior

Changing any verification-sensitive payout destination field invalidates the prior verification and blocks settlement approval/execution until an authorized administrator verifies the new destination.

## Actual behavior

The destination changes, but the previous verification flag survives and remains sufficient for settlement processing.

## Why it matters

A compromised or malicious vendor-admin account can redirect a previously approved payout destination and receive funds without the required finance review.

## Root cause

Verification is treated as a caller-protected input instead of an invariant coupled to the exact provider/reference that was verified.

## Reproduction / Failure scenario

1. An administrator verifies vendor V's payout account for tenant T.
2. Vendor V updates the account's external reference through the vendor portal.
3. The row retains `is_verified = 1`.
4. Finance approves or executes a settlement; SettlementPayout accepts the redirected destination as verified.

## Suggested direction

Atomically reset verification whenever provider/reference changes. Prefer storing verification metadata tied to a destination fingerprint so stale approval cannot survive a credential mutation.

## Tests required

- Updating provider or reference on a verified account sets it to unverified.
- A no-op update does not unnecessarily clear verification.
- Settlement approval and payout execution reject a destination changed after verification.
- Concurrent vendor update and settlement approval cannot authorize the replacement destination with stale verification.

## Affected modules

- SettlementPayout — consumes the stale verification flag for approval and payout eligibility.

## Dependencies / Related findings

- [SEC-001](SEC-001-payout-account-references-are-stored-in-plaintext.md)

## Recommendation

Block payout-account mutation in production until verification is bound to the current destination.

## Acceptance criteria

- Every provider/reference mutation invalidates prior verification in the same committed write.
- Settlement eligibility cannot observe a changed destination with the old verified state.
- Regression tests cover update, approval, execution, and concurrency paths.

