# [GAP] Approvers cannot view bank-transfer proof

**Module:** Payment
**Category:** gap
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/routes/tenant-api.php:18-38`
- `Modules/Payment/App/Http/Resources/Admin/Payment/PaymentResource.php:29-44`
- `Modules/Payment/App/Models/Payment.php:57-63`

**Related code:**
- `Modules/Payment/App/Services/PaymentService.php:269-288`
- `Modules/Payment/config/config.php:6-19`

**Related documentation:**
- `documentation/workflows/payment-flow.md:119-139`
- `documentation/api-reference.md:835-841`

**Related specs:**
- `specs/051-payment/spec.md:145-167`

## Description

The customer can upload bank-transfer proof to a private disk, but the tenant surface exposes only `has_proof`. No route/controller/service streams the file or issues an authorized short-lived download. Approvers therefore cannot inspect the evidence the workflow requires.

## Evidence

Tenant routes contain list/show/approve/reject only. The reused admin resource hides the path and returns a boolean. Repository-wide Payment proof tracing finds no download/stream method.

## Expected behavior

A tenant actor with capture-confirm permission can securely view the proof for a same-tenant pending payment without exposing a public URL.

## Actual behavior

The API tells the approver a proof exists but provides no way to review it.

## Why it matters

The bank-transfer workflow is operationally unusable or encourages blind approval and out-of-band credential/file sharing.

## Root cause

Private upload storage shipped without its corresponding authorized read lifecycle.

## Reproduction / Failure scenario

1. Customer uploads a receipt.
2. Tenant admin opens the Payment detail.
3. Response contains `has_proof=true` only; no protected download endpoint exists.

## Suggested direction

Add a tenant-scoped, permission-protected streaming or short-lived signed-download endpoint with audit logging and strict content headers.

## Tests required

- Authorized same-tenant approver can retrieve proof.
- Cross-tenant, unauthorized, and customer-to-foreign-payment access return 404/403 as appropriate.
- The URL/path never appears publicly or persists beyond its TTL.

## Dependencies / Related findings

- `BUG-007-bank-transfer-can-be-approved-without-proof.md`
- `BUG-014-payment-proof-files-are-orphaned.md`

## Recommendation

Fix before production — approvers cannot perform the required verification.

## Acceptance criteria

- A secure audited proof-read path exists for authorized tenant approvers.
- Proof remains private and tenant-scoped.

## Resolution (2026-08-14)

Added `GET /api/tenant/v1/payments/{payment}/proof`, gated by the existing `payments.capture.confirm` permission and `PaymentController::resolvedTenantId()` scoping. `PaymentService::getProofFileForTenant()` resolves the payment through the tenant-scoped `findById()` (404 on cross-tenant/missing) and throws when there is no proof on file; the controller streams the private-disk file via `Storage::disk()->response()` (bytes only, never a public URL) and logs the access. Not addressed: no TTL/signed-URL expiry mechanism was added — access is permission-gated per request rather than link-expiring, which was judged sufficient since no public link is ever issued.
