# Reports quickstart

1. Generate a daily `orders` or `revenue` snapshot for tenant A and verify the
   JSON equals a direct aggregate over the same inclusive dates.
2. Request the same report through tenant B and verify tenant A's snapshot is
   not returned.
3. Request `top-categories` and verify `{available:false,
   reason:not_yet_available}`.
4. Run the generation job with one failing generator and verify other tenants
   still receive snapshots.
5. Queue an export and verify its queue is `exports`, its status is scoped to
   the requester, and its file expiry is 24 hours.
