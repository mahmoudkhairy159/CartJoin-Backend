# Data Model: SupportTicket Module Audit

No new migrations. Existing schema (`support_tickets.tenant_id`,
`support_ticket_messages`) is sufficient for both fixes.

## Modified Behavior (no schema change)

### `SupportTicket` (`support_tickets` table)

`tenant_id` — no column change; the fix is that it is now always populated
on User-submitted creation, resolved from the `X-Tenant-Id` header instead
of being silently left `NULL`.

## New Contract Method (no schema)

### `SupportTicketServiceInterface::addMessage()`

```php
addMessage(int $ticketId, string $authorType, int $authorId, string $body, SupportTicketVisibility $visibility): SupportTicketMessage
```

Writes a new `SupportTicketMessage` row scoped to the parent ticket's
`tenant_id`. No change to `SupportTicketMessage`'s existing schema — it
already has every column this method needs (`ticket_id`, `author_type`,
`author_id`, `body`, `visibility`, `tenant_id`).

## Entities (existing schema, now actually used)

### SupportTicketMessage (`support_ticket_messages` table — unchanged)

Previously modeled and filterable but never written to; this spec is the
first code path that actually creates rows in this table.

## State / Lifecycle

No new lifecycle — messages are append-only (create only, no
update/delete in this pass), consistent with the ticket's own append-style
history (`response`/`reviewed_by`/`reviewed_at` stamped on update, never
retroactively edited by anyone but the acting reviewer at that moment).
