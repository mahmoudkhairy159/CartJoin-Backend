# Data Model: Secure Tenant Gift Cards

All money columns are `DECIMAL(10,2)` and handled as bcmath strings. Every tenant-owned table has direct `tenant_id`. Financial history is append-only/retained subject to the platform offboarding policy.

All enum-backed columns are `TINYINT` and their integer-backed PHP enum values
start at `1`. All boolean flags are persisted as `TINYINT` values `0` or `1`.
External APIs may use readable enum names, but persistence and comparisons use
the numeric enum values.

## GiftCard (`gift_cards`)

Key fields: `id`, `tenant_id`, `public_id`, `type` (`purchased|compensatory`), `code_digest`, `code_prefix`, `code_last_four`, nullable `owner_user_id`, nullable `purchaser_user_id`, nullable `purchase_order_id`, `initial_balance`, `current_balance`, `currency_id`, `status`, delivery fields, `policy_snapshot`, `idempotency_key`, lifecycle timestamps, `lock_version`, non-sensitive metadata, timestamps.

Constraints/indexes:

- unique `(tenant_id, public_id)`, `(tenant_id, code_digest)`, `(tenant_id, idempotency_key)`;
- unique tenant purchase source where present;
- non-negative initial/current balance;
- indexes for tenant/status/currency/owner/expiry;
- no raw redeemable `code` after transition.

## GiftCardTransaction (`gift_card_transactions`)

Fields: `id`, `tenant_id`, `gift_card_id`, `currency_id`, `type`, signed `amount`, `balance_before`, `balance_after`, `idempotency_key`, `source_event_key`, actor morph, reference morph, nullable `reverses_transaction_id`, `effective_at`, masked/non-sensitive metadata, `created_at`; no `updated_at`.

Types: `activation_credit`, `compensatory_credit`, `redemption_debit`, `restoration_credit`, `adjustment_credit`, `adjustment_debit`, `expiry_debit`, `cancellation_debit`.

Constraints: unique tenant idempotency/source keys; currency matches parent in service/validation; balance equation; no update/delete through application contracts.

## GiftCardReservation (`gift_card_reservations`)

Fields: `id`, `tenant_id`, `gift_card_id`, `currency_id`, nullable `cart_id`, nullable `order_id`, `amount`, `status`, `idempotency_key`, nullable `consumption_transaction_id`, `expires_at`, `consumed_at`, `released_at`, timestamps.

Statuses: `active`, `consumed`, `released`, `expired`.

Constraints: unique `(tenant_id,idempotency_key)`; positive amount; indexes on tenant/card/status and tenant/status/expiry. Only `active` rows reduce available balance.

## OrderGiftCardRedemption (`order_gift_card_redemptions`)

Fields: `id`, `tenant_id`, `order_id`, `gift_card_id`, `currency_id`, `gift_card_transaction_id`, `amount_used`, `restored_amount`, deterministic `allocation_metadata`, timestamps.

Constraints: unique consumption transaction; unique intended allocation identity; `0 <= restored_amount <= amount_used`; direct tenant/currency indexes.

## GiftCardPolicy (`gift_card_policies`)

Fields: `id`, `tenant_id`, `card_type`, enabled denominations/min/max, `expiry_days` nullable, purchase refundability, stacking/card limit, reservation TTL, notification flags, `status`, actor tracking, timestamps.

Constraint: one active policy per tenant/type/version strategy. `expiry_days = null` means no expiry.

## State Transitions

```text
pending_payment → pending_activation → active → depleted
                                      ↘ suspended → active|cancelled
                                      ↘ expired
                                      ↘ cancelled
```

Terminal states cannot be overwritten. Restoration may move `depleted` back to `active` when policy permits and must be represented by a ledger credit.

```text
reservation: active → consumed | released | expired
```

Every transition is idempotent and rejects incompatible late events.

## Balance Equations

```text
ledger_balance = SUM(signed transaction amounts)
current_balance = latest transaction.balance_after = ledger_balance
reserved_balance = SUM(active reservation amounts)
available_balance = current_balance - reserved_balance
```

All quantities must remain non-negative; active reservations cannot exceed current balance.

## Legacy Transition

1. Inventory existing rows without emitting raw codes.
2. Generate public IDs and digests in a controlled migration/command path.
3. Map valid purchased rows; quarantine or explicitly route legacy store-credit/promotional rows after Wallet/Promotion ownership review.
4. Backfill ledger opening entries and tenant/currency links where evidence is sufficient.
5. Verify reconciliation before disabling/removing plaintext lookup.
6. Rollback preserves original columns until verification; destructive cleanup is a later approved migration.
