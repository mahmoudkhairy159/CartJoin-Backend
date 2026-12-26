<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests\Admin;

final class ListAuditLogsRequest extends ExportAuditLogsRequest
{
    public function rules(): array
    {
        return parent::rules() + $this->paginationRules();
    }
}
