<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Driver\Emergency;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Maintenance\App\Enums\Emergency\EmergencyPriority;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;
use Modules\Maintenance\App\Models\Emergency;
use Modules\Trip\App\Enums\TripStatusEnum;
use Modules\Trip\App\Models\Trip;

class SubmitEmergencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'trip_id' => [
                'required',
                'integer',
                'exists:trips,id',
                function ($attribute, $value, $fail) {
                    $driver = Auth::guard('driver-api')->user();
                    if (! $driver) {
                        $fail(__('maintenance::app.validation.driver_not_authenticated'));

                        return;
                    }

                    $trip = Trip::find($value);
                    if (! $trip) {
                        $fail(__('maintenance::app.validation.trip_not_found'));

                        return;
                    }

                    if ($trip->driver_id !== $driver->id) {
                        $fail(__('maintenance::app.emergency.driver_not_assigned_to_trip'));

                        return;
                    }

                    $allowedStatuses = [
                        TripStatusEnum::SCHEDULED->value,
                        TripStatusEnum::IN_PROGRESS->value,
                    ];

                    if (! in_array($trip->status->value, $allowedStatuses, true)) {
                        $fail(__('maintenance::app.validation.trip_must_be_scheduled_or_in_progress'));

                        return;
                    }
                },
            ],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'type' => ['required', 'integer', Rule::in(EmergencyType::values())],
            'description' => ['required', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', 'integer', Rule::in(EmergencyPriority::values())],
            'attachment' => [
                'nullable',
                new PresignedOrUploadedFile(
                    mimeTypes: PresignedUploadConstants::ALLOWED_EMERGENCY_ATTACHMENT_MIME_TYPES,
                    maxKilobytes: 2048,
                    tempDirectory: Emergency::FILES_DIRECTORY,
                ),
            ],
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
