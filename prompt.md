# Implement `052-refund` (Refund Module — From-Scratch IMPLEMENT + Amendment)

## Goal

Implement the issued Refund **IMPLEMENT** spec at `specs/052-refund/` using
GitHub Spec Kit, then sync `documentation/modules/refund.md` and
`specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the work.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`, or
`/speckit.tasks`. `/speckit.taskstoissues` is pending a **re-run scoped to
T031+** (Phase 9 was appended after issues #741–#770 were cut) — that re-run is
a human decision, not part of this session.

`Modules/Refund/` is the barest scaffold in the rollout: the four migrations
(`refunds`, `refund_items`, `refund_events`, `refund_status_history`) exist,
plus `RefundServiceProvider` / `RouteServiceProvider` / `EventServiceProvider`,
one stub `User/RefundController.php`, and four **empty** route files. There are
**zero** models, enums, filters, contracts, services, repositories, requests,
resources, ACL configs, or tests. Build the full stack per `tasks.md`.

**Before any code:** set `.specify/feature.json` to
`{"feature_directory":"specs/052-refund"}` (it currently points at
`specs/051-payment`). Confirm branch `052-refund` — create it from a clean
`master` (the tree is currently clean at `08cb3e3`). Everything except this
`prompt.md` must stay out of the branch's initial diff.

**Read §Clarifications, §Hard overrides, §Spec traps, §Payment contract, and
§The tax/line-total blocker before writing any code.** Clarifications and hard
overrides supersede stale paragraphs in `spec.md`, `data-model.md`,
`contracts/api-contracts.md`, and `documentation/modules/refund.md`.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** No `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file variant. A failing or missing
   test run is not a merge blocker. You **must still write** every test file in
   `tasks.md` (T009, T012, T015, T018, T021, T026, T050–T058) — but **do not
   execute them**. Quickstart scenarios and every "STOP and VALIDATE"
   checkpoint become code walkthroughs, not test runs. Compensate by
   re-reading every assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders. You **may write** the four migration files
   (T031–T034); writing them is in scope, running them is not.
3. **NEVER implement repository interfaces.** No `RefundRepositoryInterface`,
   no repository-interface bindings, no service type-hinting a repository
   interface. Inject the concrete `RefundRepository` (extending
   `CustomBaseRepository`) into `RefundService`. `RefundServiceInterface` **is**
   required. *(Note: `051-payment` shipped `PaymentRepositoryInterface` et al.,
   contradicting this convention. Do **not** "fix" Payment, and do not copy that
   pattern here — `tasks.md` T007 specifies a concrete repository.)*
4. **Install no packages.** `composer.json` / `composer.lock` untouched.
5. **Do not commit `prompt.md`.** It is the instruction file for this session.
6. **Do not expand scope into other modules**, with exactly three
   explicitly-authorized exceptions, each additive and minimal:
   - **T014** — routing `refund.*` webhook events inside
     `Modules/Payment`'s existing pipeline (see §Payment contract for the
     required shape). Resolve `RefundServiceInterface` **lazily** so Payment
     never hard-depends on Refund.
   - **T034** — a migration in `Modules/Refund/Database/migrations/` that adds
     columns to `orders` / `order_items`. The spec assigns ownership here
     deliberately; `Modules/Order`'s own migrations are **not** reopened.
   - Adding the `refunds.settle` / `refunds.*` keys to the tenant permission
     seeder (T045).

   Everything else in `Modules/{Payment,Order,Cart,Inventory,Vendor}` is
   **consume-only**. Do not implement `Wallet`, `Commission`, `OrderReturn`, or
   `AuditLog` — they are lazy ports that must degrade (REQ-052-005).
7. **Vendor ownership joins through `order_items.product_id`, NOT
   `variant_id`.** `spec.md` § Tenant Isolation Rules and T016 both still
   describe `refund_items.order_item_id → order_items.variant_id →
   product_variants.product_id → products.vendor_id`. That path is **stale**.
   `Modules/Order` was audited on 2026-08-03 and unified on
   `order_items.product_id → products.vendor_id` (via `OrderItem::product()`),
   because `variant_id` is a nullable soft reference and the two hops can
   disagree once a variant row is deleted. Refund **must** use the same hop as
   Order, or vendor scoping diverges between two modules describing the same
   ownership — the exact class of bug that audit fixed.
8. **Keep the MySQL `enum()` status column + a string-backed PHP enum** for
   `RefundStatus`. Do not convert to `unsignedTinyInteger`. When extending the
   enum (T031), guard by driver:
   ```php
   if (in_array(DB::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
       DB::statement("ALTER TABLE refunds MODIFY COLUMN status ENUM(...) NOT NULL DEFAULT 'pending'");
   }
   ```
9. **No partial indexes. Ever.** Do not write
   `CREATE UNIQUE INDEX ... WHERE ...` — that is PostgreSQL/SQLite syntax and
   **fails on MySQL**. `051-payment` shipped exactly this bug: it passed CI
   (SQLite test env) and would have broken the production migration. It was
   fixed on 2026-08-03. Plain `unique()` / `index()` only. Remember every
   migration needs a working `down()` that first normalizes rows which would
   violate the tightened schema.
10. **`TenantVendorStatus::APPROVED` is the int-backed enum value `2`**, never
    the string `'approved'`.
11. **Mount `ResolveVendorTenantMiddleware`** on Refund's `api/vendor` route
    group in `RouteServiceProvider::mapVendorApiRoutes()` (sibling pattern:
    Order, Shipping, Inventory, Pricing). Vendor controllers read the
    middleware-merged `tenant_id` lazily per action. Derive vendor identity
    from `auth('vendor-api')->user()->vendor_id` — **never** `auth()->id()`,
    which returns the `VendorAdmin` PK and was a live cross-vendor data leak in
    Order until 2026-08-03.
12. **Money is `bcmath` + `DECIMAL(12,2)` only.** No floats, no `round()`, no
    `number_format()` in any allocation, headroom, or split path.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — supersedes every other doc. Especially
   Principle I (tenant isolation, **404 not 403**), II (Module-First /
   contracts), III (enum helper set, money via `bcmath` + `DECIMAL`), IV
   (guards + ACL; vendor dual-scope + approved link), V (additive migrations
   with working `down()`), VII (tests written from day one, not run here).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack, in order:
   - `specs/052-refund/spec.md` (**Revision History + Clarifications are
     authoritative**; the 2026-08-03 amendment fixes a blocking defect)
   - `specs/052-refund/plan.md`
   - `specs/052-refund/research.md` (4 decisions: concurrency safety, lazy-port
     shape, **webhook reuse vs. new endpoint**, test scope)
   - `specs/052-refund/data-model.md` (**amended** — its original "No new
     migrations" claim is void; four are listed)
   - `specs/052-refund/contracts/api-contracts.md`
   - `specs/052-refund/tasks.md` (execution order; Phase 9 = the amendment)
   - `specs/052-refund/quickstart.md`
   - `specs/052-refund/checklists/requirements.md` (verified all 16 `[x]` —
     confirm, don't re-derive)
5. Module / platform docs:
   - `documentation/modules/refund.md` (stale "Scaffolded" banner — T029)
   - `documentation/modules/payment.md` (§ Gateway Capability Matrix — the
     `manual` vs `online` split this module branches on)
   - `documentation/modules/invoice.md` § Forward-Compatible Hooks (why
     `refund_items.tax_amount` cannot be deferred)
   - `documentation/database.md`, `documentation/business-rules.md`,
     `documentation/multitenancy.md`
6. Live precedents in the repo (reuse — do not reinvent):
   - **`Modules/Payment/`** — `GatewayCapabilities` / `GatewayKind`,
     `PaymentGatewayInterface::refund()`, `RefundResult`,
     `PaymentService::handleWebhook()` and `ProcessPaymentWebhookJob`. This is
     the module you consume; read it before writing anything.
   - **`Modules/Order/`** — `CheckoutService` (`bcmath` totals, `DB::transaction`
     + `lockForUpdate()` shape), `OrderService` declarative transition table +
     `RefundStatusHistory`-equivalent history writes, `OrderFilter::vendorId()`
     and `Vendor/OrderController` for the **correct** vendor dual-scope shape.
   - **`Modules/Cart/`** — `FeatureUnavailableException` lazy-port pattern
     (REQ-052-005 reuses this class, does not define a new one).
   - **`Modules/Inventory/`** — `lockForUpdate()` concurrency precedent.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior.

## Spec traps (facts that are wrong or stale — do not follow blindly)

| Trap | Truth |
|---|---|
| `spec.md` § Tenant Isolation + T016 join via `order_items.variant_id → product_variants → products.vendor_id` | **Stale.** Use `order_items.product_id → products.vendor_id` — Order unified on this 2026-08-03 (hard override #7) |
| `data-model.md` originally said "No new migrations" | Void — **four** migrations (T031–T034); the amendment header says so |
| Doc/spec write the gateway contract as `refund(string $providerTransactionId, int $amountCents, string $idempotencyKey)` | Live signature is `refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult` — the gateway row is required because credentials are **per tenant** |
| `documentation/modules/payment.md` writes `verifyWebhookSignature(Request $request)` | Live signature takes the `PaymentGateway` first — same per-tenant reason |
| `tasks.md` Phase 9 ordering says T041 is "blocked on `051:T041`–`051:T044` (the `capabilities()` contract)" | **Unblocked.** `GatewayCapabilities`, `GatewayKind`, and `capabilities()` on all four drivers are implemented and merged (`d3517fb`, `ec93c94`). Verify, then proceed |
| `spec.md` says COD is `051`'s *only* driver | Stale framing. `051` shipped four drivers: `cod`, `bank_transfer` (both `kind: manual`), `paymob` (`online`), `system_credit` (system-only). The manual/online split is real and live |
| `refunds` migration has no `currency_id` in `data-model.md`'s entity table | The **live migration does**: `currency_id` is `NOT NULL` with an FK to `currencies` (`restrict`). Every `Refund` row you create must populate it from the order/payment or the insert fails |
| `data-model.md` omits `refunds.provider_refund_id` / `refunds.reason` | Both exist in the live migration — use `provider_refund_id` for the gateway reference rather than adding a column |
| `tasks.md` T003 lists `RefundStatus` cases as `Pending, Succeeded, Failed` | T035 adds `ManualPending`. Define **all four** in one pass — do not ship a 3-case enum then widen it |
| `tasks.md` T030 says set the backlog row to `issued` | Already `issued`. After implementation, update the row to reflect **implemented** work + deviations — do not re-issue |
| `tasks.md` T059 says re-run the Postman builders | **Do not run Postman regeneration** unless the human asks. Note it as pending in the backlog instead |
| `.specify/feature.json` points at `specs/051-payment` | Switch to `specs/052-refund` at session start |
| `SPEC-KIT-BACKLOG.md` shows `051-payment` as `issued` | Its code **is** implemented and merged (and audited/hardened 2026-08-03). The row is stale. Do not treat Payment as unbuilt; do not fix the row in this session unless trivially adjacent |

## The tax / line-total blocker (resolve BEFORE writing the allocation engine)

REQ-052-006 step 1 defines the per-line refundable balance as
`order_items.line_total − order_items.refunded_amount`, and REQ-052-007 needs
each line's "own effective tax ratio". **Both assumptions need verification
against live code first**, because what was found on 2026-08-04 does not
obviously support either:

- `Modules/Cart/App/Services/CartService.php` (~line 165-180) writes
  `line_total = $quote->subtotal->amount` — the **whole-line**, and it records
  `$lineDiscount` and `$lineTax` as **separate** values, so `line_total` appears
  to be **pre-discount and tax-exclusive**.
- The same block writes `tax_amount = $unitTax` — i.e. `$lineTax / $qty`, a
  **per-unit** value.
- `Modules/Order/App/Services/CheckoutService.php` copies both straight through
  into `order_items` (`'tax_amount' => $item->tax_amount`,
  `'line_total' => $item->line_total`).
- `CheckoutService::calculateTotals()` computes
  `grand_total = (subtotal − discount) + tax + shipping`, confirming tax is
  **added on top**, not embedded in `line_total`.

If that reading holds, then:
- `line_total` is **not** what the customer paid for the line
  (`paid ≈ line_total − line_discount + line_tax`), so refunding `line_total`
  over-refunds the discount and under-refunds the tax; and
- a naive `tax_amount / line_total` ratio is wrong by a factor of `quantity`,
  since one is per-unit and the other per-line.

**Do this before T036:** trace `PriceQuote`/`PriceContext` in `Modules/Pricing`
to confirm whether `quote->subtotal` is pre- or post-discount, and confirm the
per-unit vs per-line reading of `order_items.tax_amount`. Then **stop and report
to the human** with the finding and a proposed refundable-balance formula. Do
not silently pick an interpretation — every downstream number (headroom,
allocation, split, `orders.refunded_total`, credit notes) inherits the error,
and REQ-052-007 exists precisely because the tax ratio is unreconstructable
after the fact.

If the reading is confirmed, `CheckoutService::calculateTotals()` summing a
per-unit `tax_amount` into `tax_total` without multiplying by quantity is an
**Order-side bug that under-charges tax on any line with qty > 1**. Report it;
do **not** fix it in this session (hard override #6).

## Payment contract (consumer must honor — post-audit reality)

`Modules/Payment` was implemented, then audited and hardened on 2026-08-03.
Read the live code, not the doc, for all of this:

1. **Branch on `capabilities()->kind`, never a provider string** (REQ-052-002,
   T041). Resolve the driver via the container binding
   `payment-gateway.{$provider->value}`.
2. **`Payment::$provider` and `Payment::$status` are cast to backed enums.**
   Do not call `PaymentGatewayProvider::from($payment->provider)` and do not
   `(string)` cast them — both are `TypeError`s. This was a live bug in Payment
   until 2026-08-03; do not reintroduce the pattern.
3. **Manual drivers already return the right shape.** `CodGateway::refund()`
   and `BankTransferGateway::refund()` return
   `RefundResult(successful: true, providerRefundReference: null, status: 'manual_pending')`
   without contacting anything. Your manual branch should not call `refund()`
   at all (T042 — "no gateway call"), but the driver agreeing with you is a
   useful invariant to assert in a test.
4. **`SystemCreditGateway::refund()` returns `status: 'refunded'`** — but a
   `system_credit` payment is always `0.00`, so REQ-052-006's headroom yields
   `0.00` and the request must be rejected **before** dispatch (T057). Never
   let a zero-total order reach a driver call.
5. **Webhook reuse (T014).** Payment owns the only signature-verified ingress;
   Refund adds **no** webhook route. The live pipeline is
   `PaymentWebhookController → PaymentService::handleWebhook(string $provider, Request $request): bool`
   → normalize → resolve payment → verify signature against **that tenant's**
   encrypted gateway config → write `payment_events` → dispatch
   `ProcessPaymentWebhookJob` → `PaymentService::processWebhookEvent()` →
   `processWebhookStatus()`, which is a `match($status)` over
   `succeeded|failed|refunded|cancelled`.
   Your integration point is that `match`: a `refund.*` event must route to
   `RefundServiceInterface::markSucceeded()`/`markFailed()`. Resolve the
   interface **lazily** and swallow a `BindingResolutionException` into the
   existing degrade path so Payment still works with Refund absent. Do not
   duplicate signature verification, idempotency, or event recording — all
   three already exist and are keyed `"{provider}:{provider_event_id}"`.
6. **`payments.refunded_amount` / `refunded_at` already exist** (added by
   `051`) and `PaymentStatus` already has `REFUNDED` / `PARTIAL_REFUND`.
   `PaymentService::transitionToRefunded()` currently derives full-vs-partial
   from a webhook amount. T039's `syncCaches()` is the authority that recomputes
   these from the ledger — make sure the two cannot fight each other, and say
   in a comment which one wins.
7. **Never mark a derived status by hand** (REQ-052-006 step 5). `payments.status`
   and `orders.payment_status` are recomputed from `refunds` + `refund_items`.

## Requirement map → tasks

| REQ | Intent | Primary tasks |
|---|---|---|
| REQ-052-001 | Headroom validation; in-flight (`pending` + `manual_pending`) refunds reserve their amount | T006–T009, T037 |
| REQ-052-002 | Kind-aware execution: online → webhook-only; manual → `manual_pending` + `settle()` | T010–T012, T041–T046 |
| REQ-052-003 | Vendor read-only visibility via join; cross-vendor/tenant → **404** | T016–T018 |
| REQ-052-004 | Every transition writes `RefundStatusHistory` before any downstream effect | T013–T015 |
| REQ-052-005 | Wallet/Commission/restock lazy ports; `method: wallet` passes validation, fails at service | T019–T021 |
| REQ-052-006 | Oldest-payment-first allocation under `lockForUpdate()`; cache sync | T036–T039 |
| REQ-052-007 | Per-line net/tax split; **last line absorbs the remainder** | T033, T040 |
| REQ-052-008 | `preview()` reusing the same code path as `initiate()` | T047–T048 |
| REQ-052-009 | Non-atomic dispatch + `Log::critical` reconciliation incident | T049 |

Execution order — **do not follow `tasks.md`'s Phase 1→8 order literally**;
Phase 9 rewrites requirements those phases implement. Use this merged order:

1. **Setup** — T001–T002 (branch, `phpunit.xml` suite entry: `Modules/Refund/tests`)
2. **Enum + models + filter** — T003+T035 (all four `RefundStatus` cases at
   once), T004, T005, plus T046's `status` filter
3. **Schema** — T031–T034 (four migration files; see hard overrides #8/#9)
4. **Resolve the tax/line-total blocker** — see that section; **stop and report**
5. **Contracts + repository** — T006, T007
6. **Allocation engine** — T036 → T037 → T038 → T040 → T039 (nothing that
   dispatches may be written before these)
7. **Execution** — T008, T010, T041, T042, T049 (transaction boundary closes
   *before* the external call)
8. **Manual settlement** — T043, T044, T045 (**highest priority in Phase 9**:
   it is what makes a COD refund completable at all)
9. **Transitions + webhook wiring** — T011, T013, T014
10. **Preview** — T047, T048 (after step 6; must reuse it, not duplicate it)
11. **Vendor visibility** — T016–T017
12. **Degradation + surfaces** — T019, T020, T022–T025
13. **Tests written (never run)** — T009, T012, T015, T018, T021, T026,
    T050–T058. **T050 is the acceptance gate for the whole amendment**
14. **Polish** — T027 Pint; T028 quickstart as walkthrough; T029 doc banner +
    dependency reality; T060 enum value-set verification; backlog update
    (T030 reinterpreted); T059 deferred, not run

Mark each task `[X]` in `specs/052-refund/tasks.md` as you finish it.

## Architecture checklist (must match)

- Flow: `Controller → RefundServiceInterface → RefundService → concrete RefundRepository → Model`
- Controllers use `ApiResponseTrait`; never touch repositories/models directly
- Every Form Request extends `BaseFormRequest` (which already centralizes
  `failedValidation()` → the 422 envelope) — do not re-implement it per class
- Money: `DECIMAL(12,2)` + `bcmath`; comparisons via `bccomp`
- `tenant_id` from resolved context only — never the request body, never an
  unvalidated `X-Tenant-ID` on an admin/tenant surface
- Cross-tenant / cross-vendor access → **404**
- Route prefixes `api/{admin,tenant,vendor,user}/v1/...`; names
  `<surface>-api.refunds.<action>`
- **Every route group carries its guard**: `auth:tenant-api` etc. on the group
  *and* per-action `tenantPermission:` in the controller constructor. Payment
  shipped a tenant route file with **no auth middleware at all** (fixed
  2026-08-03) — do not repeat it
- Return `RefundResource` / `RefundCollection`, never raw models or paginators
- Bind `RefundServiceInterface` in `RefundServiceProvider::register()`; merge
  `acl` / `tenant_acl` / `vendor_acl` in `registerConfig()`
- Register `Modules/Refund/tests` in `phpunit.xml` (T002) — suites are not
  auto-discovered
- New lang keys go in **both** `lang/en/app.php` and `lang/ar/app.php`

## Allocation orchestration (T036–T040, T049) — required shape

```
preview(order, lines)            initiate(order, lines, amount, actor)
        └──────────────┬─────────────────┘
                       ▼
        DB::transaction(function () {
          1. refundableBalanceForLines()   line balance, bcmath, drop zero-balance
                                           reject over-request BEFORE any write
          2. SELECT payments WHERE status IN (paid, partial_refund)
               ORDER BY id  ->lockForUpdate()      <-- REQ-052-001's real guarantee
          3. availableHeadroom(payment)     amount − SUM(refunds.amount
                                              WHERE status IN (pending,
                                              manual_pending, succeeded))
          4. allocate() oldest-first        min(headroom, remaining)
                                            one Refund header PER PAYMENT LEG
          5. splitAllocationAcrossLines()   net + tax per line, LAST LINE
                                            absorbs the rounding remainder
          6. syncCaches()                   recompute derived statuses
        });                                 <-- transaction CLOSES HERE
                       ▼
        process() per leg, OUTSIDE the transaction:
          manual  -> already committed manual_pending; nothing to call
          online  -> PaymentGatewayInterface::refund(...); status stays pending
                     until a signature-verified webhook says otherwise
                       ▼
        cascade failure after a successful dispatch
          -> Log::critical(refund id, payment id, gateway reference)
          -> NEVER delete or reverse the refund row
```

`preview()` runs steps 1–4 and returns; it performs **no writes** and retains
**no locks**. It must call the same methods `initiate()` calls, so a preview and
the refund that follows it cannot disagree (REQ-052-008) — `053-order-return`
composes this rather than recomputing.

## Stop conditions (ask the human — do not guess)

- **The tax/line-total question above** — this is the expected stop; report the
  finding and the proposed formula before writing T036
- Working tree has unrelated dirty files beyond `prompt.md` and you cannot
  isolate the branch cleanly
- A live FQCN in `Modules/Payment` / `Order` / `Cart` does not match what the
  spec names and the correct substitute is ambiguous
- Wiring T014 would require more than an additive, lazily-resolved branch in
  Payment's webhook pipeline
- `refunds.currency_id` cannot be sourced unambiguously for a given leg
- Any task would require implementing `Wallet`, `Commission`, `OrderReturn`, or
  `AuditLog` business logic (consume/degrade only)
- `checklists/requirements.md` shows incomplete items (verified all 16 `[x]` on
  2026-08-04; if not, stop and report)

## Done criteria

- T001–T058 complete; T059 deferred (Postman), T060 verified; `tasks.md` boxes
  checked; T030 reinterpreted as a backlog note, not a re-issue
- `Modules/Refund` has: `RefundStatus` (4 cases), four models + filter,
  `RefundServiceInterface` + `RefundService` (preview/initiate/process/settle/
  markSucceeded/markFailed/validateAmount), concrete `RefundRepository` with
  `whereOwnedByVendor()`, four migration files, ACL configs across three
  surfaces, four controllers + routes + requests + resources, and written
  (unrun) feature tests
- **A COD refund can reach `succeeded`** via `manual_pending` → `settle()` with
  no webhook and no gateway call (T050) — the regression test for the blocking
  defect this amendment exists to fix
- `SUM(refund_items.amount + tax_amount) = refunds.amount` exactly, proven by a
  test using an amount that does not divide evenly across three lines
- Payment's webhook job routes `refund.*` events into Refund without Payment
  gaining a hard dependency on it
- `documentation/modules/refund.md` no longer claims "Scaffolded"; its
  dependency list notes `Wallet`/`Commission`/`AuditLog`/`OrderReturn` are lazy
  ports; `refunds.status` value set agrees across `refund.md`, `database.md`,
  and `data-model.md`
- `specs/SPEC-KIT-BACKLOG.md` Refund row updated with what shipped + deviations
  (product_id join not variant_id; no repository interface; Postman pending;
  `/speckit.taskstoissues` still pending for T031+)
- `prompt.md` uncommitted
- No test runs, no migrate runs, no Postman regeneration, no composer changes

## Suggested first actions

1. Update `.specify/feature.json` → `specs/052-refund`
2. `git status`; create branch `052-refund` from clean `master`
3. Read `Modules/Payment`'s `GatewayCapabilities`, `PaymentGatewayInterface`,
   `PaymentService::handleWebhook()`/`processWebhookStatus()`, and
   `ProcessPaymentWebhookJob` — the contract you consume
4. Read `Modules/Order`'s `OrderFilter::vendorId()` + `Vendor/OrderController`
   for the correct vendor dual-scope shape
5. Trace the tax/line-total question, then **stop and report**
6. Execute T001–T002, then proceed in the merged order above
