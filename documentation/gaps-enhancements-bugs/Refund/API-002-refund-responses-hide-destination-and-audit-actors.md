# [API] Refund responses hide destination and audit actors

**Module:** Refund
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Http/Resources/Tenant/Refund/RefundResource.php:11-34`
- `Modules/Refund/App/Http/Resources/Admin/Refund/RefundResource.php:11-34`

**Related code:**
- `Modules/Refund/App/Models/Refund.php:30-53`
- `Modules/Refund/App/Models/Refund.php:85-103`
- `Modules/Refund/App/Services/RefundService.php:741-760`

**Related documentation:**
- `documentation/business-requirements/finance-admin.md:45-52`
- `documentation/business-requirements/platform-admin.md:108-129`

**Related specs:**
- `specs/052-refund/spec.md:121-133`
- `specs/061-wallet/data-model.md:289-296`

## Description

Tenant/admin responses omit Refund destination, initiator, settlement actor, settlement comment/history, and event history despite those being essential finance/audit facts.

## Evidence

The model persists/casts destination and actor morphs and relates status history/events. Tenant/admin resources return status, reason, provider reference, settled_at, failure reason, and items only. The settle response therefore proves when but not who or why.

## Expected behavior

Authorized finance/admin detail should expose safe structured destination and attributable lifecycle history, while lower-trust customer/vendor resources remain redacted.

## Actual behavior

API consumers cannot distinguish original-payment from Wallet refund or inspect the actor/comment trail required to mediate disputes.

## Why it matters

Manual settlement's core safety control is attribution. Hiding it makes the recorded audit substitute operationally unusable and obscures where customer value was sent.

## Root cause

Resources were not amended when Wallet destination and richer downstream/audit integrations landed.

## Reproduction / Failure scenario

1. Create and settle a Wallet/manual refund with actor and comment.
2. GET it through tenant/admin detail.
3. Response omits destination, settled_by, initiated_by, comment/history, and events.
4. Finance must query the database to reconstruct the decision.

## Suggested direction

Add explicit admin/tenant audit resources for destination, safe actor references, status history, and normalized events. Keep provider secrets and low-trust surfaces structurally redacted.

## Tests required

- Tenant/admin detail exposes destination and settlement attribution.
- Customer/vendor responses retain intended redactions.
- Cross-tenant actor/history access returns 404.

## Dependencies / Related findings

- `GAP-002-finance-operations-and-reconciliation-are-missing.md`
- `DATA-001-refunds-do-not-identify-their-source-decision.md`

## Recommendation

Make persisted financial audit evidence usable through authorized APIs.

## Acceptance criteria

- Authorized detail identifies refund destination and lifecycle actors/comments.
- History/event representations are scoped, paginated or bounded, and secret-safe.
- Low-trust resources expose no new gateway/internal detail.

## Resolution (2026-08-14)

Tenant and Admin `RefundResource` now expose `destination`/`destination_label`,
`initiated_by`, `settled_by`, `withdrawn_at`/`withdrawn_by`, and a
`status_history` array (from/to status, comment, changed_by, timestamp) when
`statusHistory` is eager-loaded. Their controllers' `show()`/`settle()`/
`withdraw()` actions now load `['items', 'statusHistory']`. Customer and
Vendor resources are untouched — no new fields, redactions preserved. See
[Modules/Refund/App/Http/Resources/Tenant/Refund/RefundResource.php](../../../Modules/Refund/App/Http/Resources/Tenant/Refund/RefundResource.php)
and
[Modules/Refund/App/Http/Resources/Admin/Refund/RefundResource.php](../../../Modules/Refund/App/Http/Resources/Admin/Refund/RefundResource.php).
