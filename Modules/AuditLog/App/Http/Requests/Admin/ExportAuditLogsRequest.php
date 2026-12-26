<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests\Admin;

use Modules\AuditLog\App\Http\Requests\AuditFiltersRequest;

class ExportAuditLogsRequest extends AuditFiltersRequest
{
    public function rules(): array
    {
        $rules = parent::rules() + [
            'tenantId' => ['sometimes', 'integer', 'min:1'],
            'tenant_id' => ['sometimes', 'integer', 'min:1'],
        ];
        if ($this->has(['tenantId', 'tenant_id'])) {
            $rules['tenant_id'][] = 'same:tenantId';
        }

        return $rules;
    }

    public function filters(): array
    {
        $filters = parent::filters();
        if (isset($filters['tenant_id'])) {
            $filters['tenantId'] = $filters['tenant_id'];
            unset($filters['tenant_id']);
        }

        return $filters;
    }
}
