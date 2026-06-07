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

class UpdateResignationRequestRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'last_working_day' => ['sometimes', 'required', 'date', 'after_or_equal:today'],
            'reason' => ['sometimes', 'required', 'string', 'min:10', 'max:1000'],
            'resignation_type' => ['sometimes', 'required', Rule::in(ResignationRequestTypeEnum::getValues())],
            'status' => ['sometimes', 'required', Rule::in(ResignationRequestStatusEnum::getValues())],
            'hr_comments' => ['nullable', 'string', 'max:1000'],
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


        if (isset($validated['status'])) {
            // Cast status to int since it comes as string from request
            $statusValue = (int) $validated['status'];
            $status = ResignationRequestStatusEnum::from($statusValue);
            if (in_array($status, [ResignationRequestStatusEnum::APPROVED, ResignationRequestStatusEnum::REJECTED])) {
                $validated['reviewed_at'] = now();
                $validated['reviewed_by'] = Auth::guard('admin-api')->id();
            }
            // Set the integer value for the model update
            $validated['status'] = $statusValue;
        }

        $validated['updated_by_id'] = Auth::guard('admin-api')->id();
        $validated['updated_by_type'] = Admin::class;

        return $validated;
    }
}
