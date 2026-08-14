# [BUG] Order reconciliation listeners are not registered

**Module:** Payment
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Providers/EventServiceProvider.php:7-22`
- `vendor/laravel/framework/src/Illuminate/Foundation/Support/Providers/EventServiceProvider.php:124-139`
- `bootstrap/cache/events.php:69-74`
- `bootstrap/cache/events.php:212-218`

**Related code:**
- `Modules/Payment/App/Listeners/ConfirmOrderOnPaymentSucceeded.php:21-48`
- `Modules/Payment/App/Listeners/FailOrderOnPaymentFailed.php:20-47`
- `Modules/Payment/App/Services/PaymentService.php:724-746`

**Related documentation:**
- `documentation/workflows/payment-flow.md:104-112`
- `documentation/business-rules.md:77-83`

**Related specs:**
- `specs/051-payment/spec.md:110-123`

## Description

Payment's event provider leaves `$listen` empty and expects automatic discovery to register its two Order listeners. Laravel 12 explicitly enables discovery only for the framework's base provider class, not subclasses. Payment does not override that behavior, and the generated event cache contains other modules' Payment listeners but not Payment's own ConfirmOrder/FailOrder handlers.

## Evidence

- The module provider has an empty listener map.
- Laravel's `shouldDiscoverEvents()` requires `get_class($this) === EventServiceProvider::class`.
- The event cache maps Payment events to GiftCard, Wallet, and Webhook listeners, but never to the two Payment listeners.

## Expected behavior

`PaymentSucceeded` must confirm the Order and inventory reservations; `PaymentFailed` must run the Order cancellation/release path.

## Actual behavior

Payment/order `payment_status` changes, and external GiftCard/Wallet/Webhook consumers may run, but Order lifecycle status and inventory reconciliation do not run through Payment's intended handlers.

## Why it matters

Money can be captured while the order remains pending and stock remains reserved. Conversely, failure can release wallet value without the intended Order transition. This is payment/fulfilment corruption.

## Root cause

The module copied a scaffold event provider whose discovery flag has no effect on Laravel provider subclasses.

## Reproduction / Failure scenario

1. Dispatch `PaymentSucceeded` for a pending order.
2. Laravel runs explicitly registered cross-module listeners.
3. `ConfirmOrderOnPaymentSucceeded` is absent, so the order never becomes confirmed and inventory is not captured.

## Suggested direction

Register both listeners explicitly in Payment's `$listen` map and disable implicit discovery. Verify the complete event graph after clearing/rebuilding event caches.

## Tests required

- A real PaymentSucceeded event confirms a pending order and its reservation.
- A real PaymentFailed event executes the Order failure/release path.
- The event-list assertion proves each Payment-owned listener is registered exactly once.

## Affected modules

- Order, Inventory, Wallet, GiftCard, Loyalty, Commission, and Webhook.

## Dependencies / Related findings

- `BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md`
- `TEST-001-payment-tests-encode-stale-contracts.md`

## Recommendation

Fix immediately — the current event graph breaks the core money-to-fulfilment invariant.

## Acceptance criteria

- Payment's two listeners appear in the effective event map.
- Successful and failed captures drive the documented Order and inventory transitions end to end.
- No event consumer runs twice after cache rebuilds.

## Resolution (2026-08-14)

`Modules/Payment/App/Providers/EventServiceProvider.php` now explicitly registers `ConfirmOrderOnPaymentSucceeded` and `FailOrderOnPaymentFailed` in `$listen` and sets `$shouldDiscoverEvents = false`. Clear/rebuild the cached event map (`php artisan event:clear`) after deploying.
