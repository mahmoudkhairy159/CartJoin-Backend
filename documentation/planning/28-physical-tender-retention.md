# Physical handoff preserves checkout obligations

Wallet and GiftCard attached active authorizations now consult the stable Order-owned `PhysicalHandoffReadInterface`. Shipping implements it from retained DISPATCHED-or-later evidence, independent of whole-order projections and mutable shipment status. Partial and test handoff evidence both retain existing obligations. A label, packing work, an editable shipment state or an order status with no retained evidence does not create that retention.

## Scope and lock order

Wallet order release and attached-hold expiry acquire the existing Order fulfillment repository boundary (store then order) before account/hold locks, check retained evidence, then fail closed against a changed attachment after the hold is locked. Cart-only holds remain independently removable/expirable.

GiftCard reservation release follows store/order then reservation locks. Card-level expiry prelocks attached orders in sorted ID order before locking the card. Its internal release helper validates the prelocked order set and never acquires an order after card/reservation locks. If retained physical evidence exists, the card remains backed and no expiry writeoff occurs. Keyset sweeps skip protected rows without starving independent due holds/cards.

GiftCard cancellation locks the card and returns 409 if any ACTIVE checkout authorization exists. Reservation creators already use this card lock; cancellation never silently frees a hold or asks Shipping for new order locks after locking the instrument. Cancel without active authorizations still writes off remaining value and transitions state in one transaction.

Negative GiftCard adjustments use that same card boundary and may use only unreserved value. A debit that would leave current balance below ACTIVE reserved backing returns 409. Positive adjustments remain available. Replaying the same adjustment does not debit twice or fail simply because the remaining available amount changed; a reused reference for a different card, amount or adjustment type conflicts.

## Expiry is not reauthorization

Preserving an ACTIVE hold after its TTL prevents reserved value being reused; it does not extend the authorization or make overdue capture valid. Wallet capture and GiftCard consumption retain their existing expired-authorization checks. Operators must resolve overdue settlement through a reviewed recovery process. This work does not activate payment providers or create an automatic financial override.

Direct Wallet capture and GiftCard consumption now acquire the Order store/purchase boundary before instrument/reservation locks as well. Their expired-authorization rejection remains unchanged, including when handoff evidence has retained the obligation. Wallet's existing expiry job already uses `chunkById`, so protected rows cannot starve later cart holds.

GiftCard consume specifically locks purchase, card, then reservation, rechecking both the card identity and purchase attachment after locking the reservation. It reuses the held card in the ledger writer. This matches card-wide expiry and reservation creation and avoids a reservation/card inversion. The optional `GiftCardConsumeMySqlLockTest` uses the existing explicitly named disposable-schema convention and unique temporary table prefixes; it skips when `CARTJOIN_LOCK_TEST_SCHEMA` is absent.

## Verification

Wallet and GiftCard `PhysicalTenderRetentionTest` use real retained partial test-dispatch evidence while the order remains PROCESSING and the editable shipment remains PACKED. Wallet assertions preserve held balance and ACTIVE status; GiftCard assertions preserve reservation, card balance and card state across hold/card expiry. Separate cases prove editable state alone does not hold money, cart-only expiry continues and oldest protected rows do not starve other expirations. Existing Wallet split capture/release and GiftCard reservation lifecycle regressions remain passing. GiftCard administration tests cover blocked cancellation with active authorization and ordinary cancellation without a hold.
