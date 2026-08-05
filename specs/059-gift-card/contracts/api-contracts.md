# GiftCard API and Integration Contracts

All HTTP responses use `ApiResponseTrait` envelope. All identifiers are public/masked. `tenant_id` and actor fields are never accepted from request payloads. Code-bearing operations use POST bodies and redact the body from observability.

## Customer API (`auth:user-api`)

| Method | Path | Purpose |
|---|---|---|
| POST | `/api/user/v1/gift-cards/validate` | Generic possession validation; returns safe usability/contribution result |
| POST | `/api/user/v1/gift-cards/claim` | Idempotently claim a delivered card |
| GET | `/api/user/v1/gift-cards` | List owned cards, masked |
| GET | `/api/user/v1/gift-cards/{publicId}` | Owned-card detail and safe ledger history |
| POST | `/api/user/v1/cart/gift-cards` | Apply a validated safe card reference to current cart |
| DELETE | `/api/user/v1/cart/gift-cards/{applicationId}` | Remove cart application; never accepts code in URL |

`validate` request: `{ "code": "...", "currency_code": "EGP" }`. Response never distinguishes missing/foreign/terminal cards beyond a generic unusable result. Owned detail never returns digest, raw code, recipient secrets, policy internals, or security metadata.

## Tenant API (`auth:tenant-api` + one `tenantPermission`)

| Method | Path | Permission |
|---|---|---|
| GET | `/api/tenant/v1/gift-cards` | `gift-cards.show` |
| POST | `/api/tenant/v1/gift-cards` | `gift-cards.create` |
| GET | `/api/tenant/v1/gift-cards/{publicId}` | `gift-cards.show` |
| POST | `/api/tenant/v1/gift-cards/{publicId}/suspend` | `gift-cards.suspend` |
| POST | `/api/tenant/v1/gift-cards/{publicId}/cancel` | `gift-cards.cancel` |
| POST | `/api/tenant/v1/gift-cards/{publicId}/adjustments` | `gift-cards.adjust` |
| GET/PUT | `/api/tenant/v1/gift-card-policies/{type}` | show/update policy permission |
| GET | `/api/tenant/v1/gift-card-liability` | `gift-cards.liability-report` |
| POST | `/api/tenant/v1/gift-card-exports` | `gift-cards.export` |

Financial commands require an idempotency key and reason. Cross-tenant public IDs return 404.

## Platform API (`auth:admin-api` + one `permission`)

- `GET /api/admin/v1/gift-card-overview`
- `GET /api/admin/v1/gift-card-reconciliation`
- `GET /api/admin/v1/gift-card-security-alerts`

Responses are aggregated/masked by default. No vendor routes exist.

## Service Contract Outcomes

`GiftCardServiceInterface` coordinates issue/activate/claim/validate/reserve/consume/release/restore/suspend/cancel/adjust operations using typed DTOs and bcmath strings. It never accepts caller-supplied tenant IDs; internal commands carry a resolved tenant-context value object established by trusted middleware/jobs.

Key idempotent outcomes:

- `activatePurchased(sourceEventKey)` returns the existing activation on duplicate source;
- `reserve(order/cart reference, applications, idempotencyKey)` returns the existing reservation set on retry;
- `consume(reservation, sourceEventKey)` creates one debit/redemption;
- `release(reservation, sourceEventKey)` transitions once without ledger debit;
- `restore(refund allocation, sourceEventKey)` credits no more than net original redemption.

## Events

Events contain tenant/public IDs and amounts but never codes/digests/recipient secrets:

- `GiftCardActivated`, `GiftCardClaimed`, `GiftCardReserved`, `GiftCardReservationConsumed`, `GiftCardReservationReleased`, `GiftCardValueRestored`, `GiftCardSuspended`, `GiftCardCancelled`, `GiftCardExpired`, `GiftCardReconciliationMismatch`.

Jobs/listeners carry explicit tenant context, are idempotent, and dispatch dependent work after commit.

## Consumer Boundaries

- **Payment → GiftCard:** authoritative paid/captured purchase source event.
- **Cart → GiftCard:** safe validation/application preview only.
- **Order → GiftCard:** reserve, consume, or release; Order owns order state.
- **Refund → GiftCard:** original-card restoration allocation; Refund owns approval.
- **Refund → Wallet:** generic store/refund credit (not GiftCard).
- **Payment:** owns zero-remainder `system_credit` settlement.
- **SettlementPayout:** consumes Order revenue allocation, not GiftCard secrets.

## Error Semantics

- 401 unauthenticated; 403 missing same-tenant permission; 404 foreign/missing resource; 422 invalid command/state/amount; 429 throttled code proof.
- Code validation intentionally collapses existence/status/tenant failures to a generic unusable response.
