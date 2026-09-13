<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

trait BelongsToCurrentTenant
{
    use BelongsToTenant;

    /**
     * Stamp the acting tenant onto a new record, and refuse to write one that
     * has no tenant at all.
     *
     * The fill is the half that was missing. `BelongsToTenant` fills
     * `tenant_id` from the tenancy package's own current tenant, which this
     * application does not use — the acting store lives in
     * `TenantContextInterface`, filled by `InitializeCurrentTenant`. So on the
     * tenant surface nothing ever set the column, and this hook threw for
     * **every** create: the request had resolved a tenant, the model simply
     * could not see it. Any tenant-side create through one of the 123 models
     * using this trait answered 500 — creating a branch, a brand, a category —
     * unless the caller happened to pass `tenant_id` by hand, which the
     * platform-admin controllers do and the tenant ones deliberately do not,
     * because a tenant request must never carry its own scope.
     *
     * An explicit value still wins, so the admin surface is untouched, and the
     * exception still fires when there is genuinely no context — a console
     * command or a queued job that forgot to open one.
     */
    public static function bootBelongsToCurrentTenant(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $tenantId = app(TenantContextInterface::class)->id();

            if ($tenantId === null) {
                throw new TenantContextMissing($model::class);
            }

            $model->setAttribute('tenant_id', $tenantId);
        });
    }
}
