# Package Surface Baseline

**Captured**: 2026-08-10  
**Feature**: 077-stancl-tenancy-adoption  
**State**: Before application integration

## Before

The application booted with the package's merged vendor defaults because
`config/tenancy.php` had not been published.

| Setting | Effective value |
|---|---|
| `tenancy.routes` | `true` |
| `tenancy.id_generator` | `Stancl\Tenancy\UUIDGenerator` |
| `tenancy.tenant_model` | `Stancl\Tenancy\Database\Models\Tenant` |
| `tenancy.features` | `[]` |
| `tenancy.bootstrappers` | Database, Cache, Filesystem, Queue |

Registered package route:

```text
GET|HEAD  tenancy/assets/{path?}  stancl.tenancy.asset
```

The normal `route:list` command was blocked by a pre-existing missing
`Modules\PriceList\App\Http\Controllers\User\PriceListController`. The route
snapshot was therefore read directly from Laravel's route collection. This does
not change the observed route surface.

## After

Captured after the controlled installer run, generated-artifact removal,
configuration hardening, provider registration, and cache clearing:

| Setting | Effective value |
|---|---|
| `tenancy.routes` | `false` |
| `tenancy.id_generator` | `null` |
| `tenancy.tenant_model` | `Modules\Tenant\App\Models\Tenant` |
| `tenancy.features` | `[]` |
| `tenancy.bootstrappers` | `[]` |

Registered package routes: **none**.

The public `stancl.tenancy.asset` route and four globally active bootstrappers
were removed. No migration command was run and the existing module-owned
`tenants` table definition was not modified.
