# Support tickets

## Queue filters

List queries accept text search, status, priority, topic, order ID, a two-date `dateRange` and positive pagination (15 by default, 100 maximum). A date without a time includes the full last day. Use `sortBy` with a supported ticket column and `sortDirection` with `asc` or `desc`. Snake case and camel case are supported.

Staff can also filter by creator, assignee, unassigned status and overdue SLA. Only Platform Admin can filter by tenant, reviewer and unrouted status. The admin export applies the same filters as the queue. Customer requests remain scoped to the authenticated customer and store.

## Ticket flow

Customer cases belong to the resolved storefront tenant. Customer access also
requires ownership. Tenant operators work in their store, and Platform Admin
can work across stores. Order links are verified against the customer and
tenant before storing them.

The queue separates Submitted, Reviewing, Waiting on customer, Resolved,
Rejected, and Closed. A customer reply on a case Waiting on customer moves it
back to Reviewing. Resolved cases can reopen. After closure, a follow-up creates
a new ticket linked to the previous case. Staff can add internal notes,
reassign an eligible operator, or escalate to platform support. Public replies
and status changes keep their own timestamp and actor in the history.

Replies, attachments, activity history, ticket versions and notification rows
commit together. A rejected write rolls them back. The maintenance worker
locks each pending outbox entry and rechecks recipient permissions before
delivery. It processes up to 200 due entries and 200 overdue tickets per run.
Each overdue ticket is rechecked under its store and ticket ID before its
version changes.

The scheduler enqueues support work each minute. Run the scheduler and a worker
for the `maintenance` queue. The worker delivers bilingual inbox notifications
from the transactional outbox, checks first-response and resolution deadlines,
and alerts staff and platform support when a deadline is missed. Calendar-hour
targets by priority are in `config/config.php`.

To assign new tickets by request topic, set `SUPPORT_TICKET_TOPIC_ASSIGNEES`
to a JSON map of tenant IDs, lowercase topic names, and tenant operator IDs.
For example, `{"42":{"payment":123,"return":124}}` routes payment and return
tickets for tenant 42. The ticket stays in the unassigned queue when no eligible
operator is configured.

## Attachments

Set `SUPPORT_TICKET_ATTACHMENT_DISK` to a private Laravel disk. The default is
`s3`. Set `SUPPORT_TICKET_ATTACHMENT_SCAN_ENDPOINT` to a trusted ClamAV daemon,
preferably a local Unix socket such as `unix:///run/clamav/clamd.ctl`. A private
TCP endpoint such as `tcp://127.0.0.1:3310` also works. Keep the signature database
current and allow a stream of at least 5 MiB. ClamAV TCP has no authentication
or transport encryption. [ClamAV protocol documentation](https://docs.clamav.net/manual/Usage/ClamdProtocol.html)

Uploads are limited to five JPEG, PNG, WebP, or PDF files up to 5 MiB each.
Files must pass scanning before an upload is stored. If the scanner is
unavailable, the request can be retried without attachments. Every download
requires ticket access, and internal attachments are staff-only. Legacy ticket
images use a guarded download as well.

## Recover previously unrouted cases

Run `php artisan support-tickets:recover-routing` to count and review unresolved
routing from the platform queue. The default is a dry run. `--apply` routes
cases supported by a matching order owned by the creator. Review ambiguous
cases in the platform queue and record the verified tenant and reason for a
manual assignment. The routing command does not guess from a subject line or the
customer’s most recent workspace.

Run `php artisan support-tickets:backfill-sla` to inspect already-routed open
cases that need SLA deadlines. Review the count before using `--apply`. The
backfill uses each case’s original creation time, so existing overdue work can
be flagged on the next maintenance run.
