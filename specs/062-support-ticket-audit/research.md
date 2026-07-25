# Research: SupportTicket Module Audit

## R1 — Confirming the `tenant_id = NULL` defect

**Decision**: Treat this as a confirmed, Critical, business-blocking defect.

**Evidence**: `User\SupportTicketController::store()` calls
`$this->supportTicketService->createOne($request->validated())`.
`StoreSupportTicketRequest::rules()` only validates `subject`, `description`,
`priority`, `image` — no `tenant_id`. `SupportTicketService::createOne()`
injects `creator_type`/`creator_id` but has no line setting `data['tenant_id']`
anywhere. `Tenant\SupportTicketController::indexFilters()` force-merges
`['tenantId' => $this->resolvedTenantId()]` into every list query, and
`requireTenantOwnership()` throws (mapped to 404) unless
`(int) $ticket->tenant_id === $this->resolvedTenantId()`. Since
`resolvedTenantId()` always returns a real, non-null tenant id for an
authenticated Tenant Admin, and every customer ticket's `tenant_id` is
`NULL`, the comparison can never succeed — Tenant Admins have a permanently
empty inbox for anything customers actually submit.

**Rationale**: This directly violates the constitution's rule that
`tenant_id` must be resolved from context on every tenant-owned write — not
merely "usually resolved," but resolved on literally every path that creates
a tenant-owned record. The User submission path is the *primary* creation
path for this entity, making this the module's single most consequential
gap despite its doc's "code-verified" claim.

## R2 — Reusing Cart's tenant-resolution pattern

**Decision**: Resolve `tenant_id` in `User\SupportTicketController::store()`
via `$request->header('X-Tenant-Id') ?? $request->query('tenant_id')`,
matching `Cart\App\Http\Controllers\User\CartController`'s own resolution
line exactly.

**Rationale**: This is an already-proven, already-audited pattern in this
same codebase (Cart, audited in `045-cart-audit`) for the identical
situation: a User-guard, storefront-facing endpoint that needs to know
which tenant's context it's operating in, with no `auth:tenant-api`-style
guard providing it automatically. Reusing it exactly avoids inventing a
second resolution mechanism for the same problem.

**Alternatives considered**: Require tenant resolution via a route-level
middleware instead of inline in the controller — rejected as unnecessary
divergence from Cart's own already-established, function-level pattern for
this exact same guard/surface combination.

## R3 — Scoping the messaging fix (not attachments/links)

**Decision**: Build only the message-thread write path in this pass;
attachments and links stay unbuilt.

**Rationale**: Per Clarifications — the `tenant_id` bug is unconditionally
blocking (nothing about the module functions correctly without it); the
message thread is the doc's own stated primary "threaded workflow" claim.
Attachments (file-per-message) and links (polymorphic ticket-to-entity
linkage) are genuinely separate, additive capabilities that don't block the
core conversation flow — building all three in one audit would roughly
double this spec's scope for two capabilities that aren't yet confirmed to
be blocking anything, unlike messaging itself.

**Alternatives considered**: Build all three (messages, attachments, links)
in this same spec — rejected; keeps this audit focused on the two
confirmed, load-bearing gaps (tenant_id, messaging) rather than expanding
into every dead-schema table found during the scan.

## R4 — Message visibility enforcement

**Decision**: The User-facing message endpoint only ever returns/accepts
`visibility = public` messages; Admin/Tenant surfaces can create/read both
`public` and `internal`.

**Rationale**: Directly matches the doc's own existing rule for the
ticket-level visibility concept ("Internal messages/attachments
(`visibility = 2`) are hidden from Users") — this spec simply makes that
already-documented rule enforceable for the first time, since no message
write path existed to test it against before.
