<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin;

use Modules\VendorAdmin\App\Http\Requests\VendorStaffExportRequest;

final class ExportVendorAdminsRequest extends VendorStaffExportRequest
{
    public function authorize(): bool
    {
        // The export service resolves vendor and workspace from the approved session.
        return $this->user('vendor-api') !== null;
    }
}
