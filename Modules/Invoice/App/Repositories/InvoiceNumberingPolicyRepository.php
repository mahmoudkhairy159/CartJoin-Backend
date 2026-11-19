<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Models\InvoiceNumberingPolicy;

class InvoiceNumberingPolicyRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return InvoiceNumberingPolicy::class;
    }

    public function active(int $tenantId, CarbonImmutable $at, bool $lock = false): ?InvoiceNumberingPolicy
    {
        return $this->forTenant($tenantId)->where('effective_on', '<=', $at->toDateString())
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function latest(int $tenantId, bool $lock = false): ?InvoiceNumberingPolicy
    {
        return $this->forTenant($tenantId)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function append(array $receipt): void
    {
        InvoiceNumberingPolicy::create($receipt);
    }

    private function forTenant(int $tenantId): Builder
    {
        return InvoiceNumberingPolicy::where('tenant_id', $tenantId)->orderByDesc('version');
    }
}
