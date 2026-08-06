# Research: AuditLog

## Decision 1 — Use Spatie Activity Log

The reference system already standardizes on `spatie/laravel-activitylog` and
uses `LogsActivity`, `LogOptions`, a custom Activity model, and a queued
ActivityLogger subclass. Reimplementing a parallel event system would diverge
from the proven producer contract and make future consumer adoption harder.

## Decision 2 — Keep `audit_logs`, adapt the package schema

This repository already ships an `audit_logs` migration and documentation. The
table remains `audit_logs`, but its columns follow Spatie (`subject`, `causer`,
`properties`, `description`, timestamps), with an additive nullable `tenant_id`.

## Decision 3 — Preserve project isolation and immutability

The reference system exposes Admin deletion, but this project’s audit brief
defines append-only logs and its constitution requires tenant-safe reads. The
delete endpoint is therefore intentionally not copied.

## Decision 4 — No consumer retrofit in this feature

The reference system adds `LogsActivity` to many models. This rollout builds
the integration point only; enabling it on each commerce module is a separate
dependency-ordered change.
