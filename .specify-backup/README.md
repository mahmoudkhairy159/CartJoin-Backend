# .specify-backup

Snapshot of **project-specific** spec-kit customizations. The live, authoritative
source is `.specify/` — always edit there first.

## Purpose

This folder preserves custom templates and memory snapshots from the initial
`specify init` run and subsequent project-specific updates. It is **not** read
automatically by spec-kit commands; it exists so customizations are not lost if
`.specify/` is overwritten by a future `specify init --force`.

## Contents

| Path | Description | Live equivalent |
|---|---|---|
| `spec-template.custom.md` | E-commerce spec template (AUDIT/IMPLEMENT) | `.specify/templates/spec-template.md` |
| `memory/` | Memory layer snapshots | `.specify/memory/` |
| `init.log` | Output from the original `specify init` run (2026-06-20) | Historical only |

## When to update this backup

After changing any of these in `.specify/`:

- `.specify/memory/{constitution,project,product,tech-stack}.md`
- `.specify/templates/spec-template.md`

Copy the updated file(s) here so the backup stays in sync.

**Last synced**: 2026-07-07

## Restore procedure

If `.specify/templates/spec-template.md` is lost or overwritten by a generic
template during `specify init --force`:

```bash
cp .specify-backup/spec-template.custom.md .specify/templates/spec-template.md
cp -r .specify-backup/memory/* .specify/memory/
```

On Windows (PowerShell):

```powershell
Copy-Item .specify-backup\spec-template.custom.md .specify\templates\spec-template.md
Copy-Item .specify-backup\memory\* .specify\memory\ -Recurse -Force
```
