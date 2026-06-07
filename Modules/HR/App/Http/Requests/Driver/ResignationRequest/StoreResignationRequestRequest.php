<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Driver\ResignationRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Enums\AttachmentTypeEnum;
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
            'last_working_day' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'resignation_type' => ['required', 'integer', 'in:' . implode(',', ResignationRequestTypeEnum::getValues())],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Check if driver already has a pending resignation request
            $driverId = Auth::guard('driver-api')->id();
            $hasPendingRequest = ResignationRequest::where('driver_id', $driverId)
                ->where('status', ResignationRequestStatusEnum::PENDING->value)
                ->exists();

            if ($hasPendingRequest) {
                $validator->errors()->add(
                    'driver_id',
                    __('hr::app.driver.resignation_requests.you-have-pending-request')
                );
            }
        });
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'last_working_day.required' => 'The last working day is required.',
            'last_working_day.date' => 'The last working day must be a valid date.',
            'last_working_day.after_or_equal' => 'The last working day must be today or a future date.',
            'reason.required' => 'The reason is required.',
            'reason.string' => 'The reason must be a string.',
            'reason.min' => 'The reason must be at least 10 characters.',
            'reason.max' => 'The reason must not exceed 1000 characters.',
            'resignation_type.required' => 'The resignation type is required.',
            'resignation_type.integer' => 'The resignation type must be an integer.',
            'resignation_type.in' => 'The selected resignation type is invalid.',
            'attachment.file' => 'The attachment must be a file.',
            'attachment.mimes' => 'The attachment must be a file of type: pdf, jpg, jpeg, png.',
            'attachment.max' => 'The attachment must not be greater than 10MB.',
        ];
    }

    /**
     * Get custom attribute names for validator errors.
     */
    public function attributes(): array
    {
        return [
            'last_working_day' => 'last working day',
            'resignation_type' => 'resignation type',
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
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Convert resignation_type to integer if it's a string
        if ($this->has('resignation_type') && is_string($this->resignation_type)) {
            $this->merge([
                'resignation_type' => (int) $this->resignation_type
            ]);
        }
    }

    /**
     * Get the validated data with additional processing.
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Add default values
        $validated['status'] = \Modules\HR\App\Enums\ResignationRequestStatusEnum::PENDING->value;

        // Set attachment type if attachment is provided
        if ($this->hasFile('attachment')) {
            $extension = $this->file('attachment')->getClientOriginalExtension();
            $validated['attachment_type'] = $extension === 'pdf'
                ? AttachmentTypeEnum::PDF->value
                : AttachmentTypeEnum::IMAGE->value;
        }

        return $validated;
    }
}
