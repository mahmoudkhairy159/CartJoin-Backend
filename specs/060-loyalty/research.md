# Research: Loyalty Program — Business-Complete Implementation

## R1 — Authority and scope

**Decision**: Treat `documentation/Feature Business Requirements/loyalty-business-requirements-and-implementation-plan.md` as the primary Loyalty business authority, the constitution as engineering authority, and `documentation/modules/loyalty.md` as a legacy baseline.

**Rationale**: The feature-level document is newer and defines the missing operational invariants, data model, APIs, security, MVP boundary, tests, and Definition of Done. The legacy module document contains known contradictions and a schema too small to meet partial expiry, reservation, versioning, and refund requirements.

**Alternatives considered**: Extend the existing six-requirement spec only — rejected because it would knowingly omit most BR-LY-001 through BR-LY-020.

## R2 — Existing module classification

**Decision**: Keep spec type IMPLEMENT. Reuse the four existing models, filters, translations, and five base migrations as migration starting points, but regard all routes/controller behavior as non-functional scaffolding.

**Rationale**: There are no Contracts, Services, Repositories, ACLs, real requests/resources, listeners, jobs, or tests. The User controller returns Blade views and the only route is a placeholder `apiResource`.

**Alternatives considered**: Reclassify as AUDIT because models exist — rejected; no business behavior exists to preserve.

## R3 — Earning trigger and granularity

**Decision**: Award purchase points idempotently per delivered order item/allocation. Use the existing `OrderDelivered` event initially and derive delivered items; later item-level events can reuse the same source-event format.

**Rationale**: Delivery is the explicit anti-gaming rule in the primary requirements. Item/allocation granularity is necessary for partial delivery, multi-vendor orders, and partial refunds.

**Alternatives considered**: Award on `OrderConfirmed` — rejected as a legacy contradiction. Award one aggregate entry per order — rejected because deterministic partial reversal would require reconstructing lost allocation detail.

## R4 — Checkout integration boundary

**Decision**: Create a Loyalty-owned `LoyaltyCheckoutInterface` consumed by Cart/Order. Do not add a per-variant `LoyaltyStage` to `PriceResolver`.

**Rationale**: The live `PriceResolver` handles individual variants; redemption minimums, account availability, order percentage caps, FIFO lots, and vendor allocations operate over an aggregate cart. Cart already integrates GiftCard through a producer-owned checkout contract. Loyalty returns an authorized adjustment/allocation while Cart/Pricing/Tax own totals and ordering.

**Alternatives considered**: Add `LoyaltyStage` after GiftCard — rejected because no GiftCard stage exists in the current pipeline and an item stage cannot atomically reserve an account-level order cap. Put totals in Loyalty — rejected because tax/pricing authority belongs elsewhere.

## R5 — Reservation rather than immediate debit

**Decision**: Preview is read-only; apply creates/updates a short-lived lot-backed reservation; order confirmation consumes it; failure/removal/cancellation/timeout releases it.

**Rationale**: This directly satisfies BR-LY-009 and BR-LY-011, closes abandoned-cart loss, and mirrors the live GiftCard reservation lifecycle.

**Alternatives considered**: Immediate debit with later restore — rejected because it creates unnecessary financial entries for carts that never become orders and increases race/recovery complexity.

## R6 — Concurrency strategy

**Decision**: In one database transaction, lock the account first, then eligible lots ordered by `expires_at` (null last), `created_at`, and `id`; use unique idempotency/source keys and conditional terminal-state updates. Retry deadlocks up to three times.

**Rationale**: A deterministic order prevents overspend and reduces deadlocks across reservation, expiry, adjustment, and refund flows. Database state is authoritative; cache locks may reduce contention but are not correctness controls.

**Alternatives considered**: Cache/Redis lock only — rejected because expiry and lock loss cannot provide durable financial correctness. Account counter only — rejected because exact FIFO lot allocation/restoration would be lost.

## R7 — Ledger, lots, and projections

**Decision**: Make `loyalty_transactions` append-only and signed; add explicit point lots; maintain account balance/reserved/qualifying fields as locked projections reconciled to ledger/lots.

**Rationale**: Immutable entries provide auditability; lots are required for partial FIFO expiry; projections provide efficient reads while daily reconciliation detects drift.

**Alternatives considered**: Calculate every balance on read — rejected for scale and reservation contention. Keep `expires_at` only on transactions — rejected by the primary requirements because partial consumption cannot be represented.

## R8 — Effective-dated program versions

**Decision**: Store complete immutable policy snapshots in `loyalty_program_versions`; programs point to the current version; every ledger/reservation/redemption references a version.

**Rationale**: Historical calculations must remain reproducible after ratios, caps, exclusions, expiry, tiers, or limits change.

**Alternatives considered**: Copy a small subset into transaction metadata — rejected because omitted policy fields would still drift. Update historical entries — rejected as an immutability violation.

## R9 — Money, points, and rounding

**Decision**: Store points as signed integers and qualifying/redemption allocations in currency minor units. Version numerator/denominator-style earn/redemption ratios and apply floor rounding after configured multiplier order; distribute remainder cents/points deterministically by stable item order.

**Rationale**: Integer/minor-unit arithmetic is reproducible and avoids float errors. Deterministic remainder allocation is essential for refund and settlement reversals.

**Alternatives considered**: Reuse ambiguous decimal ratios only — rejected because conversion direction/rounding is not explicit. Floats — prohibited by project money rules.

## R10 — Negative balance policy

**Decision**: Use the primary document's MVP recommendation: a configurable bounded negative floor, future-earning offset, redemption block while negative, and risk alert.

**Rationale**: Capping clawback at current balance enables refund-after-spend abuse; unlimited negatives create unbounded liability and poor recovery behavior.

**Alternatives considered**: Never allow negative — rejected because it silently skips legitimate clawback. Unlimited negative — rejected for risk.

## R11 — Program/tier MVP choices

**Decision**: Automatic lazy enrollment; one active default program; per-item delivery earning; tier labels, translations, thresholds, rolling qualifying-points window, multiplier, history, and grace period. First-order bonus is enabled; referral/review/birthday awards are contract-ready but disabled.

**Rationale**: These choices follow the primary MVP include/defer lists and minimize dependency/risk scope while retaining the correct data model.

**Alternatives considered**: Enable all bonus types — rejected because source/risk contracts are not verified. Use spendable balance for tiers — rejected because redemption would incorrectly cause downgrades.

## R12 — Refund integration

**Decision**: Add a producer-owned `RefundSucceeded` event dispatched after the Refund transaction commits; Loyalty listens and reads persisted refund item allocations through a contract/DTO boundary.

**Rationale**: `RefundService::markSucceeded()` is live but publishes no domain event and currently calls GiftCard directly. Loyalty must react only to a financially successful refund and remain idempotent.

**Alternatives considered**: Call Loyalty models/service directly inside Refund's transaction — rejected due to cross-module coupling and expanded lock/deadlock scope. Poll refunds — rejected for delay and duplication complexity.

## R13 — Settlement allocation

**Decision**: Persist deterministic order-item/vendor loyalty allocations and publish them for SettlementPayout. Tenant funds the discount; SettlementPayout remains responsible for payable calculations.

**Rationale**: The business requirement demands auditable allocation and reversal but explicitly excludes settlement calculation from Loyalty.

**Alternatives considered**: Store only order total — rejected because partial vendor/item refunds cannot be reversed exactly.

## R14 — Auditing while AuditLog is scaffolded

**Decision**: Add append-only `loyalty_audit_events` for privileged Loyalty workflows and publish domain events for future shared AuditLog consumption.

**Rationale**: `Modules/AuditLog` has no service contract today. The feature cannot defer durable audit for adjustments, exports, privileged views, and policy changes.

**Alternatives considered**: Application logs only — rejected because rotation and free-form text do not meet durable/queryable audit requirements. Build AuditLog in this feature — out of scope and violates module ownership.

## R15 — Export and notification operations

**Decision**: Queue exports and notifications after commit; store tenant-scoped export metadata/path/expiry; neutralize spreadsheet formulas; deduplicate notifications by tenant + source event + template.

**Rationale**: The constitution requires long-running work to be queued, and the business requirements require safe exports and non-duplicate transactional messages.

**Alternatives considered**: Synchronous export — rejected for request latency and scale. Deduplicate only in queue middleware — rejected because durable business uniqueness is still required.

## R16 — Legacy migration and reconciliation

**Decision**: Generate a migration program version for existing programs; make legacy accounts' program non-null; add a migration credit/opening lot for positive legacy balances only when the ledger cannot reproduce the projection; record/alert inconsistencies instead of inventing history.

**Rationale**: Additive migrations must preserve data and establish a valid starting invariant without pretending the scaffold's mutable projections are detailed financial history.

**Alternatives considered**: Drop/recreate tables — rejected as destructive. Backfill synthetic per-order history — impossible without reliable source linkage.

## R17 — Tests and database portability

**Decision**: Use PHPUnit. Validate service/state/idempotency behavior under SQLite; add a MySQL-capable concurrency integration scenario for real `lockForUpdate()` semantics, while keeping deterministic unit/feature tests for CI portability.

**Rationale**: SQLite does not reproduce MySQL row-lock behavior. A passing SQLite race test alone would provide false confidence.

**Alternatives considered**: SQLite-only concurrency proof — rejected as insufficient. Require MySQL for the entire suite — rejected because repository defaults use in-memory SQLite.

## R18 — Enum and Boolean persistence

**Decision**: Persist every enum/closed-set value in a `TINYINT` column and define its PHP backed enum with positive integer values beginning at `1`. Reserve `0` exclusively for Boolean false; no enum may use `0`. Persist every Boolean flag in a `TINYINT` column whose only accepted values are `0` and `1`, even when the model exposes a Boolean cast.

**Rationale**: This is an explicit project schema convention. It keeps enum storage compact and deterministic, separates lifecycle state from Boolean truth values, and avoids database-native enum/Boolean portability differences between MySQL and SQLite.

**Alternatives considered**: Native database `ENUM` columns — rejected by the convention and harder to evolve portably. String-backed enum columns — rejected by the required compact integer representation. Laravel/database Boolean declarations — rejected because persisted flags must explicitly be `TINYINT(0|1)`.
