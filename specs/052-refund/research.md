# Research: Refund Module Implementation

No `NEEDS CLARIFICATION` markers remain — the one ambiguity (wallet-method
validation acceptance) was resolved in `/speckit.clarify`. This file
documents the remaining implementation-pattern decisions.

## Decision: Remaining-refundable-amount concurrency safety

**Decision**: `RefundService::validateAmount()` runs inside a
`DB::transaction()` with a `lockForUpdate()` on the target `Payment` row (or
an equivalent row-level lock covering the order's captured amount), summing
prior `succeeded` refunds for that payment before comparing against the
requested amount — mirroring Inventory's (049) atomic-conditional-UPDATE
philosophy: the lock, not an application-level mutex, closes the race.

**Rationale**: Two concurrent refund requests against the same order is a
realistic race (a Tenant Admin and a scheduled reconciliation retry, or two
admin tabs); a plain read-then-compare-then-write has the same TOCTOU gap
already closed elsewhere in this codebase (Cart's `getOrCreateForUser()`,
Promotion's activation check).

**Alternatives considered**: A database CHECK constraint comparing summed
refunds against captured amount — rejected: MySQL/MariaDB's CHECK
constraints can't easily express a cross-row aggregate comparison; this
belongs in the Service layer per Principle II, with the lock as the
concurrency-safety mechanism.

## Decision: Lazy-port shape for Wallet/Commission

**Decision**: `RefundService` resolves `WalletServiceInterface`/
`CommissionServiceInterface` via `Container::make()` inside a try/catch,
wrapping any `BindingResolutionException` in `FeatureUnavailableException`
(reusing Cart's own exception class), exactly at the point each would
actually be needed (store-credit execution; post-success clawback) — not at
`RefundService`'s constructor, so gateway-method refunds never even attempt
to resolve bindings they don't need.

**Rationale**: Matches Cart's `resolveCoupon()`/`resolveShipping()` pattern
precisely — resolve lazily, at the point of use, not eagerly at
construction, so an optional integration's absence never blocks the
functionality that doesn't depend on it.

**Alternatives considered**: Constructor-injecting nullable interfaces
(`?WalletServiceInterface $wallet = null`) — rejected: Laravel's container
can't nullably-resolve an unbound interface without a null binding
registered somewhere, which would require `Modules/Refund` to register a
null-object stub for modules it doesn't own — messier than the
already-proven lazy-resolve-and-catch pattern.

## Decision: Webhook reuse vs. new endpoint

**Decision**: Refund webhook confirmation (`refund.succeeded`/
`refund.failed`) is handled by extending `Payment`'s (051) existing
`ProcessPaymentWebhookJob`/webhook controller — the same provider webhook
stream already includes refund events per Payment's own doc
(`refund.succeeded → update refund/order, fire RefundProcessed`) — rather
than standing up a second, parallel webhook surface in `Refund` itself.

**Rationale**: The doc's own endpoint list shows
`POST /api/webhooks/payments/{gateway}/refund` as a distinct route, but
Payment's (051) own webhook flow already documents `refund.succeeded` as
one of the event types its single webhook endpoint parses. Splitting refund
webhooks into a second endpoint would duplicate signature-verification and
idempotency-dedupe logic that already exists correctly in Payment.
`RefundService` exposes a method (`markSucceeded()`/`markFailed()`) that
Payment's existing `ProcessPaymentWebhookJob` calls when it recognizes a
`refund.*` event type referencing a `Refund` row — Refund doesn't own its
own webhook ingress at all.

**Alternatives considered**: A dedicated `Refund` webhook controller/route
(matching the doc's literal endpoint list) — rejected: this would require
re-implementing signature verification and idempotency dedupe a second
time, when Payment's existing pipeline already does both correctly and
already documents refund events flowing through it.

## Decision: Test coverage scope

**Decision**: `RefundServiceTest.php` (amount validation happy path and
over-refund rejection, wallet-method `FeatureUnavailableException`),
`RefundConcurrencyTest.php` (two concurrent refund requests against the
same order never together exceed captured amount),
`VendorRefundScopingTest.php` (404 on cross-vendor/cross-tenant),
`RefundWebhookTest.php` (refund state changes only via
`RefundService::markSucceeded()`/`markFailed()`, never a synchronous
gateway-call result).

**Rationale**: Matches this tier's established test-scope pattern (Order
050, Payment 051); the concurrency and webhook-only-state-change tests are
the two highest-risk guarantees given this module touches money directly.

**Alternatives considered**: None — baseline expected for a module of this
criticality.
