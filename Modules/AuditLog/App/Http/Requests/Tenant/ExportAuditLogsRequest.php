<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests\Tenant;

use Modules\AuditLog\App\Http\Requests\AuditFiltersRequest;

class ExportAuditLogsRequest extends AuditFiltersRequest
{
    // Tenant scope comes exclusively from the authenticated workspace.
}
