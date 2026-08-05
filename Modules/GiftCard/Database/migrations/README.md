# GiftCard migration and legacy-row rules

Gift-card schema changes are additive until production reconciliation proves the
secure projection is complete. The original `code`, `type`, and monetary columns
must not be removed or repurposed by these migrations.

Before enabling GiftCard routes, operators must run
`gift-card:migrate-legacy --dry-run`, review aggregate counts, take a database
backup, and then run the command without `--dry-run`. The command never prints
raw codes.

Legacy `purchased` rows receive a tenant-keyed code digest, masked display
fragments, a public identifier, and an opening-ledger row when the source data is
internally consistent. Legacy `store_credit` and `promotional` rows are
quarantined because Wallet and Promotion own those domains. Rows with missing or
invalid monetary/currency data are also quarantined for manual review.

Quarantined rows remain non-spendable and are excluded from all repositories.
Rollback drops only newly added schema; the legacy columns remain available for
recovery. Plaintext-column removal requires a later, separately approved
migration after reconciliation reaches zero differences and rollback evidence is
archived. Never copy plaintext codes into logs, exports, tickets, or task notes.
