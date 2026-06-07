<?php

namespace Modules\Driver\App\resources\Driver\Driver;

use Illuminate\Http\Resources\Json\JsonResource;

class DriverNotificationSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'app_updates' => $this->app_updates,
            'driver_id' => $this->driver_id,

        ];
    }
}