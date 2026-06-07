<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantContract;

class TenantContractObserver
{
    public function creating(TenantContract $tenantContract): void
    {
        if (Auth::guard('admin-api')->check()) {
            $tenantContract->created_by = Auth::guard('admin-api')->id();
        }

        if (empty($tenantContract->code)) {
            $tenantContract->code = $this->generateUniqueCode($tenantContract);
        }
    }

    public function updating(TenantContract $tenantContract): void
    {
        if (Auth::guard('admin-api')->check()) {
            $tenantContract->updated_by = Auth::guard('admin-api')->id();
        }
    }

    private function generateUniqueCode(TenantContract $tenantContract): string
    {
        $slugPart = 'CON';
        if ($tenantContract->tenant_id !== null) {
            $tenant = Tenant::query()->find($tenantContract->tenant_id);
            if ($tenant !== null) {
                $slugPart = strtoupper(Str::slug($tenant->slug ?? '', '-'));
                if ($slugPart === '') {
                    $slugPart = 'CON-' . $tenant->id;
                }
            }
        }

        $prefix = 'CON-' . $slugPart . '-';
        $n = 1;
        do {
            $code = $prefix . $n;
            $n++;
        } while (TenantContract::where('code', $code)->exists());

        return $code;
    }
}
