<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Admin\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class AdminWebhookCollection extends ResourceCollection
{
    public function toArray(Request $request): array
    {
        return ['data' => AdminWebhookResource::collection($this->collection), 'pagination' => [
            'total' => $this->total(), 'per_page' => $this->perPage(), 'current_page' => $this->currentPage(),
            'last_page' => $this->lastPage(), 'from' => $this->firstItem(), 'to' => $this->lastItem(),
        ]];
    }
}
