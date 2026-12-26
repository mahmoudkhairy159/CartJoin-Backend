<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

trait ScopesWalletQueries
{
    /** A missing selector allows a platform-wide read. A bad selector must never widen it. */
    protected function scopeRules(): array
    {
        return ['tenant_id' => ['sometimes', 'required', 'integer', 'min:1', 'same:tenantId']];
    }

    public function reportingTenant(): ?int
    {
        $id = $this->validated('tenant_id');

        return $id === null ? null : (int) $id;
    }
}
