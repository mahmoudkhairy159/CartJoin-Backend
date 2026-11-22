<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Observers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Vendor\App\Models\Vendor;

final readonly class VendorLifecycleObserver
{
    public function __construct(private AuditLogServiceInterface $audit) {}

    public function created(Vendor $vendor): void
    {
        $this->record('vendor.created', $vendor);
    }

    public function updated(Vendor $vendor): void
    {
        $changes = array_diff(array_keys($vendor->getChanges()), ['updated_at']);
        if ($changes === []) {
            return;
        }

        if ($vendor->wasChanged('is_active')) {
            DB::table('vendor_admins')->where('vendor_id', $vendor->id)->increment('token_version');
        }

        $this->record('vendor.updated', $vendor, [
            'changed_fields' => array_values($changes),
            'is_active' => (bool) $vendor->is_active,
        ]);
    }

    public function deleted(Vendor $vendor): void
    {
        $this->record('vendor.deleted', $vendor);
    }

    private function record(string $event, Vendor $vendor, array $properties = []): void
    {
        $actor = Auth::guard('admin-api')->user() ?? Auth::guard('vendor-api')->user();
        $this->audit->recordTransactional(null, $event, $vendor, $properties, $actor);
    }
}
