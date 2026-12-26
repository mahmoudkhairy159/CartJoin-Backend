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
use Modules\Order\App\Contracts\OrderExportRepositoryInterface;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Jobs\ExportOrders;
use Modules\Order\App\Models\OrderExportRequest;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use RuntimeException;
use Throwable;

final readonly class OrderExportService implements OrderExportServiceInterface
{
    public function __construct(
        private OrderExportRepositoryInterface $repository,
        private OrderRepositoryInterface $orders,
        private TenantContextInterface $context,
    ) {}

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
            $this->repository->tenant($tenantId, lock: true);
            $actor = $this->actor($tenantId, $actorId);
            $existing = $this->repository->byKey($tenantId, $actorId, $key);
            if ($existing) {
                $this->assertBranchScope($actor, $existing);
                abort_unless(hash_equals($existing->request_hash, $hash), 409);

                return $existing;
            }

            return $this->repository->enqueue(
                $actor, (string) Str::uuid(), $key, $hash, $input, $this->branchIds($actor), now()->addDay(),
            );
        }, 3);

        if ($request->job->status === ExportJobStatus::QUEUED->wireName()) {
            $this->dispatch((int) $request->id);
        }

        return $this->payload($this->repository->forActor($tenantId, $actorId, $request->public_id));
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
            $this->repository->claim($work, $lease);

            return $work;
        }, 3);
        if (! $work) {
            return;
        }

        $path = $this->path($work);
        try {
            $tenant = $this->repository->tenant((int) $work->tenant_id);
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
                $this->repository->publish($current, $path);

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
        foreach ($this->repository->expired() as $work) {
            DB::transaction(function () use ($work): void {
                $current = $this->repository->work((int) $work->id);
                if (! $current || $current->job->expires_at->isFuture()) {
                    return;
                }
                if ($current->lease) {
                    Storage::disk('local')->delete($this->path($current));
                }
                $this->repository->expire($current);
            });
        }
        foreach ($this->repository->pendingIds() as $id) {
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
            foreach ($this->repository->orders($work) as $order) {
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
                $this->repository->markFailed($work);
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
        $work = $this->repository->forActor($tenantId, $actorId, $id);
        $this->assertBranchScope($actor, $work);

        return $work;
    }

    private function actor(int $tenantId, int $actorId): TenantAdmin
    {
        abort_unless($this->context->id() === $tenantId, 404);
        $actor = $this->orders->staffMember($tenantId, $actorId);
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
