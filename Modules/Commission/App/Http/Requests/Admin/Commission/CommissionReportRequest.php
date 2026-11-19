<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Admin\Commission;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CommissionReportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'min:1', 'exists:tenants,id'],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
