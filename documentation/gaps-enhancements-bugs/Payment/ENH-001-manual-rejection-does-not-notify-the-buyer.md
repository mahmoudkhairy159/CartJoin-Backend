# [ENH] Manual rejection does not notify the buyer

**Module:** Payment
**Category:** enh
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Events/ManualCaptureRejected.php:11-19`
- `Modules/Payment/App/Providers/EventServiceProvider.php:7-22`
- `Modules/Payment/App/Services/PaymentService.php:383-387`

**Related code:**
- `Modules/Notification/App/Enums/NotificationType.php:16-23`

**Related documentation:**
- `documentation/modules/payment.md:687-695`
- `documentation/business-requirements/customer.md:82-87`

**Related specs:**
- `specs/051-payment/spec.md:145-167`

## Description

Rejecting bank-transfer proof returns the payment to awaiting confirmation and dispatches `ManualCaptureRejected`, but no listener/notification is registered. The buyer is expected to upload replacement evidence yet receives no event-driven prompt/reason.

## Evidence

The event is dispatched; Payment's listener map is empty and repo-wide tracing finds no consumer. Module docs explicitly mark buyer email as planned.

## Expected behavior

The owning customer receives a localized, non-sensitive rejection notification with a safe link/action to re-upload.

## Actual behavior

Only status/metadata change; the customer must discover rejection by polling.

## Why it matters

Orders remain blocked in awaiting confirmation and customers miss the action required to complete payment.

## Root cause

The domain event shipped without a Notification consumer/template.

## Reproduction / Failure scenario

1. Tenant admin rejects proof with a reason.
2. Payment returns to awaiting confirmation.
3. No email/database/push notification is created for the buyer.

## Suggested direction

Add an after-commit queued listener using the Notification module, localized templates, preference rules, and idempotent event identity.

## Tests required

- Owning buyer is notified once after commit.
- Other users/tenants receive nothing.
- Notification excludes private proof path and internal actor data.

## Affected modules

- Notification and User.

## Dependencies / Related findings

- `BUG-001-order-reconciliation-listeners-are-not-registered.md`

## Recommendation

Schedule for next release — the recovery workflow currently has no customer communication.

## Acceptance criteria

- Rejection creates one localized, tenant-correct buyer notification after commit.
- Delivery is idempotent and contains only safe actionable data.

## Resolution (2026-08-14)

Added `Modules\Payment\App\Listeners\NotifyBuyerOfManualCaptureRejection` (queued, `ShouldQueue`), registered against `ManualCaptureRejected` in `EventServiceProvider`. It resolves the owning customer via `payment->order->user_id`, and sends a localized (`payment::app.notifications.proof-rejected-*`, en+ar) database notification carrying only `tenant_id`/`payment_id`/`order_id` and the rejection reason — no proof path or internal actor data. Because `ManualCaptureRejected` is now dispatched via `DB::afterCommit()` (see BUG-006's resolution), the listener never fires against an uncommitted rejection.
