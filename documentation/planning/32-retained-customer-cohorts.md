# Retained customer acquisition and purchase cohorts

Development release: 19 November 2026. This page describes the implemented cohort
contract, not a historical browsing funnel or a live-provider launch.

## Business definitions

Account registration, first retained store relationship and first known qualifying
funded purchase are distinct events. `users.tenant_id` remains immutable first-signup
attribution only; it never determines login eligibility, report purchase ownership
or the active storefront. A global account can shop across stores without registering
again. Null signup origin is classified as global only when retained origin evidence
supports it; otherwise it remains unknown.

A purchase cohort groups distinct buyers by the month of their earliest retained
qualifying funded purchase in the selected scope. It does not establish a customer's
first-ever purchase when older evidence is incomplete. Each later observation month
counts a returning buyer once. The cohort population is separate from registration
and relationship counts; adding those counts cannot produce unique customers.

An invoice counts once across its child orders. A legacy invoice-less order has its
own purchase group. Only retained completed genuine funding qualifies. Free orders,
unpaid COD and canonical test purchases do not qualify. Valid committed internal
tenders can qualify; a zero-value system acknowledgement cannot move the paid clock.
A later full refund preserves the historical purchase event, so this is not net revenue.
A failed test attempt does not taint a separately genuine funded purchase.

## Scope and privacy

- Admin can read a global aggregate or select a tenant through the validated
  `tenantId` query parameter. A request body or header cannot select this report scope.
- Tenant operators see their resolved store's acquisition and purchase facts.
- Vendors require an approved active workspace and see their frozen seller lines
  only. Their own child needs retained completed-settlement proof; another seller's
  paid child cannot qualify their canceled unpaid child. Registration and relationship
  counts are unavailable, not zero, on the vendor surface.
- Reports and exports contain aggregate counts, not customer identities or contacts.
  Store totals cannot be added to derive global distinct buyers.

Wrong-scope resource reads return 404. Origin attribution never replaces commerce
ownership. Verified guest-claim receipts are interpreted at the report cutoff; mutable
current order ownership or matching contact details cannot reconstruct historical identity.

## Observation and coverage

Requests use full calendar months, at most twelve cohort months. The current cohort
month has provisional membership. M1 through M12 are subsequent calendar months.
A fully observed month may show a rate, including a valid zero; a partial month shows
buyers so far and no final rate. Future months are unobserved, not zero retention.
An empty cohort has no meaningful percentage denominator.

The exclusive observation cutoff is 00:00 UTC at the start of the request's UTC day.
Queued work keeps that original cutoff even when executed later. Retained source
observation times prevent a late backdated record from appearing in an earlier snapshot.
The generator withholds a buyer's classification when known older purchase evidence
has uncertain provenance. Unknown registration, relationship, purchase identity,
paid time and funding provenance remain explicit coverage counts. Test and unclaimed
guest purchase groups are described separately. No legacy backfill is invented.

## Producer ownership and data flow

User owns retained registration and relationship facts. Order owns append-only
placement identity, frozen seller lines and invoice links. Cart owns verified guest
claim receipts. Payment owns capture and completed order-funding evidence. Invoice
attaches placement invoice links inside its issuance transaction. Reports consumes
these module-owned read interfaces; it does not mutate commerce or identity.

Funding evidence preserves original purchase group, intent, currency and first capture
provenance. Source drift cannot redirect a capture to another purchase. Original
placement facts are not rewritten when an invoice is attached or a buyer later claims
an eligible guest purchase. Legacy updates cannot manufacture previously missing proof.

## API and permissions

For each staff surface `admin`, `tenant` and `vendor`:

```text
GET  /api/{surface}/v1/reports/customer-cohorts
POST /api/{surface}/v1/reports/customer-cohorts/generate
GET  /api/{surface}/v1/reports/customer-cohorts/generations/{generationId}
POST /api/{surface}/v1/reports/customer-cohorts/export
```

Reads require `reports.show`, generation requires `reports.generate` and exports
require `reports.export`. The generation command returns 202 with a public UUID and
status. GET reads an exact retained snapshot and never performs a heavy generation.
Responses expose availability, definition version, generated time, cutoff, freshness,
coverage and reloadable work status. A missing or failed new generation is not proof
of no buyers; an older snapshot retains its original cutoff.

Private export status/download uses the existing report-export surface. Files belong
to the requesting staff actor, expire 24 hours after request, and recheck current
permission, scope and vendor approval. Arbitrary public download URLs are not accepted.

## Durable work and recovery

Generation is idempotent for scope, exact window, cutoff and definition version.
Durable work has three bounded attempts with at least five minutes after failure;
pressing Generate cannot reset an exhausted same-cutoff budget. A new observation
day permits new work. Scheduler reconciliation repairs dispatch loss. Lease fencing
prevents stale workers from publishing, and snapshot replacement is monotonic.
Exports use attempt-specific private files; stale cleanup preserves an accepted path.

## Development acceptance

Clean-source focused tests passed 43 tests / 205 assertions, alongside identity,
checkout, existing financial-report and payment regressions. Three dashboard suites
passed 56 focused checks under Cairo timezone, and typechecks/production builds passed.
Actual English/Arabic browser generation, scope changes and protected JSON downloads
matched controlled synthetic populations. Date-only UTC rendering was corrected after
browser discovery. Existing MySQL and the named SQLite preview were migrated without
reset or reseed. Client guides include reviewed screenshots and captioned screenshot
walkthroughs; these do not demonstrate real payments, deliveries or live deployment.

Source checkpoint: Backend `6d889fab`, Admin `67803f5`, Tenant `9638afe`, Vendor
`06c737a`; bilingual client guide publication `cc657ca`.

## Remaining adjacent work

Forward-only shopping funnels require new retained observation and journey linkage.
Existing Redis recently-viewed lists and mutable carts cannot reconstruct browsing,
checkout starts or historical abandonment. Period dispatch/cancellation metrics,
connector end-to-end acceptance and full operational acceptance remain separate gates.
