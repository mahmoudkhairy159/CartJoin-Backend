<?php

declare(strict_types=1);

namespace Modules\Tax\App\Services;

use Modules\Tax\App\Contracts\TaxResolverInterface;
use Modules\Tax\App\Models\Tax;

/**
 * Resolves the active general tax rate for a tenant (REQ-054-002).
 *
 * This is the implementation Pricing's TaxStage consumes through
 * TaxResolverInterface, replacing its former direct cross-module query of
 * the Tax Eloquent model (constitution Principle II). It holds the exact
 * "most recent active row" selection logic TaxStage historically inlined,
 * so the general-rate path returns byte-identical results.
 *
 * Per hard override: no repository layer is introduced for the resolver —
 * TaxResolverService queries the Tax model directly (the data-model.md and
 * research.md R3 precedent: a real producer's contract is hard-bound, and
 * the thin resolver delegates to the model query). Tax's existing
 * TaxServiceInterface / TaxRepository CRUD stack is untouched.
 *
 * Rate is returned as `(string) $tax->rate` exactly as TaxStage did today
 * (string, bcmath-safe, no division-by-100, no float cast) — per hard
 * override #9.
 */
class TaxResolverService implements TaxResolverInterface
{
    public function resolveRate(int $tenantId): ?string
    {
        $tax = Tax::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        return $tax ? (string) $tax->rate : null;
    }
}
