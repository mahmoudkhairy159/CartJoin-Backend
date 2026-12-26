<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests\Tenant;

final class ListAuditLogsRequest extends ExportAuditLogsRequest
{
    public function rules(): array
    {
        return parent::rules() + $this->paginationRules();
    }
}
