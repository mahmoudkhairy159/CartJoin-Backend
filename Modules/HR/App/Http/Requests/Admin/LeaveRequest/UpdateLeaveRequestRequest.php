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
use Modules\HR\App\Enums\LeaveRequestTypeEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;

class UpdateLeaveRequestRequest extends FormRequest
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
            'type' => ['sometimes', 'required', Rule::in(LeaveTypeEnum::getValues())],
            'request_type' => ['sometimes', 'required', Rule::in(LeaveRequestTypeEnum::getValues())],

            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'required', 'date', 'after_or_equal:start_date'],

            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],

            'is_half_day' => ['boolean'],
            'total_days' => ['sometimes', 'required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'required', 'string', 'min:10', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10MB max
        ];
    }

    /**
     * Get validated data with time normalization and metadata.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        // Get the leave request being updated
        $leaveRequest = $this->route('leave_request');

        // Normalize times if present
        if (isset($data['start_time']) || isset($data['end_time'])) {
            $this->normalizeTimes($data, $leaveRequest);
        }

        // Add metadata
        $data['updated_by_id'] = Auth::guard('admin-api')->id();
        $data['updated_by_type'] = Admin::class;

        return $data;
    }

    /**
     * Normalize leave request times using appropriate dates.
     */
    protected function normalizeTimes(array &$data, $leaveRequest): void
    {
        // Combine start_time with start_date (from request or existing)
        if (isset($data['start_time'])) {
            $startDate = isset($data['start_date'])
                ? Carbon::parse($data['start_date'])->toDateString()
                : $leaveRequest->start_date->format('Y-m-d');
            
            $data['start_time'] = $this->combineDateTime($startDate, $data['start_time']);
        }

        // Combine end_time with end_date (from request or existing)
        if (isset($data['end_time'])) {
            $endDate = isset($data['end_date'])
                ? Carbon::parse($data['end_date'])->toDateString()
                : $leaveRequest->end_date->format('Y-m-d');
            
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
