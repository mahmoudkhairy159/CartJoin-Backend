<?php

namespace Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRejectReasonEnum;

class RejectMaintenanceRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reject_reason' => ['required', 'integer', Rule::in(MaintenanceRejectReasonEnum::values())],
            'notes' => ['nullable', 'string'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('maintenance::app.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}

