<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\DB;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshInterface;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshRepositoryInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;
use Modules\Reports\App\Jobs\RefreshLegacyProfitSnapshot;

final readonly class ProfitSnapshotRefreshService implements ProfitSnapshotRefreshInterface
{
    public function __construct(private ProfitSnapshotRefreshRepositoryInterface $repository, private ReportServiceInterface $reports,
        private TenantContextInterface $context) {}

    public function queueLegacy(): int
    {
        abort_unless($this->context->id() === null, 404);
        $afterId = 0;
        $queued = 0;
        do {
            $page = $this->repository->page($afterId);
            foreach ($page as $identity) {
                $afterId = $identity->id;
                if ($identity->definitionVersion === 2 || $this->vendor($identity->reportType) === false) {
                    continue;
                }
                RefreshLegacyProfitSnapshot::dispatch($identity);
                $queued++;
            }
        } while (count($page) === 200);

        return $queued;
    }

    public function refresh(ProfitSnapshotIdentity $identity): void
    {
        // A central worker must never inherit another request's private scope.
        abort_unless($this->context->id() === null, 404);
        DB::transaction(function () use ($identity): void {
            $row = $this->repository->matching($identity);
            if ($row === null || $row->definitionVersion === 2) {
                return;
            }
            $vendorId = $this->vendor($row->reportType);
            if ($vendorId === false || ! $this->repository->validScope($row->tenantId, $vendorId)) {
                return;
            }
            $generate = fn () => $this->reports->generateSnapshot('profit', $row->tenantId, $vendorId, $row->granularity, $row->start, $row->end);
            if ($row->tenantId === null) {
                $generated = $this->context->central($generate);
            } else {
                $tenant = $this->context->resolve($row->tenantId, Surface::BACKGROUND_WORK);
                $generated = $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $generate);
            }
            // The legacy table has no unique identity constraint. Refresh the
            // retained original row even if normal replacement chose a duplicate.
            $this->repository->replaceOriginalData($identity, $generated->data);
        });
    }

    private function vendor(string $type): int|null|false
    {
        if ($type === 'profit') {
            return null;
        }

        return preg_match('/^vendor_([1-9][0-9]*)_profit$/D', $type, $m) === 1 && filter_var($m[1], FILTER_VALIDATE_INT) !== false ? (int) $m[1] : false;
    }
}
