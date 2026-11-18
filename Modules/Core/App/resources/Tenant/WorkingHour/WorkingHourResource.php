<?php

declare(strict_types=1);

namespace Modules\Core\App\resources\Tenant\WorkingHour;

use Illuminate\Http\Resources\Json\JsonResource;

class WorkingHourResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'day' => $this->day,
            'day_name' => $this->day->label(),
            'is_open' => $this->is_open,
            'slots' => $this->when($this->is_open, function () {
                return $this->slots->map(function ($slot) {
                    return [
                        'id' => $slot->id,
                        'from' => $slot->start_time,
                        'to' => $slot->end_time,
                    ];
                });
            }, []),
        ];
    }
}
