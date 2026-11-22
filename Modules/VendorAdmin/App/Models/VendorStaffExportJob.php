<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Vendor\App\Enums\VendorExportJobStatus;

final class VendorStaffExportJob extends Model
{
    protected $fillable = [
        'public_id', 'requester_id', 'vendor_id', 'tenant_id', 'status', 'filters', 'chunk_size', 'row_count', 'expires_at',
    ];

    protected $casts = [
        'status' => VendorExportJobStatus::class,
        'filters' => 'array',
        'expires_at' => 'immutable_datetime',
    ];

    public function artifactPath(): string
    {
        $scope = $this->vendor_id === null ? 'platform' : 'vendor-'.$this->vendor_id;

        return 'vendor_staff_exports/'.$scope.'/'.$this->public_id.'.xlsx';
    }
}
