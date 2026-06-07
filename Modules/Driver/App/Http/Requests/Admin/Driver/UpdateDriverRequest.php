<?php

namespace Modules\Driver\App\Http\Requests\Admin\Driver;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Driver\App\Enums\DriverGender;
use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;
use Modules\Driver\App\Enums\DriverStatus;

class UpdateDriverRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $driverId = $this->route('id');

        return [
            'name' => [
                'required',
                'min:3',
                'max:100',
                'regex:/^[\pL\s]+$/u',
            ],
            'image' => [
                'nullable',
                'image',
                'mimes:jpeg,png',
                'max:5048',
            ],
            'email' => [
                'nullable',
                'email',
                Rule::unique('drivers', 'email')->ignore($driverId),
            ],
            'phone' => [
                'required',
                function ($attribute, $value, $fail) use ($driverId) {
                    if (empty($value)) {
                        return $fail(__('driver::validation.phone.required'));
                    }

                    if (! preg_match('/^\+[0-9]{10,15}$/', $value)) {
                        if (! preg_match('/^\+/', $value) || ! preg_match('/^\+\d+$/', $value)) {
                            return $fail(__('driver::validation.phone.format'));
                        } elseif (preg_match('/^\+(\d{0,9}|\d{16,})$/', $value)) {
                            return $fail(__('driver::validation.phone.length'));
                        } else {
                            return $fail(__('driver::validation.phone.format'));
                        }
                    }

                    $query = DB::table('drivers')->where('phone', $value)->where('id', '!=', $driverId);
                    if ($query->exists()) {
                        $fail(__('driver::validation.phone.unique'));
                    }
                },
            ],
            'status' => [
                'required',
                Rule::in(DriverStatus::values()),
            ],
            'bio' => [
                'sometimes',
                'nullable',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        $length = mb_strlen($value);
                        if ($length < 50) {
                            $fail(__('driver::validation.bio.min'));
                        } elseif ($length > 500) {
                            $fail(__('driver::validation.bio.max'));
                        }
                    }
                },
            ],

            'address' => [
                'sometimes',
                'nullable',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        $length = mb_strlen($value);
                        if ($length < 1) {
                            $fail(__('driver::validation.address.min'));
                        } elseif ($length > 500) {
                            $fail(__('driver::validation.address.max'));
                        }
                    }
                },
            ],

            'address_latitude' => [
                'sometimes',
                'nullable',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        if (! is_numeric($value) || floatval($value) < -90 || floatval($value) > 90) {
                            $fail(__('driver::app.validation.invalid_coordinates_format'));
                        }
                    }
                },
            ],
            'address_longitude' => [
                'sometimes',
                'nullable',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        if (! is_numeric($value) || floatval($value) < -180 || floatval($value) > 180) {
                            $fail(__('driver::app.validation.invalid_coordinates_format'));
                        }
                    }
                },
            ],

            'parking_address' => [
                'sometimes',
                'string',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        $length = mb_strlen($value);
                        if ($length < 5) {
                            $fail(__('driver::validation.parking_address.min'));
                        } elseif ($length > 255) {
                            $fail(__('driver::validation.parking_address.max'));
                        }
                    }
                },
            ],
            'parking_latitude' => [
                'sometimes',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        if (! is_numeric($value) || floatval($value) < -90 || floatval($value) > 90) {
                            $fail(__('driver::app.validation.invalid_parking_latitude_format'));
                        }
                    }
                },
            ],
            'parking_longitude' => [
                'sometimes',
                function ($attribute, $value, $fail) {
                    if (! is_null($value)) {
                        if (! is_numeric($value) || floatval($value) < -180 || floatval($value) > 180) {
                            $fail(__('driver::app.validation.invalid_parking_longitude_format'));
                        }
                    }
                },
            ],

            'gender' => [
                'required',
                Rule::in(DriverGender::values()),
            ],
            'nationality' => [
                'nullable',
                'exists:countries,id',
            ],
            'national_id' => [
                'sometimes',
                'integer',
                function ($attribute, $value, $fail) use ($driverId) {
                    if (! is_numeric($value) || (! preg_match('/^\d{14}$|^\d{16}$/', $value))) {
                        $fail(__('driver::validation.national_id.digits'));
                    }
                    $exists = DB::table('driver_profiles')
                        ->where('national_id', $value)
                        ->where('driver_id', '!=', $driverId)
                        ->exists();

                    if ($exists) {
                        $fail(__('driver::validation.national_id.unique'));
                    }
                },
            ],
            'birthday' => [
                'sometimes',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    try {
                        $birthday = Carbon::createFromFormat('Y-m-d', $value);
                        $age = $birthday->diffInYears(now());
                        if ($age < 18) {
                            $fail(__('driver::validation.birthday.min_age'));
                        }
                    } catch (\Exception $e) {
                        $fail(__('driver::validation.birthday.invalid'));
                    }
                },
            ],
            'additional_contact_number' => [
                'nullable',
                'regex:/^\+?\d{8,15}$/',
            ],
            'emergency_contact' => [
                'nullable',
                'regex:/^\+?\d{8,15}$/',
            ],
            'alternate_number' => [
                'nullable',
                'regex:/^\+?\d{8,15}$/',
            ],
            'license_image' => [
                'nullable',
                'image',
                'mimes:jpeg,png',
                'max:5048',
            ],
            'license_number' => [
                'required',
                'regex:/^\d{14,16}$/',
                function ($attribute, $value, $fail) use ($driverId) {
                    if (empty($value)) {
                        return $fail(__('driver::validation.license_number.required'));
                    }
                    $exists = DB::table('driver_licenses')
                        ->where('license_number', $value)
                        ->where('driver_id', '!=', $driverId)
                        ->exists();

                    if ($exists) {
                        $fail(__('driver::validation.license_number.unique'));
                    }
                },
            ],
            'issue_date' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    try {
                        $issueDate = Carbon::createFromFormat('Y-m-d', $value);
                        if ($issueDate->isFuture()) {
                            $fail(__('driver::validation.issue_date.future'));
                        }
                    } catch (\Exception $e) {
                        $fail(__('driver::validation.issue_date.invalid'));
                    }
                },
            ],
            'expiry_date' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    try {
                        $expiryDate = Carbon::createFromFormat('Y-m-d', $value);
                        $issueDateInput = request()->input('issue_date');

                        if ($expiryDate->isPast()) {
                            $fail(__('driver::validation.expiry_date.past'));

                            return;
                        }

                        if ($issueDateInput) {
                            try {
                                $issueDate = Carbon::createFromFormat('Y-m-d', $issueDateInput);
                                if ($expiryDate <= $issueDate) {
                                    $fail(__('driver::validation.expiry_date.before_issue'));
                                }
                            } catch (\Exception $e) {
                                // Skip if issue date is invalid
                            }
                        }
                    } catch (\Exception $e) {
                        $fail(__('driver::validation.expiry_date.invalid'));
                    }
                },
            ],
            'class' => [
                'sometimes',
                'array',
                'min:1',
            ],
            'class.*' => [
                'integer',
                Rule::in(DriverLicenseClass::values()),
            ],
            'plate_type' => [
                'sometimes',
                'array',
                'min:1',
            ],
            'plate_type.*' => [
                'integer',
                Rule::in(DriverLicensePlateType::values()),
            ],
            'home_area' => [
                'sometimes',
                'integer',
                'exists:cities,id',
            ],
            'authority' => [
                'nullable',
                'sometimes',
                'regex:/^[\pL\pN\s]+$/u',
            ],
            'blocked' => [
                'nullable',
                'in:1,0',
            ],
            'password' => [
                'nullable',
                'min:8',
                'confirmed',
                function ($attribute, $value, $fail) {
                    if (! empty($value)) {
                        if (
                            ! preg_match('/[A-Z]/', $value) ||
                            ! preg_match('/[a-z]/', $value) ||
                            ! preg_match('/[0-9]/', $value) ||
                            ! preg_match('/[\W_]/', $value)
                        ) {
                            $fail(__('driver::validation.password.complexity'));
                        }
                    }
                },
            ],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'name' => __('driver::app.fields.name'),
            'image' => __('driver::app.fields.image'),
            'email' => __('driver::app.fields.email'),
            'phone' => __('driver::app.fields.phone'),
            'status' => __('driver::app.fields.status'),
            'bio' => __('driver::app.fields.bio'),
            'gender' => __('driver::app.fields.gender'),
            'nationality' => __('driver::app.fields.nationality'),
            'national_id' => __('driver::app.fields.national_id'),
            'birthday' => __('driver::app.fields.birthday'),
            'additional_contact_number' => __('driver::app.fields.additional_contact_number'),
            'emergency_contact' => __('driver::app.fields.emergency_contact'),
            'alternate_number' => __('driver::app.fields.alternate_number'),
            'license_image' => __('driver::app.fields.license_image'),
            'license_number' => __('driver::app.fields.license_number'),
            'issue_date' => __('driver::app.fields.issue_date'),
            'expiry_date' => __('driver::app.fields.expiry_date'),
            'class' => __('driver::app.fields.class'),
            'plate_type' => __('driver::app.fields.plate_type'),
            'home_area' => __('driver::app.fields.home_area'),
            'authority' => __('driver::app.fields.authority'),
            'blocked' => __('driver::app.fields.blocked'),
            'password' => __('driver::app.fields.password'),
            'address' => __('driver::app.fields.address'),
            'address_latitude' => __('driver::app.fields.address_latitude'),
            'address_longitude' => __('driver::app.fields.address_longitude'),
            'parking_address' => __('driver::app.fields.parking_address'),
            'parking_latitude' => __('driver::app.fields.parking_latitude'),
            'parking_longitude' => __('driver::app.fields.parking_longitude'),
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
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('driver::app.auth.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
