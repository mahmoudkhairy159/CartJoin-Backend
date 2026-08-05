<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ExpiringPointsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'buckets' => $this->resource['buckets'] ?? [],
        ];
    }
}
