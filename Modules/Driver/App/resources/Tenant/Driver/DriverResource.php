<?php

namespace Modules\Driver\App\resources\Tenant\Driver;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;

class DriverResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'status' => $this->status,
            'blocked' => $this->blocked,
            'verified_at' => $this->email_verified_at,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'image_url' => $this->image_url,
            'preferred_locale' => $this->profile?->preferred_locale,
            'dark_mode' => $this->profile?->dark_mode,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'last_login_at' => $this->last_login_at,
            'rating' => number_format(round((float) $this->rating, 2), 2, '.', ''),
            'license' => $this->whenLoaded('license', function () {
                return [
                    'id' => $this->license->id,
                    'image_url' => $this->license->image_url,
                    'license_number' => $this->license->license_number,
                    'issue_date' => $this->license->issue_date,
                    'expiry_date' => $this->license->expiry_date,
                    'plate_type' => FormatsDriverLicenseFields::formatPlateTypes($this->license->plate_type),
                    'issuing_authority' => $this->license->issuing_authority,
                    'license_class' => FormatsDriverLicenseFields::formatLicenseClasses($this->license->license_class),
                    'restrictions' => $this->license->restrictions,
                    'is_valid' => $this->license->is_valid,
                    'notes' => $this->license->notes,
                    'created_by' => $this->license->created_by,
                    'updated_by' => $this->license->updated_by,
                    'created_at' => $this->license->created_at,
                    'updated_at' => $this->license->updated_at,
                ];
            }),
            'profile' => $this->whenLoaded('profile', function () {
                return [
                    'id' => $this->profile->id,
                    'driver_id' => $this->profile->driver_id,
                    'preferred_locale' => $this->profile->preferred_locale,
                    'bio' => $this->profile->bio,
                    'preferences' => $this->profile->preferences,
                    'additional_information' => $this->profile->additional_information,
                    'date_of_birth' => $this->profile->date_of_birth,
                    'nationality' => $this->profile->nationality,
                    'national_id' => $this->profile->national_id,
                    'address' => $this->profile->address,
                    'alternate_number' => $this->profile->alternate_number,
                    'emergency_contact' => $this->profile->emergency_contact,
                    'created_at' => $this->profile->created_at,
                    'updated_at' => $this->profile->updated_at,
                ];
            }),
        ];
    }
}
