<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Enums\TenantBranchStatus;

final class TenantBranchLifecycleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in(array_column(TenantBranchStatus::cases(), 'value'))],
            'reason' => ['required', 'string', 'max:500'],
            'is_default' => ['sometimes', 'accepted'],
            'is_pickup_point' => ['sometimes', 'boolean'],
            'working_hours' => ['sometimes', 'array', 'max:7'],
            'working_hours.*' => ['array:day,opens_at,closes_at'],
            'working_hours.*.day' => ['required', 'integer', 'between:1,7', 'distinct'],
            'working_hours.*.opens_at' => ['required', 'date_format:H:i'],
            'working_hours.*.closes_at' => ['required', 'date_format:H:i', 'after:working_hours.*.opens_at'],
        ];
    }
}
