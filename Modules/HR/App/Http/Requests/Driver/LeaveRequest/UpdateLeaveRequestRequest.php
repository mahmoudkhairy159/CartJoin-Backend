<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Driver\LeaveRequest;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateLeaveRequestRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'type' => [
                'sometimes',
                function ($attribute, $value, $fail) {
                    $isHalfDay = $this->input('is_half_day');
                    if ($isHalfDay) {
                        // Assume TIME_OFF = 2 is the time off type, update if necessary
                        if ((int) $value !== \Modules\HR\App\Enums\LeaveTypeEnum::TIME_OFF->value) {
                            $fail(__('hr::app.leave_requests.time_off_type_required_for_half_day'));
                        }
                    }
                    if ($value !== null && ! in_array((int) $value, \Modules\HR\App\Enums\LeaveRequestTypeEnum::getValues(), true)) {
                        $fail(__('validation.in'));
                    }
                },
            ],
            'request_type' => [
                'sometimes',
                function ($attribute, $value, $fail) {
                    $type = $this->input('type');
                    if ((int) $type === \Modules\HR\App\Enums\LeaveTypeEnum::LEAVE->value) { // 1 means "Leave"
                        if (is_null($value) || $value === '') {
                            $fail(__('validation.required', ['attribute' => __('hr::app.leave_requests.request_type')]));
                        } elseif (! in_array((int) $value, \Modules\HR\App\Enums\LeaveRequestTypeEnum::getValues(), true)) {
                            $fail(__('validation.in'));
                        }
                    }
                },
            ],
            'start_date' => ['sometimes', 'required', 'date', 'after_or_equal:today'],
            'end_date' => ['sometimes', 'required', 'date', 'after_or_equal:start_date'],
            'start_time' => ['required_if:is_half_day,1', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:is_half_day,1', 'nullable', 'date_format:H:i', 'after:start_time'],
            'is_half_day' => ['sometimes', 'boolean'],
            'total_days' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'min:10', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'start_date.required' => __('hr::app.leave_requests.validation.start_date.required'),
            'start_date.date' => __('hr::app.leave_requests.validation.start_date.date'),
            'start_date.after_or_equal' => __('hr::app.leave_requests.validation.start_date.after_or_equal'),
            'end_date.required' => __('hr::app.leave_requests.validation.end_date.required_if'),
            'end_date.date' => __('hr::app.leave_requests.validation.end_date.date'),
            'end_date.after_or_equal' => __('hr::app.leave_requests.validation.end_date.after_or_equal'),
            'start_time.date_format' => __('hr::app.leave_requests.validation.start_time.date_format'),
            'start_time.required_if' => __('hr::app.leave_requests.validation.start_time.required_if'),
            'end_time.date_format' => __('hr::app.leave_requests.validation.end_time.date_format'),
            'end_time.after' => __('hr::app.leave_requests.validation.end_time.after'),
            'end_time.required_if' => __('hr::app.leave_requests.validation.end_time.required_if'),
            'total_days.integer' => __('hr::app.leave_requests.validation.total_days.integer'),
            'total_days.min' => __('hr::app.leave_requests.validation.total_days.min'),
            'reason.string' => __('hr::app.leave_requests.validation.reason.string'),
            'reason.min' => __('hr::app.leave_requests.validation.reason.min'),
            'reason.max' => __('hr::app.leave_requests.validation.reason.max'),
            'attachment.file' => __('hr::app.leave_requests.validation.attachment.file'),
            'attachment.mimes' => __('hr::app.leave_requests.validation.attachment.mimes'),
            'attachment.max' => __('hr::app.leave_requests.validation.attachment.max'),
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
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }

    /**
     * Get the validated data with additional processing.
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Get the leave request being updated
        $leaveRequest = $this->route('leave_request');

        // Concatenate time with date for proper datetime storage
        if (isset($validated['start_time'])) {
            $startDate = $validated['start_date'] ?? $leaveRequest->start_date->format('Y-m-d');
            $validated['start_time'] = $startDate . ' ' . $validated['start_time'];
        }

        if (isset($validated['end_time'])) {
            $endDate = $validated['end_date'] ?? $leaveRequest->end_date->format('Y-m-d');
            $validated['end_time'] = $endDate . ' ' . $validated['end_time'];
        }

        return $validated;
    }
}