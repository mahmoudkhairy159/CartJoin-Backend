<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Tenant\Reminder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReviewReminderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
