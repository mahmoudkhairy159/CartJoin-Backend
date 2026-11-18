# Product publication review — next implementation boundary

Status: backend, three dashboards and bilingual guides/media verified and pushed
to master. Client guides2667836 include23 captures, three interactive tours and
six localized clips, with browser playback, caption and navigation verification.
This document records the selected design.
The earlier policy/evidence activation gate is at backend d081101b. The current
review implementation adds immutable receipts, explicit publisher authority,
material edit invalidation and captured-actor imports with scoped row results.

## Business outcome

An external seller prepares a draft and requests review. Store publishers inspect
the current content and either publish or return it for correction with a reason.
The vendor can read that reason and resubmit. Under review, inactive and rejected
must remain distinct facts. Platform reviewers have explicit oversight actions;
the tenant shop still displays only its own eligible public products.

Manual review is the initial supported path. Do not infer autoapproval from a
legacy configuration field or a reputation score. Do not invent past submissions
or approvals when migrating legacy products.

## Producer ownership and durable evidence

Product owns its review commands, content fingerprint, revision and append-only
receipts. MarketplaceOps consumes safe pending/rejected metadata; it does not
write a product's lifecycle. Keep Product's operational requirements behind the
existing Product-owned port, avoiding a producer import of MarketplaceOps.

Add an integer review revision beginning at1 (not an enum) and immutable review
events with tenant/product/vendor references, action enum, resulting revision,
actor type/ID, explanation, content fingerprint, UUID request key/payload hash
and occurrence time. Action values start at1: Submitted, Approved, Rejected,
Invalidated. Closed-set/Boolean schema conventions remain tiny integers; money
and historical commerce stay untouched. Every new migration has a working down.

Submission captures the reviewable content fingerprint and a safe snapshot.
Include translated name/description, catalog identity, categories/brand, media
references and purchasable variant identity/options/activation. Exclude changing
stock balances and commercial price adjustments. Compute from stable stored
references, never expiring signed URLs. A returned snapshot exposes public
catalog content and authorized media, not private storage paths or credentials.

Reviews require UUID idempotency, expected revision, current content fingerprint
and a useful explanation. Lock the product before reading/writing review state.
Reject stale or changed-body replay409; foreign store/vendor404. An interrupted
identical retry returns its original receipt. A receipt cannot be edited/deleted.

## Rules by action

| Action | Required behavior |
|---|---|
| Vendor draft/create | Remains Draft; no direct visibility fields |
| Submit | Own approved workspace, submit permission, immutable content receipt; Under review |
| Publish/approve | Explicit publisher permission and current revision/hash; current operational gate passes; records an approval receipt |
| Reject | Explicit publisher/review permission and explanation; returns Draft for correction and records Rejected |
| Resubmit | New content/review revision and receipt; never overwrite rejection |
| Material vendor edit | Invalidate pending/approved review and return Draft; require deliberate resubmission |
| Stock/ordinary price servicing | Keep available without applying new policy terms retroactively |
| Staff edit to a live external offer | Require publisher authority for material public content; record the new reviewed content, or reject the edit clearly |
| Unpublish | Remains possible for an authorized publisher even when policy/evidence is incomplete; no operational gate prevents reducing exposure |
| Legacy published offer | Preserve current state; do not fabricate a prior human review |
| Legacy Under review | A current explicit review can record its own decision/snapshot without pretending a vendor submission was captured |

Tenant-curated external drafts can be deliberately published by an authorized
publisher; record that staff approval without inventing a vendor submission.
Tenant-owned offers remain outside vendor policy/document gates, while visibility
changes still respect publication permission. A rejected receipt is not inferred
from Inactive. Old order items, economics, refunds and fulfillment never change.

## Close alternate write paths

`catalog.products.publish` exists but the tenant publish/unpublish controller
currently checks update permission. Generic create/update/import can also change
visibility. Make the permission real across those paths; do not merely hide UI.
Use dedicated review commands for external activation rather than letting generic
Active payloads bypass receipts. Import cannot self-grant approval; worker writes
must use trusted captured actor identity and recheck current authorization, or
retain imported external offers as drafts with actionable import results.

Material variant and media services must participate in revision/invalidation,
including create/activate of a new purchasable variant. Cover every existing
mutation route, not only parent product updates. Inventory stock and existing
price servicing do not become moderation tasks. Scope the parent before touching
child records; a foreign nested ID remains404.

## Dashboard and guide changes

- Tenant: readiness explanation, explicit review dialog, rejection reason,
  submitted/current content comparison, revision conflict with retained draft.
- Vendor: submission status/history, correction reason, clear warning that a
  material edit of a live offer returns it to Draft, and deliberate resubmission.
- Admin: guarded review/oversight actions and named scoped review history. Use
  the read-only in-repository backend checkout as the sole API source.
- Storefront: no rejected, draft or invalidated content becomes public; existing
  immutable purchase history still works.
- MarketplaceOps: separate pending and rejected metadata, with the actual latest
  review receipt and a permitted original screen. No global compliance file URL.
- English/Arabic docs/media: illustrate actual submission→rejection→correction→
  approval; state precisely which checks are implemented and which remain.

## Acceptance and release evidence

Test all four guards, missing permissions, wrong tenant/vendor, generic/import
bypasses, changed-body receipt replay, stale content/revision, concurrent edits,
parent and variant/media invalidation, legacy records, empty reasons, scoped
actor names, and immutable history. Test policy/evidence failure does not publish
or create a false approval. Verify authorized unpublish and ordinary servicing
remain possible. Test two separate stores with the same global vendor and the
same global customer, preserving signup-only customer tenant attribution.

Run focused PHPUnit and relevant Product/MarketplaceOps/consumer regressions,
then generated contracts and affected frontend checks/builds. Exercise EN/AR
browser flows with synthetic local drafts, capture contextual screenshots and
short captioned clips, update docs, and push verified scoped changes to master.
Live deployment and real provider/commercial acceptance stay separate.
