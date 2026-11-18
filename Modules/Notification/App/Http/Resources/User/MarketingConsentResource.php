<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MarketingConsentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
