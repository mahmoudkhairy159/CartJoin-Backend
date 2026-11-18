# Marketplace operations implementation decisions

Development scope: implement the approved roadmap using existing vendor, order, return and settlement boundaries. No live deployment or automatic commercial penalty is authorized by a metric alone.

## Delivery sequence

1. Document expiry: date-only expiry through the end of its UTC day; optional when the document has no known expiry. Approval and temporal validity remain distinct. Expired evidence cannot be newly approved. Replacing an approved file requires re-review. Vendor identity on an evidence row is immutable. Preserve vendor-only upload and platform-only verification rights.
2. Versioned tenant service policies: explicit publication; immutable history; optional dispatch target rather than an invented universal SLA. Policy effective at first confirmed order determines its target. Orders without historical confirmation/policy evidence remain unmonitored, not fabricated late records.
3. Tenant/vendor review cases: reason, safe source reference, named actor, due time, immutable conversation, optimistic revision and idempotent opening. Vendor reply/appeal and tenant review are separate permissions. Warnings are review outcomes, not automatic suspensions. Cross-store and cross-vendor requests return404.
4. Operational queues: incomplete participation, expiring evidence metadata, rejected offers, overdue confirmed dispatch, open returns and payout exceptions. Each item names the owning store/vendor and a permitted existing screen/action. No bank detail, buyer profile or global document file is copied into tenant queues. Platform oversight remains distinct from tenant operational decisions.
5. Dashboards and bilingual guides/media: expose policy, queue and case workflows on their actual authorized surfaces; verify wrong-tenant, wrong-vendor, stale revision, repeat submission, expiry boundary and suspended servicing behavior.

## Attribution and historical rules

Cancelled orders are counted separately from cancellations attributable to a known vendor actor. Missing/system/customer actor evidence must not be labeled seller fault. Dispatch requires the actual lifecycle signal, not a created label. Preserve versioned policy evidence for orders and reviewer decisions; a later target change must not rewrite earlier performance.

Global vendor documents remain global to the organization. Tenant reviewers may see allowlisted expiry/verification metadata only where an actual tenant-vendor relationship authorizes it; do not expose another workspace's customer, payout or document file data. Expiry does not silently revoke every vendor workspace.

The constitutional approved-workspace requirement remains in force. Manual service warnings and appeals happen while that relationship remains approved; no metric creates an authentication bypass for suspended/rejected links. Any separate servicing-only access transition must be an explicit capability with narrow producer guards and regression evidence, never a broad middleware exception.

## Release boundary

Developer fixtures and adapter checks demonstrate implementation. Real provider access, legal/commercial acceptance, live pilot reconciliation and deployment remain separate operational gates. Existing tenant storefronts never acquire global CartJoin discovery/catalog records.
