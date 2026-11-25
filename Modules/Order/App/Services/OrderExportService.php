<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\App\Enums\ExportJobStatus;
use Modules\Core\App\Models\ExportJob;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Jobs\ExportOrders;
use Modules\Order\App\Models\OrderExportRequest;
use Modules\Order\App\Repositories\OrderExportRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use RuntimeException;
use Throwable;

final readonly class OrderExportService implements OrderExportServiceInterface
{
    public function __construct(private OrderExportRepository $repository, private TenantContextInterface $context) {}

    public function request(int $tenantId, int $actorId, array $input): array
    {
        $key = $input['request_key'] ?? (string) Str::uuid();
        unset($input['request_key']);
        if (isset($input['selected_ids'])) {
            $input['selected_ids'] = array_map('intval', $input['selected_ids']);
            sort($input['selected_ids']);
        }
        ksort($input);
        $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));

        $request = DB::transaction(function () use ($tenantId, $actorId, $key, $hash, $input): OrderExportRequest {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($tenantId, $actorId);
            $existing = $this->repository->scoped($tenantId, (int) $actor->id)->where('request_key', $key)->first();
            if ($existing) {
                $this->assertBranchScope($actor, $existing);
                abort_unless(hash_equals($existing->request_hash, $hash), 409);

                return $existing;
            }

            $job = ExportJob::create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->id,
                'actor_type' => $actor->getMorphClass(),
                'module' => 'Order',
                'status' => ExportJobStatus::QUEUED,
                'expires_at' => now()->addDay(),
            ]);

            return OrderExportRequest::create([
                'tenant_id' => $tenantId,
                'export_job_id' => $job->id,
                'actor_id' => $actor->id,
                'public_id' => (string) Str::uuid(),
                'request_key' => $key,
                'request_hash' => $hash,
                'filters' => $input,
                'branch_ids' => $this->branchIds($actor),
                'max_order_id' => $this->repository->maximumOrderId($tenantId),
            ]);
        }, 3);

        if ($request->job->status === ExportJobStatus::QUEUED->wireName()) {
            $this->dispatch((int) $request->id);
        }

        return $this->payload($request->refresh());
    }

    public function status(int $tenantId, int $actorId, string $id): array
    {
        return $this->payload($this->accessible($tenantId, $actorId, $id));
    }

    public function download(int $tenantId, int $actorId, string $id): string
    {
        $request = $this->accessible($tenantId, $actorId, $id);
        $path = $this->path($request);
        abort_unless($request->job->expires_at->isFuture()
            && $request->job->status === ExportJobStatus::COMPLETED->wireName()
            && $request->lease && $path === $request->job->file_path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->path($path);
    }

    public function process(int $requestId): void
    {
        $lease = (string) Str::uuid();
        $work = DB::transaction(function () use ($requestId, $lease): ?OrderExportRequest {
            $work = $this->repository->work($requestId);
            $job = $work?->job;
            if (! $job || ! $job->expires_at->isFuture() || ! (
                $job->status === ExportJobStatus::QUEUED->wireName()
                || ($job->status === ExportJobStatus::PROCESSING->wireName() && $job->updated_at->lte(now()->subMinutes(20)))
            )) {
                return null;
            }
            $work->update(['lease' => $lease]);
            $job->update(['status' => ExportJobStatus::PROCESSING]);

            return $work;
        }, 3);
        if (! $work) {
            return;
        }

        $path = $this->path($work);
        try {
            $tenant = Tenant::query()->findOrFail($work->tenant_id);
            $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($work, $path): void {
                $this->assertBranchScope($this->actor((int) $work->tenant_id, (int) $work->actor_id), $work);
                $this->writeCsv($work, $path);
                $this->assertBranchScope($this->actor((int) $work->tenant_id, (int) $work->actor_id), $work);
            });
            $published = DB::transaction(function () use ($requestId, $lease, $path): bool {
                $current = $this->repository->work($requestId);
                if ($current?->lease !== $lease || ! $current->job->expires_at->isFuture()) {
                    return false;
                }
                $current->job->update(['status' => ExportJobStatus::COMPLETED, 'file_path' => $path]);

                return true;
            }, 3);
            if (! $published) {
                Storage::disk('local')->delete($path);
            }
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            if ($error instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
                || $error instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                $this->markFailed($requestId, $lease);

                return;
            }
            throw $error;
        }
    }

    public function reconcile(): void
    {
        foreach ($this->repository->expired()->limit(100)->get() as $work) {
            DB::transaction(function () use ($work): void {
                $current = $this->repository->work((int) $work->id);
                if (! $current || $current->job->expires_at->isFuture()) {
                    return;
                }
                if ($current->lease) {
                    Storage::disk('local')->delete($this->path($current));
                }
                $current->job->update(['status' => ExportJobStatus::EXPIRED, 'file_path' => null]);
            });
        }
        foreach ($this->repository->pending()->orderBy('id')->limit(100)->pluck('id') as $id) {
            $this->dispatch((int) $id);
        }
    }

    private function writeCsv(OrderExportRequest $work, string $path): void
    {
        $absolute = Storage::disk('local')->path($path);
        File::ensureDirectoryExists(dirname($absolute));
        $stream = fopen($absolute, 'wb');
        if (! $stream) {
            throw new RuntimeException('Could not open private order export.');
        }
        try {
            $this->writeRow($stream, ['order_number', 'vendor_id', 'placed_at', 'currency', 'order_status',
                'payment_status', 'shipping_status', 'order_total', 'refunded_total']);
            foreach ($this->repository->orders($work)->lazyById(500, 'orders.id', 'id') as $order) {
                $this->writeRow($stream, [
                    (string) $order->order_number, (string) ($order->vendor_id ?? ''), $order->placed_at?->toIso8601String() ?? '',
                    $order->currency?->code ?? '', $order->status->value, $order->payment_status?->value ?? '',
                    $order->shipping_status?->value ?? '', \Modules\BaseModule\App\Support\ExportMoney::format($order->grand_total),
                    \Modules\BaseModule\App\Support\ExportMoney::format($order->refunded_total ?? '0.00'),
                ]);
            }
        } finally {
            fclose($stream);
        }
    }

    private function writeRow(mixed $stream, array $fields): void
    {
        $fields = array_map(static fn (string $value): string => preg_match('/^(?:\s*[=+\-@]|[\t\r\n])/u', $value)
            && ! preg_match('/^-?[\d,]+\.\d{2}$/D', $value) ? "'".$value : $value, $fields);
        if (fputcsv($stream, $fields, ',', '"', '') === false) {
            throw new RuntimeException('Could not write private order export.');
        }
    }

    private function markFailed(int $id, string $lease): void
    {
        DB::transaction(function () use ($id, $lease): void {
            $work = $this->repository->work($id);
            if ($work?->lease === $lease) {
                $work->job->update(['status' => ExportJobStatus::FAILED]);
            }
        });
    }

    private function dispatch(int $id): void
    {
        try {
            ExportOrders::dispatch($id)->afterCommit();
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function accessible(int $tenantId, int $actorId, string $id): OrderExportRequest
    {
        $actor = $this->actor($tenantId, $actorId);
        $work = $this->repository->scoped($tenantId, $actorId)->where('public_id', $id)->firstOrFail();
        $this->assertBranchScope($actor, $work);

        return $work;
    }

    private function actor(int $tenantId, int $actorId): TenantAdmin
    {
        abort_unless($this->context->id() === $tenantId, 404);
        $actor = TenantAdmin::query()->where('tenant_id', $tenantId)->find($actorId);
        abort_unless($actor && $actor->is_active && ! $actor->blocked && $actor->deleted_by_user_at === null
            && $actor->hasPermission('orders.export'), 404);

        return $actor;
    }

    private function branchIds(TenantAdmin $actor): ?array
    {
        return app(BranchStaffAccessInterface::class)->branchIdsForActor($actor);
    }

    private function assertBranchScope(TenantAdmin $actor, OrderExportRequest $work): void
    {
        $allowed = $this->branchIds($actor);
        abort_if($allowed !== null && ($work->branch_ids === null || array_diff($work->branch_ids, $allowed) !== []), 404);
    }

    private function payload(OrderExportRequest $request): array
    {
        return [
            'job_id' => $request->public_id,
            'status' => strtoupper($request->job->expires_at->isFuture() ? $request->job->status : ExportJobStatus::EXPIRED->wireName()),
            'requested_at' => $request->created_at->toIso8601String(),
            'completed_at' => $request->job->status === ExportJobStatus::COMPLETED->wireName()
                ? $request->job->updated_at->toIso8601String()
                : null,
            'expires_at' => $request->job->expires_at->toIso8601String(),
        ];
    }

    private function path(OrderExportRequest $request): string
    {
        return 'order-exports/'.$request->tenant_id.'/'.$request->public_id.'/'.$request->lease.'.csv';
    }
}
