<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Driver\MaintenanceRoute;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Maintenance\App\Models\MaintenanceRoute;

class StartMaintenanceRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_kilometers' => ['required', 'integer', 'min:0'],
            'start_odometer_image' => [
                'required',
                new PresignedOrUploadedFile(maxKilobytes: 15000, tempDirectory: MaintenanceRoute::FILES_DIRECTORY),
            ],
        ];
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('maintenance::app.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
