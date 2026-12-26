<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Vendor\App\Enums\VendorExportJobStatus as Status;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Jobs\ExportVendorAdminsJob;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorStaffExportJob;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final readonly class VendorStaffExportService
{
    public const MAX_ROWS = 10_000;

    public function __construct(private VendorAdminRepositoryInterface $staff, private VendorAdminPrivilegePolicy $policy) {}

    public function start(string $guard, array $filters, int $chunkSize): array
    {
        [$requesterId, $vendorId, $tenantId] = $this->requesterScope($guard);
        $filters = Arr::only($filters, ['search', 'isActive', 'isOwner', 'roleId', 'vendorId', 'dateRange']);
        if ($vendorId !== null) {
            $filters['vendorId'] = $vendorId;
        }
        $rows = $this->staff->getVendorAdminsCountForExport($filters);
        if ($rows < 1 || $rows > self::MAX_ROWS) {
            return [
                'success' => false,
                'message' => __($rows === 0 ? 'vendoradmin::app.export.no_vendor_admins_found' : 'vendoradmin::app.export.too_many_rows', ['limit' => self::MAX_ROWS]),
                'data' => ['estimated_count' => $rows],
            ];
        }

        $job = VendorStaffExportJob::query()->create([
            'public_id' => (string) Str::uuid(),
            'requester_id' => $requesterId,
            'vendor_id' => $vendorId,
            'tenant_id' => $tenantId,
            'status' => Status::QUEUED,
            'filters' => $filters,
            'chunk_size' => $chunkSize,
            'expires_at' => now()->addDay(),
        ]);
        ExportVendorAdminsJob::dispatch($job->public_id)->afterCommit();

        return [
            'success' => true,
            'message' => __('vendoradmin::app.export.job_dispatched'),
            'data' => ['job_id' => $job->public_id, 'status' => Status::QUEUED->name, 'estimated_count' => $rows],
        ];
    }

    public function status(string $guard, string $publicId): array
    {
        $job = $this->ownedJob($guard, $publicId);

        return [
            'job_id' => $job->public_id,
            'status' => $job->expires_at->isPast() ? Status::EXPIRED->name : $job->status->name,
            'row_count' => $job->row_count,
            'requested_at' => $job->created_at,
            'completed_at' => $job->status === Status::COMPLETED ? $job->updated_at : null,
            'expires_at' => $job->expires_at,
        ];
    }

    public function download(string $guard, string $publicId): BinaryFileResponse
    {
        $job = $this->ownedJob($guard, $publicId);
        abort_if($job->expires_at->isPast() || $job->status !== Status::COMPLETED, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($job->artifactPath()), 404);

        return response()->download($disk->path($job->artifactPath()), 'vendor-staff-'.$job->public_id.'.xlsx', [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function assertCurrentAccess(int $requesterId, ?int $vendorId, ?int $tenantId): void
    {
        if ($vendorId !== null) {
            abort_if($tenantId === null, 404);
            $this->policy->currentActor($requesterId, $vendorId, 'vendor-staff.export', $tenantId);

            return;
        }

        $actor = Admin::query()->with('role')->find($requesterId);
        abort_unless($actor && $actor->is_active && ! $actor->blocked && $actor->hasPermission('vendor-admins.export'), 403);
    }

    public function prune(): void
    {
        $disk = Storage::disk('local');
        VendorStaffExportJob::query()->where('expires_at', '<=', now())->where('status', '!=', Status::EXPIRED->value)
            ->chunkById(100, function ($jobs) use ($disk): void {
                foreach ($jobs as $job) {
                    $path = $job->artifactPath();
                    if (! $disk->exists($path) || $disk->delete($path)) {
                        $job->update(['status' => Status::EXPIRED, 'filters' => []]);
                    }
                }
            });

        VendorStaffExportJob::query()->where('status', Status::EXPIRED->value)
            ->where('expires_at', '<=', now()->subDays(30))->delete();
    }

    private function ownedJob(string $guard, string $publicId): VendorStaffExportJob
    {
        [$requesterId, $vendorId, $tenantId] = $this->requesterScope($guard);

        return VendorStaffExportJob::query()->where('public_id', $publicId)->where('requester_id', $requesterId)
            ->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)->firstOrFail();
    }

    private function requesterScope(string $guard): array
    {
        $actor = Auth::guard($guard)->user();
        abort_unless($actor instanceof VendorAdmin || $actor instanceof Admin, 401);
        $vendorId = $actor instanceof VendorAdmin ? (int) $actor->vendor_id : null;
        $tenantId = $vendorId === null ? null : (app(TenantContextInterface::class)->id() ?? request()->attributes->get('vendor.tenant_id'));
        try {
            $this->assertCurrentAccess((int) $actor->id, $vendorId, $tenantId);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            abort(403, $e->getMessage());
        }

        return [(int) $actor->id, $vendorId, $tenantId];
    }
}
