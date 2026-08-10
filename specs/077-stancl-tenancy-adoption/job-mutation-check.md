# Job Tenancy Mutation Check

The sequential leakage test is intentionally mutation-sensitive:

1. Temporarily remove `TenantAwareJob` from `TenancyProbeJob`.
2. Run only `JobSequentialLeakageTest` after explicit human authorization.
3. Confirm it fails because tenant-owned creation has no initialized context (or
   because a previous context leaks).
4. Restore the trait and confirm the test passes.

Never use `Queue::fake()` for this check; it suppresses the middleware path the
test exists to prove.
