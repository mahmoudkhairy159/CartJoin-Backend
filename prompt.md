# Implement `050-order` (Order Module — From-Scratch IMPLEMENT)

## Goal

Implement the already-issued Order **IMPLEMENT** spec at `specs/050-order/`
using GitHub Spec Kit, then sync `documentation/modules/order.md` and
`specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the work.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #673–#705, 33 tasks / 7 requirement groups,
backlog row for Order / `050-order`).

Unlike recent Tier-6 **AUDIT** runs (`047`–`049`), this is a **from-scratch
IMPLEMENT**. `Modules/Order/` is genuinely scaffold-only: migrations + Eloquent
models + filters exist; one stub `User/OrderController` returns views; Admin /
Tenant / Vendor route files are empty; there are **zero** Contracts, Services,
Repositories, Enums, ACL configs, Form Requests, API Resources, or tests.
Build the full stack per `tasks.md` — do **not** invent a per-vendor sub-order
schema the Clarifications already rejected.

**Before any code:** set `.specify/feature.json` to
`{"feature_directory":"specs/050-order"}` (it currently still points at
`049-inventory-audit`). Confirm branch `050-order` (or create it from a clean
`master`) and that the working tree is otherwise clean aside from this
`prompt.md`.

**Read §Clarifications, §Hard overrides, §Spec traps, and §Inventory contract
before writing any code.** Clarifications and hard overrides supersede stale
paragraphs in `spec.md` Outcome / `documentation/modules/order.md`.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You **must still write** the
   test files in `tasks.md` (T013, T016, T019, T021, T023, T029) — but **do not
   execute them**. Quickstart scenarios and every "STOP and VALIDATE" checkpoint
   become code walkthroughs, not test runs. Compensate by re-reading every
   assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders. You **may write** the additive migration file
   for `idempotency_key` (T005) — writing the file is in scope; running it is
   not.
3. **NEVER implement repository interfaces.** No `*RepositoryInterface`
   contracts, no repository-interface bindings, no services type-hinting
   repository interfaces. Inject concrete `OrderRepository` /
   `OrderItemRepository` (extending `CustomBaseRepository`) into services.
   Service interfaces (`CheckoutServiceInterface`, `OrderServiceInterface`) and
   the consumer-owned `PaymentInitiatorInterface` **are** required.
4. **Install no packages.** `composer.json` / `composer.lock` untouched.
5. **Do not commit `prompt.md`.** It is the instruction file for this session —
   leave it out of every commit.
6. **Do not expand scope into `051`–`053` or other modules' business logic.**
   Do not implement Payment gateways, Refund, OrderReturn, Commission listeners,
   Wallet debit, or GiftCard/Loyalty redeem. Order owns:
   - the consumer-owned `PaymentInitiatorInterface` + lazy resolve / degrade
   - `confirmOrder()` / `failOrder()` **stubs** for `051-payment` to call later
   - graceful Coupon degrade (Coupon is still unimplemented) via the same
     `FeatureUnavailableException` pattern Cart uses
7. **No denormalized `vendor_id` on `order_items` / no Order-owned sub-order
   status.** Clarifications (2026-07-10) win over the stale Outcome paragraph
   in `spec.md` that still says "via a new denormalized `vendor_id` column".
   Vendor ownership = join
   `order_items.variant_id → product_variants → products.vendor_id` (+
   `tenant_id`). Aggregate `shipping_status` from Shipping's existing
   per-vendor `shipments` when needed — do not invent Order-side sub-status.
8. **Keep existing MySQL `enum()` status columns + string-backed PHP enums**
   for `OrderStatus` / `PaymentStatus` / `ShippingStatus` (as `tasks.md` T003
   specifies). Do **not** rewrite `create_orders_table` (or related) migrations
   to `unsignedTinyInteger` in this session — that hygiene is a deliberate
   follow-up, not part of #673–#705. New columns this session: only nullable
   `idempotency_key` varchar + `unique(['tenant_id', 'idempotency_key'])`.
9. **`TenantVendorStatus::APPROVED` is the int-backed enum value `2`**, never
   the string `'approved'`. Mirror `047-shipping-audit` /
   `049-inventory-audit`.
10. **Mount `ResolveVendorTenantMiddleware`** on Order's `api/vendor` route
    group (sibling pattern: Shipping, Inventory, Brand, Product, Pricing, …).
    Vendor controllers read middleware-merged `tenant_id` lazily per action —
    do not invent a second resolution path and do not edit
    `Modules/Vendor`.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Especially Principle I (tenant isolation, **404 not 403**), II
   (Module-First / contracts), III (convention — enum helper set, money via
   `bcmath` + `DECIMAL`), IV (guards + ACL; vendor dual-scope + approved
   link), V (one additive migration with working `down()`), VII (tests
   written from day one, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/050-order/spec.md` (**Clarifications section is authoritative**)
   - `specs/050-order/plan.md`
   - `specs/050-order/research.md`
   - `specs/050-order/data-model.md`
   - `specs/050-order/contracts/api-contracts.md`
   - `specs/050-order/tasks.md` (execution order)
   - `specs/050-order/quickstart.md`
   - `specs/050-order/checklists/requirements.md` (already fully `[x]` —
     confirm, don't re-derive)
5. Module / platform docs:
   - `documentation/modules/order.md` (stale "Scaffolded" banner — T032)
   - `documentation/business-rules.md` (order lifecycle excerpts)
   - `documentation/api-reference.md` (only if Order routes need syncing)
   - `documentation/multitenancy.md`
6. Live precedents in the repo (reuse — do not reinvent):
   - **`Modules/Cart/`** — `CartService` / `FeatureUnavailableException` lazy
     coupon+shipping ports; `lockForUpdate()` get-or-create race shape to
     mirror for idempotent checkout lookup; server-authoritative totals /
     `bcmath`.
   - **`Modules/Inventory/`** — `InventoryServiceInterface::reserve()` /
     `confirmReservation()` / `releaseReservation()` (see §Inventory contract
     below — recent hardening matters).
   - **`Modules/Shipping/`** — `ShippingCalculatorServiceInterface`; Vendor
     `ShipmentController` + `ShipmentService::ensureVendorOwnsOrderItems()` /
     `ensureVendorApproved()`; `ResolveVendorTenantMiddleware` mount in
     `RouteServiceProvider`.
   - **`Modules/Settings/` or a recent IMPLEMENT module** — ACL merge in
     `ServiceProvider::registerConfig()`, Form Request
     `failedValidation()` → `HttpResponseException` envelope, per-surface
     Resources under `resources/{Admin,Tenant,Vendor,User}/…`.
   - Completed backlog rows (`047`–`049`) for note / deviation shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior.

## Spec traps (facts that are wrong or stale — do not follow blindly)

| Trap | Truth |
|---|---|
| `spec.md` Outcome still says vendor visibility via a **new denormalized `vendor_id` column** | Clarifications: **no new column** — join through product ownership (REQ-050-004 / T017) |
| Doc Business Feature Brief describes per-vendor **sub-orders** / `partially_shipped` parent status | No schema supports it; Shipping already owns per-vendor fulfillment via `shipments.vendor_id` |
| Doc / migration use MySQL `enum(...)` strings | Keep them this session; PHP enums are **string-backed** to match (T003). Do not "fix" to tinyint mid-flight |
| Coupon is listed as a hard checkout dependency | Coupon (042) is **not implemented**; resolve lazily and degrade with `FeatureUnavailableException` like Cart |
| Payment is required for checkout to succeed | Payment (051) does not exist; bind nothing yet; catch missing `PaymentInitiatorInterface` and leave order `pending` / `payment_status=pending` |
| `tasks.md` T033 says set backlog to `issued` | Already `issued`. After implementation, update the row to reflect **implemented** work (and note deviations) — do not re-issue |
| `.specify/feature.json` points at `049-inventory-audit` | Switch to `specs/050-order` at session start |
| Vendor cancel past `processing` | **Forbidden** — Tenant Admin only (Clarifications). Vendor may advance fulfillment forward only |

## Inventory contract (consumer must honor — post-`049` hardening)

`Modules/Inventory` reservation engine was hardened after the Order spec was
written. Checkout / cancel / confirm stubs **must** account for:

1. **`reserve()` is idempotent** on the referenceable. Same
   `(referenceable_type, referenceable_id, variant_id)` ACTIVE reservation is
   returned on retry — safe for checkout retry; do not assume a second call
   creates a second reservation.
2. **`confirmReservation()` / `releaseReservation()` throw
   `ReservationNotActiveException`** when the reservation is in the wrong
   terminal state (confirm after release; release after confirm). Catch and
   fail explicitly in Order flows — **never** treat confirm/release as
   fire-and-forget silent no-ops.
3. Movement quantities are **signed** via `InventoryMovementType::sign()` —
   Order does not write movements directly; just do not reintroduce unsigned
   assumptions in comments/tests.
4. Call `reserve()` **inside the same DB transaction** as order snapshot
   creation (T011). Any failure aborts the whole checkout with **no** order
   row and **no** partial reservation left behind (transaction rollback).

## Requirement map → tasks

| REQ | Intent | Primary tasks |
|---|---|---|
| REQ-050-001 | Atomic 8-step checkout; server recalculates totals; never trust client money fields | T007–T013 |
| REQ-050-002 | Caller `Idempotency-Key` / `idempotency_key`; unique per tenant; replay returns same order | T005–T006, T013 |
| REQ-050-003 | Documented status graph + history row every transition; actor restriction on cancel | T014–T016 |
| REQ-050-004 | Vendor dual-scope via join; cross-vendor/tenant → **404** | T017–T019 |
| REQ-050-005 | Vendor PII = name + shipping address only (no `email`/`phone` keys) | T020–T021 |
| REQ-050-006 | Financial snapshot immutable after create | T022–T023 |
| REQ-050-007 | Four surfaces + ACL (`acl` / `tenant_acl` / `vendor_acl`) | T024–T029 |

Execute `tasks.md` phases in order:

1. **Phase 1 Setup** — T001–T004 (branch, `phpunit.xml` suite entry, enums + casts)
2. **Phase 2 US2** — T005–T006 (idempotency migration **file** + fillable)
3. **Phase 3 US1** — T007–T013 (contracts, exceptions, repos, `CheckoutService`, tests written)
4. **Phase 4 US3** — T014–T016 (`OrderService` state machine + domain events + tests)
5. **Phase 5–6 US4/US5** — T017–T021 (vendor scoping + redacted resources)
6. **Phase 7 US6** — T022–T023 (immutability verification)
7. **Phase 8 US7** — T024–T029 (ACL, provider bindings, four controllers/routes/requests/resources)
8. **Phase 9 Polish** — T030 Pint; T031 quickstart as walkthrough; T032 doc banner + Clarifications in Brief; update backlog (T033 reinterpreted — see traps)

Mark each task `[X]` in `specs/050-order/tasks.md` as you finish it.

## Architecture checklist (must match)

- Flow: `Controller → ServiceInterface → Service → concrete Repository → Model`
- Controllers use `ApiResponseTrait`; never touch repositories/models directly
- Every Form Request overrides `failedValidation()` to the project 422 envelope
- Money: `DECIMAL` + `bcmath` — never floats
- `tenant_id` from resolved context only — never request body
- Cross-tenant / cross-vendor resource access → **404**
- Route prefixes: `api/{admin,tenant,vendor,user}/v1/...`; names
  `<surface>-api.orders.<action>` (and checkout route name per contracts)
- Bind `CheckoutServiceInterface` / `OrderServiceInterface` in
  `OrderServiceProvider`; **do not** bind `PaymentInitiatorInterface` to a
  real implementation yet (051 owns that)
- Register `Modules/Order/tests` in `phpunit.xml` (T002)
- Domain events per doc table: `OrderPlaced`, `OrderConfirmed`,
  `OrderStatusChanged`, `OrderCancelled`, `OrderDelivered` — cancellation
  releases inventory (and coupon when available)

## Checkout orchestration (T010–T012) — required shape

Inside one `DB::transaction()` (after idempotency `lockForUpdate()` hit-or-miss):

1. `validateCart()` via `CartServiceInterface`
2. `validateAddresses()`
3. `selectShippingMethod()` via `ShippingCalculatorServiceInterface` (or the
   Shipping contract `research.md` / plan names — verify live FQCN)
4. `calculateTotals()` server-side — discard client totals
5. `InventoryServiceInterface::reserve()` per line (same transaction)
6. Create immutable `Order` + `OrderItem` + `OrderAddress` snapshots; store
   `idempotency_key`; status `pending`
7. Lazy `app(PaymentInitiatorInterface::class)->initiate($order)` — on
   `BindingResolutionException` → wrap/rethrow as
   `FeatureUnavailableException` (reuse Cart's exception class) and **keep**
   the order `pending` / `payment_status=pending` (do not roll back the order
   solely because Payment is unbound)
8. `confirmOrder()` / `failOrder()` exist as callable stubs for 051 (payment
   webhook path) — wire inventory confirm/release + status transitions
   carefully against the Inventory contract above

## Stop conditions (ask the human — do not guess)

- Working tree has unrelated dirty files beyond `prompt.md` / intentional
  Order work and you cannot isolate the branch cleanly
- A live dependency FQCN in Cart / Inventory / Shipping does not match what
  the spec names and the correct substitute is ambiguous
- You believe the MySQL `enum` → tinyint conversion **must** happen in this
  same PR for a blocker reason (otherwise defer)
- Any task would require editing `Modules/{Payment,Refund,OrderReturn,Coupon,Vendor}`
  business logic (consume only)
- Checklist `requirements.md` somehow shows incomplete items (it should be
  all `[x]`; if not, stop and report)

## Done criteria

- All T001–T032 complete (T033 = backlog note updated for implementation, not
  re-`issued`); tasks.md boxes checked
- `Modules/Order` has working Checkout + Order services, four guard surfaces,
  ACL, vendor join-scoping, PII-redacted Vendor resources, idempotency
  migration **file**, enums, events, and written (unrun) feature tests
- `documentation/modules/order.md` no longer claims "Scaffolded — stubs";
  Open Decisions replaced by the three Clarifications answers
- `specs/SPEC-KIT-BACKLOG.md` Order row updated with what shipped + any
  recorded deviations (string enums retained; Payment/Coupon lazy; no
  `vendor_id` column)
- `prompt.md` uncommitted
- No test runs, no migrate runs, no composer changes

## Suggested first actions

1. Update `.specify/feature.json` → `specs/050-order`
2. `git status` / confirm or create branch `050-order`
3. Read Clarifications + `research.md` + Inventory `reserve`/`confirm`/`release` signatures
4. Execute T001→T004, then proceed phase-by-phase per `tasks.md`
