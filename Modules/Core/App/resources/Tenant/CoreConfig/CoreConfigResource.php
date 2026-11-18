<?php

declare(strict_types=1);

namespace Modules\Core\App\resources\Tenant\CoreConfig;

use Illuminate\Http\Resources\Json\JsonResource;

class CoreConfigResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return parent::toArray($request);
    }
}
