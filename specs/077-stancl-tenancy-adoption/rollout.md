# Feature 077 Rollout and Rollback

## Preconditions

- Controlled-install hardening assertions pass.
- Backfill dry-runs have zero unresolved rows and stored reports.
- Faqs pilot and cross-module isolation suites pass with active-and-other-tenant fixtures.
- Job classification/mutation checks pass without `Queue::fake()`.
- RoadRunner same-worker and soak checks pass.
- Full PHPUnit execution is explicitly authorized and green.

## Stages

1. Deploy package/config/provider with `TENANCY_PACKAGE_ENABLED=false`; this is
   a true no-op request path while the retained repository predicates continue
   to provide the legacy isolation layer. Shadow comparison was completed
   during implementation and its branch has now been removed.
2. Enable the global flag on the Faqs pilot environment, then on foundation,
   catalogue, commerce, and financial pre-production workloads one group at a
   time. Hold each stage for one normal traffic cycle and review 404/error
   rates, tenant log context, queue holds, and synthetic cross-tenant probes.
3. Run the RoadRunner gate with global enforcement enabled in pre-production.
4. Enable one production deployment cohort, then 10%, 50%, and 100%, with an
   explicit go/no-go review between stages.
5. Retain the global flag as the emergency disable after full adoption; there
   is no per-module runtime branch after Feature 077.

## Single-step disable

Set `TENANCY_PACKAGE_ENABLED=false` and reload workers. This bypasses package
context initialization in one step; the retained repository predicates preserve
the previous isolation layer. A module-specific rollback is performed at the
deployment-cohort level, not through a second in-application resolution path.
Do not roll back data migrations until their reconciliation artifact has been
reviewed.

## Rollback evidence record

| Stage | Environment | Disable action | Data reconciliation | Result |
|---|---|---|---|---|
| Package hardening | local | provider/config can be disabled without tenant data changes | no migration executed | demonstrated by boot/config inspection |
| Pilot through financial adoption | pre-production | pending operator exercise | required | pending |
| Full enforcement / Octane | pre-production | pending RoadRunner exercise | required | pending |

The two pending rows require external pre-production access and cannot be
claimed from a local implementation session.

## Security alerts and reconciliation artifacts

Synthetic probes must pass every cross-tenant response to
`IsolationViolationReporter::recordSyntheticResult()`. Any foreign-tenant
response below HTTP 400 emits a critical log event with
`security_event=tenancy.cross_tenant_success`; production log routing must page
the security/on-call channel for that event.

Backfill reports are central operational artifacts, never tenant-scoped data.
They are written under `storage/app/tenancy-backfills` by default, access is
restricted to platform operators, and they must be copied to the central
deployment evidence store before a release proceeds. Retain reports for 365
days by default (`TENANCY_BACKFILL_REPORT_RETENTION_DAYS`), or longer when an
incident/legal hold applies. Removal after expiry is an operator-controlled
evidence-retention action; application requests and tenant jobs never delete
these artifacts.
