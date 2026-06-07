<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Admin\LeaveRequest;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Enums\DriverStatus;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveRequestTypeEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;
use Modules\HR\App\Models\LeaveRequest;

class StoreLeaveRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules.
     */
    public function rules(): array
    {
        return [
            'driver_id' => [
                'required',
                Rule::exists('drivers', 'id')->where('status', DriverStatus::ACTIVE->value),
            ],

            'type' => [
                'required',
                function ($attribute, $value, $fail) {
                    // If is_half_day is true, the type should be TIME_OFF (time off)
                    $isHalfDay = $this->input('is_half_day');
                    if ($isHalfDay) {
                        if ((int) $value !== LeaveTypeEnum::TIME_OFF->value) {
                            $fail(__('hr::app.leave_requests.time_off_type_required_for_half_day'));
                        }
                    }
                    if (!in_array((int) $value, LeaveTypeEnum::getValues(), true)) {
                        $fail(__('validation.in'));
                    }
                },
            ],

            'request_type' => [
                function ($attribute, $value, $fail) {
                    $type = $this->input('type');
                    if ((int) $type === LeaveTypeEnum::LEAVE->value) {
                        if (is_null($value) || $value === '') {
                            $fail(__('validation.required', ['attribute' => __('hr::app.leave_requests.request_type')]));
                        } elseif (!in_array((int) $value, LeaveRequestTypeEnum::getValues(), true)) {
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
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max
        ];
    }

    /**
     * Get validated data with time normalization and default values.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        // Normalize times if present
        if (!empty($data['start_date'])) {
            $this->normalizeTimes($data);
        }

        // Add default values
        $data['status'] = LeaveRequestStatusEnum::PENDING->value;
        $data['created_by_id'] = Auth::guard('admin-api')->id();
        $data['created_by_type'] = Admin::class;

        return $data;
    }

    /**
     * Normalize leave request times using start_date.
     */
    protected function normalizeTimes(array &$data): void
    {
        $date = Carbon::parse($data['start_date'])->toDateString();

        // Combine start_time with start_date
        if (!empty($data['start_time'])) {
            $data['start_time'] = $this->combineDateTime($date, $data['start_time']);
        }

        // Combine end_time with end_date (or start_date if end_date not present for time-off)
        if (!empty($data['end_time'])) {
            $endDate = !empty($data['end_date'])
                ? Carbon::parse($data['end_date'])->toDateString()
                : $date;
            $data['end_time'] = $this->combineDateTime($endDate, $data['end_time']);
        }
    }

    /**
     * Combine date and time safely.
     */
    protected function combineDateTime(string $date, mixed $time): string
    {
        try {
            return Carbon::parse($time)
                ->setDateFrom(Carbon::parse($date))
                ->toDateTimeString();
        } catch (\Throwable $e) {
            return (string) $time;
        }
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $driverId = $this->input('driver_id');
            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date');

            if ($driverId && $startDate && $endDate) {
                // Check if driver already has overlapping leave request
                $hasOverlappingRequest = LeaveRequest::where('driver_id', $driverId)
                    ->where('status', LeaveRequestStatusEnum::PENDING->value)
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

                if ($hasOverlappingRequest) {
                    $validator->errors()->add(
                        'driver_id',
                        __('hr::app.leave_requests.driver-has-overlapping-request')
                    );
                }
            }
        });
    }

    /**
     * Handle failed validation.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation Error',
            'errors' => $validator->errors(),
            'statusCode' => 422,
        ], 422));
    }
}
