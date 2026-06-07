<?php

namespace Modules\Driver\App\resources\Driver\Driver;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;
use Modules\Vehicle\App\resources\Driver\Vehicle\VehicleResource;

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
            'username' => $this->username,
            'phone' => $this->phone,
            'email' => $this->email,
            'status' => $this->status,
            'blocked' => $this->blocked,
            'must_change_password' => (bool) $this->must_change_password,
            'verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'pending_phone' => $this->pending_phone,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'image_url' => $this->image_url,
            'preferred_locale' => $this->profile?->preferred_locale ?? 'ar',
            'registered_from' => $this->registered_from,
            'dark_mode' => $this->profile?->dark_mode ?? 0,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'rating' => number_format(round((float) $this->rating, 2), 2, '.', ''),
            'vehicle' => $this->whenLoaded('vehicle', function () {
                return new VehicleResource($this->vehicle);
            }),
            'license' => $this->whenLoaded('license', function () {
                $license = $this->license;

                return [
                    'id' => $license->id,
                    'image_url' => $license->image_url,
                    'license_number' => $license->license_number,
                    'issue_date' => $license->issue_date,
                    'expiry_date' => $license->expiry_date,
                    'plate_type' => FormatsDriverLicenseFields::formatPlateTypes($license->plate_type),
                    'license_class' => FormatsDriverLicenseFields::formatLicenseClasses($license->license_class),
                    'issuing_authority' => $license->issuing_authority,
                    'is_valid' => $license->is_valid,
                    'restrictions' => $license->restrictions,
                    'notes' => $license->notes,
                    'created_by' => $license->created_by,
                    'updated_by' => $license->updated_by,
                    'created_at' => $license->created_at,
                    'updated_at' => $license->updated_at,
                ];
            }),
            'profile' => $this->whenLoaded('profile', function () {
                $profile = $this->profile;

                return [
                    'id' => $profile->id,
                    'driver_id' => $profile->driver_id,
                    'preferred_locale' => $profile->preferred_locale,
                    'bio' => $profile->bio,
                    'preferences' => $profile->preferences,
                    'additional_information' => $profile->additional_information,
                    'date_of_birth' => $profile->date_of_birth,
                    'nationality' => [
                        'id' => $profile->nationality,
                        'name' => $profile->nationalityCountry?->name,
                    ],
                    'national_id' => $profile->national_id,
                    'address' => $profile->address,
                    'address_latitude' => $profile->address_latitude,
                    'address_longitude' => $profile->address_longitude,
                    'home_area' => $profile->home_area ? [
                        'id' => $profile->home_area,
                        'name' => $profile->homeArea?->name,
                    ] : null,
                    'parking_address' => $profile->parking_address ?? null,
                    'parking_latitude' => $profile->parking_latitude ?? null,
                    'parking_longitude' => $profile->parking_longitude ?? null,
                    'alternate_number' => $profile->alternate_number,
                    'emergency_contact' => $profile->emergency_contact,
                    'created_at' => $profile->created_at,
                    'updated_at' => $profile->updated_at,
                ];
            }),
        ];
    }
}
