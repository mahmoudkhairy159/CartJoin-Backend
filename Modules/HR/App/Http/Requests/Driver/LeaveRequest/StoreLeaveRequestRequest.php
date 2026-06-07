<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Driver\LeaveRequest;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Models\Driver;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveRequestTypeEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;
use Modules\HR\App\Models\LeaveRequest;

class StoreLeaveRequestRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'type' => [
                'required',
                function ($attribute, $value, $fail) {
                    // If is_half_day is true, the type should be TIME_OFF (time off)
                    $isHalfDay = $this->input('is_half_day');
                    if ($isHalfDay) {
                        // Assume TIME_OFF = 2 is the time off type, update if necessary
                        if ((int) $value !== LeaveTypeEnum::TIME_OFF->value) {
                            $fail(__('hr::app.leave_requests.time_off_type_required_for_half_day'));
                        }
                    }
                    if (! in_array((int) $value, LeaveRequestTypeEnum::getValues(), true)) {
                        $fail(__('validation.in'));
                    }
                },
            ],
            'request_type' => [
                function ($attribute, $value, $fail) {
                    $type = $this->input('type');
                    if ((int) $type === LeaveTypeEnum::LEAVE->value) { // 1 means "Leave"
                        if (is_null($value) || $value === '') {
                            $fail(__('validation.required', ['attribute' => __('hr::app.leave_requests.request_type')]));
                        } elseif (! in_array((int) $value, LeaveRequestTypeEnum::getValues(), true)) {
                            $fail(__('validation.in'));
                        }
                    }
                },
            ],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required_if:type,' . LeaveTypeEnum::LEAVE->value, 'date', 'after_or_equal:start_date'],
            'start_time' => ['required_if:type,' . LeaveTypeEnum::TIME_OFF->value, 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:type,' . LeaveTypeEnum::TIME_OFF->value, 'nullable', 'date_format:H:i', 'after:start_time'],
            'is_half_day' => ['nullable', 'boolean'],
            'total_days' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'min:10', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max // 10MB max
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $driverId = Auth::guard('driver-api')->id();
            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date') ?: $startDate;

            if ($driverId && $startDate && $endDate) {
                $type = $this->input('type');
                if ((int) $type === LeaveTypeEnum::TIME_OFF->value) {
                    // For time off, any existing request on the same day should block a new request
                    $hasOverlappingRequest = LeaveRequest::where('driver_id', $driverId)
                        ->whereIn('status', [LeaveRequestStatusEnum::PENDING->value, LeaveRequestStatusEnum::APPROVED->value])
                        // ->where('type', LeaveTypeEnum::TIME_OFF->value)
                        ->where(function ($query) use ($startDate, $endDate) {
                            $query->whereDate('start_date', $startDate)
                                ->orWhere(function ($q) use ($startDate, $endDate) {
                                    $q->where('start_date', '<=', $startDate)
                                        ->where('end_date', '>=', $endDate);
                                });
                        })
                        ->first();
                } else {
                    // For other leave types, check if there is overlapping leave requests
                    // Two date ranges overlap if: new_start <= existing_end AND new_end >= existing_start
                    $hasOverlappingRequest = LeaveRequest::where('driver_id', $driverId)
                        ->whereIn('status', [LeaveRequestStatusEnum::PENDING->value, LeaveRequestStatusEnum::APPROVED->value])
                        ->where(function ($query) use ($startDate, $endDate) {
                            $query->where(function ($q) use ($startDate) {
                                // Check if the new start_date falls within any existing request
                                $q->where('start_date', '<=', $startDate)
                                    ->where('end_date', '>=', $startDate);
                            })->orWhere(function ($q) use ($endDate) {
                                // Check if the new end_date falls within any existing request
                                $q->where('start_date', '<=', $endDate)
                                    ->where('end_date', '>=', $endDate);
                            })->orWhere(function ($q) use ($startDate, $endDate) {
                                // Check if the new request completely encloses an existing request
                                $q->where('start_date', '>=', $startDate)
                                    ->where('end_date', '<=', $endDate);
                            });
                        })
                        ->exists();
                }

                if ($hasOverlappingRequest) {
                    $validator->errors()->add(
                        'dates',
                        __('hr::app.leave_requests.you-have-overlapping-request')
                    );
                }
            }
        });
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
            'end_date.required_if' => __('hr::app.leave_requests.validation.end_date.required_if'),
            'end_date.date' => __('hr::app.leave_requests.validation.end_date.date'),
            'end_date.after_or_equal' => __('hr::app.leave_requests.validation.end_date.after_or_equal'),
            'start_time.date_format' => __('hr::app.leave_requests.validation.start_time.date_format'),
            'start_time.required_if' => __('hr::app.leave_requests.validation.start_time.required_if'),
            'end_time.date_format' => __('hr::app.leave_requests.validation.end_time.date_format'),
            'end_time.after' => __('hr::app.leave_requests.validation.end_time.after'),
            'end_time.required_if' => __('hr::app.leave_requests.validation.end_time.required_if'),
            'total_days.required' => __('hr::app.leave_requests.validation.total_days.required'),
            'total_days.integer' => __('hr::app.leave_requests.validation.total_days.integer'),
            'total_days.min' => __('hr::app.leave_requests.validation.total_days.min'),
            'reason.required' => __('hr::app.leave_requests.validation.reason.required'),
            'reason.string' => __('hr::app.leave_requests.validation.reason.string'),
            'reason.min' => __('hr::app.leave_requests.validation.reason.min'),
            'reason.max' => __('hr::app.leave_requests.validation.reason.max'),
            'request_type.required' => __('hr::app.leave_requests.validation.request_type.required'),
            'request_type.integer' => __('hr::app.leave_requests.validation.request_type.integer'),
            'request_type.in' => __('hr::app.leave_requests.validation.request_type.in'),
            'attachment.file' => __('hr::app.leave_requests.validation.attachment.file'),
            'attachment.mimes' => __('hr::app.leave_requests.validation.attachment.mimes'),
            'attachment.max' => __('hr::app.leave_requests.validation.attachment.max'),
        ];
    }

    /**
     * Get custom attribute names for validator errors.
     */
    public function attributes(): array
    {
        return [
            'request_type' => 'request type',
            'start_date' => 'start date',
            'end_date' => 'end date',
            'start_time' => 'start time',
            'end_time' => 'end time',
            'total_days' => 'total days',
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
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }

    /**
     * Get the validated data with additional processing.
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Concatenate time with date for proper datetime storage
        if (isset($validated['start_time']) && isset($validated['start_date'])) {
            $validated['start_time'] = $validated['start_date'] . ' ' . $validated['start_time'];
        }

        if (isset($validated['end_time']) && isset($validated['end_date'])) {
            $validated['end_time'] = $validated['end_date'] . ' ' . $validated['end_time'];
        }

        // Add default values
        $validated['status'] = LeaveRequestStatusEnum::PENDING->value;
        $validated['created_by_id'] = Auth::guard('driver-api')->id();
        $validated['created_by_type'] = Driver::class;

        return $validated;
    }
}