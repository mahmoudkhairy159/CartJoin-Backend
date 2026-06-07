<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Admin\ResignationRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\ResignationRequestTypeEnum;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Models\ResignationRequest;

class StoreResignationRequestRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'driver_id' => [
                'required',
                'exists:drivers,id',
                function ($attribute, $value, $fail) {
                    // Check if driver already has a pending resignation request
                    $hasPendingRequest = ResignationRequest::where('driver_id', $value)
                        ->where('status', ResignationRequestStatusEnum::PENDING->value)
                        ->exists();

                    if ($hasPendingRequest) {
                        $fail(__('hr::app.admin.resignation_requests.driver-has-pending-request'));
                    }
                }
            ],
            'last_working_day' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'resignation_type' => ['required', Rule::in(ResignationRequestTypeEnum::getValues())],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max
        ];
    }



    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422
        ], 422));
    }



    /**
     * Get the validated data with additional processing.
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Add default values
        $validated['status'] = \Modules\HR\App\Enums\ResignationRequestStatusEnum::PENDING->value;
        $validated['created_by_id'] = Auth::guard('admin-api')->id();
        $validated['created_by_type'] = Admin::class;

        return $validated;
    }
}
