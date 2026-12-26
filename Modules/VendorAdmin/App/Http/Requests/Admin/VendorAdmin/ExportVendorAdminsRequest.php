<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin;

use Modules\VendorAdmin\App\Http\Requests\VendorStaffExportRequest;

final class ExportVendorAdminsRequest extends VendorStaffExportRequest
{
    protected const IDS = ['roleId', 'vendorId'];

    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }
}
