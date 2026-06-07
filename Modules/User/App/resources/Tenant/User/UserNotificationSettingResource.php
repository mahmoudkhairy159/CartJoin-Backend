<?php

namespace Modules\User\App\resources\Tenant\User;

use Illuminate\Http\Resources\Json\JsonResource;

class UserNotificationSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'app_updates' => $this->app_updates,
            'user_id' => $this->user_id,

        ];
    }
}
