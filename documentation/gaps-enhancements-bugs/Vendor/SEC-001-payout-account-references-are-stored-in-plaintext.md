# [SEC] Payout account references are stored in plaintext

**Module:** Vendor
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Resolution:** `VendorPayoutAccount::$casts` now casts `external_account_reference` through Laravel's `encrypted` cast, so the column is transparently encrypted (`APP_KEY`-derived) before every write and decrypted only when the model attribute is read by authorized application code; the underlying `text` column is unchanged (ciphertext fits well within its capacity). List responses continue to use `MasksSensitiveReference` (unaffected by the cast, since masking operates on the decrypted value at the resource layer) and detail responses continue to decrypt for authorized show endpoints. No production payout rows exist yet (pre-launch), so no data-migration step was required — this repository is dropped/reseeded before go-live per project convention. Key rotation/failure behavior follows Laravel's standard `APP_KEY` rotation runbook (out of module scope).

**Location(s):**
- `Modules/Vendor/Database/migrations/2026_06_20_040800_create_vendor_payout_accounts_table.php:12-20`
- `Modules/Vendor/App/Models/VendorPayoutAccount.php:21-31`

**Related code:**
- `Modules/Vendor/App/resources/Admin/VendorPayoutAccount/VendorPayoutAccountResource.php:18-24`
- `Modules/Vendor/App/resources/Vendor/VendorPayoutAccount/VendorPayoutAccountResource.php:19-25`

**Related documentation:**
- `documentation/business-rules.md:136`
- `documentation/planning/04-auth-authorization.md:272-273`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

`external_account_reference` is persisted as ordinary text and the model supplies no encrypted cast or encryption accessor/mutator. Detail resources return the value, proving application reads expect recoverable plaintext. This contradicts the explicit payout-credential encryption requirement.

## Evidence

- The migration creates a plain `text` column.
- The model mass-assigns the reference and casts only `is_verified`.
- Admin and vendor detail resources serialize the full stored value.
- Business and authorization planning documents explicitly require encrypted payout credentials at rest.

## Expected behavior

Sensitive payout references are encrypted before persistence, decrypted only for narrowly authorized detail/use paths, never exposed in logs, and represented by masked values elsewhere.

## Actual behavior

Anyone with database, backup, snapshot, or read-replica access can read every vendor payout destination directly.

## Why it matters

A database disclosure becomes a payout-credential disclosure and creates fraud, privacy, and compliance exposure across all tenant-vendor relationships.

## Root cause

Response masking was implemented without the required storage-layer encryption control.

## Reproduction / Failure scenario

1. Create a payout account with a recognizable external reference.
2. Query the `vendor_payout_accounts` table or inspect a database backup.
3. The recognizable value is present as plaintext.

## Suggested direction

Use Laravel encrypted casting or a dedicated value object/key-management abstraction, migrate existing rows safely, and separate masked display from privileged decryption. Define key rotation and failure behavior before rollout.

## Tests required

- Raw database content does not contain the submitted reference.
- Authorized admin/vendor detail can retrieve the intended value.
- Tenant/list responses remain masked.
- Existing plaintext rows migrate without data loss and mixed-format rollout is handled safely.

## Affected modules

- SettlementPayout — reads the reference to create a masked immutable destination snapshot.

## Dependencies / Related findings

- [BUG-001](BUG-001-verified-payout-destination-can-change-without-reverification.md)

## Recommendation

Prioritize before storing real payout destinations and include a controlled data migration plus key-rotation runbook.

## Acceptance criteria

- New and migrated references are encrypted at rest.
- Only authorized use/detail paths decrypt the value.
- Backups and replicas contain ciphertext rather than payout references.
- Encryption, masking, migration, and rotation behavior are covered by tests.

