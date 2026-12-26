<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\CommerceReportSnapshotRepositoryInterface;
use Modules\Reports\App\Models\CommerceReportSnapshot;

class CommerceReportSnapshotRepository extends CustomBaseRepository implements CommerceReportSnapshotRepositoryInterface
{
    public function model(): string
    {
        return CommerceReportSnapshot::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function replace(array $attributes): CommerceReportSnapshot
    {
        return DB::transaction(function () use ($attributes): CommerceReportSnapshot {
            $query = $this->model->newQuery()
                ->where('report_type', $attributes['report_type'])
                ->where('period_granularity', $attributes['period_granularity'])
                ->whereDate('period_start', $attributes['period_start'])
                ->whereDate('period_end', $attributes['period_end']);

            $attributes['tenant_id'] === null
                ? $query->whereNull('tenant_id')
                : $query->where('tenant_id', $attributes['tenant_id']);

            $existing = $query->latest('generated_at')->latest('id')->first();
            if ($existing) {
                $existing->update($attributes);

                return $existing->fresh();
            }

            return $this->model->newQuery()->create($attributes);
        });
    }

    public function exact(?int $tenantId, string $type, string $granularity, string $start, string $end): ?CommerceReportSnapshot
    {
        $query = $this->model->newQuery()
            ->where('report_type', $type)
            ->where('period_granularity', $granularity)
            ->whereDate('period_start', $start)
            ->whereDate('period_end', $end);

        return ($tenantId === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenantId))
            ->latest('generated_at')->latest('id')->first();
    }
}
