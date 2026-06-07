<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Driver\ServiceRoute;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteTypeEnum;
use Modules\Maintenance\App\Models\ServiceRoute;

class StartServiceRouteRequest extends FormRequest
{
    private $message;

    public function __construct()
    {
        parent::__construct();
        $this->message = __('maintenance::app.validation.validation_error');
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'integer', Rule::in(ServiceRouteTypeEnum::values())],
            'destination_id' => [
                'required_unless:type,'.ServiceRouteTypeEnum::CARWASH->value,
                'integer',
                function ($attribute, $value, $fail) {
                    $type = request()->input('type');
                    if ($type === null) {
                        return;
                    }

                    $typeEnum = ServiceRouteTypeEnum::fromValue((int) $type);
                    if ($typeEnum === null) {
                        return;
                    }

                    $modelClass = $typeEnum->destinationModelClass();
                    if (! class_exists($modelClass)) {
                        return;
                    }

                    $table = (new $modelClass)->getTable();
                    $exists = \Illuminate\Support\Facades\DB::table($table)
                        ->where('id', $value)
                        ->exists();

                    if (! $exists) {

                        $this->message = __('maintenance::app.validation.destination_not_exists_for_type');
                        $fail(['destination_id' => __('maintenance::app.validation.destination_not_exists_for_type')]);
                    }
                },
            ],

            'start_kilometers' => ['required', 'integer', 'min:0'],
            'start_fuel_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'start_latitude' => ['required', 'numeric'],
            'start_longitude' => ['required', 'numeric'],
            'end_latitude' => ['required_if:type,'.ServiceRouteTypeEnum::CARWASH->value, 'numeric'],
            'end_longitude' => ['required_if:type,'.ServiceRouteTypeEnum::CARWASH->value, 'numeric'],
            'start_odometer_image' => [
                'required',
                new PresignedOrUploadedFile(maxKilobytes: 15000, tempDirectory: ServiceRoute::FILES_DIRECTORY),
            ],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => $this->message,
            'statusCode' => 422,
        ], 422));
    }
}
