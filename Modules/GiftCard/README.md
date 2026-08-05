# GiftCard implementation notes

Feature `059-gift-card` implements secure tenant-scoped gift-card instruments,
an append-only ledger, checkout reservations, original-tender restoration,
policies, and liability reconciliation.

All persisted domain enums use `TINYINT` values starting at `1`; PHP enums are
integer-backed. Boolean policy flags are also `TINYINT` constrained by the
application to `0` or `1`. API resources retain readable enum names and include
the numeric `*_id` value where clients need the stored representation.

## Financial index review

- Card proof lookup uses unique `(tenant_id, code_digest)`; raw codes are not
  searchable.
- Administrative reads use `(tenant_id, currency_id, lifecycle_status)` and
  `(tenant_id, owner_user_id)`.
- Idempotency is enforced per tenant on cards, transactions, reservations, and
  purchase/source keys.
- Expiry scans use `(tenant_id, status, expires_at)`.
- Consumption and restoration use unique transaction linkage plus direct tenant,
  order, card, and currency columns.
- Cart applications use unique `(tenant_id, cart_id, gift_card_id)` and store no
  bearer code.

The reservation path locks cards before summing active holds. Ledger writes lock
the same authoritative card row, so lock order remains deterministic. Production
query-plan review should run `EXPLAIN` for tenant list, proof lookup, expiry scan,
liability aggregation, and reconciliation against representative cardinality
after migrations and legacy backfill. No query may fall back to a global
unscoped card scan except masked platform oversight and scheduled tenant
discovery.

## Safe rollout

Run `gift-card:migrate-legacy --dry-run`, review aggregate counts, back up the
database, then run the command without `--dry-run`. Keep endpoints disabled until
quarantine review and ledger reconciliation complete. See
`Database/migrations/README.md` for rollback and plaintext-column retirement.
