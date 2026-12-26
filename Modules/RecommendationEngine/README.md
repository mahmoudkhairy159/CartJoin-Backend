# Recommendations

Public product rails accept a positive `limit` capped at 48. Related products also accept a placement. An unavailable product returns 404 before reporting malformed filters.

Tenant curation lists use `page` and `per_page` (15 by default, 100 maximum per page). Performance queries accept a known rail and a positive number of days, defaulting to 30.
